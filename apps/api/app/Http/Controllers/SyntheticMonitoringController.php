<?php

namespace App\Http\Controllers;

use App\Assessment\DailyCalendar;
use App\Auth\SecurityAudit;
use App\Communication\SyntheticCommunication;
use App\Models\Participant;
use App\Models\PatientCredential;
use App\Monitoring\RuleSet;
use App\Monitoring\SyntheticMonitoring;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class SyntheticMonitoringController extends Controller
{
    private const STATES = ['BARU', 'DIKONFIRMASI', 'DITINDAKLANJUTI', 'SELESAI'];

    public function dashboard(Request $request, SecurityAudit $audit): JsonResponse
    {
        $this->researcher();
        $filters = $request->validate([
            'level' => ['sometimes', 'in:'.implode(',', RuleSet::LEVELS)],
            'state' => ['sometimes', 'in:'.implode(',', self::STATES)],
            'date_wib' => ['sometimes', 'date_format:Y-m-d'],
        ]);
        $query = DB::table('synthetic_monitoring_cases as c')->join('responden as p', 'p.id', '=', 'c.participant_id')
            ->select('c.*', 'p.kode as code')
            ->selectRaw('COALESCE((SELECT MAX(step) FROM synthetic_monitoring_events WHERE case_id = c.id), 0) AS step')
            ->selectRaw('(SELECT MIN(created_at) FROM synthetic_monitoring_events WHERE case_id = c.id) AS acknowledged_at');
        foreach (['level', 'date_wib'] as $key) {
            if (isset($filters[$key])) {
                $query->where('c.'.$key, $filters[$key]);
            }
        }
        if (isset($filters['state'])) {
            $query->whereRaw('COALESCE((SELECT MAX(step) FROM synthetic_monitoring_events WHERE case_id = c.id), 0) = ?',
                [array_search($filters['state'], self::STATES, true)]);
        }
        $page = $query->orderByDesc('c.created_at')->orderByDesc('c.id')->paginate(25);

        $repeats = DB::table('synthetic_monitoring_repeats')->whereIn('case_id', $page->getCollection()->pluck('id'))->get()->keyBy('case_id');
        $escalations = SyntheticCommunication::enabled() ? DB::table('synthetic_escalations')
            ->whereIn('case_id', $page->getCollection()->pluck('id'))->get()->keyBy('case_id') : collect();
        $audit->record($request, 'synthetic_monitoring.viewed', 'AUTHORIZED', entityType: 'synthetic_monitoring');

        return response()->json(['synthetic_uat' => true, 'data' => $page->getCollection()->map(fn ($row) => [
            ...$this->projection($row), 'participant_code' => $row->code, 'step' => (int) $row->step,
            'state' => self::STATES[$row->step],
            'escalated_at' => $this->stamp($escalations[$row->id]->created_at ?? null),
            'escalation_reason' => $escalations[$row->id]->reason ?? null,
            'reassessment' => isset($repeats[$row->id]) ? $this->repeatReceipt($repeats[$row->id], $row->rule_version) : null, 'deadline_at' => $this->stamp($row->deadline_at),
            'sla_breached' => $row->deadline_at !== null && ($row->acknowledged_at ?? CarbonImmutable::now('UTC')->toDateTimeString()) > $row->deadline_at,
        ])->all(), 'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage()]]);
    }

    public function followUp(Request $request, string $case, SecurityAudit $audit): JsonResponse
    {
        $this->researcher();
        $data = $request->validate(['expected_step' => ['required', 'integer', 'between:0,2']]);
        $step = (int) $data['expected_step'] + 1;
        DB::transaction(function () use ($request, $case, $step, $audit) {
            $this->lockResearcher($request);
            $row = DB::table('synthetic_monitoring_cases')->where('id', $case)->lockForUpdate()->first();
            abort_unless($row, 404);
            abort_if($row->level === 'HIJAU', 409);
            $current = (int) DB::table('synthetic_monitoring_events')->where('case_id', $case)->max('step');
            abort_unless($current === $step - 1, 409);
            DB::table('synthetic_monitoring_events')->insert(['case_id' => $case, 'step' => $step,
                'actor_id' => $request->user()->getAuthIdentifier(), 'created_at' => CarbonImmutable::now('UTC')->toDateTimeString()]);
            $audit->record($request, 'synthetic_monitoring.follow_up', self::STATES[$step], $case, 'synthetic_monitoring');
        }, 3);

        return response()->json(['synthetic_uat' => true, 'step' => $step, 'state' => self::STATES[$step]]);
    }

    public function patient(Request $request): JsonResponse
    {
        $participant = $this->syntheticPatient($request)->participant;
        $cases = DB::table('synthetic_monitoring_cases')->where('participant_id', $participant->id)->whereNotNull('entry_id')
            ->orderByDesc('created_at')->orderByDesc('id');
        $latest = (clone $cases)->first();
        $scheduled = (clone $cases)->whereNotNull('repeat_at')->whereNotExists(fn ($query) => $query
            ->selectRaw('1')->from('synthetic_monitoring_repeats')->whereColumn('case_id', 'synthetic_monitoring_cases.id'))
            ->orderBy('repeat_at')->first();

        $received = DB::table('synthetic_monitoring_repeats as r')->join('synthetic_monitoring_cases as c', 'c.id', '=', 'r.case_id')
            ->where('c.participant_id', $participant->id)->orderByDesc('r.received_at')->orderByDesc('r.case_id')->first(['r.*', 'c.rule_version']);

        return response()->json(['synthetic_uat' => true, 'data' => [
            'reassessment' => $received ? $this->repeatReceipt($received, $received->rule_version) : null,
            'latest' => $latest ? $this->projection($latest) : null,
            'repeat' => $scheduled ? ['id' => $scheduled->id, 'due_at' => $this->stamp($scheduled->repeat_at),
                'ready' => CarbonImmutable::now('UTC')->toDateTimeString() >= $scheduled->repeat_at] : null,
        ]]);
    }

    public function repeat(Request $request, string $case, SecurityAudit $audit): JsonResponse
    {
        $patient = $this->syntheticPatient($request);
        $data = $request->validate([
            'submission_id' => ['required', 'uuid'],
            'vas' => ['required', 'integer', 'between:0,100', fn ($key, $value, $fail) => is_int($value) ?: $fail('Use an integer.')],
        ]);
        $id = strtolower($data['submission_id']);

        return DB::transaction(function () use ($request, $case, $audit, $patient, $data, $id) {
            $participant = Participant::whereKey($patient->responden_id)->lockForUpdate()->firstOrFail();
            $credential = PatientCredential::whereKey($participant->id)->lockForUpdate()->firstOrFail();
            $token = $credential->tokens()->whereKey($patient->currentAccessToken()->id)->first();
            abort_unless(SyntheticMonitoring::isSynthetic($participant) && $participant->status === 'AKTIF'
                && $credential->revoked_at === null && $token && $token->expires_at?->isFuture() && $token->can('api'), 401);
            $row = DB::table('synthetic_monitoring_cases')->where('id', $case)->where('participant_id', $participant->id)
                ->whereNotNull('repeat_at')->lockForUpdate()->first();
            abort_unless($row, 404);
            $table = DB::table('synthetic_monitoring_repeats');
            $saved = (clone $table)->where('case_id', $case)->first();
            if ($saved) {
                abort_unless($saved->submission_id === $id && $saved->vas === $data['vas'], 409);

                return response()->json(['synthetic_uat' => true, 'data' => $this->repeatReceipt($saved, $row->rule_version), 'replayed' => true]);
            }
            abort_if((clone $table)->where('submission_id', $id)->exists(), 409);
            $now = CarbonImmutable::now('UTC')->toDateTimeString();
            abort_unless($now >= $row->repeat_at && $row->rule_version === RuleSet::VERSION, 409);
            $result = RuleSet::evaluate($row->baseline, $data['vas'], null);
            $receipt = ['case_id' => $case, 'submission_id' => $id, 'vas' => $data['vas'], 'delta' => $result['delta'],
                'level' => $result['level'], 'rules' => json_encode($result['rules'], JSON_THROW_ON_ERROR), 'received_at' => $now];
            abort_unless($table->insertOrIgnore($receipt), 409);
            $audit->record($request, 'synthetic_monitoring.repeat', 'SUCCESS', $case, 'synthetic_monitoring');

            return response()->json(['synthetic_uat' => true, 'data' => $this->repeatReceipt((object) $receipt, $row->rule_version), 'replayed' => false], 201);
        }, 3);
    }

    public function missed(Request $request, SyntheticMonitoring $monitoring, SecurityAudit $audit): JsonResponse
    {
        $this->researcher();
        $now = CarbonImmutable::now('Asia/Jakarta');
        abort_if($now->hour < 9, 409);
        $created = 0;
        Participant::query()->where('status', 'AKTIF')->where('kelompok', 'INTERVENSI')
            ->where('kode', 'like', 'SYN-UAT-%')->where('versi_consent', 'SYNTHETIC-UAT')->eachById(function ($candidate) use ($request, $monitoring, $audit, $now, &$created) {
                $recorded = DB::transaction(function () use ($candidate, $request, $monitoring, $audit, $now) {
                    $this->lockResearcher($request);
                    $participant = Participant::whereKey($candidate->id)->lockForUpdate()->firstOrFail();
                    $day = DailyCalendar::day($participant->tanggal_pulang, $now->toDateString());
                    if ($participant->status !== 'AKTIF' || ! SyntheticMonitoring::isSynthetic($participant)
                        || $day === null || $day < 3 || $day > 30) {
                        return false;
                    }
                    $anchor = $participant->entries()->where('tipe', 'HARIAN')->where('tanggal_wib', '<', $now->toDateString())
                        ->max('tanggal_wib') ?? $participant->tanggal_pulang->toDateString();
                    if ($anchor > $now->subDays(3)->toDateString() || DB::table('synthetic_monitoring_cases')
                        ->where('participant_id', $participant->id)->where('absence_anchor', $anchor)->exists()) {
                        return false;
                    }
                    $monitoring->insert($participant, ['date_wib' => $now->toDateString(), 'absence_anchor' => $anchor],
                        'KUNING', ['UAT_TWO_MISSED_DAYS'], $now);
                    $audit->record($request, 'synthetic_monitoring.missed', 'SUCCESS', $participant->id, 'synthetic_monitoring');

                    return true;
                }, 3);
                $created += (int) $recorded;
            });

        return response()->json(['synthetic_uat' => true, 'created' => $created]);
    }

    public function escalate(Request $request, SecurityAudit $audit): JsonResponse
    {
        $this->researcher();
        abort_unless(SyntheticCommunication::enabled(), 404);
        $now = CarbonImmutable::now('UTC')->toDateTimeString();
        $count = 0;
        DB::table('synthetic_monitoring_cases')->where('deadline_at', '<', $now)->select('id')->eachById(function ($case) use ($request, $audit, $now, &$count) {
            $count += DB::transaction(function () use ($request, $case, $audit, $now) {
                $this->lockResearcher($request);
                $locked = DB::table('synthetic_monitoring_cases')->where('id', $case->id)->lockForUpdate()->first();
                $ack = DB::table('synthetic_monitoring_events')->where('case_id', $case->id)->where('step', 1)->value('created_at');
                if (($ack !== null && $ack <= $locked->deadline_at)
                    || DB::table('synthetic_escalations')->where('case_id', $case->id)->exists()) {
                    return 0;
                }
                $reason = $ack === null ? 'SLA_EXPIRED_WITHOUT_ACK' : 'SLA_EXPIRED_LATE_ACK';
                DB::table('synthetic_escalations')->insert(['case_id' => $case->id,
                    'actor_id' => $request->user()->getAuthIdentifier(), 'created_at' => $now, 'reason' => $reason]);
                $audit->record($request, 'synthetic_monitoring.escalated', $reason, $case->id, 'synthetic_monitoring');

                return 1;
            }, 3);
        });

        return response()->json(['synthetic_uat' => true, 'created' => $count]);
    }

    private function lockResearcher(Request $request): void
    {
        $actor = $request->user()->newQuery()->whereKey($request->user()->getAuthIdentifier())->lockForUpdate()->firstOrFail();
        $token = $actor->tokens()->whereKey($request->user()->currentAccessToken()->id)->first();
        abort_unless($token && $token->expires_at?->isFuture() && $token->can('api'), 401);
        Gate::forUser($actor)->authorize('create', Participant::class);
    }

    private function researcher(): void
    {
        abort_unless(SyntheticMonitoring::enabled(), 404);
        Gate::authorize('create', Participant::class);
    }

    private function syntheticPatient(Request $request): PatientCredential
    {
        abort_unless(SyntheticMonitoring::enabled(), 404);
        $patient = $request->user();
        abort_unless($patient instanceof PatientCredential && SyntheticMonitoring::isSynthetic($patient->participant), 403);

        return $patient;
    }

    private function projection(object $row): array
    {
        return ['id' => $row->id, 'date_wib' => $row->date_wib, 'entry_id' => $row->entry_id,
            'level' => $row->level, 'vas' => $row->vas, 'baseline' => $row->baseline, 'delta' => $row->delta,
            'instrument_version' => $row->instrument_version, 'rule_version' => $row->rule_version,
            'rules' => json_decode($row->rules, true, flags: JSON_THROW_ON_ERROR)];
    }

    private function repeatReceipt(object $row, string $version): array
    {
        return ['kind' => 'ULANG', 'case_id' => $row->case_id, 'submission_id' => $row->submission_id, 'vas' => $row->vas,
            'delta' => $row->delta, 'level' => $row->level, 'rule_version' => $version,
            'rules' => json_decode($row->rules, true, flags: JSON_THROW_ON_ERROR), 'received_at' => $this->stamp($row->received_at)];
    }

    private function stamp(?string $time): ?string
    {
        return $time === null ? null : CarbonImmutable::parse($time, 'UTC')->toISOString();
    }
}
