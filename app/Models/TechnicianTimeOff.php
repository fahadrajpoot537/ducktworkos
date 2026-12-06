<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TimeOffType;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $company_id
 * @property int $technician_id
 * @property TimeOffType $type
 * @property Carbon $starts_at
 * @property Carbon $ends_at
 * @property string|null $note
 * @property string $ulid
 */
class TechnicianTimeOff extends Model
{
    use BelongsToCompany, HasPublicUlid;

    protected $table = 'technician_time_off';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'technician_id',
        'starts_at',
        'ends_at',
        'type',
        'note',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => TimeOffType::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Technician, $this>
     */
    public function technician(): BelongsTo
    {
        return $this->belongsTo(Technician::class);
    }
}
