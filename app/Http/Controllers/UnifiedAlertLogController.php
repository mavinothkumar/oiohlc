<?php

namespace App\Http\Controllers;

use App\Models\UnifiedAlertLog;
use App\Services\AlertSignalAnalyzer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class UnifiedAlertLogController extends Controller
{
    /**
     * List persisted alerts for investigation, missed-alert review, and backtesting.
     * Supports optional enterprise signal analysis (window, noise filter, pillars, price confirmation).
     */
    public function index(Request $request, AlertSignalAnalyzer $analyzer): JsonResponse
    {
        $query = UnifiedAlertLog::query();

        $date = $request->query('date');
        $resolvedDate = null;
        if ($date && $date !== 'all') {
            $query->whereDate('trade_date', $date);
            $resolvedDate = $date;
        }

        if ($source = $request->query('source')) {
            if ($source !== 'ALL') {
                $query->where('source', strtoupper($source));
            }
        }

        if ($symbol = $request->query('symbol')) {
            if (strtoupper($symbol) !== 'ALL') {
                $query->where('symbol', strtoupper($symbol));
            }
        }

        if ($alertType = $request->query('alert_type')) {
            if ($alertType !== 'ALL') {
                $query->where('alert_type', strtoupper($alertType));
            }
        }

        if ($direction = $request->query('direction')) {
            if ($direction !== 'ALL') {
                $query->where('direction', strtoupper($direction));
            }
        }

        if ($request->boolean('unacked_only')) {
            $query->whereNull('acknowledged_at');
        }

        if ($search = trim((string) $request->query('q', ''))) {
            $query->where(function ($sub) use ($search) {
                $sub->where('title', 'like', "%{$search}%")
                    ->orWhere('detail', 'like', "%{$search}%")
                    ->orWhere('badge', 'like', "%{$search}%")
                    ->orWhere('bar_time', 'like', "%{$search}%");
            });
        }

        $unackedCount = (clone $query)->whereNull('acknowledged_at')->count();
        $totalCount   = (clone $query)->count();

        $includeAnalysis = $request->boolean('include_analysis');
        $limit = min($includeAnalysis ? 800 : 500, max(1, (int) $request->query('limit', 200)));
        $logs = $query
            ->orderByRaw("COALESCE(NULLIF(LEFT(bar_time, 5), ''), DATE_FORMAT(triggered_at, '%H:%i')) DESC")
            ->orderByDesc('triggered_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();

        if (!$includeAnalysis) {
            return response()->json([
                'ok'            => true,
                'total_count'   => $totalCount,
                'unacked_count' => $unackedCount,
                'data'          => $logs,
            ]);
        }

        $window = (string) $request->query('window', '15m');
        $visibility = (string) $request->query('visibility', 'clean');
        $pillarFilter = strtoupper((string) $request->query('pillar', 'ALL'));

        $result = $analyzer->analyze($logs, $window, $resolvedDate, $visibility);
        $rows = $result['rows'];

        if (in_array($pillarFilter, ['STRUCTURE', 'ORDER_FLOW', 'EXECUTION', 'NOISE'], true)) {
            $rows = array_values(array_filter(
                $rows,
                fn (array $r) => ($r['analysis']['pillar'] ?? '') === $pillarFilter
            ));
        }

        return response()->json([
            'ok'            => true,
            'total_count'   => $totalCount,
            'unacked_count' => $unackedCount,
            'analysis'      => $result['analysis'],
            'data'          => $rows,
        ]);
    }

    /**
     * Store an alert or popup event (idempotent when alert_key is provided).
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'alert_key'    => ['nullable', 'string', 'max:191'],
            'source'       => ['required', 'string', 'max:64'],
            'alert_type'   => ['nullable', 'string', 'max:64'],
            'symbol'       => ['nullable', 'string', 'max:32'],
            'trade_date'   => ['nullable', 'date'],
            'timeframe'    => ['nullable', 'string', 'max:16'],
            'direction'    => ['nullable', 'string', 'max:24'],
            'badge'        => ['nullable', 'string', 'max:100'],
            'title'        => ['required', 'string', 'max:255'],
            'detail'       => ['nullable', 'string'],
            'reasons'      => ['nullable', 'array'],
            'price'        => ['nullable', 'numeric'],
            'bar_time'     => ['nullable', 'string', 'max:40'],
            'payload'      => ['nullable', 'array'],
            'triggered_at' => ['nullable', 'string'],
        ]);

        // Prevent browser replay / backtesting / after-market browsing from polluting live alert history.
        // Only allow browser-originated writes for today's session within 09:15–15:40 IST.
        $nowIst = Carbon::now('Asia/Kolkata');
        $todayIst = $nowIst->toDateString();
        $nowTime = $nowIst->format('H:i:s');
        $tradeDate = !empty($validated['trade_date'])
            ? Carbon::parse($validated['trade_date'], 'Asia/Kolkata')->toDateString()
            : $todayIst;

        $isLiveMarketWindow = ($tradeDate === $todayIst) && ($nowTime >= '09:15:00' && $nowTime <= '15:40:00');
        $hasMarketTriggeredAt = false;
        if (!empty($validated['triggered_at'])) {
            $trigTime = Carbon::parse($validated['triggered_at'], 'Asia/Kolkata')->format('H:i:s');
            $hasMarketTriggeredAt = ($trigTime >= '09:15:00' && $trigTime <= '15:40:00');
        }

        if (!$isLiveMarketWindow && !$hasMarketTriggeredAt) {
            return response()->json([
                'ok'      => true,
                'created' => false,
                'skipped' => 'replay_or_after_hours',
                'id'      => null,
            ]);
        }

        $record = UnifiedAlertLog::record($validated);

        return response()->json([
            'ok'      => true,
            'created' => $record->wasRecentlyCreated,
            'id'      => $record->id,
        ]);
    }

    /**
     * Acknowledge (mark reviewed) a single alert.
     */
    public function acknowledge(int $id): JsonResponse
    {
        $alert = UnifiedAlertLog::findOrFail($id);
        $alert->acknowledged_at = Carbon::now('Asia/Kolkata');
        $alert->save();

        return response()->json([
            'ok'              => true,
            'id'              => $alert->id,
            'acknowledged_at' => $alert->acknowledged_at->toIso8601String(),
        ]);
    }

    /**
     * Acknowledge all unread alerts for a given trade_date (or all if omitted).
     */
    public function acknowledgeAll(Request $request): JsonResponse
    {
        $query = UnifiedAlertLog::whereNull('acknowledged_at');
        if ($date = $request->input('date')) {
            $query->whereDate('trade_date', $date);
        }
        $updated = $query->update([
            'acknowledged_at' => Carbon::now('Asia/Kolkata'),
        ]);

        return response()->json([
            'ok'      => true,
            'updated' => $updated,
        ]);
    }
}
