<?php

return [
    'email' => env('TELENAPAS_NOTIFY_EMAIL', false),
    'email_mode' => env('TELENAPAS_NOTIFY_EMAIL_MODE', 'array'),
    'smtp_enabled' => env('TELENAPAS_NOTIFY_SMTP_ENABLED', false),
    'smtp_smoke_enabled' => env('TELENAPAS_NOTIFY_SMTP_SMOKE_ENABLED', false),
    'operational_otp_minutes' => max(15, min(120, (int) env('TELENAPAS_NOTIFY_OTP_MINUTES', 60))),
    'verification_destinations' => json_decode((string) env('TELENAPAS_NOTIFY_VERIFICATION_DESTINATIONS', '[]'), true) ?: [],
    'whatsapp' => env('TELENAPAS_NOTIFY_WHATSAPP', false),
    // Use a new UUID for every separately authorized activation. Never reuse it.
    'whatsapp_generation' => env('TELENAPAS_WHATSAPP_GENERATION'),
    'fcm' => env('TELENAPAS_NOTIFY_FCM', false),
    'in_app' => env('TELENAPAS_NOTIFY_IN_APP', true),
    'synthetic_email_staff_ids' => json_decode((string) env('TELENAPAS_NOTIFY_SYNTHETIC_EMAIL_STAFF_IDS', '[]'), true) ?: [],
];
