<?php

namespace App\Monitoring;

use App\Notifications\NotificationChannels;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

final class WhatsAppCloudApiProvider implements WhatsAppProvider
{
    // Separate diagnostic transport. The synthetic dispatcher never invokes this adapter.
    public function send(string $destination, string $template, string $reference): string
    {
        $phoneId = config('whatsapp.cloud.phone_id');
        $graphVersion = config('whatsapp.cloud.graph_version');
        $token = config('whatsapp.cloud.token');
        if (NotificationChannels::whatsappGeneration() === null || ! ClinicalRuleV2::enabled() || config('whatsapp.cloud.enabled') !== true
            || ! in_array($destination, (array) config('whatsapp.cloud.test_destinations'), true)
            || ! preg_match('/\A\+[1-9][0-9]{7,14}\z/', $destination)
            || ! in_array($template, ['telenapas_alert_yellow', 'telenapas_alert_red'], true)
            || ! preg_match('/\A[0-9a-f-]{36}\z/i', $reference)
            || ! is_string($phoneId) || ! ctype_digit($phoneId)
            || ! is_string($graphVersion) || ! preg_match('/\Av[0-9]+\.[0-9]+\z/', $graphVersion)
            || ! is_string($token) || $token === '') {
            throw new RuntimeException('WhatsApp Cloud API diagnostic transport unavailable.');
        }
        try {
            $response = Http::withToken($token)->acceptJson()->withoutRedirecting()->connectTimeout(3)->timeout(8)
                ->post("https://graph.facebook.com/{$graphVersion}/{$phoneId}/messages", [
                    'messaging_product' => 'whatsapp', 'to' => substr($destination, 1), 'type' => 'template',
                    'template' => ['name' => $template, 'language' => ['code' => 'id'], 'components' => [
                        ['type' => 'body', 'parameters' => [['type' => 'text', 'text' => $reference]]],
                    ]],
                ]);
            $id = $response->successful() ? $response->json('messages.0.id') : null;
        } catch (Throwable) {
            // Provider errors may contain request credentials or identifiers.
            throw new RuntimeException('WhatsApp Cloud API request failed.');
        }

        if (! is_string($id) || strlen($id) > 100 || ! preg_match('/\A[A-Za-z0-9_.=+\/-]+\z/', $id)) {
            throw new RuntimeException('WhatsApp Cloud API did not return a usable message ID.');
        }

        return $id;
    }
}
