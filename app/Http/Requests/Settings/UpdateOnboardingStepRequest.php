<?php

namespace App\Http\Requests\Settings;

use App\Services\UserPreferences\UserPreferenceService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateOnboardingStepRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'step' => [
                'required',
                'string',
                Rule::in(UserPreferenceService::ONBOARDING_STEPS),
            ],
            'state' => [
                'required',
                'string',
                Rule::in(['completed', 'skipped', 'pending']),
            ],
        ];
    }
}
