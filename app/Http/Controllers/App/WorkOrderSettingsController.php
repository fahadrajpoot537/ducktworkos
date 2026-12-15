<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\App\ChecklistTemplateRequest;
use App\Http\Requests\App\LaborRateRequest;
use App\Http\Requests\App\WorkOrderJobSettingsRequest;
use App\Http\Requests\App\WorkOrderPriorityRequest;
use App\Http\Requests\App\WorkOrderTypeRequest;
use App\Models\ChecklistTemplate;
use App\Models\ChecklistTemplateItem;
use App\Models\Company;
use App\Models\EquipmentType;
use App\Models\LaborRate;
use App\Models\User;
use App\Models\WorkOrderPriority;
use App\Models\WorkOrderType;
use App\Services\SettingsResolver;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class WorkOrderSettingsController extends Controller
{
    public function index(Request $request, SettingsResolver $settings): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        abort_unless(
            $user->can('viewAny', WorkOrderType::class)
            || $user->can('viewAny', LaborRate::class)
            || $user->can('viewAny', ChecklistTemplate::class)
            || $user->can('billing-settings.manage'),
            403,
        );

        $company = Company::query()->findOrFail($user->company_id);
        $types = WorkOrderType::query()->orderBy('name')->get(['id', 'ulid', 'name', 'slug', 'history_event_type', 'is_active']);
        $priorities = WorkOrderPriority::query()->orderBy('rank')->get(['ulid', 'name', 'slug', 'rank', 'is_active']);
        $rates = LaborRate::query()->orderBy('name')->get(['ulid', 'name', 'hourly_rate_cents', 'is_default', 'is_active']);
        $equipment = EquipmentType::query()->orderBy('name')->get(['id', 'ulid', 'name']);
        $templates = ChecklistTemplate::query()
            ->with(['items' => fn ($query) => $query->orderBy('sort')->orderBy('id')])
            ->orderBy('name')
            ->get();
        $typeUlids = [];
        $equipmentUlids = [];

        foreach ($types as $type) {
            $typeUlids[$type->id] = $type->ulid;
        }

        foreach ($equipment as $type) {
            $equipmentUlids[$type->id] = $type->ulid;
        }

        $notifications = $settings->booleanMap($company, 'work_orders.notifications');

        return Inertia::render('App/Settings/WorkOrders', [
            'abilities' => [
                'types' => $user->can('viewAny', WorkOrderType::class),
                'rates' => $user->can('viewAny', LaborRate::class),
                'checklists' => $user->can('viewAny', ChecklistTemplate::class),
                'billing' => $user->can('billing-settings.manage'),
            ],
            'types' => $types->map(fn (WorkOrderType $type): array => [
                'ulid' => $type->ulid,
                'name' => $type->name,
                'slug' => $type->slug,
                'history_event_type' => $type->history_event_type,
                'is_active' => $type->is_active,
            ])->values()->all(),
            'priorities' => $priorities->map(fn (WorkOrderPriority $priority): array => [
                'ulid' => $priority->ulid,
                'name' => $priority->name,
                'slug' => $priority->slug,
                'rank' => $priority->rank,
                'is_active' => $priority->is_active,
            ])->values()->all(),
            'rates' => $rates->map(fn (LaborRate $rate): array => [
                'ulid' => $rate->ulid,
                'name' => $rate->name,
                'hourly_rate_cents' => $rate->hourly_rate_cents,
                'is_default' => $rate->is_default,
                'is_active' => $rate->is_active,
            ])->values()->all(),
            'equipment_types' => $equipment->map(fn (EquipmentType $type): array => [
                'ulid' => $type->ulid,
                'name' => $type->name,
            ])->values()->all(),
            'templates' => $templates->map(function (ChecklistTemplate $template) use ($typeUlids, $equipmentUlids): array {
                $typeId = $template->getAttribute('work_order_type_id');
                $equipmentId = $template->getAttribute('equipment_type_id');

                return [
                    'ulid' => $template->ulid,
                    'name' => $template->name,
                    'slug' => $template->slug,
                    'work_order_type_ulid' => is_numeric($typeId) ? ($typeUlids[(int) $typeId] ?? '') : '',
                    'equipment_type_ulid' => is_numeric($equipmentId) ? ($equipmentUlids[(int) $equipmentId] ?? '') : '',
                    'is_active' => $template->is_active,
                    'items' => $template->items->map(fn (ChecklistTemplateItem $item): array => [
                        'label' => $item->label,
                        'item_type' => $item->item_type,
                        'is_required' => $item->is_required,
                        'sort' => $item->sort,
                    ])->values()->all(),
                ];
            })->values()->all(),
            'settings' => [
                'tax_rate_bps' => $settings->integer($company, 'work_orders.tax_rate_bps'),
                'availability_policy' => $settings->text($company, 'work_orders.availability_policy'),
                'notifications' => [
                    'job_scheduled' => $notifications['job_scheduled'] ?? false,
                    'job_assigned' => $notifications['job_assigned'] ?? false,
                    'quote_sent' => $notifications['quote_sent'] ?? false,
                    'invoice_sent' => $notifications['invoice_sent'] ?? false,
                ],
            ],
        ]);
    }

    public function storeType(WorkOrderTypeRequest $request, AuditLogger $audit): RedirectResponse
    {
        $type = WorkOrderType::query()->create($request->safe()->only(['name', 'slug', 'history_event_type', 'is_active']));
        $audit->log('work_order_types.created', 'Added a job type.', $type);

        return back()->with('success', 'Saved.');
    }

    public function updateType(WorkOrderTypeRequest $request, WorkOrderType $workOrderType, AuditLogger $audit): RedirectResponse
    {
        $workOrderType->update($request->safe()->only(['name', 'slug', 'history_event_type', 'is_active']));
        $audit->log('work_order_types.updated', 'Updated a job type.', $workOrderType);

        return back()->with('success', 'Saved.');
    }

    public function storePriority(WorkOrderPriorityRequest $request, AuditLogger $audit): RedirectResponse
    {
        $priority = WorkOrderPriority::query()->create($request->safe()->only(['name', 'slug', 'rank', 'is_active']));
        $audit->log('work_order_priorities.created', 'Added a job priority.', $priority);

        return back()->with('success', 'Saved.');
    }

    public function updatePriority(WorkOrderPriorityRequest $request, WorkOrderPriority $workOrderPriority, AuditLogger $audit): RedirectResponse
    {
        $workOrderPriority->update($request->safe()->only(['name', 'slug', 'rank', 'is_active']));
        $audit->log('work_order_priorities.updated', 'Updated a job priority.', $workOrderPriority);

        return back()->with('success', 'Saved.');
    }

    public function storeRate(LaborRateRequest $request, AuditLogger $audit): RedirectResponse
    {
        $rate = DB::transaction(function () use ($request): LaborRate {
            $rate = LaborRate::query()->create($request->safe()->only(['name', 'hourly_rate_cents', 'is_default', 'is_active']));
            $this->keepOneDefault($rate);

            return $rate;
        });
        $audit->log('labor_rates.created', 'Added a labor rate.', $rate);

        return back()->with('success', 'Saved.');
    }

    public function updateRate(LaborRateRequest $request, LaborRate $laborRate, AuditLogger $audit): RedirectResponse
    {
        DB::transaction(function () use ($request, $laborRate): void {
            $laborRate->update($request->safe()->only(['name', 'hourly_rate_cents', 'is_default', 'is_active']));
            $this->keepOneDefault($laborRate);
        });
        $audit->log('labor_rates.updated', 'Updated a labor rate.', $laborRate);

        return back()->with('success', 'Saved.');
    }

    public function storeChecklist(ChecklistTemplateRequest $request, AuditLogger $audit): RedirectResponse
    {
        $template = DB::transaction(function () use ($request): ChecklistTemplate {
            $template = new ChecklistTemplate($request->safe()->only(['name', 'slug', 'is_active']));
            $this->attachChecklistTargets($template, $request);
            $template->save();
            $this->replaceItems($template, $request);

            return $template;
        });
        $audit->log('checklist_templates.created', 'Added a checklist template.', $template);

        return back()->with('success', 'Saved.');
    }

    public function updateChecklist(ChecklistTemplateRequest $request, ChecklistTemplate $checklistTemplate, AuditLogger $audit): RedirectResponse
    {
        DB::transaction(function () use ($request, $checklistTemplate): void {
            $checklistTemplate->fill($request->safe()->only(['name', 'slug', 'is_active']));
            $this->attachChecklistTargets($checklistTemplate, $request);
            $checklistTemplate->save();
            $checklistTemplate->items()->delete();
            $this->replaceItems($checklistTemplate, $request);
        });
        $audit->log('checklist_templates.updated', 'Updated a checklist template.', $checklistTemplate);

        return back()->with('success', 'Saved.');
    }

    public function updateSettings(WorkOrderJobSettingsRequest $request, SettingsResolver $settings, AuditLogger $audit): RedirectResponse
    {
        $user = $request->user();
        $company = $user instanceof User ? Company::query()->find($user->company_id) : null;
        abort_unless($company instanceof Company, 403);

        $billing = $request->exists('tax_rate_bps');
        $mail = $request->exists('notifications');

        if (! $billing && ! $mail) {
            throw ValidationException::withMessages(['tax_rate_bps' => 'Choose the settings to save.']);
        }

        if ($billing) {
            abort_unless($user->can('billing-settings.manage'), 403);
            $settings->putCompany($company, 'work_orders.tax_rate_bps', $request->integer('tax_rate_bps'));
            $settings->putCompany($company, 'work_orders.availability_policy', $request->string('availability_policy')->toString());
        }

        if ($mail) {
            abort_unless($user->can('create', WorkOrderType::class), 403);
            $settings->putCompany($company, 'work_orders.notifications', $request->input('notifications'));
        }

        $audit->log('work_orders.settings_updated', 'Updated job settings.', $company);

        return back()->with('success', 'Saved.');
    }

    private function keepOneDefault(LaborRate $rate): void
    {
        if (! $rate->is_default) {
            return;
        }

        LaborRate::query()->whereKeyNot($rate->id)->update(['is_default' => false]);
    }

    private function attachChecklistTargets(ChecklistTemplate $template, ChecklistTemplateRequest $request): void
    {
        $typeUlid = $request->string('work_order_type_ulid')->toString();
        $equipmentUlid = $request->string('equipment_type_ulid')->toString();
        $type = $typeUlid === '' ? null : WorkOrderType::query()->where('ulid', $typeUlid)->first();
        $equipment = $equipmentUlid === '' ? null : EquipmentType::query()->where('ulid', $equipmentUlid)->first();
        $template->setAttribute('work_order_type_id', $type?->id);
        $template->setAttribute('equipment_type_id', $equipment?->id);
    }

    private function replaceItems(ChecklistTemplate $template, ChecklistTemplateRequest $request): void
    {
        /** @var list<array{label: string, item_type: string, is_required?: bool, sort: int}> $items */
        $items = $request->validated('items');

        foreach ($items as $item) {
            $row = new ChecklistTemplateItem([
                'label' => $item['label'],
                'item_type' => $item['item_type'],
                'is_required' => (bool) ($item['is_required'] ?? false),
                'sort' => $item['sort'],
            ]);
            $row->setAttribute('checklist_template_id', $template->id);
            $row->save();
        }
    }
}
