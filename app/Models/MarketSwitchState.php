<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MarketSwitchState extends Model
{
    protected $table = 'market_switch_states';

    protected $fillable = [
        'symbol',
        'trade_date',
        'switch_key',
        'category',
        'label',
        'direction',
        'status',
        'is_major',
        'zone_low',
        'zone_high',
        'anchor_price',
        'anchor_high',
        'anchor_low',
        'stack_count',
        'peak_volume',
        'top3_volume_sum',
        'retrace_pct',
        'strength_score',
        'activated_at',
        'last_reinforced_at',
        'deactivated_at',
        'exit_reason',
        'source_hint',
        'meta_json',
    ];

    protected $casts = [
        'trade_date'      => 'date:Y-m-d',
        'is_major'        => 'boolean',
        'zone_low'        => 'float',
        'zone_high'       => 'float',
        'anchor_price'    => 'float',
        'anchor_high'     => 'float',
        'anchor_low'      => 'float',
        'peak_volume'     => 'float',
        'top3_volume_sum' => 'float',
        'retrace_pct'     => 'float',
        'meta_json'       => 'array',
    ];
}
