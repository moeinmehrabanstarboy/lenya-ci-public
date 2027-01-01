<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class PlatformBackgroundSetting extends Model
{
    protected $fillable = ['id', 'configuration', 'updated_by'];

    protected function casts(): array
    {
        return ['configuration' => 'array'];
    }
}
