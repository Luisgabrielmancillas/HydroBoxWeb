<?php

namespace App\Http\Requests\Api\V1;

class SelectCropRequest extends ApiV1Request
{
    public function rules(): array
    {
        return [
            'crop_key' => ['required', 'string', 'regex:/^[a-z][a-z0-9_]{1,49}$/'],
        ];
    }

    protected function allowedFields(): array
    {
        return ['crop_key'];
    }
}
