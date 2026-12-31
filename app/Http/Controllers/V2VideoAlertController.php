<?php

namespace App\Http\Controllers;

use App\Models\V2VideoTestingAlert;
use App\Services\V2\V2VideoAlertEvaluator;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class V2VideoAlertController extends Controller
{
    public function __construct(protected V2VideoAlertEvaluator $evaluator) {}

    public function evaluate(Request $request): JsonResponse
    {
        $date = (string) $request->input('date', Carbon::today('Asia/Kolkata')->toDateString());
        $expiry = $request->input('expiry');
        $symbol = strtoupper((string) $request->input('symbol', 'NIFTY'));
        $asOf = $request->input('as_of');

        try {
            $res = $this->evaluator->evaluate($date, $expiry ?: null, $symbol, $asOf ?: null);
            return response()->json($res);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    public function index(Request $request): JsonResponse
    {
        $date = (string) $request->input('date', Carbon::today('Asia/Kolkata')->toDateString());
        $symbol = strtoupper((string) $request->input('symbol', 'NIFTY'));
        $videoCode = $request->input('video_code');

        if (!Schema::hasTable('v2_video_testing_alerts')) {
            return response()->json([
                'success' => true,
                'count'   => 0,
                'alerts'  => [],
            ]);
        }

        $q = V2VideoTestingAlert::where('symbol', $symbol)
            ->whereDate('trade_date', $date)
            ->orderByDesc('id');

        if ($videoCode) {
            $q->where('video_code', 'like', $videoCode . '%');
        }

        $alerts = $q->limit(150)->get();

        return response()->json([
            'success' => true,
            'count'   => $alerts->count(),
            'alerts'  => $alerts,
        ]);
    }

    public function clear(Request $request): JsonResponse
    {
        $date = $request->input('date');
        $symbol = strtoupper((string) $request->input('symbol', 'NIFTY'));

        if (!Schema::hasTable('v2_video_testing_alerts')) {
            return response()->json(['success' => true, 'deleted' => 0]);
        }

        $q = V2VideoTestingAlert::where('symbol', $symbol);
        if ($date) {
            $q->whereDate('trade_date', $date);
        }
        $deleted = $q->delete();

        return response()->json([
            'success' => true,
            'deleted' => $deleted,
        ]);
    }
}
