<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Responses\ApiV1Response;
use Illuminate\Http\Exceptions\HttpResponseException;

class IngestTelemetryRequest extends ApiV1Request
{
    private const SENSOR_KEYS = [
        'ph',
        'water_temperature',
        'orp',
        'water_level',
        'air_temperature',
        'air_humidity',
    ];

    public function rules(): array
    {
        return [
            'batch_uuid' => ['required', 'uuid'],
            'payload_version' => ['required', 'integer', 'in:1'],
            'measurements' => ['required', 'array', 'between:1,100'],
            'measurements.*' => ['required', 'array'],
            'measurements.*.event_uuid' => ['required', 'uuid', 'distinct'],
            'measurements.*.device_key' => ['required', 'string', 'regex:/^[a-z][a-z0-9_]{1,49}$/'],
            'measurements.*.source_record_key' => ['sometimes', 'nullable', 'string', 'max:100'],
            'measurements.*.captured_at' => ['required', ...$this->utcRule()],
            'measurements.*.crop_key' => ['sometimes', 'nullable', 'string', 'regex:/^[a-z][a-z0-9_]{1,49}$/'],
            'measurements.*.cycle_uuid' => ['sometimes', 'nullable', 'uuid'],
            'measurements.*.readings' => ['required', 'array', 'min:1'],
            'measurements.*.readings.*' => ['required', 'numeric'],
        ];
    }

    protected function allowedFields(): array
    {
        return ['batch_uuid', 'payload_version', 'measurements'];
    }

    protected function passedValidation(): void
    {
        parent::passedValidation();

        $measurementFields = [
            'event_uuid', 'device_key', 'source_record_key', 'captured_at',
            'crop_key', 'cycle_uuid', 'readings',
        ];
        $errors = [];

        foreach ($this->input('measurements', []) as $index => $measurement) {
            foreach (array_diff(array_keys($measurement), $measurementFields) as $field) {
                $errors["measurements.{$index}.{$field}"] = ['This field is not allowed.'];
            }
            foreach (array_diff(array_keys($measurement['readings'] ?? []), self::SENSOR_KEYS) as $field) {
                $errors["measurements.{$index}.readings.{$field}"] = ['This sensor key is not part of API v1.'];
            }
        }

        if ($errors !== []) {
            throw new HttpResponseException(ApiV1Response::problem(
                $this,
                422,
                'request.validation_failed',
                'Validation failed',
                'The telemetry batch contains fields that are not part of API v1.',
                $errors,
            ));
        }
    }
}
