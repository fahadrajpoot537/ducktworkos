<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AgreementStatus;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property AgreementStatus $status
 * @property string $ulid
 * @property string $number
 * @property Carbon $start_date
 * @property Carbon $end_date
 * @property Carbon|null $renewal_date
 * @property bool $auto_renew
 * @property int $arr_cents
 * @property string $billing_frequency
 * @property string $included_labor_hours
 * @property int $materials_cap_cents
 * @property int|null $sla_response_hours
 * @property string|null $exclusions
 * @property string|null $notes
 * @property string|null $lost_reason
 * @property int $customer_id
 * @property int $company_id
 */
class ServiceAgreement extends Model
{
    use BelongsToCompany, HasPublicUlid, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'auto_renew',
        'billing_frequency',
        'included_labor_hours',
        'materials_cap_cents',
        'exclusions',
        'sla_response_hours',
        'notes',
        'lost_reason',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => AgreementStatus::class,
            'start_date' => 'date',
            'end_date' => 'date',
            'renewal_date' => 'date',
            'auto_renew' => 'boolean',
            'included_labor_hours' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<AgreementTemplate, $this>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(AgreementTemplate::class, 'template_id');
    }

    /**
     * @return BelongsToMany<Equipment, $this>
     */
    public function equipment(): BelongsToMany
    {
        return $this->belongsToMany(Equipment::class, 'service_agreement_equipment')
            ->withPivot(['cadence', 'interval_months', 'company_id'])
            ->withTimestamps();
    }

    /**
     * @return HasMany<AgreementVisit, $this>
     */
    public function visits(): HasMany
    {
        return $this->hasMany(AgreementVisit::class);
    }
}
