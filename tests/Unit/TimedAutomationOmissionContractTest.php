<?php

use App\Support\SyncV1\SyncBatch;
use App\Support\SyncV1\SyncContractException;
use App\Support\SyncV2\AutomationOmission;
use App\Support\SyncV2\TimedAutomationOmission;

function timedAutomationOmissionFixtures(): array
{
    return json_decode(file_get_contents(__DIR__.'/../../docs/sync/automation-omission/v2/golden_omissions.json'), true, flags: JSON_THROW_ON_ERROR);
}

test('timed omission golden facts and hashes match Python without mutation', function () {
    foreach (timedAutomationOmissionFixtures()['valid'] as $case) {
        $value = $case['omission'];
        $before = $value;
        TimedAutomationOmission::validate($value);
        expect(TimedAutomationOmission::omissionHash($value))->toBe($case['omission_hash'])
            ->and(TimedAutomationOmission::omissionHash(array_reverse($value, true)))->toBe($case['omission_hash'])
            ->and(TimedAutomationOmission::idempotencyKey($value['execution_uuid']))->toBe($case['idempotency_key'])
            ->and($value)->toBe($before);
    }
});

test('timed omission rejects every negative mutation without coercion', function () {
    $fixtures = timedAutomationOmissionFixtures();
    foreach ($fixtures['invalid'] as $case) {
        $value = $fixtures['valid'][$case['source']]['omission'];
        $cursor = &$value;
        foreach (array_slice($case['path'], 0, -1) as $part) {
            $cursor = &$cursor[$part];
        }
        $last = $case['path'][count($case['path']) - 1];
        if ($case['delete'] ?? false) {
            unset($cursor[$last]);
        } else {
            $cursor[$last] = $case['value'];
        }
        unset($cursor);
        try {
            TimedAutomationOmission::validate($value);
            test()->fail($case['name'].' was accepted');
        } catch (SyncContractException $error) {
            expect($error->errorCode)->toBe('sync.automation_omission_invalid');
        }
    }
});

test('timed omission rejects non objects and a self witness', function () {
    foreach ([null, [], true, 1, 'fact'] as $value) {
        expect(fn () => TimedAutomationOmission::validate($value))->toThrow(SyncContractException::class);
    }
    $value = timedAutomationOmissionFixtures()['valid'][2]['omission'];
    $value['witness']['execution_uuid'] = $value['execution_uuid'];
    $value['witness']['rule_uuid'] = $value['rule_uuid'];
    expect(fn () => TimedAutomationOmission::validate($value))->toThrow(SyncContractException::class);
});

test('timed omission content edits preserve identity but change hash', function () {
    $value = timedAutomationOmissionFixtures()['valid'][0]['omission'];
    $changed = array_replace($value, ['rule_version' => 2, 'definition_hash' => str_repeat('c', 64)]);
    expect(TimedAutomationOmission::omissionHash($value))->not->toBe(TimedAutomationOmission::omissionHash($changed))
        ->and(TimedAutomationOmission::idempotencyKey($value['execution_uuid']))->toBe(TimedAutomationOmission::idempotencyKey($changed['execution_uuid']));
});

test('v1 omission and sync remain closed for all timed omission shapes', function () {
    $event = json_decode(file_get_contents(__DIR__.'/../../docs/sync/v1/golden_batches.json'), true, flags: JSON_THROW_ON_ERROR)['valid'][0]['batch']['events'][0];
    foreach (timedAutomationOmissionFixtures()['valid'] as $case) {
        $value = $case['omission'];
        expect(fn () => AutomationOmission::validate($value))->toThrow(SyncContractException::class);
        $changed = array_replace($event, ['event_type' => AutomationOmission::EVENT_TYPE, 'payload_version' => 2,
            'aggregate_type' => 'automation_execution', 'aggregate_key' => $value['execution_uuid'],
            'occurred_at' => $value['decided_at'], 'correlation_uuid' => $value['winner_command_uuid'] ?? null,
            'causation_uuid' => null, 'payload' => $value]);
        expect(fn () => SyncBatch::validateSingleEvent($changed, $event['source_key']))->toThrow(SyncContractException::class);
    }
});

test('timed omission schema branches are closed with newline safe patterns', function () {
    $schema = json_decode(file_get_contents(__DIR__.'/../../docs/sync/automation-omission/v2/contract.schema.json'), true, flags: JSON_THROW_ON_ERROR)['$defs'];
    [$winner, $conflict, $mixedTimed, $mixedState] = $schema['omission']['oneOf'];
    expect(count($winner['required']))->toBe(13)->and(count($conflict['required']))->toBe(11)
        ->and(count($schema['witness']['required']))->toBe(6);
    foreach ([$winner, $conflict, $mixedTimed, $mixedState, $schema['witness'], $schema['stateWitness']] as $shape) {
        expect($shape['additionalProperties'])->toBeFalse();
        $keys = array_keys($shape['properties']);
        $required = $shape['required'];
        sort($keys);
        sort($required);
        expect($keys)->toBe($required);
    }
    foreach (timedAutomationOmissionFixtures()['valid'] as $case) {
        $value = $case['omission'];
        $shape = $value['reason'] === 'activation_conflict'
            ? (array_key_exists('duration_seconds', $value) ? $mixedTimed : $mixedState)
            : ($value['reason'] === 'duration_conflict' ? $conflict : $winner);
        $witness = isset($value['witness']['target_state']) ? $schema['stateWitness'] : $schema['witness'];
        foreach ([[$value, $shape['properties']], [$value['witness'] ?? [], $witness['properties']]] as [$source, $props]) {
            foreach ($props as $field => $prop) {
                if (isset($source[$field], $prop['pattern'])) {
                    expect(preg_match('~'.$prop['pattern'].'~', $source[$field]))->toBe(1)
                        ->and(preg_match('~'.$prop['pattern'].'~', $source[$field]."\n"))->toBe(0);
                }
            }
        }
    }
});
