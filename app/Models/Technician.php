<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TechnicianStatus;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property TechnicianStatus $status
 * @property int $company_id
 * @property int|null $user_id
 * @property string $ulid
 * @property string $first_name
 * @property string $last_name
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $employee_code
 * @property string|null $deactivation_reason
 * @property string|null $notes
 * @property Carbon|null $hired_at
 * @property Carbon|null $deactivated_at
 */
class Technician extends Model
{
    use BelongsToCompany, HasPublicUlid, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'first_name',
        'last_name',
        'email',
        'phone',
        'employee_code',
        'status',
        'hired_at',
        'deactivated_at',
        'deactivation_reason',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => TechnicianStatus::class,
            'hired_at' => 'date',
            'deactivated_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsToMany<Skill, $this>
     */
    public function skills(): BelongsToMany
    {
        return $this->belongsToMany(Skill::class, 'technician_skill')
            ->withPivot(['id', 'company_id', 'proficiency', 'certification_number', 'certified_at', 'expires_at'])
            ->withTimestamps();
    }

    /**
     * @return HasMany<TechnicianAvailabilityRule, $this>
     */
    public function availabilityRules(): HasMany
    {
        return $this->hasMany(TechnicianAvailabilityRule::class);
    }

    /**
     * @return HasMany<TechnicianTimeOff, $this>
     */
    public function timeOff(): HasMany
    {
        return $this->hasMany(TechnicianTimeOff::class);
    }

    public function displayName(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }
}
