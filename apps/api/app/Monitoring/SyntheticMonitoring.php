<?php

namespace App\Monitoring;

use App\Assessment\ResearchFinal;
use App\Assessment\SyntheticUatPublication;
use App\Models\DailyEntry;
use App\Models\Participant;
use App\Models\ResearchSetting;
use App\Models\SymptomOption;
use App\Notifications\SyntheticAlertNotifications;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class SyntheticMonitoring
{
    public static function enabled(): bool
    {
        return ResearchFinal::active() || (config('assessment.synthetic_monitoring') === true && SyntheticUatPublication::isIsolated());
    }

    public static function isSynthetic(Participant $participant): bool
    {
        return str_starts_with($participant->kode, 'SYN-UAT-') && $participant->versi_consent === 'SYNTHETIC-UAT'
            && $participant->kelompok === 'INTERVENSI';
    }

    public static function supports(Participant $participant): bool
    {
        return ResearchFinal::configured()
            ? ResearchFinal::enabled() && $participant->kelompok === 'INTERVENSI'
                && ! str_starts_with(strtoupper($participant->versi_consent), 'SYNTHETIC-UAT')
            : self::isSynthetic($participant);
    }

    public static function pendingRepeat(string $participant): ?object
    {
        $query = DB::table('synthetic_monitoring_cases as c')->where('c.participant_id', $participant)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('synthetic_monitoring_repeats')->whereColumn('case_id', 'c.id'));
        if (ClinicalRuleV2::enabled()) {
            $query->join('synthetic_v2_repeat_schedules as s', 's.case_id', '=', 'c.id')
                ->where('c.rule_version', ClinicalRuleV2::VERSION)->select('c.id', 's.due_at as repeat_at');
        } else {
            $query->whereNotNull('c.repeat_at')->select('c.id', 'c.repeat_at');
        }

        return $query->orderBy('repeat_at')->orderBy('c.id')->first();
    }

    public function observe(DailyEntry $entry, Participant $participant, ResearchSetting $setting): void
    {
        if (! self::enabled() || ! self::supports($participant)) {
            return;
        }
        if (ClinicalRuleV2::enabled()) {
            $created = CarbonImmutable::now('UTC');
            $level = ClinicalRuleV2::evaluate($entry->vas_mm);
            $case = $this->insert($participant, [
                'entry_id' => $entry->id, 'date_wib' => $entry->tanggal_wib->toDateString(),
                'instrument_version' => $setting->versi, 'vas' => $entry->vas_mm,
                'rule_version' => ClinicalRuleV2::VERSION,
                'deadline_at' => $level === 'MERAH' ? $created->addMinutes(30)->toDateTimeString() : null,
            ], $level, ['ABSOLUTE_VAS'], $created);
            app(SyntheticAlertNotifications::class)->stage($case, $participant, $level);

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

    public function insert(Participant $participant, array $fields, string $level, array $rules, CarbonImmutable $created): string
    {
        $minutes = match ($level) {
            'MERAH' => 30,
            'KUNING' => 120,
            default => null,
        };
        $id = (string) Str::uuid();
        DB::table('synthetic_monitoring_cases')->insert($fields + [
            'id' => $id, 'participant_id' => $participant->id, 'level' => $level,
            'rule_version' => RuleSet::VERSION, 'rules' => json_encode($rules, JSON_THROW_ON_ERROR),
            'created_at' => $created->utc()->toDateTimeString(),
            'deadline_at' => $minutes === null ? null : RuleSet::deadline($created, $minutes)->toDateTimeString(),
        ]);

        return $id;
    }
}
