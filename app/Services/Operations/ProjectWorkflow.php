<?php

declare(strict_types=1);

namespace App\Services\Operations;

use App\Enums\ProjectStatus;
use App\Enums\ServiceEventType;
use App\Enums\ServiceInvoiceStatus;
use App\Mail\FieldNotice;
use App\Models\ChangeOrder;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Equipment;
use App\Models\EquipmentServiceEvent;
use App\Models\Location;
use App\Models\Project;
use App\Models\ProjectBudgetAdjustment;
use App\Models\ProjectCostEntry;
use App\Models\ProjectDeposit;
use App\Models\ProjectEstimate;
use App\Models\ProjectEstimateLine;
use App\Models\ProjectMilestone;
use App\Models\ProjectPhase;
use App\Models\ServiceInvoice;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderLaborEntry;
use App\Models\WorkOrderMaterialEntry;
use App\Services\Numbering\SequenceNumberer;
use App\Services\SettingsResolver;
use App\Support\Audit\AuditLogger;
use App\Support\Billing\Cents;
use App\Support\Equipment\ReplacementReasonText;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ProjectWorkflow
{
    public function __construct(
        private readonly SequenceNumberer $numbers,
        private readonly AuditLogger $audit,
        private readonly SettingsResolver $settings,
        private readonly CompanyNotifier $notifier,
    ) {}

    public function convertFromWorkOrder(WorkOrder $order, User $actor, string $title): Project
    {
        $customer = Customer::query()->find($order->customer_id);
        $location = Location::query()->find($order->location_id);
        $company = Company::query()->find($order->company_id);

        if (! $customer instanceof Customer || ! $company instanceof Company) {
            throw ValidationException::withMessages(['work_order' => 'This job cannot be converted.']);
        }

        $scope = trim((string) $order->description."\n".(string) $order->completion_summary);

        return $this->open(
            $company,
            $customer,
            $location instanceof Location ? $location : null,
            'work_order',
            'work_order',
            $order->id,
            $order->id,
            null,
            $title !== '' ? $title : $order->title,
            $scope,
            $actor,
        );
    }

    public function convertFromEquipment(Equipment $equipment, User $actor, string $title): Project
    {
        $customer = Customer::query()->find($equipment->customer_id);
        $location = Location::query()->find($equipment->location_id);
        $company = Company::query()->find($equipment->company_id);

        if (! $customer instanceof Customer || ! $company instanceof Company) {
            throw ValidationException::withMessages(['equipment' => 'This unit cannot be converted.']);
        }

        return $this->open(
            $company,
            $customer,
            $location instanceof Location ? $location : null,
            'replacement_proposal',
            'equipment',
            $equipment->id,
            null,
            $equipment->id,
            $title !== '' ? $title : 'Replacement proposal',
            $this->replacementScope($equipment),
            $actor,
        );
    }

    /**
     * @param  list<array{category: string, description: string, quantity: string, unit_cost_cents: int, unit_price_cents: int, markup_bps: int}>  $lines
     */
    public function addEstimate(Project $project, array $lines, int $contingencyBps): ProjectEstimate
    {
        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => 'Add at least one estimate line.']);
        }

        return DB::transaction(function () use ($project, $lines, $contingencyBps): ProjectEstimate {
            $locked = $this->lock($project);
            $version = (int) ProjectEstimate::query()->where('project_id', $locked->id)->max('version') + 1;
            $subtotal = 0;
            $prepared = [];

            foreach ($lines as $index => $line) {
                $total = Cents::line($line['unit_price_cents'], $line['quantity']);
                $subtotal += $total;
                $prepared[] = [$line, $total, $index];
            }

            $contingency = intdiv($subtotal * max(0, $contingencyBps), 10000);
            $estimate = new ProjectEstimate([
                'contingency_bps' => max(0, $contingencyBps),
            ]);
            $estimate->setAttribute('project_id', $locked->id);
            $estimate->setAttribute('version', $version);
            $estimate->setAttribute('status', 'draft');
            $estimate->setAttribute('subtotal_cents', $subtotal);
            $estimate->setAttribute('total_cents', $subtotal + $contingency);
            $estimate->save();

            foreach ($prepared as [$line, $total, $index]) {
                $row = new ProjectEstimateLine([
                    'category' => $line['category'],
                    'description' => $line['description'],
                    'quantity' => $line['quantity'],
                    'unit_cost_cents' => $line['unit_cost_cents'],
                    'unit_price_cents' => $line['unit_price_cents'],
                    'markup_bps' => $line['markup_bps'],
                    'line_total_cents' => $total,
                    'sort' => $index,
                ]);
                $row->setAttribute('project_estimate_id', $estimate->id);
                $row->save();
            }

            $locked->setAttribute('estimated_total_cents', $estimate->total_cents);

            if ($locked->status === ProjectStatus::Draft) {
                $this->transition($locked, ProjectStatus::Estimating);
            } else {
                $locked->save();
            }

            return $estimate;
        });
    }

    public function approveEstimate(ProjectEstimate $estimate, string $approvedBy): Project
    {
        if (trim($approvedBy) === '') {
            throw ValidationException::withMessages(['approved_by_name' => 'Enter the name of the person who approved this estimate.']);
        }

        return DB::transaction(function () use ($estimate, $approvedBy): Project {
            $lockedEstimate = ProjectEstimate::query()->whereKey($estimate->id)->lockForUpdate()->first();

            if (! $lockedEstimate instanceof ProjectEstimate) {
                throw ValidationException::withMessages(['estimate' => 'That estimate was not found.']);
            }

            if ($lockedEstimate->locked_at !== null) {
                throw ValidationException::withMessages(['estimate' => 'This estimate is already the baseline and cannot be changed.']);
            }

            $project = $this->lock($this->projectOrFail($lockedEstimate->getAttribute('project_id')));

            if ($project->approved_budget_cents > 0) {
                throw ValidationException::withMessages(['estimate' => 'The baseline budget is already set. Use a change order to adjust it.']);
            }

            $lockedEstimate->approved_by_name = $approvedBy;
            $lockedEstimate->setAttribute('approved_at', now());
            $lockedEstimate->setAttribute('locked_at', now());
            $lockedEstimate->setAttribute('status', 'approved');
            $lockedEstimate->save();
            $project->setAttribute('approved_budget_cents', $lockedEstimate->total_cents);
            $project->setAttribute('estimated_total_cents', $lockedEstimate->total_cents);

            if (in_array($project->status, [ProjectStatus::Draft, ProjectStatus::Estimating, ProjectStatus::Proposed], true)) {
                if ($project->status === ProjectStatus::Draft) {
                    $this->transition($project, ProjectStatus::Estimating);
                    $project = $this->lock($project);
                }

                if ($project->status === ProjectStatus::Estimating) {
                    $this->transition($project, ProjectStatus::Proposed);
                    $project = $this->lock($project);
                }

                $this->transition($project, ProjectStatus::Approved);
            } else {
                $project->save();
            }

            $this->audit->log('projects.estimate_approved', 'Estimate v'.$lockedEstimate->version.' became the baseline.', $project);

            return $project;
        });
    }

    public function rejectEstimateEdits(ProjectEstimate $estimate): void
    {
        if ($estimate->locked_at !== null) {
            throw ValidationException::withMessages(['estimate' => 'The approved baseline cannot be edited.']);
        }
    }

    public function addChangeOrder(Project $project, string $description, int $amountDeltaCents): ChangeOrder
    {
        if (trim($description) === '') {
            throw ValidationException::withMessages(['description' => 'Describe the change.']);
        }

        return DB::transaction(function () use ($project, $description, $amountDeltaCents): ChangeOrder {
            $locked = $this->lock($project);
            $order = new ChangeOrder(['description' => $description]);
            $order->setAttribute('project_id', $locked->id);
            $order->setAttribute('number', $this->numbers->next($locked->company_id, 'change_order', 'CO-'));
            $order->setAttribute('amount_delta_cents', $amountDeltaCents);
            $order->setAttribute('status', 'draft');
            $order->save();

            return $order;
        });
    }

    public function approveChangeOrder(ChangeOrder $order, string $approvedBy): Project
    {
        if (trim($approvedBy) === '') {
            throw ValidationException::withMessages(['approved_by_name' => 'Enter the name of the person who approved this change.']);
        }

        return DB::transaction(function () use ($order, $approvedBy): Project {
            $lockedOrder = ChangeOrder::query()->whereKey($order->id)->lockForUpdate()->first();

            if (! $lockedOrder instanceof ChangeOrder || $lockedOrder->status === 'approved') {
                throw ValidationException::withMessages(['change_order' => 'This change order cannot be approved.']);
            }

            $project = $this->lock($this->projectOrFail($lockedOrder->getAttribute('project_id')));
            $before = $this->currentBudget($project);
            $after = $before + $lockedOrder->amount_delta_cents;

            if ($after < 0) {
                throw ValidationException::withMessages(['amount' => 'A change cannot reduce the budget below zero.']);
            }

            $lockedOrder->approved_by_name = $approvedBy;
            $lockedOrder->setAttribute('approved_at', now());
            $lockedOrder->setAttribute('status', 'approved');
            $lockedOrder->save();
            $adjustment = new ProjectBudgetAdjustment(['reason' => $lockedOrder->number]);
            $adjustment->setAttribute('project_id', $project->id);
            $adjustment->setAttribute('change_order_id', $lockedOrder->id);
            $adjustment->setAttribute('amount_delta_cents', $lockedOrder->amount_delta_cents);
            $adjustment->setAttribute('budget_after_cents', $after);
            $adjustment->save();
            $this->audit->log('projects.change_order_approved', 'Change order '.$lockedOrder->number.' was approved.', $project);

            return $project;
        });
    }

    public function currentBudget(Project $project): int
    {
        $adjustments = (int) ProjectBudgetAdjustment::query()->where('project_id', $project->id)->sum('amount_delta_cents');

        return $project->approved_budget_cents + $adjustments;
    }

    public function assertInvoiceWithinBudget(Project $project, int $additionalCents): void
    {
        $billed = (int) ServiceInvoice::query()
            ->where('project_id', $project->id)
            ->where('status', '!=', ServiceInvoiceStatus::Void->value)
            ->sum('total_cents');

        if ($billed + $additionalCents > $this->currentBudget($project)) {
            throw ValidationException::withMessages(['amount' => 'This invoice would bill more than the approved budget. Nothing was saved.']);
        }
    }

    /**
     * @return array{value_cents: int, cost_cents: int, margin_percent: float|null, over_budget: bool}
     */
    public function profitability(Project $project): array
    {
        $value = $this->currentBudget($project);
        $billed = (int) ServiceInvoice::query()
            ->where('project_id', $project->id)
            ->where('status', '!=', ServiceInvoiceStatus::Void->value)
            ->sum('total_cents');
        $basis = $billed > 0 ? $billed : $value;
        $cost = (int) ProjectCostEntry::query()->where('project_id', $project->id)->sum('total_cents');
        $company = Company::query()->find($project->company_id);
        $percent = $this->settings->integer($company instanceof Company ? $company : null, 'projects.over_budget_threshold_percent');
        $limit = intdiv($value * (100 + max(0, $percent)), 100);

        return [
            'value_cents' => $basis,
            'cost_cents' => $cost,
            'margin_percent' => Cents::marginPercent($basis, $cost),
            'over_budget' => $value > 0 && $cost > $limit,
        ];
    }

    public function recordCost(Project $project, string $category, string $description, string $quantity, int $unitCostCents, string $spentOn, ?string $sourceType, ?int $sourceId, ?int $phaseId = null): ProjectCostEntry
    {
        if ($sourceType !== null && $sourceId !== null) {
            $existing = ProjectCostEntry::query()->where('source_type', $sourceType)->where('source_id', $sourceId)->first();

            if ($existing instanceof ProjectCostEntry) {
                return $existing;
            }
        }

        $phase = $this->phaseOnProject($project, $phaseId);
        $total = Cents::line($unitCostCents, $quantity);

        try {
            $entry = new ProjectCostEntry([
                'category' => $category,
                'description' => $description,
                'quantity' => $quantity,
                'unit_cost_cents' => $unitCostCents,
                'total_cents' => $total,
            ]);
            $entry->setAttribute('project_id', $project->id);
            $entry->setAttribute('project_phase_id', $phase?->id);
            $entry->setAttribute('spent_on', $spentOn);
            $entry->setAttribute('source_type', $sourceType);
            $entry->setAttribute('source_id', $sourceId);
            $entry->save();
        } catch (QueryException) {
            $existing = $sourceType !== null
                ? ProjectCostEntry::query()->where('source_type', $sourceType)->where('source_id', $sourceId)->first()
                : null;

            if ($existing instanceof ProjectCostEntry) {
                return $existing;
            }

            throw ValidationException::withMessages(['cost' => 'The cost was not saved.']);
        }

        $this->notifyOverBudget($project);

        return $entry;
    }

    private function notifyOverBudget(Project $project): void
    {
        $company = Company::query()->find($project->company_id);

        if (! $company instanceof Company || ! $this->settings->boolean($company, 'projects.over_budget_notify')) {
            return;
        }

        if ($this->profitability($project)['over_budget'] !== true) {
            return;
        }

        $email = User::query()->where('company_id', $company->id)->orderBy('id')->value('email');
        $this->notifier->remember(
            $company,
            'project:'.$project->id.':over-budget',
            'project_over_budget',
            is_string($email) ? $email : null,
            new FieldNotice(
                'A project is over budget',
                'Over budget',
                $project->number.' costs more than the approved budget plus the allowed threshold.',
            ),
            false,
        );
    }

    private function open(
        Company $company,
        Customer $customer,
        ?Location $location,
        string $origin,
        string $sourceType,
        int $sourceId,
        ?int $workOrderId,
        ?int $equipmentId,
        string $title,
        string $scope,
        User $actor,
    ): Project {
        $existing = Project::query()->where('source_type', $sourceType)->where('source_id', $sourceId)->first();

        if ($existing instanceof Project) {
            return $existing;
        }

        try {
            return DB::transaction(function () use ($company, $customer, $location, $origin, $sourceType, $sourceId, $workOrderId, $equipmentId, $title, $scope, $actor): Project {
                $project = new Project([
                    'title' => $title,
                    'scope' => $scope,
                ]);
                $project->setAttribute('number', $this->numbers->next($company->id, 'project', 'PR-'));
                $project->setAttribute('customer_id', $customer->id);
                $project->setAttribute('location_id', $location?->id);
                $project->setAttribute('origin', $origin);
                $project->setAttribute('source_type', $sourceType);
                $project->setAttribute('source_id', $sourceId);
                $project->setAttribute('source_work_order_id', $workOrderId);
                $project->setAttribute('source_equipment_id', $equipmentId);
                $project->setAttribute('status', ProjectStatus::Draft);
                $project->save();

                if ($equipmentId !== null) {
                    $event = new EquipmentServiceEvent([
                        'event_type' => ServiceEventType::Note,
                        'occurred_at' => now(),
                        'summary' => 'Converted to project '.$project->number.'.',
                        'is_failure' => false,
                        'source_type' => 'project',
                        'source_id' => $project->id,
                    ]);
                    $event->setAttribute('equipment_id', $equipmentId);
                    $event->setAttribute('recorded_by', $actor->company_id === $company->id ? $actor->id : null);
                    $event->save();
                }

                $this->audit->log('projects.created', 'Project '.$project->number.' was created.', $project);

                return $project;
            });
        } catch (QueryException) {
            $again = Project::query()->where('source_type', $sourceType)->where('source_id', $sourceId)->first();

            if ($again instanceof Project) {
                return $again;
            }

            throw ValidationException::withMessages(['project' => 'The project was not created.']);
        }
    }

    private function projectOrFail(mixed $id): Project
    {
        $project = is_numeric($id) ? Project::query()->find((int) $id) : null;

        if (! $project instanceof Project) {
            throw ValidationException::withMessages(['project' => 'That project could not be found.']);
        }

        return $project;
    }

    private function lock(Project $project): Project
    {
        $locked = Project::query()->whereKey($project->id)->lockForUpdate()->first();

        if (! $locked instanceof Project) {
            throw ValidationException::withMessages(['project' => 'That project could not be found.']);
        }

        return $locked;
    }

    /**
     * @return list<ProjectStatus>
     */
    public function destinations(ProjectStatus $from): array
    {
        return match ($from) {
            ProjectStatus::Draft => [ProjectStatus::Estimating, ProjectStatus::Canceled],
            ProjectStatus::Estimating => [ProjectStatus::Proposed, ProjectStatus::Canceled],
            ProjectStatus::Proposed => [ProjectStatus::Approved, ProjectStatus::Canceled],
            ProjectStatus::Approved => [ProjectStatus::InProgress, ProjectStatus::Canceled],
            ProjectStatus::InProgress => [ProjectStatus::OnHold, ProjectStatus::Completed, ProjectStatus::Canceled],
            ProjectStatus::OnHold => [ProjectStatus::InProgress, ProjectStatus::Canceled],
            ProjectStatus::Completed, ProjectStatus::Canceled => [],
        };
    }

    public function createManual(Company $company, Customer $customer, ?Location $location, string $title, ?string $scope, ?string $start, ?string $end, User $actor): Project
    {
        if ($location instanceof Location && (int) $location->customer_id !== (int) $customer->id) {
            throw ValidationException::withMessages(['location' => 'That location does not belong to this customer.']);
        }

        return DB::transaction(function () use ($company, $customer, $location, $title, $scope, $start, $end, $actor): Project {
            $project = new Project([
                'title' => $title,
                'scope' => $scope,
            ]);
            $project->setAttribute('number', $this->numbers->next($company->id, 'project', 'PR-'));
            $project->setAttribute('customer_id', $customer->id);
            $project->setAttribute('location_id', $location?->id);
            $project->setAttribute('origin', 'manual');
            $project->setAttribute('status', ProjectStatus::Draft);
            $project->setAttribute('start_date', $start);
            $project->setAttribute('end_date', $end);
            $project->save();
            $this->audit->log('projects.created', 'Project '.$project->number.' was created.', $project, ['actor' => $actor->ulid]);

            return $project;
        });
    }

    public function move(Project $project, ProjectStatus $to): Project
    {
        return DB::transaction(function () use ($project, $to): Project {
            $locked = $this->lock($project);
            $this->transition($locked, $to);
            $this->audit->log('projects.status', 'Project '.$locked->number.' moved to '.$to->value.'.', $locked);

            return $locked;
        });
    }

    /**
     * @param  array{category: string, description: string, quantity: string, unit_cost_cents: int, unit_price_cents: int, markup_bps: int}  $line
     */
    public function addEstimateLine(Project $project, array $line, int $contingencyBps): ProjectEstimate
    {
        return DB::transaction(function () use ($project, $line, $contingencyBps): ProjectEstimate {
            $locked = $this->lock($project);
            $latest = ProjectEstimate::query()->where('project_id', $locked->id)->orderByDesc('version')->lockForUpdate()->first();

            if (! $latest instanceof ProjectEstimate || $latest->locked_at !== null || $latest->status !== 'draft') {
                return $this->addEstimate($locked, [$line], $contingencyBps);
            }

            $total = Cents::line($line['unit_price_cents'], $line['quantity']);
            $sort = (int) ProjectEstimateLine::query()->where('project_estimate_id', $latest->id)->max('sort') + 1;
            $row = new ProjectEstimateLine([
                'category' => $line['category'],
                'description' => $line['description'],
                'quantity' => $line['quantity'],
                'unit_cost_cents' => $line['unit_cost_cents'],
                'unit_price_cents' => $line['unit_price_cents'],
                'markup_bps' => $line['markup_bps'],
                'line_total_cents' => $total,
                'sort' => $sort,
            ]);
            $row->setAttribute('project_estimate_id', $latest->id);
            $row->save();
            $subtotal = (int) ProjectEstimateLine::query()->where('project_estimate_id', $latest->id)->sum('line_total_cents');
            $contingency = intdiv($subtotal * max(0, $contingencyBps), 10000);
            $latest->setAttribute('contingency_bps', max(0, $contingencyBps));
            $latest->setAttribute('subtotal_cents', $subtotal);
            $latest->setAttribute('total_cents', $subtotal + $contingency);
            $latest->save();
            $locked->setAttribute('estimated_total_cents', $latest->total_cents);
            $locked->save();
            $this->audit->log('projects.estimate_line', 'A line was added to estimate v'.$latest->version.'.', $locked);

            return $latest;
        });
    }

    public function addPhase(Project $project, string $name, int $sequence, ?string $start, ?string $end, int $amountCents, string $status, int $percent): ProjectPhase
    {
        $phase = new ProjectPhase([
            'name' => $name,
            'sequence' => $sequence,
            'planned_amount_cents' => $amountCents,
            'status' => $status,
            'completion_percent' => $percent,
        ]);
        $phase->setAttribute('project_id', $project->id);
        $phase->setAttribute('planned_start', $start);
        $phase->setAttribute('planned_end', $end);
        $phase->save();
        $this->audit->log('projects.phase_added', 'Phase '.$name.' was added to '.$project->number.'.', $project);

        return $phase;
    }

    public function addMilestone(Project $project, ?ProjectPhase $phase, string $name, int $sequence, ?string $plannedOn, int $amountCents, string $status, int $percent, bool $billing): ProjectMilestone
    {
        if ($phase instanceof ProjectPhase && (int) $phase->getAttribute('project_id') !== (int) $project->id) {
            throw ValidationException::withMessages(['phase' => 'Choose a phase on this project.']);
        }

        $milestone = new ProjectMilestone([
            'name' => $name,
            'sequence' => $sequence,
            'planned_amount_cents' => $amountCents,
            'status' => $status,
            'completion_percent' => $percent,
            'billing_milestone' => $billing,
        ]);
        $milestone->setAttribute('project_id', $project->id);
        $milestone->setAttribute('project_phase_id', $phase?->id);
        $milestone->setAttribute('planned_on', $plannedOn);
        $milestone->save();
        $this->audit->log('projects.milestone_added', 'Milestone '.$name.' was added to '.$project->number.'.', $project);

        return $milestone;
    }

    public function submitChangeOrder(ChangeOrder $order): ChangeOrder
    {
        if ($order->status !== 'draft') {
            throw ValidationException::withMessages(['change_order' => 'Only a draft change order can be submitted.']);
        }

        $order->setAttribute('status', 'submitted');
        $order->save();
        $project = $this->projectOrFail($order->getAttribute('project_id'));
        $this->audit->log('projects.change_order_submitted', 'Change order '.$order->number.' was submitted.', $project);

        return $order;
    }

    public function rejectChangeOrder(ChangeOrder $order): ChangeOrder
    {
        if (! in_array($order->status, ['draft', 'submitted'], true)) {
            throw ValidationException::withMessages(['change_order' => 'This change order cannot be rejected.']);
        }

        $order->setAttribute('status', 'rejected');
        $order->save();
        $project = $this->projectOrFail($order->getAttribute('project_id'));
        $this->audit->log('projects.change_order_rejected', 'Change order '.$order->number.' was rejected.', $project);

        return $order;
    }

    public function requestDeposit(Project $project, int $amountCents, bool $refundable): ProjectDeposit
    {
        if ($amountCents < 1) {
            throw ValidationException::withMessages(['amount' => 'Enter the deposit amount.']);
        }

        $deposit = new ProjectDeposit([
            'amount_cents' => $amountCents,
            'status' => 'requested',
            'refundable' => $refundable,
        ]);
        $deposit->setAttribute('project_id', $project->id);
        $deposit->save();
        $this->audit->log('projects.deposit_requested', 'A deposit was requested on '.$project->number.'.', $project);

        return $deposit;
    }

    public function receiveDeposit(ProjectDeposit $deposit, string $method, ?string $reference): ProjectDeposit
    {
        if ($deposit->status !== 'requested') {
            throw ValidationException::withMessages(['deposit' => 'This deposit was already received.']);
        }

        $deposit->setAttribute('status', 'received');
        $deposit->setAttribute('method', $method);
        $deposit->setAttribute('reference', $reference);
        $deposit->save();
        $project = $this->projectOrFail($deposit->getAttribute('project_id'));
        $this->audit->log('projects.deposit_received', 'A deposit was received on '.$project->number.'.', $project);

        return $deposit;
    }

    public function importWorkOrderCosts(Project $project): int
    {
        $orderId = $project->getAttribute('source_work_order_id');

        if (! is_numeric($orderId)) {
            throw ValidationException::withMessages(['work_order' => 'This project is not linked to a job.']);
        }

        $added = 0;

        foreach (WorkOrderLaborEntry::query()->where('work_order_id', (int) $orderId)->orderBy('id')->get() as $labor) {
            if (ProjectCostEntry::query()->where('source_type', 'work_order_labor')->where('source_id', $labor->id)->exists()) {
                continue;
            }

            $description = is_string($labor->description) && $labor->description !== '' ? $labor->description : 'Job labor';
            $this->recordCost($project, 'labor', $description, '1', Cents::labor((int) $labor->minutes, (int) $labor->hourly_rate_cents), now()->toDateString(), 'work_order_labor', (int) $labor->id);
            $added++;
        }

        foreach (WorkOrderMaterialEntry::query()->where('work_order_id', (int) $orderId)->orderBy('id')->get() as $material) {
            if (ProjectCostEntry::query()->where('source_type', 'work_order_material')->where('source_id', $material->id)->exists()) {
                continue;
            }

            $this->recordCost($project, 'material', $material->description, (string) $material->quantity, (int) $material->unit_cost_cents, now()->toDateString(), 'work_order_material', (int) $material->id);
            $added++;
        }

        return $added;
    }

    /**
     * @return list<array{ulid: string, name: string, planned_cents: int, cost_cents: int, margin_percent: float|null}>
     */
    public function phaseProfitability(Project $project): array
    {
        /** @var array<int|string, int|string> $costs */
        $costs = ProjectCostEntry::query()
            ->where('project_id', $project->id)
            ->selectRaw('project_phase_id, SUM(total_cents) as cost')
            ->groupBy('project_phase_id')
            ->pluck('cost', 'project_phase_id')
            ->all();
        $rows = [];

        foreach (ProjectPhase::query()->where('project_id', $project->id)->orderBy('sequence')->orderBy('id')->get() as $phase) {
            $cost = (int) ($costs[$phase->id] ?? 0);
            $rows[] = [
                'ulid' => $phase->ulid,
                'name' => $phase->name,
                'planned_cents' => (int) $phase->planned_amount_cents,
                'cost_cents' => $cost,
                'margin_percent' => Cents::marginPercent((int) $phase->planned_amount_cents, $cost),
            ];
        }

        return $rows;
    }

    /**
     * @return list<ProjectDeposit>
     */
    public function depositsForCredit(Project $project, int $maximumCents): array
    {
        if ($maximumCents < 1) {
            return [];
        }

        $chosen = [];
        $credit = 0;

        foreach (ProjectDeposit::query()->where('project_id', $project->id)->where('status', 'received')->whereNull('service_invoice_id')->orderBy('id')->get() as $deposit) {
            if ($credit + (int) $deposit->amount_cents > $maximumCents) {
                continue;
            }

            $chosen[] = $deposit;
            $credit += (int) $deposit->amount_cents;
        }

        return $chosen;
    }

    /**
     * @param  list<ProjectDeposit>  $deposits
     */
    public function markDepositsApplied(array $deposits, ServiceInvoice $invoice): void
    {
        foreach ($deposits as $deposit) {
            $deposit->setAttribute('service_invoice_id', $invoice->id);
            $deposit->save();
        }
    }

    private function transition(Project $project, ProjectStatus $to): void
    {
        $from = $project->status;

        if (! in_array($to, $this->destinations($from), true)) {
            throw ValidationException::withMessages([
                'status' => 'A project cannot move from '.$from->value.' to '.$to->value.'. Nothing was saved.',
            ]);
        }

        $project->setAttribute('status', $to);
        $project->save();
    }

    private function phaseOnProject(Project $project, ?int $phaseId): ?ProjectPhase
    {
        if ($phaseId === null) {
            return null;
        }

        $phase = ProjectPhase::query()->whereKey($phaseId)->where('project_id', $project->id)->first();

        if (! $phase instanceof ProjectPhase) {
            throw ValidationException::withMessages(['phase' => 'Choose a phase on this project.']);
        }

        return $phase;
    }

    private function replacementScope(Equipment $equipment): string
    {
        $reasons = is_array($equipment->replacement_reasons) ? $equipment->replacement_reasons : [];
        $scope = 'Recommended replacement for '.$equipment->manufacturer.' '.$equipment->model;
        $lines = ReplacementReasonText::lines($reasons);

        if ($lines !== []) {
            $scope .= "\n".implode("\n", $lines);
        }

        return $scope;
    }
}
