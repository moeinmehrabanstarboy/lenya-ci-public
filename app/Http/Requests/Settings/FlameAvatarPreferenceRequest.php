<?php

namespace App\Http\Requests\Settings;

use App\Ai\Flame\FlameAvatarCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FlameAvatarPreferenceRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'flame_avatar_figure' => [
                'required',
                'string',
                Rule::in(FlameAvatarCatalog::names()),
            ],
        ];
    }
}
