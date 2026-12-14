<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property string $ulid
 * @property string $name
 * @property int $hourly_rate_cents
 * @property bool $is_default
 * @property bool $is_active
 */
class LaborRate extends Model
{
    use BelongsToCompany, HasPublicUlid, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = ['name', 'hourly_rate_cents', 'is_default', 'is_active'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}
