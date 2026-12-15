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
 * @property int $amount_cents
 * @property string $method
 * @property string|null $reference
 * @property Carbon|null $reversed_at
 * @property string|null $reverse_reason
 */
class ServicePayment extends Model
{
    use BelongsToCompany, HasPublicUlid, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = ['amount_cents', 'method', 'reference'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'reversed_at' => 'datetime',
        ];
    }
}
