<?php

namespace Tests\Feature;

use App\Monitoring\RuleSet;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SyntheticMonitoringRulesTest extends TestCase
{
    #[DataProvider('boundaryCases')]
    public function test_vas_and_delta_boundaries(int $baseline, int $vas, string $level): void
    {
        $negative = array_map(fn ($options) => $options[0], RuleSet::OPTIONS);
        $this->assertSame($level, RuleSet::evaluate($baseline, $vas, $negative)['level']);
    }

    public static function boundaryCases(): array
    {
        return [[39, 39, 'HIJAU'], [40, 40, 'KUNING'], [69, 69, 'KUNING'], [70, 70, 'MERAH'],
            [20, 39, 'HIJAU'], [19, 39, 'KUNING'], [11, 50, 'KUNING'], [10, 50, 'MERAH']];
    }

    public function test_incomplete_data_retains_positive_triggers_and_null_delta(): void
    {
        $result = RuleSet::evaluate(null, 40, ['SYNTHETIC_UAT_Q01' => 'YES', 'SYNTHETIC_UAT_Q06' => 'YES']);
        $this->assertSame('MERAH', $result['level']);
        $this->assertNull($result['delta']);
        foreach (['UAT_Q01_YES', 'UAT_Q06_YES', 'VAS_40_69', 'BASELINE_MISSING', 'UNANSWERED_Q04'] as $rule) {
            $this->assertContains($rule, $result['rules']);
        }
        $this->assertSame('TINJAU_MANUAL', RuleSet::evaluate(15, 10, [])['level']);
        $this->assertSame('TINJAU_MANUAL', RuleSet::evaluate(15, 10, ['SYNTHETIC_UAT_Q03' => 'YES'])['level']);
        $this->assertSame('TINJAU_MANUAL', RuleSet::evaluate(null, 0, null)['level']);
        $this->assertSame('MERAH', RuleSet::evaluate(null, 70, null)['level']);
    }

    public function test_sla_uses_wib_staffing_window_and_resumes_next_day(): void
    {
        $this->assertSame('2026-12-02 00:30:00', RuleSet::deadline(CarbonImmutable::parse('2026-12-01 21:00 Asia/Jakarta'), 30)->toDateTimeString());
        $this->assertSame('2026-12-02 01:45:00', RuleSet::deadline(CarbonImmutable::parse('2026-12-01 19:45 Asia/Jakarta'), 120)->toDateTimeString());
    }
}
