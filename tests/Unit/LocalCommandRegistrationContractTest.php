<?php

use App\Support\SyncV1\LocalCommandRegistration;
use App\Support\SyncV1\SyncContractException;

function localCommandFixtures(): array
{
    return json_decode(file_get_contents(__DIR__.'/../../docs/sync/local-command/v1/golden_registrations.json'), true, flags: JSON_THROW_ON_ERROR);
}

test('local registration accepts both origins and agrees with the Edge canonical hashes', function () {
    foreach (localCommandFixtures()['valid'] as $case) {
        $value = $case['registration'];
        $before = $value;
        LocalCommandRegistration::validate($value, 'edge_main');
        expect(LocalCommandRegistration::intentHash($value))->toBe($case['intent_hash'])
            ->and($value)->toBe($before)
            ->and(LocalCommandRegistration::intentHash(array_reverse($value, true)))->toBe($case['intent_hash']);
        foreach (['actor', 'physical_session'] as $key) {
            $value[$key] = array_reverse($value[$key], true);
        }
        expect(LocalCommandRegistration::intentHash($value))->toBe($case['intent_hash']);
    }
});

test('local registration rejects every invalid golden mutation without coercion', function () {
    $fixtures = localCommandFixtures();
    foreach ($fixtures['invalid'] as $case) {
        $value = $fixtures['valid'][$case['source']]['registration'];
        $parts = explode('.', $case['path']);
        $last = array_pop($parts);
        $parent = &$value;
        foreach ($parts as $part) {
            $parent = &$parent[$part];
        }
        if ($case['delete'] ?? false) {
            unset($parent[$last]);
        } else {
            $parent[$last] = $case['value'];
        }
        unset($parent);
        try {
            LocalCommandRegistration::validate($value, 'edge_main');
            test()->fail($case['name'].' was accepted');
        } catch (SyncContractException $error) {
            expect($error->errorCode)->toBe('sync.local_command_invalid');
        }
    }
});

test('local registration requires a matching device and an object', function () {
    foreach ([null, [], 'registration', true, 1] as $value) {
        expect(fn () => LocalCommandRegistration::validate($value))->toThrow(SyncContractException::class);
    }
    try {
        LocalCommandRegistration::validate(localCommandFixtures()['valid'][0]['registration'], 'other_edge');
        test()->fail('Other device accepted');
    } catch (SyncContractException $error) {
        expect($error->errorCode)->toBe('sync.identity_mismatch');
    }
});

test('local JSON schema string patterns reject trailing newlines just like the validators', function () {
    $schema = json_decode(file_get_contents(__DIR__.'/../../docs/sync/local-command/v1/contract.schema.json'), true, flags: JSON_THROW_ON_ERROR);
    $defs = $schema['$defs'];
    $case = localCommandFixtures()['valid'][0];
    $value = $case['registration'];
    foreach ([[$defs['uuid'], $value['command_uuid']], [$defs['utc'], $value['admitted_at']],
        [$defs['hash'], $case['intent_hash']], [$defs['registration']['properties']['device_key'], $value['device_key']],
        [$defs['physicalSession']['properties']['boot_id'], $value['physical_session']['boot_id']],
        [$defs['ruleActor']['properties']['evidence_key'], 'telemetry:0:0']] as [$definition, $text]) {
        expect(preg_match('~'.$definition['pattern'].'~', $text))->toBe(1)
            ->and(preg_match('~'.$definition['pattern'].'~', $text."\n"))->toBe(0);
    }
});

test('local receipt binds the exact intent without accepting physical command statuses', function () {
    $registration = localCommandFixtures()['valid'][0]['registration'];
    $receipt = ['command_uuid' => $registration['command_uuid'], 'status' => 'registered',
        'intent_hash' => LocalCommandRegistration::intentHash($registration),
        'registered_at' => '2026-10-24T12:00:05.000Z'];
    foreach (['registered', 'duplicate'] as $status) {
        LocalCommandRegistration::validateReceipt([...$receipt, 'status' => $status], $registration);
    }
    foreach (['accepted', 'acknowledged', 'rejected'] as $status) {
        expect(fn () => LocalCommandRegistration::validateReceipt([...$receipt, 'status' => $status], $registration))->toThrow(SyncContractException::class);
    }
    foreach (['command_uuid' => 'bbbbbbbb-bbbb-5bbb-8bbb-bbbbbbbbbbbb', 'intent_hash' => str_repeat('0', 64),
        'registered_at' => '2026-02-30T12:00:00.000Z', 'error' => null] as $key => $value) {
        expect(fn () => LocalCommandRegistration::validateReceipt([...$receipt, $key => $value], $registration))->toThrow(SyncContractException::class);
    }
    expect(fn () => LocalCommandRegistration::validateReceipt($receipt, [...$registration, 'target_state' => 0]))->toThrow(SyncContractException::class);
});
