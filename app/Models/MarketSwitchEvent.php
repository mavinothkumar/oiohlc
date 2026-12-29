<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MarketSwitchEvent extends Model
{
    protected $table = 'market_switch_events';

    protected $fillable = [
        'symbol',
        'trade_date',
        'switch_key',
        'category',
        'direction',
        'event_type',
        'event_time',
        'price',
        'strength_score',
        'reason',
        'snapshot_json',
    ];

    protected $casts = [
        'trade_date'    => 'date:Y-m-d',
        'price'         => 'float',
        'snapshot_json' => 'array',
    ];
}
