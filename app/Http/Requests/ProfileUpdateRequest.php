<?php

namespace App\Http\Requests;

use App\Support\Auth\ProfileInput;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ProfileUpdateRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(ProfileInput::normalize($this->only(ProfileInput::FIELDS)));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return ProfileInput::rules($this->user()->id) + [
            'profile_uuid' => ['required', 'uuid'],
            'account_version' => ['required', 'integer', 'between:1,4294967295'],
        ];
    }
}
