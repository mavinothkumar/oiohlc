<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderFlowDynamicLevel extends Model
{
    protected $table = 'order_flow_dynamic_levels';

    protected $fillable = [
        'symbol',
        'trade_date',
        'price_zone',
        'side',
        'status',
        'score',
        'touches',
        'absorptions',
        'reloads',
        'spoof_pulls',
        'peak_resting_qty',
        'last_event_ts',
        'meta_json',
    ];

    protected $casts = [
        'trade_date'       => 'date:Y-m-d',
        'price_zone'       => 'float',
        'score'            => 'integer',
        'touches'          => 'integer',
        'absorptions'      => 'integer',
        'reloads'          => 'integer',
        'spoof_pulls'      => 'integer',
        'peak_resting_qty' => 'integer',
        'last_event_ts'    => 'datetime',
        'meta_json'        => 'array',
    ];
}
