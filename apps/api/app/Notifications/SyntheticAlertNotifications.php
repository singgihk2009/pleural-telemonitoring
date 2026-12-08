<?php

namespace App\Notifications;

use App\Assessment\ResearchFinal;
use App\Auth\ParticipantAccess;
use App\Models\Participant;
use App\Models\StaffUser;
use App\Monitoring\ClinicalRuleV2;
use App\Monitoring\SyntheticMonitoring;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

final class SyntheticAlertNotifications
{
    private const MAX_ATTEMPTS = 5;

    public function __construct(private readonly SyntheticEmailTransport $transport) {}

    public function stage(string $case, Participant $participant, string $level): void
    {
        if (! ClinicalRuleV2::enabled() || ! SyntheticMonitoring::supports($participant)
            || ! in_array($level, ['KUNING', 'MERAH'], true)) {
            return;
        }
        $now = now()->utc();
        $mode = $this->transport->mode();
        if (! DB::table('synthetic_notification_events')->insertOrIgnore(['case_id' => $case, 'created_at' => $now])) {
            return;
        }
        $counts = ['eligible' => 0, 'invalid' => 0, 'unavailable' => 0];
        $status = 'DISABLED';
        if (NotificationChannels::enabled('email')) {
            $status = $mode === null ? 'INVALID_MODE' : 'READY';
            if ($mode !== null) {
                $addresses = $this->addresses($mode);
                $configured = (array) config('telenapas_notifications.synthetic_email_staff_ids');
                $counts['invalid'] = $mode === 'smtp'
                    ? DB::table('staff_notification_emails')->whereNull('deleted_at')->whereNull('verified_at')->count()
                    : max(0, count($configured) - count($addresses));
                $counts['unavailable'] = count($addresses);
                foreach (StaffUser::whereIn('id', array_keys($addresses))->get() as $recipient) {
                    if (! $this->eligible($recipient, $participant, $mode)) {
                        continue;
                    }
                    $destination = $mode === 'smtp' ? StaffDestinations::verifiedEmail($recipient->id) : null;
                    if ($mode === 'smtp' && ! $destination) {
                        continue;
                    }
                    $counts['eligible']++;
                    $counts['unavailable']--;
                    DB::table('synthetic_notification_deliveries')->insert([
                        'case_id' => $case, 'staff_id' => $recipient->id, 'channel' => 'email', 'mode' => $mode,
                        'notification_email_id' => $destination?->id,
                        'recipient_hash' => $destination?->destination_key ?? $this->digest($recipient->email), 'status' => 'PENDING',
                        'created_at' => $now, 'updated_at' => $now,
                    ]);
                }
                if ($counts['eligible'] === 0) {
                    $status = 'NO_ELIGIBLE';
                }
            }
        }
        DB::table('audit_log')->insert([
            'aksi' => 'synthetic_notification.recipients_evaluated', 'entity_type' => 'synthetic_notification_case',
            'entity_id' => $case, 'terjadi_pada' => $now,
            'metadata_redacted' => json_encode([
                'outcome_code' => $status,
                'purpose_code' => 'COUNTS_'.implode('_', $counts),
            ], JSON_THROW_ON_ERROR),
        ]);
    }

    public function drainEmail(): int
    {
        if (! ClinicalRuleV2::enabled() || ! NotificationChannels::enabled('email') || ($mode = $this->transport->mode()) === null) {
            return 0;
        }
        if (ResearchFinal::configured() && $mode === 'smtp' && ! $this->transport->smtpReady()) {
            return 0;
        }

        $this->recoverClaims();
        $ready = fn () => $this->deliveries()->where('mode', $mode)->where('status', 'PENDING')
            ->where('attempts', '<', self::MAX_ATTEMPTS)
            ->where(fn ($q) => $q->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()->utc()));
        $count = 0;
        foreach ($ready()->orderBy('id')->limit(100)->pluck('id') as $id) {
            $token = (string) Str::uuid();
            $now = now()->utc();
            if (! $ready()->where('id', $id)->update([
                'status' => 'PROCESSING', 'claim_token' => $token, 'claimed_at' => $now,
                'attempts' => DB::raw('attempts + 1'), 'next_attempt_at' => null, 'updated_at' => $now,
            ])) {
                continue;
            }
            $delivery = $this->deliveries()->where('id', $id)->where('claim_token', $token)->first();
            if (! $delivery) {
                continue;
            }
            $process = function (?StaffUser $staff) use ($delivery, $mode, $token): void {
                $this->processClaim($delivery, $mode, $token, $staff);
            };
            if ($mode === 'smtp' && ResearchFinal::configured()) {
                // Destination changes and dispatch serialize on the same staff row.
                // Never retry a transaction that could already have sent email.
                DB::transaction(fn () => $process(StaffUser::query()->lockForUpdate()->find($delivery->staff_id)));
            } else {
                $process(StaffUser::find($delivery->staff_id));
            }
            $count++;
        }

        return $count;
    }

    private function processClaim(object $delivery, string $mode, string $token, ?StaffUser $staff): void
    {
        $id = $delivery->id;
        $claim = $this->deliveries()->where('id', $id)->where('status', 'PROCESSING')->where('claim_token', $token);
        if (ResearchFinal::configured() && ! (clone $claim)->lockForUpdate()->first(['id'])) {
            return;
        }
        $outcome = $this->deliverClaim($delivery, $mode, $staff);
        $retry = in_array($outcome, ['TEMPORARY_REFUSAL', 'CONNECTION_FAILED', 'CONFIGURATION', 'SIMULATION_ERROR'], true)
            && $delivery->attempts < self::MAX_ATTEMPTS;
        $status = match ($outcome) {
            'ACCEPTED', 'SIMULATED', 'UNCERTAIN' => $outcome,
            'RECIPIENT_UNAVAILABLE' => 'CANCELLED',
            default => $retry ? 'PENDING' : 'FAILED',
        };
        $this->transition($claim, $id, [
            'status' => $status, 'claim_token' => null, 'claimed_at' => null,
            'failure_code' => in_array($status, ['ACCEPTED', 'SIMULATED'], true) ? null : $outcome,
            'next_attempt_at' => $retry ? now()->utc()->addSeconds(30 * 2 ** ($delivery->attempts - 1)) : null,
        ], 'synthetic_notification.email_processed', $outcome, $delivery->attempts);
    }

    private function deliverClaim(object $delivery, string $mode, ?StaffUser $staff): string
    {
        $case = DB::table('synthetic_monitoring_cases')->where('id', $delivery->case_id)->first();
        $participant = $case ? Participant::find($case->participant_id) : null;

        $destination = $mode === 'smtp' && $staff ? StaffDestinations::verifiedEmail($staff->id) : null;
        $address = $mode === 'smtp' ? $destination?->address : $staff?->email;
        $authorized = $participant && $case->rule_version === ClinicalRuleV2::VERSION
            && in_array($case->level, ['KUNING', 'MERAH'], true) && $staff && $this->eligible($staff, $participant, $mode)
            && ($mode === 'smtp' ? $destination && $delivery->notification_email_id === $destination->id
                && hash_equals($destination->destination_key, (string) $delivery->recipient_hash)
                : $delivery->recipient_hash === null || $delivery->recipient_hash === $this->digest($staff->email));

        return $authorized ? $this->transport->deliver($mode, $address, $this->messageId($delivery), $case->level,
            canReviewDashboard: ResearchFinal::configured() && Gate::forUser($staff)->allows('create', Participant::class),
        ) : 'RECIPIENT_UNAVAILABLE';
    }

    public function retry(int $id, bool $acceptDuplicate): bool
    {
        if (! ClinicalRuleV2::enabled() || ! NotificationChannels::enabled('email') || ($mode = $this->transport->mode()) === null) {
            return false;
        }
        $query = $this->deliveries()->where('mode', $mode)->where('id', $id)
            ->whereIn('status', $acceptDuplicate ? ['FAILED', 'UNCERTAIN'] : ['FAILED']);

        return $this->transition($query, $id, [
            'status' => 'PENDING', 'attempts' => 0, 'failure_code' => null, 'next_attempt_at' => null,
        ], 'synthetic_notification.email_retry_requested', $acceptDuplicate ? 'DUPLICATE_RISK_ACKNOWLEDGED' : 'RETRY_REQUESTED');
    }

    public function inspect(int $id): ?object
    {
        if (! ClinicalRuleV2::enabled()) {
            return null;
        }

        return $this->deliveries()->where('id', $id)
            ->first(['id', 'case_id', 'mode', 'status', 'attempts', 'failure_code', 'next_attempt_at', 'updated_at']);
    }

    public function smoke(int $staffId, bool $confirmed): string
    {
        if (! $confirmed || ! ClinicalRuleV2::enabled() || ! NotificationChannels::enabled('email')
            || $this->transport->mode() !== 'smtp' || ! $this->transport->smtpReady()
            || config('telenapas_notifications.smtp_smoke_enabled') !== true) {
            return 'NOT_AUTHORIZED';
        }
        $staff = StaffUser::find($staffId);
        if (! $staff || ! AlertStaff::eligible($staff) || ! $this->matchesAddress($staff, 'smtp')) {
            return 'NOT_AUTHORIZED';
        }
        $destination = StaffDestinations::verifiedEmail($staffId);
        if (! $destination || ! RateLimiter::attempt('smtp-smoke:'.$staffId, 1, fn () => true, 300)) {
            return 'NOT_AUTHORIZED';
        }
        $outcome = $this->transport->deliver('smtp', $destination->address, Str::uuid().'@notifications.invalid');
        $this->audit(null, 'synthetic_notification.smtp_smoke', $outcome);

        return $outcome;
    }

    private function recoverClaims(): void
    {
        $expired = fn () => $this->deliveries()->where('status', 'PROCESSING')
            ->where(fn ($q) => $q->where('claimed_at', '<=', now()->utc()->subMinutes(2))
                ->orWhere(fn ($legacy) => $legacy->whereNull('claimed_at')->where('updated_at', '<=', now()->utc()->subMinutes(2))));
        foreach ($expired()->orderBy('id')->limit(100)->pluck('id') as $id) {
            $this->transition($expired()->where('id', $id), $id, [
                'status' => 'UNCERTAIN', 'failure_code' => 'LEASE_EXPIRED', 'claim_token' => null, 'claimed_at' => null,
            ], 'synthetic_notification.email_claim_expired', 'LEASE_EXPIRED');
        }
    }

    private function deliveries(): Builder
    {
        return DB::table('synthetic_notification_deliveries')->where('channel', 'email');
    }

    private function transition(Builder $query, int $id, array $changes, string $action, string $outcome, ?int $attempt = null): bool
    {
        return DB::transaction(function () use ($query, $id, $changes, $action, $outcome, $attempt) {
            if (! $query->update($changes + ['updated_at' => now()->utc()])) {
                return false;
            }
            $this->audit($id, $action, $outcome, $attempt);

            return true;
        });
    }

    private function audit(?int $id, string $action, string $outcome, ?int $attempt = null): void
    {
        DB::table('audit_log')->insert([
            'aksi' => $action, 'entity_type' => 'notification_delivery', 'entity_id' => $id === null ? null : (string) $id,
            'terjadi_pada' => now()->utc(), 'metadata_redacted' => json_encode([
                'outcome_code' => $outcome,
                ...($attempt === null ? [] : ['purpose_code' => 'ATTEMPT_'.$attempt]),
            ], JSON_THROW_ON_ERROR),
        ]);
    }

    private function addresses(string $mode): array
    {
        if ($mode === 'smtp') {
            return DB::table('staff_notification_emails')->where('is_active', true)->whereNotNull('verified_at')
                ->whereNotNull('verified_by')->whereNull('deleted_at')->pluck('id', 'staff_id')->all();
        }

        $ids = array_filter((array) config('telenapas_notifications.synthetic_email_staff_ids'), fn ($id) => is_int($id) && $id > 0);

        return array_fill_keys($ids, true);
    }

    private function matchesAddress(StaffUser $staff, string $mode): bool
    {
        if ($mode === 'smtp') {
            return StaffDestinations::verifiedEmail($staff->id) !== null;
        }

        return isset($this->addresses($mode)[$staff->id]) && filter_var($staff->email, FILTER_VALIDATE_EMAIL) !== false
            && str_ends_with(strtolower($staff->email), '@example.invalid');
    }

    private function eligible(StaffUser $staff, Participant $participant, string $mode): bool
    {
        return SyntheticMonitoring::supports($participant) && AlertStaff::eligible($staff) && $this->matchesAddress($staff, $mode)
            && app(ParticipantAccess::class)->monitoringVisible($staff, Participant::query()->whereKey($participant->id), true)->exists();
    }

    private function digest(string $address): string
    {
        return hash_hmac('sha256', strtolower($address), (string) config('app.key'));
    }

    private function messageId(object $delivery): string
    {
        return hash('sha256', implode(':', [$delivery->case_id, $delivery->staff_id, $delivery->channel])).'@notifications.invalid';
    }
}
