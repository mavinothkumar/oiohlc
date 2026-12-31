<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AlertSourceClassification extends Model
{
    protected $table = 'alert_source_classifications';

    protected $fillable = [
        'source',
        'alert_type',
        'pillar',
        'display_label',
        'verdict_override',
        'weight_multiplier',
        'invalidation_pts',
        'confirmation_pts',
        'extension_pts',
        'is_hidden_by_default',
        'is_active',
        'notes',
    ];

    protected $casts = [
        'weight_multiplier'    => 'float',
        'invalidation_pts'     => 'float',
        'confirmation_pts'     => 'float',
        'extension_pts'        => 'float',
        'is_hidden_by_default' => 'boolean',
        'is_active'            => 'boolean',
    ];
}
