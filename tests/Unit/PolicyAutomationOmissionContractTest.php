<?php

use App\Support\SyncV1\SyncBatch;
use App\Support\SyncV1\SyncContractException;
use App\Support\SyncV2\AutomationOmission;
use App\Support\SyncV2\PolicyAutomationOmission;
use App\Support\SyncV2\TimedAutomationOmission;

function policyAutomationFixtures(): array
{
    return json_decode(file_get_contents(__DIR__.'/../../docs/sync/automation-policy/v1/golden_omissions.json'), true, flags: JSON_THROW_ON_ERROR);
}

test('policy omission preserves canonical original fields and shared hash', function (array $case) {
    PolicyAutomationOmission::validate($case['omission']);
    expect(SyncBatch::canonicalJson($case['omission']))->toBe($case['canonical_json'])
        ->and(PolicyAutomationOmission::omissionHash($case['omission']))->toBe($case['sha256']);
})->with(function () {
    foreach (policyAutomationFixtures()['valid'] as $case) {
        yield $case['name'] => [$case];
    }
});

test('policy omission rejects malformed or incoherent original facts', function (array $case) {
    try {
        PolicyAutomationOmission::validate($case['omission']);
        test()->fail('Malformed policy evidence was accepted.');
    } catch (SyncContractException $error) {
        expect($error->errorCode)->toBe('sync.automation_omission_invalid');
    }
})->with(function () {
    foreach (policyAutomationFixtures()['invalid'] as $case) {
        yield $case['name'] => [$case];
    }
});

test('previous logical and timed DTOs do not reinterpret policy omissions', function () {
    foreach (policyAutomationFixtures()['valid'] as $case) {
        expect(fn () => AutomationOmission::validate($case['omission']))->toThrow(SyncContractException::class)
            ->and(fn () => TimedAutomationOmission::validate($case['omission']))->toThrow(SyncContractException::class);
    }
});

test('policy schema keeps all original variants closed', function () {
    $schema = json_decode(file_get_contents(__DIR__.'/../../docs/sync/automation-policy/v1/contract.schema.json'), true, flags: JSON_THROW_ON_ERROR)['$defs'];
    expect($schema['policyOmission']['oneOf'])->toHaveCount(4);
    foreach ($schema['policyOmission']['oneOf'] as $shape) {
        $keys = array_keys($shape['properties']);
        $required = $shape['required'];
        sort($keys);
        sort($required);
        expect($shape['additionalProperties'])->toBeFalse()->and($keys)->toBe($required);
        expect($shape['properties']['proof']['additionalProperties'])->toBeFalse();
    }
});
