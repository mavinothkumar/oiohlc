<?php

namespace App\Http\Controllers;

use App\Services\PreMarketRegimeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class PreMarketRegimeController extends Controller
{
    public function show(Request $request, PreMarketRegimeService $service): JsonResponse
    {
        $date = (string) $request->query('date', Carbon::now('Asia/Kolkata')->toDateString());
        $symbol = strtoupper((string) $request->query('symbol', 'NIFTY'));
        $persist = $request->boolean('persist', true);

        return response()->json($service->build($date, $symbol, $persist));
    }
}
