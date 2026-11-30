<?php

namespace App\Assessment;

use Carbon\CarbonImmutable;

final class DailyCalendar
{
    public const DISCHARGE = 'discharge_v1';

    public const PROCEDURE = 'procedure_v1';

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Jakarta')->toDateString();
    }

    public static function day(?CarbonImmutable $discharge, string $date): ?int
    {
        if ($discharge === null) {
            return null;
        }

        // Compare calendar labels as UTC midnights, independently of the server clock zone.
        return (int) CarbonImmutable::parse($discharge->toDateString(), 'UTC')
            ->diffInDays(CarbonImmutable::parse($date, 'UTC'), false);
    }
}
