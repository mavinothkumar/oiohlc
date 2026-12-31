<?php

namespace App\Http\Controllers;

use App\Models\CprLevelAlert;
use App\Services\CprIntelligenceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;
use Illuminate\View\View;

class CprIntelligenceController extends Controller
{
    public function __construct(private readonly CprIntelligenceService $service)
    {
    }

    public function index(Request $request): View
    {
        $date = $request->query('date');
        $proximity = (float)$request->query('proximity', 15.0);
        $proximity = max(3.0, min(100.0, $proximity));
        $initialData = $this->service->buildDashboard($date, $proximity);

        return view('cpr-intelligence.index', [
            'initialData' => $initialData,
            'proximity' => $proximity,
        ]);
    }

    public function getData(Request $request): JsonResponse
    {
        $date = $request->query('date');
        $proximity = (float)$request->query('proximity', 15.0);
        $proximity = max(3.0, min(100.0, $proximity));
        $data = $this->service->buildDashboard($date, $proximity);

        return response()->json($data);
    }

    public function logAlert(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'trade_date' => 'required|date',
            'alert_time' => 'required|string|max:10',
            'category' => 'required|string|max:30',
            'event_type' => 'required|string|max:40',
            'severity' => 'nullable|string|max:16',
            'level_name' => 'nullable|string|max:40',
            'level_price' => 'nullable|numeric',
            'spot_price' => 'nullable|numeric',
            'futures_price' => 'nullable|numeric',
            'distance_pts' => 'nullable|numeric',
            'cpr_width_bucket' => 'nullable|string|max:24',
            'value_rel' => 'nullable|string|max:24',
            'vwap_side' => 'nullable|string|max:12',
            'pcr_diff_oi' => 'nullable|numeric',
            'obi_5' => 'nullable|numeric',
            'obi_10' => 'nullable|numeric',
            'obi_20' => 'nullable|numeric',
            'obi_30' => 'nullable|numeric',
            'net_delta' => 'nullable|integer',
            'cvd' => 'nullable|integer',
            'dominant_side' => 'nullable|string|max:16',
            'iceberg_count' => 'nullable|integer',
            'reload_count' => 'nullable|integer',
            'sweep_count' => 'nullable|integer',
            'spoof_count' => 'nullable|integer',
            'bull_rev_prob' => 'nullable|integer',
            'bear_rev_prob' => 'nullable|integer',
            'wall_setup_signal' => 'nullable|string|max:40',
            'market_state' => 'nullable|string|max:40',
            'strategy_code' => 'nullable|string|max:50',
            'direction' => 'nullable|string|max:10',
            'suggested_mode' => 'nullable|string|max:24',
            'option_strike' => 'nullable|integer',
            'option_type' => 'nullable|string|max:4',
            'entry_option_price' => 'nullable|numeric',
            'confidence_score' => 'nullable|integer',
            'notes' => 'nullable|string|max:1000',
            'payload_json' => 'nullable|array',
        ]);

        // Permanent slot-level dedup guard on (trade_date, alert_time, level_name, event_type)
        $dup = CprLevelAlert::where('trade_date', $validated['trade_date'])
            ->where('alert_time', $validated['alert_time'])
            ->where('level_name', $validated['level_name'] ?? null)
            ->where('event_type', $validated['event_type'])
            ->first();

        if ($dup) {
            return response()->json(['status' => 'duplicate', 'alert' => $dup]);
        }

        $alert = CprLevelAlert::create(array_merge([
            'symbol' => 'NIFTY',
            'severity' => 'INFO',
            'iceberg_count' => 0,
            'reload_count' => 0,
            'sweep_count' => 0,
            'spoof_count' => 0,
            'confidence_score' => 0,
            'outcome' => 'PENDING',
        ], $validated));

        try {
            $tDate = $validated['trade_date'];
            $aTime = substr((string) $validated['alert_time'], 0, 5);
            $lv = $validated['level_name'] ?? 'LEVEL';
            $evType = $validated['event_type'];
            \App\Models\UnifiedAlertLog::record([
                'alert_key' => "CPR_LOG:{$tDate}:{$lv}:{$evType}:{$aTime}",
                'source' => 'CPR_INTELLIGENCE',
                'alert_type' => strtoupper($evType),
                'symbol' => 'NIFTY',
                'trade_date' => $tDate,
                'timeframe' => '1m',
                'direction' => $validated['direction'] ?? 'NEUTRAL',
                'badge' => strtoupper((string) ($validated['severity'] ?? 'INFO')),
                'title' => trim("{$lv} {$evType} · {$aTime}"),
                'detail' => $validated['notes'] ?? "Logged from /cpr-intelligence ({$validated['category']})",
                'reasons' => array_values(array_filter([
                    isset($validated['obi_30']) ? 'OBI30 ' . number_format((float) $validated['obi_30'], 2) : null,
                    !empty($validated['iceberg_count']) ? 'Ice:' . (int) $validated['iceberg_count'] : null,
                    !empty($validated['reload_count']) ? 'Rel:' . (int) $validated['reload_count'] : null,
                    !empty($validated['bull_rev_prob']) ? 'BullRev ' . (int) $validated['bull_rev_prob'] . '%' : null,
                    !empty($validated['bear_rev_prob']) ? 'BearRev ' . (int) $validated['bear_rev_prob'] . '%' : null,
                ])),
                'price' => $validated['spot_price'] ?? $validated['level_price'] ?? null,
                'bar_time' => $aTime,
                'triggered_at' => "{$tDate} {$aTime}:00",
                'payload' => $validated['payload_json'] ?? $validated,
            ]);
        } catch (\Throwable $e) {
            // Do not fail primary CPR log endpoint
        }

        return response()->json(['status' => 'logged', 'alert' => $alert]);
    }

    public function getAlerts(Request $request): JsonResponse
    {
        $q = CprLevelAlert::query()->orderByDesc('id');
        if ($request->filled('date')) {
            $q->where('trade_date', $request->query('date'));
        }
        if ($request->filled('category')) {
            $q->where('category', $request->query('category'));
        }
        if ($request->filled('outcome')) {
            $q->where('outcome', $request->query('outcome'));
        }

        return response()->json([
            'alerts' => $q->limit(200)->get(),
        ]);
    }

    public function updateOutcome(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'outcome' => 'required|in:PENDING,WIN,SL,EOD,SKIP',
            'outcome_pnl' => 'nullable|numeric',
            'notes' => 'nullable|string|max:1000',
        ]);

        $alert = CprLevelAlert::findOrFail($id);
        $alert->update($validated);

        return response()->json(['status' => 'updated', 'alert' => $alert]);
    }

    public function clearAlerts(Request $request): JsonResponse
    {
        $q = CprLevelAlert::query();
        if ($request->filled('date')) {
            $q->where('trade_date', $request->query('date'));
        }
        $deleted = $q->delete();

        return response()->json(['status' => 'cleared', 'deleted' => $deleted]);
    }

    public function exportCsv(Request $request)
    {
        $q = CprLevelAlert::query()->orderByDesc('id');
        if ($request->filled('date')) {
            $q->where('trade_date', $request->query('date'));
        }
        $rows = $q->get();

        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="cpr_dom30_alerts.csv"',
        ];

        $columns = [
            'id', 'trade_date', 'alert_time', 'category', 'event_type', 'severity',
            'level_name', 'level_price', 'spot_price', 'futures_price', 'distance_pts',
            'cpr_width_bucket', 'value_rel', 'vwap_side', 'pcr_diff_oi',
            'obi_5', 'obi_10', 'obi_20', 'obi_30', 'net_delta', 'cvd',
            'iceberg_count', 'reload_count', 'sweep_count', 'spoof_count',
            'bull_rev_prob', 'bear_rev_prob', 'strategy_code', 'direction',
            'suggested_mode', 'option_strike', 'option_type', 'confidence_score',
            'outcome', 'outcome_pnl', 'notes',
        ];

        $callback = function () use ($rows, $columns) {
            $fh = fopen('php://output', 'w');
            fputcsv($fh, $columns);
            foreach ($rows as $row) {
                $line = [];
                foreach ($columns as $c) {
                    $line[] = $row->{$c};
                }
                fputcsv($fh, $line);
            }
            fclose($fh);
        };

        return Response::stream($callback, 200, $headers);
    }
}
