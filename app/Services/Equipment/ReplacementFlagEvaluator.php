<?php

declare(strict_types=1);

namespace App\Services\Equipment;

use App\Enums\ReplacementFlag;

/**
 * Pure rules for a replacement suggestion. Dates are supplied as an age in years
 * so the caller owns the company timezone.
 */
final class ReplacementFlagEvaluator
{
    /**
     * @return array{flag: ReplacementFlag, reasons: list<array{code: string, age?: float, failures?: int}>, missing_install_date: bool}
     */
    public function evaluate(
        ?float $ageYears,
        ?int $lifeYears,
        int $failureCount,
        int $failureThreshold,
        bool $refrigerantPhasedOut,
        int $watchAgePercent,
        bool $missingInstallDate,
    ): array {
        $flag = ReplacementFlag::None;
        $reasons = [];

        if (! $missingInstallDate && $ageYears !== null && $lifeYears !== null && $lifeYears > 0) {
            $watchAt = $lifeYears * ($watchAgePercent / 100);

            if ($ageYears >= $lifeYears) {
                $reasons[] = ['code' => 'AGE_EXCEEDED', 'age' => round($ageYears, 2)];
                $flag = $this->higher($flag, ReplacementFlag::Recommended);
            } elseif ($ageYears >= $watchAt) {
                $reasons[] = ['code' => 'AGE_NEAR', 'age' => round($ageYears, 2)];
                $flag = $this->higher($flag, ReplacementFlag::Watch);
            }
        }

        if ($failureThreshold > 0 && $failureCount >= $failureThreshold) {
            $reasons[] = ['code' => 'REPEAT_FAILURES', 'failures' => $failureCount];
            $flag = $this->higher($flag, ReplacementFlag::Recommended);
        } elseif ($failureThreshold > 1 && $failureCount === $failureThreshold - 1) {
            $reasons[] = ['code' => 'REPEAT_FAILURES', 'failures' => $failureCount];
            $flag = $this->higher($flag, ReplacementFlag::Watch);
        }

        if ($refrigerantPhasedOut) {
            $reasons[] = ['code' => 'PHASED_OUT_REFRIGERANT'];
            $flag = $this->higher($flag, ReplacementFlag::Watch);
        }

        return [
            'flag' => $flag,
            'reasons' => $reasons,
            'missing_install_date' => $missingInstallDate,
        ];
    }

    /**
     * @param  list<array{code: string, age?: float, failures?: int}>  $reasons
     */
    public function signature(array $reasons): string
    {
        $codes = array_map(static fn (array $reason): string => $reason['code'].':'.($reason['age'] ?? '').':'.($reason['failures'] ?? ''), $reasons);
        sort($codes);

        return hash('sha256', implode('|', $codes));
    }

    private function higher(ReplacementFlag $current, ReplacementFlag $next): ReplacementFlag
    {
        return $next->rank() > $current->rank() ? $next : $current;
    }
}
