<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Enums\ProjectStatus;
use App\Enums\ServiceInvoiceStatus;
use App\Enums\WorkOrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\ApproveChangeOrderRequest;
use App\Http\Requests\App\ApproveProjectEstimateRequest;
use App\Http\Requests\App\MoveProjectRequest;
use App\Http\Requests\App\ReceiveProjectDepositRequest;
use App\Http\Requests\App\StoreChangeOrderRequest;
use App\Http\Requests\App\StoreProjectCostRequest;
use App\Http\Requests\App\StoreProjectDepositRequest;
use App\Http\Requests\App\StoreProjectEstimateRequest;
use App\Http\Requests\App\StoreProjectInvoiceRequest;
use App\Http\Requests\App\StoreProjectMilestoneRequest;
use App\Http\Requests\App\StoreProjectPhaseRequest;
use App\Http\Requests\App\StoreProjectRequest;
use App\Models\Activity;
use App\Models\ChangeOrder;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Equipment;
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
use App\Services\Operations\CommercialDocuments;
use App\Services\Operations\ProjectWorkflow;
use App\Services\SettingsResolver;
use App\Support\Projects\ProjectMoney;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class ProjectController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Project::class);
        $status = $request->string('status')->toString();
        $customer = $request->string('customer')->toString();
        $search = $request->string('search')->toString();
        $from = $this->day($request, 'date_from');
        $to = $this->day($request, 'date_to');
        $sort = $request->string('sort')->toString();
        $direction = $request->string('direction')->toString() === 'asc' ? 'asc' : 'desc';
        $sortable = ['number', 'title', 'status', 'start_date', 'estimated_total_cents'];

        if (! in_array($sort, $sortable, true)) {
            $sort = '';
        }

        $projects = Project::query()
            ->with('customer:id,ulid,name')
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($customer !== '', fn ($query) => $query->whereHas('customer', fn ($customers) => $customers->where('ulid', $customer)))
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($inner) use ($search): void {
                    $inner->where('number', 'like', '%'.$search.'%')
                        ->orWhere('title', 'like', '%'.$search.'%')
                        ->orWhereHas('customer', fn ($customers) => $customers->where('name', 'like', '%'.$search.'%'));
                });
            })
            ->when($from !== '', fn ($query) => $query->whereRaw('coalesce(start_date, date(created_at)) >= ?', [$from]))
            ->when($to !== '', fn ($query) => $query->whereRaw('coalesce(start_date, date(created_at)) <= ?', [$to]))
            ->when($sort === '', fn ($query) => $query->orderByDesc('id'))
            ->when($sort !== '', fn ($query) => $query->orderBy($sort, $direction)->orderByDesc('id'))
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Project $project): array => [
                'ulid' => $project->ulid,
                'number' => $project->number,
                'title' => $project->title,
                'customer' => $project->customer?->name,
                'status' => $project->status->value,
                'status_label' => $this->statusLabel($project->status->value),
                'estimated_total_cents' => $project->estimated_total_cents,
            ]);

        return Inertia::render('App/Projects/Index', [
            'projects' => $projects,
            'filters' => [
                'status' => $status,
                'customer' => $customer,
                'search' => $search,
                'date_from' => $from,
                'date_to' => $to,
                'sort' => $sort,
                'direction' => $sort === '' ? '' : $direction,
            ],
            'customers' => Customer::query()->orderBy('name')->get(['ulid', 'name']),
            'statuses' => $this->statusOptions(),
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', Project::class);

        return Inertia::render('App/Projects/Create', [
            'customers' => Customer::query()->orderBy('name')->get(['ulid', 'name']),
            'locations' => Location::query()->with('customer:id,ulid')->orderBy('label')->get()->map(fn (Location $location): array => [
                'ulid' => $location->ulid,
                'name' => (string) $location->label,
                'customer_ulid' => $location->customer?->ulid,
            ])->values(),
        ]);
    }

    public function store(StoreProjectRequest $request, ProjectWorkflow $workflow): RedirectResponse
    {
        $customer = Customer::query()->where('ulid', $request->string('customer_ulid')->toString())->firstOrFail();
        $locationUlid = $request->string('location_ulid')->toString();
        $location = $locationUlid === '' ? null : Location::query()->where('ulid', $locationUlid)->first();
        $project = $workflow->createManual(
            $this->company($request),
            $customer,
            $location instanceof Location ? $location : null,
            $request->string('title')->toString(),
            $request->string('scope')->toString() ?: null,
            $request->string('start_date')->toString() ?: null,
            $request->string('end_date')->toString() ?: null,
            $this->user($request),
        );

        return redirect()->route('app.projects.show', $project)->with('success', 'Project '.$project->number.' was created.');
    }

    public function show(Request $request, Project $project, ProjectWorkflow $workflow, SettingsResolver $settings): Response
    {
        $this->authorize('view', $project);
        $user = $this->user($request);
        $company = $this->company($request);
        $project->load([
            'customer:id,ulid,name',
            'location:id,ulid,name',
            'estimates.lines',
            'phases',
            'milestones',
            'costs',
            'changeOrders',
            'deposits',
            'invoices',
            'adjustments',
        ]);
        $profit = $user->can('profitability', $project) ? $workflow->profitability($project) : null;

        return Inertia::render('App/Projects/Show', [
            'tab' => $this->tab($request->string('tab')->toString()),
            'project' => [
                'ulid' => $project->ulid,
                'number' => $project->number,
                'title' => $project->title,
                'scope' => $project->scope,
                'status' => $project->status->value,
                'status_label' => $this->statusLabel($project->status->value),
                'origin' => $project->origin,
                'customer' => $project->customer?->name,
                'location' => $project->location?->name,
                'start_date' => $project->start_date?->toDateString(),
                'end_date' => $project->end_date?->toDateString(),
                'estimated_total_cents' => $project->estimated_total_cents,
                'approved_budget_cents' => $project->approved_budget_cents,
                'current_budget_cents' => $workflow->currentBudget($project),
                'billed_cents' => (int) $project->invoices->where('status', '!=', ServiceInvoiceStatus::Void)->sum('total_cents'),
                'over_budget' => $profit['over_budget'] ?? false,
            ],
            'moves' => array_values(array_map(fn (ProjectStatus $status): array => [
                'value' => $status->value,
                'label' => $this->statusLabel($status->value),
            ], array_filter(
                $workflow->destinations($project->status),
                fn (ProjectStatus $status): bool => $this->canMove($user, $project, $status),
            ))),
            'estimates' => $project->estimates->sortBy('version')->values()->map(fn (ProjectEstimate $estimate): array => [
                'ulid' => $estimate->ulid,
                'version' => $estimate->version,
                'status' => $estimate->status,
                'contingency_bps' => $estimate->contingency_bps,
                'subtotal_cents' => $estimate->subtotal_cents,
                'total_cents' => $estimate->total_cents,
                'approved_by_name' => $estimate->approved_by_name,
                'approved_at' => $estimate->approved_at?->toDateTimeString(),
                'locked' => $estimate->locked_at !== null,
                'lines' => $estimate->lines->sortBy('sort')->values()->map(fn (ProjectEstimateLine $line): array => [
                    'category' => $line->category,
                    'description' => $line->description,
                    'quantity' => (string) $line->quantity,
                    'unit_cost_cents' => $line->unit_cost_cents,
                    'unit_price_cents' => $line->unit_price_cents,
                    'markup_bps' => $line->markup_bps,
                    'line_total_cents' => $line->line_total_cents,
                ])->all(),
            ])->all(),
            'phases' => $project->phases->sortBy('sequence')->values()->map(fn (ProjectPhase $phase): array => [
                'ulid' => $phase->ulid,
                'name' => $phase->name,
                'sequence' => $phase->sequence,
                'planned_start' => $phase->planned_start?->toDateString(),
                'planned_end' => $phase->planned_end?->toDateString(),
                'planned_amount_cents' => $phase->planned_amount_cents,
                'status' => $phase->status,
                'completion_percent' => $phase->completion_percent,
            ])->all(),
            'milestones' => $project->milestones->sortBy('sequence')->values()->map(fn (ProjectMilestone $milestone): array => [
                'ulid' => $milestone->ulid,
                'name' => $milestone->name,
                'sequence' => $milestone->sequence,
                'planned_on' => $milestone->planned_on?->toDateString(),
                'planned_amount_cents' => $milestone->planned_amount_cents,
                'status' => $milestone->status,
                'completion_percent' => $milestone->completion_percent,
                'billing_milestone' => $milestone->billing_milestone,
            ])->all(),
            'costs' => $project->costs->sortByDesc('id')->values()->map(function (ProjectCostEntry $cost) use ($project): array {
                $phase = $project->phases->firstWhere('id', $cost->getAttribute('project_phase_id'));

                return [
                    'ulid' => $cost->ulid,
                    'category' => $cost->category,
                    'description' => $cost->description,
                    'quantity' => (string) $cost->quantity,
                    'unit_cost_cents' => $cost->unit_cost_cents,
                    'total_cents' => $cost->total_cents,
                    'spent_on' => $cost->spent_on?->toDateString(),
                    'phase' => $phase instanceof ProjectPhase ? $phase->name : null,
                    'source' => $cost->source_type,
                ];
            })->all(),
            'change_orders' => $project->changeOrders->sortByDesc('id')->values()->map(fn (ChangeOrder $order): array => [
                'ulid' => $order->ulid,
                'number' => $order->number,
                'description' => $order->description,
                'amount_delta_cents' => $order->amount_delta_cents,
                'status' => $order->status,
                'approved_by_name' => $order->approved_by_name,
            ])->all(),
            'adjustments' => $project->adjustments->map(fn (ProjectBudgetAdjustment $adjustment): array => [
                'reason' => $adjustment->reason,
                'amount_delta_cents' => $adjustment->amount_delta_cents,
                'budget_after_cents' => $adjustment->budget_after_cents,
            ])->values()->all(),
            'deposits' => $project->deposits->sortByDesc('id')->values()->map(fn (ProjectDeposit $deposit): array => [
                'ulid' => $deposit->ulid,
                'amount_cents' => $deposit->amount_cents,
                'status' => $deposit->status,
                'method' => $deposit->method,
                'reference' => $deposit->reference,
                'refundable' => $deposit->refundable,
                'applied' => $deposit->getAttribute('service_invoice_id') !== null,
            ])->all(),
            'deposit_balance_cents' => (int) $project->deposits->where('status', 'received')->whereNull('service_invoice_id')->sum('amount_cents'),
            'invoices' => $project->invoices->sortByDesc('id')->values()->map(fn (ServiceInvoice $invoice): array => [
                'ulid' => $invoice->ulid,
                'number' => $invoice->number,
                'type' => (string) $invoice->getAttribute('invoice_type'),
                'status' => $invoice->status->value,
                'total_cents' => $invoice->total_cents,
            ])->all(),
            'profitability' => $profit,
            'phases_profit' => $user->can('profitability', $project) ? $workflow->phaseProfitability($project) : [],
            'history' => Activity::query()
                ->where('subject_type', $project->getMorphClass())
                ->where('subject_id', $project->id)
                ->where('company_id', $project->company_id)
                ->latest('id')
                ->limit(30)
                ->get(['description', 'created_at'])
                ->map(fn (Activity $row): array => [
                    'description' => (string) $row->description,
                    'at' => $row->created_at?->toDateTimeString(),
                ])->all(),
            'categories' => ProjectMoney::categories($company),
            'defaults' => [
                'markup_bps' => $settings->integer($company, 'projects.default_markup_bps'),
                'contingency_bps' => $settings->integer($company, 'projects.default_contingency_bps'),
                'retainage_bps' => $settings->integer($company, 'projects.retainage_bps'),
                'over_budget_percent' => $settings->integer($company, 'projects.over_budget_threshold_percent'),
            ],
            'abilities' => [
                'update' => $user->can('update', $project),
                'approve' => $user->can('approve', $project),
                'cancel' => $user->can('cancel', $project),
                'estimate' => $user->can('estimate', $project),
                'change' => $user->can('changeOrder', $project),
                'approve_change' => $user->can('approveChange', $project),
                'cost' => $user->can('addCost', $project),
                'deposit' => $user->can('deposit', $project),
                'invoice' => $user->can('invoice', $project),
                'send' => $user->can('sendInvoice', $project),
                'profit' => $user->can('profitability', $project),
                'linked_job' => is_numeric($project->getAttribute('source_work_order_id')),
            ],
        ]);
    }

    public function move(MoveProjectRequest $request, Project $project, ProjectWorkflow $workflow): RedirectResponse
    {
        $status = ProjectStatus::from($request->string('status')->toString());
        $this->authorize($this->moveAbility($status), $project);
        $workflow->move($project, $status);

        return back()->with('success', 'Project is now '.$this->statusLabel($status->value).'.');
    }

    public function storeEstimate(StoreProjectEstimateRequest $request, Project $project, ProjectWorkflow $workflow, SettingsResolver $settings): RedirectResponse
    {
        $company = $this->company($request);
        $workflow->addEstimateLine($project, [
            'category' => $request->string('category')->toString(),
            'description' => $request->string('description')->toString(),
            'quantity' => $request->string('quantity')->toString(),
            'unit_cost_cents' => ProjectMoney::cents($request->string('unit_cost')->toString()),
            'unit_price_cents' => ProjectMoney::cents($request->string('unit_price')->toString()),
            'markup_bps' => $settings->integer($company, 'projects.default_markup_bps'),
        ], $settings->integer($company, 'projects.default_contingency_bps'));

        return back()->with('success', 'Estimate line saved.');
    }

    public function approveEstimate(ApproveProjectEstimateRequest $request, Project $project, ProjectEstimate $estimate, ProjectWorkflow $workflow): RedirectResponse
    {
        $workflow->approveEstimate($estimate, $request->string('approved_by_name')->toString());

        return back()->with('success', 'The baseline is locked.');
    }

    public function storePhase(StoreProjectPhaseRequest $request, Project $project, ProjectWorkflow $workflow): RedirectResponse
    {
        $workflow->addPhase(
            $project,
            $request->string('name')->toString(),
            $request->integer('sequence'),
            $request->string('planned_start')->toString() ?: null,
            $request->string('planned_end')->toString() ?: null,
            ProjectMoney::cents($request->string('amount')->toString()),
            $request->string('status')->toString(),
            $request->integer('completion_percent'),
        );

        return back()->with('success', 'Phase added.');
    }

    public function storeMilestone(StoreProjectMilestoneRequest $request, Project $project, ProjectWorkflow $workflow): RedirectResponse
    {
        $phaseUlid = $request->string('phase_ulid')->toString();
        $phase = $phaseUlid === '' ? null : $project->phases()->where('ulid', $phaseUlid)->first();

        if ($phaseUlid !== '' && ! $phase instanceof ProjectPhase) {
            throw ValidationException::withMessages(['phase_ulid' => 'Choose a phase on this project.']);
        }

        $workflow->addMilestone(
            $project,
            $phase,
            $request->string('name')->toString(),
            $request->integer('sequence'),
            $request->string('planned_on')->toString() ?: null,
            ProjectMoney::cents($request->string('amount')->toString()),
            $request->string('status')->toString(),
            $request->integer('completion_percent'),
            $request->boolean('billing_milestone'),
        );

        return back()->with('success', 'Milestone added.');
    }

    public function storeCost(StoreProjectCostRequest $request, Project $project, ProjectWorkflow $workflow): RedirectResponse
    {
        $phaseUlid = $request->string('phase_ulid')->toString();
        $phase = $phaseUlid === '' ? null : $project->phases()->where('ulid', $phaseUlid)->first();

        if ($phaseUlid !== '' && ! $phase instanceof ProjectPhase) {
            throw ValidationException::withMessages(['phase_ulid' => 'Choose a phase on this project.']);
        }

        $workflow->recordCost(
            $project,
            $request->string('category')->toString(),
            $request->string('description')->toString(),
            $request->string('quantity')->toString(),
            ProjectMoney::cents($request->string('unit_cost')->toString()),
            $request->string('spent_on')->toString(),
            null,
            null,
            $phase?->id,
        );

        return back()->with('success', 'Cost added.');
    }

    public function importCosts(Request $request, Project $project, ProjectWorkflow $workflow): RedirectResponse
    {
        $this->authorize('addCost', $project);
        $added = $workflow->importWorkOrderCosts($project);

        return back()->with('success', $added === 0 ? 'Those job costs are already on the project.' : 'Job costs were added.');
    }

    public function storeChangeOrder(StoreChangeOrderRequest $request, Project $project, ProjectWorkflow $workflow): RedirectResponse
    {
        $workflow->addChangeOrder($project, $request->string('description')->toString(), ProjectMoney::signedCents($request->string('amount')->toString()));

        return back()->with('success', 'Change order drafted.');
    }

    public function submitChangeOrder(Request $request, Project $project, ChangeOrder $changeOrder, ProjectWorkflow $workflow): RedirectResponse
    {
        $this->authorize('changeOrder', $project);
        $workflow->submitChangeOrder($changeOrder);

        return back()->with('success', $changeOrder->number.' was submitted.');
    }

    public function approveChangeOrder(ApproveChangeOrderRequest $request, Project $project, ChangeOrder $changeOrder, ProjectWorkflow $workflow): RedirectResponse
    {
        $workflow->approveChangeOrder($changeOrder, $request->string('approved_by_name')->toString());

        return back()->with('success', $changeOrder->number.' was approved.');
    }

    public function rejectChangeOrder(Request $request, Project $project, ChangeOrder $changeOrder, ProjectWorkflow $workflow): RedirectResponse
    {
        $this->authorize('approveChange', $project);
        $workflow->rejectChangeOrder($changeOrder);

        return back()->with('success', $changeOrder->number.' was rejected.');
    }

    public function storeDeposit(StoreProjectDepositRequest $request, Project $project, ProjectWorkflow $workflow): RedirectResponse
    {
        $workflow->requestDeposit($project, ProjectMoney::cents($request->string('amount')->toString()), $request->boolean('refundable'));

        return back()->with('success', 'Deposit requested.');
    }

    public function receiveDeposit(ReceiveProjectDepositRequest $request, Project $project, ProjectDeposit $deposit, ProjectWorkflow $workflow): RedirectResponse
    {
        $workflow->receiveDeposit($deposit, $request->string('method')->toString(), $request->string('reference')->toString() ?: null);

        return back()->with('success', 'Deposit received.');
    }

    public function storeInvoice(StoreProjectInvoiceRequest $request, Project $project, ProjectWorkflow $workflow, CommercialDocuments $documents, SettingsResolver $settings): RedirectResponse
    {
        $company = $this->company($request);
        $gross = ProjectMoney::cents($request->string('amount')->toString());
        $retainage = intdiv($gross * max(0, $settings->integer($company, 'projects.retainage_bps')), 10000);
        $net = $gross - $retainage;
        $deposits = $workflow->depositsForCredit($project, $net);
        $credit = array_sum(array_map(static fn (ProjectDeposit $deposit): int => (int) $deposit->amount_cents, $deposits));
        $bill = $net - $credit;

        if ($bill < 1) {
            throw ValidationException::withMessages(['amount' => 'Nothing is left to bill after retainage and deposits. Nothing was saved.']);
        }

        $milestoneUlid = $request->string('milestone_ulid')->toString();
        $milestone = $milestoneUlid === '' ? null : $project->milestones()->where('ulid', $milestoneUlid)->first();

        if ($milestoneUlid !== '' && ! $milestone instanceof ProjectMilestone) {
            throw ValidationException::withMessages(['milestone_ulid' => 'Choose a milestone on this project.']);
        }

        $description = ucfirst($request->string('type')->toString()).' billing';

        if ($milestone instanceof ProjectMilestone) {
            $description .= ' for '.$milestone->name;
        }

        if ($retainage > 0) {
            $description .= '. Retainage held $'.number_format($retainage / 100, 2, '.', '');
        }

        if ($credit > 0) {
            $description .= '. Deposit applied $'.number_format($credit / 100, 2, '.', '');
        }

        $line = [
            'description' => $description,
            'quantity' => '1',
            'unit_price_cents' => $bill,
        ];

        if ($milestone instanceof ProjectMilestone) {
            $line['milestone_id'] = $milestone->id;
        }

        $invoice = $documents->invoiceProject($project, [$line], $request->string('type')->toString());
        $workflow->markDepositsApplied($deposits, $invoice);

        return back()->with('success', 'Invoice '.$invoice->number.' was created.');
    }

    public function sendInvoice(Request $request, Project $project, ServiceInvoice $invoice, CommercialDocuments $documents): RedirectResponse
    {
        $this->authorize('sendInvoice', $project);

        if ((int) $invoice->getAttribute('project_id') !== (int) $project->id) {
            abort(404);
        }

        $documents->sendInvoice($invoice);

        return back()->with('success', 'Invoice '.$invoice->number.' was sent.');
    }

    public function convertWorkOrder(Request $request, WorkOrder $workOrder, ProjectWorkflow $workflow): RedirectResponse
    {
        $this->authorize('view', $workOrder);
        $this->authorize('create', Project::class);

        if ($workOrder->status !== WorkOrderStatus::Completed) {
            throw ValidationException::withMessages(['work_order' => 'Finish the job before converting it.']);
        }

        $existing = Project::query()->where('source_type', 'work_order')->where('source_id', $workOrder->id)->first();

        if ($existing instanceof Project) {
            return $this->alreadyConverted($existing);
        }

        $project = $workflow->convertFromWorkOrder($workOrder, $this->user($request), $workOrder->title);

        if (! $project->wasRecentlyCreated) {
            return $this->alreadyConverted($project);
        }

        return redirect()->route('app.projects.show', $project)->with('success', 'Project '.$project->number.' was created.');
    }

    public function convertEquipment(Request $request, Equipment $equipment, ProjectWorkflow $workflow): RedirectResponse
    {
        $this->authorize('view', $equipment);
        $this->authorize('create', Project::class);

        if ((string) $equipment->getAttribute('replacement_flag') !== 'recommended') {
            throw ValidationException::withMessages(['equipment' => 'Only a unit flagged Recommended can become a replacement proposal.']);
        }

        $existing = Project::query()->where('source_type', 'equipment')->where('source_id', $equipment->id)->first();

        if ($existing instanceof Project) {
            return $this->alreadyConverted($existing);
        }

        $project = $workflow->convertFromEquipment($equipment, $this->user($request), 'Replacement proposal');

        if (! $project->wasRecentlyCreated) {
            return $this->alreadyConverted($project);
        }

        return redirect()->route('app.projects.show', $project)->with('success', 'Project '.$project->number.' was created.');
    }

    private function alreadyConverted(Project $project): RedirectResponse
    {
        return back()->with('project', [
            'message' => 'This is already a project.',
            'href' => '/app/projects/'.$project->ulid,
            'number' => $project->number,
        ]);
    }

    private function canMove(User $user, Project $project, ProjectStatus $status): bool
    {
        return $user->can($this->moveAbility($status), $project);
    }

    private function moveAbility(ProjectStatus $status): string
    {
        return match ($status) {
            ProjectStatus::Canceled => 'cancel',
            ProjectStatus::Approved => 'approve',
            default => 'update',
        };
    }

    private function tab(string $tab): string
    {
        return in_array($tab, ['overview', 'estimates', 'phases', 'costs', 'changes', 'deposits', 'invoices', 'profit', 'history'], true) ? $tab : 'overview';
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function statusOptions(): array
    {
        return array_map(fn (ProjectStatus $status): array => [
            'value' => $status->value,
            'label' => $this->statusLabel($status->value),
        ], ProjectStatus::cases());
    }

    private function day(Request $request, string $key): string
    {
        $value = $request->string($key)->toString();

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts) !== 1) {
            return '';
        }

        return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) ? $value : '';
    }

    private function statusLabel(string $status): string
    {
        return match ($status) {
            'draft' => 'Draft',
            'estimating' => 'Estimating',
            'proposed' => 'Proposed',
            'approved' => 'Approved',
            'in_progress' => 'In progress',
            'on_hold' => 'On hold',
            'completed' => 'Completed',
            'canceled' => 'Canceled',
            default => 'Unknown',
        };
    }

    private function company(Request $request): Company
    {
        $company = Company::query()->find($this->user($request)->company_id);

        if (! $company instanceof Company) {
            abort(404);
        }

        return $company;
    }

    private function user(Request $request): User
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(403);
        }

        return $user;
    }
}
