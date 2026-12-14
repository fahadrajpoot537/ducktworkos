<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $ulid
 * @property string $number
 * @property string $description
 * @property int $amount_delta_cents
 * @property string $status
 * @property string|null $approved_by_name
 * @property Carbon|null $approved_at
 */
class ChangeOrder extends Model
{
    use BelongsToCompany, HasPublicUlid;

    /**
     * @var list<string>
     */
    protected $fillable = ['description', 'approved_by_name'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['approved_at' => 'datetime'];
    }
}
