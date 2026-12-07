<?php

return [
    'enabled' => env('TELENAPAS_RESEARCH_FINAL', false),
    'mysql_uuid' => env('TELENAPAS_FINAL_MYSQL_UUID'),
    'collection' => env('TELENAPAS_FINAL_COLLECTION', false),
    'approved' => json_decode((string) env('TELENAPAS_FINAL_APPROVED_HASHES', '{}'), true),
    'health_itues_reference' => env('TELENAPAS_FINAL_HEALTH_ITUES_REFERENCE'),
];
