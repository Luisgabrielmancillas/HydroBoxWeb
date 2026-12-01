<?php

function openApiV1Document(): array
{
    $json = file_get_contents(__DIR__.'/../../docs/api/openapi.json');

    return json_decode($json, true, 512, JSON_THROW_ON_ERROR);
}

function openApiV1LocalReferences(array $document): array
{
    $references = [];

    array_walk_recursive($document, function ($value, $key) use (&$references) {
        if ($key === '$ref' && is_string($value) && str_starts_with($value, '#/')) {
            $references[] = $value;
        }
    });

    return array_values(array_unique($references));
}

test('accepted OpenAPI v1 design is valid JSON with an additive versioned surface', function () {
    $document = openApiV1Document();

    expect($document['openapi'])->toBe('3.1.0')
        ->and($document['x-hydrobox-status'])->toBe('ACCEPTED_DESIGN_ONLY')
        ->and($document['info']['version'])->toBe('1.0.0-draft')
        ->and($document['paths'])->toHaveCount(43);

    foreach (array_keys($document['paths']) as $path) {
        expect($path)->toStartWith('/api/v1/');
    }

    expect($document['paths'])->not->toHaveKey('/api/login')
        ->and($document['paths'])->not->toHaveKey('/api/sensores');
});

test('human Smart Rule management is additive paused-only and separate from the Edge schema', function () {
    $document = openApiV1Document();
    $paths = $document['paths'];
    $base = '/api/v1/sites/{site_key}/smart-rules';
    expect($paths[$base]['get']['x-required-scopes'])->toBe(['automation:read'])
        ->and($paths[$base]['post']['x-required-scopes'])->toBe(['automation:write'])
        ->and($paths[$base.'/{rule_uuid}']['patch']['responses'])->toHaveKeys(['409', '412', '422'])
        ->and($paths[$base.'/{rule_uuid}']['delete']['responses'])->toHaveKeys(['204', '409', '412'])
        ->and($paths[$base.'/{rule_uuid}']['patch']['description'])->toContain('paused definitions only')
        ->and($document['components']['schemas']['HumanSmartRuleFields']['properties'])->not->toHaveKeys(['is_enabled', 'rule_uuid', 'actuator_type'])
        ->and($document['components']['schemas']['HumanSmartRuleFields']['properties']['threshold']['type'])->toBe('string')
        ->and($document['components']['schemas']['HumanSmartRulePatch']['unevaluatedProperties'])->toBeFalse()
        ->and($document['components']['schemas']['SmartRuleDefinition']['properties']['is_enabled']['const'])->toBeTrue()
        ->and($paths['/api/v1/sites/{site_key}/sync/smart-rules']['get']['security'])->toBe([['edgeBearer' => []]]);
});

test('own profile is additive scoped and versioned without privilege or secret fields in its DTO', function () {
    $document = openApiV1Document();
    $profile = $document['paths']['/api/v1/sites/{site_key}/profile'];
    expect($profile['get']['x-required-scopes'])->toBe(['profile:read'])
        ->and($profile['patch']['x-required-scopes'])->toBe(['profile:write'])
        ->and($profile['patch']['responses'])->toHaveKeys(['412', '422'])
        ->and($document['paths']['/api/v1/sites/{site_key}/profile/password']['put']['responses'])->toHaveKey('204')
        ->and($document['components']['schemas']['OwnProfile']['properties'])->not->toHaveKeys(['id', 'password', 'remember_token', 'access_token'])
        ->and($document['components']['schemas']['OwnProfilePatch']['properties'])->not->toHaveKeys(['role', 'estado', 'user_uuid'])
        ->and($document['components']['parameters']['ProfileIfMatch']['required'])->toBeTrue();
});

test('site account administration is additive and creation never journals password fingerprints', function () {
    $document = openApiV1Document();
    $path = $document['paths']['/api/v1/sites/{site_key}/users'];
    expect($path['get']['x-required-scopes'])->toBe(['user:read'])
        ->and($path['post']['x-required-scopes'])->toBe(['user:write'])
        ->and($path['post']['responses'])->toHaveKeys(['201', '409', '422'])
        ->and($path['post']['description'])->toContain('ANY resubmission', 'authentication DB', 'never validates/applies a replacement password')
        ->and($document['paths']['/api/v1/sites/{site_key}/users/{user_uuid}'])->toHaveKeys(['get', 'patch', 'delete'])
        ->and($document['components']['schemas']['ManagedAccount']['properties'])->not->toHaveKeys(['id', 'password', 'remember_token'])
        ->and($document['components']['schemas']['ManagedAccountCreate']['properties'])->not->toHaveKeys(['user_uuid', 'status_key', 'version']);
});

test('administrative account writes are versioned other-account operations without role or self-reset bypass', function () {
    $document = openApiV1Document();
    $path = $document['paths']['/api/v1/sites/{site_key}/users/{user_uuid}'];
    expect($path['patch']['x-required-scopes'])->toBe(['user:write'])
        ->and($path['patch']['responses'])->toHaveKeys(['200', '412', '422'])
        ->and($path['delete']['responses'])->toHaveKey('204')
        ->and($path['delete']['description'])->toContain('NEVER physical deletion')
        ->and($document['components']['schemas']['ManagedAccountPatch']['properties'])->not->toHaveKeys(['user_uuid', 'role_key', 'password', 'version'])
        ->and($document['paths']['/api/v1/sites/{site_key}/users/{user_uuid}/password']['put']['description'])->toContain('Self is404', 'cannot prove');
});

test('local command registration is an Edge fact endpoint with a strict shared schema', function () {
    $document = openApiV1Document();
    $operation = $document['paths']['/api/v1/sites/{site_key}/sync/local-commands']['post'];
    expect($operation['x-hydrobox-implementation'])->toBe('IMPLEMENTED')
        ->and($operation['security'])->toBe([['edgeBearer' => []]])
        ->and($operation['x-required-scopes'])->toBe(['sync:write'])
        ->and($operation['responses'])->toHaveKeys(['200', '201', '401', '403', '404', '409', '413', '422', '429', '503'])
        ->and($operation['description'])->toContain('never execute', 'never publishes MQTT', 'not a central user');
    $schemaPath = __DIR__.'/../../docs/sync/local-command/v1/contract.schema.json';
    $schema = json_decode(file_get_contents($schemaPath), true, flags: JSON_THROW_ON_ERROR);
    $requestRefs = $operation['requestBody']['content']['application/json']['schema']['oneOf'];
    expect($requestRefs)->toBe([
        ['$ref' => '../sync/local-command/v1/contract.schema.json#/$defs/registration'],
        ['$ref' => '../sync/local-command/v2/contract.schema.json#/$defs/registration'],
        ['$ref' => '../sync/local-command/v3/contract.schema.json#/$defs/registration'],
    ])->and($schema['$ref'])->toBe('#/$defs/registration');
    $calendar = json_decode(file_get_contents(__DIR__.'/../../docs/sync/local-command/v2/contract.schema.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($calendar['$defs']['registration']['additionalProperties'])->toBeFalse()
        ->and($calendar['$defs']['calendarActor']['additionalProperties'])->toBeFalse();
    foreach (['registration', 'physicalSession', 'recoveryActor', 'ruleActor', 'receipt'] as $name) {
        expect($schema['$defs'][$name]['additionalProperties'])->toBeFalse();
    }
    expect($schema['$defs']['registration']['properties']['actuator_key']['enum'])->toBe(['water_pump', 'led_lamp', 'fan'])
        ->and($schema['$defs']['receipt']['properties']['status']['enum'])->toBe(['registered', 'duplicate']);
});

test('control authority is a bounded Edge metadata endpoint with the existing closed contract', function () {
    $document = openApiV1Document();
    $operation = $document['paths']['/api/v1/sites/{site_key}/sync/control-authority']['post'];
    $schema = json_decode(file_get_contents(__DIR__.'/../../docs/sync/control-authority/v1/contract.schema.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($operation['x-hydrobox-implementation'])->toBe('IMPLEMENTED')
        ->and($operation['security'])->toBe([['edgeBearer' => []]])
        ->and($operation['x-required-scopes'])->toBe(['sync:write'])
        ->and($operation['description'])->toContain('never execute', 'duplicate decoded keys', 'exact predecessor', 'Core v9')
        ->and($operation['requestBody']['content']['application/json']['schema']['$ref'])->toBe('../sync/control-authority/v1/contract.schema.json#/$defs/change')
        ->and($document['components']['schemas']['ControlAuthorityEnvelope']['properties']['data']['$ref'])->toBe('../sync/control-authority/v1/contract.schema.json#/$defs/receipt')
        ->and($operation['responses'])->toHaveKeys(['200', '201', '401', '403', '404', '409', '413', '422', '429', '503'])
        ->and($schema['$defs']['change']['additionalProperties'])->toBeFalse()
        ->and($schema['$defs']['receipt']['additionalProperties'])->toBeFalse();
});

test('every local OpenAPI reference resolves', function () {
    $document = openApiV1Document();

    foreach (openApiV1LocalReferences($document) as $reference) {
        $target = $document;

        foreach (explode('/', substr($reference, 2)) as $segment) {
            $segment = str_replace(['~1', '~0'], ['/', '~'], $segment);
            expect($target)->toBeArray()->toHaveKey($segment);
            $target = $target[$segment];
        }
    }
});

test('every operation has a stable id and explicit responses', function () {
    $document = openApiV1Document();
    $verbs = ['get', 'post', 'put', 'patch', 'delete'];
    $operationIds = [];

    foreach ($document['paths'] as $pathItem) {
        foreach ($verbs as $verb) {
            if (! isset($pathItem[$verb])) {
                continue;
            }

            $operation = $pathItem[$verb];
            expect($operation)->toHaveKeys(['operationId', 'responses']);
            $operationIds[] = $operation['operationId'];
        }
    }

    expect($operationIds)->toHaveCount(count(array_unique($operationIds)));
});

test('only health and token issuance override user authentication', function () {
    $document = openApiV1Document();
    $anonymous = [];

    foreach ($document['paths'] as $path => $pathItem) {
        foreach (['get', 'post', 'put', 'patch', 'delete'] as $verb) {
            if (($pathItem[$verb]['security'] ?? null) === []) {
                $anonymous[] = strtoupper($verb).' '.$path;
            }
        }
    }

    sort($anonymous);

    expect($anonymous)->toBe([
        'GET /api/v1/health',
        'POST /api/v1/auth/refresh',
        'POST /api/v1/auth/token',
    ])->and($document['components']['securitySchemes'])
        ->toHaveKeys(['bearerAuth', 'edgeBearer']);
});

test('canonical logical keys and UTC network time are frozen in v1', function () {
    $schemas = openApiV1Document()['components']['schemas'];

    expect($schemas['Sensor']['properties']['sensor_key']['enum'])->toBe([
        'ph',
        'water_temperature',
        'orp',
        'water_level',
        'air_temperature',
        'air_humidity',
    ])->and($schemas['Actuator']['properties']['actuator_key']['enum'])->toBe([
        'flora_grow_pump',
        'flora_micro_pump',
        'flora_bloom_pump',
        'water_pump',
        'led_lamp',
        'fan',
    ])->and($schemas['Crop']['properties']['crop_key']['enum'])->toBe([
        'lettuce',
        'spinach',
        'chard',
        'arugula',
        'basil',
        'mustard',
    ])->and($schemas['UtcTimestamp']['pattern'])->toBe('Z$');
});

test('telemetry preserves missing versus zero and bounds each batch', function () {
    $schemas = openApiV1Document()['components']['schemas'];
    $readings = $schemas['Readings'];
    $batch = $schemas['MeasurementBatchCreate']['properties']['measurements'];

    expect($readings['minProperties'])->toBe(1)
        ->and($readings)->not->toHaveKey('required')
        ->and($readings['properties'])->toHaveKey('water_level')
        ->and($readings['description'])->toContain('zero is a real reading')
        ->and($batch['minItems'])->toBe(1)
        ->and($batch['maxItems'])->toBe(100);
});

test('telemetry snapshots allow all-missing objects without relaxing ingestion', function () {
    $schemas = openApiV1Document()['components']['schemas'];
    $snapshot = $schemas['SnapshotReadings'];
    expect($snapshot['type'])->toBe('object')
        ->and($snapshot['additionalProperties'])->toBeFalse()
        ->and($snapshot)->not->toHaveKeys(['minProperties', 'required'])
        ->and($snapshot['properties'])->toBe($schemas['Readings']['properties'])
        ->and($schemas['Measurement']['properties']['readings']['$ref'])->toBe('#/components/schemas/SnapshotReadings')
        ->and($schemas['SummaryMeasurement']['properties']['readings']['$ref'])->toBe('#/components/schemas/SnapshotReadings')
        ->and($schemas['MeasurementCreate']['properties']['readings']['$ref'])->toBe('#/components/schemas/Readings')
        ->and($schemas['Readings']['minProperties'])->toBe(1);
});

test('command creation cannot claim sent or physical acknowledgement', function () {
    $document = openApiV1Document();
    $schemas = $document['components']['schemas'];
    $response = $document['paths']['/api/v1/sites/{site_key}/commands']['post']['responses']['202'];

    expect($schemas['Command']['properties']['status_key']['enum'])->toBe([
        'pending',
        'sent',
        'acknowledged',
        'failed',
        'expired',
    ])->and($schemas['PhysicalEvidence']['required'])->toContain('reported_state')
        ->and($schemas['PhysicalEvidence']['description'])->toContain('remain separate')
        ->and($response['description'])->toContain('not sent or physical ACK');
});

test('sync is site scoped versioned bounded and returns per-event receipts', function () {
    $document = openApiV1Document();
    $schemas = $document['components']['schemas'];
    $sync = $document['paths']['/api/v1/sites/{site_key}/sync/events']['post'];

    expect($sync['security'])->toBe([['edgeBearer' => []]])
        ->and($sync['x-required-scopes'])->toBe(['sync:write'])
        ->and($sync['requestBody']['content']['application/json']['schema']['oneOf'])->toBe([
            ['$ref' => '#/components/schemas/SyncEventBatch'],
            ['$ref' => '../sync/v2/contract.schema.json'],
        ])
        ->and($schemas['SyncEventBatch']['required'])->toContain('device_key')
        ->and($schemas['SyncEventBatch']['properties']['events']['maxItems'])->toBe(100)
        ->and($schemas['SyncEvent']['oneOf'])->toHaveCount(10)
        ->and($schemas['SyncEventBase']['properties']['payload_version']['const'])->toBe(1)
        ->and($schemas['SyncEventBase']['required'])->toContain(
            'source_key',
            'source_sequence',
            'correlation_uuid',
            'causation_uuid',
        )
        ->and($schemas['SyncCommandCompletedPayload']['required'])->toContain(
            'boot_id',
            'edge_session',
            'basis',
        )
        ->and($schemas['IngestReceipt']['properties']['status']['enum'])->toBe([
            'accepted',
            'duplicate',
            'rejected',
        ])
        ->and($document['paths']['/api/v1/sites/{site_key}/sync/commands']['get']['responses']['200']['content']['application/json']['schema']['$ref'])
        ->toBe('#/components/schemas/CatchUpIntentListEnvelope')
        ->and($schemas['CatchUpIntent']['oneOf'])->toHaveCount(3)
        ->and($schemas['CatchUpIntent']['oneOf'][2]['$ref'])->toBe('../sync/control-authority/v1/contract.schema.json#/$defs/commandEnvelope');
});

test('pagination and confirmed nutrient applications match current Core semantics', function () {
    $schemas = openApiV1Document()['components']['schemas'];
    $pageMeta = $schemas['PageMeta'];
    $application = $schemas['NutrientApplication'];

    expect($pageMeta)->not->toHaveKey('allOf')
        ->and($pageMeta['additionalProperties'])->toBeFalse()
        ->and($pageMeta['required'])->toBe([
            'api_version',
            'request_id',
            'has_more',
            'next_cursor',
        ])
        ->and($application['required'])->not->toContain('command_uuid')
        ->and($application['properties'])->not->toHaveKey('command_uuid')
        ->and($application['description'])->toContain('must not fabricate');
});

test('protected operations declare scopes and Edge routes use service identity', function () {
    $document = openApiV1Document();
    $edgeOperations = [];

    foreach ($document['paths'] as $path => $pathItem) {
        foreach (['get', 'post', 'put', 'patch', 'delete'] as $verb) {
            if (! isset($pathItem[$verb])) {
                continue;
            }

            $operation = $pathItem[$verb];

            if (($operation['security'] ?? null) === []) {
                continue;
            }

            expect($operation['x-required-scopes'] ?? [])->not->toBeEmpty();

            if (($operation['security'] ?? null) === [['edgeBearer' => []]]) {
                $edgeOperations[] = strtoupper($verb).' '.$path;
            }
        }
    }

    sort($edgeOperations);

    expect($edgeOperations)->toBe([
        'GET /api/v1/sites/{site_key}/camera/demand',
        'GET /api/v1/sites/{site_key}/sync/automations',
        'GET /api/v1/sites/{site_key}/sync/commands',
        'GET /api/v1/sites/{site_key}/sync/smart-rules',
        'POST /api/v1/sites/{site_key}/sync/control-authority',
        'POST /api/v1/sites/{site_key}/sync/events',
        'POST /api/v1/sites/{site_key}/sync/local-commands',
        'POST /api/v1/sites/{site_key}/telemetry/batches',
    ]);
});

test('Smart Rule feed is Edge-only bounded and excludes dosing or executable scripts', function () {
    $document = openApiV1Document();
    $operation = $document['paths']['/api/v1/sites/{site_key}/sync/smart-rules']['get'];
    $schemas = $document['components']['schemas'];

    expect($operation['security'])->toBe([['edgeBearer' => []]])
        ->and($operation['x-required-scopes'])->toBe(['sync:read'])
        ->and($operation['responses'])->toHaveKeys(['200', '304', '403', '404', '409', '422', '503'])
        ->and($schemas['SmartRuleSnapshotEnvelope']['properties']['data']['maxItems'])->toBe(100)
        ->and($schemas['SmartRuleSnapshotMeta']['required'])->toContain('revision')
        ->and($schemas['SmartRuleDefinition']['properties']['actuator_type']['enum'])
        ->toBe(['water_pump', 'light', 'fan'])
        ->and($schemas['SmartRuleDefinition']['properties'])->not->toHaveKeys([
            'amount_ml',
            'duration_ms',
            'script',
        ]);
});

test('legacy current crop has a key based v1 transition without numeric ids', function () {
    $operation = openApiV1Document()['paths']['/api/v1/sites/{site_key}/cycles']['get'];
    $active = collect($operation['parameters'])
        ->firstWhere('name', 'active');

    expect($active)->not->toBeNull()
        ->and($active['in'])->toBe('query')
        ->and($active['schema']['type'])->toBe('boolean')
        ->and($operation['responses']['200']['description'])
        ->toContain('zero or one item');
});

test('crop selection adds one atomic administrative operation without replacing cycle CRUD', function () {
    $document = openApiV1Document();
    $operation = $document['paths']['/api/v1/sites/{site_key}/crop-selection']['post'];
    $schema = $document['components']['schemas']['CropSelection'];

    expect($operation['operationId'])->toBe('selectActiveCrop')
        ->and($operation['x-required-scopes'])->toBe(['cycle:write'])
        ->and($operation['parameters'][1]['$ref'])->toBe('#/components/parameters/IdempotencyKey')
        ->and($operation['description'])->toContain('Administrator only', 'Atomically', 'original response')
        ->and($operation['responses']['200']['content']['application/json']['schema']['$ref'])
        ->toBe('#/components/schemas/CycleEnvelope')
        ->and($schema['required'])->toBe(['crop_key'])
        ->and($schema['additionalProperties'])->toBeFalse()
        ->and($schema['properties'])->toHaveCount(1)
        ->and($document['paths']['/api/v1/sites/{site_key}/cycles'])->toHaveKeys(['get', 'post'])
        ->and($document['paths']['/api/v1/sites/{site_key}/cycles/{cycle_uuid}'])->toHaveKeys(['get', 'patch']);
});

test('calendar feed uses Edge read scope and excludes Core execution cursors and identities', function () {
    $document = openApiV1Document();
    $operation = $document['paths']['/api/v1/sites/{site_key}/sync/automations']['get'];
    $definition = $document['components']['schemas']['AutomationFeedDefinition'];
    expect($operation['security'])->toBe([['edgeBearer' => []]])
        ->and($operation['x-required-scopes'])->toBe(['sync:read'])
        ->and($definition['additionalProperties'])->toBeFalse()
        ->and($definition['properties']['is_enabled']['const'])->toBeTrue()
        ->and($definition['properties'])->not->toHaveKeys(['automation_rule_id', 'created_by_user_id', 'deleted_at', 'next_run_at']);
});
