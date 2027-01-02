<?php

namespace App\Http\Controllers;

use App\Services\BasketCDeskService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class BasketCDeskController extends Controller
{
    public function __construct(private readonly BasketCDeskService $service)
    {
    }

    public function index(Request $request): View
    {
        $todayStr = Carbon::now('Asia/Kolkata')->toDateString();
        $dateOptions = [];
        if (Schema::hasTable('trending_oi_fixed_5m')) {
            $rows = DB::table('trending_oi_fixed_5m')
                ->where('symbol', 'NIFTY')
                ->selectRaw('trade_date, MAX(is_expiry_day) as is_exp')
                ->groupBy('trade_date')
                ->orderByDesc('trade_date')
                ->get();
            foreach ($rows as $r) {
                $dateOptions[] = [
                    'date'      => substr((string) $r->trade_date, 0, 10),
                    'is_expiry' => (bool) $r->is_exp,
                ];
            }
        }
        if (empty($dateOptions)) {
            $dateOptions = [['date' => $todayStr, 'is_expiry' => false]];
        }

        // Default to the latest NON-EXPIRY trading day
        $defaultDate = $dateOptions[0]['date'];
        foreach ($dateOptions as $opt) {
            if (!$opt['is_expiry']) {
                $defaultDate = $opt['date'];
                break;
            }
        }

        $selectedDate = (string) $request->input('date', $defaultDate);
        $minDate = !empty($dateOptions) ? end($dateOptions)['date'] : $todayStr;
        $maxDate = !empty($dateOptions) ? $dateOptions[0]['date'] : $todayStr;

        return view('basket-c-desk.index', [
            'availableDates' => $dateOptions,
            'selectedDate'   => $selectedDate,
            'minDate'        => $minDate,
            'maxDate'        => $maxDate,
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $date = $request->filled('date')
            ? Carbon::parse((string) $request->input('date'), 'Asia/Kolkata')->toDateString()
            : Carbon::now('Asia/Kolkata')->toDateString();
        $asOf = $request->filled('as_of') ? substr((string) $request->input('as_of'), 0, 5) : null;
        $hedgeDist = (int) $request->input('hedge', 450);
        $targetRs = (int) $request->input('target', 10000);
        $persist = $request->boolean('persist', false);
        $beLock = $request->has('be_lock') ? $request->boolean('be_lock') : true;

        return response()->json([
            'ok'   => true,
            'data' => $this->service->evaluate($date, $asOf, $hedgeDist, $targetRs, $persist, $beLock),
        ]);
    }

    public function scan(Request $request): JsonResponse
    {
        $date = $request->filled('date')
            ? Carbon::parse((string) $request->input('date'), 'Asia/Kolkata')->toDateString()
            : Carbon::now('Asia/Kolkata')->toDateString();
        $asOf = $request->filled('as_of') ? substr((string) $request->input('as_of'), 0, 5) : null;
        $hedgeDist = (int) $request->input('hedge', 450);
        $targetRs = (int) $request->input('target', 10000);
        $beLock = $request->has('be_lock') ? $request->boolean('be_lock') : true;

        return response()->json([
            'ok'   => true,
            'data' => $this->service->evaluate($date, $asOf, $hedgeDist, $targetRs, true, $beLock),
        ]);
    }

    /**
     * Authorize an Upstox V3 WebSocket URL.
     * Tries default services.upstox.analytics_token first; falls back to analytics_token_2 if needed.
     * Never exposes raw token strings to the client.
     */
    public function wsUrl(Request $request): JsonResponse
    {
        $preferSlot = (int) $request->input('slot', 1);
        $slots = $preferSlot === 2
            ? [2 => config('services.upstox.analytics_token_2'), 1 => config('services.upstox.analytics_token')]
            : [1 => config('services.upstox.analytics_token'), 2 => config('services.upstox.analytics_token_2')];

        $lastErr = 'No analytics token configured.';
        foreach ($slots as $slot => $token) {
            if (!$token) continue;
            try {
                $resp = Http::withHeaders([
                    'Accept'        => 'application/json',
                    'Authorization' => 'Bearer ' . $token,
                ])->timeout(8)->get('https://api.upstox.com/v3/feed/market-data-feed/authorize');

                if ($resp->successful()) {
                    $payload = $resp->json();
                    $payload['token_slot'] = $slot === 2 ? 'analytics_token_2' : 'analytics_token';
                    return response()->json($payload);
                }
                $lastErr = "Slot {$slot} HTTP {$resp->status()}";
            } catch (\Throwable $e) {
                $lastErr = "Slot {$slot}: " . $e->getMessage();
            }
        }

        return response()->json(['error' => $lastErr], 502);
    }
}
