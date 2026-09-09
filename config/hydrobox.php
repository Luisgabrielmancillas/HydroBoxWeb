<?php

return [
    'core_connection' => env('HYDROBOX_CORE_CONNECTION', 'hydrobox_core'),
    'core_site_key' => env('HYDROBOX_CORE_SITE_KEY'),
    'core_device_key' => env('HYDROBOX_CORE_DEVICE_KEY', env('HYDROBOX_MQTT_V1_DEVICE_KEY')),
    'web_domain_source' => env('HYDROBOX_WEB_DOMAIN_SOURCE', 'core'),
];
