<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CustomerType;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUlid;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property CustomerType $type
 * @property string $ulid
 * @property string $name
 * @property string|null $company_name
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $billing_address_line_1
 * @property string|null $billing_address_line_2
 * @property string|null $billing_city
 * @property string|null $billing_region
 * @property string|null $billing_postal_code
 * @property string|null $billing_country
 * @property string|null $notes
 * @property int|null $locations_count
 */
class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use BelongsToCompany, HasFactory, HasPublicUlid, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'type',
        'name',
        'company_name',
        'email',
        'phone',
        'billing_address_line_1',
        'billing_address_line_2',
        'billing_city',
        'billing_region',
        'billing_postal_code',
        'billing_country',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => CustomerType::class,
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Customer $customer): void {
            $customer->setAttribute('search_name', mb_strtolower(trim((string) $customer->name)));

            if (! is_string($customer->getAttribute('status')) || $customer->getAttribute('status') === '') {
                $customer->setAttribute('status', 'active');
            }

            if ($customer->getAttribute('legal_name') === null && is_string($customer->company_name)) {
                $customer->setAttribute('legal_name', $customer->company_name);
            }

            if ($customer->getAttribute('billing_email') === null && is_string($customer->email)) {
                $customer->setAttribute('billing_email', $customer->email);
            }
        });
    }

    /**
     * @return HasMany<Location, $this>
     */
    public function locations(): HasMany
    {
        return $this->hasMany(Location::class);
    }

    /**
     * @return HasMany<CustomerContact, $this>
     */
    public function contacts(): HasMany
    {
        return $this->hasMany(CustomerContact::class);
    }
}
