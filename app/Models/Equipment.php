<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EquipmentStatus;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUlid;
use Database\Factories\EquipmentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property EquipmentStatus $status
 * @property string $ulid
 * @property string $manufacturer
 * @property string|null $model
 * @property string|null $serial_number
 * @property string|null $tonnage
 * @property string|null $refrigerant_type
 * @property string $qr_token
 * @property Carbon|null $install_date
 * @property Carbon|null $warranty_expiry
 * @property Carbon|null $warranty_parts_expires_on
 * @property Carbon|null $warranty_labor_expires_on
 * @property Carbon|null $flag_dismissed_until
 * @property list<array{code: string, age?: float, failures?: int}>|null $replacement_reasons
 * @property int $files_count
 * @property int $location_id
 * @property int $customer_id
 * @property int|null $equipment_type_id
 * @property string $replacement_flag
 */
class Equipment extends Model
{
    /** @use HasFactory<EquipmentFactory> */
    use BelongsToCompany, HasFactory, HasPublicUlid, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'manufacturer',
        'model',
        'serial_number',
        'unit_tag',
        'tonnage',
        'refrigerant_type',
        'install_date',
        'warranty_expiry',
        'warranty_parts_expires_on',
        'warranty_labor_expires_on',
        'warranty_provider',
        'warranty_notes',
        'notes',
        'status',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tonnage' => 'decimal:1',
            'install_date' => 'date',
            'warranty_expiry' => 'date',
            'warranty_parts_expires_on' => 'date',
            'warranty_labor_expires_on' => 'date',
            'decommissioned_at' => 'datetime',
            'replacement_reasons' => 'array',
            'replacement_flag_evaluated_at' => 'datetime',
            'flag_dismissed_until' => 'date',
            'status' => EquipmentStatus::class,
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Equipment $equipment): void {
            $token = $equipment->getAttribute('qr_token');

            if (! is_string($token) || $token === '') {
                $equipment->setAttribute('qr_token', bin2hex(random_bytes(16)));
            }

            $serial = $equipment->getAttribute('serial_number');

            if (is_string($serial)) {
                $serial = trim($serial);
                $equipment->setAttribute('serial_number', $serial === '' ? null : $serial);
            }

            $manufacturer = $equipment->getAttribute('manufacturer');

            if (is_string($manufacturer)) {
                $equipment->setAttribute('manufacturer', trim($manufacturer));
            }

            if ($equipment->getAttribute('customer_id') === null && is_numeric($equipment->getAttribute('location_id'))) {
                $customerId = Location::query()->withoutGlobalScopes()->whereKey($equipment->getAttribute('location_id'))->value('customer_id');

                if (is_numeric($customerId)) {
                    $equipment->setAttribute('customer_id', (int) $customerId);
                }
            }
        });
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<EquipmentType, $this>
     */
    public function equipmentType(): BelongsTo
    {
        return $this->belongsTo(EquipmentType::class);
    }

    /**
     * @return BelongsTo<RefrigerantType, $this>
     */
    public function refrigerantType(): BelongsTo
    {
        return $this->belongsTo(RefrigerantType::class);
    }

    /**
     * @return HasMany<EquipmentFile, $this>
     */
    public function files(): HasMany
    {
        return $this->hasMany(EquipmentFile::class);
    }

    /**
     * @return HasMany<EquipmentServiceEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(EquipmentServiceEvent::class);
    }
}
