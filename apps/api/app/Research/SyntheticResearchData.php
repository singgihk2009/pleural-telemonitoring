<?php

namespace App\Research;

use App\Assessment\DailyCalendar;
use App\Assessment\ResearchFinal;
use App\Models\DailyEntry;
use App\Models\Participant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

final class SyntheticResearchData
{
    public const OUTCOME_SOURCES = ['REKAM_MEDIS', 'LAPORAN_PASIEN_KELUARGA', 'KONFIRMASI_FASILITAS'];

    public const COLUMNS = [
        'participants' => ['participant_code', 'research_group', 'baseline_vas_mm'],
        'daily' => ['participant_code', 'research_group', 'date_wib', 'study_day', 'calendar_policy', 'baseline_vas_mm', 'vas_mm', 'filled_by', 'instrument_version', 'symptom_answers_json', 'unanswered_symptom_codes_json'],
        'monitoring' => ['participant_code', 'research_group', 'date_wib', 'study_day', 'calendar_policy', 'instrument_version', 'rule_version', 'level', 'baseline_vas_mm', 'vas_mm', 'delta_vas_mm', 'triggered_rules_json', 'follow_up_history_json', 'reassessment_json', 'escalation_reason', 'escalated_at_utc'],
        'health-itues' => ['participant_code', 'research_group', 'date_wib', 'study_day', 'calendar_policy', 'instrument_version', 'raw_answers_json', 'answered_count', 'missing_count'],
        'outcomes' => ['participant_code', 'research_group', 'vas_day30_mm', 'readmission', 'readmission_date_wib', 'source', 'recorded_at_utc'],
    ];

    public static function participants(): Builder
    {
        if (ResearchFinal::configured()) {
            return Participant::query()->whereRaw("UPPER(versi_consent) NOT LIKE 'SYNTHETIC-UAT%'");
        }

        return Participant::query()->where('kode', 'like', 'SYN-UAT-%')->where('versi_consent', 'SYNTHETIC-UAT');
    }

    public static function responses(): QueryBuilder
    {
        return DB::table('health_itues_responses as r')
            ->joinSub(self::participants(), 'p', 'p.id', '=', 'r.responden_id')
            ->join('health_itues_versions as v', 'v.version', '=', 'r.version')
            ->where('p.kelompok', 'INTERVENSI')
            ->select('r.submission_id', 'r.version', 'r.answers', 'r.received_at', 'v.definition', 'p.kode', 'p.kelompok', 'p.tanggal_pulang');
    }

    public static function outcomes(): QueryBuilder
    {
        return DB::table('formulir_hasil as o')->joinSub(self::participants(), 'p', 'p.id', '=', 'o.responden_id')
            ->select('p.kode as participant_code', 'p.kelompok as research_group', 'o.vas_hari30 as vas_day30_mm',
                'o.readmission', 'o.tanggal_readmission as readmission_date_wib', 'o.sumber_data as source', 'o.tanggal_penilaian as recorded_at_utc');
    }

    public static function outcome(object $row): array
    {
        return [
            'participant_code' => $row->participant_code,
            'research_group' => $row->research_group,
            'vas_day30_mm' => $row->vas_day30_mm,
            'readmission' => $row->readmission === null ? null : (int) $row->readmission,
            'readmission_date_wib' => $row->readmission_date_wib,
            'source' => in_array($row->source, self::OUTCOME_SOURCES, true) ? $row->source : null,
            'recorded_at_utc' => $row->recorded_at_utc,
        ];
    }

    public function rows(string $dataset): iterable
    {
        return match ($dataset) {
            'participants', 'daily' => $this->rawRows($dataset, self::participants()),
            'monitoring' => $this->monitoring(),
            'health-itues' => self::responses()->lazyById(column: 'r.submission_id', alias: 'submission_id')
                ->map(function ($row) {
                    $definition = self::decode($row->definition);
                    $codes = array_merge(...array_map(fn ($group) => array_column($group['items'], 'code'), $definition['subscales']));
                    $answers = array_filter(self::decode($row->answers), fn ($answer) => $answer !== null);
                    $date = CarbonImmutable::parse($row->received_at, 'UTC')->setTimezone('Asia/Jakarta')->toDateString();

                    return [$row->kode, $row->kelompok, $date, self::day($row->tanggal_pulang, $date),
                        DailyCalendar::DISCHARGE, $row->version, self::json((object) $answers), count($answers), count($codes) - count($answers)];
                }),
            'outcomes' => self::outcomes()->addSelect('o.id')->lazyById(column: 'o.id', alias: 'id')
                ->map(fn ($row) => array_values(self::outcome($row))),
        };
    }

    public function rawRows(string $dataset, Builder $participants): iterable
    {
        return match ($dataset) {
            'participants' => $participants->select('id', 'kode', 'kelompok', 'vas_baseline_mm')->lazyById()
                ->map(fn ($p) => [$p->kode, $p->kelompok, $p->vas_baseline_mm]),
            'daily' => $this->daily($participants),
        };
    }

    private function daily(Builder $participants): iterable
    {
        return DailyEntry::query()->whereIn('responden_id', $participants->select('id'))->where('tipe', 'HARIAN')
            ->with(['participant:id,kode,kelompok,vas_baseline_mm', 'symptoms:entri_id,kode_gejala,jawaban', 'assessmentSetting:id,versi,nilai_json'])
            ->lazyById(250)->map(function (DailyEntry $entry) {
                $answers = $entry->symptoms->pluck('jawaban', 'kode_gejala')->sortKeys()->all();
                $catalog = $entry->assessmentSetting?->nilai_json['questions'] ?? null;
                $missing = $catalog === null ? null : array_values(array_diff(array_column($catalog, 'code'), array_keys($answers)));

                return [$entry->participant->kode, $entry->kelompok, $entry->tanggal_wib->toDateString(), $entry->hari_ke,
                    $entry->tanggal_tindakan === null ? DailyCalendar::DISCHARGE : DailyCalendar::PROCEDURE,
                    $entry->participant->vas_baseline_mm, $entry->vas_mm, $entry->diisi_oleh, $entry->assessmentSetting?->versi,
                    self::json((object) $answers), $missing === null ? null : self::json($missing)];
            });
    }

    private function monitoring(): iterable
    {
        $cases = DB::table('synthetic_monitoring_cases as c')
            ->joinSub(self::participants(), 'p', 'p.id', '=', 'c.participant_id')
            ->leftJoin('entri_harian as d', 'd.id', '=', 'c.entry_id')
            ->leftJoin('synthetic_escalations as e', 'e.case_id', '=', 'c.id')
            ->select('c.*', 'p.kode', 'p.kelompok', 'p.tanggal_pulang', 'd.hari_ke', 'd.tanggal_tindakan',
                'e.reason as escalation_reason', 'e.created_at as escalated_at')
            ->lazyById(250, 'c.id', 'id');

        foreach ($cases->chunk(250) as $chunk) {
            $ids = $chunk->pluck('id');
            $events = DB::table('synthetic_monitoring_events')->whereIn('case_id', $ids)
                ->orderBy('step')->get(['case_id', 'step', 'created_at'])->groupBy('case_id');
            $repeats = DB::table('synthetic_monitoring_repeats')->whereIn('case_id', $ids)
                ->get(['case_id', 'vas', 'delta', 'level', 'rules', 'received_at'])->keyBy('case_id');
            foreach ($chunk as $row) {
                $history = $events->get($row->id, collect())->map(fn ($event) => ['step' => $event->step, 'recorded_at_utc' => $event->created_at]);
                $repeat = $repeats->get($row->id);
                $isAbsence = $row->entry_id === null && $row->absence_anchor !== null;
                $day = $isAbsence ? self::day($row->tanggal_pulang, $row->date_wib) : $row->hari_ke;
                $policy = $row->entry_id !== null || $isAbsence
                    ? ($row->tanggal_tindakan === null ? DailyCalendar::DISCHARGE : DailyCalendar::PROCEDURE) : null;
                yield [$row->kode, $row->kelompok, $row->date_wib, $day, $policy,
                    $row->instrument_version, $row->rule_version, $row->level, $row->baseline, $row->vas, $row->delta,
                    $row->rules, self::json($history), $repeat ? self::json([
                        'vas_mm' => $repeat->vas, 'delta_vas_mm' => $repeat->delta, 'level' => $repeat->level,
                        'rules' => self::decode($repeat->rules), 'received_at_utc' => $repeat->received_at,
                    ]) : null, $row->escalation_reason, $row->escalated_at];
            }
        }
    }

    private static function day(?string $discharge, string $date): ?int
    {
        return DailyCalendar::day($discharge === null ? null : CarbonImmutable::parse($discharge, 'UTC'), $date);
    }

    public static function decode(string $value): array
    {
        return json_decode($value, true, flags: JSON_THROW_ON_ERROR);
    }

    private static function json(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }
}
