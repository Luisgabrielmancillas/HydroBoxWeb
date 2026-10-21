<?php

namespace App\Http\Requests\Api\V1;

use App\Support\ApiV1\SmartRuleInput;

final class SmartRuleDefinitionRequest extends ApiV1Request
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => trim($this->input('name'))]);
        }
    }

    public function rules(): array
    {
        return SmartRuleInput::rules($this->isMethod('patch')) + ($this->isMethod('post') ? [
            'rule_uuid' => ['required', 'string', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D'],
        ] : []);
    }

    protected function allowedFields(): array
    {
        return array_keys($this->rules());
    }
}
