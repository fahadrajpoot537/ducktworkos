<?php

declare(strict_types=1);

namespace App\Models;

use App\Casts\EncryptedStringOrPlain;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUlid;
use Database\Factories\LocationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Location extends Model
{
    /** @use HasFactory<LocationFactory> */
    use BelongsToCompany, HasFactory, HasPublicUlid, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'label',
        'address_line_1',
        'address_line_2',
        'city',
        'region',
        'postal_code',
        'country',
        'latitude',
        'longitude',
        'access_notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'is_primary' => 'boolean',
            'access_notes' => EncryptedStringOrPlain::class,
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Location $location): void {
            $name = $location->getAttribute('name');

            if (! is_string($name) || $name === '') {
                $location->setAttribute('name', $location->label);
            }

            if (! is_string($location->getAttribute('status')) || $location->getAttribute('status') === '') {
                $location->setAttribute('status', 'active');
            }
        });
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return HasMany<Equipment, $this>
     */
    public function equipment(): HasMany
    {
        return $this->hasMany(Equipment::class);
    }
}
