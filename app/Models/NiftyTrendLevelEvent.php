<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NiftyTrendLevelEvent extends Model
{
    protected $table = 'nifty_trend_level_events';

    protected $guarded = ['id'];

    protected $casts = [
        'trade_date' => 'date',
        'quote_date' => 'date',
        'expiry_date' => 'date',
        'is_expiry_day' => 'boolean',
        'is_confirmed_rejection' => 'boolean',
        'strike_hit' => 'boolean',
        'option_hit' => 'boolean',
        'has_oi_data' => 'boolean',
        'has_absorption_data' => 'boolean',
        'absorption_confirmed' => 'boolean',
        'level_price' => 'float',
        'buffer_pts' => 'float',
        'distance_pts' => 'float',
        'vwap_price' => 'float',
        'stock_adv_pct' => 'float',
        'stock_dec_pct' => 'float',
        'opt_bull_pct' => 'float',
        'opt_bear_pct' => 'float',
        'oisq_diff_pct' => 'float',
        'pcr_diff_oi' => 'float',
        'rej_mfe_15m' => 'float',
        'rej_mae_15m' => 'float',
        'rej_mfe_30m' => 'float',
        'rej_mae_30m' => 'float',
        'rej_mfe_60m' => 'float',
        'rej_mae_60m' => 'float',
        'rej_mfe_eod' => 'float',
        'rej_mae_eod' => 'float',
        'brk_mfe_30m' => 'float',
        'brk_mae_30m' => 'float',
        'brk_mfe_eod' => 'float',
        'brk_mae_eod' => 'float',
        'features_json' => 'array',
    ];
}
