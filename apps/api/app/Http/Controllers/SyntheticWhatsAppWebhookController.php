<?php

namespace App\Http\Controllers;

use App\Assessment\ResearchFinal;
use App\Models\AuditLog;
use App\Monitoring\ClinicalRuleV2;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

final class SyntheticWhatsAppWebhookController extends Controller
{
    private const TRANSITIONS = [
        'QUEUED' => ['SENT', 'DELIVERED', 'READ', 'FAILED'],
        'SENT' => ['DELIVERED', 'READ', 'FAILED'],
        'DELIVERED' => ['READ'],
        'FAILED' => ['DELIVERED', 'READ'],
    ];

    public function verify(Request $request): Response
    {
        $this->isolate();
        $token = config('whatsapp.webhook.verify_token');
        $candidate = $request->query('hub_verify_token');
        $challenge = $request->query('hub_challenge');
        abort_unless(is_string($token) && $token !== '' && is_string($candidate) && hash_equals($token, $candidate)
            && $request->query('hub_mode') === 'subscribe' && is_string($challenge)
            && preg_match('/\A[0-9]{1,32}\z/', $challenge), 403);

        return response($challenge)->header('Content-Type', 'text/plain')->header('Cache-Control', 'no-store');
    }

    public function receive(Request $request): Response
    {
        $this->isolate();
        $secret = config('whatsapp.webhook.app_secret');
        $body = $request->getContent();
        $signature = $request->header('X-Hub-Signature-256');
        abort_if(strlen($body) > 262144, 413);
        abort_unless(is_string($secret) && $secret !== '' && is_string($signature)
            && hash_equals('sha256='.hash_hmac('sha256', $body, $secret), $signature), 403);
        $event = json_decode($body, true);
        abort_unless(is_array($event) && ($event['object'] ?? null) === 'whatsapp_business_account', 422);
        foreach ((array) ($event['entry'] ?? []) as $entry) {
            foreach ((array) ($entry['changes'] ?? []) as $change) {
                $value = $change['value'] ?? [];
                if (($value['metadata']['phone_number_id'] ?? null) !== config('whatsapp.cloud.phone_id')) {
                    continue;
                }
                foreach ((array) ($value['statuses'] ?? []) as $status) {
                    if (is_array($status)) {
                        $this->apply($status);
                    }
                }
            }
        }

        return response()->noContent();
    }

    private function apply(array $status): void
    {
        $id = $status['id'] ?? null;
        $stamp = $status['timestamp'] ?? null;
        $next = is_string($status['status'] ?? null) ? strtoupper($status['status']) : '';
        if (! is_string($id) || ! preg_match('/\Awamid\.[A-Za-z0-9_.=+\/-]{1,93}\z/', $id)
            || ! is_string($stamp) || ! preg_match('/\A[0-9]{10}\z/', $stamp)) {
            return;
        }
        $time = CarbonImmutable::createFromTimestamp((int) $stamp, 'UTC');
        DB::transaction(function () use ($id, $next, $time) {
            $query = DB::table('synthetic_whatsapp_outbox')->where('provider_message_id', $id);
            $row = $query->lockForUpdate()->first(['id', 'status', 'provider_status_at']);
            if (! $row || ! in_array($next, self::TRANSITIONS[$row->status] ?? [], true)) {
                return;
            }
            $query->update([
                'status' => $next,
                'provider_status_at' => max($row->provider_status_at ?? '', $time->toDateTimeString()),
                'next_attempt_at' => null,
                'updated_at' => CarbonImmutable::now('UTC'),
            ]);
            AuditLog::create(['actor_id' => null, 'aksi' => 'synthetic_whatsapp.status_updated',
                'entity_type' => 'synthetic_whatsapp', 'entity_id' => $row->id, 'terjadi_pada' => $time,
                'metadata_redacted' => ['outcome_code' => $next]]);
        }, 3);
    }

    private function isolate(): void
    {
        abort_unless(! ResearchFinal::configured() && ClinicalRuleV2::enabled() && config('whatsapp.webhook.enabled') === true
            && is_string(config('whatsapp.cloud.phone_id')) && ctype_digit(config('whatsapp.cloud.phone_id')), 404);
    }
}
