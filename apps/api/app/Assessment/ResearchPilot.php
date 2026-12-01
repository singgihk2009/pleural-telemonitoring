<?php

namespace App\Assessment;

use Illuminate\Database\QueryException;
use Illuminate\Support\ConfigurationUrlParser;
use Illuminate\Support\Facades\DB;

final class ResearchPilot
{
    public const DATABASE = 'telenapas_research';

    public static function configured(): bool
    {
        return app()->environment('research')
            || config('research_pilot.enabled') === true
            || self::configuredDatabase() === self::DATABASE;
    }

    public static function configuredDatabase(): ?string
    {
        $connection = config('database.connections.'.config('database.default'), []);

        return (new ConfigurationUrlParser)->parseConfiguration($connection)['database'] ?? null;
    }

    public static function enabled(): bool
    {
        if (! app()->environment('research') || config('research_pilot.enabled') !== true
            || config('app.debug') || ! config('app.key') || config('assessment.synthetic_uat') || config('assessment.synthetic_monitoring')
            || config('assessment.synthetic_clinical_v2') || config('communication.synthetic_enabled') || config('health_itues.collection_enabled')) {
            return false;
        }
        $db = DB::connection();

        try {
            return $db->getDriverName() === 'mysql' && $db->getDatabaseName() === self::DATABASE
                && $db->selectOne('SELECT DATABASE() AS name')->name === self::DATABASE;
        } catch (QueryException) {
            return false;
        }
    }
}
