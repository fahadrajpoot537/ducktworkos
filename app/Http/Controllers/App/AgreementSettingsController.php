<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\App\AgreementSettingsRequest;
use App\Http\Requests\App\AgreementTemplateRequest;
use App\Models\AgreementTemplate;
use App\Models\ChecklistTemplate;
use App\Models\Company;
use App\Models\EquipmentType;
use App\Models\User;
use App\Services\SettingsResolver;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class AgreementSettingsController extends Controller
{
    public function index(Request $request, SettingsResolver $settings): Response
    {
        $this->authorize('viewAny', AgreementTemplate::class);
        $company = $this->company($request);

        return Inertia::render('App/Settings/Agreements', [
            'settings' => [
                'lead_days' => $settings->integer($company, 'agreements.lead_days'),
                'visit_window_days' => $settings->integer($company, 'agreements.visit_window_days'),
                'missed_grace_days' => $settings->integer($company, 'agreements.missed_grace_days'),
                'reminder_offsets' => implode(', ', $settings->integerList($company, 'agreements.reminder_offsets')),
                'renewal_buckets' => implode(', ', $settings->integerList($company, 'agreements.renewal_buckets')),
                'usage_warn_percent' => $settings->integer($company, 'agreements.usage_warn_percent'),
                'reminders_enabled' => $settings->boolean($company, 'agreements.reminders_enabled'),
                'reminder_intro' => $settings->text($company, 'agreements.reminder_intro'),
            ],
            'templates' => AgreementTemplate::query()->orderBy('name')->get()->map(fn (AgreementTemplate $template): array => [
                'ulid' => $template->ulid,
                'name' => $template->name,
                'cadence' => $template->cadence,
                'interval_months' => $template->interval_months,
                'visits_per_year' => $template->visits_per_year,
                'included_hours' => (string) $template->included_labor_hours,
                'materials_cap' => number_format($template->materials_cap_cents / 100, 2, '.', ''),
                'price' => number_format($template->default_price_cents / 100, 2, '.', ''),
                'is_active' => $template->is_active,
            ])->all(),
            'checklists' => ChecklistTemplate::query()->orderBy('name')->get(['ulid', 'name']),
            'equipment_types' => EquipmentType::query()->orderBy('name')->get(['ulid', 'name']),
        ]);
    }

    public function update(AgreementSettingsRequest $request, SettingsResolver $settings, AuditLogger $audit): RedirectResponse
    {
        $company = $this->company($request);
        $data = $request->validated();
        $settings->putCompany($company, 'agreements.lead_days', (int) $data['lead_days']);
        $settings->putCompany($company, 'agreements.visit_window_days', (int) $data['visit_window_days']);
        $settings->putCompany($company, 'agreements.missed_grace_days', (int) $data['missed_grace_days']);
        $settings->putCompany($company, 'agreements.reminder_offsets', $this->days((string) $data['reminder_offsets'], 'reminder_offsets'));
        $settings->putCompany($company, 'agreements.renewal_buckets', $this->days((string) $data['renewal_buckets'], 'renewal_buckets'));
        $settings->putCompany($company, 'agreements.usage_warn_percent', (int) $data['usage_warn_percent']);
        $settings->putCompany($company, 'agreements.reminders_enabled', (bool) $data['reminders_enabled']);
        $settings->putCompany($company, 'agreements.reminder_intro', (string) $data['reminder_intro']);
        $audit->log('agreements.settings', 'Updated agreement settings.', $company);

        return back()->with('success', 'Saved.');
    }

    public function storeTemplate(AgreementTemplateRequest $request, AuditLogger $audit): RedirectResponse
    {
        $template = $this->fill(new AgreementTemplate, $request->validated());
        $template->save();
        $audit->log('agreements.template_created', 'Agreement template '.$template->name.' was created.', $template);

        return back()->with('success', 'Saved.');
    }

    public function updateTemplate(AgreementTemplateRequest $request, AgreementTemplate $template, AuditLogger $audit): RedirectResponse
    {
        $this->fill($template, $request->validated());
        $template->save();
        $audit->log('agreements.template_updated', 'Agreement template '.$template->name.' was updated.', $template);

        return back()->with('success', 'Saved.');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function fill(AgreementTemplate $template, array $data): AgreementTemplate
    {
        $template->fill([
            'name' => $data['name'],
            'cadence' => $data['cadence'],
            'interval_months' => (int) $data['interval_months'],
            'visits_per_year' => (int) $data['visits_per_year'],
            'included_labor_hours' => $data['included_hours'],
            'materials_cap_cents' => $this->cents((string) $data['materials_cap']),
            'default_price_cents' => $this->cents((string) $data['price']),
            'sla_response_hours' => is_numeric($data['sla_hours'] ?? null) ? (int) $data['sla_hours'] : null,
            'exclusions' => is_string($data['exclusions'] ?? null) ? $data['exclusions'] : null,
            'is_active' => (bool) $data['is_active'],
        ]);

        $currentSlug = $template->getAttribute('slug');

        if (! is_string($currentSlug) || $currentSlug === '') {
            $template->slug = $this->slug((string) $data['name']);
        }

        $checklist = is_string($data['checklist_ulid'] ?? null) && $data['checklist_ulid'] !== ''
            ? ChecklistTemplate::query()->where('ulid', $data['checklist_ulid'])->value('id')
            : null;
        $type = is_string($data['equipment_type_ulid'] ?? null) && $data['equipment_type_ulid'] !== ''
            ? EquipmentType::query()->where('ulid', $data['equipment_type_ulid'])->value('id')
            : null;
        $template->setAttribute('checklist_template_id', is_numeric($checklist) ? (int) $checklist : null);
        $template->setAttribute('equipment_type_id', is_numeric($type) ? (int) $type : null);

        return $template;
    }

    private function slug(string $name): string
    {
        $base = Str::slug($name);
        $base = $base !== '' ? $base : 'template';
        $slug = $base;
        $suffix = 2;

        while (AgreementTemplate::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }

    /**
     * @return list<int>
     */
    private function days(string $value, string $field): array
    {
        $days = array_values(array_filter(array_map(
            fn (string $part): int => (int) trim($part),
            explode(',', $value),
        ), fn (int $day): bool => $day > 0 && $day <= 365));

        if ($days === []) {
            throw ValidationException::withMessages([$field => 'Enter at least one day count, such as 90, 60, 30.']);
        }

        return $days;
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
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $company = Company::query()->find($user->company_id);

        if (! $company instanceof Company) {
            abort(404);
        }

        return $company;
    }
}
