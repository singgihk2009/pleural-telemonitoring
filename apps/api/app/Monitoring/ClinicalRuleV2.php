<?php

namespace App\Monitoring;

use App\Assessment\ResearchFinal;
use InvalidArgumentException;

final class ClinicalRuleV2
{
    public const VERSION = 'CLINICAL-VAS-V2';

    public static function evaluate(mixed $vas): string
    {
        if (! is_int($vas) || $vas < 0 || $vas > 100) {
            throw new InvalidArgumentException('VAS must be an integer between 0 and 100.');
        }

        return match (true) {
            $vas >= 70 => 'MERAH',
            $vas >= 40 => 'KUNING',
            default => 'HIJAU',
        };
    }

    public static function acceptsCatalog(array $questions): bool
    {
        return array_column($questions, 'code') === array_map(fn (int $day) => 'SYNTHETIC_UAT_Q0'.$day, range(1, 8))
            && array_column($questions, 'required') === array_fill(0, 8, false);
    }

    public static function enabled(): bool
    {
        return (ResearchFinal::configured() || config('assessment.synthetic_clinical_v2') === true) && SyntheticMonitoring::enabled();
    }
}
