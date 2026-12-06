<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $company_id
 * @property int $technician_id
 * @property int $skill_id
 * @property int $proficiency
 * @property string|null $certification_number
 * @property Carbon|null $certified_at
 * @property Carbon|null $expires_at
 */
class TechnicianSkill extends Model
{
    use BelongsToCompany;

    protected $table = 'technician_skill';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'technician_id',
        'skill_id',
        'proficiency',
        'certification_number',
        'certified_at',
        'expires_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'proficiency' => 'integer',
            'certified_at' => 'date',
            'expires_at' => 'date',
        ];
    }
}
