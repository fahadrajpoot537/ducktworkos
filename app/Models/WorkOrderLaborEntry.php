<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property string $ulid
 * @property int $minutes
 * @property int $hourly_rate_cents
 * @property bool $billable
 * @property string|null $client_uuid
 * @property string|null $description
 */
class WorkOrderLaborEntry extends Model
{
    use BelongsToCompany, HasPublicUlid, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = ['minutes', 'hourly_rate_cents', 'billable', 'description', 'client_uuid'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'billable' => 'boolean',
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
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
