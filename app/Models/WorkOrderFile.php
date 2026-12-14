<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property string $ulid
 * @property string $kind
 * @property string $original_name
 * @property string $mime
 * @property int $size_bytes
 * @property string|null $client_uuid
 * @property string|null $signer_name
 * @property Carbon|null $signed_at
 */
class WorkOrderFile extends Model
{
    use BelongsToCompany, HasPublicUlid, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = ['kind', 'original_name', 'signer_name', 'client_uuid'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['signed_at' => 'datetime'];
    }
}
