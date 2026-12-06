<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ServiceEventType;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * @property ServiceEventType $event_type
 * @property Carbon $occurred_at
 * @property string $ulid
 * @property string $summary
 * @property bool $is_failure
 * @property bool $corrections_exists
 */
class EquipmentServiceEvent extends Model
{
    use BelongsToCompany, HasPublicUlid;

    public $timestamps = false;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'equipment_id',
        'event_type',
        'occurred_at',
        'summary',
        'details',
        'is_failure',
        'refrigerant_type_id',
        'refrigerant_amount_grams',
        'technician_id',
        'recorded_by',
        'source_type',
        'source_id',
        'corrects_event_id',
        'client_uuid',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'event_type' => ServiceEventType::class,
            'occurred_at' => 'datetime',
            'details' => 'array',
            'is_failure' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('Service events are append-only.');
        });

        static::deleting(function (): void {
            throw new LogicException('Service events are append-only.');
        });

        static::creating(function (EquipmentServiceEvent $event): void {
            if ($event->getAttribute('created_at') === null) {
                $event->setAttribute('created_at', now());
            }
        });
    }

    /**
     * @return BelongsTo<Equipment, $this>
     */
    public function equipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class);
    }

    /**
     * @return BelongsTo<Technician, $this>
     */
    public function technician(): BelongsTo
    {
        return $this->belongsTo(Technician::class);
    }

    /**
     * @return HasMany<EquipmentServiceEvent, $this>
     */
    public function corrections(): HasMany
    {
        return $this->hasMany(self::class, 'corrects_event_id');
    }
}
