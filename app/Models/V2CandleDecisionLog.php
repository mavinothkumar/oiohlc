<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class V2CandleDecisionLog extends Model
{
    protected $table = 'v2_candle_decision_logs';

    protected $guarded = ['id'];

    protected $casts = [
        'trade_date' => 'date:Y-m-d',
        'spot' => 'float',
        'vwap' => 'float',
        'total_score' => 'integer',
        'conf_threshold' => 'integer',
        'meets_score' => 'boolean',
        'vwap_valid' => 'boolean',
        'vwap_dist' => 'float',
        'stock_score' => 'integer',
        'options_score' => 'integer',
        'oi_wall_score' => 'integer',
        'oi_squeeze_score' => 'integer',
        'depth_score' => 'integer',
        'stk_bull_cnt_pct' => 'float',
        'stk_bull_wt_pct' => 'float',
        'stk_bear_cnt_pct' => 'float',
        'stk_bear_wt_pct' => 'float',
        'opt_up_wt_pct' => 'float',
        'opt_down_wt_pct' => 'float',
        'oi_diff_pct' => 'float',
        'depth_ratio' => 'float',
        'matrix_json' => 'array',
    ];
}
