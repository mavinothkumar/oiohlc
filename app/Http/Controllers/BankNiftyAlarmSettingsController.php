<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class BankNiftyAlarmSettingsController extends Controller
{
    private const SETTINGS_FILE = 'bnf_alarm_settings.json';

    public const DEFAULTS = [
        // Thresholds
        'opt_flow_pct'      => 70,   // Option Flows (ATM ±8) buy/sell %
        'stock_weight_pct'  => 80,   // Bank Nifty 12-Stock Weightage %
        'strike_skew_pct'   => 80,   // OI Skew / Conviction %
        'confluence_min'    => 80,   // Dual DOM A+ GOLD threshold %
        // Grade & Pattern Toggles
        'enable_a_plus'     => true,
        'enable_a_grade'    => true,
        'enable_bull_abs'   => true,
        'enable_bear_abs'   => true,
        'enable_bull_trap'  => true,
        'enable_bear_trap'  => true,
        'enable_exhaustion' => true,
        'enable_opt_flow'   => true,
        'enable_stock_wt'   => true,
        'enable_oi_skew'    => true,
        // Alert Delivery
        'sound_enabled'     => true,
        'popup_enabled'     => true,
        'auto_close_sec'    => 12,
        'chime_style'       => 'chime', // chime | bell | beep
    ];

    public static function loadSettings(): array
    {
        if (Storage::disk('local')->exists(self::SETTINGS_FILE)) {
            $raw = json_decode((string) Storage::disk('local')->get(self::SETTINGS_FILE), true);
            if (is_array($raw)) {
                return array_merge(self::DEFAULTS, $raw);
            }
        }
        return self::DEFAULTS;
    }

    public function index(): View
    {
        return view('banknifty-mtf-v2.alarm-settings', [
            'settings' => self::loadSettings(),
            'defaults' => self::DEFAULTS,
        ]);
    }

    public function get(): JsonResponse
    {
        return response()->json([
            'success'  => true,
            'settings' => self::loadSettings(),
        ]);
    }

    public function save(Request $request): JsonResponse
    {
        $bool = fn (string $k) => filter_var($request->input($k, self::DEFAULTS[$k]), FILTER_VALIDATE_BOOLEAN);

        $data = [
            'opt_flow_pct'      => max(50, min(100, (int) $request->input('opt_flow_pct', 70))),
            'stock_weight_pct'  => max(50, min(100, (int) $request->input('stock_weight_pct', 80))),
            'strike_skew_pct'   => max(50, min(100, (int) $request->input('strike_skew_pct', 80))),
            'confluence_min'    => max(50, min(100, (int) $request->input('confluence_min', 80))),
            'enable_a_plus'     => $bool('enable_a_plus'),
            'enable_a_grade'    => $bool('enable_a_grade'),
            'enable_bull_abs'   => $bool('enable_bull_abs'),
            'enable_bear_abs'   => $bool('enable_bear_abs'),
            'enable_bull_trap'  => $bool('enable_bull_trap'),
            'enable_bear_trap'  => $bool('enable_bear_trap'),
            'enable_exhaustion' => $bool('enable_exhaustion'),
            'enable_opt_flow'   => $bool('enable_opt_flow'),
            'enable_stock_wt'   => $bool('enable_stock_wt'),
            'enable_oi_skew'    => $bool('enable_oi_skew'),
            'sound_enabled'     => $bool('sound_enabled'),
            'popup_enabled'     => $bool('popup_enabled'),
            'auto_close_sec'    => max(0, min(120, (int) $request->input('auto_close_sec', 12))),
            'chime_style'       => in_array($request->input('chime_style'), ['chime', 'bell', 'beep'], true)
                ? $request->input('chime_style')
                : 'chime',
        ];

        Storage::disk('local')->put(self::SETTINGS_FILE, json_encode($data, JSON_PRETTY_PRINT));

        return response()->json([
            'success'  => true,
            'message'  => 'Alarm settings saved!',
            'settings' => $data,
        ]);
    }
}
