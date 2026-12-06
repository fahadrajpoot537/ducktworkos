<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CompanyStatus;
use App\Enums\SuspensionReason;
use App\Models\Concerns\HasPublicUlid;
use Database\Factories\CompanyFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property CompanyStatus $status
 * @property SuspensionReason|null $suspension_reason
 * @property Carbon|null $suspended_at
 * @property Carbon|null $trial_ends_at
 * @property Carbon|null $created_at
 * @property Carbon|null $deleted_at
 * @property string $ulid
 * @property string $name
 * @property string $slug
 * @property string|null $plan
 * @property string $timezone
 * @property string $locale
 * @property string $currency
 * @property int|null $users_count
 */
class Company extends Model
{
    /** @use HasFactory<CompanyFactory> */
    use HasFactory, HasPublicUlid, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'slug',
        'status',
        'trial_ends_at',
        'plan',
        'timezone',
        'locale',
        'currency',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => CompanyStatus::class,
            'suspension_reason' => SuspensionReason::class,
            'suspended_at' => 'datetime',
            'trial_ends_at' => 'datetime',
        ];
    }

    /**
     * @return HasOne<CompanyProfile, $this>
     */
    public function profile(): HasOne
    {
        return $this->hasOne(CompanyProfile::class);
    }

    /**
     * @return HasMany<CompanySetting, $this>
     */
    public function settings(): HasMany
    {
        return $this->hasMany(CompanySetting::class);
    }

    /**
     * @return HasOne<CompanyBranding, $this>
     */
    public function branding(): HasOne
    {
        return $this->hasOne(CompanyBranding::class);
    }

    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * @return HasMany<Customer, $this>
     */
    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    /**
     * @return HasMany<Invitation, $this>
     */
    public function invitations(): HasMany
    {
        return $this->hasMany(Invitation::class);
    }
}
