<?php

namespace App\Http\Controllers;

use App\Assessment\DailyCalendar;
use App\Assessment\ResearchFinal;
use App\Auth\ParticipantAccess;
use App\Auth\SecurityAudit;
use App\Communication\SyntheticCommunication;
use App\Models\Participant;
use App\Models\PatientCredential;
use App\Models\StaffUser;
use App\Monitoring\ClinicalRuleV2;
use App\Monitoring\RuleSet;
use App\Monitoring\SyntheticMonitoring;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class SyntheticMonitoringController extends Controller
{
    private const STATES = ['BARU', 'DIKONFIRMASI', 'DITINDAKLANJUTI', 'SELESAI'];

    public function dashboard(Request $request, SecurityAudit $audit): JsonResponse
    {
        $nurse = $this->authorizeMonitoring($request->user());
        $assignments = $nurse ? $this->nurseParticipants($request->user()) : null;
        $filters = $request->validate([
            'level' => ['sometimes', 'in:'.implode(',', RuleSet::LEVELS)],
            'state' => ['sometimes', 'in:'.implode(',', self::STATES)],
            'date_wib' => ['sometimes', 'date_format:Y-m-d'],
        ]);
        $query = DB::table('synthetic_monitoring_cases as c')->join('responden as p', 'p.id', '=', 'c.participant_id')
            ->select('c.*', 'p.kode as code')
            ->selectRaw('COALESCE((SELECT MAX(step) FROM synthetic_monitoring_events WHERE case_id = c.id), 0) AS step')
            ->selectRaw('(SELECT MIN(created_at) FROM synthetic_monitoring_events WHERE case_id = c.id) AS acknowledged_at');
        if ($assignments) {
            $query->whereIn('c.participant_id', $assignments)
                ->where('c.rule_version', ClinicalRuleV2::VERSION);
        }
        foreach (['level', 'date_wib'] as $key) {
            if (isset($filters[$key])) {
                $query->where('c.'.$key, $filters[$key]);
            }
        }
        if (isset($filters['state'])) {
            $query->whereRaw('COALESCE((SELECT MAX(step) FROM synthetic_monitoring_events WHERE case_id = c.id), 0) = ?',
                [array_search($filters['state'], self::STATES, true)]);
        }
        $v2 = ClinicalRuleV2::enabled();
        if ($v2) {
            $query->orderByRaw("CASE WHEN c.level = 'MERAH' AND c.rule_version = ? THEN 0 ELSE 1 END", [ClinicalRuleV2::VERSION]);
        }
        $page = $query->orderByDesc('c.created_at')->orderByDesc('c.id')->paginate(25);

        $repeats = DB::table('synthetic_monitoring_repeats')->whereIn('case_id', $page->getCollection()->pluck('id'))->get()->keyBy('case_id');
        $escalations = SyntheticCommunication::enabled() ? DB::table('synthetic_escalations')
            ->whereIn('case_id', $page->getCollection()->pluck('id'))->get()->keyBy('case_id') : collect();
        $deliveries = $v2 && ! $nurse ? DB::table('synthetic_whatsapp_outbox')->whereIn('case_id', $page->getCollection()->pluck('id'))
            ->get(['case_id', 'recipient_id', 'status', 'attempts'])->groupBy('case_id') : collect();
        $emails = $v2 && ! $nurse ? DB::table('synthetic_notification_deliveries')->where('channel', 'email')
            ->whereIn('case_id', $page->getCollection()->pluck('id'))
            ->get(['case_id', 'id', 'mode', 'status', 'attempts', 'failure_code'])->groupBy('case_id') : collect();
        $recipientSummaries = $v2 && ! $nurse ? DB::table('audit_log')->where('entity_type', 'synthetic_notification_case')
            ->where('aksi', 'synthetic_notification.recipients_evaluated')->whereIn('entity_id', $page->getCollection()->pluck('id'))
            ->pluck('metadata_redacted', 'entity_id') : collect();
        $emailHistory = $this->emailHistory($emails->flatten()->pluck('id')->map(fn ($id) => (string) $id)->all());
        $contacts = $v2 ? DB::table('synthetic_v2_contacts')->whereIn('case_id', $page->getCollection()->pluck('id'))
            ->pluck('contacted_at', 'case_id') : collect();
        $schedules = $v2 ? DB::table('synthetic_v2_repeat_schedules')->whereIn('case_id', $page->getCollection()->pluck('id'))
            ->pluck('due_at', 'case_id') : collect();
        $entryIds = $page->getCollection()->where('rule_version', ClinicalRuleV2::VERSION)->pluck('entry_id')->filter();
        $days = $v2 ? DB::table('entri_harian')->whereIn('id', $entryIds)->pluck('hari_ke', 'id') : collect();
        $answers = $v2 ? DB::table('jawaban_gejala')->whereIn('entri_id', $entryIds)->orderBy('kode_gejala')
            ->get(['entri_id', 'kode_gejala', 'jawaban'])->groupBy('entri_id') : collect();
        $countsQuery = DB::table('synthetic_monitoring_cases')->where('rule_version', ClinicalRuleV2::VERSION);
        if ($assignments) {
            $countsQuery->whereIn('participant_id', $assignments);
        }
        $counts = $v2 ? $countsQuery->groupBy('level')->pluck(DB::raw('COUNT(*)'), 'level') : collect();
        $audit->record($request, 'synthetic_monitoring.viewed', 'AUTHORIZED', entityType: 'synthetic_monitoring');

        return response()->json([...ResearchFinal::responseProfile(), 'clinical_rule_v2' => $v2,
            ...($v2 ? ['v2_counts' => array_replace(['HIJAU' => 0, 'KUNING' => 0, 'MERAH' => 0], $counts->all())] : []),
            ...($assignments ? ['has_assignments' => $assignments->exists()] : []),
            'data' => $page->getCollection()->map(fn ($row) => [
                ...$this->projection($row), 'participant_code' => $row->code, 'step' => (int) $row->step,
                'state' => self::STATES[$row->step],
                ...($v2 && $row->rule_version === ClinicalRuleV2::VERSION ? [
                    ...(! $nurse ? [
                        'mock_deliveries' => $deliveries->get($row->id, collect())->map(fn ($delivery) => [
                            'staff_id' => $delivery->recipient_id, 'status' => $delivery->status, 'attempts' => $delivery->attempts,
                        ])->all(),
                        'email_recipient_summary' => $this->emailRecipientSummary($recipientSummaries->get($row->id)),
                        'email_deliveries' => $emails->get($row->id, collect())->map(fn ($delivery) => [
                            'id' => $delivery->id, 'mode' => $delivery->mode, 'status' => $delivery->status,
                            'attempts' => $delivery->attempts, 'failure_code' => $delivery->failure_code,
                            'history' => $emailHistory->get($delivery->id, collect())->all(),
                        ])->all(),
                    ] : []),
                    'study_day' => $days->get($row->entry_id),
                    'evaluated_at' => $this->stamp($row->created_at),
                    'answers' => $answers->get($row->entry_id, collect())->map(fn ($answer) => [
                        'code' => $answer->kode_gejala, 'value' => $answer->jawaban,
                    ])->all(),
                    'acknowledged_at' => $this->stamp($row->acknowledged_at),
                    'contacted_at' => $this->stamp($contacts->get($row->id)),
                    'manual_repeat_at' => $this->stamp($schedules->get($row->id)),
                ] : []),
                'escalated_at' => $this->stamp($escalations[$row->id]->created_at ?? null),
                'escalation_reason' => $escalations[$row->id]->reason ?? null,
                'reassessment' => isset($repeats[$row->id]) ? $this->repeatReceipt($repeats[$row->id], $row->rule_version) : null, 'deadline_at' => $this->stamp($row->deadline_at),
                'sla_breached' => $row->deadline_at !== null && (
                    ($row->rule_version === ClinicalRuleV2::VERSION ? $contacts->get($row->id) : $row->acknowledged_at)
                    ?? CarbonImmutable::now('UTC')->toDateTimeString()
                ) > $row->deadline_at,
            ])->all(), 'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage()]]);
    }

    public function followUp(Request $request, string $case, SecurityAudit $audit): JsonResponse
    {
        $this->authorizeMonitoring($request->user());
        $data = $request->validate(['expected_step' => ['required', 'integer', 'between:0,2']]);
        $step = (int) $data['expected_step'] + 1;
        DB::transaction(function () use ($request, $case, $step, $audit) {
            $row = $this->lockMonitoringCase($request, $case);
            abort_if($row->level === 'HIJAU', 409);
            $latest = DB::table('synthetic_monitoring_events')->where('case_id', $case)
                ->orderByDesc('step')->lockForUpdate()->first(['step']);
            $current = (int) ($latest?->step ?? 0);
            abort_unless($current === $step - 1, 409);
            DB::table('synthetic_monitoring_events')->insert(['case_id' => $case, 'step' => $step,
                'actor_id' => $request->user()->getAuthIdentifier(), 'created_at' => CarbonImmutable::now('UTC')->toDateTimeString()]);
            $audit->record($request, 'synthetic_monitoring.follow_up', self::STATES[$step], $case, 'synthetic_monitoring');
        }, 3);

        return response()->json([...ResearchFinal::responseProfile(), 'step' => $step, 'state' => self::STATES[$step]]);
    }

    public function contact(Request $request, string $case, SecurityAudit $audit): JsonResponse
    {
        return $this->recordV2($request, $case, $audit, 'synthetic_v2_contacts', 'contacted_at', CarbonImmutable::now('UTC'));
    }

    public function scheduleRepeat(Request $request, string $case, SecurityAudit $audit): JsonResponse
    {
        $this->authorizeMonitoring($request->user());
        abort_unless(ClinicalRuleV2::enabled(), 404);
        $data = $request->validate(['due_at' => ['required', 'date_format:Y-m-d\TH:i:s.v\Z']]);
        $due = CarbonImmutable::parse($data['due_at'])->utc();
        abort_unless($due->isFuture(), 422);

        return $this->recordV2($request, $case, $audit, 'synthetic_v2_repeat_schedules', 'due_at', $due);
    }

    private function recordV2(Request $request, string $case, SecurityAudit $audit, string $table, string $field, CarbonImmutable $time): JsonResponse
    {
        $this->authorizeMonitoring($request->user());
        abort_unless(ClinicalRuleV2::enabled(), 404);
        DB::transaction(function () use ($request, $audit, $case, $time, $table, $field) {
            $row = $this->lockMonitoringCase($request, $case, true);
            abort_unless($field === 'due_at' ? $row->level === 'KUNING' : $row->level !== 'HIJAU', 409);
            abort_if(DB::table($table)->where('case_id', $case)->lockForUpdate()->first(['case_id']), 409);
            DB::table($table)->insert(['case_id' => $case, 'actor_id' => $request->user()->getAuthIdentifier(), $field => $time->toDateTimeString()]);
            $audit->record($request, 'synthetic_monitoring.'.$field, 'SUCCESS', $case, 'synthetic_monitoring');
        }, 3);

        return response()->json([...ResearchFinal::responseProfile(), $field => $time->toISOString()], 201);
    }

    public function patient(Request $request): JsonResponse
    {
        $participant = $this->syntheticPatient($request)->participant;
        $cases = DB::table('synthetic_monitoring_cases')->where('participant_id', $participant->id)->whereNotNull('entry_id')
            ->orderByDesc('created_at')->orderByDesc('id');
        $latest = (clone $cases)->first();
        $scheduled = SyntheticMonitoring::pendingRepeat($participant->id);

        $received = DB::table('synthetic_monitoring_repeats as r')->join('synthetic_monitoring_cases as c', 'c.id', '=', 'r.case_id')
            ->where('c.participant_id', $participant->id)->orderByDesc('r.received_at')->orderByDesc('r.case_id')->first(['r.*', 'c.rule_version']);

        return response()->json([...ResearchFinal::responseProfile(), 'data' => [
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
            abort_unless(SyntheticMonitoring::supports($participant) && $participant->status === 'AKTIF'
                && $credential->revoked_at === null && $token && $token->expires_at?->isFuture() && $token->can('api'), 401);
            $row = DB::table('synthetic_monitoring_cases')->where('id', $case)->where('participant_id', $participant->id)
                ->lockForUpdate()->first();
            abort_unless($row, 404);
            $v2 = $row->rule_version === ClinicalRuleV2::VERSION;
            $due = $v2 && ClinicalRuleV2::enabled()
                ? DB::table('synthetic_v2_repeat_schedules')->where('case_id', $case)->value('due_at') : $row->repeat_at;
            abort_unless($due, 404);
            $table = DB::table('synthetic_monitoring_repeats');
            $saved = (clone $table)->where('case_id', $case)->first();
            if ($saved) {
                abort_unless($saved->submission_id === $id && $saved->vas === $data['vas'], 409);

                return response()->json([...ResearchFinal::responseProfile(), 'data' => $this->repeatReceipt($saved, $row->rule_version), 'replayed' => true]);
            }
            abort_if((clone $table)->where('submission_id', $id)->exists(), 409);
            $now = CarbonImmutable::now('UTC')->toDateTimeString();
            abort_unless($now >= $due && ($v2 || (! ClinicalRuleV2::enabled() && $row->rule_version === RuleSet::VERSION)), 409);
            $result = $v2 ? ['delta' => null, 'level' => 'TINJAU_MANUAL', 'rules' => ['UAT_REPEAT_REVIEW']]
                : RuleSet::evaluate($row->baseline, $data['vas'], null);
            $receipt = ['case_id' => $case, 'submission_id' => $id, 'vas' => $data['vas'], 'delta' => $result['delta'],
                'level' => $result['level'], 'rules' => json_encode($result['rules'], JSON_THROW_ON_ERROR), 'received_at' => $now];
            abort_unless($table->insertOrIgnore($receipt), 409);
            $audit->record($request, 'synthetic_monitoring.repeat', 'SUCCESS', $case, 'synthetic_monitoring');

            return response()->json([...ResearchFinal::responseProfile(), 'data' => $this->repeatReceipt((object) $receipt, $row->rule_version), 'replayed' => false], 201);
        }, 3);
    }

    public function missed(Request $request, SyntheticMonitoring $monitoring, SecurityAudit $audit): JsonResponse
    {
        $this->researcher();
        abort_if(ClinicalRuleV2::enabled(), 404);
        $now = CarbonImmutable::now('Asia/Jakarta');
        abort_if($now->hour < 9, 409);
        $created = 0;
        Participant::query()->where('status', 'AKTIF')->where('kelompok', 'INTERVENSI')
            ->where('kode', 'like', 'SYN-UAT-%')->where('versi_consent', 'SYNTHETIC-UAT')->eachById(function ($candidate) use ($request, $monitoring, $audit, $now, &$created) {
                $recorded = DB::transaction(function () use ($candidate, $request, $monitoring, $audit, $now) {
                    $this->lockResearcher($request);
                    $participant = Participant::whereKey($candidate->id)->lockForUpdate()->firstOrFail();
                    $day = DailyCalendar::day($participant->tanggal_pulang, $now->toDateString());
                    if ($participant->status !== 'AKTIF' || ! SyntheticMonitoring::supports($participant)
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

        return response()->json([...ResearchFinal::responseProfile(), 'created' => $created]);
    }

    public function escalate(Request $request, SecurityAudit $audit): JsonResponse
    {
        $this->researcher();
        abort_unless(SyntheticCommunication::enabled() && ! ClinicalRuleV2::enabled(), 404);
        $now = CarbonImmutable::now('UTC')->toDateTimeString();
        $count = 0;
        DB::table('synthetic_monitoring_cases')->where('rule_version', '!=', ClinicalRuleV2::VERSION)->where('deadline_at', '<', $now)->select('id')->eachById(function ($case) use ($request, $audit, $now, &$count) {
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

        return response()->json([...ResearchFinal::responseProfile(), 'created' => $count]);
    }

    private function authorizeMonitoring(StaffUser|PatientCredential $actor): bool
    {
        abort_unless(SyntheticMonitoring::enabled(), 404);
        if (app(ParticipantAccess::class)->monitoringNurse($actor) && ResearchFinal::active()) {
            return true;
        }
        Gate::forUser($actor)->authorize('create', Participant::class);

        return false;
    }

    private function nurseParticipants(StaffUser $actor): Builder
    {
        return app(ParticipantAccess::class)->monitoringVisible($actor, Participant::query(), staffOnly: true)
            ->whereRaw("UPPER(versi_consent) NOT LIKE 'SYNTHETIC-UAT%'")->select('id')->toBase();
    }

    private function lockMonitoringCase(Request $request, string $case, bool $v2Only = false): object
    {
        $actor = $this->lockStaffToken($request);
        $nurse = $this->authorizeMonitoring($actor);
        $query = DB::table('synthetic_monitoring_cases')->where('id', $case);
        if ($nurse) {
            // Assignment changes take the same participant lock. Read the assignment
            // with a locking query to avoid a stale transaction snapshot.
            $participant = Participant::where('id', (clone $query)->select('participant_id'))
                ->lockForUpdate()->first();
            abort_unless($participant && SyntheticMonitoring::supports($participant)
                && app(ParticipantAccess::class)->activeNurseAssignments($actor, $participant->assignments()->getQuery())
                    ->lockForUpdate()->first(['id']), 404);
        }
        if ($nurse || $v2Only) {
            $query->where('rule_version', ClinicalRuleV2::VERSION);
        }
        $row = $query->lockForUpdate()->first();
        abort_unless($row, 404);

        return $row;
    }

    private function lockResearcher(Request $request): void
    {
        Gate::forUser($this->lockStaffToken($request))->authorize('create', Participant::class);
    }

    private function lockStaffToken(Request $request): StaffUser
    {
        $actor = $request->user()->newQuery()->whereKey($request->user()->getAuthIdentifier())->lockForUpdate()->firstOrFail();
        $token = $actor->tokens()->whereKey($request->user()->currentAccessToken()->id)->lockForUpdate()->first();
        abort_unless($token && $token->expires_at?->isFuture() && $token->can('api'), 401);

        return $actor;
    }

    private function emailRecipientSummary(?string $raw): ?array
    {
        $metadata = $raw === null ? null : json_decode($raw, true);
        $status = $metadata['outcome_code'] ?? null;
        if (! in_array($status, ['DISABLED', 'INVALID_MODE', 'READY', 'NO_ELIGIBLE'], true)
            || ! preg_match('/\ACOUNTS_([0-9]+)_([0-9]+)_([0-9]+)\z/', $metadata['purpose_code'] ?? '', $counts)) {
            return null;
        }

        return ['status' => $status, 'eligible' => (int) $counts[1], 'invalid' => (int) $counts[2], 'unavailable' => (int) $counts[3]];
    }

    private function emailHistory(array $deliveryIds): Collection
    {
        if ($deliveryIds === []) {
            return collect();
        }
        $actions = [
            'synthetic_notification.email_processed' => 'ATTEMPT',
            'synthetic_notification.email_claim_expired' => 'CLAIM_EXPIRED',
            'synthetic_notification.email_retry_requested' => 'MANUAL_RETRY',
        ];
        $ranked = DB::table('audit_log')->where('entity_type', 'notification_delivery')
            ->whereIn('entity_id', $deliveryIds)->whereIn('aksi', array_keys($actions))
            ->select('id', 'entity_id', 'aksi', 'terjadi_pada', 'metadata_redacted')
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY entity_id ORDER BY terjadi_pada DESC, id DESC) AS position');

        return DB::query()->fromSub($ranked, 'history')->where('position', '<=', 20)->orderBy('position')->get()
            ->groupBy('entity_id')->map(fn ($rows) => $rows->map(function ($row) use ($actions) {
                $metadata = json_decode($row->metadata_redacted, true);

                $attempt = preg_match('/\AATTEMPT_([1-9][0-9]*)\z/', $metadata['purpose_code'] ?? '', $matches)
                    ? (int) $matches[1] : null;

                return [
                    'action' => $actions[$row->aksi], 'at' => $this->stamp($row->terjadi_pada),
                    'outcome' => $metadata['outcome_code'] ?? null, 'attempt' => $attempt,
                ];
            }));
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
        abort_unless($patient instanceof PatientCredential && SyntheticMonitoring::supports($patient->participant), 403);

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
