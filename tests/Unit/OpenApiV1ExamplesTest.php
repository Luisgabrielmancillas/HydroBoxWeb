<?php

function openApiV1ExamplesDocument(): array
{
    return json_decode(
        file_get_contents(__DIR__.'/../../docs/api/openapi.json'),
        true,
        512,
        JSON_THROW_ON_ERROR,
    );
}

test('catch-up schema resolves the canonical fenced command without weakening closed v1 envelopes', function () {
    $document = openApiV1ExamplesDocument();
    $schema = $document['components']['schemas']['CatchUpIntent'];
    $fixtures = json_decode(file_get_contents(__DIR__.'/../../docs/sync/control-authority/v1/golden_authority.json'), true, flags: JSON_THROW_ON_ERROR);
    $command = $fixtures['command'];
    expect(openApiV1SchemaErrors($command, $schema, $document))->toBe([]);
    unset($command['authority_change_uuid']);
    expect(openApiV1SchemaErrors($command, $schema, $document))->not->toBeEmpty();
    $command = $fixtures['command'];
    $command['schema'] = 'hydrobox.command-request.v1';
    expect(openApiV1SchemaErrors($command, $schema, $document))->not->toBeEmpty();
});

function openApiV1ResolveSchema(array $document, array $schema): array
{
    if (! isset($schema['$ref']) || ! str_starts_with($schema['$ref'], '#/')) {
        return $schema;
    }

    $target = $document;

    foreach (explode('/', substr($schema['$ref'], 2)) as $segment) {
        $segment = str_replace(['~1', '~0'], ['/', '~'], $segment);
        $target = $target[$segment];
    }

    return $target;
}

function openApiV1MatchesType(mixed $value, string $type): bool
{
    return match ($type) {
        'array' => is_array($value) && array_is_list($value),
        'boolean' => is_bool($value),
        'integer' => is_int($value),
        'null' => $value === null,
        'number' => is_int($value) || is_float($value),
        'object' => is_array($value) && ($value === [] || ! array_is_list($value)),
        'string' => is_string($value),
        default => true,
    };
}

function openApiV1SchemaErrors(
    mixed $value,
    array $schema,
    array $document,
    string $path = '$',
): array {
    $schema = openApiV1ResolveSchema($document, $schema);

    if (isset($schema['$ref']) && str_starts_with($schema['$ref'], '../sync/control-authority/v1/contract.schema.json#')) {
        $external = json_decode(file_get_contents(__DIR__.'/../../docs/sync/control-authority/v1/contract.schema.json'), true, flags: JSON_THROW_ON_ERROR);
        $fragment = substr($schema['$ref'], strpos($schema['$ref'], '#'));

        return openApiV1SchemaErrors($value, ['$ref' => $fragment], $external, $path);
    }
    if (isset($schema['$ref'])) {
        return ["{$path} references an unsupported external schema"];
    }

    if (isset($schema['allOf'])) {
        $errors = [];
        foreach ($schema['allOf'] as $candidate) {
            $errors = array_merge(
                $errors,
                openApiV1SchemaErrors($value, $candidate, $document, $path),
            );
        }

        return $errors;
    }

    if (isset($schema['oneOf'])) {
        $evaluated = array_map(
            fn (array $candidate): array => openApiV1SchemaErrors(
                $value,
                $candidate,
                $document,
                $path,
            ),
            $schema['oneOf'],
        );
        $matches = array_filter($evaluated, fn (array $errors): bool => $errors === []);

        return count($matches) === 1
            ? []
            : ["{$path} must match exactly one schema option: ".json_encode($evaluated)];
    }

    if (array_key_exists('const', $schema) && $value !== $schema['const']) {
        return ["{$path} does not match the required constant"];
    }

    if (isset($schema['enum']) && ! in_array($value, $schema['enum'], true)) {
        return ["{$path} is not an allowed value"];
    }

    if (isset($schema['type'])) {
        $types = is_array($schema['type']) ? $schema['type'] : [$schema['type']];
        $matchesType = false;

        foreach ($types as $type) {
            if (openApiV1MatchesType($value, $type)) {
                $matchesType = true;
                break;
            }
        }

        if (! $matchesType) {
            return ["{$path} has an invalid type"];
        }
    }

    $errors = [];

    if (is_string($value)) {
        if (isset($schema['pattern']) && preg_match(
            '~'.$schema['pattern'].'~u',
            $value,
        ) !== 1) {
            $errors[] = "{$path} does not match its pattern";
        }

        if (($schema['format'] ?? null) === 'uuid'
            && preg_match(
                '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i',
                $value,
            ) !== 1) {
            $errors[] = "{$path} is not a UUID";
        }

        if (($schema['format'] ?? null) === 'date-time') {
            try {
                new DateTimeImmutable($value);
            } catch (Exception) {
                $errors[] = "{$path} is not a date-time";
            }
        }

        if (isset($schema['minLength']) && strlen($value) < $schema['minLength']) {
            $errors[] = "{$path} is shorter than allowed";
        }

        if (isset($schema['maxLength']) && strlen($value) > $schema['maxLength']) {
            $errors[] = "{$path} is longer than allowed";
        }
    }

    if (is_int($value) || is_float($value)) {
        if (isset($schema['minimum']) && $value < $schema['minimum']) {
            $errors[] = "{$path} is below its minimum";
        }

        if (isset($schema['maximum']) && $value > $schema['maximum']) {
            $errors[] = "{$path} exceeds its maximum";
        }

        if (isset($schema['exclusiveMinimum'])
            && $value <= $schema['exclusiveMinimum']) {
            $errors[] = "{$path} must exceed its minimum";
        }
    }

    if (is_array($value) && array_is_list($value)) {
        if (isset($schema['minItems']) && count($value) < $schema['minItems']) {
            $errors[] = "{$path} has too few items";
        }

        if (isset($schema['maxItems']) && count($value) > $schema['maxItems']) {
            $errors[] = "{$path} has too many items";
        }

        foreach ($value as $index => $item) {
            if (isset($schema['items'])) {
                $errors = array_merge(
                    $errors,
                    openApiV1SchemaErrors(
                        $item,
                        $schema['items'],
                        $document,
                        "{$path}[{$index}]",
                    ),
                );
            }
        }

        if (isset($schema['x-hydrobox-unique-by'])) {
            $field = $schema['x-hydrobox-unique-by'];
            $values = array_column($value, $field);

            if (count($values) !== count(array_unique($values))) {
                $errors[] = "{$path} repeats {$field}";
            }
        }
    }

    if (is_array($value) && ($value === [] || ! array_is_list($value))) {
        foreach ($schema['required'] ?? [] as $required) {
            if (! array_key_exists($required, $value)) {
                $errors[] = "{$path}.{$required} is required";
            }
        }

        $properties = $schema['properties'] ?? [];

        foreach ($value as $key => $item) {
            if (isset($properties[$key])) {
                $errors = array_merge(
                    $errors,
                    openApiV1SchemaErrors(
                        $item,
                        $properties[$key],
                        $document,
                        "{$path}.{$key}",
                    ),
                );

                continue;
            }

            if (($schema['additionalProperties'] ?? null) === false) {
                $errors[] = "{$path}.{$key} is not allowed";
            } elseif (is_array($schema['additionalProperties'] ?? null)) {
                $errors = array_merge(
                    $errors,
                    openApiV1SchemaErrors(
                        $item,
                        $schema['additionalProperties'],
                        $document,
                        "{$path}.{$key}",
                    ),
                );
            }
        }
    }

    return $errors;
}

function openApiV1Example(string $filename): array
{
    return json_decode(
        file_get_contents(__DIR__.'/../../docs/api/examples/'.$filename),
        true,
        512,
        JSON_THROW_ON_ERROR,
    );
}

test('every canonical Sync v1 golden batch conforms to the specialized OpenAPI schema', function () {
    $document = openApiV1ExamplesDocument();
    $fixtures = json_decode(
        file_get_contents(__DIR__.'/../../docs/sync/v1/golden_batches.json'),
        true,
        512,
        JSON_THROW_ON_ERROR,
    );

    foreach ($fixtures['valid'] as $case) {
        expect(openApiV1SchemaErrors(
            $case['batch'],
            $document['components']['schemas']['SyncEventBatch'],
            $document,
        ))->toBe([], $case['name']);
    }
});

test('OpenAPI describes closed pre-dispatch rejection payloads in the existing Sync batch', function () {
    $document = openApiV1ExamplesDocument();
    $fixtures = json_decode(file_get_contents(__DIR__.'/../../docs/sync/v1/golden_batches.json'), true, flags: JSON_THROW_ON_ERROR);
    foreach ($fixtures['rejections'] as $event) {
        expect(openApiV1SchemaErrors($event, $document['components']['schemas']['SyncEvent'], $document))->toBe([]);
        $event['payload']['uptime_ms'] = 0;
        expect(openApiV1SchemaErrors($event, $document['components']['schemas']['SyncEvent'], $document))->not->toBeEmpty();
    }
});

test('documented API v1 valid examples conform to their schemas', function (
    string $filename,
    string $schemaName,
) {
    $document = openApiV1ExamplesDocument();
    $errors = openApiV1SchemaErrors(
        openApiV1Example($filename),
        $document['components']['schemas'][$schemaName],
        $document,
    );

    expect($errors)->toBe([]);
})->with([
    ['valid-command-set-state.json', 'CommandCreate'],
    ['valid-telemetry-zero-and-missing.json', 'MeasurementBatchCreate'],
    ['valid-sync-event-batch.json', 'SyncEventBatch'],
    ['valid-problem.json', 'Problem'],
]);

test('documented API v1 invalid examples are rejected', function (
    string $filename,
    string $schemaName,
    string $expectedError,
) {
    $document = openApiV1ExamplesDocument();
    $errors = openApiV1SchemaErrors(
        openApiV1Example($filename),
        $document['components']['schemas'][$schemaName],
        $document,
    );

    expect($errors)->not->toBeEmpty()
        ->and(implode(' | ', $errors))->toContain($expectedError);
})->with([
    [
        'invalid-command-missing-expiry.json',
        'CommandCreate',
        'must match exactly one schema option',
    ],
    [
        'invalid-telemetry-null-reading.json',
        'MeasurementBatchCreate',
        'has an invalid type',
    ],
    [
        'invalid-sync-duplicate-event-uuid.json',
        'SyncEventBatch',
        'repeats event_uuid',
    ],
]);
