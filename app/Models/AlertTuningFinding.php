<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AlertTuningFinding extends Model
{
    protected $table = 'alert_tuning_findings';

    protected $fillable = [
        'finding_key',
        'trade_date',
        'symbol',
        'source',
        'alert_type',
        'category',
        'status',
        'severity',
        'title',
        'evidence',
        'proposed_action',
        'metrics_json',
    ];

    protected $casts = [
        'trade_date' => 'date:Y-m-d',
        'metrics_json' => 'array',
    ];
}
