<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CprLevelAlert extends Model
{
    protected $table = 'cpr_level_alerts';

    protected $guarded = ['id'];

    protected $casts = [
        'trade_date' => 'date:Y-m-d',
        'level_price' => 'float',
        'spot_price' => 'float',
        'futures_price' => 'float',
        'distance_pts' => 'float',
        'pcr_diff_oi' => 'float',
        'obi_5' => 'float',
        'obi_10' => 'float',
        'obi_20' => 'float',
        'obi_30' => 'float',
        'net_delta' => 'integer',
        'cvd' => 'integer',
        'iceberg_count' => 'integer',
        'reload_count' => 'integer',
        'sweep_count' => 'integer',
        'spoof_count' => 'integer',
        'bull_rev_prob' => 'integer',
        'bear_rev_prob' => 'integer',
        'option_strike' => 'integer',
        'entry_option_price' => 'float',
        'confidence_score' => 'integer',
        'outcome_pnl' => 'float',
        'payload_json' => 'array',
    ];
}
