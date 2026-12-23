<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Core Scope & Safety Guard
    |--------------------------------------------------------------------------
    | Default restricted to NIFTY only. Live-market guard prevents heavy
    | historical scans from competing with 1-minute live data collectors.
    */
    'symbol' => 'NIFTY',
    'schema_version' => 'v1',

    'live_hours_guard' => [
        'enabled' => true,
        'timezone' => 'Asia/Kolkata',
        'start' => '09:15',
        'end' => '15:45',
    ],

    /*
    |--------------------------------------------------------------------------
    | Trend Levels to Evaluate (from daily_trend table)
    |--------------------------------------------------------------------------
    | Each key maps to the column in `daily_trend`, a display label, and
    | the structural role ('res' or 'sup') used for rejection/breakout scoring.
    */
    'levels' => [
        'min_r' => ['column' => 'min_r', 'label' => 'RES Min', 'side' => 'res'],
        'max_r' => ['column' => 'max_r', 'label' => 'RES Max', 'side' => 'res'],
        'min_s' => ['column' => 'min_s', 'label' => 'SUP Min', 'side' => 'sup'],
        'max_s' => ['column' => 'max_s', 'label' => 'SUP Max', 'side' => 'sup'],
        'earth_high' => ['column' => 'earth_high', 'label' => 'E-H', 'side' => 'res'],
        'earth_low' => ['column' => 'earth_low', 'label' => 'E-L', 'side' => 'sup'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Touch Detection & Time Windows
    |--------------------------------------------------------------------------
    */
    'touch_buffer_pts' => 15.0,
    'cooldown_bars_between_touches' => 3, // 15 minutes on 5m bars

    'time_windows' => [
        'before_10' => ['label' => '09:15–10:00', 'start' => '09:15', 'end' => '09:59'],
        'before_12' => ['label' => '10:00–12:00', 'start' => '10:00', 'end' => '11:59'],
        'afternoon' => ['label' => '12:00–15:15', 'start' => '12:00', 'end' => '15:15'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Breadth Thresholds (Evaluated Separately & Combined: A/B/C/D)
    |--------------------------------------------------------------------------
    */
    'thresholds' => [
        'stock_breadth_pct' => 80.0,
        'option_breadth_pct' => 70.0,
        'option_basket_mode' => 'dynamic',
    ],

    /*
    |--------------------------------------------------------------------------
    | Forward Outcome Horizons & Fixed Risk-Reward Checks
    |--------------------------------------------------------------------------
    */
    'horizons_bars' => [
        '15m' => 3,
        '30m' => 6,
        '60m' => 12,
    ],

    'fixed_risk_pts' => 25.0,
    'rr_targets' => [
        '1_1' => 1.0,
        '1_15' => 1.5,
        '1_2' => 2.0,
    ],

    /*
    |--------------------------------------------------------------------------
    | Pluggable Factor Registry
    |--------------------------------------------------------------------------
    | Add, remove, or reorder factor classes here without changing the engine
    | or altering the database schema (extra values go into `features_json`).
    */
    'factors' => [
        'trend_regime' => \App\Services\TrendLevelLab\Factors\TrendRegimeFactor::class,
        'vwap' => \App\Services\TrendLevelLab\Factors\VwapFactor::class,
        'stock_breadth' => \App\Services\TrendLevelLab\Factors\StockBreadthFactor::class,
        'option_breadth' => \App\Services\TrendLevelLab\Factors\OptionBreadthFactor::class,
        'oi_skew' => \App\Services\TrendLevelLab\Factors\OiSkewFactor::class,
        'absorption' => \App\Services\TrendLevelLab\Factors\OrderFlowAbsorptionFactor::class,
    ],
];
