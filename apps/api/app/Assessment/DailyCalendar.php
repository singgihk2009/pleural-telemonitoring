<?php

namespace App\Assessment;

use Carbon\CarbonImmutable;

final class DailyCalendar
{
    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Jakarta')->toDateString();
    }

    public static function day(?CarbonImmutable $procedure, string $date): ?int
    {
        if ($procedure === null) {
            return null;
        }

        // Compare calendar labels as UTC midnights, independently of the server clock zone.
        return (int) CarbonImmutable::parse($procedure->toDateString(), 'UTC')
            ->diffInDays(CarbonImmutable::parse($date, 'UTC'), false);
    }
}
