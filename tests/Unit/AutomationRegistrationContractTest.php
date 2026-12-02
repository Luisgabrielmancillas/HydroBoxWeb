<?php

use App\Support\SyncV1\AutomationRegistration;
use App\Support\SyncV1\LocalCommandRegistration;
use App\Support\SyncV1\SyncContractException;
use Ramsey\Uuid\Uuid;

function automationRegistrationFixtures(): array
{
    return json_decode(file_get_contents(__DIR__.'/../../docs/sync/local-command/v2/golden_registrations.json'), true, flags: JSON_THROW_ON_ERROR);
}

test('calendar registration hashes and identity match Python without mutating the fact', function () {
    foreach (automationRegistrationFixtures()['valid'] as $case) {
        $value = $case['registration'];
        $before = $value;
        AutomationRegistration::validate($value, 'edge_main');
        expect(AutomationRegistration::intentHash($value))->toBe($case['intent_hash'])
            ->and($value)->toBe($before)
            ->and($value['command_uuid'])->not->toBe($value['actor']['execution_uuid']);
        $value['actor'] = array_reverse($value['actor'], true);
        $value['physical_session'] = array_reverse($value['physical_session'], true);
        expect(AutomationRegistration::intentHash(array_reverse($value, true)))->toBe($case['intent_hash']);
    }
});

test('calendar registration rejects all golden negative mutations without coercion', function () {
    $fixtures = automationRegistrationFixtures();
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
            AutomationRegistration::validate($value);
            test()->fail($case['name'].' was accepted');
        } catch (SyncContractException $error) {
            expect($error->errorCode)->toBe('sync.local_command_invalid');
        }
    }
});

test('calendar contract versions are isolated and device mismatch is explicit', function () {
    $value = automationRegistrationFixtures()['valid'][0]['registration'];
    expect(fn () => LocalCommandRegistration::validate($value))->toThrow(SyncContractException::class);
    $old = json_decode(file_get_contents(__DIR__.'/../../docs/sync/local-command/v1/golden_registrations.json'), true, flags: JSON_THROW_ON_ERROR)['valid'][0]['registration'];
    expect(fn () => AutomationRegistration::validate($old))->toThrow(SyncContractException::class);
    foreach ([null, [], true, 'fact', 1] as $invalid) {
        expect(fn () => AutomationRegistration::validate($invalid))->toThrow(SyncContractException::class);
    }
    try {
        AutomationRegistration::validate($value, 'another_edge');
        test()->fail('wrong device accepted');
    } catch (SyncContractException $error) {
        expect($error->errorCode)->toBe('sync.identity_mismatch');
    }
});

test('future calendar fact is invalid even with consistent occurrence and command UUIDs', function () {
    $value = automationRegistrationFixtures()['valid'][0]['registration'];
    $value['actor']['scheduled_for'] = '2026-11-03T14:30:01.000002Z';
    $value['actor']['execution_uuid'] = Uuid::uuid5(Uuid::NAMESPACE_URL,
        'hydrobox:automation-occurrence:v1:'.$value['actor']['rule_uuid'].':'.$value['actor']['scheduled_for'])->toString();
    $value['command_uuid'] = AutomationRegistration::commandId($value['actor']['execution_uuid']);
    expect(fn () => AutomationRegistration::validate($value))->toThrow(SyncContractException::class);
});

test('calendar receipt binds original fact and never accepts a physical acknowledgement', function () {
    $value = automationRegistrationFixtures()['valid'][0]['registration'];
    $receipt = ['command_uuid' => $value['command_uuid'], 'intent_hash' => AutomationRegistration::intentHash($value),
        'status' => 'registered', 'registered_at' => '2026-11-03T14:31:00.000Z'];
    foreach (['registered', 'duplicate'] as $status) {
        AutomationRegistration::validateReceipt([...$receipt, 'status' => $status], $value);
    }
    foreach ([['status', 'accepted'], ['status', 'acknowledged'], ['intent_hash', str_repeat('0', 64)],
        ['command_uuid', $value['actor']['execution_uuid']], ['registered_at', '2026-02-30T14:31:00.000Z'],
        ['extra', null]] as [$key, $replacement]) {
        expect(fn () => AutomationRegistration::validateReceipt([...$receipt, $key => $replacement], $value))->toThrow(SyncContractException::class);
    }
    foreach (['authority_change_uuid' => '44444444-4444-4444-8444-444444444444', 'target_state' => 0] as $key => $replacement) {
        expect(fn () => AutomationRegistration::validateReceipt($receipt, [...$value, $key => $replacement]))->toThrow(SyncContractException::class);
    }
});
