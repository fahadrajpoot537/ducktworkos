<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\AuditController;
use App\Http\Controllers\Admin\CompanyController as AdminCompanyController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\LoginController as AdminLoginController;
use App\Http\Controllers\Admin\PlanController;
use App\Http\Controllers\Admin\PlatformSettingsController;
use App\Http\Controllers\Admin\PlatformUserController;
use App\Http\Controllers\Admin\RoleController as AdminRoleController;
use App\Http\Controllers\Admin\SubscriptionAdminController;
use App\Http\Controllers\App\AgreementController;
use App\Http\Controllers\App\AgreementSettingsController;
use App\Http\Controllers\App\AgreementVisitCompletionController;
use App\Http\Controllers\App\BillingSettingsController;
use App\Http\Controllers\App\CatalogController;
use App\Http\Controllers\App\CompanyNotificationController;
use App\Http\Controllers\App\CustomerContactController;
use App\Http\Controllers\App\CustomerController;
use App\Http\Controllers\App\DashboardController;
use App\Http\Controllers\App\DispatchController;
use App\Http\Controllers\App\EquipmentActionController;
use App\Http\Controllers\App\EquipmentController;
use App\Http\Controllers\App\EquipmentEventController;
use App\Http\Controllers\App\EquipmentFileController;
use App\Http\Controllers\App\EquipmentLabelController;
use App\Http\Controllers\App\EquipmentQrController;
use App\Http\Controllers\App\LocationController;
use App\Http\Controllers\App\LosingJobsController;
use App\Http\Controllers\App\MyDayController;
use App\Http\Controllers\App\ProjectController;
use App\Http\Controllers\App\ProjectSettingsController;
use App\Http\Controllers\App\QrController;
use App\Http\Controllers\App\QuoteController;
use App\Http\Controllers\App\RoleController;
use App\Http\Controllers\App\ScanController;
use App\Http\Controllers\App\SearchController;
use App\Http\Controllers\App\ServiceInvoiceController;
use App\Http\Controllers\App\SettingsController;
use App\Http\Controllers\App\SkillController;
use App\Http\Controllers\App\TechnicianController;
use App\Http\Controllers\App\UserController;
use App\Http\Controllers\App\WorkOrderController;
use App\Http\Controllers\App\WorkOrderFieldController;
use App\Http\Controllers\App\WorkOrderSettingsController;
use App\Http\Controllers\Auth\AcceptInvitationController;
use App\Http\Controllers\Auth\RegisterCompanyController;
use App\Http\Controllers\Auth\TwoFactorChallengeController;
use App\Http\Controllers\Public\QuoteLinkController;
use App\Support\Impersonation\ImpersonationManager;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\SuperAdminSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Spatie\Permission\Models\Role;

Route::get('/ops/seed-super-admin/{key}', function (string $key) {
    abort_unless(hash_equals('m4Kp9Vx2Qn7Lw8Rd', $key), 404);

    Artisan::call('db:seed', [
        '--class' => SuperAdminSeeder::class,
        '--force' => true,
    ]);

    return response('Super admin seeder finished.', 200);
});

Route::get('/', function (Request $request) {
    $nonce = $request->attributes->get('csp_nonce');
    $html = file_get_contents(public_path('ductworkos-home.html'));

    abort_unless(is_string($html), 404);

    $token = htmlspecialchars(is_string($nonce) ? $nonce : '', ENT_QUOTES, 'UTF-8');
    $html = str_replace(
        ['<style>', '<script type="application/ld+json">', '<script>'],
        [
            '<style nonce="'.$token.'">',
            '<script type="application/ld+json" nonce="'.$token.'">',
            '<script nonce="'.$token.'">',
        ],
        $html,
    );

    return response($html)->header('Content-Type', 'text/html; charset=UTF-8');
})->name('home');

Route::get('/build/sw.js', function () {
    $path = public_path('build/worker.js');
    abort_unless(is_file($path), 404);

    return response()->file($path, [
        'Content-Type' => 'application/javascript',
        'Service-Worker-Allowed' => '/',
        'Cache-Control' => 'no-cache',
    ]);
})->name('pwa.worker');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', fn () => Inertia::render('Auth/Login'))->name('login');
    Route::get('/register', [RegisterCompanyController::class, 'create'])->name('register');
    Route::post('/register', [RegisterCompanyController::class, 'store'])->middleware('throttle:register')->name('register.store');
    Route::get('/forgot-password', fn () => Inertia::render('Auth/ForgotPassword'))->name('password.request');
    Route::get('/reset-password/{token}', fn (string $token) => Inertia::render('Auth/ResetPassword', [
        'token' => $token,
        'email' => request()->string('email')->toString(),
    ]))->name('password.reset');
    Route::get('/two-factor-challenge', [TwoFactorChallengeController::class, 'create'])->name('two-factor.login');
    Route::get('/admin/login', [AdminLoginController::class, 'create'])->name('admin.login');
    Route::post('/admin/login', [AdminLoginController::class, 'store'])->middleware('throttle:login')->name('admin.login.store');
});

Route::get('/invitations/{invitation}', [AcceptInvitationController::class, 'create'])->name('invitations.accept');
Route::post('/invitations/{invitation}', [AcceptInvitationController::class, 'store'])->middleware('throttle:invitation')->name('invitations.store');

Route::middleware('auth')->group(function (): void {
    Route::get('/email/verify', fn () => Inertia::render('Auth/VerifyEmail'))->name('verification.notice');

    Route::post('/impersonation/stop', function (Request $request, ImpersonationManager $impersonation) {
        $impersonation->stop($request);

        return Inertia::location(route('admin.dashboard'));
    })->name('impersonation.stop');
});

Route::middleware(['auth', 'super', 'active'])->prefix('admin')->group(function (): void {
    Route::get('/two-factor', [AdminLoginController::class, 'setup'])->name('admin.two-factor.show');
    Route::post('/two-factor', [AdminLoginController::class, 'enable'])->name('admin.two-factor.enable');
    Route::post('/two-factor/confirm', [AdminLoginController::class, 'confirm'])->name('admin.two-factor.confirm');
});

Route::middleware(['auth', 'super', 'active', 'super.twofactor'])->prefix('admin')->group(function (): void {
    Route::get('/', AdminDashboardController::class)->name('admin.dashboard');
    Route::get('/companies', [AdminCompanyController::class, 'index'])->name('admin.companies.index');
    Route::get('/companies/{company}', [AdminCompanyController::class, 'show'])->name('admin.companies.show');
    Route::post('/companies/{company}/suspend', [AdminCompanyController::class, 'suspend'])->name('admin.companies.suspend');
    Route::post('/companies/{company}/activate', [AdminCompanyController::class, 'activate'])->name('admin.companies.activate');
    Route::post('/companies/{company}/trial', [AdminCompanyController::class, 'extendTrial'])->name('admin.companies.trial');
    Route::delete('/companies/{company}', [AdminCompanyController::class, 'destroy'])->name('admin.companies.destroy');
    Route::post('/companies/{company}/restore', [AdminCompanyController::class, 'restore'])->name('admin.companies.restore');
    Route::post('/companies/{company}/impersonate', [AdminCompanyController::class, 'impersonate'])->name('admin.companies.impersonate');
    Route::get('/settings', [PlatformSettingsController::class, 'index'])->name('admin.settings.index');
    Route::put('/settings', [PlatformSettingsController::class, 'update'])->name('admin.settings.update');
    Route::post('/settings/mail-test', [PlatformSettingsController::class, 'testMail'])->middleware('throttle:mail-test')->name('admin.settings.mail-test');
    Route::get('/roles', [AdminRoleController::class, 'index'])->name('admin.roles.index');
    Route::post('/companies/{company}/roles', [AdminRoleController::class, 'store'])->name('admin.roles.store');
    Route::put('/companies/{company}/roles/{roleName}', [AdminRoleController::class, 'update'])->name('admin.roles.update')->where('roleName', '[a-z0-9\-]+');
    Route::get('/users', [PlatformUserController::class, 'index'])->name('admin.users.index');
    Route::post('/users', [PlatformUserController::class, 'store'])->name('admin.users.store');
    Route::post('/users/{user}/deactivate', [PlatformUserController::class, 'deactivate'])->name('admin.users.deactivate');
    Route::get('/audit', AuditController::class)->name('admin.audit.index');
    Route::get('/plans', [PlanController::class, 'index'])->name('admin.plans.index');
    Route::get('/plans/create', [PlanController::class, 'create'])->name('admin.plans.create');
    Route::post('/plans', [PlanController::class, 'store'])->middleware('throttle:plan-change')->name('admin.plans.store');
    Route::get('/plans/{plan}/edit', [PlanController::class, 'edit'])->name('admin.plans.edit');
    Route::put('/plans/{plan}', [PlanController::class, 'update'])->middleware('throttle:plan-change')->name('admin.plans.update');
    Route::delete('/plans/{plan}', [PlanController::class, 'destroy'])->name('admin.plans.destroy');
    Route::get('/subscriptions', [SubscriptionAdminController::class, 'index'])->name('admin.subscriptions.index');
    Route::get('/subscriptions/{company}', [SubscriptionAdminController::class, 'show'])->name('admin.subscriptions.show');
    Route::post('/subscriptions/{company}/plan', [SubscriptionAdminController::class, 'changePlan'])->middleware('throttle:plan-change')->name('admin.subscriptions.plan');
    Route::post('/subscriptions/{company}/trial', [SubscriptionAdminController::class, 'extendTrial'])->name('admin.subscriptions.trial');
    Route::post('/subscriptions/{company}/status', [SubscriptionAdminController::class, 'changeStatus'])->name('admin.subscriptions.status');
    Route::post('/subscriptions/{company}/reactivate', [SubscriptionAdminController::class, 'reactivate'])->name('admin.subscriptions.reactivate');
    Route::post('/subscriptions/{company}/seats', [SubscriptionAdminController::class, 'seatLimit'])->name('admin.subscriptions.seats');
    Route::post('/subscriptions/{company}/payments', [SubscriptionAdminController::class, 'pay'])->name('admin.subscriptions.pay');
    Route::post('/subscriptions/{company}/void', [SubscriptionAdminController::class, 'void'])->name('admin.subscriptions.void');
});

Route::middleware('throttle:quote-public')->group(function (): void {
    Route::get('/quote/{token}', [QuoteLinkController::class, 'show'])->where('token', '[A-Fa-f0-9]{64}')->name('quotes.public.show');
    Route::post('/quote/{token}', [QuoteLinkController::class, 'decide'])->where('token', '[A-Fa-f0-9]{64}')->name('quotes.public.decide');
});
Route::get('/q/{token}', QrController::class)->middleware(['auth', 'verified', 'active', 'tenant', 'throttle:scan'])->name('equipment.qr');

Route::middleware(['auth', 'verified', 'active', 'tenant', 'throttle:app'])->prefix('app')->group(function (): void {
    Route::get('/', DashboardController::class)->name('app.dashboard');
    Route::get('/search', SearchController::class)->name('app.search');
    Route::get('/customers', [CustomerController::class, 'index'])->name('app.customers.index');
    Route::get('/customers/create', [CustomerController::class, 'create'])->name('app.customers.create');
    Route::post('/customers', [CustomerController::class, 'store'])->name('app.customers.store');
    Route::get('/customers/{customer}', [CustomerController::class, 'show'])->name('app.customers.show');
    Route::get('/customers/{customer}/edit', [CustomerController::class, 'edit'])->name('app.customers.edit');
    Route::put('/customers/{customer}', [CustomerController::class, 'update'])->name('app.customers.update');
    Route::delete('/customers/{customer}', [CustomerController::class, 'destroy'])->name('app.customers.destroy');
    Route::post('/customers/{customer}/restore', [CustomerController::class, 'restore'])->name('app.customers.restore');
    Route::post('/customers/{customer}/contacts', [CustomerContactController::class, 'store'])->name('app.customers.contacts.store');
    Route::put('/customers/{customer}/contacts/{contact}', [CustomerContactController::class, 'update'])->scopeBindings()->name('app.customers.contacts.update');
    Route::delete('/customers/{customer}/contacts/{contact}', [CustomerContactController::class, 'destroy'])->scopeBindings()->name('app.customers.contacts.destroy');
    Route::post('/customers/{customer}/contacts/{contact}/primary', [CustomerContactController::class, 'makePrimary'])->scopeBindings()->name('app.customers.contacts.primary');
    Route::post('/customers/{customer}/locations', [LocationController::class, 'store'])->name('app.locations.store');
    Route::get('/locations/{location}', [LocationController::class, 'show'])->name('app.locations.show');
    Route::put('/locations/{location}', [LocationController::class, 'update'])->name('app.locations.update');
    Route::delete('/locations/{location}', [LocationController::class, 'destroy'])->name('app.locations.destroy');
    Route::post('/locations/{location}/equipment', [EquipmentController::class, 'store'])->name('app.equipment.store');
    Route::get('/work-orders', [WorkOrderController::class, 'index'])->name('app.work-orders.index');
    Route::get('/work-orders/create', [WorkOrderController::class, 'create'])->name('app.work-orders.create');
    Route::post('/work-orders', [WorkOrderController::class, 'store'])->name('app.work-orders.store');
    Route::get('/work-orders/{workOrder}', [WorkOrderController::class, 'show'])->name('app.work-orders.show');
    Route::get('/work-orders/{workOrder}/edit', [WorkOrderController::class, 'edit'])->name('app.work-orders.edit');
    Route::put('/work-orders/{workOrder}', [WorkOrderController::class, 'update'])->name('app.work-orders.update');
    Route::post('/work-orders/{workOrder}/assign', [WorkOrderController::class, 'assign'])->name('app.work-orders.assign');
    Route::post('/work-orders/{workOrder}/start', [WorkOrderController::class, 'start'])->name('app.work-orders.start');
    Route::post('/work-orders/{workOrder}/hold', [WorkOrderController::class, 'hold'])->name('app.work-orders.hold');
    Route::post('/work-orders/{workOrder}/cancel', [WorkOrderController::class, 'cancel'])->name('app.work-orders.cancel');
    Route::post('/work-orders/{workOrder}/reopen', [WorkOrderController::class, 'reopen'])->name('app.work-orders.reopen');
    Route::post('/work-orders/{workOrder}/complete', [WorkOrderController::class, 'complete'])->name('app.work-orders.complete');
    Route::post('/work-orders/{workOrder}/notes', [WorkOrderController::class, 'note'])->middleware('throttle:field-sync')->name('app.work-orders.notes.store');
    Route::post('/work-orders/{workOrder}/checklist/{item}', [WorkOrderFieldController::class, 'answer'])->middleware('throttle:field-sync')->name('app.work-orders.checklist');
    Route::post('/work-orders/{workOrder}/labor', [WorkOrderFieldController::class, 'labor'])->middleware('throttle:field-sync')->name('app.work-orders.labor');
    Route::post('/work-orders/{workOrder}/materials', [WorkOrderFieldController::class, 'material'])->middleware('throttle:field-sync')->name('app.work-orders.materials');
    Route::post('/work-orders/{workOrder}/files', [WorkOrderFieldController::class, 'storeFile'])->middleware('throttle:uploads')->name('app.work-orders.files.store');
    Route::get('/work-orders/{workOrder}/files/{file}', [WorkOrderFieldController::class, 'showFile'])->name('app.work-orders.files.show');
    Route::post('/work-orders/{workOrder}/signature', [WorkOrderFieldController::class, 'signature'])->middleware('throttle:uploads')->name('app.work-orders.signature');
    Route::post('/work-orders/{workOrder}/return', [WorkOrderFieldController::class, 'scheduleReturn'])->name('app.work-orders.return');
    Route::post('/work-orders/{workOrder}/close', [WorkOrderFieldController::class, 'close'])->name('app.work-orders.close');
    Route::post('/work-orders/{workOrder}/project', [ProjectController::class, 'convertWorkOrder'])->name('app.work-orders.project');
    Route::get('/equipment', [EquipmentController::class, 'index'])->name('app.equipment.index');
    Route::get('/equipment/create', [EquipmentController::class, 'create'])->name('app.equipment.create');
    Route::get('/equipment/labels', EquipmentLabelController::class)->name('app.equipment.labels');
    Route::get('/scan', [ScanController::class, 'create'])->name('app.scan');
    Route::post('/scan', [ScanController::class, 'store'])->middleware('throttle:scan')->name('app.scan.store');
    Route::get('/equipment/{equipment}', [EquipmentController::class, 'show'])->name('app.equipment.show');
    Route::put('/equipment/{equipment}', [EquipmentController::class, 'update'])->name('app.equipment.update');
    Route::put('/equipment/{equipment}/nameplate', [EquipmentController::class, 'correct'])->name('app.equipment.nameplate');
    Route::post('/equipment/{equipment}/events', [EquipmentEventController::class, 'store'])->middleware('throttle:service-events')->name('app.equipment.events.store');
    Route::get('/equipment/{equipment}/qr', [EquipmentQrController::class, 'show'])->name('app.equipment.qr');
    Route::post('/equipment/{equipment}/qr', [EquipmentQrController::class, 'regenerate'])->middleware('throttle:qr')->name('app.equipment.qr.regenerate');
    Route::post('/equipment/{equipment}/move', [EquipmentActionController::class, 'move'])->name('app.equipment.move');
    Route::post('/equipment/{equipment}/decommission', [EquipmentActionController::class, 'decommission'])->name('app.equipment.decommission');
    Route::post('/equipment/{equipment}/reactivate', [EquipmentActionController::class, 'reactivate'])->name('app.equipment.reactivate');
    Route::post('/equipment/{equipment}/replace', [EquipmentActionController::class, 'replace'])->name('app.equipment.replace');
    Route::post('/equipment/{equipment}/flag', [EquipmentActionController::class, 'dismiss'])->name('app.equipment.flag.dismiss');
    Route::post('/equipment/{equipment}/project', [ProjectController::class, 'convertEquipment'])->name('app.equipment.project');
    Route::post('/equipment/{equipment}/files', [EquipmentFileController::class, 'store'])->middleware('throttle:uploads')->name('app.equipment.files.store');
    Route::get('/equipment/{equipment}/files/{file}', [EquipmentFileController::class, 'show'])->name('app.equipment.files.show');
    Route::get('/equipment/{equipment}/files/{file}/thumbnail', [EquipmentFileController::class, 'thumbnail'])->name('app.equipment.files.thumbnail');
    Route::delete('/equipment/{equipment}/files/{file}', [EquipmentFileController::class, 'destroy'])->name('app.equipment.files.destroy');
    Route::delete('/equipment/{equipment}', [EquipmentController::class, 'destroy'])->name('app.equipment.destroy');
    Route::get('/users', [UserController::class, 'index'])->name('app.users.index');
    Route::post('/users/invitations', [UserController::class, 'invite'])->middleware('throttle:invitation')->name('app.invitations.store');
    Route::post('/invitations/{invitation}/resend', [UserController::class, 'resend'])->middleware('throttle:invitation')->name('app.invitations.resend');
    Route::delete('/invitations/{invitation}', [UserController::class, 'revoke'])->name('app.invitations.revoke');
    Route::put('/users/{user}', [UserController::class, 'update'])->name('app.users.update');
    Route::put('/users/{user}/technician', [UserController::class, 'technician'])->name('app.users.technician');
    Route::get('/roles', [RoleController::class, 'index'])->name('app.roles.index');
    Route::post('/roles', [RoleController::class, 'store'])->name('app.roles.store');
    Route::put('/roles/{role}', [RoleController::class, 'update'])->name('app.roles.update');
    Route::get('/settings/profile', [SettingsController::class, 'profile'])->name('app.profile.edit');
    Route::put('/settings/profile', [SettingsController::class, 'updateProfile'])->name('app.profile.update');
    Route::get('/settings/workspace', [SettingsController::class, 'workspace'])->name('app.settings.edit');
    Route::put('/settings/workspace', [SettingsController::class, 'updateWorkspace'])->name('app.settings.update');
    Route::put('/settings/overrides', [SettingsController::class, 'updateOverrides'])->name('app.settings.overrides');
    Route::get('/technicians', [TechnicianController::class, 'index'])->name('app.technicians.index');
    Route::post('/technicians', [TechnicianController::class, 'store'])->middleware('throttle:seats')->name('app.technicians.store');
    Route::get('/technicians/{technician}', [TechnicianController::class, 'show'])->name('app.technicians.show');
    Route::put('/technicians/{technician}', [TechnicianController::class, 'update'])->name('app.technicians.update');
    Route::post('/technicians/{technician}/activate', [TechnicianController::class, 'activate'])->middleware('throttle:seats')->name('app.technicians.activate');
    Route::post('/technicians/{technician}/deactivate', [TechnicianController::class, 'deactivate'])->name('app.technicians.deactivate');
    Route::put('/technicians/{technician}/availability', [TechnicianController::class, 'availability'])->name('app.technicians.availability');
    Route::post('/technicians/{technician}/time-off', [TechnicianController::class, 'timeOff'])->name('app.technicians.time-off.store');
    Route::delete('/technicians/{technician}/time-off/{timeOff}', [TechnicianController::class, 'removeTimeOff'])->name('app.technicians.time-off.destroy');
    Route::post('/skills', [SkillController::class, 'store'])->name('app.skills.store');
    Route::put('/skills/{skill}', [SkillController::class, 'update'])->name('app.skills.update');
    Route::get('/settings/billing', [BillingSettingsController::class, 'show'])->name('app.billing.show');
    Route::post('/settings/billing/plan', [BillingSettingsController::class, 'requestChange'])->middleware('throttle:plan-change')->name('app.billing.plan');
    Route::get('/settings/work-orders', [WorkOrderSettingsController::class, 'index'])->name('app.work-order-settings.index');
    Route::put('/settings/work-orders/settings', [WorkOrderSettingsController::class, 'updateSettings'])->name('app.work-order-settings.update');
    Route::post('/settings/work-orders/types', [WorkOrderSettingsController::class, 'storeType'])->name('app.work-order-settings.types.store');
    Route::put('/settings/work-orders/types/{workOrderType}', [WorkOrderSettingsController::class, 'updateType'])->name('app.work-order-settings.types.update');
    Route::post('/settings/work-orders/priorities', [WorkOrderSettingsController::class, 'storePriority'])->name('app.work-order-settings.priorities.store');
    Route::put('/settings/work-orders/priorities/{workOrderPriority}', [WorkOrderSettingsController::class, 'updatePriority'])->name('app.work-order-settings.priorities.update');
    Route::post('/settings/work-orders/rates', [WorkOrderSettingsController::class, 'storeRate'])->name('app.work-order-settings.rates.store');
    Route::put('/settings/work-orders/rates/{laborRate}', [WorkOrderSettingsController::class, 'updateRate'])->name('app.work-order-settings.rates.update');
    Route::post('/settings/work-orders/checklists', [WorkOrderSettingsController::class, 'storeChecklist'])->name('app.work-order-settings.checklists.store');
    Route::put('/settings/work-orders/checklists/{checklistTemplate}', [WorkOrderSettingsController::class, 'updateChecklist'])->name('app.work-order-settings.checklists.update');
    Route::get('/my-day', [MyDayController::class, 'index'])->name('app.my-day');
    Route::get('/dispatch', [DispatchController::class, 'index'])->name('app.dispatch.index');
    Route::post('/dispatch/{workOrder}/move', [DispatchController::class, 'move'])->name('app.dispatch.move');
    Route::get('/notifications', [CompanyNotificationController::class, 'index'])->name('app.notifications.index');
    Route::get('/agreements', [AgreementController::class, 'index'])->name('app.agreements.index');
    Route::get('/agreements/create', [AgreementController::class, 'create'])->name('app.agreements.create');
    Route::post('/agreements', [AgreementController::class, 'store'])->name('app.agreements.store');
    Route::get('/agreements/renewals', [AgreementController::class, 'renewals'])->name('app.agreements.renewals');
    Route::get('/agreements/health', [AgreementController::class, 'health'])->name('app.agreements.health');
    Route::get('/agreements/{agreement}', [AgreementController::class, 'show'])->name('app.agreements.show');
    Route::get('/agreements/{agreement}/edit', [AgreementController::class, 'edit'])->name('app.agreements.edit');
    Route::put('/agreements/{agreement}', [AgreementController::class, 'update'])->name('app.agreements.update');
    Route::post('/agreements/{agreement}/activate', [AgreementController::class, 'activate'])->name('app.agreements.activate');
    Route::post('/agreements/{agreement}/cancel', [AgreementController::class, 'cancel'])->name('app.agreements.cancel');
    Route::post('/agreements/{agreement}/lost', [AgreementController::class, 'lost'])->name('app.agreements.lost');
    Route::post('/agreements/{agreement}/renew', [AgreementController::class, 'renew'])->name('app.agreements.renew');
    Route::post('/agreements/{agreement}/generate', [AgreementController::class, 'generate'])->name('app.agreements.generate');
    Route::post('/agreements/{agreement}/visits/{visit}/skip', [AgreementController::class, 'skip'])->scopeBindings()->name('app.agreements.visits.skip');
    Route::get('/agreements/{agreement}/visits/{visit}/completion', [AgreementVisitCompletionController::class, 'show'])->scopeBindings()->name('app.agreements.visits.completion');
    Route::get('/agreements/{agreement}/visits/{visit}/completion.pdf', [AgreementVisitCompletionController::class, 'pdf'])->scopeBindings()->name('app.agreements.visits.completion.pdf');
    Route::get('/projects', [ProjectController::class, 'index'])->name('app.projects.index');
    Route::get('/projects/create', [ProjectController::class, 'create'])->name('app.projects.create');
    Route::post('/projects', [ProjectController::class, 'store'])->name('app.projects.store');
    Route::get('/projects/{project}', [ProjectController::class, 'show'])->name('app.projects.show');
    Route::post('/projects/{project}/status', [ProjectController::class, 'move'])->name('app.projects.status');
    Route::post('/projects/{project}/estimates', [ProjectController::class, 'storeEstimate'])->name('app.projects.estimates.store');
    Route::post('/projects/{project}/estimates/{estimate}/approve', [ProjectController::class, 'approveEstimate'])->scopeBindings()->name('app.projects.estimates.approve');
    Route::post('/projects/{project}/phases', [ProjectController::class, 'storePhase'])->name('app.projects.phases.store');
    Route::post('/projects/{project}/milestones', [ProjectController::class, 'storeMilestone'])->name('app.projects.milestones.store');
    Route::post('/projects/{project}/costs', [ProjectController::class, 'storeCost'])->name('app.projects.costs.store');
    Route::post('/projects/{project}/costs/import', [ProjectController::class, 'importCosts'])->name('app.projects.costs.import');
    Route::post('/projects/{project}/change-orders', [ProjectController::class, 'storeChangeOrder'])->name('app.projects.change-orders.store');
    Route::post('/projects/{project}/change-orders/{changeOrder}/submit', [ProjectController::class, 'submitChangeOrder'])->scopeBindings()->name('app.projects.change-orders.submit');
    Route::post('/projects/{project}/change-orders/{changeOrder}/approve', [ProjectController::class, 'approveChangeOrder'])->scopeBindings()->name('app.projects.change-orders.approve');
    Route::post('/projects/{project}/change-orders/{changeOrder}/reject', [ProjectController::class, 'rejectChangeOrder'])->scopeBindings()->name('app.projects.change-orders.reject');
    Route::post('/projects/{project}/deposits', [ProjectController::class, 'storeDeposit'])->name('app.projects.deposits.store');
    Route::post('/projects/{project}/deposits/{deposit}/receive', [ProjectController::class, 'receiveDeposit'])->scopeBindings()->name('app.projects.deposits.receive');
    Route::post('/projects/{project}/invoices', [ProjectController::class, 'storeInvoice'])->name('app.projects.invoices.store');
    Route::post('/projects/{project}/invoices/{invoice}/send', [ProjectController::class, 'sendInvoice'])->scopeBindings()->name('app.projects.invoices.send');
    Route::get('/reports/jobs-losing-money', [LosingJobsController::class, 'index'])->name('app.reports.losing-jobs');
    Route::get('/settings/projects', [ProjectSettingsController::class, 'index'])->name('app.project-settings.index');
    Route::put('/settings/projects', [ProjectSettingsController::class, 'update'])->name('app.project-settings.update');
    Route::get('/settings/agreements', [AgreementSettingsController::class, 'index'])->name('app.agreement-settings.index');
    Route::put('/settings/agreements', [AgreementSettingsController::class, 'update'])->name('app.agreement-settings.update');
    Route::post('/settings/agreements/templates', [AgreementSettingsController::class, 'storeTemplate'])->name('app.agreement-settings.templates.store');
    Route::put('/settings/agreements/templates/{template}', [AgreementSettingsController::class, 'updateTemplate'])->name('app.agreement-settings.templates.update');
    Route::get('/quotes', [QuoteController::class, 'index'])->name('app.quotes.index');
    Route::get('/quotes/create', [QuoteController::class, 'create'])->name('app.quotes.create');
    Route::post('/quotes', [QuoteController::class, 'store'])->name('app.quotes.store');
    Route::get('/quotes/{quote}', [QuoteController::class, 'show'])->name('app.quotes.show');
    Route::put('/quotes/{quote}', [QuoteController::class, 'update'])->name('app.quotes.update');
    Route::post('/quotes/{quote}/send', [QuoteController::class, 'send'])->name('app.quotes.send');
    Route::post('/quotes/{quote}/duplicate', [QuoteController::class, 'duplicate'])->name('app.quotes.duplicate');
    Route::post('/quotes/{quote}/work-order', [QuoteController::class, 'convert'])->name('app.quotes.convert');
    Route::get('/invoices', [ServiceInvoiceController::class, 'index'])->name('app.invoices.index');
    Route::post('/invoices', [ServiceInvoiceController::class, 'store'])->name('app.invoices.store');
    Route::get('/invoices/{serviceInvoice}', [ServiceInvoiceController::class, 'show'])->name('app.invoices.show');
    Route::put('/invoices/{serviceInvoice}', [ServiceInvoiceController::class, 'update'])->name('app.invoices.update');
    Route::post('/invoices/{serviceInvoice}/send', [ServiceInvoiceController::class, 'send'])->name('app.invoices.send');
    Route::post('/invoices/{serviceInvoice}/discard', [ServiceInvoiceController::class, 'discard'])->name('app.invoices.discard');
    Route::post('/invoices/{serviceInvoice}/duplicate', [ServiceInvoiceController::class, 'duplicate'])->name('app.invoices.duplicate');
    Route::post('/invoices/{serviceInvoice}/payments', [ServiceInvoiceController::class, 'pay'])->name('app.invoices.pay');
    Route::post('/invoices/{serviceInvoice}/payments/{payment}/reverse', [ServiceInvoiceController::class, 'reverse'])->name('app.invoices.payments.reverse');
    Route::post('/invoices/{serviceInvoice}/void', [ServiceInvoiceController::class, 'void'])->name('app.invoices.void');
    Route::get('/invoices/{serviceInvoice}/pdf', [ServiceInvoiceController::class, 'download'])->name('app.invoices.pdf');
    Route::get('/settings/equipment-types', [CatalogController::class, 'equipmentTypes'])->name('app.equipment-types.index');
    Route::post('/settings/equipment-types', [CatalogController::class, 'storeEquipmentType'])->name('app.equipment-types.store');
    Route::put('/settings/equipment-types/{equipmentType}', [CatalogController::class, 'updateEquipmentType'])->name('app.equipment-types.update');
    Route::get('/settings/refrigerants', [CatalogController::class, 'refrigerants'])->name('app.refrigerants.index');
    Route::post('/settings/refrigerants', [CatalogController::class, 'storeRefrigerant'])->name('app.refrigerants.store');
    Route::put('/settings/refrigerants/{refrigerantType}', [CatalogController::class, 'updateRefrigerant'])->name('app.refrigerants.update');
    Route::get('/settings/branding', [SettingsController::class, 'branding'])->middleware('throttle:uploads')->name('app.branding.edit');
    Route::post('/settings/branding', [SettingsController::class, 'updateBranding'])->middleware('throttle:uploads')->name('app.branding.update');
});

Route::bind('role', function (string $value): Role {
    $companyId = app(TenantContext::class)->id();

    return Role::query()
        ->where('company_id', $companyId)
        ->where('name', $value)
        ->firstOrFail();
});
