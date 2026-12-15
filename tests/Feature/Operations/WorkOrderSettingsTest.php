<?php

declare(strict_types=1);

use App\Actions\Companies\ProvisionCompany;
use App\Enums\RoleName;
use App\Models\Activity;
use App\Models\ChecklistTemplate;
use App\Models\ChecklistTemplateItem;
use App\Models\EquipmentType;
use App\Models\LaborRate;
use App\Models\User;
use App\Models\WorkOrderPriority;
use App\Models\WorkOrderType;
use App\Services\SettingsResolver;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('renders job settings for an admin and rejects other roles', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $provision = app(ProvisionCompany::class);
    $dispatcher = User::factory()->forCompany($company)->create();
    $technician = User::factory()->forCompany($company)->create();
    $accountant = User::factory()->forCompany($company)->create();
    $provision->assign($dispatcher, RoleName::Dispatcher);
    $provision->assign($technician, RoleName::Technician);
    $provision->assign($accountant, RoleName::Accountant);

    $this->actingAs($admin)->get('/app/settings/work-orders')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('App/Settings/WorkOrders')
            ->where('abilities.types', true)
            ->where('abilities.billing', true)
            ->where('settings.availability_policy', 'warn')
            ->has('types', WorkOrderType::query()->count())
            ->has('equipment_types'));

    $this->flushSession();
    $this->actingAs($dispatcher)->get('/app/settings/work-orders')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('abilities.billing', false)->where('abilities.types', true));
    expect($admin->hasPermissionTo('billing-settings.manage'))->toBeTrue()
        ->and($dispatcher->hasPermissionTo('billing-settings.manage'))->toBeFalse();
    $this->flushSession();
    $this->actingAs($admin)->get('/app/roles')
        ->assertOk()
        ->assertSee('Manage billing settings', false)
        ->assertSee('billing-settings.manage', false);
    $this->flushSession();
    $this->actingAs($technician)->get('/app/settings/work-orders')->assertForbidden();
    $this->flushSession();
    $this->actingAs($accountant)->get('/app/settings/work-orders')->assertForbidden();
    $this->flushSession();
    $this->actingAs($technician)->post('/app/settings/work-orders/types', [
        'name' => 'Tune up',
        'slug' => 'tune-up',
        'history_event_type' => 'maintenance',
        'is_active' => true,
    ])->assertForbidden();
});

it('saves types, priorities, rates, checklists, and job settings for this company only', function () {
    [$admin, $company] = workspace();
    [$otherAdmin] = workspace();
    app(TenantContext::class)->set($company->id);
    $dispatcher = User::factory()->forCompany($company)->create();
    app(ProvisionCompany::class)->assign($dispatcher, RoleName::Dispatcher);
    $equipment = EquipmentType::query()->where('slug', 'rtu')->firstOrFail();
    $repair = WorkOrderType::query()->where('slug', 'repair')->firstOrFail();

    $this->actingAs($admin)->post('/app/settings/work-orders/types', [
        'name' => 'Tune up',
        'slug' => 'repair',
        'history_event_type' => 'maintenance',
        'is_active' => true,
    ])->assertSessionHasErrors('slug');

    $this->actingAs($admin)->post('/app/settings/work-orders/types', [
        'name' => 'Tune up',
        'slug' => 'tune-up',
        'history_event_type' => 'maintenance',
        'is_active' => true,
    ])->assertRedirect();

    expect(WorkOrderType::query()->where('slug', 'tune-up')->count())->toBe(1)
        ->and(Activity::query()->where('event', 'work_order_types.created')->count())->toBe(1);

    $this->actingAs($admin)->post('/app/settings/work-orders/priorities', [
        'name' => 'Same day',
        'slug' => 'same-day',
        'rank' => 15,
        'is_active' => true,
    ])->assertRedirect();

    $this->actingAs($admin)->post('/app/settings/work-orders/rates', [
        'name' => 'After hours',
        'hourly_rate_cents' => 14000,
        'is_default' => true,
        'is_active' => true,
    ])->assertRedirect();

    expect(LaborRate::query()->where('is_default', true)->count())->toBe(1)
        ->and(LaborRate::query()->where('name', 'After hours')->value('hourly_rate_cents'))->toBe(14000);

    $this->actingAs($admin)->post('/app/settings/work-orders/checklists', [
        'name' => 'Spring visit',
        'slug' => 'spring-visit',
        'work_order_type_ulid' => $repair->ulid,
        'equipment_type_ulid' => $equipment->ulid,
        'is_active' => true,
        'items' => [
            ['label' => 'Filters', 'item_type' => 'check', 'is_required' => true, 'sort' => 0],
            ['label' => 'Photo', 'item_type' => 'photo_required', 'is_required' => true, 'sort' => 1],
            ['label' => 'Sign', 'item_type' => 'signature_required', 'is_required' => true, 'sort' => 2],
        ],
    ])->assertRedirect();

    $template = ChecklistTemplate::query()->where('slug', 'spring-visit')->firstOrFail();
    expect($template->getAttribute('work_order_type_id'))->toBe($repair->id)
        ->and(ChecklistTemplateItem::query()->where('checklist_template_id', $template->id)->count())->toBe(3);

    $this->actingAs($admin)->put('/app/settings/work-orders/settings', [
        'tax_rate_bps' => 825,
        'availability_policy' => 'block',
        'notifications' => [
            'job_scheduled' => false,
            'job_assigned' => true,
            'quote_sent' => true,
            'invoice_sent' => false,
        ],
    ])->assertRedirect()->assertSessionHas('success', 'Saved.');

    $resolver = app(SettingsResolver::class);
    expect($resolver->integer($company, 'work_orders.tax_rate_bps'))->toBe(825)
        ->and($resolver->text($company, 'work_orders.availability_policy'))->toBe('block')
        ->and($resolver->booleanMap($company, 'work_orders.notifications')['job_scheduled'])->toBeFalse()
        ->and(Activity::query()->where('event', 'work_orders.settings_updated')->count())->toBe(1);

    $this->flushSession();
    $this->actingAs($dispatcher)->put('/app/settings/work-orders/settings', [
        'tax_rate_bps' => 100,
        'availability_policy' => 'warn',
    ])->assertForbidden();
    expect($resolver->integer($company, 'work_orders.tax_rate_bps'))->toBe(825);

    $this->actingAs($dispatcher)->put('/app/settings/work-orders/settings', [
        'notifications' => [
            'job_scheduled' => true,
            'job_assigned' => true,
            'quote_sent' => true,
            'invoice_sent' => true,
        ],
    ])->assertRedirect();
    expect($resolver->booleanMap($company, 'work_orders.notifications')['job_scheduled'])->toBeTrue()
        ->and($resolver->integer($company, 'work_orders.tax_rate_bps'))->toBe(825);

    $this->flushSession();
    $this->actingAs($otherAdmin)->put('/app/settings/work-orders/types/'.$repair->ulid, [
        'name' => 'Stolen',
        'slug' => 'stolen',
        'history_event_type' => 'repair',
        'is_active' => true,
    ])->assertNotFound();

    expect($repair->fresh()?->name)->not->toBe('Stolen');
});

it('rejects a checklist tied to another company type', function () {
    [$admin, $company] = workspace();
    [$otherAdmin, $otherCompany] = workspace();
    app(TenantContext::class)->set($otherCompany->id);
    $foreign = WorkOrderType::query()->where('slug', 'repair')->firstOrFail();
    app(TenantContext::class)->set($company->id);

    $this->actingAs($admin)->post('/app/settings/work-orders/checklists', [
        'name' => 'Foreign',
        'slug' => 'foreign-list',
        'work_order_type_ulid' => $foreign->ulid,
        'equipment_type_ulid' => '',
        'is_active' => true,
        'items' => [
            ['label' => 'Check', 'item_type' => 'check', 'is_required' => true, 'sort' => 0],
        ],
    ])->assertSessionHasErrors('work_order_type_ulid');

    expect(ChecklistTemplate::query()->where('slug', 'foreign-list')->count())->toBe(0);
    $this->flushSession();
    $this->actingAs($otherAdmin)->put('/app/settings/work-orders/priorities/'.WorkOrderPriority::query()->where('slug', 'normal')->firstOrFail()->ulid, [
        'name' => 'Nope',
        'slug' => 'nope',
        'rank' => 1,
        'is_active' => true,
    ])->assertNotFound();
});
