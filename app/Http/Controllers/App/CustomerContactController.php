<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerContact;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CustomerContactController extends Controller
{
    public function store(Request $request, Customer $customer, AuditLogger $audit): RedirectResponse
    {
        $this->authorize('update', $customer);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'title' => ['nullable', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'is_billing_contact' => ['boolean'],
            'primary' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);

        DB::transaction(function () use ($customer, $data): void {
            $contact = new CustomerContact([
                'name' => $data['name'],
                'title' => $data['title'] ?? null,
                'email' => $data['email'] ?? null,
                'phone' => $data['phone'] ?? null,
                'phone_normalized' => preg_replace('/\D+/', '', (string) ($data['phone'] ?? '')) ?: null,
                'is_billing_contact' => (bool) ($data['is_billing_contact'] ?? false),
                'notes' => $data['notes'] ?? null,
            ]);
            $contact->customer_id = $customer->id;

            if (($data['primary'] ?? true) === true) {
                CustomerContact::query()->where('customer_id', $customer->id)->update(['primary_for_customer_id' => null]);
                $contact->setAttribute('primary_for_customer_id', $customer->id);
            }

            $contact->save();
        });

        $audit->log('customers.contact_created', 'Added a customer contact.', $customer);

        return back()->with('success', 'Contact saved.');
    }

    public function makePrimary(Customer $customer, CustomerContact $contact): RedirectResponse
    {
        $this->authorize('update', $customer);
        abort_unless((int) $contact->customer_id === (int) $customer->id, 404);

        try {
            DB::transaction(function () use ($customer, $contact): void {
                CustomerContact::query()->where('customer_id', $customer->id)->update(['primary_for_customer_id' => null]);
                $contact->setAttribute('primary_for_customer_id', $customer->id);
                $contact->save();
            });
        } catch (\Throwable) {
            throw ValidationException::withMessages([
                'primary' => 'This customer already has a primary contact.',
            ]);
        }

        return back()->with('success', 'Primary contact updated.');
    }
}
