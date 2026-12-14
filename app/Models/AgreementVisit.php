<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $ulid
 * @property string $status
 * @property Carbon $due_date
 * @property Carbon $window_start
 * @property Carbon $window_end
 * @property Carbon|null $completed_at
 * @property int $equipment_id
 * @property int $service_agreement_id
 */
class AgreementVisit extends Model
{
    use BelongsToCompany, HasPublicUlid;

    /**
     * @var list<string>
     */
    protected $fillable = ['status'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'due_date' => 'date',
            'window_start' => 'date',
            'window_end' => 'date',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<ServiceAgreement, $this>
     */
    public function agreement(): BelongsTo
    {
        return $this->belongsTo(ServiceAgreement::class, 'service_agreement_id');
    }

    /**
     * @return BelongsTo<Equipment, $this>
     */
    public function equipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class);
    }

    /**
     * @return BelongsTo<WorkOrder, $this>
     */
    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }
}
