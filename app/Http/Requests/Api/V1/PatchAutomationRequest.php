<?php

namespace App\Http\Requests\Api\V1;

class PatchAutomationRequest extends ApiV1Request
{
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:100'],
            'is_enabled' => ['sometimes', 'boolean'],
            'action' => ['sometimes', 'array:actuator_key,action_key,target_state,duration_seconds,nutrient_key,amount_ml'],
            'action.actuator_key' => ['required_with:action', 'string', 'regex:/^[a-z][a-z0-9_]{1,49}$/'],
            'action.action_key' => ['required_with:action', 'in:set_state,run_for,nutrient_dose'],
            'action.target_state' => ['sometimes', 'integer', 'in:0,1'],
            'action.duration_seconds' => ['sometimes', 'integer', 'min:1'],
            'action.nutrient_key' => ['sometimes', 'string', 'regex:/^[a-z][a-z0-9_]{1,49}$/'],
            'action.amount_ml' => ['sometimes', 'numeric', 'gt:0', 'max:9999999.999'],
            'schedule' => ['sometimes', 'array:schedule_type,once_at,time_of_day,timezone_name,iso_weekdays,misfire_grace_seconds'],
            'schedule.schedule_type' => ['required_with:schedule', 'in:once,daily,weekdays'],
            'schedule.once_at' => ['sometimes', ...$this->utcRule()],
            'schedule.time_of_day' => ['sometimes', 'date_format:H:i:s'],
            'schedule.timezone_name' => ['sometimes', 'string', 'max:64'],
            'schedule.iso_weekdays' => ['sometimes', 'array', 'min:1'],
            'schedule.iso_weekdays.*' => ['integer', 'between:1,7', 'distinct'],
            'schedule.misfire_grace_seconds' => ['required_with:schedule', 'integer', 'between:1,3600'],
        ];
    }

    protected function allowedFields(): array
    {
        return ['name', 'is_enabled', 'action', 'schedule'];
    }
}
