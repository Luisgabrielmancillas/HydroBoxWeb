<?php

namespace App\Http\Requests\Api\V1;

class CreateCycleRequest extends ApiV1Request
{
    public function rules(): array
    {
        return [
            'cycle_uuid' => ['required', 'uuid'],
            'crop_key' => ['required', 'string', 'regex:/^[a-z][a-z0-9_]{1,49}$/'],
            'started_at' => ['nullable', ...$this->utcRule()],
            'planned_duration_days' => ['nullable', 'integer', 'min:1'],
            'is_active' => ['required', 'boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    protected function allowedFields(): array
    {
        return array_keys($this->rules());
    }
}
