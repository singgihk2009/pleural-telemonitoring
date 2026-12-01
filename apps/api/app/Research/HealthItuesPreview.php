<?php

namespace App\Research;

final class HealthItuesPreview
{
    public const LABEL = 'SIMULASI UAT — BUKAN SKOR PENELITIAN FINAL';

    public static function summarize(array $answers, array $definition): array
    {
        $subscales = [];
        $allCodes = [];
        foreach ($definition['subscales'] as $group) {
            $codes = array_column($group['items'], 'code');
            array_push($allCodes, ...$codes);
            $subscales[] = ['label' => $group['label']] + self::group($answers, $codes, $definition['interpretation_bands']);
        }

        return [
            'label' => self::LABEL,
            'method' => 'synthetic_available_mean_half_up_v1',
            'interpretation_version' => $definition['interpretation_version'],
            'overall' => self::group($answers, $allCodes, $definition['interpretation_bands']),
            'subscales' => $subscales,
        ];
    }

    private static function group(array $answers, array $codes, array $bands): array
    {
        $valid = array_filter(array_intersect_key($answers, array_flip($codes)),
            fn ($answer) => is_int($answer) && $answer >= 1 && $answer <= 5);
        $count = count($valid);
        $mean = $count ? number_format(round(array_sum($valid) / $count, 2, PHP_ROUND_HALF_UP), 2, '.', '') : null;
        $interpretation = null;
        foreach ($bands as $band) {
            [$minimum, $maximum] = explode('–', $band['range']);
            if ($mean !== null && $mean >= $minimum && $mean <= $maximum) {
                $interpretation = $band['label'];
                break;
            }
        }

        return ['answered' => $count, 'missing' => count($codes) - $count, 'mean' => $mean, 'interpretation' => $interpretation];
    }
}
