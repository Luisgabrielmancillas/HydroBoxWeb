<?php

use App\Support\SyncV1\SyncBatch;
use App\Support\SyncV1\SyncContractException;

function syncGoldenBatches(): array
{
    return json_decode(
        file_get_contents(__DIR__.'/../../docs/sync/v1/golden_batches.json'),
        true,
        512,
        JSON_THROW_ON_ERROR,
    );
}

function syncPathValue(array $value, string $path): mixed
{
    $current = $value;
    foreach (explode('.', $path) as $segment) {
        $current = $current[ctype_digit($segment) ? (int) $segment : $segment];
    }

    return $current;
}

function syncMutate(array $source, array $case): array
{
    $segments = explode('.', $case['path']);
    $last = array_pop($segments);
    $current = &$source;
    foreach ($segments as $segment) {
        $key = ctype_digit($segment) ? (int) $segment : $segment;
        $current = &$current[$key];
    }
    $lastKey = ctype_digit($last) ? (int) $last : $last;
    if ($case['delete'] ?? false) {
        unset($current[$lastKey]);
    } elseif (isset($case['copy_from'])) {
        $current[$lastKey] = syncPathValue($source, $case['copy_from']);
    } else {
        $current[$lastKey] = $case['value'];
    }
    unset($current);

    return $source;
}

test('Web validates every Sync v1 golden event type', function () {
    $fixtures = syncGoldenBatches();
    $expectedTypes = [
        'telemetry.measurement_captured', 'command.received', 'command.accepted',
        'command.completed', 'command.failed', 'actuator.state_reported',
        'dosing_request.received', 'nutrient.applied', 'device.health_reported',
    ];

    foreach ($fixtures['valid'] as $case) {
        SyncBatch::validate($case['batch'], 'edge_main');
        $eventTypes = array_column($case['batch']['events'], 'event_type');
        sort($eventTypes);
        sort($expectedTypes);
        expect($eventTypes)->toBe($expectedTypes)
            ->and(SyncBatch::encode($case['batch']))->toContain('"value":0.0')
            ->and(SyncBatch::batchUuidFor(
                $case['batch']['device_key'],
                array_column($case['batch']['events'], 'event_uuid'),
            ))->toBe($case['batch']['batch_uuid']);
    }
});

test('Web rejects every Sync v1 invalid golden mutation with its stable code', function () {
    $fixtures = syncGoldenBatches();
    $valid = collect($fixtures['valid'])->keyBy('name');

    foreach ($fixtures['invalid'] as $invalid) {
        $batch = syncMutate($valid[$invalid['source']]['batch'], $invalid);
        try {
            SyncBatch::validate($batch, 'edge_main');
            test()->fail("{$invalid['name']} did not fail validation");
        } catch (SyncContractException $exception) {
            expect($exception->errorCode)->toBe($invalid['code']);
        }
    }
});

test('Web validates pre-dispatch rejection golden cases without physical evidence', function () {
    $fixtures = syncGoldenBatches();
    foreach ($fixtures['rejections'] as $event) {
        SyncBatch::validateSingleEvent($event, 'edge_main');
    }
    foreach ($fixtures['invalid_rejections'] as $case) {
        try {
            SyncBatch::validateSingleEvent(syncMutate($fixtures['rejections'][0], $case), 'edge_main');
            test()->fail("{$case['name']} did not fail validation");
        } catch (SyncContractException $exception) {
            expect($exception->errorCode)->toBe('sync.payload_invalid');
        }
    }
});

test('Sync v1 batch identity remains stable across retries', function () {
    $batch = syncGoldenBatches()['valid'][0]['batch'];
    $eventUuids = array_column($batch['events'], 'event_uuid');

    expect(SyncBatch::batchUuidFor($batch['device_key'], $eventUuids))
        ->toBe(SyncBatch::batchUuidFor($batch['device_key'], $eventUuids))
        ->toBe($batch['batch_uuid']);
});
