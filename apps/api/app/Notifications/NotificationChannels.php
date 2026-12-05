<?php

namespace App\Notifications;

use Illuminate\Support\Str;

final class NotificationChannels
{
    public static function enabled(string $channel): bool
    {
        return config('telenapas_notifications.'.$channel) === true;
    }

    public static function whatsappGeneration(): ?string
    {
        $generation = config('telenapas_notifications.whatsapp_generation');

        return self::enabled('whatsapp') && is_string($generation) && Str::isUuid($generation) ? $generation : null;
    }
}
