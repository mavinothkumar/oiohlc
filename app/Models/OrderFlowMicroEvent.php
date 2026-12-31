<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderFlowMicroEvent extends Model
{
    protected $table = 'order_flow_micro_events';

    protected $fillable = [
        'symbol',
        'instrument',
        'trade_date',
        'minute_time',
        'event_ts',
        'event_ms',
        'event_type',
        'side',
        'price',
        'qty',
        'levels_cleared',
        'score',
        'price_displacement',
        'details_json',
    ];

    protected $casts = [
        'trade_date'         => 'date:Y-m-d',
        'event_ts'           => 'datetime',
        'event_ms'           => 'integer',
        'price'              => 'float',
        'qty'                => 'integer',
        'levels_cleared'     => 'integer',
        'score'              => 'integer',
        'price_displacement' => 'float',
        'details_json'       => 'array',
    ];
}
