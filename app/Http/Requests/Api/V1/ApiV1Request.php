<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Responses\ApiV1Response;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

abstract class ApiV1Request extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    abstract protected function allowedFields(): array;

    protected function passedValidation(): void
    {
        $unexpected = array_values(array_diff(array_keys($this->all()), $this->allowedFields()));

        if ($unexpected !== []) {
            $errors = [];
            foreach ($unexpected as $field) {
                $errors[$field] = ['This field is not allowed.'];
            }

            throw new HttpResponseException(ApiV1Response::problem(
                $this,
                422,
                'request.validation_failed',
                'Validation failed',
                'The request contains fields that are not part of API v1.',
                $errors,
            ));
        }
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(ApiV1Response::problem(
            $this,
            422,
            'request.validation_failed',
            'Validation failed',
            'One or more request fields are invalid.',
            $validator->errors()->toArray(),
        ));
    }

    protected function utcRule(): array
    {
        return [
            'string',
            'regex:/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?Z$/',
            'date',
        ];
    }
}
