<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AlertDailyScorecard extends Model
{
    protected $table = 'alert_daily_scorecards';

    protected $fillable = [
        'trade_date',
        'symbol',
        'source',
        'alert_type',
        'direction',
        'is_combo',
        'total_count',
        'scored_count',
        'win_5m',
        'n_5m',
        'wr_5m',
        'avg_5m',
        'win_15m',
        'n_15m',
        'wr_15m',
        'avg_15m',
        'win_30m',
        'n_30m',
        'wr_30m',
        'avg_30m',
        'avg_mfe_30m',
        'avg_mae_30m',
        'hit_20p_count',
        'verdict',
        'sample_times',
    ];

    protected $casts = [
        'trade_date' => 'date:Y-m-d',
        'is_combo' => 'boolean',
        'sample_times' => 'array',
        'wr_5m' => 'float',
        'avg_5m' => 'float',
        'wr_15m' => 'float',
        'avg_15m' => 'float',
        'wr_30m' => 'float',
        'avg_30m' => 'float',
        'avg_mfe_30m' => 'float',
        'avg_mae_30m' => 'float',
    ];
}
