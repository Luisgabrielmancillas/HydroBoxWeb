<?php

use App\Support\MqttV1\MqttContractException;
use App\Support\MqttV1\MqttEnvelope;
use Carbon\CarbonImmutable;

function mqttGoldenMessages(): array
{
    return json_decode(
        file_get_contents(__DIR__.'/../../docs/mqtt/v1/golden_messages.json'),
        true,
        512,
        JSON_THROW_ON_ERROR,
    );
}

function mqttMutate(array $case, array $mutation): array
{
    foreach ($mutation as $path => $value) {
        if ($path === 'topic') {
            $case['topic'] = $value;
        } elseif (str_starts_with($path, 'payload.')) {
            data_set($case['payload']['payload'], substr($path, 8), $value);
        } else {
            $case['payload'][$path] = $value;
        }
    }

    return $case;
}

test('Web validates every MQTT v1 golden message', function () {
    $fixtures = mqttGoldenMessages();
    $now = CarbonImmutable::parse('2026-09-08T12:03:00Z');

    foreach ($fixtures['valid'] as $case) {
        MqttEnvelope::validate($case['topic'], $case['payload'], $now);
        expect(strlen(MqttEnvelope::encode($case['payload'])))->toBeLessThanOrEqual(MqttEnvelope::MAX_BYTES);
    }
});

test('Web rejects every MQTT v1 invalid golden mutation with its stable code', function () {
    $fixtures = mqttGoldenMessages();
    $valid = collect($fixtures['valid'])->keyBy('name');
    $now = CarbonImmutable::parse('2026-09-08T12:03:00Z');

    foreach ($fixtures['invalid'] as $invalid) {
        $case = mqttMutate($valid[$invalid['source']], $invalid['mutation']);
        try {
            MqttEnvelope::validate($case['topic'], $case['payload'], $now);
            test()->fail("{$invalid['name']} did not fail validation");
        } catch (MqttContractException $exception) {
            expect($exception->errorCode)->toBe($invalid['code']);
        }
    }
});

test('Web builder emits deterministic command and dosing envelopes', function () {
    $fixtures = mqttGoldenMessages();
    [$command, , $dosing] = $fixtures['valid'];

    $builtCommand = MqttEnvelope::command(
        $command['payload']['payload'] + ['expires_at' => $command['payload']['expires_at']],
        'university-lab',
        'edge-main',
    );
    $builtDosing = MqttEnvelope::dosing(
        $dosing['payload']['payload'] + ['expires_at' => $dosing['payload']['expires_at']],
        'university-lab',
        'edge-main',
    );

    expect($builtCommand)->toBe($command['payload'])
        ->and($builtDosing)->toBe($dosing['payload']);
});
