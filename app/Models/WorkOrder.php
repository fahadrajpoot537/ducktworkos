<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\WorkOrderStatus;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property WorkOrderStatus $status
 * @property string $ulid
 * @property string $number
 * @property string $title
 * @property string|null $description
 * @property string|null $completion_summary
 * @property string|null $recommended_next_action
 * @property string|null $cancel_reason
 * @property string $source
 * @property string|null $source_type
 * @property bool $failure_found
 * @property Carbon|null $scheduled_start_at
 * @property Carbon|null $scheduled_end_at
 * @property Carbon|null $started_at
 * @property Carbon|null $completed_at
 * @property int $company_id
 * @property int $customer_id
 * @property int $location_id
 * @property int|null $equipment_id
 */
class WorkOrder extends Model
{
    use BelongsToCompany, HasPublicUlid, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'title',
        'description',
        'completion_summary',
        'failure_found',
        'recommended_next_action',
        'cancel_reason',
        'source',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => WorkOrderStatus::class,
            'failure_found' => 'boolean',
            'scheduled_start_at' => 'datetime',
            'scheduled_end_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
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
     * @return BelongsTo<Location, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /**
     * @return BelongsTo<Equipment, $this>
     */
    public function equipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class);
    }

    /**
     * @return BelongsTo<WorkOrderType, $this>
     */
    public function type(): BelongsTo
    {
        return $this->belongsTo(WorkOrderType::class, 'work_order_type_id');
    }

    /**
     * @return BelongsTo<WorkOrderPriority, $this>
     */
    public function priority(): BelongsTo
    {
        return $this->belongsTo(WorkOrderPriority::class, 'work_order_priority_id');
    }

    /**
     * @return BelongsToMany<Equipment, $this>
     */
    public function units(): BelongsToMany
    {
        return $this->belongsToMany(Equipment::class, 'work_order_equipment')
            ->withPivot(['company_id'])
            ->withTimestamps();
    }

    /**
     * @return BelongsToMany<Technician, $this>
     */
    public function technicians(): BelongsToMany
    {
        return $this->belongsToMany(Technician::class, 'work_order_technicians')
            ->withPivot(['is_primary', 'company_id'])
            ->withTimestamps();
    }

    /**
     * @return HasMany<WorkOrderNote, $this>
     */
    public function notes(): HasMany
    {
        return $this->hasMany(WorkOrderNote::class);
    }

    /**
     * @return HasMany<WorkOrderLaborEntry, $this>
     */
    public function laborEntries(): HasMany
    {
        return $this->hasMany(WorkOrderLaborEntry::class);
    }

    /**
     * @return HasMany<WorkOrderMaterialEntry, $this>
     */
    public function materialEntries(): HasMany
    {
        return $this->hasMany(WorkOrderMaterialEntry::class);
    }

    /**
     * @return HasMany<WorkOrderChecklist, $this>
     */
    public function checklists(): HasMany
    {
        return $this->hasMany(WorkOrderChecklist::class);
    }

    /**
     * @return HasMany<WorkOrderFile, $this>
     */
    public function files(): HasMany
    {
        return $this->hasMany(WorkOrderFile::class);
    }

    /**
     * @return HasMany<ServiceInvoice, $this>
     */
    public function serviceInvoices(): HasMany
    {
        return $this->hasMany(ServiceInvoice::class);
    }

    /**
     * @return HasMany<Quote, $this>
     */
    public function quotes(): HasMany
    {
        return $this->hasMany(Quote::class);
    }

    /**
     * @return HasMany<WorkOrderStatusEvent, $this>
     */
    public function statusEvents(): HasMany
    {
        return $this->hasMany(WorkOrderStatusEvent::class);
    }
}
