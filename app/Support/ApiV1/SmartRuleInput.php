<?php

namespace App\Support\ApiV1;

use App\Exceptions\ApiV1Exception;
use Illuminate\Support\Facades\Validator;

/** Human definition validation; the Edge snapshot keeps its existing schema. */
final class SmartRuleInput
{
    public static function rules(bool $partial = false): array
    {
        $presence = $partial ? ['sometimes', 'required'] : ['required'];
        $integer = static function (string $attribute, mixed $value, \Closure $fail): void {
            if (! is_int($value)) {
                $fail('The field must be a JSON integer.');
            }
        };
        $fields = [
            'name' => ['string', 'min:1', 'max:100'],
            'sensor_key' => ['string', 'regex:/^[a-z][a-z0-9_]{1,49}$/D'],
            'direction' => ['string', 'in:above,below'],
            'threshold' => ['string', 'regex:/^-?(?:0|[1-9][0-9]{0,7})(?:\.[0-9]{1,4})?$/D'],
            'hysteresis' => ['string', 'regex:/^(?:0|[1-9][0-9]{0,7})(?:\.[0-9]{1,4})?$/D'],
            'debounce_seconds' => [$integer, 'integer', 'between:0,3600'],
            'cooldown_seconds' => [$integer, 'integer', 'between:0,86400'],
            'freshness_seconds' => [$integer, 'integer', 'between:1,3600'],
            'priority' => [$integer, 'integer', 'between:0,100'],
            'actuator_key' => ['string', 'regex:/^[a-z][a-z0-9_]{1,49}$/D'],
            'active_state' => [$integer, 'integer', 'in:0,1'],
            'inactive_state' => [$integer, 'integer', 'in:0,1'],
        ];

        return array_map(fn (array $rules): array => [...$presence, ...$rules], $fields);
    }

    public static function decimal(string $value): string
    {
        [$integer, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        $result = $integer.'.'.str_pad($fraction, 4, '0');

        return $result === '-0.0000' ? '0.0000' : $result;
    }

    public static function normalize(array $values): array
    {
        if (isset($values['name']) && is_string($values['name'])) {
            $values['name'] = trim($values['name']);
        }
        foreach (['threshold', 'hysteresis'] as $field) {
            if (isset($values[$field])) {
                $values[$field] = self::decimal($values[$field]);
            }
        }

        return $values;
    }

    /** Called after merging a PATCH under the repository lock as well. */
    public static function definition(array $values): array
    {
        $values['name'] = is_string($values['name'] ?? null) ? trim($values['name']) : ($values['name'] ?? null);
        $validator = Validator::make($values, self::rules());
        if ($validator->fails()) {
            throw new ApiV1Exception(422, 'request.validation_failed', 'Validation failed', 'Invalid Smart Rule definition.', $validator->errors()->toArray());
        }
        if ($values['active_state'] === $values['inactive_state']) {
            throw new ApiV1Exception(422, 'request.validation_failed', 'Validation failed', 'Active and inactive states must differ.', ['inactive_state' => ['States must differ.']]);
        }

        return self::normalize($validator->validated());
    }
}
