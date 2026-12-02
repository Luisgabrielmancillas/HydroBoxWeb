<?php

return [
    'core_connection' => env('HYDROBOX_CORE_CONNECTION', 'hydrobox_core'),
    'core_site_key' => env('HYDROBOX_CORE_SITE_KEY'),
    'core_device_key' => env('HYDROBOX_CORE_DEVICE_KEY', env('HYDROBOX_MQTT_V1_DEVICE_KEY')),
    'web_domain_source' => env('HYDROBOX_WEB_DOMAIN_SOURCE', 'core'),
    'legacy_api_enabled' => env('HYDROBOX_LEGACY_API_ENABLED', false),
    'chatify_api_enabled' => env('HYDROBOX_CHATIFY_API_ENABLED', false),
    'camera' => [
        'local_enabled' => env('HYDROBOX_CAMERA_LOCAL_ENABLED', false),
        'enabled' => env('HYDROBOX_CAMERA_V1_ENABLED', false),
        'relay_base_url' => env('HYDROBOX_CAMERA_V1_RELAY_BASE_URL'),
        'signing_key' => env('HYDROBOX_CAMERA_V1_SIGNING_KEY'),
        'session_ttl_seconds' => (int) env('HYDROBOX_CAMERA_V1_SESSION_TTL_SECONDS', 300),
        'publish_grant_ttl_seconds' => (int) env('HYDROBOX_CAMERA_V1_PUBLISH_GRANT_TTL_SECONDS', 60),
        'max_sessions_per_user' => (int) env('HYDROBOX_CAMERA_V1_MAX_SESSIONS_PER_USER', 2),
    ],
];
