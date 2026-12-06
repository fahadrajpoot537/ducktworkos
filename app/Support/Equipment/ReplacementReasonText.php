<?php

declare(strict_types=1);

namespace App\Support\Equipment;

final class ReplacementReasonText
{
    /**
     * @param  list<array<string, mixed>>  $reasons
     * @return list<string>
     */
    public static function lines(array $reasons): array
    {
        $lines = [];

        foreach ($reasons as $reason) {
            $code = $reason['code'] ?? '';
            $lines[] = match ($code) {
                'AGE_EXCEEDED' => 'Older than its expected life',
                'AGE_NEAR' => 'Nearing the end of its expected life',
                'REPEAT_FAILURES' => 'Repeated failures in the watch window',
                'PHASED_OUT_REFRIGERANT' => 'Uses a phased-out refrigerant',
                default => 'Review this unit',
            };
        }

        return $lines;
    }
}
