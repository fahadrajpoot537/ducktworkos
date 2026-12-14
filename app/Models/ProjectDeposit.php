<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $ulid
 * @property int $amount_cents
 * @property string $status
 * @property bool $refundable
 * @property string|null $method
 * @property string|null $reference
 */
class ProjectDeposit extends Model
{
    use BelongsToCompany, HasPublicUlid;

    /**
     * @var list<string>
     */
    protected $fillable = ['amount_cents', 'status', 'method', 'reference', 'refundable'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['refundable' => 'boolean'];
    }
}
