<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUlid;
use App\Models\Concerns\RejectsMutation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $ulid
 * @property string $body
 * @property string $visibility
 * @property string|null $client_uuid
 */
class WorkOrderNote extends Model
{
    use BelongsToCompany, HasPublicUlid, RejectsMutation;

    public const UPDATED_AT = null;

    /**
     * @var list<string>
     */
    protected $fillable = ['body', 'visibility', 'client_uuid'];

    /**
     * @return BelongsTo<WorkOrder, $this>
     */
    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }
}
