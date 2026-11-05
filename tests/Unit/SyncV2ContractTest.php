<?php

use App\Support\SyncV1\SyncBatch as LegacyBatch;
use App\Support\SyncV1\SyncContractException;
use App\Support\SyncV2\SyncBatch;

function syncV2Fixtures(): array
{
    return json_decode(file_get_contents(__DIR__.'/../../docs/sync/v2/golden_batches.json'), true, flags: JSON_THROW_ON_ERROR)['valid'];
}

test('v2 golden batches preserve identities hashes and input across languages', function () {
    foreach (syncV2Fixtures() as $case) {
        $batch = $case['batch'];
        SyncBatch::validate($batch, 'edge_main');
        expect(LegacyBatch::canonicalHash($batch))->toBe($case['hash'])->and($batch)->toBe($case['batch']);
        $oldId = LegacyBatch::batchUuidFor('edge_main', array_column($batch['events'], 'event_uuid'));
        expect($batch['batch_uuid'])->not->toBe($oldId)
            ->and(fn () => LegacyBatch::validate($batch))->toThrow(SyncContractException::class);
        $batch['batch_uuid'] = $oldId;
        expect(fn () => SyncBatch::validate($batch))->toThrow(SyncContractException::class);
    }
});

test('v2 rejects coercion unknown versions missing fields and unknown batch keys', function () {
    $original = syncV2Fixtures()[0]['batch'];
    foreach ([1, 3, true, 2.0, '2', null] as $version) {
        $batch = array_replace($original, ['payload_version' => $version]);
        expect(fn () => SyncBatch::validate($batch))->toThrow(SyncContractException::class);
    }
    foreach (array_keys($original) as $key) {
        $batch = $original;
        unset($batch[$key]);
        expect(fn () => SyncBatch::validate($batch))->toThrow(SyncContractException::class);
    }
    expect(fn () => SyncBatch::validate([...$original, 'extra' => 1]))->toThrow(SyncContractException::class);
});

test('v2 binds every omission header to the original logical resolution', function () {
    $event = syncV2Fixtures()[0]['batch']['events'][0];
    $mutations = ['aggregate_type' => 'command', 'aggregate_key' => $event['event_uuid'],
        'occurred_at' => '2026-11-04T14:30:02.000001Z', 'correlation_uuid' => null,
        'causation_uuid' => $event['event_uuid'], 'source_key' => 'edge_other',
        'source_sequence' => true, 'payload_version' => true, 'extra' => 1,
        'payload' => null, 'event_type' => 'automation.unknown'];
    foreach ($mutations as $key => $value) {
        $changed = array_replace($event, [$key => $value]);
        expect(fn () => SyncBatch::validateSingleEvent($changed, 'edge_main'))->toThrow(SyncContractException::class);
    }
    foreach (array_keys($event) as $key) {
        $changed = $event;
        unset($changed[$key]);
        expect(fn () => SyncBatch::validateSingleEvent($changed, 'edge_main'))->toThrow(SyncContractException::class);
    }
});

test('v2 rejects duplicate out of order oversized and foreign batches', function () {
    $batch = syncV2Fixtures()[3]['batch'];
    expect(fn () => SyncBatch::validate($batch, 'edge_other'))->toThrow(SyncContractException::class);
    foreach ([[], array_fill(0, 101, $batch['events'][0]), array_reverse($batch['events']),
        [$batch['events'][0], $batch['events'][0]]] as $events) {
        $changed = array_replace($batch, ['events' => $events]);
        expect(fn () => SyncBatch::validate($changed))->toThrow(SyncContractException::class);
    }
    $batch['events'][1]['source_sequence'] = 1;
    expect(fn () => SyncBatch::validate($batch))->toThrow(SyncContractException::class);
});

test('legacy events in v2 still use their original strict validator', function () {
    $event = syncV2Fixtures()[3]['batch']['events'][0];
    LegacyBatch::validateSingleEvent($event, 'edge_main');
    SyncBatch::validateSingleEvent($event, 'edge_main');
    $event['payload']['status'] = 'invented';
    expect(fn () => LegacyBatch::validateSingleEvent($event, 'edge_main'))->toThrow(SyncContractException::class)
        ->and(fn () => SyncBatch::validateSingleEvent($event, 'edge_main'))->toThrow(SyncContractException::class);
});

test('timed v2 headers bind the resolution and do not borrow a legacy payload version', function () {
    foreach (array_slice(syncV2Fixtures(), 4) as $case) {
        $event = $case['batch']['events'][0];
        foreach (['payload_version' => 1, 'correlation_uuid' => $event['event_uuid'],
            'causation_uuid' => $event['event_uuid'], 'aggregate_type' => 'command',
            'event_type' => 'device.health_reported'] as $field => $value) {
            expect(fn () => SyncBatch::validateSingleEvent(array_replace($event, [$field => $value]), 'edge_main'))
                ->toThrow(SyncContractException::class);
        }
    }
});
