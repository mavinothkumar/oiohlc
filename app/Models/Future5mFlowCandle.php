<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Future5mFlowCandle extends Model
{
    protected $table = 'future_5m_flow_candles';

    protected $guarded = ['id'];

    protected $casts = [
        'trade_date' => 'date:Y-m-d',
        'candle_ts' => 'integer',
        'open' => 'float',
        'high' => 'float',
        'low' => 'float',
        'close' => 'float',
        'is_price_up' => 'boolean',
        'price_span' => 'float',
        'body_size' => 'float',
        'upper_wick' => 'float',
        'lower_wick' => 'float',
        'buy_qty' => 'integer',
        'sell_qty' => 'integer',
        'buy_trades' => 'integer',
        'sell_trades' => 'integer',
        'avg_clip_qty' => 'integer',
        'total_qty' => 'integer',
        'net_delta' => 'integer',
        'running_cvd' => 'integer',
        'buy_sell_ratio' => 'float',
        'vol_rank' => 'integer',
        'pos_delta_rank' => 'integer',
        'neg_delta_rank' => 'integer',
        'is_high_vol' => 'boolean',
        'ask_block_qty' => 'integer',
        'ask_block_price' => 'float',
        'bid_block_qty' => 'integer',
        'bid_block_price' => 'float',
        'iceberg_buy' => 'integer',
        'iceberg_sell' => 'integer',
        'spoof_count' => 'integer',
        'slicing_count' => 'integer',
        'is_stealth_slicing' => 'boolean',
        'activity_width_mult' => 'float',
        'atm_strike' => 'integer',
        'pcr' => 'float',
        'oi_diff_pct' => 'float',
        'opt_up_wt' => 'float',
        'opt_down_wt' => 'float',
        'stk_up_wt' => 'float',
        'stk_down_wt' => 'float',
        'top_strikes_json' => 'array',
        'top_vol_zones_json' => 'array',
        'confluence_score' => 'integer',
        'raw_meta_json' => 'array',
    ];
}
