<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $amount_delta_cents
 * @property int $budget_after_cents
 * @property string $reason
 */
class ProjectBudgetAdjustment extends Model
{
    use BelongsToCompany, HasPublicUlid;

    /**
     * @var list<string>
     */
    protected $fillable = ['reason'];
}
