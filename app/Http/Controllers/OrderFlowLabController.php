<?php

namespace App\Http\Controllers;

use App\Models\OrderFlowLabAlert;
use App\Services\OrderFlowLab\LabSettingsService;
use App\Services\OrderFlowLab\PatternRadarEngine;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class OrderFlowLabController extends Controller
{
    public function __construct(
        protected LabSettingsService $settingsService,
        protected PatternRadarEngine $radarEngine
    ) {}

    public function index(Request $request): View
    {
        $symbol = strtoupper($request->input('symbol', 'NIFTY'));
        $workingDate = $request->input('date');

        if (! $workingDate || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $workingDate)) {
            $workingDay = Schema::hasTable('nse_working_days')
                ? (DB::table('nse_working_days')->where('current', 1)->first()
                    ?? DB::table('nse_working_days')
                        ->where('working_date', '<=', Carbon::today('Asia/Kolkata')->toDateString())
                        ->orderByDesc('working_date')
                        ->first())
                : null;
            $workingDate = $workingDay ? $workingDay->working_date : Carbon::today('Asia/Kolkata')->toDateString();
        }

        $settings = $this->settingsService->getOrCreate($symbol);

        return view('order-flow-lab.index', [
            'workingDate' => $workingDate,
            'symbol'      => $symbol,
            'settings'    => $settings,
        ]);
    }

    public function analyze(Request $request): JsonResponse
    {
        $symbol = strtoupper($request->input('symbol', 'NIFTY'));
        $date = $request->input('date', Carbon::today('Asia/Kolkata')->toDateString());
        $persist = $request->boolean('persist', true);

        $result = $this->radarEngine->analyzeDay($date, $symbol, $persist);

        return response()->json($result);
    }

    public function getSettings(Request $request): JsonResponse
    {
        $symbol = strtoupper($request->input('symbol', 'NIFTY'));

        return response()->json([
            'success'  => true,
            'settings' => $this->settingsService->getOrCreate($symbol),
        ]);
    }

    public function saveSettings(Request $request): JsonResponse
    {
        $symbol = strtoupper($request->input('symbol', 'NIFTY'));
        $setting = $this->settingsService->updateSettings($symbol, $request->all());

        return response()->json([
            'success'  => true,
            'settings' => $setting,
        ]);
    }

    public function acknowledgeAlert(int $id): JsonResponse
    {
        $alert = OrderFlowLabAlert::findOrFail($id);
        $alert->acknowledged_at = now();
        $alert->save();

        return response()->json(['success' => true, 'alert' => $alert]);
    }
}
