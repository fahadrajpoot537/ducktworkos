<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $ulid
 * @property string $label
 * @property string $item_type
 * @property bool $is_required
 * @property string|null $value_text
 * @property string|null $value_number
 * @property bool|null $value_check
 * @property Carbon|null $completed_at
 * @property string|null $signer_name
 * @property Carbon|null $signed_at
 * @property string|null $client_uuid
 */
class WorkOrderChecklistItem extends Model
{
    use BelongsToCompany, HasPublicUlid;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'label',
        'item_type',
        'is_required',
        'sort',
        'value_text',
        'value_number',
        'value_check',
        'signer_name',
        'client_uuid',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_required' => 'boolean',
            'value_check' => 'boolean',
            'value_number' => 'decimal:3',
            'completed_at' => 'datetime',
            'signed_at' => 'datetime',
        ];
    }
}
