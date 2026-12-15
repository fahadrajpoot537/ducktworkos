<?php

declare(strict_types=1);

namespace App\Support\Projects;

use App\Models\Company;
use App\Services\SettingsResolver;
use Illuminate\Validation\ValidationException;

final class ProjectMoney
{
    public static function cents(string $amount): int
    {
        if (preg_match('/^(?:0|[1-9]\d*)(?:\.(\d{2}))?$/', $amount, $matches) !== 1) {
            throw ValidationException::withMessages(['amount' => 'Enter a dollar amount with cents.']);
        }

        $whole = (int) explode('.', $amount, 2)[0];

        return ($whole * 100) + (int) ($matches[1] ?? '0');
    }

    public static function signedCents(string $amount): int
    {
        $negative = str_starts_with($amount, '-');

        return ($negative ? -1 : 1) * self::cents(ltrim($amount, '-'));
    }

    /**
     * @return list<string>
     */
    public static function categories(?Company $company): array
    {
        $text = app(SettingsResolver::class)->text($company, 'projects.cost_categories');
        $items = [];

        foreach (explode(',', $text) as $item) {
            $item = trim($item);

            if ($item !== '' && ! in_array($item, $items, true)) {
                $items[] = $item;
            }
        }

        return $items === [] ? ['labor', 'material', 'subcontract', 'equipment', 'other'] : $items;
    }
}
