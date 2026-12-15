<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $event_key
 * @property string $kind
 * @property string|null $recipient
 * @property string $status
 * @property string|null $error
 */
class CompanyNotification extends Model
{
    use BelongsToCompany;

    /**
     * @var list<string>
     */
    protected $fillable = [];
}
