<?php

namespace App\Http\Controllers;

use App\Services\MarketSwitchboardEngine;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class MarketSwitchboardController extends Controller
{
    /**
     * Evaluate (and optionally persist) the stateful Market Switchboard queue.
     */
    public function index(Request $request, MarketSwitchboardEngine $engine): JsonResponse
    {
        $date = $request->query('date')
            ? Carbon::parse((string) $request->query('date'), 'Asia/Kolkata')->toDateString()
            : Carbon::now('Asia/Kolkata')->toDateString();
        $symbol = strtoupper((string) $request->query('symbol', 'NIFTY'));
        $asOf = $request->query('as_of') ? substr((string) $request->query('as_of'), 0, 5) : null;
        $persist = $request->boolean('persist');
        $zoneTol = $request->has('zone_tol')
            ? max(5.0, min(50.0, (float) $request->query('zone_tol')))
            : MarketSwitchboardEngine::ZONE_TOLERANCE_PTS;

        $data = $engine->evaluate($date, $symbol, $asOf, $persist, $zoneTol);

        return response()->json([
            'ok' => true,
            'data' => $data,
        ]);
    }

    /**
     * Full-page 5m stacked column timeline view for the Switchboard.
     */
    public function timelinePage(Request $request): View
    {
        $dates = [];
        if (Schema::hasTable('order_flow_5m_candles')) {
            $dates = DB::table('order_flow_5m_candles')
                ->selectRaw('DISTINCT trade_date')
                ->orderByDesc('trade_date')
                ->limit(45)
                ->pluck('trade_date')
                ->map(fn ($d) => Carbon::parse($d)->toDateString())
                ->all();
        }
        $defaultDate = $request->query('date')
            ? Carbon::parse((string) $request->query('date'), 'Asia/Kolkata')->toDateString()
            : ($dates[0] ?? Carbon::now('Asia/Kolkata')->toDateString());

        return view('labs.switchboard-timeline', [
            'dates'       => $dates,
            'defaultDate' => $defaultDate,
        ]);
    }

    /**
     * Single-pass 5m stacked timeline JSON for /labs/switchboard-timeline.
     */
    public function timelineData(Request $request, MarketSwitchboardEngine $engine): JsonResponse
    {
        $date = $request->query('date')
            ? Carbon::parse((string) $request->query('date'), 'Asia/Kolkata')->toDateString()
            : Carbon::now('Asia/Kolkata')->toDateString();
        $symbol = strtoupper((string) $request->query('symbol', 'NIFTY'));
        $zoneTol = $request->has('zone_tol')
            ? max(5.0, min(50.0, (float) $request->query('zone_tol')))
            : MarketSwitchboardEngine::ZONE_TOLERANCE_PTS;

        $data = $engine->evaluate($date, $symbol, null, false, $zoneTol, true);

        $alerts = [];
        if (Schema::hasTable('unified_alert_logs')) {
            $alerts = \App\Models\UnifiedAlertLog::whereDate('trade_date', $date)
                ->where('source', 'SWITCHBOARD')
                ->where('symbol', $symbol)
                ->orderBy('bar_time')
                ->orderBy('id')
                ->get(['id', 'bar_time', 'alert_type', 'direction', 'badge', 'title', 'detail', 'price'])
                ->map(fn ($a) => [
                    'id'         => $a->id,
                    'bar_time'   => substr((string) ($a->bar_time ?? ''), 0, 5),
                    'alert_type' => $a->alert_type,
                    'direction'  => $a->direction,
                    'badge'      => $a->badge,
                    'title'      => $a->title,
                    'detail'     => $a->detail,
                    'price'      => $a->price !== null ? (float) $a->price : null,
                ])
                ->all();
        }

        return response()->json([
            'ok'              => true,
            'trade_date'      => $data['trade_date'],
            'symbol'          => $data['symbol'],
            'latest_spot'     => $data['latest_spot'],
            'alignment'       => $data['alignment'],
            'alignment_label' => $data['alignment_label'],
            'net_score'       => $data['net_score'],
            'narrative'       => $data['narrative'],
            'timeline'        => $data['timeline'] ?? [],
            'alerts'          => $alerts,
        ]);
    }
}
