<?php

declare(strict_types=1);

namespace App\Services\Operations;

use App\Enums\AgreementStatus;
use App\Models\AgreementTemplate;
use App\Models\AgreementVisit;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Equipment;
use App\Models\Location;
use App\Models\ServiceAgreement;
use App\Models\User;
use App\Models\WorkOrderPriority;
use App\Models\WorkOrderType;
use App\Services\Numbering\SequenceNumberer;
use App\Services\SettingsResolver;
use App\Support\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AgreementWorkflow
{
    public function __construct(
        private readonly SequenceNumberer $numbers,
        private readonly AgreementScheduleGenerator $schedule,
        private readonly WorkOrderFactory $orders,
        private readonly SettingsResolver $settings,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  list<array{equipment: Equipment, cadence: string|null, interval_months: int|null}>  $units
     */
    public function create(
        Company $company,
        Customer $customer,
        string $start,
        string $end,
        int $arrCents,
        string $billingFrequency,
        string $includedHours,
        int $materialsCapCents,
        ?string $exclusions,
        ?int $slaHours,
        ?int $templateId,
        bool $autoRenew,
        array $units,
        ?string $notes,
    ): ServiceAgreement {
        if ($units === []) {
            throw ValidationException::withMessages(['equipment' => 'Choose at least one unit for this agreement.']);
        }

        if (CarbonImmutable::parse($end)->lessThanOrEqualTo(CarbonImmutable::parse($start))) {
            throw ValidationException::withMessages(['end_date' => 'The end date must be after the start date.']);
        }

        return DB::transaction(function () use ($company, $customer, $start, $end, $arrCents, $billingFrequency, $includedHours, $materialsCapCents, $exclusions, $slaHours, $templateId, $autoRenew, $units, $notes): ServiceAgreement {
            $agreement = new ServiceAgreement([
                'auto_renew' => $autoRenew,
                'billing_frequency' => $billingFrequency,
                'included_labor_hours' => $includedHours,
                'materials_cap_cents' => $materialsCapCents,
                'exclusions' => $exclusions,
                'sla_response_hours' => $slaHours,
                'notes' => $notes,
            ]);
            $agreement->setAttribute('number', $this->numbers->next($company->id, 'agreement', 'SA-'));
            $agreement->setAttribute('customer_id', $customer->id);
            $agreement->setAttribute('template_id', $templateId);
            $agreement->setAttribute('status', AgreementStatus::Draft);
            $agreement->setAttribute('start_date', $start);
            $agreement->setAttribute('end_date', $end);
            $agreement->setAttribute('renewal_date', $end);
            $agreement->setAttribute('arr_cents', $arrCents);
            $agreement->save();

            foreach ($units as $unit) {
                if ($unit['equipment']->customer_id !== $customer->id) {
                    throw ValidationException::withMessages(['equipment' => 'Every unit must belong to this customer.']);
                }

                $agreement->equipment()->attach($unit['equipment']->id, [
                    'company_id' => $company->id,
                    'cadence' => $unit['cadence'],
                    'interval_months' => $unit['interval_months'],
                ]);
            }

            $this->audit->log('agreements.created', 'Agreement '.$agreement->number.' was created.', $agreement);

            return $agreement;
        });
    }

    public function activate(ServiceAgreement $agreement, User $actor): ServiceAgreement
    {
        return DB::transaction(function () use ($agreement): ServiceAgreement {
            $locked = $this->lock($agreement);
            $this->transition($locked, AgreementStatus::Active);
            $this->generateVisits($locked);
            $this->audit->log('agreements.activated', 'Agreement '.$locked->number.' was activated.', $locked);

            return $locked;
        });
    }

    public function cancel(ServiceAgreement $agreement, string $reason): ServiceAgreement
    {
        return $this->close($agreement, $reason, 'agreements.canceled', 'was canceled');
    }

    public function markLost(ServiceAgreement $agreement, string $reason): ServiceAgreement
    {
        return $this->close($agreement, $reason, 'agreements.lost', 'was marked lost');
    }

    /**
     * @param  list<array{equipment: Equipment, cadence: string|null, interval_months: int|null}>  $units
     */
    public function updateDraft(
        ServiceAgreement $agreement,
        Customer $customer,
        string $start,
        string $end,
        int $arrCents,
        string $billingFrequency,
        string $includedHours,
        int $materialsCapCents,
        ?string $exclusions,
        ?int $slaHours,
        ?int $templateId,
        bool $autoRenew,
        array $units,
        ?string $notes,
    ): ServiceAgreement {
        if ($units === []) {
            throw ValidationException::withMessages(['equipment' => 'Choose at least one unit for this agreement.']);
        }

        if (CarbonImmutable::parse($end)->lessThanOrEqualTo(CarbonImmutable::parse($start))) {
            throw ValidationException::withMessages(['end_date' => 'The end date must be after the start date.']);
        }

        return DB::transaction(function () use ($agreement, $customer, $start, $end, $arrCents, $billingFrequency, $includedHours, $materialsCapCents, $exclusions, $slaHours, $templateId, $autoRenew, $units, $notes): ServiceAgreement {
            $locked = $this->lock($agreement);

            if ($locked->status !== AgreementStatus::Draft) {
                throw ValidationException::withMessages(['status' => 'Only a draft agreement can be edited. Nothing was saved.']);
            }

            $company = Company::query()->findOrFail($locked->company_id);
            $locked->fill([
                'auto_renew' => $autoRenew,
                'billing_frequency' => $billingFrequency,
                'included_labor_hours' => $includedHours,
                'materials_cap_cents' => $materialsCapCents,
                'exclusions' => $exclusions,
                'sla_response_hours' => $slaHours,
                'notes' => $notes,
            ]);
            $locked->setAttribute('customer_id', $customer->id);
            $locked->setAttribute('template_id', $templateId);
            $locked->setAttribute('start_date', $start);
            $locked->setAttribute('end_date', $end);
            $locked->setAttribute('renewal_date', $end);
            $locked->setAttribute('arr_cents', $arrCents);
            $locked->save();
            $locked->equipment()->detach();

            foreach ($units as $unit) {
                if ($unit['equipment']->customer_id !== $customer->id) {
                    throw ValidationException::withMessages(['equipment' => 'Every unit must belong to this customer.']);
                }

                $locked->equipment()->attach($unit['equipment']->id, [
                    'company_id' => $company->id,
                    'cadence' => $unit['cadence'],
                    'interval_months' => $unit['interval_months'],
                ]);
            }

            $this->audit->log('agreements.updated', 'Agreement '.$locked->number.' was updated.', $locked);

            return $locked;
        });
    }

    public function skipVisit(AgreementVisit $visit, string $reason): AgreementVisit
    {
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'A reason is required.']);
        }

        if ($visit->status !== 'scheduled') {
            throw ValidationException::withMessages(['status' => 'Only a scheduled visit can be skipped. Nothing was saved.']);
        }

        $visit->status = 'skipped';
        $visit->save();
        $this->audit->log('agreements.visit_skipped', 'A visit was skipped.', $visit, ['reason' => trim($reason)]);

        return $visit;
    }

    public function renew(ServiceAgreement $agreement, User $actor): ServiceAgreement
    {
        return DB::transaction(function () use ($agreement, $actor): ServiceAgreement {
            $locked = $this->lock($agreement);

            if (! in_array($locked->status, [AgreementStatus::Active, AgreementStatus::Expiring, AgreementStatus::Expired], true)) {
                throw ValidationException::withMessages(['status' => 'This agreement cannot be renewed from its current status.']);
            }

            $company = Company::query()->findOrFail($locked->company_id);
            $customer = Customer::query()->find($locked->customer_id);

            if (! $customer instanceof Customer) {
                throw ValidationException::withMessages(['customer' => 'The customer for this agreement was not found.']);
            }

            $start = CarbonImmutable::parse($locked->end_date->toDateString(), $company->timezone)->addDay();
            $length = CarbonImmutable::parse($locked->start_date->toDateString())->diffInDays(CarbonImmutable::parse($locked->end_date->toDateString()));
            $end = $start->addDays($length);
            $units = [];

            foreach ($this->coveredUnits($locked) as $covered) {
                $units[] = $covered;
            }

            $next = $this->create(
                $company,
                $customer,
                $start->toDateString(),
                $end->toDateString(),
                $locked->arr_cents,
                $locked->billing_frequency,
                (string) $locked->included_labor_hours,
                $locked->materials_cap_cents,
                $locked->exclusions,
                $locked->sla_response_hours,
                is_numeric($locked->getAttribute('template_id')) ? (int) $locked->getAttribute('template_id') : null,
                $locked->auto_renew,
                $units,
                $locked->notes,
            );
            $next->setAttribute('renewed_from_agreement_id', $locked->id);
            $next->save();
            $this->transition($locked, AgreementStatus::Renewed);
            $this->activate($next, $actor);
            $this->audit->log('agreements.renewed', 'Agreement '.$locked->number.' was renewed as '.$next->number.'.', $locked);

            return $next->fresh() ?? $next;
        });
    }

    public function generateDueWorkOrders(ServiceAgreement $agreement, User $actor): int
    {
        $company = Company::query()->find($agreement->company_id);

        if (! $company instanceof Company) {
            return 0;
        }

        $lead = $this->settings->integer($company, 'agreements.lead_days');
        $grace = $this->settings->integer($company, 'agreements.missed_grace_days');
        $today = CarbonImmutable::now($company->timezone)->startOfDay();
        $horizon = $today->addDays($lead);
        $type = WorkOrderType::query()->where('slug', 'maintenance')->where('is_active', true)->first()
            ?? WorkOrderType::query()->where('is_active', true)->first();
        $priority = WorkOrderPriority::query()->where('slug', 'normal')->where('is_active', true)->first()
            ?? WorkOrderPriority::query()->where('is_active', true)->first();

        if (! $type instanceof WorkOrderType || ! $priority instanceof WorkOrderPriority) {
            return 0;
        }

        $created = 0;
        $visits = AgreementVisit::query()
            ->where('service_agreement_id', $agreement->id)
            ->whereIn('status', ['scheduled', 'work_order_created'])
            ->orderBy('id')
            ->get();

        foreach ($visits as $visit) {
            $due = CarbonImmutable::parse($visit->due_date->toDateString(), $company->timezone);

            if ($visit->status === 'scheduled' && $due->addDays($grace)->lessThan($today)) {
                $visit->status = 'missed';
                $visit->save();

                continue;
            }

            if ($visit->status === 'scheduled' && $due->lessThanOrEqualTo($horizon)) {
                $equipment = Equipment::query()->find($visit->equipment_id);
                $customer = Customer::query()->find($agreement->customer_id);
                $location = $equipment instanceof Equipment ? Location::query()->find($equipment->location_id) : null;
                $template = AgreementTemplate::query()->find($agreement->getAttribute('template_id'));

                if (! $equipment instanceof Equipment || ! $customer instanceof Customer || ! $location instanceof Location) {
                    continue;
                }

                $order = $this->orders->create(
                    $company,
                    $customer,
                    $location,
                    $equipment,
                    [],
                    $type,
                    $priority,
                    'PM visit '.$visit->due_date->toDateString(),
                    $agreement->notes,
                    null,
                    null,
                    $actor,
                    'agreement',
                    'agreement_visit',
                    $visit->id,
                    $template instanceof AgreementTemplate && is_numeric($template->getAttribute('checklist_template_id')) ? (int) $template->getAttribute('checklist_template_id') : null,
                );
                $visit->setAttribute('work_order_id', $order->id);
                $visit->status = 'work_order_created';
                $visit->save();
                $created++;
            }
        }

        return $created;
    }

    public function generateVisits(ServiceAgreement $agreement): int
    {
        $company = Company::query()->findOrFail($agreement->company_id);
        $template = AgreementTemplate::query()->find($agreement->getAttribute('template_id'));
        $windowDays = $this->settings->integer($company, 'agreements.visit_window_days');
        $written = 0;
        $fallbackCadence = $template instanceof AgreementTemplate ? $template->cadence : 'annual';
        $fallbackInterval = $template instanceof AgreementTemplate ? $template->interval_months : 12;

        foreach ($this->coveredUnits($agreement) as $covered) {
            $equipment = $covered['equipment'];
            $cadence = $covered['cadence'] ?? $fallbackCadence;
            $interval = $covered['interval_months'] ?? $fallbackInterval;
            $dates = $this->schedule->dates(
                $agreement->start_date->toDateString(),
                $agreement->end_date->toDateString(),
                $cadence,
                $interval,
                $company->timezone,
            );

            foreach ($dates as $date) {
                $due = CarbonImmutable::parse($date, $company->timezone);
                $exists = AgreementVisit::query()
                    ->where('service_agreement_id', $agreement->id)
                    ->where('equipment_id', $equipment->id)
                    ->whereDate('due_date', $date)
                    ->exists();

                if ($exists) {
                    continue;
                }

                $visit = new AgreementVisit(['status' => 'scheduled']);
                $visit->setAttribute('service_agreement_id', $agreement->id);
                $visit->setAttribute('equipment_id', $equipment->id);
                $visit->setAttribute('due_date', $date);
                $visit->setAttribute('window_start', $due->subDays($windowDays)->toDateString());
                $visit->setAttribute('window_end', $due->addDays($windowDays)->toDateString());
                $visit->save();
                $written++;
            }
        }

        return $written;
    }

    /**
     * @return list<array{equipment: Equipment, cadence: string|null, interval_months: int|null}>
     */
    private function coveredUnits(ServiceAgreement $agreement): array
    {
        $units = [];

        foreach (DB::table('service_agreement_equipment')->where('service_agreement_id', $agreement->id)->orderBy('id')->get() as $link) {
            $equipment = Equipment::query()->find($link->equipment_id);

            if (! $equipment instanceof Equipment) {
                continue;
            }

            $units[] = [
                'equipment' => $equipment,
                'cadence' => is_string($link->cadence) && $link->cadence !== '' ? $link->cadence : null,
                'interval_months' => is_numeric($link->interval_months) ? (int) $link->interval_months : null,
            ];
        }

        return $units;
    }

    private function close(ServiceAgreement $agreement, string $reason, string $event, string $verb): ServiceAgreement
    {
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'A reason is required.']);
        }

        return DB::transaction(function () use ($agreement, $reason, $event, $verb): ServiceAgreement {
            $locked = $this->lock($agreement);
            $locked->lost_reason = trim($reason);
            $this->transition($locked, AgreementStatus::Canceled);
            $this->audit->log($event, 'Agreement '.$locked->number.' '.$verb.'.', $locked);

            return $locked;
        });
    }

    private function lock(ServiceAgreement $agreement): ServiceAgreement
    {
        $locked = ServiceAgreement::query()->whereKey($agreement->id)->lockForUpdate()->first();

        if (! $locked instanceof ServiceAgreement) {
            throw ValidationException::withMessages(['agreement' => 'That agreement could not be found.']);
        }

        return $locked;
    }

    private function transition(ServiceAgreement $agreement, AgreementStatus $to): void
    {
        $from = $agreement->status;
        $allowed = match ($from) {
            AgreementStatus::Draft => [AgreementStatus::Active, AgreementStatus::Canceled],
            AgreementStatus::Active => [AgreementStatus::Expiring, AgreementStatus::Expired, AgreementStatus::Canceled, AgreementStatus::Renewed],
            AgreementStatus::Expiring => [AgreementStatus::Expired, AgreementStatus::Canceled, AgreementStatus::Renewed],
            AgreementStatus::Expired => [AgreementStatus::Canceled, AgreementStatus::Renewed],
            AgreementStatus::Canceled, AgreementStatus::Renewed => [],
        };

        if (! in_array($to, $allowed, true)) {
            throw ValidationException::withMessages([
                'status' => 'An agreement cannot move from '.$from->value.' to '.$to->value.'. Nothing was saved.',
            ]);
        }

        $agreement->setAttribute('status', $to);
        $agreement->save();
    }
}
