<?php

namespace App\Notifications;

use App\Assessment\ResearchFinal;

final class NotificationChannels
{
    public static function enabled(string $channel): bool
    {
        if (ResearchFinal::configured() && in_array($channel, ['whatsapp', 'fcm'], true)) {
            return false;
        }

        return config('telenapas_notifications.'.$channel) === true;
    }

    public static function whatsappGeneration(): ?string
    {
        // The current release retains historical WhatsApp handlers for inbound audit only.
        return null;
    }
}
