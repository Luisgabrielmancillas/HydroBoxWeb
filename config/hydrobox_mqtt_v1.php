<?php

return [
    'enabled' => (bool) env('HYDROBOX_MQTT_V1_ENABLED', false),
    'device_key' => env('HYDROBOX_MQTT_V1_DEVICE_KEY'),
    'batch_size' => (int) env('HYDROBOX_MQTT_V1_BATCH_SIZE', 100),
    'claim_lease_seconds' => (int) env('HYDROBOX_MQTT_V1_CLAIM_LEASE_SECONDS', 30),
    'retry_initial_ms' => (int) env('HYDROBOX_MQTT_V1_RETRY_INITIAL_MS', 250),
    'retry_max_ms' => (int) env('HYDROBOX_MQTT_V1_RETRY_MAX_MS', 30000),
    'host' => env('HYDROBOX_MQTT_V1_HOST'),
    'port' => (int) env('HYDROBOX_MQTT_V1_PORT', 8883),
    'client_id' => env('HYDROBOX_MQTT_V1_CLIENT_ID'),
    'ca_file' => env('HYDROBOX_MQTT_V1_CA_FILE'),
    'cert_file' => env('HYDROBOX_MQTT_V1_CERT_FILE'),
    'key_file' => env('HYDROBOX_MQTT_V1_KEY_FILE'),
    'connect_timeout_seconds' => (int) env('HYDROBOX_MQTT_V1_CONNECT_TIMEOUT_SECONDS', 5),
    'socket_timeout_seconds' => (int) env('HYDROBOX_MQTT_V1_SOCKET_TIMEOUT_SECONDS', 5),
    'publish_timeout_seconds' => (int) env('HYDROBOX_MQTT_V1_PUBLISH_TIMEOUT_SECONDS', 10),
    'keepalive_seconds' => (int) env('HYDROBOX_MQTT_V1_KEEPALIVE_SECONDS', 30),
];
