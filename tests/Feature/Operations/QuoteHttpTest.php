<?php

declare(strict_types=1);

use App\Actions\Companies\ProvisionCompany;
use App\Enums\RoleName;
use App\Enums\SubscriptionStatus;
use App\Mail\QuoteMail;
use App\Models\CompanyNotification;
use App\Models\Customer;
use App\Models\Equipment;
use App\Models\Location;
use App\Models\Quote;
use App\Models\QuoteItem;
use App\Models\Subscription;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderPriority;
use App\Models\WorkOrderType;
use App\Services\Billing\SubscriptionStateMachine;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('sends a quote through a single-use public link and turns an acceptance into a job', function () {
    [$admin, $company] = workspace();
    [$otherAdmin] = workspace();
    app(TenantContext::class)->set($company->id);
    $customer = Customer::factory()->create(['email' => 'buyer@harbor.test', 'name' => 'Harbor Freight']);
    $location = Location::factory()->create(['customer_id' => $customer->id]);
    $type = WorkOrderType::query()->where('slug', 'repair')->firstOrFail();
    $priority = WorkOrderPriority::query()->where('slug', 'normal')->firstOrFail();

    $this->actingAs($admin)->get('/app/quotes/create')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('App/Quotes/Form')
            ->has('customers')
            ->has('locations')
            ->has('work_orders'));

    assertQueryCount(9, function () use ($admin): void {
        $this->actingAs($admin)->get('/app/quotes')->assertOk();
    });

    $this->actingAs($admin)->post('/app/quotes', [
        'mode' => 'standalone',
        'customer_ulid' => $customer->ulid,
        'location_ulid' => $location->ulid,
        'valid_until' => now()->addDays(14)->toDateString(),
        'lines' => [['description' => 'New condenser', 'quantity' => '1', 'unit_price_cents' => 250000]],
    ])->assertRedirect();

    $quote = Quote::query()->where('customer_id', $customer->id)->firstOrFail();
    expect($quote->number)->toStartWith('Q-')->and($quote->total_cents)->toBe(250000);

    $this->actingAs($admin)->post('/app/quotes', [
        'mode' => 'replacement',
        'work_order_ulid' => 'not-ours',
    ])->assertSessionHasErrors('work_order_ulid');

    $this->actingAs($admin)->post('/app/work-orders', [
        'title' => 'Quote source job',
        'customer_ulid' => $customer->ulid,
        'location_ulid' => $location->ulid,
        'type_ulid' => $type->ulid,
        'priority_ulid' => $priority->ulid,
    ])->assertRedirect();
    $source = WorkOrder::query()->where('title', 'Quote source job')->firstOrFail();
    $this->actingAs($admin)->post('/app/quotes', [
        'mode' => 'replacement',
        'work_order_ulid' => $source->ulid,
        'unit_price_cents' => 1000,
    ])->assertSessionHasErrors('work_order_ulid');
    expect(Quote::query()->where('work_order_id', $source->id)->count())->toBe(0);

    $this->actingAs($admin)->post('/app/quotes/'.$quote->ulid.'/send', [
        'client_uuid' => (string) Str::uuid(),
    ])->assertRedirect();
    $token = null;
    Mail::assertQueued(QuoteMail::class, function (QuoteMail $mail) use (&$token): bool {
        if (preg_match('#/quote/([A-Fa-f0-9]{64})#', $mail->bodyText, $match) !== 1) {
            return false;
        }
        $token = $match[1];

        return true;
    });
    expect($token)->toBeString();

    $this->get('/quote/'.$token)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Public/Quote')->where('quote.number', $quote->number));

    $this->post('/quote/'.$token, ['name' => 'Pat Customer', 'decision' => 'accepted'])
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Public/QuoteThanks'));

    $quote->refresh();
    expect($quote->status->value)->toBe('accepted')
        ->and($quote->accepted_by_name)->toBe('Pat Customer')
        ->and($quote->accepted_at)->not->toBeNull()
        ->and($quote->getAttribute('accepted_ip_hash'))->toBe(hash_hmac('sha256', '127.0.0.1', (string) config('app.key')));

    $reused = $this->post('/quote/'.$token, ['name' => 'Pat Customer', 'decision' => 'accepted']);
    $reused->assertNotFound();
    expect($reused->getContent())->not->toContain($quote->number)->and($reused->getContent())->not->toContain('can no longer');

    $tampered = $this->get('/quote/'.substr((string) $token, 0, 63).(substr((string) $token, -1) === 'a' ? 'b' : 'a'));
    $expiredToken = bin2hex(random_bytes(32));
    $quote->setAttribute('public_token_hash', hash('sha256', $expiredToken));
    $quote->setAttribute('public_token_expires_at', now()->subDay());
    $quote->setAttribute('status', 'sent');
    $quote->save();
    $expired = $this->get('/quote/'.$expiredToken);
    $expired->assertOk()->assertInertia(fn (Assert $page) => $page->component('Public/Quote')->where('expired', true)->where('quote.number', $quote->number));
    $missing = $this->get('/quote/'.str_repeat('ab', 32));
    foreach ([$tampered, $missing, $reused] as $response) {
        $response->assertNotFound();
        $response->assertSee('The link may be out of date, or the record is not in this company.', false);
        $response->assertDontSee($quote->number, false);
    }

    $quote->setAttribute('status', 'accepted');
    $quote->save();
    $this->actingAs($admin)->post('/app/quotes/'.$quote->ulid.'/work-order', [
        'type_ulid' => $type->ulid,
        'priority_ulid' => $priority->ulid,
    ])->assertRedirect();
    $created = WorkOrder::query()->where('source_type', 'quote')->where('source_id', $quote->id)->firstOrFail();
    $this->actingAs($admin)->post('/app/quotes/'.$quote->ulid.'/work-order', [
        'type_ulid' => $type->ulid,
        'priority_ulid' => $priority->ulid,
    ])->assertRedirect();
    expect(WorkOrder::query()->where('source_id', $quote->id)->count())->toBe(1);

    $this->flushSession();
    $this->actingAs($otherAdmin)->get('/app/quotes/'.$quote->ulid)->assertNotFound();
    $this->actingAs($otherAdmin)->put('/app/quotes/'.$quote->ulid, [
        'lines' => [['description' => 'Nope', 'quantity' => '1', 'unit_price_cents' => 1]],
    ])->assertNotFound();
    $this->actingAs($otherAdmin)->post('/app/quotes/'.$quote->ulid.'/send')->assertNotFound();
    $this->actingAs($otherAdmin)->post('/app/quotes/'.$quote->ulid.'/work-order', [
        'type_ulid' => $type->ulid,
        'priority_ulid' => $priority->ulid,
    ])->assertNotFound();
    expect($created->fresh()?->ulid)->toBe($created->ulid);
});

it('limits quote actions by role and public requests by address', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $provision = app(ProvisionCompany::class);
    $technician = User::factory()->forCompany($company)->create();
    $accountant = User::factory()->forCompany($company)->create();
    $provision->assign($technician, RoleName::Technician);
    $provision->assign($accountant, RoleName::Accountant);
    $customer = Customer::factory()->create(['email' => 'buyer@harbor.test']);
    $this->actingAs($admin)->post('/app/quotes', [
        'mode' => 'standalone',
        'customer_ulid' => $customer->ulid,
        'lines' => [['description' => 'Coil', 'quantity' => '1', 'unit_price_cents' => 1000]],
    ])->assertRedirect();
    $quote = Quote::query()->firstOrFail();
    $this->actingAs($admin)->post('/app/quotes/'.$quote->ulid.'/send', [
        'client_uuid' => (string) Str::uuid(),
    ])->assertRedirect();
    $token = null;
    Mail::assertQueued(QuoteMail::class, function (QuoteMail $mail) use (&$token): bool {
        if (preg_match('#/quote/([A-Fa-f0-9]{64})#', $mail->bodyText, $match) !== 1) {
            return false;
        }
        $token = $match[1];

        return true;
    });

    $this->flushSession();
    $this->actingAs($technician)->get('/app/quotes')->assertForbidden();
    $this->actingAs($technician)->get('/app/quotes/create')->assertForbidden();
    $this->actingAs($technician)->post('/app/quotes', [
        'mode' => 'standalone',
        'customer_ulid' => $customer->ulid,
        'lines' => [['description' => 'No', 'quantity' => '1', 'unit_price_cents' => 1]],
    ])->assertForbidden();
    $this->flushSession();
    $this->actingAs($accountant)->get('/app/quotes')->assertOk();
    $this->actingAs($accountant)->get('/app/quotes/create')->assertForbidden();
    $this->actingAs($accountant)->post('/app/quotes/'.$quote->ulid.'/send')->assertForbidden();

    RateLimiter::clear('127.0.0.1');
    for ($attempt = 0; $attempt < 10; $attempt++) {
        $this->get('/quote/'.$token)->assertOk();
    }
    $this->get('/quote/'.$token)->assertTooManyRequests();

    $subscription = Subscription::query()->where('company_id', $company->id)->firstOrFail();
    app(SubscriptionStateMachine::class)->transition($subscription, SubscriptionStatus::Suspended, 'unpaid');
    $this->flushSession();
    $this->actingAs($admin)->get('/app/quotes')->assertForbidden()
        ->assertInertia(fn (Assert $page) => $page->component('App/SubscriptionLocked'));
});

it('replaces a quote link on a new send and keeps it on an identical retry', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $customer = Customer::factory()->create(['email' => 'buyer@harbor.test']);
    $this->actingAs($admin)->post('/app/quotes', [
        'mode' => 'standalone',
        'customer_ulid' => $customer->ulid,
        'lines' => [['description' => 'Coil', 'quantity' => '1', 'unit_price_cents' => 2500]],
    ])->assertRedirect();
    $quote = Quote::query()->firstOrFail();
    $same = (string) Str::uuid();

    $this->actingAs($admin)->post('/app/quotes/'.$quote->ulid.'/send', ['client_uuid' => $same])->assertRedirect();
    $first = null;
    Mail::assertQueued(QuoteMail::class, function (QuoteMail $mail) use (&$first): bool {
        if (preg_match('#/quote/([A-Fa-f0-9]{64})#', $mail->bodyText, $match) !== 1) {
            return false;
        }
        $first = $match[1];

        return true;
    });
    $quote->refresh();
    $hash = $quote->public_token_hash;

    $this->actingAs($admin)->post('/app/quotes/'.$quote->ulid.'/send', ['client_uuid' => $same])->assertRedirect();
    $quote->refresh();
    Mail::assertQueued(QuoteMail::class, 1);
    expect($quote->public_token_hash)->toBe($hash)
        ->and(CompanyNotification::query()->where('kind', 'quote_sent')->count())->toBe(1);
    $this->get('/quote/'.$first)->assertOk();

    $this->actingAs($admin)->post('/app/quotes/'.$quote->ulid.'/send', [
        'client_uuid' => (string) Str::uuid(),
    ])->assertRedirect();
    $quote->refresh();
    expect($quote->public_token_hash)->not->toBe($hash)
        ->and(CompanyNotification::query()->where('kind', 'quote_sent')->count())->toBe(2);
    $second = null;
    Mail::assertQueued(QuoteMail::class, function (QuoteMail $mail) use (&$second, $first): bool {
        if (preg_match('#/quote/([A-Fa-f0-9]{64})#', $mail->bodyText, $match) !== 1) {
            return false;
        }
        if ($match[1] === $first) {
            return true;
        }
        $second = $match[1];

        return true;
    });
    $stale = $this->get('/quote/'.$first);
    $stale->assertNotFound();
    $stale->assertSee('The link may be out of date, or the record is not in this company.', false);
    $stale->assertDontSee($quote->number, false);
    $this->get('/quote/'.$second)->assertOk();
});

it('quotes a replacement from the unit and refuses to send a zero total', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $customer = Customer::factory()->create(['email' => 'buyer@harbor.test']);
    $location = Location::factory()->create(['customer_id' => $customer->id]);
    $unit = Equipment::factory()->create([
        'location_id' => $location->id,
        'unit_tag' => 'RTU-2',
        'manufacturer' => 'Trane',
        'model' => 'YSC120',
        'tonnage' => '10.0',
    ]);
    $type = WorkOrderType::query()->where('slug', 'replacement')->first();
    $type = $type ?? WorkOrderType::query()->where('slug', 'installation')->firstOrFail();
    $priority = WorkOrderPriority::query()->where('slug', 'normal')->firstOrFail();
    $this->actingAs($admin)->post('/app/work-orders', [
        'title' => 'Swap the rooftop unit',
        'customer_ulid' => $customer->ulid,
        'location_ulid' => $location->ulid,
        'equipment_ulid' => $unit->ulid,
        'type_ulid' => $type->ulid,
        'priority_ulid' => $priority->ulid,
    ])->assertRedirect();
    $order = WorkOrder::query()->where('title', 'Swap the rooftop unit')->firstOrFail();

    $this->actingAs($admin)->post('/app/quotes', [
        'mode' => 'replacement',
        'work_order_ulid' => $order->ulid,
    ])->assertRedirect();
    $free = Quote::query()->where('work_order_id', $order->id)->firstOrFail();
    $line = QuoteItem::query()->where('quote_id', $free->id)->firstOrFail();
    expect($line->description)->toBe('RTU-2 Trane YSC120 10.0 ton')
        ->and((float) $line->quantity)->toBe(1.0)
        ->and($line->unit_price_cents)->toBe(0)
        ->and($free->total_cents)->toBe(0);

    $this->actingAs($admin)->post('/app/quotes/'.$free->ulid.'/send', [
        'client_uuid' => (string) Str::uuid(),
    ])->assertSessionHasErrors(['quote' => 'Enter a price before sending this quote.']);
    expect($free->fresh()?->status->value)->toBe('draft');

    $this->actingAs($admin)->post('/app/quotes', [
        'mode' => 'replacement',
        'work_order_ulid' => $order->ulid,
        'unit_price_cents' => 180000,
    ])->assertRedirect();
    $priced = Quote::query()->where('work_order_id', $order->id)->where('total_cents', '>', 0)->firstOrFail();
    expect($priced->total_cents)->toBe(180000);
    $this->actingAs($admin)->post('/app/quotes/'.$priced->ulid.'/send', [
        'client_uuid' => (string) Str::uuid(),
    ])->assertRedirect();
    expect($priced->fresh()?->status->value)->toBe('sent');
});
