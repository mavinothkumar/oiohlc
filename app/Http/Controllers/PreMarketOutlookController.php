<?php

namespace App\Http\Controllers;

use App\Models\PreMarketOutlook;
use App\Services\PreMarketOutlookService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class PreMarketOutlookController extends Controller
{
    public function index(Request $request, PreMarketOutlookService $service): View
    {
        $date = $request->input('date', Carbon::now('Asia/Kolkata')->toDateString());
        $outlook = PreMarketOutlook::where('outlook_date', $date)->first();

        if (!$outlook) {
            $outlook = $service->generate($date);
        }

        $recentOutlooks = PreMarketOutlook::orderByDesc('outlook_date')
            ->limit(10)
            ->get(['outlook_date', 'bias', 'bias_score', 'confidence_pct', 'volatility_regime', 'gap_points']);

        return view('pre-market-outlook.index', [
            'outlook' => $outlook,
            'selectedDate' => $date,
            'recentOutlooks' => $recentOutlooks,
        ]);
    }

    public function generate(Request $request, PreMarketOutlookService $service): JsonResponse
    {
        $date = $request->input('date', Carbon::now('Asia/Kolkata')->toDateString());
        $outlook = $service->generate($date);

        return response()->json([
            'success' => true,
            'outlook' => $outlook,
        ]);
    }
}
