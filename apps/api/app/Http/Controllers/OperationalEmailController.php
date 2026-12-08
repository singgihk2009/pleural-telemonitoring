<?php

namespace App\Http\Controllers;

use App\Assessment\ResearchFinal;
use App\Auth\ResearchRoleCode;
use App\Auth\SecurityAudit;
use App\Models\StaffUser;
use App\Notifications\AlertStaff;
use App\Notifications\NotificationChannels;
use App\Notifications\StaffDestinations;
use App\Notifications\SyntheticEmailTransport;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class OperationalEmailController extends Controller
{
    public function __construct(private SecurityAudit $audit, private SyntheticEmailTransport $transport) {}

    public function index(Request $request): JsonResponse
    {
        $actor = $this->authorize($request);
        $manage = $this->operator($actor);
        $staff = StaffUser::query()->where('status', 'AKTIF')->when(! $manage, fn ($query) => $query->whereKey($actor->id))
            ->orderBy('nama')->get()->filter(AlertStaff::eligible(...));
        $emails = DB::table('staff_notification_emails')->whereIn('staff_id', $staff->modelKeys())->get()->keyBy('staff_id');
        $pending = DB::table('staff_email_changes')->whereIn('staff_id', $staff->modelKeys())
            ->where('state', 'PENDING')->get()->keyBy('staff_id');
        $activated = DB::table('staff_email_changes as change')->join('staff_notification_emails as email', function ($join) {
            $join->on('email.staff_id', '=', 'change.staff_id')->on('email.destination_key', '=', 'change.destination_key')
                ->on('email.verified_at', '=', 'change.confirmed_at');
        })->whereIn('change.staff_id', $staff->modelKeys())->where('change.state', 'ACTIVATED')
            ->get(['change.id', 'change.staff_id'])->keyBy('staff_id');
        $latestIds = DB::table('staff_email_tests')->whereIn('change_id', $pending->pluck('id')->merge($activated->pluck('id')))
            ->groupBy('change_id')->selectRaw('MAX(id)');
        $tests = DB::table('staff_email_tests')->whereIn('id', $latestIds)->get()->keyBy('change_id');

        return response()->json(['data' => $staff->map(function (StaffUser $member) use ($emails, $pending, $activated, $tests, $actor) {
            $email = $emails->get($member->id);
            $change = $pending->get($member->id);
            $test = $change ? $tests->get($change->id) : null;
            $lastTest = $tests->get($activated->get($member->id)?->id);

            return [
                'staff_id' => $member->id, 'name' => $member->nama, 'roles' => $member->roleCodes(),
                'login_email' => $member->email, 'can_manage' => $this->canManage($actor, $member),
                'current' => $email ? [
                    'email' => StaffDestinations::read($email->notification_email, $email->destination_key),
                    'active' => $email->deleted_at === null && (bool) $email->is_active,
                    'activation_method' => $email->activation_method, 'confirmed_at' => $this->stamp($email->verified_at),
                    'test' => $this->testStatus($lastTest),
                ] : null,
                'pending' => $change ? [
                    'id' => $change->id, 'email' => StaffDestinations::read($change->destination, $change->destination_key),
                    'test' => $this->testStatus($test),
                ] : null,
            ];
        })->values()]);
    }

    public function replace(Request $request, int $staff): JsonResponse
    {
        $actor = $this->authorize($request, write: true);
        $input = $request->validate([
            'destination' => ['required', 'string', 'max:190', 'email:rfc'],
            'recipient_authorized' => ['required', 'accepted'],
        ]);
        $address = StaffDestinations::canonicalEmail($input['destination']);
        abort_unless(filter_var($address, FILTER_VALIDATE_EMAIL), 422);
        $key = StaffDestinations::digest($address);
        DB::transaction(function () use ($request, $actor, $staff, $address, $key) {
            $this->lockTarget($actor, $staff);
            $this->ensureAvailable($staff, $key);
            $current = $this->current($staff)->first();
            abort_if($current && $current->is_active && hash_equals($current->destination_key, $key), 409);
            $previous = $this->pending($staff)->first();
            if ($previous && hash_equals($previous->destination_key, $key)) {
                return;
            }
            $this->cancelChange($request, $staff);
            $change = (string) Str::uuid();
            DB::table('staff_email_changes')->insert([
                'id' => $change, 'staff_id' => $staff, 'destination' => Crypt::encryptString($address),
                'destination_key' => $key, 'requested_at' => now()->utc(), 'requested_by' => $actor->id,
            ]);
            $this->record($request, 'replacement_requested', 'RECIPIENT_AUTHORIZED', $change);
        }, 3);

        return response()->json(['saved' => true]);
    }

    public function action(Request $request, int $staff, string $action): JsonResponse
    {
        $actor = $this->authorize($request, write: true);
        if ($action === 'deactivate') {
            return $this->deactivate($request, $actor, $staff);
        }

        $input = $request->validate([
            'change_id' => ['required', 'uuid'],
            ...match ($action) {
                'confirm' => ['reference' => ['required', 'uuid'], 'recipient_confirmed' => ['required', 'accepted']],
                'verify' => ['code' => ['required', 'regex:/\A[0-9]{6}\z/']],
                default => [],
            },
        ]);
        if (in_array($action, ['test', 'otp'], true)) {
            return $this->send($request, $actor, $staff, $action, $input['change_id']);
        }

        try {
            $done = DB::transaction(function () use ($request, $actor, $staff, $action, $input) {
                $this->lockTarget($actor, $staff);
                $change = $this->requireChange($staff, $input['change_id']);
                if ($action === 'cancel') {
                    $this->cancelChange($request, $staff);

                    return true;
                }
                $reference = null;
                if ($action === 'confirm') {
                    $test = DB::table('staff_email_tests')->where('change_id', $change->id)->latest('id')->first();
                    abort_unless($test && hash_equals($test->reference, $input['reference']) && $this->confirmable($test), 409);
                    $reference = $test->reference;
                    $this->record($request, 'receipt_confirmed', 'RECIPIENT_CONFIRMED', $reference);
                } elseif (! $this->verifyOtp($request, $change, $input['code'])) {
                    return false;
                }
                $this->activate($request, $actor, $change, $reference);

                return true;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            abort(409);
        }
        abort_unless($done, 422);

        return response()->json(['saved' => true]);
    }

    private function authorize(Request $request, bool $write = false): StaffUser
    {
        abort_unless(ResearchFinal::enabled(), 404);
        $actor = $request->user();
        abort_unless($actor instanceof StaffUser && $actor->status === 'AKTIF'
            && ! $actor->hasRole(ResearchRoleCode::Assessor) && ! $actor->hasRole(ResearchRoleCode::Patient)
            && ($this->operator($actor) || (! $write && AlertStaff::eligible($actor))), 403);

        return $actor;
    }

    private function operator(StaffUser $actor): bool
    {
        return $actor->hasRole(ResearchRoleCode::Administrator) || $actor->hasRole(ResearchRoleCode::Researcher);
    }

    private function canManage(StaffUser $actor, StaffUser $target): bool
    {
        return $actor->hasRole(ResearchRoleCode::Administrator)
            || ($actor->hasRole(ResearchRoleCode::Researcher)
                && ($actor->id === $target->id || ! $target->hasRole(ResearchRoleCode::Researcher)));
    }

    private function lockTarget(StaffUser $actor, int $staff, bool $eligible = true): void
    {
        $target = StaffUser::query()->lockForUpdate()->findOrFail($staff);
        abort_unless($this->canManage($actor, $target), 403);
        abort_if($eligible && ! AlertStaff::eligible($target), 422);
    }

    private function current(int $staff): Builder
    {
        return DB::table('staff_notification_emails')->where('staff_id', $staff);
    }

    private function pending(int $staff): Builder
    {
        return DB::table('staff_email_changes')->where('staff_id', $staff)->where('state', 'PENDING');
    }

    private function requireChange(int $staff, string $id): object
    {
        $row = $this->pending($staff)->where('id', $id)->lockForUpdate()->first();
        abort_unless($row, 409);

        return $row;
    }

    private function ensureAvailable(int $staff, string $key): void
    {
        abort_if(DB::table('staff_notification_emails')->where('destination_key', $key)->where('staff_id', '!=', $staff)->exists(), 409);
    }

    private function cancelChange(Request $request, int $staff): void
    {
        $change = $this->pending($staff)->first();
        if ($change) {
            $this->pending($staff)->update(['state' => 'CANCELLED', 'otp_hash' => null, 'otp_expires_at' => null]);
            $this->record($request, 'replacement_cancelled', 'SUCCESS', $change->id);
        }
    }

    private function cancelDeliveries(int $id): void
    {
        DB::table('synthetic_notification_deliveries')->where('notification_email_id', $id)->where('status', 'PENDING')
            ->update(['status' => 'CANCELLED', 'failure_code' => 'DESTINATION_CHANGED',
                'next_attempt_at' => null, 'updated_at' => now()->utc()]);
    }

    private function deactivate(Request $request, StaffUser $actor, int $staff): JsonResponse
    {
        $input = $request->validate(['destination' => ['required', 'string', 'max:190'], 'confirmed' => ['required', 'accepted']]);
        DB::transaction(function () use ($request, $actor, $staff, $input) {
            $this->lockTarget($actor, $staff, eligible: false);
            $query = $this->current($staff);
            $row = (clone $query)->lockForUpdate()->first();
            abort_unless($row && $row->is_active && hash_equals($row->destination_key, StaffDestinations::digest($input['destination'])), 409);
            $query->update(['is_active' => false, 'updated_by' => $actor->id, 'updated_at' => now()->utc(),
                'challenge_hash' => null, 'challenge_expires_at' => null, 'challenge_attempts' => 0]);
            $this->cancelDeliveries($row->id);
            $this->audit->record($request, 'synthetic_directory.operational_email_deactivated', 'SUCCESS', (string) $staff, 'staff');
        }, 3);

        return response()->json(['saved' => true]);
    }

    private function send(Request $request, StaffUser $actor, int $staff, string $action, string $id): JsonResponse
    {
        $minutes = (int) config('telenapas_notifications.operational_otp_minutes');
        $reference = (string) Str::uuid();
        abort_unless(NotificationChannels::enabled('email') && $this->transport->mode() === 'smtp' && $this->transport->smtpReady(), 409);
        [$address, $code] = DB::transaction(function () use ($request, $actor, $staff, $action, $id, $reference) {
            $this->lockTarget($actor, $staff);
            $change = $this->requireChange($staff, $id);
            $this->ensureAvailable($staff, $change->destination_key);
            $address = StaffDestinations::read($change->destination, $change->destination_key);
            abort_unless(filter_var($address, FILTER_VALIDATE_EMAIL), 409);
            $this->reserveSend($staff, StaffDestinations::digest(strtolower($address)));
            $code = null;
            if ($action === 'test') {
                DB::table('staff_email_tests')->insert(['change_id' => $id, 'reference' => $reference,
                    'requested_by' => $actor->id, 'requested_at' => now()->utc()]);
            } else {
                do {
                    $code = (string) random_int(100000, 999999);
                } while ($this->otpMatches($change, $code));
                // This marker invalidates the old code before transport. A code only
                // becomes usable after SMTP acceptance and if this request is current.
                $this->pending($staff)->where('id', $id)->update(['otp_hash' => $reference,
                    'otp_expires_at' => null, 'otp_attempts' => 0]);
            }
            $this->record($request, $action.'_requested', 'AUTHORIZED', $action === 'test' ? $reference : $id);

            return [$address, $code];
        }, 3);
        $outcome = $this->transport->deliver('smtp', $address, $reference.'@notifications.invalid',
            verificationCode: $code, testReference: $action === 'test' ? $reference : null, verificationMinutes: $minutes);
        DB::transaction(function () use ($request, $staff, $id, $action, $reference, $code, $minutes, $outcome) {
            if ($action === 'test') {
                DB::table('staff_email_tests')->where('reference', $reference)
                    ->update(['outcome' => $outcome, 'completed_at' => now()->utc()]);
            } else {
                $accepted = $outcome === 'ACCEPTED';
                $this->pending($staff)->where('id', $id)->where('otp_hash', $reference)->update([
                    'otp_hash' => $accepted ? $reference.':'.StaffDestinations::digest($id.':'.$reference.':'.$code) : null,
                    'otp_expires_at' => $accepted ? now()->utc()->addMinutes($minutes) : null,
                ]);
            }
            $this->record($request, $action.'_processed', $outcome, $action === 'test' ? $reference : $id);
        }, 3);

        return response()->json(['outcome' => $outcome, 'retry_after' => 60], $outcome === 'ACCEPTED' ? 200 : 503)
            ->header('Retry-After', '60');
    }

    private function reserveSend(int $staff, string $digest): void
    {
        $limits = [
            'global' => [30, 3600], 'staff:'.$staff => [5, 3600],
            'destination:'.$digest => [5, 3600], 'resend:'.$staff => [1, 60],
        ];
        // Lock the global window first. Locking reads see the latest committed
        // quota even if staff authorization already opened a transaction snapshot.
        $now = now()->timestamp;
        $retry = 0;
        $windows = [];
        $table = DB::table((string) config('cache.stores.auth_limits.table'));
        foreach ($limits as $name => [$max, $seconds]) {
            $key = 'operational-email-window:'.$name;
            (clone $table)->insertOrIgnore(['key' => $key, 'value' => '[]', 'expiration' => $now + $seconds]);
            $window = (clone $table)->where('key', $key)->lockForUpdate()->first();
            $timestamps = $window->expiration > $now ? json_decode($window->value, true, flags: JSON_THROW_ON_ERROR) : [];
            $timestamps = array_values(array_filter($timestamps, fn (int $at) => $at > $now - $seconds));
            $windows[$key] = [$timestamps, $seconds];
            if (count($timestamps) >= $max) {
                $retry = max($retry, $timestamps[0] + $seconds - $now);
            }
        }
        abort_if($retry > 0, 429, '', ['Retry-After' => (string) $retry]);
        foreach ($windows as $key => [$timestamps, $seconds]) {
            (clone $table)->where('key', $key)->update([
                'value' => json_encode([...$timestamps, $now], JSON_THROW_ON_ERROR), 'expiration' => $now + $seconds,
            ]);
        }
    }

    private function verifyOtp(Request $request, object $change, string $code): bool
    {
        if (! $change->otp_hash || $change->otp_attempts >= 5 || $change->otp_expires_at <= now()->utc()->toDateTimeString()) {
            return false;
        }
        if (! $this->otpMatches($change, $code)) {
            DB::table('staff_email_changes')->where('id', $change->id)->increment('otp_attempts');
            $this->record($request, 'otp_rejected', 'INVALID_CODE', $change->id);

            return false;
        }
        $this->record($request, 'otp_verified', 'SUCCESS', $change->id);

        return true;
    }

    private function otpMatches(object $change, string $code): bool
    {
        [$reference, $hash] = array_pad(explode(':', $change->otp_hash ?? '', 2), 2, '');

        return $hash !== '' && hash_equals($hash, StaffDestinations::digest($change->id.':'.$reference.':'.$code));
    }

    private function activate(Request $request, StaffUser $actor, object $change, ?string $reference): void
    {
        $method = $reference ? 'ADMIN_CONFIRMED' : 'OTP_VERIFIED';
        $now = now()->utc();
        $current = $this->current($change->staff_id)->lockForUpdate()->first();
        $record = [
            'notification_email' => $change->destination, 'destination_key' => $change->destination_key,
            'activation_method' => $method, 'verified_at' => $now, 'verified_by' => $actor->id,
            'is_active' => true, 'deleted_at' => null, 'updated_by' => $actor->id, 'updated_at' => $now,
            'challenge_hash' => null, 'challenge_expires_at' => null, 'challenge_attempts' => 0,
        ];
        if ($current) {
            $this->current($change->staff_id)->update($record);
            $this->cancelDeliveries($current->id);
            $this->record($request, 'destination_replaced', $method, $change->id);
        } else {
            DB::table('staff_notification_emails')->insert($record + [
                'staff_id' => $change->staff_id, 'created_by' => $actor->id, 'created_at' => $now,
            ]);
        }
        DB::table('staff_email_changes')->where('id', $change->id)->update([
            'state' => 'ACTIVATED', 'activation_method' => $method, 'confirmed_reference' => $reference,
            'confirmed_at' => $now, 'confirmed_by' => $actor->id, 'otp_hash' => null, 'otp_expires_at' => null,
        ]);
        $this->record($request, 'destination_activated', $method, $change->id);
    }

    private function testStatus(?object $test): ?array
    {
        return $test ? ['reference' => $test->reference, 'outcome' => $test->outcome,
            'tested_at' => $this->stamp($test->requested_at), 'confirmable' => $this->confirmable($test)] : null;
    }

    private function confirmable(object $test): bool
    {
        return $test->outcome === 'ACCEPTED' && $test->completed_at >= now()->utc()->subDays(7)->toDateTimeString();
    }

    private function stamp(?string $value): ?string
    {
        return $value === null ? null : CarbonImmutable::parse($value, 'UTC')->toISOString();
    }

    private function record(Request $request, string $action, string $outcome, string $id): void
    {
        $this->audit->record($request, 'synthetic_directory.operational_email_'.$action, $outcome, $id, 'staff_email_change');
    }
}
