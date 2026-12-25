<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MarketStory5mSnapshot extends Model
{
    protected $table = 'market_story_5m_snapshots';

    protected $guarded = ['id'];

    protected $casts = [
        'trade_date' => 'date:Y-m-d',
        'open_price' => 'float',
        'high_price' => 'float',
        'low_price' => 'float',
        'close_price' => 'float',
        'vwap' => 'float',
        'poc' => 'float',
        'vah' => 'float',
        'val' => 'float',
        'score_5m' => 'float',
        'score_15m' => 'float',
        'score_day' => 'float',
        'active_factors_count' => 'integer',
        'bull_factors_count' => 'integer',
        'bear_factors_count' => 'integer',
        'persistence_bars' => 'integer',
        'shadow_triggered' => 'boolean',
        'fwd_30m_pts' => 'float',
        'fwd_60m_pts' => 'float',
        'fwd_eod_pts' => 'float',
        'groups_json' => 'array',
        'factors_json' => 'array',
        'prev_day_json' => 'array',
    ];
}
