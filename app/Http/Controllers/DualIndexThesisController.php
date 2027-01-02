<?php

namespace App\Http\Controllers;

use App\Services\DualIndexThesisService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class DualIndexThesisController extends Controller
{
    public function __construct(private readonly DualIndexThesisService $service)
    {
    }

    public function index(Request $request): View
    {
        $todayStr = Carbon::now('Asia/Kolkata')->toDateString();

        $availableDates = [];
        if (Schema::hasTable('market_story_5m_snapshots')) {
            $availableDates = DB::table('market_story_5m_snapshots')
                ->where('symbol', 'NIFTY')
                ->distinct()
                ->orderByDesc('trade_date')
                ->limit(40)
                ->pluck('trade_date')
                ->map(fn ($d) => substr((string) $d, 0, 10))
                ->toArray();
        }
        if (empty($availableDates)) {
            $availableDates = [$todayStr];
        }

        $selectedDate = (string) $request->input('date', $availableDates[0]);

        return view('dual-thesis.index', [
            'availableDates' => $availableDates,
            'selectedDate'   => $selectedDate,
            'todayDate'      => $todayStr,
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $date = $request->filled('date')
            ? Carbon::parse((string) $request->input('date'), 'Asia/Kolkata')->toDateString()
            : Carbon::now('Asia/Kolkata')->toDateString();
        $asOf = $request->filled('as_of') ? substr((string) $request->input('as_of'), 0, 5) : null;
        $persist = $request->boolean('persist', false);

        return response()->json([
            'ok'   => true,
            'data' => $this->service->evaluate($date, $asOf, $persist),
        ]);
    }

    public function scan(Request $request): JsonResponse
    {
        $date = $request->filled('date')
            ? Carbon::parse((string) $request->input('date'), 'Asia/Kolkata')->toDateString()
            : Carbon::now('Asia/Kolkata')->toDateString();
        $asOf = $request->filled('as_of') ? substr((string) $request->input('as_of'), 0, 5) : null;

        return response()->json([
            'ok'   => true,
            'data' => $this->service->evaluate($date, $asOf, true),
        ]);
    }

    public function backtest(Request $request): JsonResponse
    {
        $days = max(5, min(60, (int) $request->input('days', 30)));

        return response()->json([
            'ok'   => true,
            'data' => $this->service->backtest($days),
        ]);
    }
}
