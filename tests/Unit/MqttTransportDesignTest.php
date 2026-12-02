<?php

function mqttDesignDocument(string $relativePath): string
{
    $contents = file_get_contents(__DIR__.'/../../'.$relativePath);

    expect($contents)->not->toBeFalse();

    return $contents;
}

test('WB-007 records accepted contract while deployment remains gated', function () {
    $audit = mqttDesignDocument('docs/WB_007_MQTT_AUDIT.md');
    $design = mqttDesignDocument('docs/WB_007_MQTT_DESIGN.md');

    expect($audit)
        ->toContain('AUDIT COMPLETE / DESIGN PENDING ACCEPTANCE')
        ->toContain('no se desplegó infraestructura')
        ->and($design)
        ->toContain('ACCEPTED / IMPLEMENTATION IN PROGRESS')
        ->toContain('ni autoriza broker, credenciales o deployment');
});

test('WB-007 separates MQTT intents from durable HTTPS evidence', function () {
    $design = mqttDesignDocument('docs/WB_007_MQTT_DESIGN.md');

    expect($design)
        ->toContain('hydrobox/v1/sites/{site_key}/devices/{device_key}')
        ->toContain('`.../commands`')
        ->toContain('`.../dosing-requests`')
        ->toContain('Edge→servidor usa el batch HTTPS/cursor de HD-012')
        ->toContain('PUBACK solo produce `sent`/transport accepted')
        ->toContain('reported state');
});

test('WB-007 requires idempotency expiry TLS and least privilege ACL', function () {
    $design = mqttDesignDocument('docs/WB_007_MQTT_DESIGN.md');

    expect($design)
        ->toContain('retries reutilizan topic, bytes y `message_id`')
        ->toContain('mismo UUID + mismo payload')
        ->toContain('puerto 8883')
        ->toContain('CA y hostname verificados')
        ->toContain('revocable única ligada')
        ->toContain('No hay wildcard global para Edge');
});

test('WB-007 covers negative and recovery scenarios without fake ACK', function () {
    $design = mqttDesignDocument('docs/WB_007_MQTT_DESIGN.md');

    expect($design)
        ->toContain('duplicate, reorder, expiry')
        ->toContain('credencial revocada')
        ->toContain('broker caído')
        ->toContain('después de publish y antes de commit produce duplicate seguro')
        ->toContain('no se reporta deployment ni validación física');
});
