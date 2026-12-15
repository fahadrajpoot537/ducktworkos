<?php

declare(strict_types=1);

use App\Actions\Companies\ProvisionCompany;
use App\Enums\RoleName;
use App\Enums\SubscriptionStatus;
use App\Models\Customer;
use App\Models\Location;
use App\Models\Subscription;
use App\Models\Technician;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderChecklist;
use App\Models\WorkOrderChecklistItem;
use App\Models\WorkOrderFile;
use App\Models\WorkOrderLaborEntry;
use App\Models\WorkOrderMaterialEntry;
use App\Models\WorkOrderNote;
use App\Models\WorkOrderPriority;
use App\Models\WorkOrderType;
use App\Services\Billing\SubscriptionStateMachine;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

it('returns the existing field row when a sync is replayed', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $customer = Customer::factory()->create();
    $location = Location::factory()->create(['customer_id' => $customer->id]);
    $type = WorkOrderType::query()->where('slug', 'installation')->firstOrFail();
    $priority = WorkOrderPriority::query()->where('slug', 'normal')->firstOrFail();
    $tech = Technician::query()->create(['first_name' => 'Sam', 'last_name' => 'Field', 'status' => 'active']);
    $this->actingAs($admin)->post('/app/work-orders', [
        'title' => 'Sync job',
        'customer_ulid' => $customer->ulid,
        'location_ulid' => $location->ulid,
        'type_ulid' => $type->ulid,
        'priority_ulid' => $priority->ulid,
    ])->assertRedirect();
    $order = WorkOrder::query()->where('title', 'Sync job')->firstOrFail();
    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/assign', ['technician_ulid' => $tech->ulid])->assertRedirect();
    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/start')->assertRedirect();

    $note = (string) Str::uuid();
    $firstNote = $this->actingAs($admin)->postJson('/app/work-orders/'.$order->ulid.'/notes', [
        'body' => 'Belts look fine.',
        'visibility' => 'internal',
        'client_uuid' => $note,
    ])->assertOk();
    $secondNote = $this->actingAs($admin)->postJson('/app/work-orders/'.$order->ulid.'/notes', [
        'body' => 'Belts look fine.',
        'visibility' => 'internal',
        'client_uuid' => $note,
    ])->assertOk();
    expect($firstNote->json('ulid'))->toBe($secondNote->json('ulid'))
        ->and(WorkOrderNote::query()->where('work_order_id', $order->id)->count())->toBe(1);

    $labor = (string) Str::uuid();
    $firstLabor = $this->actingAs($admin)->postJson('/app/work-orders/'.$order->ulid.'/labor', [
        'technician_ulid' => $tech->ulid,
        'minutes' => 30,
        'billable' => true,
        'description' => 'Time on site',
        'client_uuid' => $labor,
    ])->assertOk();
    $this->actingAs($admin)->postJson('/app/work-orders/'.$order->ulid.'/labor', [
        'technician_ulid' => $tech->ulid,
        'minutes' => 30,
        'billable' => true,
        'description' => 'Time on site',
        'client_uuid' => $labor,
    ])->assertOk()->assertJsonPath('ulid', $firstLabor->json('ulid'));
    expect(WorkOrderLaborEntry::query()->where('work_order_id', $order->id)->count())->toBe(1);

    $material = (string) Str::uuid();
    $firstMaterial = $this->actingAs($admin)->postJson('/app/work-orders/'.$order->ulid.'/materials', [
        'description' => 'Belt',
        'quantity' => '1',
        'unit_cost_cents' => 500,
        'unit_price_cents' => 800,
        'billable' => true,
        'taxable' => false,
        'client_uuid' => $material,
    ])->assertOk();
    $this->actingAs($admin)->postJson('/app/work-orders/'.$order->ulid.'/materials', [
        'description' => 'Belt',
        'quantity' => '1',
        'unit_cost_cents' => 500,
        'unit_price_cents' => 800,
        'billable' => true,
        'taxable' => false,
        'client_uuid' => $material,
    ])->assertOk()->assertJsonPath('ulid', $firstMaterial->json('ulid'));
    expect(WorkOrderMaterialEntry::query()->where('work_order_id', $order->id)->count())->toBe(1);

    $photo = (string) Str::uuid();
    $firstPhoto = $this->actingAs($admin)->postJson('/app/work-orders/'.$order->ulid.'/files', [
        'kind' => 'photo',
        'client_uuid' => $photo,
        'file' => UploadedFile::fake()->createWithContent('photo.jpg', syncJpeg()),
    ])->assertOk();
    $this->actingAs($admin)->postJson('/app/work-orders/'.$order->ulid.'/files', [
        'kind' => 'photo',
        'client_uuid' => $photo,
        'file' => UploadedFile::fake()->createWithContent('photo.jpg', syncJpeg()),
    ])->assertOk()->assertJsonPath('ulid', $firstPhoto->json('ulid'));
    expect(WorkOrderFile::query()->where('work_order_id', $order->id)->where('kind', 'photo')->count())->toBe(1);

    $signature = (string) Str::uuid();
    $firstSignature = $this->actingAs($admin)->postJson('/app/work-orders/'.$order->ulid.'/signature', [
        'signer_name' => 'Pat Customer',
        'client_uuid' => $signature,
        'file' => UploadedFile::fake()->createWithContent('signature.png', syncPng()),
    ])->assertOk();
    $this->actingAs($admin)->postJson('/app/work-orders/'.$order->ulid.'/signature', [
        'signer_name' => 'Pat Customer',
        'client_uuid' => $signature,
        'file' => UploadedFile::fake()->createWithContent('signature.png', syncPng()),
    ])->assertOk()->assertJsonPath('ulid', $firstSignature->json('ulid'));
    expect(WorkOrderFile::query()->where('work_order_id', $order->id)->where('kind', 'signature')->count())->toBe(1);

    $maintenance = WorkOrderType::query()->where('slug', 'maintenance')->firstOrFail();
    $this->actingAs($admin)->post('/app/work-orders', [
        'title' => 'Sync checklist',
        'customer_ulid' => $customer->ulid,
        'location_ulid' => $location->ulid,
        'type_ulid' => $maintenance->ulid,
        'priority_ulid' => $priority->ulid,
    ])->assertRedirect();
    $checkOrder = WorkOrder::query()->where('title', 'Sync checklist')->firstOrFail();
    $this->actingAs($admin)->post('/app/work-orders/'.$checkOrder->ulid.'/assign', ['technician_ulid' => $tech->ulid])->assertRedirect();
    $this->actingAs($admin)->post('/app/work-orders/'.$checkOrder->ulid.'/start')->assertRedirect();
    $listIds = WorkOrderChecklist::query()->where('work_order_id', $checkOrder->id)->pluck('id');
    $item = WorkOrderChecklistItem::query()->whereIn('work_order_checklist_id', $listIds)->where('item_type', 'check')->first();
    expect($item)->not->toBeNull();
    $answer = (string) Str::uuid();
    $firstAnswer = $this->actingAs($admin)->postJson('/app/work-orders/'.$checkOrder->ulid.'/checklist/'.$item->ulid, [
        'value_check' => true,
        'client_uuid' => $answer,
    ])->assertOk();
    $this->actingAs($admin)->postJson('/app/work-orders/'.$checkOrder->ulid.'/checklist/'.$item->ulid, [
        'value_check' => true,
        'client_uuid' => $answer,
    ])->assertOk()->assertJsonPath('ulid', $firstAnswer->json('ulid'));
    expect(WorkOrderChecklistItem::query()->where('client_uuid', $answer)->count())->toBe(1);

    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/complete', [
        'completion_summary' => 'Installed.',
        'failure_found' => false,
        'recommended_next_action' => 'close',
    ])->assertRedirect();
    $this->actingAs($admin)->postJson('/app/work-orders/'.$order->ulid.'/notes', [
        'body' => 'Too late.',
        'visibility' => 'internal',
        'client_uuid' => (string) Str::uuid(),
    ])->assertStatus(422)->assertJsonPath('errors.job.0', 'This job is finished. The change was not saved.');
    expect(WorkOrderNote::query()->where('work_order_id', $order->id)->count())->toBe(1);
});

it('hides another company job and blocks a suspended replay', function () {
    [$admin, $company] = workspace();
    [$otherAdmin] = workspace();
    app(TenantContext::class)->set($company->id);
    $provision = app(ProvisionCompany::class);
    $technicianUser = User::factory()->forCompany($company)->create();
    $provision->assign($technicianUser, RoleName::Technician);
    $tech = Technician::query()->create([
        'first_name' => 'Terry',
        'last_name' => 'Tech',
        'status' => 'active',
        'user_id' => $technicianUser->id,
    ]);
    $other = Technician::query()->create(['first_name' => 'Dana', 'last_name' => 'Dispatch', 'status' => 'active']);
    $customer = Customer::factory()->create();
    $location = Location::factory()->create(['customer_id' => $customer->id]);
    $type = WorkOrderType::query()->where('slug', 'installation')->firstOrFail();
    $priority = WorkOrderPriority::query()->where('slug', 'normal')->firstOrFail();
    $this->actingAs($admin)->post('/app/work-orders', [
        'title' => 'Assigned once',
        'customer_ulid' => $customer->ulid,
        'location_ulid' => $location->ulid,
        'type_ulid' => $type->ulid,
        'priority_ulid' => $priority->ulid,
    ])->assertRedirect();
    $order = WorkOrder::query()->where('title', 'Assigned once')->firstOrFail();
    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/assign', ['technician_ulid' => $tech->ulid])->assertRedirect();
    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/assign', ['technician_ulid' => $other->ulid])->assertRedirect();

    $this->flushSession();
    $this->actingAs($technicianUser)->postJson('/app/work-orders/'.$order->ulid.'/notes', [
        'body' => 'I am no longer on this job.',
        'visibility' => 'internal',
        'client_uuid' => (string) Str::uuid(),
    ])->assertForbidden();
    expect(WorkOrderNote::query()->count())->toBe(0);

    $this->flushSession();
    $this->actingAs($otherAdmin)->postJson('/app/work-orders/'.$order->ulid.'/notes', [
        'body' => 'Other company',
        'visibility' => 'internal',
        'client_uuid' => (string) Str::uuid(),
    ])->assertNotFound();

    app(TenantContext::class)->set($company->id);
    $subscription = Subscription::query()->where('company_id', $company->id)->firstOrFail();
    app(SubscriptionStateMachine::class)->transition($subscription, SubscriptionStatus::Suspended, 'unpaid');
    $this->flushSession();
    $this->actingAs($admin)->postJson('/app/work-orders/'.$order->ulid.'/notes', [
        'body' => 'Suspended',
        'visibility' => 'internal',
        'client_uuid' => (string) Str::uuid(),
    ])->assertForbidden();
    expect(WorkOrderNote::query()->count())->toBe(0);
});

function syncJpeg(): string
{
    $image = imagecreatetruecolor(8, 8);
    ob_start();
    imagejpeg($image === false ? imagecreatetruecolor(1, 1) : $image);
    $bytes = ob_get_clean();
    if ($image !== false) {
        imagedestroy($image);
    }

    return is_string($bytes) ? $bytes : '';
}

function syncPng(): string
{
    $image = imagecreatetruecolor(8, 8);
    ob_start();
    imagepng($image === false ? imagecreatetruecolor(1, 1) : $image);
    $bytes = ob_get_clean();
    if ($image !== false) {
        imagedestroy($image);
    }

    return is_string($bytes) ? $bytes : '';
}
