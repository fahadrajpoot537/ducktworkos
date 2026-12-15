<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUlid;
use App\Models\Concerns\RejectsMutation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $ulid
 * @property string|null $from_status
 * @property string $to_status
 * @property string|null $reason
 * @property Carbon|null $created_at
 */
class WorkOrderStatusEvent extends Model
{
    use BelongsToCompany, HasPublicUlid, RejectsMutation;

    public const UPDATED_AT = null;

    /**
     * @var list<string>
     */
    protected $fillable = ['from_status', 'to_status', 'reason'];
}
