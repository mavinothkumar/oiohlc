<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BnfV2UiSetting extends Model
{
    protected $table = 'bnf_v2_ui_settings';

    protected $fillable = [
        'page_key',
        'settings_json',
    ];

    protected $casts = [
        'settings_json' => 'array',
    ];
}
