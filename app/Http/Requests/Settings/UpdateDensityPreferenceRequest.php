<?php

namespace App\Http\Requests\Settings;

use App\Services\UserPreferences\UserPreferenceService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateDensityPreferenceRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'density' => [
                'required',
                'string',
                Rule::in(UserPreferenceService::DENSITIES),
            ],
        ];
    }
}
