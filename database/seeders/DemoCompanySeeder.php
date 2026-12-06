<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Actions\Companies\ProvisionCompany;
use App\Enums\CompanyStatus;
use App\Enums\CustomerType;
use App\Enums\EquipmentStatus;
use App\Enums\RoleName;
use App\Enums\ServiceEventType;
use App\Enums\SubscriptionStatus;
use App\Enums\TechnicianStatus;
use App\Enums\UserStatus;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Equipment;
use App\Models\EquipmentServiceEvent;
use App\Models\EquipmentType;
use App\Models\Location;
use App\Models\RefrigerantType;
use App\Models\Subscription;
use App\Models\Technician;
use App\Models\User;
use App\Services\Billing\StartCompanyTrial;
use App\Services\Billing\SubscriptionStateMachine;
use App\Services\Customers\CustomerNumberer;
use App\Services\Equipment\ReplacementFlagRefresher;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Seeder;

class DemoCompanySeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            return;
        }

        $company = Company::query()->updateOrCreate(
            ['slug' => 'northwind-mechanical'],
            [
                'name' => 'Northwind Mechanical',
                'status' => CompanyStatus::Active,
                'plan' => 'foundation',
                'timezone' => 'America/Chicago',
                'locale' => 'en',
                'currency' => 'USD',
            ],
        );

        $context = app(TenantContext::class);
        $context->set($company->id);

        if (User::query()->where('email', 'admin@northwind.test')->exists()) {
            if (Customer::query()->exists()) {
                $this->ensureSamples();

                return;
            }
        } else {
            app(ProvisionCompany::class)->scaffold($company, 'Northwind Mechanical LLC');
        }

        $admin = User::query()->firstOrCreate(
            ['email' => 'admin@northwind.test'],
            [
                'name' => 'Avery Cole',
                'password' => 'Ductworkos-demo-1',
                'status' => UserStatus::Active,
                'locale' => 'en',
            ],
        );
        $admin->forceFill(['email_verified_at' => now(), 'company_id' => $company->id])->save();
        app(ProvisionCompany::class)->assign($admin, RoleName::Admin);

        $subscription = app(StartCompanyTrial::class)->start($company);

        if ($subscription instanceof Subscription && $subscription->status === SubscriptionStatus::Trialing) {
            app(SubscriptionStateMachine::class)->transition($subscription, SubscriptionStatus::Active, 'demo.activated');
        }

        if (Technician::query()->doesntExist()) {
            Technician::query()->create([
                'first_name' => 'Miles',
                'last_name' => 'Okada',
                'email' => 'miles@northwind.test',
                'phone' => '312-555-0177',
                'employee_code' => 'NW-104',
                'status' => TechnicianStatus::Active,
                'hired_at' => now()->subYear()->toDateString(),
            ]);
            Technician::query()->create([
                'first_name' => 'Lena',
                'last_name' => 'Brooks',
                'email' => 'lena@northwind.test',
                'employee_code' => 'NW-118',
                'status' => TechnicianStatus::Inactive,
                'deactivated_at' => now()->subMonth(),
                'deactivation_reason' => 'Seasonal layoff',
            ]);
        }

        if (Customer::query()->exists()) {
            $this->ensureSamples();

            return;
        }

        $records = [
            [
                'customer' => ['type' => CustomerType::Commercial, 'name' => 'Harbor Freight Depot', 'company_name' => 'Harbor Freight Depot', 'email' => 'facilities@harborfreight.test', 'phone' => '312-555-0148', 'billing_city' => 'Chicago', 'billing_region' => 'IL'],
                'locations' => [
                    ['label' => 'Warehouse roof', 'address_line_1' => '1400 S Lumber St', 'city' => 'Chicago', 'region' => 'IL', 'postal_code' => '60608'],
                ],
                'equipment' => [
                    ['manufacturer' => 'Carrier', 'model' => '48TCED08', 'serial_number' => 'CAR-482910', 'tonnage' => 7.5, 'refrigerant_type' => 'R-410A', 'status' => EquipmentStatus::Active],
                    ['manufacturer' => 'Trane', 'model' => 'YSC120', 'serial_number' => 'TRN-120441', 'tonnage' => 10.0, 'refrigerant_type' => 'R-410A', 'status' => EquipmentStatus::NeedsService],
                ],
            ],
            [
                'customer' => ['type' => CustomerType::Residential, 'name' => 'Priya Shah', 'email' => 'priya.shah@example.test', 'phone' => '773-555-0190', 'billing_city' => 'Evanston', 'billing_region' => 'IL'],
                'locations' => [
                    ['label' => 'Home', 'address_line_1' => '812 Maple Ave', 'city' => 'Evanston', 'region' => 'IL', 'postal_code' => '60202'],
                ],
                'equipment' => [
                    ['manufacturer' => 'Lennox', 'model' => 'SL280UH', 'serial_number' => 'LEN-280112', 'tonnage' => 3.0, 'refrigerant_type' => 'R-454B', 'status' => EquipmentStatus::Active],
                    ['manufacturer' => 'Daikin', 'model' => 'DX17VSS', 'serial_number' => 'DAI-17V903', 'tonnage' => 3.0, 'refrigerant_type' => 'R-32', 'status' => EquipmentStatus::Active],
                ],
            ],
        ];

        foreach ($records as $record) {
            $customer = Customer::query()->create($record['customer'] + [
                'billing_country' => 'US',
            ]);

            foreach ($record['locations'] as $locationData) {
                $location = new Location($locationData + ['country' => 'US']);
                $location->customer_id = $customer->id;
                $location->save();

                foreach ($record['equipment'] as $equipmentData) {
                    $equipment = new Equipment($equipmentData + [
                        'install_date' => now()->subYears(2)->toDateString(),
                        'warranty_expiry' => now()->addYears(3)->toDateString(),
                    ]);
                    $equipment->location_id = $location->id;
                    $equipment->save();
                }
            }
        }

        $this->ensureSamples();
    }

    private function ensureSamples(): void
    {
        if (Equipment::query()->where('serial_number', 'DEMO-WARRANTY-NONE')->exists()) {
            $this->ensureFailureHistory();

            return;
        }

        $customer = Customer::query()->create([
            'type' => CustomerType::Commercial,
            'name' => 'Flag Samples',
            'billing_country' => 'US',
        ]);
        $companyId = app(TenantContext::class)->id();

        if (is_int($companyId)) {
            $customer->setAttribute('customer_number', app(CustomerNumberer::class)->next($companyId));
            $customer->save();
        }
        $location = new Location([
            'label' => 'Sample roof',
            'address_line_1' => '1 Sample St',
            'city' => 'Chicago',
            'region' => 'IL',
            'postal_code' => '60608',
            'country' => 'US',
        ]);
        $location->customer_id = $customer->id;
        $location->save();
        $type = EquipmentType::query()->where('slug', 'furnace')->first();
        $phased = RefrigerantType::query()->where('is_phased_out', true)->first();
        $samples = [
            ['serial_number' => 'DEMO-FLAG-AGE', 'install_date' => now()->subYears(21)->toDateString(), 'replacement_flag' => 'recommended'],
            ['serial_number' => 'DEMO-FLAG-WATCH', 'install_date' => now()->subYears(16)->toDateString(), 'replacement_flag' => 'watch'],
            ['serial_number' => 'DEMO-FLAG-FAILURE', 'install_date' => now()->subYear()->toDateString(), 'replacement_flag' => 'recommended'],
            ['serial_number' => 'DEMO-FLAG-REFRIGERANT', 'install_date' => now()->subYear()->toDateString(), 'replacement_flag' => 'watch', 'refrigerant_type_id' => $phased?->id],
            ['serial_number' => 'DEMO-WARRANTY-ACTIVE', 'warranty_parts_expires_on' => now()->addYears(2)->toDateString()],
            ['serial_number' => 'DEMO-WARRANTY-SOON', 'warranty_parts_expires_on' => now()->addDays(30)->toDateString()],
            ['serial_number' => 'DEMO-WARRANTY-EXPIRED', 'warranty_parts_expires_on' => now()->subDay()->toDateString()],
            ['serial_number' => 'DEMO-WARRANTY-NONE'],
        ];

        foreach ($samples as $sample) {
            $equipment = new Equipment([
                'manufacturer' => 'Sample',
                'model' => 'Demo',
                'serial_number' => $sample['serial_number'],
                'tonnage' => 5,
                'status' => EquipmentStatus::Active,
                'install_date' => $sample['install_date'] ?? now()->subYear()->toDateString(),
            ]);
            $equipment->location_id = $location->id;
            $equipment->setAttribute('equipment_type_id', $type?->id);
            $equipment->setAttribute('refrigerant_type_id', $sample['refrigerant_type_id'] ?? null);
            $equipment->setAttribute('replacement_flag', $sample['replacement_flag'] ?? 'none');
            $equipment->setAttribute('warranty_parts_expires_on', $sample['warranty_parts_expires_on'] ?? null);
            $equipment->setAttribute('warranty_expiry', null);
            $equipment->save();
        }

        $this->ensureFailureHistory();
    }

    private function ensureFailureHistory(): void
    {
        $equipment = Equipment::query()->where('serial_number', 'DEMO-FLAG-FAILURE')->first();

        if (! $equipment instanceof Equipment || EquipmentServiceEvent::query()->where('equipment_id', $equipment->id)->exists()) {
            return;
        }

        foreach ([1, 2, 3] as $number) {
            EquipmentServiceEvent::query()->create([
                'equipment_id' => $equipment->id,
                'event_type' => ServiceEventType::Repair,
                'occurred_at' => now()->subMonths(2)->toDateTimeString(),
                'summary' => 'Repeat failure '.$number,
                'is_failure' => true,
            ]);
        }

        app(ReplacementFlagRefresher::class)->refresh($equipment);
    }
}
