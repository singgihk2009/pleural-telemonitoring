<?php

namespace App\Assessment;

final class HealthItuesCollection
{
    public static function enabled(): bool
    {
        return ResearchFinal::active()
            || (SyntheticUatPublication::isIsolated() && config('health_itues.collection_enabled'));
    }

    public static function remindersEnabled(): bool
    {
        return ResearchFinal::configured() ? self::enabled() : config('health_itues.collection_enabled') === true;
    }
}
