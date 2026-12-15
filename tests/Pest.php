<?php

declare(strict_types=1);

use App\Actions\Auth\RegisterCompanyAction;
use App\Models\Company;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

if (getenv('DB_DATABASE') === 'unitledger') {
    fwrite(STDERR, "Refusing to run tests against the unitledger database.\n");
    exit(1);
}

pest()->extend(TestCase::class)->in('Feature', 'Unit');

/**
 * Assert a callback runs exactly $expected queries.
 */
function assertQueryCount(int $expected, callable $callback): void
{
    DB::enableQueryLog();
    DB::flushQueryLog();

    $actual = 0;

    try {
        $callback();
        $actual = count(DB::getQueryLog());
    } finally {
        DB::disableQueryLog();
    }

    expect($actual)->toBe($expected);
}

/**
 * @return array{0: User, 1: Company}
 */
function workspace(string $name = 'Harbor Mechanical'): array
{
    Http::fake();
    Mail::fake();

    $user = app(RegisterCompanyAction::class)->execute(
        $name,
        'Avery Cole',
        fake()->unique()->safeEmail(),
        'correct-horse-battery-staple',
    );
    $user->forceFill(['email_verified_at' => now()])->save();
    $company = $user->company()->first();

    expect($company)->not->toBeNull();

    return [$user->fresh() ?? $user, $company];
}

function platformAdmin(): User
{
    app(TenantContext::class)->forget();

    return User::factory()->superAdmin()->create([
        'two_factor_secret' => 'present',
        'two_factor_confirmed_at' => now(),
    ]);
}
