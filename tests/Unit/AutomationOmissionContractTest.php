<?php

use App\Support\SyncV1\AutomationRegistration;
use App\Support\SyncV1\LocalCommandRegistration;
use App\Support\SyncV1\SyncBatch;
use App\Support\SyncV1\SyncContractException;
use App\Support\SyncV2\AutomationOmission;

function automationOmissionFixtures(): array
{
    return json_decode(file_get_contents(__DIR__.'/../../docs/sync/automation-omission/v1/golden_omissions.json'), true, flags: JSON_THROW_ON_ERROR);
}

test('omission golden hashes and winner facts match Python without mutating input', function () {
    foreach (automationOmissionFixtures()['valid'] as $case) {
        $value = $case['omission'];
        $before = $value;
        AutomationOmission::validate($value);
        AutomationRegistration::validate($case['winner_registration']);
        expect(AutomationOmission::omissionHash($value))->toBe($case['omission_hash'])
            ->and(AutomationOmission::omissionHash(array_reverse($value, true)))->toBe($case['omission_hash'])
            ->and(AutomationOmission::idempotencyKey($value['execution_uuid']))->toBe($case['idempotency_key'])
            ->and($value)->toBe($before);
    }
});

test('omission rejects every golden negative mutation without coercion', function () {
    $fixtures = automationOmissionFixtures();
    foreach ($fixtures['invalid'] as $case) {
        $value = $fixtures['valid'][$case['source']]['omission'];
        if ($case['delete'] ?? false) {
            unset($value[$case['field']]);
        } else {
            $value[$case['field']] = $case['value'];
        }
        try {
            AutomationOmission::validate($value);
            test()->fail($case['name'].' was accepted');
        } catch (SyncContractException $error) {
            expect($error->errorCode)->toBe('sync.automation_omission_invalid');
        }
    }
});

test('omission rejects non objects and self winner even with consistent command UUID', function () {
    foreach ([null, [], true, 1, 'fact'] as $value) {
        expect(fn () => AutomationOmission::validate($value))->toThrow(SyncContractException::class);
    }
    $value = automationOmissionFixtures()['valid'][0]['omission'];
    $value['winner_execution_uuid'] = $value['execution_uuid'];
    $value['winner_command_uuid'] = AutomationRegistration::commandId($value['execution_uuid']);
    expect(fn () => AutomationOmission::validate($value))->toThrow(SyncContractException::class);
});

test('editing omission provenance changes content but never its idempotency identity', function () {
    $value = automationOmissionFixtures()['valid'][0]['omission'];
    $changed = array_replace($value, ['rule_version' => 2, 'definition_hash' => str_repeat('c', 64)]);
    AutomationOmission::validate($changed);
    expect(AutomationOmission::omissionHash($value))->not->toBe(AutomationOmission::omissionHash($changed))
        ->and(AutomationOmission::idempotencyKey($value['execution_uuid']))->toBe(AutomationOmission::idempotencyKey($changed['execution_uuid']));
});

test('preparing omission contract does not relax sync v1 or manufacture a local command', function () {
    $value = automationOmissionFixtures()['valid'][0]['omission'];
    expect(fn () => LocalCommandRegistration::validate($value))->toThrow(SyncContractException::class)
        ->and(fn () => AutomationRegistration::validate($value))->toThrow(SyncContractException::class);
    $event = json_decode(file_get_contents(__DIR__.'/../../docs/sync/v1/golden_batches.json'), true, flags: JSON_THROW_ON_ERROR)['valid'][0]['batch']['events'][0];
    $event = array_replace($event, ['event_type' => AutomationOmission::EVENT_TYPE, 'aggregate_type' => 'automation_execution',
        'aggregate_key' => $value['execution_uuid'], 'payload' => $value, 'occurred_at' => $value['decided_at'],
        'correlation_uuid' => $value['winner_command_uuid'], 'causation_uuid' => null]);
    expect(fn () => SyncBatch::validateSingleEvent($event, 'edge_main'))->toThrow(SyncContractException::class);
});

test('omission schema is closed and patterns reject trailing newline', function () {
    $schema = json_decode(file_get_contents(__DIR__.'/../../docs/sync/automation-omission/v1/contract.schema.json'), true, flags: JSON_THROW_ON_ERROR)['$defs']['omission'];
    $value = automationOmissionFixtures()['valid'][0]['omission'];
    expect($schema['additionalProperties'])->toBeFalse()->and(count($schema['required']))->toBe(13);
    foreach ($schema['properties'] as $field => $shape) {
        if (isset($shape['pattern'])) {
            expect(preg_match('~'.$shape['pattern'].'~', $value[$field]))->toBe(1)
                ->and(preg_match('~'.$shape['pattern'].'~', $value[$field]."\n"))->toBe(0);
        }
    }
});
