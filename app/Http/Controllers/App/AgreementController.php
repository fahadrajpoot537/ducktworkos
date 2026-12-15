<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Enums\AgreementStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\AgreementReasonRequest;
use App\Http\Requests\App\AgreementSkipRequest;
use App\Http\Requests\App\StoreAgreementRequest;
use App\Http\Requests\App\UpdateAgreementRequest;
use App\Models\AgreementTemplate;
use App\Models\AgreementVisit;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Equipment;
use App\Models\Location;
use App\Models\ServiceAgreement;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderFile;
use App\Services\Operations\AgreementHealth;
use App\Services\Operations\AgreementUsage;
use App\Services\Operations\AgreementWorkflow;
use App\Services\SettingsResolver;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class AgreementController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', ServiceAgreement::class);
        $company = $this->company($request);
        $status = $request->string('status')->toString();
        $customer = $request->string('customer')->toString();
        $window = $request->integer('window');
        $search = $request->string('search')->toString();
        $today = CarbonImmutable::now($company->timezone)->startOfDay();
        $agreements = ServiceAgreement::query()
            ->with('customer:id,ulid,name')
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($customer !== '', fn ($query) => $query->whereHas('customer', fn ($customers) => $customers->where('ulid', $customer)))
            ->when($window > 0, fn ($query) => $query
                ->whereIn('status', ['active', 'expiring'])
                ->whereDate('renewal_date', '>=', $today->toDateString())
                ->whereDate('renewal_date', '<=', $today->addDays($window)->toDateString()))
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($inner) use ($search): void {
                    $inner->where('number', 'like', '%'.$search.'%')
                        ->orWhereHas('customer', fn ($customers) => $customers->where('name', 'like', '%'.$search.'%'));
                });
            })
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (ServiceAgreement $agreement): array => [
                'ulid' => $agreement->ulid,
                'number' => $agreement->number,
                'customer' => $agreement->customer?->name,
                'status' => $agreement->status->value,
                'status_label' => $this->agreementLabel($agreement->status->value),
                'renewal_date' => $agreement->renewal_date?->toDateString(),
                'arr_cents' => $agreement->arr_cents,
            ]);

        return Inertia::render('App/Agreements/Index', [
            'agreements' => $agreements,
            'filters' => [
                'status' => $status,
                'customer' => $customer,
                'window' => $window > 0 ? (string) $window : '',
                'search' => $search,
            ],
            'customers' => Customer::query()->orderBy('name')->get(['ulid', 'name']),
            'statuses' => $this->statusOptions(),
            'windows' => $this->windows($company),
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorize('create', ServiceAgreement::class);
        $customer = Customer::query()->where('ulid', $request->string('customer')->toString())->first();
        $units = [];

        if ($customer instanceof Customer) {
            $units = Equipment::query()
                ->with('location:id,ulid,name,customer_id')
                ->where('customer_id', $customer->id)
                ->orderBy('id')
                ->get()
                ->map(fn (Equipment $unit): array => [
                    'ulid' => $unit->ulid,
                    'label' => trim($unit->manufacturer.' '.$unit->model.' '.$unit->serial_number),
                    'location' => $unit->location instanceof Location ? $unit->location->name : 'Location',
                ])
                ->all();
        }

        return Inertia::render('App/Agreements/Create', [
            'customers' => Customer::query()->orderBy('name')->get(['ulid', 'name']),
            'templates' => $this->templates(),
            'units' => $units,
            'customer' => $customer instanceof Customer ? $customer->ulid : '',
        ]);
    }

    public function store(StoreAgreementRequest $request, AgreementWorkflow $workflow): RedirectResponse
    {
        $agreement = $this->write(null, $request->validated(), $workflow, $this->company($request));

        return to_route('app.agreements.show', $agreement)->with('success', 'Saved.');
    }

    public function show(Request $request, ServiceAgreement $agreement, AgreementUsage $usage): Response
    {
        $this->authorize('view', $agreement);
        $agreement->load(['customer:id,ulid,name', 'template:id,ulid,name']);
        $units = DB::table('service_agreement_equipment')
            ->join('equipment', 'equipment.id', '=', 'service_agreement_equipment.equipment_id')
            ->leftJoin('locations', 'locations.id', '=', 'equipment.location_id')
            ->where('service_agreement_equipment.service_agreement_id', $agreement->id)
            ->orderBy('service_agreement_equipment.id')
            ->get([
                'equipment.ulid',
                'equipment.manufacturer',
                'equipment.model',
                'equipment.serial_number',
                'locations.name as location',
                'service_agreement_equipment.cadence',
                'service_agreement_equipment.interval_months',
            ]);
        $visits = AgreementVisit::query()
            ->with(['equipment:id,ulid,manufacturer,model', 'workOrder:id,ulid,number,status'])
            ->where('service_agreement_id', $agreement->id)
            ->orderBy('due_date')
            ->orderBy('id')
            ->get();
        $orderIds = $visits->pluck('work_order_id')->filter()->all();
        $documents = $orderIds === [] ? collect() : WorkOrderFile::query()
            ->whereIn('work_order_id', $orderIds)
            ->orderBy('id')
            ->get(['ulid', 'work_order_id', 'original_name', 'kind']);
        $orderUlids = WorkOrder::query()->whereIn('id', $orderIds)->pluck('ulid', 'id');
        $renewedFrom = null;

        if (is_numeric($agreement->getAttribute('renewed_from_agreement_id'))) {
            $source = ServiceAgreement::query()->find($agreement->getAttribute('renewed_from_agreement_id'));
            $renewedFrom = $source instanceof ServiceAgreement ? ['ulid' => $source->ulid, 'number' => $source->number] : null;
        }

        return Inertia::render('App/Agreements/Show', [
            'agreement' => [
                'ulid' => $agreement->ulid,
                'number' => $agreement->number,
                'status' => $agreement->status->value,
                'status_label' => $this->agreementLabel($agreement->status->value),
                'customer' => $agreement->customer?->name,
                'template' => $agreement->template?->name,
                'start_date' => $agreement->start_date->toDateString(),
                'end_date' => $agreement->end_date->toDateString(),
                'renewal_date' => $agreement->renewal_date?->toDateString(),
                'auto_renew' => $agreement->auto_renew,
                'billing_frequency' => $agreement->billing_frequency,
                'arr_cents' => $agreement->arr_cents,
                'included_hours' => (string) $agreement->included_labor_hours,
                'materials_cap_cents' => $agreement->materials_cap_cents,
                'exclusions' => $agreement->exclusions,
                'sla_hours' => $agreement->sla_response_hours,
                'notes' => $agreement->notes,
                'lost_reason' => $agreement->lost_reason,
                'renewed_from' => $renewedFrom,
            ],
            'units' => $units->map(fn (object $unit): array => [
                'ulid' => $unit->ulid,
                'label' => trim((string) $unit->manufacturer.' '.(string) $unit->model.' '.(string) $unit->serial_number),
                'location' => $unit->location ?? 'Location',
                'cadence' => $this->cadenceLabel((string) $unit->cadence),
            ])->all(),
            'visits' => $visits->map(fn (AgreementVisit $visit): array => [
                'ulid' => $visit->ulid,
                'due_date' => $visit->due_date->toDateString(),
                'window' => $visit->window_start->toDateString().' to '.$visit->window_end->toDateString(),
                'status' => $visit->status,
                'status_label' => $this->visitLabel($visit->status),
                'unit' => trim(($visit->equipment->manufacturer ?? '').' '.($visit->equipment->model ?? '')),
                'work_order_ulid' => $visit->workOrder?->ulid,
                'work_order_number' => $visit->workOrder?->number,
            ])->all(),
            'work_orders' => $visits->filter(fn (AgreementVisit $visit): bool => $visit->workOrder instanceof WorkOrder)
                ->map(function (AgreementVisit $visit): array {
                    $order = $visit->workOrder;

                    return [
                        'ulid' => $order instanceof WorkOrder ? $order->ulid : '',
                        'number' => $order instanceof WorkOrder ? $order->number : '',
                        'status_label' => $order instanceof WorkOrder ? $this->visitLabel($order->status->value) : 'Unknown',
                        'due_date' => $visit->due_date->toDateString(),
                    ];
                })->values()->all(),
            'usage' => $usage->forAgreement($agreement),
            'documents' => $documents->map(function (WorkOrderFile $file) use ($orderUlids): array {
                $orderUlid = $orderUlids->get($file->getAttribute('work_order_id'));

                $kind = $file->getAttribute('kind');

                return [
                    'name' => $file->original_name,
                    'kind' => match ($kind) {
                        'photo' => 'Photo',
                        'signature' => 'Signature',
                        default => 'File',
                    },
                    'href' => is_string($orderUlid) ? '/app/work-orders/'.$orderUlid.'/files/'.$file->ulid : '',
                ];
            })->filter(fn (array $file): bool => $file['href'] !== '')->values()->all(),
            'tab' => $request->string('tab')->toString() ?: 'overview',
        ]);
    }

    public function edit(Request $request, ServiceAgreement $agreement): Response
    {
        $this->authorize('update', $agreement);

        if ($agreement->status !== AgreementStatus::Draft) {
            throw ValidationException::withMessages(['status' => 'Only a draft agreement can be edited. Nothing was saved.']);
        }

        $selected = DB::table('service_agreement_equipment')
            ->join('equipment', 'equipment.id', '=', 'service_agreement_equipment.equipment_id')
            ->where('service_agreement_equipment.service_agreement_id', $agreement->id)
            ->pluck('equipment.ulid');
        $link = DB::table('service_agreement_equipment')->where('service_agreement_id', $agreement->id)->first();
        $requested = Customer::query()->where('ulid', $request->string('customer')->toString())->first();
        $customer = $requested instanceof Customer ? $requested : Customer::query()->find($agreement->customer_id);
        $units = $customer instanceof Customer
            ? Equipment::query()->with('location:id,name')->where('customer_id', $customer->id)->orderBy('id')->get()
            : collect();

        return Inertia::render('App/Agreements/Edit', [
            'agreement' => [
                'ulid' => $agreement->ulid,
                'customer_ulid' => $customer?->ulid,
                'template_ulid' => AgreementTemplate::query()->whereKey($agreement->getAttribute('template_id'))->value('ulid'),
                'equipment' => $selected->all(),
                'cadence' => is_object($link) && is_string($link->cadence) ? $link->cadence : 'annual',
                'interval_months' => is_object($link) && is_numeric($link->interval_months) ? (int) $link->interval_months : 12,
                'start_date' => $agreement->start_date->toDateString(),
                'end_date' => $agreement->end_date->toDateString(),
                'price' => number_format($agreement->arr_cents / 100, 2, '.', ''),
                'billing_frequency' => $agreement->billing_frequency,
                'included_hours' => (string) $agreement->included_labor_hours,
                'materials_cap' => number_format($agreement->materials_cap_cents / 100, 2, '.', ''),
                'exclusions' => $agreement->exclusions ?? '',
                'sla_hours' => $agreement->sla_response_hours,
                'auto_renew' => $agreement->auto_renew,
                'notes' => $agreement->notes ?? '',
            ],
            'customers' => Customer::query()->orderBy('name')->get(['ulid', 'name']),
            'templates' => $this->templates(),
            'units' => $units->map(fn (Equipment $unit): array => [
                'ulid' => $unit->ulid,
                'label' => trim($unit->manufacturer.' '.$unit->model.' '.$unit->serial_number),
                'location' => $unit->location instanceof Location ? $unit->location->name : 'Location',
            ])->all(),
        ]);
    }

    public function update(UpdateAgreementRequest $request, ServiceAgreement $agreement, AgreementWorkflow $workflow): RedirectResponse
    {
        $this->write($agreement, $request->validated(), $workflow, $this->company($request));

        return to_route('app.agreements.show', $agreement)->with('success', 'Saved.');
    }

    public function activate(Request $request, ServiceAgreement $agreement, AgreementWorkflow $workflow): RedirectResponse
    {
        $this->authorize('activate', $agreement);
        $workflow->activate($agreement, $this->user($request));

        return back()->with('success', 'Saved.');
    }

    public function cancel(AgreementReasonRequest $request, ServiceAgreement $agreement, AgreementWorkflow $workflow): RedirectResponse
    {
        $workflow->cancel($agreement, (string) $request->validated('reason'));

        return back()->with('success', 'Saved.');
    }

    public function lost(AgreementReasonRequest $request, ServiceAgreement $agreement, AgreementWorkflow $workflow): RedirectResponse
    {
        $workflow->markLost($agreement, (string) $request->validated('reason'));

        return back()->with('success', 'Saved.');
    }

    public function renew(AgreementReasonRequest $request, ServiceAgreement $agreement, AgreementWorkflow $workflow): RedirectResponse
    {
        $next = $workflow->renew($agreement, $this->user($request));

        return to_route('app.agreements.show', $next)->with('success', 'Saved.');
    }

    public function generate(Request $request, ServiceAgreement $agreement, AgreementWorkflow $workflow): RedirectResponse
    {
        $this->authorize('update', $agreement);
        $count = $workflow->generateDueWorkOrders($agreement, $this->user($request));

        return back()->with('success', $count === 0 ? 'No visits were due.' : 'Saved.');
    }

    public function skip(AgreementSkipRequest $request, ServiceAgreement $agreement, AgreementVisit $visit, AgreementWorkflow $workflow): RedirectResponse
    {
        abort_unless((int) $visit->service_agreement_id === (int) $agreement->id, 404);
        $workflow->skipVisit($visit, (string) $request->validated('reason'));

        return back()->with('success', 'Saved.');
    }

    public function renewals(Request $request, SettingsResolver $settings, AgreementUsage $usage): Response
    {
        $this->authorize('viewAny', ServiceAgreement::class);
        $company = $this->company($request);
        $buckets = $settings->integerList($company, 'agreements.renewal_buckets');
        $buckets = $buckets === [] ? [30, 60, 90] : $buckets;
        sort($buckets);
        $today = CarbonImmutable::now($company->timezone)->startOfDay();
        $rows = ServiceAgreement::query()
            ->with('customer:id,name')
            ->whereIn('status', ['active', 'expiring', 'expired'])
            ->whereNotNull('renewal_date')
            ->whereDate('renewal_date', '>=', $today->toDateString())
            ->whereDate('renewal_date', '<=', $today->addDays(max($buckets))->toDateString())
            ->orderBy('renewal_date')
            ->orderBy('id')
            ->get();
        $grouped = [];

        foreach ($buckets as $days) {
            $grouped[$days] = [];
        }

        $states = $usage->statesFor($company, array_values($rows->pluck('id')->map(fn (mixed $id): int => (int) $id)->all()));

        foreach ($rows as $agreement) {
            $renewal = CarbonImmutable::parse($agreement->renewal_date?->toDateString() ?? $today->toDateString(), $company->timezone);
            $remaining = (int) $today->diffInDays($renewal, false);
            $spent = $states[$agreement->id] ?? ['labor_state' => 'within', 'material_state' => 'within'];
            $atRisk = $remaining <= $buckets[0] || $spent['labor_state'] === 'over' || $spent['material_state'] === 'over';
            $card = [
                'ulid' => $agreement->ulid,
                'number' => $agreement->number,
                'customer' => $agreement->customer?->name,
                'renewal_date' => $agreement->renewal_date?->toDateString(),
                'days' => $remaining,
                'status_label' => $this->agreementLabel($agreement->status->value),
                'at_risk' => $atRisk,
            ];

            foreach ($buckets as $days) {
                if ($remaining <= $days) {
                    $grouped[$days][] = $card;
                    break;
                }
            }
        }

        return Inertia::render('App/Agreements/Renewals', [
            'buckets' => collect($grouped)->map(fn (array $items, int $days): array => [
                'days' => $days,
                'agreements' => $items,
            ])->values()->all(),
        ]);
    }

    public function health(Request $request, AgreementHealth $health): Response
    {
        $this->authorize('viewAny', ServiceAgreement::class);

        return Inertia::render('App/Agreements/Health', [
            'health' => $health->forCompany($this->company($request)),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function write(?ServiceAgreement $agreement, array $data, AgreementWorkflow $workflow, Company $company): ServiceAgreement
    {
        $customer = Customer::query()->where('ulid', $data['customer_ulid'])->first();

        if (! $customer instanceof Customer) {
            throw ValidationException::withMessages(['customer_ulid' => 'Choose a customer from this company.']);
        }

        $equipment = Equipment::query()->whereIn('ulid', $data['equipment'])->get();
        $cadence = (string) $data['cadence'];
        $interval = match ($cadence) {
            'monthly' => 1,
            'quarterly' => 3,
            'semi_annual' => 6,
            'annual' => 12,
            default => (int) $data['interval_months'],
        };
        $units = [];

        foreach ($equipment as $unit) {
            $units[] = ['equipment' => $unit, 'cadence' => $cadence, 'interval_months' => $interval];
        }

        $templateId = null;

        if (is_string($data['template_ulid'] ?? null) && $data['template_ulid'] !== '') {
            $templateId = AgreementTemplate::query()->where('ulid', $data['template_ulid'])->value('id');
            $templateId = is_numeric($templateId) ? (int) $templateId : null;
        }

        $args = [
            $customer,
            (string) $data['start_date'],
            (string) $data['end_date'],
            $this->cents((string) $data['price']),
            (string) $data['billing_frequency'],
            (string) $data['included_hours'],
            $this->cents((string) $data['materials_cap']),
            is_string($data['exclusions'] ?? null) ? $data['exclusions'] : null,
            is_numeric($data['sla_hours'] ?? null) ? (int) $data['sla_hours'] : null,
            $templateId,
            (bool) $data['auto_renew'],
            $units,
            is_string($data['notes'] ?? null) ? $data['notes'] : null,
        ];

        if ($agreement instanceof ServiceAgreement) {
            return $workflow->updateDraft($agreement, ...$args);
        }

        return $workflow->create($company, ...$args);
    }

    private function cents(string $amount): int
    {
        if (preg_match('/^(?:0|[1-9]\d*)(?:\.(\d{2}))?$/', $amount, $matches) !== 1) {
            throw ValidationException::withMessages(['price' => 'Enter the amount in dollars, such as 49.00.']);
        }

        $whole = (int) explode('.', $amount, 2)[0];

        return ($whole * 100) + (int) ($matches[1] ?? '0');
    }

    private function company(Request $request): Company
    {
        $user = $this->user($request);
        $company = Company::query()->find($user->company_id);

        if (! $company instanceof Company) {
            abort(404);
        }

        return $company;
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    /**
     * @return list<array{ulid: string, name: string, cadence: string, interval_months: int, included_hours: string, materials_cap: string, price: string}>
     */
    private function templates(): array
    {
        return array_values(AgreementTemplate::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(fn (AgreementTemplate $template): array => [
                'ulid' => $template->ulid,
                'name' => $template->name,
                'cadence' => $template->cadence,
                'interval_months' => $template->interval_months,
                'included_hours' => (string) $template->included_labor_hours,
                'materials_cap' => number_format($template->materials_cap_cents / 100, 2, '.', ''),
                'price' => number_format($template->default_price_cents / 100, 2, '.', ''),
                'exclusions' => $template->exclusions ?? '',
                'sla_hours' => $template->sla_response_hours,
            ])
            ->all());
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function statusOptions(): array
    {
        return array_map(fn (AgreementStatus $status): array => [
            'value' => $status->value,
            'label' => $this->agreementLabel($status->value),
        ], AgreementStatus::cases());
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function windows(Company $company): array
    {
        $days = app(SettingsResolver::class)->integerList($company, 'agreements.renewal_buckets');

        return array_map(fn (int $day): array => [
            'value' => (string) $day,
            'label' => 'Renews within '.$day.' days',
        ], $days === [] ? [30, 60, 90] : $days);
    }

    private function agreementLabel(string $status): string
    {
        return match ($status) {
            'draft' => 'Draft',
            'active' => 'Active',
            'expiring' => 'Expiring',
            'expired' => 'Expired',
            'canceled' => 'Canceled',
            'renewed' => 'Renewed',
            default => 'Unknown',
        };
    }

    private function visitLabel(string $status): string
    {
        return match ($status) {
            'scheduled' => 'Scheduled',
            'work_order_created' => 'Work order created',
            'completed' => 'Completed',
            'missed' => 'Missed',
            'skipped' => 'Skipped',
            'draft' => 'Draft',
            'assigned' => 'Assigned',
            'in_progress' => 'In progress',
            'on_hold' => 'On hold',
            'canceled' => 'Canceled',
            default => 'Unknown',
        };
    }

    private function cadenceLabel(string $cadence): string
    {
        return match ($cadence) {
            'monthly' => 'Monthly',
            'quarterly' => 'Quarterly',
            'semi_annual' => 'Twice a year',
            'annual' => 'Annual',
            'custom' => 'Custom',
            default => 'Not set',
        };
    }
}
