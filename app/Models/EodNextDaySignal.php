<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EodNextDaySignal extends Model
{
    protected $table = 'eod_next_day_signals';

    protected $fillable = [
        'symbol',
        'signal_date',
        'dow',
        'dte',
        'expiry_date',
        'spot_open',
        'spot_high',
        'spot_low',
        'spot_close',
        'day_range_pct',
        'day_ret_pct',
        'c2c_pct',
        'pcr_0915',
        'pcr_1525',
        'pcr_chg_day',
        'oi_imbal_30m',
        'atm_imbal_30m',
        'has_oi',
        'fut_buildup_day',
        'fut_buildup_30m',
        'fut_ret_day_pct',
        'fut_oi_chg_day_pct',
        'has_fut',
        'signal_count',
        'primary_bias',
        'matched_signals',
        'next_trade_date',
        'next_open',
        'next_gap_pts',
        'next_0930_pts',
        'next_1000_pts',
        'next_o2c_pts',
        'outcome_evaluated',
    ];

    protected $casts = [
        'signal_date' => 'date',
        'expiry_date' => 'date',
        'next_trade_date' => 'date',
        'has_oi' => 'boolean',
        'has_fut' => 'boolean',
        'outcome_evaluated' => 'boolean',
        'matched_signals' => 'array',
    ];
}
