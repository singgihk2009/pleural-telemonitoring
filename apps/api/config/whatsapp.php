<?php

return [
    // Demo entries carry staff_id, phone, enabled, verified, consent and levels.
    'synthetic_recipients' => json_decode((string) env('TELENAPAS_SYNTHETIC_WHATSAPP_RECIPIENTS', '[]'), true) ?: [],
    'cloud' => [
        'enabled' => env('WHATSAPP_ENABLED', false),
        'phone_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        'token' => env('WHATSAPP_ACCESS_TOKEN'),
        'graph_version' => env('WHATSAPP_GRAPH_VERSION'),
        'test_destinations' => json_decode((string) env('WHATSAPP_TEST_DESTINATIONS', '[]'), true) ?: [],
    ],
    'webhook' => [
        'enabled' => env('WHATSAPP_WEBHOOK_ENABLED', false),
        'app_secret' => env('WHATSAPP_APP_SECRET'),
        'verify_token' => env('WHATSAPP_WEBHOOK_VERIFY_TOKEN'),
    ],
    'mock_failure' => env('TELENAPAS_SYNTHETIC_WHATSAPP_FAIL', false),
];
