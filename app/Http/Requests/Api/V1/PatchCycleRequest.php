<?php

namespace App\Http\Requests\Api\V1;

class PatchCycleRequest extends ApiV1Request
{
    public function rules(): array
    {
        return [
            'ended_at' => ['sometimes', 'nullable', ...$this->utcRule()],
            'planned_duration_days' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'is_active' => ['sometimes', 'boolean'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }

    protected function allowedFields(): array
    {
        return array_keys($this->rules());
    }
}
