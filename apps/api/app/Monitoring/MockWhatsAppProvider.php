<?php

namespace App\Monitoring;

use RuntimeException;

final class MockWhatsAppProvider implements WhatsAppProvider
{
    public function send(string $destination, string $template, string $reference): string
    {
        if (config('whatsapp.mock_failure') === true) {
            throw new RuntimeException('Simulated WhatsApp failure.');
        }

        return 'mock-'.hash('sha256', $destination.'|'.$template.'|'.$reference);
    }
}
