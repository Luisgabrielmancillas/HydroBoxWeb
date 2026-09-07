<?php

namespace App\Http\Requests\Api\V1;

class CreateCommandRequest extends ApiV1Request
{
    public function rules(): array
    {
        return [
            'command_uuid' => ['required', 'uuid'],
            'actuator_key' => ['required', 'string', 'regex:/^[a-z][a-z0-9_]{1,49}$/'],
            'command_key' => ['required', 'in:set_state,run_for'],
            'target_state' => ['required_if:command_key,set_state', 'prohibited_unless:command_key,set_state', 'integer', 'in:0,1'],
            'duration_ms' => ['required_if:command_key,run_for', 'prohibited_unless:command_key,run_for', 'integer', 'between:1,4294967295'],
            'expires_at' => ['required', ...$this->utcRule()],
        ];
    }

    protected function allowedFields(): array
    {
        return array_keys($this->rules());
    }
}
