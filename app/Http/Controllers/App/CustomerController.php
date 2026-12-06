<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\App\CustomerRequest;
use App\Models\Customer;
use App\Models\CustomerContact;
use App\Models\Equipment;
use App\Models\Location;
use App\Queries\App\CustomerIndexQuery;
use App\Services\Customers\CustomerNumberer;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

final class CustomerController extends Controller
{
    public function index(Request $request, CustomerIndexQuery $query): Response
    {
        $this->authorize('viewAny', Customer::class);

        return Inertia::render('App/Customers/Index', [
            'customers' => $query->paginate($request)->through(fn (Customer $customer): array => [
                'ulid' => $customer->ulid,
                'type' => $customer->type->value,
                'name' => $customer->name,
                'company_name' => $customer->company_name,
                'email' => $customer->email,
                'phone' => $customer->phone,
                'locations_count' => $customer->locations_count,
                'status' => (string) ($customer->getAttribute('status') ?? 'active'),
                'customer_number' => $customer->getAttribute('customer_number'),
            ]),
            'filters' => [
                'search' => $request->string('search')->toString(),
                'status' => $request->string('status')->toString(),
                'type' => $request->string('type')->toString(),
                'sort' => $request->string('sort')->toString(),
                'direction' => $request->string('direction')->toString(),
            ],
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', Customer::class);

        return Inertia::render('App/Customers/Form', [
            'customer' => null,
        ]);
    }

    public function store(CustomerRequest $request, AuditLogger $audit, CustomerNumberer $numbers): RedirectResponse
    {
        $customer = DB::transaction(function () use ($request, $numbers): Customer {
            $customer = new Customer($request->safe()->except(['company_id']));
            $companyId = app(TenantContext::class)->id();

            if (is_int($companyId)) {
                $customer->setAttribute('customer_number', $numbers->next($companyId));
            }

            $actor = $request->user();

            if ($actor !== null) {
                $customer->setAttribute('created_by', $actor->getKey());
            }

            $customer->save();

            return $customer;
        });
        $audit->log('customers.created', 'Created a customer.', $customer);

        return to_route('app.customers.show', $customer)->with('success', 'Customer created.');
    }

    public function show(Customer $customer): Response
    {
        $this->authorize('view', $customer);

        $locations = Location::query()
            ->select(['id', 'ulid', 'company_id', 'customer_id', 'label', 'city', 'region'])
            ->where('customer_id', $customer->id)
            ->withCount('equipment')
            ->orderBy('label')
            ->paginate(15);

        return Inertia::render('App/Customers/Show', [
            'customer' => [
                'ulid' => $customer->ulid,
                'type' => $customer->type->value,
                'name' => $customer->name,
                'company_name' => $customer->company_name,
                'email' => $customer->email,
                'phone' => $customer->phone,
                'billing_address_line_1' => $customer->billing_address_line_1,
                'billing_city' => $customer->billing_city,
                'billing_region' => $customer->billing_region,
                'billing_postal_code' => $customer->billing_postal_code,
                'notes' => $customer->notes,
                'locations_count' => $locations->total(),
            ],
            'locations' => $locations->through(fn (Location $location): array => [
                'ulid' => $location->ulid,
                'label' => $location->label,
                'city' => $location->city,
                'region' => $location->region,
                'equipment_count' => $location->equipment_count,
            ]),
            'contacts' => CustomerContact::query()
                ->select(['id', 'ulid', 'company_id', 'customer_id', 'name', 'email', 'phone', 'primary_for_customer_id'])
                ->where('customer_id', $customer->id)
                ->orderBy('name')
                ->limit(50)
                ->get()
                ->map(fn (CustomerContact $contact): array => [
                    'ulid' => $contact->ulid,
                    'name' => $contact->name,
                    'email' => $contact->email,
                    'phone' => $contact->phone,
                    'primary' => $contact->primary_for_customer_id !== null,
                ])
                ->all(),
            'equipment' => Equipment::query()
                ->select(['id', 'ulid', 'company_id', 'customer_id', 'location_id', 'unit_tag', 'manufacturer', 'model', 'status'])
                ->where('customer_id', $customer->id)
                ->with('location:id,ulid,label,company_id')
                ->orderBy('manufacturer')
                ->limit(50)
                ->get()
                ->map(fn (Equipment $unit): array => [
                    'ulid' => $unit->ulid,
                    'unit_tag' => $unit->getAttribute('unit_tag'),
                    'manufacturer' => $unit->manufacturer,
                    'model' => $unit->model,
                    'status' => $unit->status->value,
                    'location' => $unit->location?->label,
                ])
                ->all(),
        ]);
    }

    public function edit(Customer $customer): Response
    {
        $this->authorize('update', $customer);

        return Inertia::render('App/Customers/Form', [
            'customer' => [
                'ulid' => $customer->ulid,
                'type' => $customer->type->value,
                'name' => $customer->name,
                'company_name' => $customer->company_name,
                'email' => $customer->email,
                'phone' => $customer->phone,
                'billing_address_line_1' => $customer->billing_address_line_1,
                'billing_address_line_2' => $customer->billing_address_line_2,
                'billing_city' => $customer->billing_city,
                'billing_region' => $customer->billing_region,
                'billing_postal_code' => $customer->billing_postal_code,
                'billing_country' => $customer->billing_country,
                'notes' => $customer->notes,
            ],
        ]);
    }

    public function update(CustomerRequest $request, Customer $customer, AuditLogger $audit): RedirectResponse
    {
        $customer->update($request->safe()->except(['company_id']));
        $audit->log('customers.updated', 'Updated a customer.', $customer);

        return to_route('app.customers.show', $customer)->with('success', 'Customer updated.');
    }

    public function destroy(Customer $customer, AuditLogger $audit): RedirectResponse
    {
        $this->authorize('delete', $customer);
        $customer->forceFill(['status' => 'archived'])->save();
        $audit->log('customers.archived', 'Archived a customer.', $customer);
        $customer->delete();

        return to_route('app.customers.index')->with('success', 'Customer archived.');
    }

    public function restore(string $customer, AuditLogger $audit): RedirectResponse
    {
        $record = Customer::query()->onlyTrashed()->where('ulid', $customer)->firstOrFail();
        $this->authorize('delete', $record);
        $record->restore();
        $record->forceFill(['status' => 'active'])->save();
        $audit->log('customers.restored', 'Restored a customer.', $record);

        return to_route('app.customers.show', $record)->with('success', 'Saved.');
    }
}
