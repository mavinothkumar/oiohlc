<?php

namespace App\Http\Controllers;

use App\Services\MarketSwitchboardEngine;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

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
}
