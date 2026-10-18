<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Admin overrides of config values, one JSON value per key. Read through a Support class (e.g. JobPrices). */
class AppSetting extends Model
{
    protected $fillable = ['key', 'value', 'updated_by'];

    protected function casts(): array
    {
        return ['value' => 'array'];
    }
}
