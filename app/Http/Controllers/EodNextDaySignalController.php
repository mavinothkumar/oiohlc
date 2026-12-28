<?php

namespace App\Http\Controllers;

use App\Models\EodNextDaySignal;
use App\Services\EodNextDaySignalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class EodNextDaySignalController extends Controller
{
    public function index(Request $request)
    {
        $symbol = strtoupper((string) $request->query('symbol', 'NIFTY'));
        $filterCode = $request->query('code', '');
        $filterBias = $request->query('bias', '');

        $latest = EodNextDaySignal::where('symbol', $symbol)
            ->orderByDesc('signal_date')
            ->first();

        $query = EodNextDaySignal::where('symbol', $symbol)
            ->where('signal_count', '>', 0)
            ->orderByDesc('signal_date');

        if ($filterBias && in_array($filterBias, ['LONG', 'SHORT', 'WATCH_GAP', 'MIXED'], true)) {
            $query->where('primary_bias', $filterBias);
        }

        $allSignalDays = $query->get();

        if ($filterCode) {
            $allSignalDays = $allSignalDays->filter(function ($row) use ($filterCode) {
                $sigs = $row->matched_signals ?? [];
                foreach ($sigs as $s) {
                    if (($s['code'] ?? '') === $filterCode) {
                        return true;
                    }
                }
                return false;
            })->values();
        }

        $rules = EodNextDaySignalService::ruleCatalog();

        // Compute live/backfilled win rate summary per rule from DB
        $ruleStats = [];
        $fullHistory = EodNextDaySignal::where('symbol', $symbol)
            ->where('signal_count', '>', 0)
            ->where('outcome_evaluated', true)
            ->get();

        foreach ($rules as $code => $meta) {
            $hits = 0;
            $total = 0;
            $sumPts = 0.0;
            foreach ($fullHistory as $row) {
                $matched = collect($row->matched_signals ?? [])->firstWhere('code', $code);
                if (!$matched) {
                    continue;
                }
                if ($code === 'S7') {
                    // Only count S7 when next-day gap actually exceeded +0.2%
                    if (!$row->spot_close || !$row->next_gap_pts) continue;
                    $gapPct = ((float) $row->next_gap_pts / (float) $row->spot_close) * 100;
                    if ($gapPct <= 0.2) continue;
                }
                $pts = match ($meta['exit_time']) {
                    '09:30' => (float) ($row->next_0930_pts ?? 0),
                    '10:00' => (float) ($row->next_1000_pts ?? 0),
                    default => (float) ($row->next_o2c_pts ?? 0),
                };
                $dirSign = str_contains($meta['direction'], 'SHORT') ? -1.0 : 1.0;
                $tradePts = $pts * $dirSign;
                $total++;
                $sumPts += $tradePts;
                if ($tradePts > 0) {
                    $hits++;
                }
            }
            $ruleStats[$code] = [
                'n' => $total,
                'hits' => $hits,
                'wr' => $total > 0 ? round($hits / $total * 100, 1) : $meta['spot_wr'],
                'avg_pts' => $total > 0 ? round($sumPts / $total, 1) : $meta['avg_pts'],
            ];
        }

        return view('eod-signals.index', [
            'symbol' => $symbol,
            'latest' => $latest,
            'signals' => $allSignalDays->take(120),
            'totalSignalDays' => $allSignalDays->count(),
            'rules' => $rules,
            'ruleStats' => $ruleStats,
            'filterCode' => $filterCode,
            'filterBias' => $filterBias,
        ]);
    }

    public function run(Request $request, EodNextDaySignalService $service): JsonResponse
    {
        $date = $request->input('date') ?: Carbon::now('Asia/Kolkata')->toDateString();
        $symbol = strtoupper((string) $request->input('symbol', 'NIFTY'));

        $rec = $service->scanDate($date, $symbol);
        $evaluated = $service->evaluateOutcomes($symbol);

        if (!$rec) {
            return response()->json([
                'ok' => false,
                'message' => "No spot or OI summary data found for {$symbol} on {$date}.",
            ], 404);
        }

        return response()->json([
            'ok' => true,
            'date' => $rec->signal_date->toDateString(),
            'primary_bias' => $rec->primary_bias,
            'signal_count' => $rec->signal_count,
            'matched_signals' => $rec->matched_signals,
            'outcomes_evaluated' => $evaluated,
        ]);
    }
}
