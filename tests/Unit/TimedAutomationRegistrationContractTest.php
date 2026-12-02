<?php

use App\Support\SyncV1\AutomationRegistration;
use App\Support\SyncV1\LocalCommandRegistration;
use App\Support\SyncV1\SyncContractException;

function timedCalendarFixtures(): array
{
    return json_decode(file_get_contents(__DIR__.'/../../docs/sync/local-command/v3/golden_registrations.json'), true, flags: JSON_THROW_ON_ERROR);
}

test('timed calendar facts match Python hashes original receipts and immutable input', function () {
    foreach (timedCalendarFixtures()['valid'] as $case) {
        $value = $case['registration'];
        AutomationRegistration::validateTimed($value, 'edge_main');
        AutomationRegistration::validateTimedReceipt($case['receipt'], $value);
        AutomationRegistration::validateTimedReceipt([...$case['receipt'], 'status' => 'duplicate'], $value);
        expect(AutomationRegistration::timedIntentHash($value))->toBe($case['intent_hash'])
            ->and($value)->toBe($case['registration']);
    }
});

test('timed facts reject every closed negative mutation without coercion', function () {
    $fixtures = timedCalendarFixtures();
    foreach ($fixtures['invalid'] as $case) {
        $value = $fixtures['valid'][0]['registration'];
        $owner = &$value;
        foreach (array_slice($case['path'], 0, -1) as $key) {
            $owner = &$owner[$key];
        }
        $key = $case['path'][count($case['path']) - 1];
        if ($case['delete']) {
            unset($owner[$key]);
        } else {
            $owner[$key] = $case['value'];
        }
        unset($owner);
        expect(fn () => AutomationRegistration::validateTimed($value))->toThrow(SyncContractException::class);
    }
});

test('pure timed preparation does not open closed v1 or v2 and preserves occurrence identity', function () {
    $timed = timedCalendarFixtures()['valid'][0]['registration'];
    expect(fn () => AutomationRegistration::validate($timed))->toThrow(SyncContractException::class)
        ->and(fn () => LocalCommandRegistration::validate($timed))->toThrow(SyncContractException::class);
    $old = json_decode(file_get_contents(__DIR__.'/../../docs/sync/local-command/v2/golden_registrations.json'), true, flags: JSON_THROW_ON_ERROR)['valid'][0]['registration'];
    AutomationRegistration::validate($old);
    expect(fn () => AutomationRegistration::validateTimed($old))->toThrow(SyncContractException::class)
        ->and($timed['command_uuid'])->toBe($old['command_uuid'])
        ->and(AutomationRegistration::timedIntentHash($timed))->not->toBe(AutomationRegistration::intentHash($old));
});

test('timed receipt and device stay bound to the original duration', function () {
    $case = timedCalendarFixtures()['valid'][0];
    expect(fn () => AutomationRegistration::validateTimed($case['registration'], 'another_edge'))->toThrow(SyncContractException::class);
    foreach (['command_uuid' => '00000000-0000-4000-8000-000000000001', 'status' => 'accepted',
        'intent_hash' => str_repeat('0', 64), 'extra' => 1] as $key => $value) {
        $receipt = array_replace($case['receipt'], [$key => $value]);
        expect(fn () => AutomationRegistration::validateTimedReceipt($receipt, $case['registration']))->toThrow(SyncContractException::class);
    }
    $changed = array_replace($case['registration'], ['duration_ms' => 2000]);
    expect(fn () => AutomationRegistration::validateTimedReceipt($case['receipt'], $changed))->toThrow(SyncContractException::class);
});

test('timed schema requires whole logical seconds and has no state or nutrient fields', function () {
    $schema = json_decode(file_get_contents(__DIR__.'/../../docs/sync/local-command/v3/contract.schema.json'), true, flags: JSON_THROW_ON_ERROR)['$defs']['registration'];
    expect($schema['additionalProperties'])->toBeFalse()
        ->and($schema['properties']['duration_ms']['multipleOf'])->toBe(1000)
        ->and($schema['properties'])->not->toHaveKey('target_state')->not->toHaveKey('amount_ml');
});
