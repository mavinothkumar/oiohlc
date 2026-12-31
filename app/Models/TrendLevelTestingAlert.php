<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TrendLevelTestingAlert extends Model
{
    protected $table = 'trend_level_testing_alerts';

    protected $guarded = ['id'];

    protected $casts = [
        'trade_date' => 'date',
        'expiry_date' => 'date',
        'allow_execution' => 'boolean',
        'has_absorption_data' => 'boolean',
        'absorption_confirmed' => 'boolean',
        'level_price' => 'float',
        'spot_ltp' => 'float',
        'distance_pts' => 'float',
        'buffer_pts' => 'float',
        'oisq_diff_pct' => 'float',
        'pcr_diff_oi' => 'float',
        'vwap_price' => 'float',
        'entry_ce_ltp' => 'float',
        'tp_20_price' => 'float',
        'sl_20_price' => 'float',
        'tp_15_price' => 'float',
        'sl_30_price' => 'float',
        'exit_ce_ltp' => 'float',
        'pnl_pts' => 'float',
        'reasons_json' => 'array',
        'snapshot_json' => 'array',
    ];
}
