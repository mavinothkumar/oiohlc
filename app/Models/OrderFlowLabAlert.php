<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderFlowLabAlert extends Model
{
    protected $table = 'order_flow_lab_alerts';

    protected $fillable = [
        'trade_date',
        'alert_time',
        'symbol',
        'alert_type',
        'pattern_id',
        'direction',
        'score',
        'price',
        'sl_price',
        't1_price',
        't2_price',
        'title',
        'details_json',
        'acknowledged_at',
    ];

    protected $casts = [
        'trade_date'      => 'date:Y-m-d',
        'score'           => 'integer',
        'price'           => 'float',
        'sl_price'        => 'float',
        't1_price'        => 'float',
        't2_price'        => 'float',
        'details_json'    => 'array',
        'acknowledged_at' => 'datetime',
    ];
}
