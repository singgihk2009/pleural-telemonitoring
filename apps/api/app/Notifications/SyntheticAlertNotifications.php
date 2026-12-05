<?php

namespace App\Notifications;

use App\Auth\ParticipantAccess;
use App\Models\Participant;
use App\Models\StaffUser;
use App\Monitoring\ClinicalRuleV2;
use App\Monitoring\SyntheticMonitoring;
use App\Monitoring\SyntheticWhatsAppOutbox;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

final class SyntheticAlertNotifications
{
    public function stage(string $case, Participant $participant, string $level): void
    {
        if (! ClinicalRuleV2::enabled() || ! SyntheticMonitoring::isSynthetic($participant)
            || ! in_array($level, ['KUNING', 'MERAH'], true)) {
            return;
        }
        $now = now()->utc();
        if (! DB::table('synthetic_notification_events')->insertOrIgnore(['case_id' => $case, 'created_at' => $now])) {
            return;
        }
        if (NotificationChannels::enabled('email')) {
            $staff = StaffUser::whereIn('id', $this->staffIds())->get();
            foreach ($staff as $recipient) {
                if ($this->eligible($recipient, $participant)) {
                    DB::table('synthetic_notification_deliveries')->insert([
                        'case_id' => $case, 'staff_id' => $recipient->id, 'channel' => 'email',
                        'status' => 'PENDING', 'created_at' => $now, 'updated_at' => $now,
                    ]);
                }
            }
        }
        app(SyntheticWhatsAppOutbox::class)->stage($case, $participant, $level);
    }

    public function drainEmail(): int
    {
        if (! ClinicalRuleV2::enabled() || ! NotificationChannels::enabled('email')) {
            return 0;
        }
        $pending = DB::table('synthetic_notification_deliveries')->where('channel', 'email')->where('status', 'PENDING');
        $count = 0;
        foreach ((clone $pending)->orderBy('id')->limit(100)->get() as $delivery) {
            // Commit the claim before dispatch. An uncertain attempt is never replayed automatically.
            if (! (clone $pending)->where('id', $delivery->id)->update(['status' => 'PROCESSING', 'updated_at' => now()->utc()])) {
                continue;
            }
            $case = DB::table('synthetic_monitoring_cases')->where('id', $delivery->case_id)->first();
            $participant = Participant::find($case->participant_id);
            $recipient = StaffUser::find($delivery->staff_id);
            $status = 'CANCELLED';
            if ($participant && $recipient && $this->eligible($recipient, $participant)) {
                try {
                    // Explicit in-memory transport. No SMTP or default mailer in this release.
                    Mail::mailer('array')->to($recipient->email)->send(new SyntheticAlertEmail);
                    $status = 'SIMULATED';
                } catch (Throwable) {
                    $status = 'FAILED';
                }
            }
            DB::transaction(function () use ($delivery, $status) {
                DB::table('synthetic_notification_deliveries')->where('id', $delivery->id)
                    ->update(['status' => $status, 'updated_at' => now()->utc()]);
                DB::table('audit_log')->insert([
                    'aksi' => 'synthetic_notification.email_processed', 'entity_type' => 'notification_delivery',
                    'entity_id' => (string) $delivery->id, 'terjadi_pada' => now()->utc(),
                    'metadata_redacted' => json_encode(['outcome_code' => $status], JSON_THROW_ON_ERROR),
                ]);
            });
            $count++;
        }

        return $count;
    }

    private function staffIds(): array
    {
        return array_filter((array) config('telenapas_notifications.synthetic_email_staff_ids'), fn ($id) => is_int($id) && $id > 0);
    }

    private function eligible(StaffUser $staff, Participant $participant): bool
    {
        return SyntheticMonitoring::isSynthetic($participant)
            && in_array((int) $staff->id, $this->staffIds(), true)
            && str_ends_with(strtolower($staff->email), '@example.invalid')
            && filter_var($staff->email, FILTER_VALIDATE_EMAIL) !== false
            && AlertStaff::eligible($staff)
            && app(ParticipantAccess::class)->monitoringVisible($staff, Participant::query()->whereKey($participant->id), true)->exists();
    }
}
