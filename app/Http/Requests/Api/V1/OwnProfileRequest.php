<?php

namespace App\Http\Requests\Api\V1;

use App\Support\Auth\ProfileInput;

final class OwnProfileRequest extends ApiV1Request
{
    protected function prepareForValidation(): void
    {
        if ($this->isMethod('patch')) {
            $this->merge(ProfileInput::normalize($this->only(ProfileInput::FIELDS)));
        }
    }

    public function rules(): array
    {
        return $this->isMethod('patch') ? ProfileInput::rules($this->user()->id) : [
            'current_password' => ['required', 'string'],
            'password' => ProfileInput::newPasswordRules(),
            'password_confirmation' => ['required', 'string'],
        ];
    }

    protected function allowedFields(): array
    {
        return array_keys($this->rules());
    }
}
