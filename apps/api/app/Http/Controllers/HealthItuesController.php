<?php

namespace App\Http\Controllers;

use App\Assessment\DailyCalendar;
use App\Auth\SecurityAudit;
use App\Models\Participant;
use App\Models\PatientCredential;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class HealthItuesController extends Controller
{
    public function review(Request $request, SecurityAudit $audit): JsonResponse
    {
        Gate::authorize('create', Participant::class);
        $instrument = $this->instrument();
        $audit->record($request, 'health_itues.reviewed', 'AUTHORIZED', $instrument['version'], 'health_itues');

        return response()->json(['data' => $instrument]);
    }

    public function responses(Request $request, SecurityAudit $audit): JsonResponse
    {
        Gate::authorize('create', Participant::class);
        $page = DB::table('health_itues_responses as responses')
            ->join('responden as participants', 'participants.id', '=', 'responses.responden_id')
            ->where('participants.kelompok', 'INTERVENSI')
            ->orderByDesc('responses.received_at')->orderByDesc('responses.submission_id')
            ->paginate(25, ['participants.kode', 'responses.version', 'responses.answers']);
        $audit->record($request, 'health_itues.responses_read', 'AUTHORIZED', entityType: 'health_itues');

        return response()->json([
            'data' => $page->getCollection()->map(fn ($row) => [
                'participant_code' => $row->kode, 'version' => $row->version,
                'answers' => json_decode($row->answers, flags: JSON_THROW_ON_ERROR),
            ])->all(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function status(Request $request): JsonResponse
    {
        $patient = $this->patient($request);
        $instrument = $this->instrument();
        $day = DailyCalendar::day($patient->participant->tanggal_pulang, DailyCalendar::today());
        $existing = DB::table('health_itues_responses')->where('responden_id', $patient->responden_id)
            ->where('version', $instrument['version'])->first();
        $reason = $existing ? 'submitted' : $this->unavailableReason($day);

        return response()->json(['data' => [
            'study_day' => $day, 'can_submit' => $reason === null, 'reason' => $reason,
            'submission_id' => $reason === null ? Str::uuid()->toString() : null,
            'instrument' => $reason === null ? $instrument : null,
            'submitted' => $existing ? $this->receipt($existing) : null,
            'preview' => $reason !== null && ! $existing && $this->syntheticUat() ? $instrument : null,
        ]]);
    }

    public function store(Request $request, SecurityAudit $audit): JsonResponse
    {
        $patient = $this->patient($request);
        $instrument = $this->instrument();
        $codes = array_merge(...array_map(fn ($group) => array_column($group['items'], 'code'), $instrument['subscales']));
        $data = $request->validate([
            'submission_id' => ['required', 'uuid'],
            'version' => ['required', 'string', 'max:40'],
            'contract_version' => ['required', 'string', 'max:40'],
            'answers' => ['present', 'array', 'max:20'],
            'answers.*' => ['nullable', 'integer', 'between:1,5', fn ($key, $value, $fail) => is_int($value) ?: $fail('Use an integer.')],
        ]);
        $wire = json_decode($request->getContent());
        if (! is_object($wire->answers ?? null) || array_diff(array_keys($request->all()), array_keys($data))
            || array_diff(array_keys($data['answers']), $codes)
            || array_filter((array) $wire->answers, fn ($value) => $value !== null && ! is_int($value))) {
            throw ValidationException::withMessages(['answers' => ['Use known item codes with integer values or null.']]);
        }
        $answers = array_filter($data['answers'], fn ($value) => $value !== null);
        ksort($answers);
        $submissionId = strtolower($data['submission_id']);
        abort_unless($data['contract_version'] === $instrument['contract_version'], 409);

        try {
            return DB::transaction(function () use ($request, $patient, $audit, $instrument, $data, $answers, $submissionId) {
                $participant = Participant::whereKey($patient->responden_id)->lockForUpdate()->firstOrFail();
                $credential = PatientCredential::whereKey($participant->id)->lockForUpdate()->firstOrFail();
                $token = $credential->tokens()->whereKey($patient->currentAccessToken()->id)->first();
                abort_unless($credential->revoked_at === null && $participant->kelompok === 'INTERVENSI'
                    && $participant->status === 'AKTIF' && $token && $token->expires_at?->isFuture() && $token->can('api'), 401);

                $responses = DB::table('health_itues_responses');
                $existing = (clone $responses)->where('submission_id', $submissionId)->first();
                if ($existing) {
                    $previous = json_decode($existing->answers, true, flags: JSON_THROW_ON_ERROR);
                    ksort($previous);
                    abort_unless($existing->responden_id === $participant->id && $existing->version === $data['version']
                        && $previous === $answers, 409);

                    return response()->json(['data' => $this->receipt($existing), 'replayed' => true]);
                }

                $day = DailyCalendar::day($participant->tanggal_pulang, DailyCalendar::today());
                abort_unless($this->unavailableReason($day) === null && $data['version'] === $instrument['version'], 409);
                abort_if((clone $responses)->where('responden_id', $participant->id)->where('version', $data['version'])->exists(), 409);

                // Register the snapshot only as provenance of a committed response.
                $definition = json_encode($instrument, JSON_THROW_ON_ERROR);
                $hash = hash('sha256', $definition);
                $versions = DB::table('health_itues_versions');
                $versions->insertOrIgnore(['version' => $instrument['version'], 'definition_sha256' => $hash, 'definition' => $definition]);
                abort_unless($versions->where('version', $instrument['version'])->sharedLock()->value('definition_sha256') === $hash, 409);
                $responses->insert(['submission_id' => $submissionId, 'responden_id' => $participant->id,
                    'version' => $instrument['version'], 'answers' => json_encode((object) $answers, JSON_THROW_ON_ERROR),
                    'received_at' => now()->utc()->format('Y-m-d H:i:s.u')]);
                $audit->record($request, 'health_itues.submitted', 'SUCCESS', $submissionId, 'health_itues');

                return response()->json(['data' => $this->receipt($responses->where('submission_id', $submissionId)->first()), 'replayed' => false], 201);
            }, 3);
        } catch (QueryException $exception) {
            abort_if(($exception->errorInfo[1] ?? null) === 1062, 409);
            abort(503, 'Health-ITUES could not be stored.');
        }
    }

    private function patient(Request $request): PatientCredential
    {
        abort_unless($request->user() instanceof PatientCredential, 403);

        return $request->user();
    }

    private function receipt(object $row): array
    {
        return ['submission_id' => $row->submission_id, 'version' => $row->version,
            'answers' => json_decode($row->answers, flags: JSON_THROW_ON_ERROR),
            'received_at' => CarbonImmutable::parse($row->received_at, 'UTC')->toISOString()];
    }

    private function unavailableReason(?int $day): ?string
    {
        return match (true) {
            $day === null || $day < 30 => 'not_yet_eligible',
            ! config('health_itues.collection_enabled') => 'collection_disabled',
            $day > 30 && ! $this->syntheticUat() => 'closure_pending',
            default => null,
        };
    }

    private function syntheticUat(): bool
    {
        return app()->environment('uat')
            && config('assessment.synthetic_uat') === true
            && DB::connection()->getDriverName() === 'mysql'
            && DB::connection()->getDatabaseName() === 'telenapas_synthetic_uat_test';
    }

    private function instrument(): array
    {
        $read = fn ($file) => json_decode(file_get_contents(resource_path('instruments/'.$file)), true, flags: JSON_THROW_ON_ERROR);

        return $read('health-itues-v1.0.json') + $read('health-itues-response-v1.json');
    }
}
