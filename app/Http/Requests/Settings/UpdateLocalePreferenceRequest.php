<?php

namespace App\Http\Requests\Settings;

use App\Services\UserPreferences\UserPreferenceService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateLocalePreferenceRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'locale' => [
                'required',
                'string',
                Rule::in(UserPreferenceService::LOCALES),
            ],
        ];
    }
}
