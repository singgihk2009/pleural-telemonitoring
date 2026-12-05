<?php

namespace App\Notifications;

final class NotificationChannels
{
    public static function enabled(string $channel): bool
    {
        return config('telenapas_notifications.'.$channel) === true;
    }

    public static function whatsappGeneration(): ?string
    {
        // The current release retains historical WhatsApp handlers for inbound audit only.
        return null;
    }
}
