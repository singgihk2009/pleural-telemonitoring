<?php

namespace App\Communication;

use App\Assessment\DailyCalendar;
use App\Assessment\DailyInstrument;
use App\Assessment\HealthItuesCollection;
use App\Assessment\ResearchFinal;
use App\Assessment\SyntheticUatPublication;
use App\Models\Participant;
use App\Monitoring\SyntheticMonitoring;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class SyntheticCommunication
{
    public static function enabled(): bool
    {
        return ResearchFinal::active() || (config('communication.synthetic_enabled') === true && SyntheticUatPublication::isIsolated());
    }

    public function candidates(Participant $patient, DailyInstrument $instruments, CarbonImmutable $now): array
    {
        $today = $now->toDateString();
        $tomorrow = $now->addDay()->toDateString();
        $day = DailyCalendar::day($patient->tanggal_pulang, $today);
        $items = [];
        $add = function (string $kind, string $identity, CarbonImmutable $due) use (&$items, $patient): void {
            $id = hash('sha256', $patient->id.'|'.$kind.'|'.$identity);
            $items[] = ['id' => $id, 'participant_id' => $patient->id, 'kind' => $kind,
                'due_at' => $due->utc()->toDateTimeString()];
        };

        $instrument = $instruments->current();
        if ($instrument && $day !== null) {
            $schedule = $instrument->nilai_json['schedule'];
            $expires = DB::table('instrument_publications')->where('setting_id', $instrument->id)->value('expires_at');
            foreach ([$today, $tomorrow] as $offset => $date) {
                $dueAt = $now->addDays($offset)->setTime(8, 0);
                if (($expires === null || $dueAt->lessThan(CarbonImmutable::parse($expires, 'UTC')))
                    && $day + $offset >= $schedule['first_day'] && $day + $offset <= $schedule['last_day']
                    && ! $patient->entries()->where('tanggal_harian', $date)->exists()) {
                    $add('DAILY', $date, $dueAt);
                }
            }
        }
        if ($day !== null && $day >= 0 && $day <= 30 && HealthItuesCollection::remindersEnabled()
            && ! DB::table('health_itues_responses')->where('responden_id', $patient->id)->exists()) {
            $due = $now->addDays(30 - $day)->setTime(8, 0);
            $add('HEALTH_ITUES', $due->toDateString(), $due);
        }
        if (SyntheticMonitoring::enabled()) {
            $pending = SyntheticMonitoring::pendingRepeat($patient->id);
            if ($pending) {
                $add('VAS_REPEAT', $pending->id, CarbonImmutable::parse($pending->repeat_at, 'UTC'));
            }
        }

        return $items;
    }
}
