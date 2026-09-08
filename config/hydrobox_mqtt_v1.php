<?php

return [
    'enabled' => (bool) env('HYDROBOX_MQTT_V1_ENABLED', false),
    'device_key' => env('HYDROBOX_MQTT_V1_DEVICE_KEY'),
    'batch_size' => (int) env('HYDROBOX_MQTT_V1_BATCH_SIZE', 100),
    'claim_lease_seconds' => (int) env('HYDROBOX_MQTT_V1_CLAIM_LEASE_SECONDS', 30),
    'retry_initial_ms' => (int) env('HYDROBOX_MQTT_V1_RETRY_INITIAL_MS', 250),
    'retry_max_ms' => (int) env('HYDROBOX_MQTT_V1_RETRY_MAX_MS', 30000),
];
