<?php

namespace App\Services\OrderFlowLab;

use App\Models\OrderFlowLabSetting;

class LabSettingsService
{
    public const DEFAULT_PATTERNS = [
        'pdh_pdl_sweep' => [
            'id'                   => 'pdh_pdl_sweep',
            'name'                 => 'PDH / PDL 50% Sweep',
            'short'                => 'PDH/PDL',
            'enabled'              => true,
            'weight'               => 18,
            'min_individual_score' => 75,
            'can_trigger_solo'     => false,
        ],
        'crt_reclaim' => [
            'id'                   => 'crt_reclaim',
            'name'                 => '1H CRT Range Reclaim',
            'short'                => '1H CRT',
            'enabled'              => true,
            'weight'               => 15,
            'min_individual_score' => 75,
            'can_trigger_solo'     => false,
        ],
        'ict_2022_model' => [
            'id'                   => 'ict_2022_model',
            'name'                 => 'ICT 2022 (Sweep+MSS+FVG)',
            'short'                => 'ICT 2022',
            'enabled'              => true,
            'weight'               => 18,
            'min_individual_score' => 75,
            'can_trigger_solo'     => true,
        ],
        'bpr_unicorn' => [
            'id'                   => 'bpr_unicorn',
            'name'                 => 'BPR / Unicorn Flip',
            'short'                => 'BPR/Uni',
            'enabled'              => true,
            'weight'               => 15,
            'min_individual_score' => 75,
            'can_trigger_solo'     => true,
        ],
        'inducement_ob' => [
            'id'                   => 'inducement_ob',
            'name'                 => 'Inducement + High-Val OB',
            'short'                => 'Ind+OB',
            'enabled'              => true,
            'weight'               => 12,
            'min_individual_score' => 75,
            'can_trigger_solo'     => false,
        ],
        'trap_vs_breakout' => [
            'id'                   => 'trap_vs_breakout',
            'name'                 => 'Breakout vs Trap (3-Check)',
            'short'                => 'Trap/BO',
            'enabled'              => true,
            'weight'               => 10,
            'min_individual_score' => 75,
            'can_trigger_solo'     => true,
        ],
        'stacked_absorption' => [
            'id'                   => 'stacked_absorption',
            'name'                 => 'LVN + TPO + Delta Abs',
            'short'                => 'Profile+Abs',
            'enabled'              => true,
            'weight'               => 12,
            'min_individual_score' => 75,
            'can_trigger_solo'     => true,
        ],
    ];

    public function getOrCreate(string $symbol = 'NIFTY'): OrderFlowLabSetting
    {
        $symbol = strtoupper(trim($symbol));
        $setting = OrderFlowLabSetting::where('symbol', $symbol)->first();

        if (! $setting) {
            $setting = OrderFlowLabSetting::create([
                'symbol'                  => $symbol,
                'bin_size_pts'            => 10,
                'tpo_period_mins'         => 30,
                'eq_chop_buffer_pts'      => 25.0,
                'min_individual_trigger'  => 75,
                'min_overall_score'       => 80,
                'min_alert_level'         => 75,
                'sound_alerts_enabled'    => true,
                'auto_refresh_sec'        => 15,
                'strict_mode'             => true,
                'min_aligned_patterns'    => 2,
                'require_vwap_alignment'   => true,
                'require_delta_alignment'  => true,
                'signal_cooldown_bars'     => 6,
                'min_stock_breadth_pct'    => 85,
                'min_option_breadth_pct'   => 75,
                'max_candle_range_pts'     => 45,
                'morning_window_only'      => true,
                'use_50pct_pullback_entry' => true,
                'pattern_configs'          => self::DEFAULT_PATTERNS,
            ]);
        } else {
            // Merge any newly added default patterns cleanly
            $current = $setting->pattern_configs ?? [];
            $merged = [];
            foreach (self::DEFAULT_PATTERNS as $key => $def) {
                $merged[$key] = array_merge($def, $current[$key] ?? []);
            }
            if ($merged !== $current) {
                $setting->pattern_configs = $merged;
                $setting->save();
            }
        }

        return $setting;
    }

    public function updateSettings(string $symbol, array $payload): OrderFlowLabSetting
    {
        $setting = $this->getOrCreate($symbol);

        $fields = [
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
        ];

        foreach ($fields as $f) {
            if (array_key_exists($f, $payload)) {
                $setting->{$f} = $payload[$f];
            }
        }

        if (isset($payload['pattern_configs']) && is_array($payload['pattern_configs'])) {
            $existing = $setting->pattern_configs ?? self::DEFAULT_PATTERNS;
            foreach (self::DEFAULT_PATTERNS as $key => $def) {
                if (isset($payload['pattern_configs'][$key]) && is_array($payload['pattern_configs'][$key])) {
                    $in = $payload['pattern_configs'][$key];
                    $existing[$key] = [
                        'id'                   => $key,
                        'name'                 => $def['name'],
                        'short'                => $def['short'],
                        'enabled'              => (bool) ($in['enabled'] ?? $def['enabled']),
                        'weight'               => max(0, min(100, (int) ($in['weight'] ?? $def['weight']))),
                        'min_individual_score' => max(30, min(100, (int) ($in['min_individual_score'] ?? $def['min_individual_score']))),
                        'can_trigger_solo'     => (bool) ($in['can_trigger_solo'] ?? $def['can_trigger_solo']),
                    ];
                }
            }
            $setting->pattern_configs = $existing;
        }

        $setting->save();

        return $setting;
    }
}
