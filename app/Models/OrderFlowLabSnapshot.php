<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderFlowLabSnapshot extends Model
{
    protected $table = 'order_flow_lab_snapshots';

    protected $fillable = [
        'trade_date',
        'bar_time',
        'symbol',
        'open',
        'high',
        'low',
        'close',
        'volume',
        'net_delta',
        'cvd',
        'overall_score',
        'bias',
        'signal_action',
        'trigger_source',
        'active_patterns_count',
        'patterns_json',
        'levels_json',
    ];

    protected $casts = [
        'trade_date'            => 'date:Y-m-d',
        'open'                  => 'float',
        'high'                  => 'float',
        'low'                   => 'float',
        'close'                 => 'float',
        'volume'                => 'integer',
        'net_delta'             => 'integer',
        'cvd'                   => 'integer',
        'overall_score'         => 'integer',
        'active_patterns_count' => 'integer',
        'patterns_json'         => 'array',
        'levels_json'           => 'array',
    ];
}
