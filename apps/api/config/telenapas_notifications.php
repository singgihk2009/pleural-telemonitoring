<?php

return [
    'email' => env('TELENAPAS_NOTIFY_EMAIL', false),
    'whatsapp' => env('TELENAPAS_NOTIFY_WHATSAPP', false),
    // Use a new UUID for every separately authorized activation. Never reuse it.
    'whatsapp_generation' => env('TELENAPAS_WHATSAPP_GENERATION'),
    'fcm' => env('TELENAPAS_NOTIFY_FCM', false),
    'in_app' => env('TELENAPAS_NOTIFY_IN_APP', true),
    'synthetic_email_staff_ids' => json_decode((string) env('TELENAPAS_NOTIFY_SYNTHETIC_EMAIL_STAFF_IDS', '[]'), true) ?: [],
];
