<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\CompanyStatus;
use App\Enums\SuspensionReason;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\User;
use App\Queries\Admin\CompanyIndexQuery;
use App\Services\BrandingService;
use App\Support\Audit\AuditLogger;
use App\Support\Impersonation\ImpersonationManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

final class CompanyController extends Controller
{
    public function index(Request $request, CompanyIndexQuery $query): Response
    {
        return Inertia::render('Admin/Companies/Index', [
            'companies' => $query->paginate($request)->through(fn (Company $company): array => [
                'ulid' => $company->ulid,
                'name' => $company->name,
                'slug' => $company->slug,
                'status' => $company->status->value,
                'plan' => $company->plan,
                'users_count' => $company->users_count,
                'trial_ends_at' => $company->trial_ends_at?->toDateString(),
                'created_at' => $company->created_at?->toDateString(),
                'deleted_at' => $company->deleted_at?->toDateString(),
            ]),
            'filters' => [
                'search' => $request->string('search')->toString(),
                'status' => $request->string('status')->toString(),
                'sort' => $request->string('sort')->toString(),
                'direction' => $request->string('direction')->toString(),
                'trashed' => $request->boolean('trashed'),
            ],
        ]);
    }

    public function show(string $company, BrandingService $branding): Response
    {
        $record = Company::withTrashed()->where('ulid', $company)->firstOrFail();
        $record->loadCount('users');
        $record->load('profile:id,company_id,legal_name,email,phone,city,region');

        return Inertia::render('Admin/Companies/Show', [
            'company' => [
                'ulid' => $record->ulid,
                'name' => $record->name,
                'slug' => $record->slug,
                'status' => $record->status->value,
                'plan' => $record->plan,
                'timezone' => $record->timezone,
                'users_count' => $record->users_count,
                'trial_ends_at' => $record->trial_ends_at?->toDateString(),
                'created_at' => $record->created_at?->toDateString(),
                'deleted_at' => $record->deleted_at?->toDateString(),
                'legal_name' => $record->profile?->legal_name,
                'email' => $record->profile?->email,
                'logo_url' => $branding->forCompany($record)['logo_url'],
            ],
        ]);
    }

    public function suspend(Company $company, AuditLogger $audit): RedirectResponse
    {
        $company->forceFill([
            'status' => CompanyStatus::Suspended,
            'suspension_reason' => SuspensionReason::Manual,
            'suspended_at' => now(),
        ])->save();
        $audit->log('company.suspended', 'Suspended a company.', $company);

        return back()->with('success', 'Company suspended.');
    }

    public function activate(Company $company, AuditLogger $audit): RedirectResponse
    {
        $company->forceFill([
            'status' => CompanyStatus::Active,
            'trial_ends_at' => null,
            'suspension_reason' => null,
            'suspended_at' => null,
        ])->save();
        $audit->log('company.activated', 'Activated a company.', $company);

        return back()->with('success', 'Company activated.');
    }

    public function extendTrial(Request $request, Company $company, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate(['days' => ['required', 'integer', 'min:1', 'max:90']]);
        $company->forceFill([
            'status' => CompanyStatus::Trial,
            'trial_ends_at' => now()->addDays((int) $data['days']),
            'suspension_reason' => null,
            'suspended_at' => null,
        ])->save();
        $audit->log('company.trial_extended', 'Extended a trial.', $company, ['days' => $data['days']]);

        return back()->with('success', 'Trial extended.');
    }

    public function destroy(Company $company, AuditLogger $audit): RedirectResponse
    {
        $audit->log('company.deleted', 'Soft deleted a company.', $company);
        $company->delete();

        return back()->with('success', 'Company deleted.');
    }

    public function restore(string $company, AuditLogger $audit): RedirectResponse
    {
        $record = Company::withTrashed()->where('ulid', $company)->firstOrFail();
        $record->restore();
        $audit->log('company.restored', 'Restored a company.', $record);

        return back()->with('success', 'Company restored.');
    }

    public function impersonate(Request $request, Company $company, ImpersonationManager $impersonation): HttpResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        $impersonation->start($request, $actor, $company);

        return Inertia::location(route('app.dashboard'));
    }
}
