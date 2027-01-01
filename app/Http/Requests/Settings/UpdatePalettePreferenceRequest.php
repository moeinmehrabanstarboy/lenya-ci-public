<?php

namespace App\Http\Requests\Settings;

use App\Services\UserPreferences\UserPreferenceService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdatePalettePreferenceRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'palette' => [
                'required',
                'string',
                Rule::in(UserPreferenceService::PALETTES),
            ],
        ];
    }
}
