<?php

namespace App\Http\Requests\Settings;

use App\Services\UserPreferences\UserPreferenceService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateContextualHelpPreferenceRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'guide' => [
                'required',
                'string',
                Rule::in(UserPreferenceService::CONTEXTUAL_HELP_GUIDES),
            ],
            'dismissed' => ['required', 'boolean'],
        ];
    }
}
