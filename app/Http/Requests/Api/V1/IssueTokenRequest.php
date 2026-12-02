<?php

namespace App\Http\Requests\Api\V1;

class IssueTokenRequest extends ApiV1Request
{
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:1024'],
            'device_name' => ['required', 'string', 'max:100'],
        ];
    }

    protected function allowedFields(): array
    {
        return array_keys($this->rules());
    }
}
