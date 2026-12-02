<?php

namespace App\Http\Requests\Api\V1;

class CreateDosingRequest extends ApiV1Request
{
    public function rules(): array
    {
        return [
            'request_uuid' => ['required', 'uuid'],
            'nutrient_key' => ['required', 'string', 'regex:/^[a-z][a-z0-9_]{1,49}$/'],
            'amount_ml' => ['required', 'numeric', 'gt:0', 'max:9999999.999'],
            'expires_at' => ['required', ...$this->utcRule()],
        ];
    }

    protected function allowedFields(): array
    {
        return array_keys($this->rules());
    }
}
