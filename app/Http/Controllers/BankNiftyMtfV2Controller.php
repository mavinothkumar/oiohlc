<?php

namespace App\Http\Controllers;

use App\Models\BnfV2UiSetting;
use App\Services\OrderFlow\BankNiftyChartDataService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class BankNiftyMtfV2Controller extends Controller
{
    private const PAGE_KEY = 'banknifty_mtf_v2';

    public const DEFAULT_UI_SETTINGS = [
        'symbol'      => 'BANKNIFTY',
        'tf'          => '5m',
        'chart_type'  => 'split_intent',
        'fp_step'     => 0,
        'poll_ms'     => 5000,
        'show_vwap'   => true,
        'show_walls'  => true,
        'show_badges' => true,
        'sound_on'    => true,
        'date'        => null,
    ];

    public function __construct(private readonly BankNiftyChartDataService $service)
    {
    }

    private function loadSavedUiSettings(): array
    {
        if (Schema::hasTable('bnf_v2_ui_settings')) {
            $row = BnfV2UiSetting::where('page_key', self::PAGE_KEY)->first();
            if ($row && is_array($row->settings_json)) {
                return array_merge(self::DEFAULT_UI_SETTINGS, $row->settings_json);
            }
        }
        return self::DEFAULT_UI_SETTINGS;
    }

    public function index(Request $request): View
    {
        return app(NiftyMultiTimeframeMonitorV2Controller::class)->renderForSymbol($request, 'BANKNIFTY');
    }

    public function getUiSettings(): JsonResponse
    {
        return response()->json([
            'success'  => true,
            'settings' => $this->loadSavedUiSettings(),
        ]);
    }

    public function saveUiSettings(Request $request): JsonResponse
    {
        $bool = fn (string $k, bool $def) => filter_var($request->input($k, $def), FILTER_VALIDATE_BOOLEAN);

        $data = [
            'symbol'      => in_array(strtoupper((string) $request->input('symbol', 'BANKNIFTY')), ['BANKNIFTY', 'NIFTY'], true)
                ? strtoupper((string) $request->input('symbol', 'BANKNIFTY'))
                : 'BANKNIFTY',
            'tf'          => in_array((string) $request->input('tf', '5m'), ['1m', '5m', '15m'], true)
                ? (string) $request->input('tf', '5m')
                : '5m',
            'chart_type'  => in_array((string) $request->input('chart_type', 'split_intent'), ['split_intent', 'heat', 'candle', 'heikin_ashi', 'footprint'], true)
                ? (string) $request->input('chart_type', 'split_intent')
                : 'split_intent',
            'fp_step'     => in_array((int) $request->input('fp_step', 0), [0, 5, 10, 20, 50], true)
                ? (int) $request->input('fp_step', 0)
                : 0,
            'poll_ms'     => in_array((int) $request->input('poll_ms', 5000), [0, 5000, 15000, 30000, 60000], true)
                ? (int) $request->input('poll_ms', 5000)
                : 5000,
            'show_vwap'   => $bool('show_vwap', true),
            'show_walls'  => $bool('show_walls', true),
            'show_badges' => $bool('show_badges', true),
            'sound_on'    => $bool('sound_on', true),
            'date'        => $request->filled('date') ? Carbon::parse($request->input('date'))->toDateString() : null,
        ];

        BnfV2UiSetting::updateOrCreate(
            ['page_key' => self::PAGE_KEY],
            ['settings_json' => $data]
        );

        return response()->json(['success' => true, 'settings' => $data]);
    }

    public function chartData(Request $request): JsonResponse
    {
        $symbol = in_array(strtoupper((string) $request->input('symbol', 'BANKNIFTY')), ['BANKNIFTY', 'NIFTY'], true)
            ? strtoupper((string) $request->input('symbol', 'BANKNIFTY'))
            : 'BANKNIFTY';
        $date = $request->filled('date')
            ? Carbon::parse($request->input('date'))->toDateString()
            : Carbon::today('Asia/Kolkata')->toDateString();
        $tf = in_array($request->input('tf', '5m'), ['1m', '5m', '15m'], true)
            ? $request->input('tf', '5m')
            : '5m';
        $fpStep = (int) $request->input('step', 0);
        $upToTime = $request->filled('up_to') ? substr((string) $request->input('up_to'), 0, 5) : null;

        return response()->json([
            'success' => true,
            'data'    => $this->service->buildChartPayload($symbol, $date, $tf, $fpStep, $upToTime),
        ]);
    }
}
