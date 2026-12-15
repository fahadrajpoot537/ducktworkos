<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\App\ProjectSettingsRequest;
use App\Models\Company;
use App\Models\Project;
use App\Models\User;
use App\Services\SettingsResolver;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ProjectSettingsController extends Controller
{
    public function index(Request $request, SettingsResolver $settings): Response
    {
        $this->authorize('settings', Project::class);
        $company = $this->company($request);

        return Inertia::render('App/Settings/Projects', [
            'settings' => [
                'over_budget_threshold_percent' => $settings->integer($company, 'projects.over_budget_threshold_percent'),
                'default_markup_bps' => $settings->integer($company, 'projects.default_markup_bps'),
                'default_contingency_bps' => $settings->integer($company, 'projects.default_contingency_bps'),
                'retainage_bps' => $settings->integer($company, 'projects.retainage_bps'),
                'cost_categories' => $settings->text($company, 'projects.cost_categories'),
                'over_budget_notify' => $settings->boolean($company, 'projects.over_budget_notify'),
            ],
        ]);
    }

    public function update(ProjectSettingsRequest $request, SettingsResolver $settings, AuditLogger $audit): RedirectResponse
    {
        $company = $this->company($request);
        $categories = array_values(array_filter(array_map('trim', explode(',', $request->string('cost_categories')->toString()))));

        if ($categories === []) {
            return back()->withErrors(['cost_categories' => 'Enter at least one category.']);
        }

        $settings->putCompany($company, 'projects.over_budget_threshold_percent', $request->integer('over_budget_threshold_percent'));
        $settings->putCompany($company, 'projects.default_markup_bps', $request->integer('default_markup_bps'));
        $settings->putCompany($company, 'projects.default_contingency_bps', $request->integer('default_contingency_bps'));
        $settings->putCompany($company, 'projects.retainage_bps', $request->integer('retainage_bps'));
        $settings->putCompany($company, 'projects.cost_categories', implode(',', $categories));
        $settings->putCompany($company, 'projects.over_budget_notify', $request->boolean('over_budget_notify'));
        $audit->log('projects.settings', 'Updated project settings.', $company);

        return back()->with('success', 'Saved.');
    }

    private function company(Request $request): Company
    {
        $user = $request->user();
        $company = $user instanceof User ? Company::query()->find($user->company_id) : null;

        if (! $company instanceof Company) {
            abort(404);
        }

        return $company;
    }
}
