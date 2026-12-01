<?php

namespace App\Monitoring;

use App\Auth\ParticipantAccess;
use App\Auth\ResearchRoleCode;
use App\Models\Participant;
use App\Models\StaffUser;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

final class SyntheticWhatsAppOutbox
{
    public function stage(string $case, Participant $participant, string $level): void
    {
        if (! ClinicalRuleV2::enabled() || ! SyntheticMonitoring::isSynthetic($participant) || $level === 'HIJAU') {
            return;
        }
        foreach ($this->recipients($participant, $level) as $key => $recipient) {
            DB::table('synthetic_whatsapp_outbox')->insert([
                'id' => (string) Str::uuid(), 'case_id' => $case, 'recipient_id' => $recipient['staff_id'],
                'destination_key' => $key, 'template' => $level === 'MERAH' ? 'telenapas_alert_red' : 'telenapas_alert_yellow',
                'created_at' => CarbonImmutable::now('UTC'), 'updated_at' => CarbonImmutable::now('UTC'),
            ]);
        }
    }

    public function drain(MockWhatsAppProvider $provider): int
    {
        if (! ClinicalRuleV2::enabled()) {
            return 0;
        }
        $now = CarbonImmutable::now('UTC');
        $items = DB::table('synthetic_whatsapp_outbox')->where('attempts', '<', 5)
            ->where(fn ($q) => $q->where('status', 'PENDING')->orWhere(fn ($failed) => $failed
                ->where('status', 'FAILED')->whereNotNull('next_attempt_at')->where('next_attempt_at', '<=', $now)))
            ->orderBy('created_at')->limit(100)->pluck('id');
        foreach ($items as $id) {
            DB::transaction(function () use ($provider, $now, $id) {
                $q = DB::table('synthetic_whatsapp_outbox')->where('id', $id);
                $row = $q->lockForUpdate()->first();
                if ($row->attempts >= 5 || ($row->status !== 'PENDING' && ($row->status !== 'FAILED'
                    || $row->next_attempt_at === null || $row->next_attempt_at > $now->toDateTimeString()))) {
                    return;
                }
                $case = DB::table('synthetic_monitoring_cases')->where('id', $row->case_id)->first();
                $participant = Participant::findOrFail($case->participant_id);
                $recipient = $this->recipients($participant, $case->level)[$row->destination_key] ?? null;
                $attempts = $row->attempts + 1;
                $update = ['attempts' => $attempts, 'updated_at' => $now, 'next_attempt_at' => null, 'status' => 'FAILED'];
                if ($recipient && $recipient['staff_id'] === (int) $row->recipient_id) {
                    try {
                        $update['provider_message_id'] = $provider->send($recipient['phone'], $row->template, $case->id);
                        $update['status'] = 'SENT';
                    } catch (RuntimeException) {
                        if ($attempts < 5) {
                            $update['next_attempt_at'] = $now->addSeconds(30 * 2 ** ($attempts - 1));
                        }
                    }
                }
                $q->update($update);
            }, 3);
        }

        return $items->count();
    }

    public static function eligibleStaff(StaffUser $staff): bool
    {
        return $staff->status === 'AKTIF'
            && ! $staff->hasRole(ResearchRoleCode::Assessor) && ! $staff->hasRole(ResearchRoleCode::Administrator)
            && ! $staff->hasRole(ResearchRoleCode::Patient)
            && ($staff->hasRole(ResearchRoleCode::Researcher) || $staff->hasRole(ResearchRoleCode::Nurse) || $staff->hasRole(ResearchRoleCode::BackupNurse));
    }

    private function recipients(Participant $participant, string $level): array
    {
        if (! SyntheticMonitoring::isSynthetic($participant)) {
            return [];
        }
        $access = app(ParticipantAccess::class);
        $result = [];
        $stored = DB::table('synthetic_whatsapp_recipients')->orderBy('staff_id')->get()->keyBy('staff_id');
        $configured = array_filter((array) config('whatsapp.synthetic_recipients'),
            fn ($candidate) => is_array($candidate) && ! $stored->has($candidate['staff_id'] ?? null));
        $managed = $stored->map(fn ($row) => [
            'staff_id' => (int) $row->staff_id, 'phone' => Crypt::decryptString($row->phone_encrypted),
            'enabled' => (bool) $row->enabled, 'verified' => (bool) $row->verified, 'consent' => (bool) $row->consent,
            'levels' => json_decode($row->levels, true, flags: JSON_THROW_ON_ERROR),
        ])->values()->all();
        foreach ([...$managed, ...$configured] as $candidate) {
            if (! is_array($candidate) || ! is_int($candidate['staff_id'] ?? null)
                || ! is_string($candidate['phone'] ?? null) || ! preg_match('/\A\+120255501[0-9]{2}\z/', $candidate['phone'])
                || ($candidate['enabled'] ?? null) !== true || ($candidate['verified'] ?? null) !== true
                || ($candidate['consent'] ?? null) !== true || ! in_array($level, (array) ($candidate['levels'] ?? []), true)) {
                continue;
            }
            $actor = StaffUser::find($candidate['staff_id']);
            if (! $actor || ! self::eligibleStaff($actor)
                || ! $access->monitoringVisible($actor, Participant::query()->whereKey($participant->id), true)->exists()) {
                continue;
            }
            $result[hash('sha256', $candidate['phone'])] ??= $candidate;
        }

        return $result;
    }
}
