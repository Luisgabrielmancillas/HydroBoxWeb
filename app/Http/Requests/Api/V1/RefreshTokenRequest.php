<?php

namespace App\Http\Requests\Api\V1;

class RefreshTokenRequest extends ApiV1Request
{
    public function rules(): array
    {
        return [
            'refresh_token' => ['required', 'string', 'min:32', 'max:2048'],
        ];
    }

    protected function allowedFields(): array
    {
        return array_keys($this->rules());
    }
}
