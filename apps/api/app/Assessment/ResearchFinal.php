<?php

namespace App\Assessment;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

final class ResearchFinal
{
    public const ATTESTATION = 'research_final.master_data_verified';

    public const DATABASE = 'telenapas_research_final';

    public static function responseProfile(): array
    {
        return self::configured() ? ['research_final' => true] : ['synthetic_uat' => true];
    }

    public static function configured(): bool
    {
        return app()->environment('research-final') || config('research_final.enabled') === true
            || ResearchPilot::configuredDatabase() === self::DATABASE;
    }

    public static function enabled(): bool
    {
        if (! app()->environment('research-final') || config('research_final.enabled') !== true
            || config('app.debug') || ! config('app.key') || ResearchPilot::configured()
            || config('assessment.synthetic_uat') || config('assessment.synthetic_monitoring')
            || config('assessment.synthetic_clinical_v2') || config('communication.synthetic_enabled')
            || ResearchPilot::configuredDatabase() !== self::DATABASE) {
            return false;
        }

        $uuid = config('research_final.mysql_uuid');
        if (! is_string($uuid) || ! preg_match('/\A[0-9a-f-]{36}\z/i', $uuid)) {
            return false;
        }
        try {
            $db = DB::connection();

            if ($db->getDriverName() !== 'mysql') {
                return false;
            }
            $identity = $db->selectOne('SELECT DATABASE() AS name, @@server_uuid AS server_uuid');

            return $identity->name === self::DATABASE && hash_equals(strtolower($uuid), strtolower($identity->server_uuid));
        } catch (QueryException) {
            return false;
        }
    }

    public static function active(): bool
    {
        return self::enabled() && config('research_final.collection') === true
            && self::approvedHealthItues()
            && self::hasApprovedHash('daily') && self::hasApprovedHash('EDU-01') && self::hasApprovedHash('EDU-02')
            && DB::table('audit_log')->where('aksi', self::ATTESTATION)->where('entity_type', 'research_final')
                ->where('entity_id', self::attestationId())->exists();
    }

    public static function attestationId(): string
    {
        $manifest = self::digest([
            'approved' => config('research_final.approved'),
            'reference' => config('research_final.health_itues_reference'),
            'mysql_uuid' => strtolower((string) config('research_final.mysql_uuid')),
        ]);

        // The audit schema allows 40 ASCII characters for an entity ID.
        return substr(hash_hmac('sha256', $manifest, config('app.key')), 0, 40);
    }

    private static function hasApprovedHash(string $key): bool
    {
        $digest = config('research_final.approved')[$key] ?? null;

        return is_string($digest) && preg_match('/\A[a-f0-9]{64}\z/', $digest) === 1;
    }

    public static function approvedHealthItues(): bool
    {
        $definition = hash_file('sha256', resource_path('instruments/health-itues-v1.0.json'));
        $contract = hash_file('sha256', resource_path('instruments/health-itues-response-v1.json'));

        return $definition === 'e4c1b69e69931dc223188a726cafc91ff4aaf6386049fe67770a94352b377e39'
            && $contract === '1171fd25529de7461bcde7eb3aa0193a99a53dbd0d62fdc7f60af2c1ecdc80d7'
            && self::allows('health-itues', ['version' => '1.0', 'definition_sha256' => $definition, 'contract_sha256' => $contract,
                'approval_reference' => config('research_final.health_itues_reference')]);
    }

    public static function acceptsDaily(array $questions): bool
    {
        return array_column($questions, 'code') === array_map(fn (int $number) => sprintf('Q%02d', $number), range(1, 8))
            && array_column($questions, 'required') === array_fill(0, 8, false);
    }

    public static function allows(string $key, array $payload): bool
    {
        $reference = $payload['approval_reference'] ?? null;
        $expected = config('research_final.approved')[$key] ?? null;

        return is_string($reference) && preg_match('/\A[A-Za-z0-9_-]{1,80}\z/', $reference)
            && ! preg_match('/UAT|SYNTHETIC|DO-NOT-PUBLISH|DEMO|REHEARSAL|SANDBOX|TEST/i', $reference)
            && is_string($expected) && hash_equals($expected, self::digest($payload));
    }

    public static function digest(array $payload): string
    {
        return hash('sha256', json_encode(self::ordered($payload), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private static function ordered(array $value): array
    {
        if (! array_is_list($value)) {
            ksort($value, SORT_STRING);
        }

        return array_map(fn ($item) => is_array($item) ? self::ordered($item) : $item, $value);
    }
}
