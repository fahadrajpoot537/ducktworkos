<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ProjectStatus;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property ProjectStatus $status
 * @property string $ulid
 * @property string $number
 * @property string $title
 * @property string $origin
 * @property string|null $source_type
 * @property int $estimated_total_cents
 * @property int $approved_budget_cents
 * @property string|null $scope
 * @property Carbon|null $start_date
 * @property Carbon|null $end_date
 * @property int $customer_id
 * @property int $company_id
 */
class Project extends Model
{
    use BelongsToCompany, HasPublicUlid, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = ['title', 'scope'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ProjectStatus::class,
            'start_date' => 'date',
            'end_date' => 'date',
        ];
    }

    /**
     * @return HasMany<ProjectEstimate, $this>
     */
    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /**
     * @return HasMany<ProjectEstimate, $this>
     */
    public function estimates(): HasMany
    {
        return $this->hasMany(ProjectEstimate::class);
    }

    /**
     * @return HasMany<ProjectMilestone, $this>
     */
    public function milestones(): HasMany
    {
        return $this->hasMany(ProjectMilestone::class);
    }

    /**
     * @return HasMany<ProjectBudgetAdjustment, $this>
     */
    public function adjustments(): HasMany
    {
        return $this->hasMany(ProjectBudgetAdjustment::class);
    }

    /**
     * @return HasMany<ProjectPhase, $this>
     */
    public function phases(): HasMany
    {
        return $this->hasMany(ProjectPhase::class);
    }

    /**
     * @return HasMany<ProjectCostEntry, $this>
     */
    public function costs(): HasMany
    {
        return $this->hasMany(ProjectCostEntry::class);
    }

    /**
     * @return HasMany<ChangeOrder, $this>
     */
    public function changeOrders(): HasMany
    {
        return $this->hasMany(ChangeOrder::class);
    }

    /**
     * @return HasMany<ProjectDeposit, $this>
     */
    public function deposits(): HasMany
    {
        return $this->hasMany(ProjectDeposit::class);
    }

    /**
     * @return HasMany<ServiceInvoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(ServiceInvoice::class);
    }
}
