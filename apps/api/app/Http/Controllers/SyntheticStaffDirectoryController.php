<?php

namespace App\Http\Controllers;

use App\Assessment\ResearchFinal;
use App\Assessment\SyntheticUatPublication;
use App\Auth\ParticipantAccess;
use App\Auth\ResearchRoleCode;
use App\Auth\SecurityAudit;
use App\Models\Participant;
use App\Models\StaffUser;
use App\Monitoring\SyntheticMonitoring;
use App\Notifications\AlertStaff;
use App\Notifications\NotificationChannels;
use App\Notifications\StaffDestinations;
use App\Notifications\SyntheticEmailTransport;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

final class SyntheticStaffDirectoryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorizeDirectory($request);
        $employees = StaffUser::query()->where('status', 'AKTIF')->orderBy('nama')->get()->filter(AlertStaff::eligible(...));
        $emails = DB::table('staff_notification_emails')->get()->keyBy('staff_id');
        $contacts = DB::table('staff_contact_numbers')->get()->keyBy('staff_id');

        return $this->respond($employees->map(fn ($staff) => [
            'staff_id' => $staff->id, 'name' => $staff->nama, 'roles' => $staff->roleCodes(),
            'email' => $this->destination($emails->get($staff->id), 'notification_email'),
            'contact' => $this->destination($contacts->get($staff->id), 'phone_encrypted'),
        ])->values()->all());
    }

    public function evidence(Request $request): JsonResponse
    {
        $this->authorizeDirectory($request);
        $counts = DB::table('synthetic_notification_deliveries')->where('channel', 'email')
            ->selectRaw('status, COUNT(*) AS quantity')->groupBy('status')->pluck('quantity', 'status');
        $history = DB::table('audit_log')->where('aksi', 'like', 'synthetic_directory.%')
            ->orderByDesc('id')->limit(25)->get(['aksi', 'terjadi_pada'])->map(fn ($row) => [
                'action' => $row->aksi, 'at' => CarbonImmutable::parse($row->terjadi_pada, 'UTC')->toISOString(),
            ]);

        return response()->json([...ResearchFinal::responseProfile(), 'deliveries' => $counts, 'history' => $history])
            ->header('Cache-Control', 'no-store, private');
    }

    public function save(Request $request, string $kind, int $staff, SecurityAudit $audit): JsonResponse
    {
        abort_if(ResearchFinal::configured() && $kind === 'email', 404);
        $actor = $this->authorizeDirectory($request);
        $email = $kind === 'email';
        $input = $request->validate([
            'destination' => $email ? ['required', 'string', 'max:190', 'email:rfc'] : ['required', 'regex:/\A\+[1-9][0-9]{7,14}\z/'],
            'active' => ['required', 'boolean'],
            ...($email ? [] : ['verify' => ['sometimes', 'boolean'], 'priority' => ['required', 'integer', 'between:0,999'], 'availability' => ['nullable', 'string', 'max:120']]),
        ]);
        $value = $email ? StaffDestinations::canonicalEmail($input['destination']) : $input['destination'];
        $key = StaffDestinations::digest($value);
        try {
            DB::transaction(function () use ($staff, $kind, $email, $actor, $request, $input, $value, $key, $audit) {
                $target = StaffUser::query()->lockForUpdate()->findOrFail($staff);
                abort_unless(AlertStaff::eligible($target), 422);
                $table = $this->table($kind);
                $previous = DB::table($table)->where('staff_id', $staff)->lockForUpdate()->first();
                $same = $previous && $previous->deleted_at === null && hash_equals($previous->destination_key, $key);
                $verified = $same ? $previous->verified_at : null;
                $now = now()->utc();
                // A new number must be saved before it can be explicitly verified.
                if (! $email && $same && ($input['verify'] ?? false)) {
                    $verified = $now;
                }
                $active = (bool) $input['active'] && $verified !== null;
                $record = [
                    $email ? 'notification_email' : 'phone_encrypted' => Crypt::encryptString($value),
                    'destination_key' => $key, 'verified_at' => $verified, 'is_active' => $active,
                    'updated_at' => $now, 'deleted_at' => null,
                ];
                if ($email) {
                    $record += ['updated_by' => $actor->id, 'verified_by' => $same ? $previous->verified_by : null];
                    if (! $same || ! $input['active']) {
                        $record += ['challenge_hash' => null, 'challenge_expires_at' => null, 'challenge_attempts' => 0];
                    }
                } else {
                    $record += ['priority' => $input['priority'], 'availability' => $input['availability'] ?? null];
                }
                if ($previous) {
                    DB::table($table)->where('id', $previous->id)->update($record);
                    if ($email && (! $same || ! $active)) {
                        $this->cancelPending($previous->id);
                    }
                } else {
                    DB::table($table)->insert($record + ['staff_id' => $staff, 'created_at' => $now] + ($email ? ['created_by' => $actor->id] : []));
                }
                $audit->record($request, 'synthetic_directory.'.$kind.'_saved', 'SUCCESS', (string) $staff, 'staff');
            }, 3);
        } catch (UniqueConstraintViolationException) {
            abort(409, 'Destination is already registered.');
        }

        return $this->respond();
    }

    public function archive(Request $request, string $kind, int $staff, SecurityAudit $audit): JsonResponse
    {
        abort_if(ResearchFinal::configured() && $kind === 'email', 404);
        $actor = $this->authorizeDirectory($request);
        DB::transaction(function () use ($kind, $staff, $request, $audit, $actor) {
            $query = DB::table($this->table($kind))->where('staff_id', $staff)->whereNull('deleted_at');
            $row = (clone $query)->lockForUpdate()->first();
            abort_unless($row, 404);
            $email = $kind === 'email';
            $query->update(['deleted_at' => now()->utc(), 'is_active' => false, 'updated_at' => now()->utc()]
                + ($email ? ['updated_by' => $actor->id, 'challenge_hash' => null, 'challenge_expires_at' => null] : []));
            if ($email) {
                $this->cancelPending($row->id);
            }
            $audit->record($request, 'synthetic_directory.'.$kind.'_archived', 'SUCCESS', (string) $staff, 'staff');
        }, 3);

        return $this->respond();
    }

    public function challenge(Request $request, int $staff, SyntheticEmailTransport $transport, SecurityAudit $audit): JsonResponse
    {
        abort_if(ResearchFinal::configured(), 404);
        $this->authorizeDirectory($request);
        abort_unless(NotificationChannels::enabled('email') && $transport->mode() === 'smtp' && $transport->smtpReady()
            && config('telenapas_notifications.smtp_smoke_enabled') === true, 409);
        $permit = Cache::store('auth_limits')->lock('staff-email-challenge-quota', 10)->get(function () use ($staff) {
            if (RateLimiter::tooManyAttempts('staff-email-challenge-global', 10)
                || RateLimiter::tooManyAttempts('staff-email-challenge:'.$staff, 1)) {
                return false;
            }
            RateLimiter::hit('staff-email-challenge-global', 3600);
            RateLimiter::hit('staff-email-challenge:'.$staff, 300);

            return true;
        });
        abort_unless($permit, 429);
        $code = (string) random_int(100000, 999999);
        [$address, $hash, $id] = DB::transaction(function () use ($staff, $code) {
            $row = DB::table('staff_notification_emails')->where('staff_id', $staff)->whereNull('deleted_at')->lockForUpdate()->first();
            abort_unless($row && AlertStaff::eligible(StaffUser::findOrFail($staff)), 404);
            $address = StaffDestinations::read($row->notification_email, $row->destination_key);
            abort_unless($address !== null && in_array($address, (array) config('telenapas_notifications.verification_destinations'), true), 403);
            $hash = StaffDestinations::digest($row->destination_key.':'.$code);
            DB::table('staff_notification_emails')->where('id', $row->id)->update([
                'challenge_hash' => $hash, 'challenge_expires_at' => now()->utc()->addMinutes(10), 'challenge_attempts' => 0,
            ]);

            return [$address, $hash, $row->id];
        }, 3);
        $outcome = $transport->deliver('smtp', $address, Str::uuid().'@notifications.invalid', verificationCode: $code);
        $audit->record($request, 'synthetic_directory.email_challenge', $outcome, (string) $staff, 'staff');
        if ($outcome !== 'ACCEPTED') {
            DB::table('staff_notification_emails')->where('id', $id)->where('challenge_hash', $hash)
                ->update(['challenge_hash' => null, 'challenge_expires_at' => null]);
            abort(503);
        }

        return $this->respond();
    }

    public function verify(Request $request, int $staff, SecurityAudit $audit): JsonResponse
    {
        abort_if(ResearchFinal::configured(), 404);
        $actor = $this->authorizeDirectory($request);
        $input = $request->validate(['code' => ['required', 'regex:/\A[0-9]{6}\z/']]);
        $verified = DB::transaction(function () use ($actor, $request, $staff, $input, $audit) {
            $query = DB::table('staff_notification_emails')->where('staff_id', $staff)->whereNull('deleted_at');
            $row = (clone $query)->lockForUpdate()->first();
            abort_unless($row && AlertStaff::eligible(StaffUser::findOrFail($staff)), 404);
            $address = StaffDestinations::read($row->notification_email, $row->destination_key);
            if ($address === null || ! in_array($address, (array) config('telenapas_notifications.verification_destinations'), true)
                || ! $row->challenge_hash || ! $row->challenge_expires_at || $row->challenge_attempts >= 5 || $row->challenge_expires_at <= now()->utc()->toDateTimeString()) {
                return false;
            }
            if (! hash_equals($row->challenge_hash, StaffDestinations::digest($row->destination_key.':'.$input['code']))) {
                $query->increment('challenge_attempts');

                return false;
            }
            $query->update(['verified_at' => now()->utc(), 'verified_by' => $actor->id, 'updated_by' => $actor->id,
                'updated_at' => now()->utc(), 'is_active' => true, 'challenge_hash' => null, 'challenge_expires_at' => null]);
            $audit->record($request, 'synthetic_directory.email_verified', 'SUCCESS', (string) $staff, 'staff');

            return true;
        }, 3);
        abort_unless($verified, 422);

        return $this->respond();
    }

    public function assignments(Request $request, string $participant): JsonResponse
    {
        $this->authorizeAssignments($request);
        $this->participant($participant);
        $now = now()->utc();
        $rows = DB::table('participant_assignments')->where('responden_id', $participant)->orderByDesc('mulai_pada')->get()
            ->map(function ($row) use ($now) {
                $start = CarbonImmutable::parse($row->mulai_pada, 'UTC');
                $end = $row->berakhir_pada ? CarbonImmutable::parse($row->berakhir_pada, 'UTC') : null;
                $expired = $end && ($end->lte($now) || $end->lte($start));

                return [
                    'id' => $row->id, 'staff_id' => $row->pengguna_id, 'kind' => $row->jenis,
                    'starts_at' => $start->toISOString(), 'ends_at' => $end?->toISOString(),
                    'state' => $expired ? 'EXPIRED' : ($start->gt($now) ? 'SCHEDULED' : 'ACTIVE'),
                ];
            });

        return $this->respond($rows->all());
    }

    public function assign(Request $request, string $participant, SecurityAudit $audit): JsonResponse
    {
        $this->authorizeAssignments($request);
        $data = $request->validate([
            'staff_id' => ['required', 'integer'], 'kind' => ['required', 'in:PEMANTAU,CADANGAN'],
            'starts_at' => ['required', 'date_format:Y-m-d\TH:i:sP'],
            'ends_at' => ['nullable', 'date_format:Y-m-d\TH:i:sP', 'after:starts_at'],
        ]);
        DB::transaction(function () use ($request, $participant, $data, $audit) {
            $this->participant($participant, true);
            $staff = StaffUser::findOrFail($data['staff_id']);
            abort_unless(AlertStaff::eligible($staff) && $staff->hasRole($data['kind'] === 'PEMANTAU' ? ResearchRoleCode::Nurse : ResearchRoleCode::BackupNurse), 422);
            $start = CarbonImmutable::parse($data['starts_at'])->utc();
            $end = isset($data['ends_at']) ? CarbonImmutable::parse($data['ends_at'])->utc() : null;
            $overlap = DB::table('participant_assignments')->where('responden_id', $participant)->where('jenis', $data['kind'])
                ->where(fn ($q) => $q->whereNull('berakhir_pada')->orWhere('berakhir_pada', '>', $start))
                ->where(fn ($q) => $q->whereNull('berakhir_pada')->orWhereColumn('berakhir_pada', '>', 'mulai_pada'));
            if ($end) {
                $overlap->where('mulai_pada', '<', $end);
            }
            // The participant row serializes all assignment mutations for this participant.
            abort_if($overlap->lockForUpdate()->first(['id']) || DB::table('participant_assignments')->where('responden_id', $participant)
                ->where('pengguna_id', $staff->id)->where('mulai_pada', $start)->lockForUpdate()->first(['id']), 409);
            $id = DB::table('participant_assignments')->insertGetId([
                'responden_id' => $participant, 'pengguna_id' => $staff->id, 'jenis' => $data['kind'],
                'mulai_pada' => $start, 'berakhir_pada' => $end, 'created_at' => now()->utc(), 'updated_at' => now()->utc(),
            ]);
            $audit->record($request, 'synthetic_directory.assignment_created', 'SUCCESS', (string) $id, 'participant_assignment');
        }, 3);

        return $this->respond();
    }

    public function end(Request $request, string $participant, int $assignment, SecurityAudit $audit): JsonResponse
    {
        $this->authorizeAssignments($request);
        DB::transaction(function () use ($request, $participant, $assignment, $audit) {
            $this->participant($participant, true);
            $query = DB::table('participant_assignments')->where('responden_id', $participant)->where('id', $assignment);
            $row = (clone $query)->lockForUpdate()->first();
            abort_unless($row, 404);
            $now = now()->utc();
            $start = CarbonImmutable::parse($row->mulai_pada, 'UTC');
            $end = $row->berakhir_pada ? CarbonImmutable::parse($row->berakhir_pada, 'UTC') : null;
            abort_if($end && ($end->lte($now) || $end->lte($start)), 409);
            $query->update(['berakhir_pada' => max($row->mulai_pada, $now->toDateTimeString()), 'updated_at' => $now]);
            $audit->record($request, 'synthetic_directory.assignment_ended', 'SUCCESS', (string) $assignment, 'participant_assignment');
        }, 3);

        return $this->respond();
    }

    private function destination(?object $row, string $column): ?array
    {
        $value = $row ? StaffDestinations::read($row->{$column}, $row->destination_key) : null;

        return $value !== null ? [
            'destination' => $value, 'active' => (bool) $row->is_active,
            'verified' => $row->verified_at !== null, 'archived' => $row->deleted_at !== null,
            'priority' => $row->priority ?? null, 'availability' => $row->availability ?? null,
        ] : null;
    }

    private function table(string $kind): string
    {
        return $kind === 'email' ? 'staff_notification_emails' : 'staff_contact_numbers';
    }

    private function cancelPending(int $id): void
    {
        DB::table('synthetic_notification_deliveries')->where('notification_email_id', $id)->where('status', 'PENDING')
            ->update(['status' => 'CANCELLED', 'failure_code' => 'DESTINATION_CHANGED', 'next_attempt_at' => null, 'updated_at' => now()->utc()]);
    }

    private function participant(string $id, bool $lock = false): Participant
    {
        $query = Participant::whereKey($id);
        $participant = ($lock ? $query->lockForUpdate() : $query)->firstOrFail();
        abort_unless(SyntheticMonitoring::supports($participant), 404);

        return $participant;
    }

    private function authorizeDirectory(Request $request): StaffUser
    {
        abort_unless(SyntheticUatPublication::isIsolated() || ResearchFinal::enabled(), 404);
        $actor = $request->user();
        abort_unless($actor instanceof StaffUser && $actor->status === 'AKTIF'
            && ! $actor->hasRole(ResearchRoleCode::Assessor) && ! $actor->hasRole(ResearchRoleCode::Patient)
            && (app(ParticipantAccess::class)->researcher($actor) || $actor->hasRole(ResearchRoleCode::Administrator)), 403);

        return $actor;
    }

    private function authorizeAssignments(Request $request): void
    {
        abort_unless(SyntheticUatPublication::isIsolated() || ResearchFinal::enabled(), 404);
        abort_unless(app(ParticipantAccess::class)->researcher($request->user()), 403);
    }

    private function respond(array $data = []): JsonResponse
    {
        return response()->json([...ResearchFinal::responseProfile(), 'data' => $data])->header('Cache-Control', 'no-store, private');
    }
}
