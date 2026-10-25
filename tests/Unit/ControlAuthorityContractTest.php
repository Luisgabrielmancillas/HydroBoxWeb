<?php

use App\Support\MqttV1\MqttContractException;
use App\Support\MqttV1\MqttEnvelope;
use App\Support\SyncV1\ControlAuthority;
use App\Support\SyncV1\SyncContractException;
use Carbon\CarbonImmutable;

function authorityContractFixtures(): array
{
    return json_decode(file_get_contents(__DIR__.'/../../docs/sync/control-authority/v1/golden_authority.json'), true, flags: JSON_THROW_ON_ERROR);
}

function mutateAuthorityFixture(array $value, array $case): array
{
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

    return $value;
}

function authorityContractNow(): CarbonImmutable
{
    return CarbonImmutable::parse(authorityContractFixtures()['now']);
}

function authorityContractTopic(): string
{
    return ControlAuthority::commandTopic('site_main', 'edge_main');
}

test('authority golden changes agree with Edge hashes without mutating inputs', function () {
    expect(ControlAuthority::LOCAL_HOLD_MS)->toBe(300_000);
    foreach (authorityContractFixtures()['valid'] as $case) {
        $value = $case['change'];
        $before = $value;
        ControlAuthority::validateChange($value);
        expect(ControlAuthority::changeHash($value))->toBe($case['change_hash'])
            ->and(ControlAuthority::changeHash(array_reverse($value, true)))->toBe($case['change_hash'])
            ->and($value)->toBe($before);
    }
});

test('authority rejects all invalid change fixtures without echoing injected secrets', function () {
    $fixtures = authorityContractFixtures();
    foreach ($fixtures['invalid_changes'] as $case) {
        try {
            ControlAuthority::validateChange(mutateAuthorityFixture($fixtures['valid'][1]['change'], $case));
            test()->fail($case['name'].' was accepted');
        } catch (SyncContractException $error) {
            expect($error->errorCode)->toBe('sync.control_authority_invalid')
                ->and($error->getMessage())->not->toContain('synthetic-not-a-credential');
        }
    }
});

test('authority rejects all invalid fenced command fixtures', function () {
    $fixtures = authorityContractFixtures();
    foreach ($fixtures['invalid_commands'] as $case) {
        try {
            ControlAuthority::validateCommand(authorityContractTopic(), mutateAuthorityFixture($fixtures['command'], $case), authorityContractNow());
            test()->fail($case['name'].' was accepted');
        } catch (SyncContractException $error) {
            expect($error->errorCode)->toBe('sync.control_authority_invalid');
        }
    }
});

test('authority integer fields do not accept floats booleans or numeric strings', function () {
    $fixtures = authorityContractFixtures();
    foreach ([true, 300000.0, '300000', null] as $value) {
        expect(fn () => ControlAuthority::validateChange([...$fixtures['valid'][1]['change'], 'hold_ms' => $value]))->toThrow(SyncContractException::class);
    }
    foreach ([false, 0.0, '0', null] as $value) {
        $command = $fixtures['command'];
        $command['payload']['target_state'] = $value;
        expect(fn () => ControlAuthority::validateCommand(authorityContractTopic(), $command, authorityContractNow()))->toThrow(SyncContractException::class);
    }
});

test('authority only accepts object shaped values', function () {
    foreach ([null, [], true, 1, 'authority'] as $value) {
        expect(fn () => ControlAuthority::validateChange($value))->toThrow(SyncContractException::class)
            ->and(fn () => ControlAuthority::validateCommand(authorityContractTopic(), $value, authorityContractNow()))->toThrow(SyncContractException::class);
    }
});

test('authority golden successors and conflicts do not mutate their heads', function () {
    $fixtures = authorityContractFixtures();
    $before = $fixtures;
    foreach ($fixtures['transitions'] as $case) {
        $current = $case['current'] === null ? null : $fixtures['valid'][$case['current']]['change'];
        $change = $fixtures['valid'][$case['change']]['change'];
        if ($case['status'] === 'conflict') {
            try {
                ControlAuthority::validateTransition($change, $current);
                test()->fail('Stale predecessor accepted');
            } catch (SyncContractException $error) {
                expect($error->errorCode)->toBe('sync.authority_conflict');
            }
        } else {
            expect(ControlAuthority::validateTransition($change, $current))->toBe($case['status']);
        }
    }
    expect($fixtures)->toBe($before);
});

test('authority scope or changed body cannot replace an existing UUID', function () {
    $changes = array_column(authorityContractFixtures()['valid'], 'change');
    foreach (['site_key' => 'other_site', 'device_key' => 'other_edge', 'actuator_key' => 'water_pump'] as $key => $value) {
        expect(fn () => ControlAuthority::validateTransition([...$changes[1], $key => $value], $changes[0]))->toThrow(SyncContractException::class);
    }
    expect(fn () => ControlAuthority::validateTransition([...$changes[1], 'occurred_at' => '2026-10-24T12:00:02.000Z'], $changes[1]))->toThrow(SyncContractException::class);
});

test('authority only expires a local head and never renews from the same command', function () {
    $changes = array_column(authorityContractFixtures()['valid'], 'change');
    expect(fn () => ControlAuthority::validateTransition([...$changes[3], 'previous_change_uuid' => $changes[0]['change_uuid']], $changes[0]))->toThrow(SyncContractException::class)
        ->and(fn () => ControlAuthority::validateTransition([...$changes[2], 'command_uuid' => $changes[1]['command_uuid']], $changes[1]))->toThrow(SyncContractException::class);
});

test('authority predecessor rather than UTC or lexical UUID decides causal order', function () {
    $changes = array_column(authorityContractFixtures()['valid'], 'change');
    expect(ControlAuthority::validateTransition([...$changes[1], 'occurred_at' => '2020-01-01T00:00:00.000Z'], $changes[0]))->toBe('registered')
        ->and(fn () => ControlAuthority::validateTransition([...$changes[1], 'occurred_at' => '2099-01-01T00:00:00.000Z'], $changes[3]))->toThrow(SyncContractException::class);
});

test('authority automatic head permits only its current matching command', function () {
    $fixtures = authorityContractFixtures();
    $command = $fixtures['command'];
    ControlAuthority::authorizeCommand(authorityContractTopic(), $command, $fixtures['valid'][3]['change'], authorityContractNow());
    expect($command)->toBe($fixtures['command']);
    foreach ([null, ...array_column(array_slice($fixtures['valid'], 0, 3), 'change')] as $current) {
        try {
            ControlAuthority::authorizeCommand(authorityContractTopic(), $command, $current, authorityContractNow());
            test()->fail('Noncurrent authority accepted');
        } catch (SyncContractException $error) {
            expect($error->errorCode)->toBe('sync.authority_conflict');
        }
    }
});

test('authority local head rejects even its own matching remote fence', function () {
    $fixtures = authorityContractFixtures();
    $local = $fixtures['valid'][1]['change'];
    $command = [...$fixtures['command'], 'authority_change_uuid' => $local['change_uuid']];
    expect(fn () => ControlAuthority::authorizeCommand(authorityContractTopic(), $command, $local, authorityContractNow()))->toThrow(SyncContractException::class);
});

test('authority pre and during hold requests stay stale after automatic return', function () {
    $fixtures = authorityContractFixtures();
    $released = $fixtures['valid'][3]['change'];
    foreach (array_slice($fixtures['valid'], 0, 3) as $case) {
        $command = [...$fixtures['command'], 'authority_change_uuid' => $case['change']['change_uuid']];
        ControlAuthority::validateCommand(authorityContractTopic(), $command, authorityContractNow());
        expect(fn () => ControlAuthority::authorizeCommand(authorityContractTopic(), $command, $released, authorityContractNow()))->toThrow(SyncContractException::class);
    }
    foreach (['site_key' => 'other_site', 'device_key' => 'other_edge', 'actuator_key' => 'water_pump'] as $key => $value) {
        expect(fn () => ControlAuthority::authorizeCommand(authorityContractTopic(), $fixtures['command'], [...$released, $key => $value], authorityContractNow()))->toThrow(SyncContractException::class);
    }
});

test('authority does not change strict MQTT v1 or accept a v2 topic downgrade', function () {
    $command = authorityContractFixtures()['command'];
    $v1 = MqttEnvelope::commandTopic('site_main', 'edge_main');
    expect(fn () => MqttEnvelope::validate($v1, $command, authorityContractNow()))->toThrow(MqttContractException::class);
    foreach ([$v1, authorityContractTopic().'/extra', str_replace('site_main', 'other_site', authorityContractTopic())] as $topic) {
        expect(fn () => ControlAuthority::validateCommand($topic, $command, authorityContractNow()))->toThrow(SyncContractException::class);
    }
});

test('authority preserves command expiry and canonical timestamp precision without date normalization', function () {
    $fixtures = authorityContractFixtures();
    try {
        ControlAuthority::validateCommand(authorityContractTopic(), [...$fixtures['command'], 'expires_at' => $fixtures['now']], authorityContractNow());
        test()->fail('Expired command accepted');
    } catch (SyncContractException $error) {
        expect($error->errorCode)->toBe('mqtt.message_expired');
    }
    foreach (['', '.123', '.123456'] as $fraction) {
        $command = $fixtures['command'];
        $command['occurred_at'] = $command['payload']['requested_at'] = '2026-10-24T12:07:00'.$fraction.'Z';
        ControlAuthority::validateCommand(authorityContractTopic(), $command, authorityContractNow());
    }
    foreach (['2026-02-30T12:07:00.000Z', '0000-01-01T12:07:00.000Z', '2026-10-24T12:07:00.1Z', '2026-10-24T12:07:00.1234567Z', "2026-10-24T12:07:00.000Z\n"] as $invalid) {
        $command = $fixtures['command'];
        $command['occurred_at'] = $command['payload']['requested_at'] = $invalid;
        expect(fn () => ControlAuthority::validateCommand(authorityContractTopic(), $command, authorityContractNow()))->toThrow(SyncContractException::class);
    }
});

test('authority receipt is original bound metadata not physical ACK or current head', function () {
    $changes = array_column(authorityContractFixtures()['valid'], 'change');
    $change = $changes[1];
    $receipt = ['change_uuid' => $change['change_uuid'], 'status' => 'registered',
        'change_hash' => ControlAuthority::changeHash($change), 'registered_at' => '2026-10-24T12:00:02.000Z'];
    foreach (['registered', 'duplicate'] as $status) {
        ControlAuthority::validateReceipt([...$receipt, 'status' => $status], $change);
    }
    foreach (['status' => 'accepted', 'change_hash' => str_repeat('0', 64), 'change_uuid' => $changes[0]['change_uuid'],
        'physical_ack' => true, 'registered_at' => '2026-02-30T12:00:00.000Z'] as $key => $value) {
        expect(fn () => ControlAuthority::validateReceipt([...$receipt, $key => $value], $change))->toThrow(SyncContractException::class);
    }
    expect(fn () => ControlAuthority::validateReceipt([...$receipt, 'status' => 'rejected'], $change))->toThrow(SyncContractException::class)
        ->and(fn () => ControlAuthority::validateReceipt($receipt, $changes[2]))->toThrow(SyncContractException::class);
});

test('authority schema objects are closed and string patterns reject trailing newlines', function () {
    $schema = json_decode(file_get_contents(__DIR__.'/../../docs/sync/control-authority/v1/contract.schema.json'), true, flags: JSON_THROW_ON_ERROR);
    $defs = $schema['$defs'];
    $fixtures = authorityContractFixtures();
    foreach (['change' => $fixtures['valid'][0]['change'], 'commandEnvelope' => $fixtures['command'], 'commandPayload' => $fixtures['command']['payload']] as $name => $example) {
        $keys = array_keys($example);
        sort($keys);
        $required = $defs[$name]['required'];
        sort($required);
        expect($defs[$name]['additionalProperties'])->toBeFalse()->and($required)->toBe($keys);
    }
    foreach (['uuid' => $fixtures['valid'][0]['change']['change_uuid'], 'key' => 'edge_main',
        'utc' => $fixtures['valid'][0]['change']['occurred_at'], 'commandUtc' => $fixtures['command']['occurred_at'],
        'hash' => $fixtures['valid'][0]['change_hash']] as $name => $text) {
        expect(preg_match('~'.$defs[$name]['pattern'].'~', $text))->toBe(1)
            ->and(preg_match('~'.$defs[$name]['pattern'].'~', $text."\n"))->toBe(0);
    }
});
