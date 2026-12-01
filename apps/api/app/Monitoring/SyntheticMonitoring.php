<?php

namespace App\Monitoring;

use App\Assessment\SyntheticUatPublication;
use App\Models\DailyEntry;
use App\Models\Participant;
use App\Models\ResearchSetting;
use App\Models\SymptomOption;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class SyntheticMonitoring
{
    public static function enabled(): bool
    {
        return config('assessment.synthetic_monitoring') === true && SyntheticUatPublication::isIsolated();
    }

    public static function isSynthetic(Participant $participant): bool
    {
        return str_starts_with($participant->kode, 'SYN-UAT-') && $participant->versi_consent === 'SYNTHETIC-UAT'
            && $participant->kelompok === 'INTERVENSI';
    }

    public function observe(DailyEntry $entry, Participant $participant, ResearchSetting $setting): void
    {
        if (! self::enabled() || ! self::isSynthetic($participant)) {
            return;
        }
        $options = SymptomOption::where('pengaturan_id', $setting->id)->get()->keyBy('id');
        $catalog = array_map(fn ($question) => [
            'code' => $question['code'], 'label' => $question['label'], 'required' => $question['required'],
            'options' => array_map(fn ($option) => [
                'value' => $options->get($option['id'])?->kode_gejala === $question['code'] ? $options[$option['id']]->jawaban : null,
                'label' => $option['label'],
            ], $question['options']),
        ], $setting->nilai_json['questions']);
        // The digest binds wording, order, required flags, labels and values to
        // the reviewed PR #26 synthetic mirror regardless of random option IDs.
        $mapped = preg_match('/\ASYNTHETIC-UAT-PR26-[0-9]{8}\z/', $setting->versi)
            && hash('sha256', json_encode($catalog, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))
                === '6efc50cdab1a16a35f42edf5c16163298daeb829f3125660cfe33b3d741752a8';
        $answers = $mapped ? $entry->symptoms()->pluck('jawaban', 'kode_gejala')->all() : null;
        $result = RuleSet::evaluate($participant->vas_baseline_mm, $entry->vas_mm, $answers);
        $created = CarbonImmutable::now('UTC');
        $this->insert($participant, [
            'entry_id' => $entry->id, 'date_wib' => $entry->tanggal_wib->toDateString(),
            'instrument_version' => $setting->versi, 'baseline' => $participant->vas_baseline_mm,
            'vas' => $entry->vas_mm, 'delta' => $result['delta'],
            'repeat_at' => $result['level'] === 'KUNING' ? $created->addHours(4)->toDateTimeString() : null,
        ], $result['level'], $result['rules'], $created);
    }

    public function insert(Participant $participant, array $fields, string $level, array $rules, CarbonImmutable $created): void
    {
        $minutes = match ($level) {
            'MERAH' => 30,
            'KUNING' => 120,
            default => null,
        };
        DB::table('synthetic_monitoring_cases')->insert($fields + [
            'id' => (string) Str::uuid(), 'participant_id' => $participant->id, 'level' => $level,
            'rule_version' => RuleSet::VERSION, 'rules' => json_encode($rules, JSON_THROW_ON_ERROR),
            'created_at' => $created->utc()->toDateTimeString(),
            'deadline_at' => $minutes === null ? null : RuleSet::deadline($created, $minutes)->toDateTimeString(),
        ]);
    }
}
