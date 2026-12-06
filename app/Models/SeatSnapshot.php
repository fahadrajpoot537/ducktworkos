<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $company_id
 * @property Carbon $captured_on
 * @property string $kind
 * @property int $active_seats
 * @property int $billable_seats
 */
class SeatSnapshot extends Model
{
    use BelongsToCompany;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'captured_on',
        'kind',
        'active_seats',
        'billable_seats',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'captured_on' => 'date',
            'active_seats' => 'integer',
            'billable_seats' => 'integer',
        ];
    }
}
