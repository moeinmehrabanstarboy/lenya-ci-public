<?php

namespace App\Ai\Forms\Models;

use Illuminate\Database\Eloquent\Model;

final class AiFormDraft extends Model
{
    protected $table = 'ai_form_drafts';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'draft_data' => 'encrypted:array',
            'expires_at' => 'immutable_datetime',
        ];
    }
}
