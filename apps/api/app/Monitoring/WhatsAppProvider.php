<?php

namespace App\Monitoring;

interface WhatsAppProvider
{
    public function send(string $destination, string $template, string $reference): string;
}
