<?php

namespace App\Monitoring;

use Carbon\CarbonImmutable;

final class RuleSet
{
    public const VERSION = 'SYNTHETIC-MONITORING-V1';

    public const LEVELS = ['HIJAU', 'KUNING', 'MERAH', 'TINJAU_MANUAL'];

    // PR #26 mirror only. Option mappings are provisional guide examples.
    public const OPTIONS = [
        'SYNTHETIC_UAT_Q01' => ['NO', 'YES'],
        'SYNTHETIC_UAT_Q02' => ['NONE', 'MILD_MODERATE', 'SEVERE'],
        'SYNTHETIC_UAT_Q03' => ['NO', 'YES'],
        'SYNTHETIC_UAT_Q04' => ['NO', 'YES'],
        'SYNTHETIC_UAT_Q05' => ['NO', 'YES'],
        'SYNTHETIC_UAT_Q06' => ['NO', 'YES'],
        'SYNTHETIC_UAT_Q07' => ['NO', 'YES'],
        'SYNTHETIC_UAT_Q08' => ['NO', 'YES'],
    ];

    public static function evaluate(?int $baseline, int $vas, ?array $answers): array
    {
        $delta = $baseline === null ? null : $vas - $baseline;
        $red = [];
        $yellow = [];
        $review = [];
        if ($vas >= 70) {
            $red[] = 'VAS_GE_70';
        } elseif ($vas >= 40) {
            $yellow[] = 'VAS_40_69';
        }
        if ($delta !== null && $delta >= 40) {
            $red[] = 'DELTA_GE_40';
        } elseif ($delta !== null && $delta >= 20) {
            $yellow[] = 'DELTA_20_39';
        }
        if ($baseline === null) {
            $review[] = 'BASELINE_MISSING';
        }
        if ($answers === null) {
            $review[] = 'SYMPTOM_MAPPING_UNAVAILABLE';
        } else {
            foreach (self::OPTIONS as $code => $allowed) {
                $item = substr($code, -3);
                $answer = $answers[$code] ?? null;
                if (! in_array($answer, $allowed, true)) {
                    $review[] = 'UNANSWERED_'.$item;
                } elseif ($answer !== $allowed[0]) {
                    match ($item) {
                        'Q01' => $red[] = 'UAT_Q01_YES',
                        'Q02' => $answer === 'SEVERE' ? $red[] = 'UAT_Q02_SEVERE' : $yellow[] = 'UAT_Q02_MILD_MODERATE',
                        'Q06' => $yellow[] = 'UAT_Q06_YES',
                        default => $review[] = 'UNMAPPED_POSITIVE_'.$item,
                    };
                }
            }
        }

        return ['level' => match (true) {
            $red !== [] => 'MERAH',
            $yellow !== [] => 'KUNING',
            $review !== [] => 'TINJAU_MANUAL',
            default => 'HIJAU',
        }, 'delta' => $delta, 'rules' => [...$red, ...$yellow, ...$review]];
    }

    public static function deadline(CarbonImmutable $created, int $minutes): CarbonImmutable
    {
        $at = $created->setTimezone('Asia/Jakarta');
        $open = $at->setTime(7, 0);
        $close = $at->setTime(20, 0);
        if ($at->greaterThanOrEqualTo($close)) {
            return $open->addDay()->addMinutes($minutes)->utc();
        }
        $due = ($at->lessThan($open) ? $open : $at)->addMinutes($minutes);

        return ($due->greaterThan($close) ? $open->addDay()->addSeconds((int) $close->diffInSeconds($due)) : $due)->utc();
    }
}
