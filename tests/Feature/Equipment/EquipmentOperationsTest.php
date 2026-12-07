<?php

declare(strict_types=1);

use App\Models\Equipment;
use App\Models\EquipmentFile;
use App\Models\EquipmentServiceEvent;
use App\Models\EquipmentType;
use App\Models\Location;
use App\Models\PlatformSetting;
use App\Services\Equipment\ReplacementFlagEvaluator;
use App\Services\Equipment\ReplacementFlagRefresher;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpKernel\Exception\HttpException;

uses(RefreshDatabase::class);

it('moves, decommissions, and replaces a unit inside one transaction', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $location = Location::factory()->create();
    $other = Location::factory()->create(['customer_id' => $location->customer_id]);
    $unit = Equipment::factory()->create([
        'location_id' => $location->id,
        'manufacturer' => 'Carrier',
        'serial_number' => 'CAR-1',
    ]);

    $this->actingAs($admin)->post('/app/equipment/'.$unit->ulid.'/move', [
        'location_ulid' => $other->ulid,
        'reason' => 'Roof work',
    ])->assertRedirect();

    expect($unit->fresh()?->location_id)->toBe($other->id)
        ->and(EquipmentServiceEvent::query()->where('event_type', 'moved')->count())->toBe(1);

    $this->actingAs($admin)->post('/app/equipment/'.$unit->ulid.'/decommission', [
        'reason' => 'End of life',
    ])->assertRedirect();

    $this->actingAs($admin)->post('/app/equipment/'.$unit->fresh()?->ulid.'/move', [
        'location_ulid' => $location->ulid,
        'reason' => 'Should fail',
    ])->assertSessionHasErrors('equipment');

    $active = Equipment::factory()->create([
        'location_id' => $location->id,
        'manufacturer' => 'Lennox',
        'serial_number' => 'LEN-1',
    ]);
    $before = Equipment::query()->count();

    $this->actingAs($admin)->post('/app/equipment/'.$active->ulid.'/replace', [
        'reason' => 'Compressor failed',
        'manufacturer' => 'Lennox',
        'serial_number' => 'LEN-1',
    ])->assertSessionHasErrors('serial_number');

    expect(Equipment::query()->count())->toBe($before)
        ->and($active->fresh()?->status->value)->toBe('active');

    $this->actingAs($admin)->post('/app/equipment/'.$active->ulid.'/replace', [
        'reason' => 'Compressor failed',
        'manufacturer' => 'Lennox',
        'serial_number' => 'LEN-2',
    ])->assertRedirect();

    $replaced = $active->fresh();
    expect($replaced?->status->value)->toBe('replaced')
        ->and($replaced?->getAttribute('replaced_by_equipment_id'))->not->toBeNull()
        ->and(EquipmentServiceEvent::query()->where('equipment_id', $active->id)->where('event_type', 'replaced')->count())->toBe(1);

    $this->actingAs($admin)->post('/app/equipment/'.$active->ulid.'/replace', [
        'reason' => 'Again',
        'manufacturer' => 'Lennox',
        'serial_number' => 'LEN-3',
    ])->assertSessionHasErrors('equipment');
});

it('filters warranty status in sql for the expiry day and the day after', function () {
    [$admin, $company] = workspace();
    $company->forceFill(['timezone' => 'America/Chicago'])->save();
    app(TenantContext::class)->set($company->id);
    $today = now('America/Chicago')->toDateString();
    $yesterday = now('America/Chicago')->subDay()->toDateString();
    $location = Location::factory()->create();
    $due = Equipment::factory()->create(['location_id' => $location->id, 'manufacturer' => 'DueCo']);
    $past = Equipment::factory()->create(['location_id' => $location->id, 'manufacturer' => 'PastCo']);
    $due->forceFill(['warranty_parts_expires_on' => $today, 'warranty_labor_expires_on' => null, 'warranty_expiry' => null])->save();
    $past->forceFill(['warranty_parts_expires_on' => $yesterday, 'warranty_labor_expires_on' => null, 'warranty_expiry' => null])->save();

    $this->actingAs($admin)->get('/app/equipment?warranty=expiring_soon')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('equipment.data', 1)
            ->where('equipment.data.0.ulid', $due->ulid));

    $this->actingAs($admin)->get('/app/equipment?warranty=expired')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('equipment.data', 1)
            ->where('equipment.data.0.ulid', $past->ulid));
});

it('rejects unsafe uploads and keeps files off the public disk', function () {
    [$admin, $company] = workspace();
    [$other] = workspace('Other Mechanical');
    app(TenantContext::class)->set($company->id);
    PlatformSetting::put('equipment.files.max_bytes', '80');
    $unit = Equipment::factory()->create();
    $image = imagecreatetruecolor(8, 8);
    ob_start();
    imagejpeg($image);
    $jpeg = ob_get_clean();
    imagedestroy($image);

    $this->actingAs($admin)->post('/app/equipment/'.$unit->ulid.'/files', [
        'kind' => 'photo',
        'file' => UploadedFile::fake()->createWithContent('shell.php.jpg', is_string($jpeg) ? $jpeg : ''),
    ])->assertSessionHasErrors('file');

    $this->actingAs($admin)->post('/app/equipment/'.$unit->ulid.'/files', [
        'kind' => 'photo',
        'file' => UploadedFile::fake()->createWithContent('photo.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>'),
    ])->assertSessionHasErrors('file');

    $this->actingAs($admin)->post('/app/equipment/'.$unit->ulid.'/files', [
        'kind' => 'photo',
        'file' => UploadedFile::fake()->createWithContent('photo.jpg', "\xFF\xD8\xFF broken"),
    ])->assertSessionHasErrors('file');

    $this->actingAs($admin)->post('/app/equipment/'.$unit->ulid.'/files', [
        'kind' => 'photo',
        'file' => UploadedFile::fake()->createWithContent('empty.jpg', ''),
    ])->assertSessionHasErrors('file');

    PlatformSetting::put('equipment.files.max_bytes', '10485760');
    $this->actingAs($admin)->post('/app/equipment/'.$unit->ulid.'/files', [
        'kind' => 'photo',
        'file' => UploadedFile::fake()->createWithContent('unit.jpg', is_string($jpeg) ? $jpeg : ''),
    ])->assertRedirect();

    $this->actingAs($admin)->post('/app/equipment/'.$unit->ulid.'/files', [
        'kind' => 'photo',
        'file' => UploadedFile::fake()->createWithContent('WhatsApp Image 2026-12-07 at 7.13.45 PM.jpeg', is_string($jpeg) ? $jpeg : ''),
    ])->assertRedirect()->assertSessionDoesntHaveErrors();

    $gif = imagecreatetruecolor(1, 1);
    ob_start();
    imagegif($gif);
    $gifBytes = ob_get_clean();
    imagedestroy($gif);
    $this->actingAs($admin)->post('/app/equipment/'.$unit->ulid.'/files', [
        'kind' => 'photo',
        'file' => UploadedFile::fake()->createWithContent('site.photo.gif', is_string($gifBytes) ? $gifBytes : ''),
    ])->assertRedirect()->assertSessionDoesntHaveErrors();

    $this->actingAs($admin)->post('/app/equipment/'.$unit->ulid.'/files', [
        'kind' => 'document',
        'file' => UploadedFile::fake()->createWithContent('service notes.txt', 'Filter replaced.'),
    ])->assertRedirect()->assertSessionDoesntHaveErrors();

    $docx = sys_get_temp_dir().DIRECTORY_SEPARATOR.'equip-'.uniqid().'.docx';
    $zip = new ZipArchive;
    $zip->open($docx, ZipArchive::CREATE);
    $zip->addFromString('word/document.xml', '<document>notes</document>');
    $zip->close();
    $this->actingAs($admin)->post('/app/equipment/'.$unit->ulid.'/files', [
        'kind' => 'document',
        'file' => new UploadedFile($docx, 'service.notes.docx', 'application/zip', null, true),
    ])->assertRedirect()->assertSessionDoesntHaveErrors()->assertSessionMissing('error');

    expect(EquipmentFile::query()->where('original_name', 'service.notes.docx')->exists())->toBeTrue();

    $file = EquipmentFile::query()->where('original_name', 'unit.jpg')->firstOrFail();
    expect(EquipmentFile::query()->where('original_name', 'WhatsApp Image 2026-12-07 at 7.13.45 PM.jpeg')->exists())->toBeTrue();
    expect($file->getAttribute('stored_path'))->toStartWith('companies/')
        ->and($file->getAttribute('thumbnail_path'))->not->toBeNull();

    expect($this->get('/storage/'.$file->getAttribute('stored_path'))->status())->toBeIn([403, 404]);
    $this->actingAs($admin)->get('/app/equipment/'.$unit->ulid.'/files/'.$file->ulid)
        ->assertOk()
        ->assertHeader('x-content-type-options', 'nosniff');

    $file->setAttribute('thumbnail_path', null);
    $file->save();
    $this->actingAs($admin)->get('/app/equipment/'.$unit->ulid.'/files/'.$file->ulid.'/thumbnail')
        ->assertOk()
        ->assertHeader('content-type', 'image/jpeg');
    expect($file->fresh()?->getAttribute('thumbnail_path'))->not->toBeNull();

    $download = $this->actingAs($admin)->get('/app/equipment/'.$unit->ulid.'/files/'.$file->ulid.'?download=1');
    $download->assertOk();
    expect((string) $download->headers->get('content-disposition'))->toContain('attachment');

    $this->flushSession();
    $this->actingAs($other)->get('/app/equipment/'.$unit->ulid.'/files/'.$file->ulid)->assertNotFound();
});

it('gives the same response for every unrecognized scan', function () {
    [$admin, $company] = workspace();
    [$otherAdmin, $other] = workspace('Scan Other');
    app(TenantContext::class)->set($company->id);
    $own = Equipment::factory()->create();
    app(TenantContext::class)->set($other->id);
    $foreign = Equipment::factory()->create();

    $this->actingAs($admin)->post('/app/scan', ['code' => $own->qr_token])
        ->assertRedirect('/app/equipment/'.$own->ulid);

    $unknown = $this->actingAs($admin)->post('/app/scan', ['code' => 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa']);
    $foreignResponse = $this->actingAs($admin)->post('/app/scan', ['code' => $foreign->qr_token]);

    expect($unknown->getSession()->get('error'))->toBe('That code was not recognized.')
        ->and($foreignResponse->getSession()->get('error'))->toBe('That code was not recognized.');

    $this->flushSession();
    $this->actingAs($otherAdmin)->post('/app/scan', ['code' => $own->qr_token])
        ->assertSessionHas('error', 'That code was not recognized.');
});

it('clears a flag dismissal when the reasons change', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $type = EquipmentType::query()->where('slug', 'furnace')->firstOrFail();
    $unit = Equipment::factory()->create(['install_date' => now()->subYears(21)->toDateString()]);
    $unit->setAttribute('equipment_type_id', $type->id);
    $unit->save();
    app(ReplacementFlagRefresher::class)->refresh($unit);
    $signature = app(ReplacementFlagEvaluator::class)->signature(is_array($unit->fresh()?->replacement_reasons) ? $unit->fresh()->replacement_reasons : []);
    $unit->forceFill([
        'flag_dismissed_until' => now()->addMonth()->toDateString(),
        'flag_dismissed_reason' => 'Budget next quarter',
        'flag_dismissed_signature' => $signature,
        'flag_dismissed_by' => $admin->id,
    ])->save();

    $this->actingAs($admin)->post('/app/equipment/'.$unit->ulid.'/events', [
        'event_type' => 'repair',
        'occurred_at' => now()->subHour()->toDateTimeString(),
        'summary' => 'Third failure',
        'is_failure' => true,
    ])->assertRedirect();

    $this->actingAs($admin)->post('/app/equipment/'.$unit->ulid.'/events', [
        'event_type' => 'repair',
        'occurred_at' => now()->subMinutes(30)->toDateTimeString(),
        'summary' => 'Fourth failure',
        'is_failure' => true,
    ])->assertRedirect();

    $this->actingAs($admin)->post('/app/equipment/'.$unit->ulid.'/events', [
        'event_type' => 'repair',
        'occurred_at' => now()->subMinutes(10)->toDateTimeString(),
        'summary' => 'Fifth failure',
        'is_failure' => true,
    ])->assertRedirect();

    expect($unit->fresh()?->getAttribute('flag_dismissed_signature'))->toBeNull();
});

it('turns a failed write into a friendly flash and keeps the reference in the log', function () {
    [$admin] = workspace();
    Route::middleware(['web', 'auth', 'verified', 'active', 'tenant'])->post('/app/_boom', function (): void {
        throw new RuntimeException('SQLSTATE[HY000] select * from users');
    });
    $logged = null;
    Log::listen(function ($message) use (&$logged): void {
        $logged = $message;
    });

    $this->actingAs($admin)->post('/app/_boom')->assertRedirect()->assertSessionHas('error');

    $error = session('error');
    $reference = session('error_reference');
    expect($error)->toBe('We could not save your changes. Nothing was saved.')
        ->and($reference)->toStartWith('ERR-')
        ->and($logged?->context['reference'] ?? null)->toBe($reference);

    config(['app.debug' => false]);
    Route::middleware(['web', 'auth', 'verified', 'active', 'tenant'])->get('/app/_boom-get', function (): void {
        throw new RuntimeException('SQLSTATE secret');
    });
    $this->actingAs($admin)->get('/app/_boom-get')
        ->assertStatus(500)
        ->assertInertia(fn (Assert $page) => $page
            ->component('Errors/Show')
            ->where('status', 500)
            ->where('message', 'Something went wrong. The request did not finish. Try again in a moment.'))
        ->assertDontSee('SQLSTATE', false)
        ->assertDontSee('RuntimeException', false);

    Route::middleware(['web', 'auth', 'verified', 'active', 'tenant'])->get('/app/_expired', function (): void {
        throw new HttpException(419);
    });
    Route::middleware(['web', 'auth', 'verified', 'active', 'tenant'])->get('/app/_limited', function (): void {
        throw new HttpException(429);
    });
    $this->actingAs($admin)->get('/app/_expired')
        ->assertStatus(419)
        ->assertInertia(fn (Assert $page) => $page->where('message', 'Your session expired. Please refresh and try again.'));
    $this->actingAs($admin)->get('/app/_limited')
        ->assertStatus(429)
        ->assertInertia(fn (Assert $page) => $page->where('message', 'Too many requests. Wait a moment and try again.'));

    Route::middleware(['web', 'auth', 'verified', 'active', 'tenant'])->get('/app/_down', function (): void {
        throw new HttpException(503);
    });
    $this->actingAs($admin)->get('/app/_down')
        ->assertStatus(503)
        ->assertInertia(fn (Assert $page) => $page
            ->component('Errors/Show')
            ->where('message', 'Ductworkos is briefly unavailable. Please try again shortly.'));
});

it('encrypts leftover plaintext access notes once', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $location = Location::factory()->create();
    DB::table('locations')->where('id', $location->id)->update(['access_notes' => 'gate code 4412']);

    $this->artisan('locations:encrypt-access-notes')->assertSuccessful();
    $stored = DB::table('locations')->where('id', $location->id)->value('access_notes');
    expect($stored)->not->toBe('gate code 4412')
        ->and($location->fresh()?->access_notes)->toBe('gate code 4412');

    $this->artisan('locations:encrypt-access-notes')->assertSuccessful();
    expect(DB::table('locations')->where('id', $location->id)->value('access_notes'))->toBe($stored);
});
