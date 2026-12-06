<?php

declare(strict_types=1);

namespace App\Support\Branding;

final class Contrast
{
    public static function acceptable(string $primary, string $accent): bool
    {
        if (! self::isHex($primary) || ! self::isHex($accent)) {
            return false;
        }

        $whiteOnPrimary = self::ratio('#ffffff', $primary) >= 4.5;
        $navyOnAccent = self::ratio('#011441', $accent) >= 4.5;

        return $whiteOnPrimary && $navyOnAccent;
    }

    public static function ratio(string $first, string $second): float
    {
        $lighter = max(self::luminance($first), self::luminance($second));
        $darker = min(self::luminance($first), self::luminance($second));

        return ($lighter + 0.05) / ($darker + 0.05);
    }

    private static function isHex(string $color): bool
    {
        return preg_match('/^#[0-9a-fA-F]{6}$/', $color) === 1;
    }

    private static function luminance(string $hex): float
    {
        $hex = ltrim($hex, '#');
        $channels = [
            hexdec(substr($hex, 0, 2)) / 255,
            hexdec(substr($hex, 2, 2)) / 255,
            hexdec(substr($hex, 4, 2)) / 255,
        ];

        $linear = array_map(static function (float $channel): float {
            return $channel <= 0.03928
                ? $channel / 12.92
                : (($channel + 0.055) / 1.055) ** 2.4;
        }, $channels);

        return (0.2126 * $linear[0]) + (0.7152 * $linear[1]) + (0.0722 * $linear[2]);
    }
}
