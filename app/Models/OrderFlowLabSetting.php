<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderFlowLabSetting extends Model
{
    protected $table = 'order_flow_lab_settings';

    protected $fillable = [
        'symbol',
        'bin_size_pts',
        'tpo_period_mins',
        'eq_chop_buffer_pts',
        'min_individual_trigger',
        'min_overall_score',
        'min_alert_level',
        'sound_alerts_enabled',
        'auto_refresh_sec',
        'strict_mode',
        'min_aligned_patterns',
        'require_vwap_alignment',
        'require_delta_alignment',
        'signal_cooldown_bars',
        'min_stock_breadth_pct',
        'min_option_breadth_pct',
        'max_candle_range_pts',
        'morning_window_only',
        'use_50pct_pullback_entry',
        'pattern_configs',
    ];

    protected $casts = [
        'bin_size_pts'           => 'integer',
        'tpo_period_mins'        => 'integer',
        'eq_chop_buffer_pts'     => 'float',
        'min_individual_trigger' => 'integer',
        'min_overall_score'      => 'integer',
        'min_alert_level'        => 'integer',
        'sound_alerts_enabled'    => 'boolean',
        'auto_refresh_sec'        => 'integer',
        'strict_mode'             => 'boolean',
        'min_aligned_patterns'    => 'integer',
        'require_vwap_alignment'  => 'boolean',
        'require_delta_alignment'  => 'boolean',
        'signal_cooldown_bars'     => 'integer',
        'min_stock_breadth_pct'    => 'integer',
        'min_option_breadth_pct'   => 'integer',
        'max_candle_range_pts'     => 'integer',
        'morning_window_only'      => 'boolean',
        'use_50pct_pullback_entry' => 'boolean',
        'pattern_configs'          => 'array',
    ];
}
