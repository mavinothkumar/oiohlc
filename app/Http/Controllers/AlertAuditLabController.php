<?php

namespace App\Http\Controllers;

use App\Models\AlertDailyScorecard;
use App\Models\AlertTuningFinding;
use App\Models\UnifiedAlertLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AlertAuditLabController extends Controller
{
    public function index(): View
    {
        $dates = AlertDailyScorecard::query()
            ->selectRaw('DISTINCT trade_date')
            ->orderByDesc('trade_date')
            ->pluck('trade_date')
            ->map(fn ($d) => Carbon::parse($d)->toDateString())
            ->all();

        $logDates = UnifiedAlertLog::query()
            ->selectRaw('DISTINCT trade_date')
            ->orderByDesc('trade_date')
            ->pluck('trade_date')
            ->map(fn ($d) => Carbon::parse($d)->toDateString())
            ->all();

        $allDates = collect(array_merge($dates, $logDates))->unique()->sortDesc()->values()->all();

        return view('labs.alert-audit', [
            'dates' => $allDates,
            'defaultDate' => $allDates[0] ?? Carbon::now('Asia/Kolkata')->toDateString(),
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $date = (string) $request->query('date', 'ALL');
        $typeFilter = strtoupper((string) $request->query('type', 'ALL')); // ALL | SINGLE | COMBO
        $dirFilter = strtoupper((string) $request->query('direction', 'ALL'));
        $verdictFilter = strtoupper((string) $request->query('verdict', 'ALL'));
        $minN = max(0, (int) $request->query('min_n', 1));
        $search = trim((string) $request->query('q', ''));
        $findingStatus = strtoupper((string) $request->query('finding_status', 'ALL'));
        $findingCategory = strtoupper((string) $request->query('finding_category', 'ALL'));

        // 1. Cumulative Leaderboard
        $lbQuery = DB::table('alert_daily_scorecards')
            ->selectRaw('
                is_combo,
                source,
                alert_type,
                direction,
                COUNT(DISTINCT trade_date) as days,
                SUM(total_count) as total_count,
                SUM(scored_count) as scored_count,
                SUM(n_5m) as n5,
                SUM(win_5m) as w5,
                ROUND(SUM(win_5m) * 100.0 / NULLIF(SUM(n_5m), 0), 1) as wr5,
                ROUND(SUM(COALESCE(avg_5m, 0) * n_5m) / NULLIF(SUM(n_5m), 0), 1) as avg5,
                SUM(n_15m) as n15,
                SUM(win_15m) as w15,
                ROUND(SUM(win_15m) * 100.0 / NULLIF(SUM(n_15m), 0), 1) as wr15,
                ROUND(SUM(COALESCE(avg_15m, 0) * n_15m) / NULLIF(SUM(n_15m), 0), 1) as avg15,
                SUM(n_30m) as n30,
                SUM(win_30m) as w30,
                ROUND(SUM(win_30m) * 100.0 / NULLIF(SUM(n_30m), 0), 1) as wr30,
                ROUND(SUM(COALESCE(avg_30m, 0) * n_30m) / NULLIF(SUM(n_30m), 0), 1) as avg30,
                ROUND(SUM(COALESCE(avg_mfe_30m, 0) * scored_count) / NULLIF(SUM(scored_count), 0), 1) as avg_mfe30,
                ROUND(SUM(COALESCE(avg_mae_30m, 0) * scored_count) / NULLIF(SUM(scored_count), 0), 1) as avg_mae30,
                SUM(hit_20p_count) as hit_20p
            ')
            ->groupBy('is_combo', 'source', 'alert_type', 'direction');

        if ($date !== 'ALL' && $date !== '') {
            $lbQuery->where('trade_date', $date);
        }
        if ($typeFilter === 'SINGLE') {
            $lbQuery->where('is_combo', 0);
        } elseif ($typeFilter === 'COMBO') {
            $lbQuery->where('is_combo', 1);
        }
        if (in_array($dirFilter, ['BULLISH', 'BEARISH', 'NEUTRAL'], true)) {
            $lbQuery->where('direction', $dirFilter);
        }
        if ($search !== '') {
            $lbQuery->where(function ($q) use ($search) {
                $q->where('source', 'like', "%{$search}%")
                    ->orWhere('alert_type', 'like', "%{$search}%");
            });
        }
        if ($minN > 0) {
            $lbQuery->havingRaw('SUM(total_count) >= ?', [$minN]);
        }

        $leaderboard = $lbQuery->orderByDesc('wr30')->orderByDesc('avg30')->get()->map(function ($r) {
            $r->is_combo = (bool) $r->is_combo;
            $r->verdict = $this->deriveVerdict($r->direction, (int) $r->total_count, (int) $r->n30, $r->wr15 !== null ? (float) $r->wr15 : null, $r->wr30 !== null ? (float) $r->wr30 : null, $r->avg30 !== null ? (float) $r->avg30 : null);
            return $r;
        });

        if ($verdictFilter !== 'ALL' && $verdictFilter !== '') {
            $leaderboard = $leaderboard->where('verdict', $verdictFilter)->values();
        } else {
            $leaderboard = $leaderboard->values();
        }

        // 2. Daily Scorecards
        $scQuery = AlertDailyScorecard::query()->orderByDesc('trade_date')->orderByDesc('is_combo')->orderByDesc('wr_30m');
        if ($date !== 'ALL' && $date !== '') {
            $scQuery->where('trade_date', $date);
        }
        if ($typeFilter === 'SINGLE') {
            $scQuery->where('is_combo', false);
        } elseif ($typeFilter === 'COMBO') {
            $scQuery->where('is_combo', true);
        }
        if (in_array($dirFilter, ['BULLISH', 'BEARISH', 'NEUTRAL'], true)) {
            $scQuery->where('direction', $dirFilter);
        }
        if ($verdictFilter !== 'ALL' && $verdictFilter !== '') {
            $scQuery->where('verdict', $verdictFilter);
        }
        if ($search !== '') {
            $scQuery->where(function ($q) use ($search) {
                $q->where('source', 'like', "%{$search}%")
                    ->orWhere('alert_type', 'like', "%{$search}%");
            });
        }
        $scorecards = $scQuery->limit(500)->get();

        // 3. Findings Queue
        $fQuery = AlertTuningFinding::query()
            ->orderByDesc('trade_date')
            ->orderByRaw("FIELD(severity, 'HIGH', 'MEDIUM', 'LOW')")
            ->orderByDesc('id');
        if ($date !== 'ALL' && $date !== '') {
            $fQuery->where('trade_date', $date);
        }
        if ($findingStatus !== 'ALL' && $findingStatus !== '') {
            $fQuery->where('status', $findingStatus);
        }
        if ($findingCategory !== 'ALL' && $findingCategory !== '') {
            $fQuery->where('category', $findingCategory);
        }
        if ($search !== '') {
            $fQuery->where(function ($q) use ($search) {
                $q->where('source', 'like', "%{$search}%")
                    ->orWhere('alert_type', 'like', "%{$search}%")
                    ->orWhere('title', 'like', "%{$search}%");
            });
        }
        $findings = $fQuery->limit(300)->get();

        // 4. KPIs
        $kpiScope = AlertDailyScorecard::query();
        if ($date !== 'ALL' && $date !== '') {
            $kpiScope->where('trade_date', $date);
        }
        $alertTotalScope = UnifiedAlertLog::query();
        if ($date !== 'ALL' && $date !== '') {
            $alertTotalScope->where('trade_date', $date);
        }

        $kpis = [
            'total_alerts' => (int) $alertTotalScope->count(),
            'days_tracked' => (int) AlertDailyScorecard::distinct('trade_date')->count('trade_date'),
            'promote_count' => (int) (clone $kpiScope)->where('verdict', 'PROMOTE')->where('is_combo', false)->count(),
            'combo_edge_count' => (int) (clone $kpiScope)->where('verdict', 'PROMOTE')->where('is_combo', true)->count(),
            'prune_count' => (int) (clone $kpiScope)->where('verdict', 'PRUNE_CANDIDATE')->count(),
            'open_findings' => (int) AlertTuningFinding::whereIn('status', ['OPEN', 'MONITORING'])->count(),
            'bugs_open' => (int) AlertTuningFinding::where('category', 'BUG')->whereIn('status', ['OPEN', 'MONITORING'])->count(),
            'neutral_noise' => (int) (clone $kpiScope)->where('verdict', 'NOISE_NEUTRAL')->sum('total_count'),
        ];

        $availableDates = AlertDailyScorecard::query()
            ->selectRaw('DISTINCT trade_date')
            ->orderByDesc('trade_date')
            ->pluck('trade_date')
            ->map(fn ($d) => Carbon::parse($d)->toDateString())
            ->all();

        return response()->json([
            'kpis' => $kpis,
            'available_dates' => $availableDates,
            'leaderboard' => $leaderboard,
            'scorecards' => $scorecards,
            'findings' => $findings,
        ]);
    }

    public function runAudit(Request $request): JsonResponse
    {
        $date = (string) $request->input('date', 'ALL');
        $params = $date === 'ALL' || $date === ''
            ? ['--all' => true]
            : ['--date' => $date];

        Artisan::call('alerts:daily-audit', $params);
        $output = trim(Artisan::output());

        return response()->json([
            'status' => 'ok',
            'output' => $output,
        ]);
    }

    public function updateFindingStatus(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'status' => 'required|in:OPEN,MONITORING,APPROVED,IMPLEMENTED,REMOVED,REJECTED',
        ]);

        $finding = AlertTuningFinding::findOrFail($id);
        $finding->status = $validated['status'];
        $finding->save();

        return response()->json([
            'status' => 'updated',
            'finding' => $finding,
        ]);
    }

    private function deriveVerdict(string $dir, int $total, int $n30, ?float $wr15, ?float $wr30, ?float $avg30): string
    {
        if ($dir === 'NEUTRAL') {
            return $total >= 20 ? 'NOISE_NEUTRAL' : 'MONITOR';
        }
        if ($n30 < 2) {
            return 'LOW_SAMPLE';
        }
        if ($wr30 !== null && $wr30 >= 75 && ($avg30 ?? 0) >= 15) {
            return 'PROMOTE';
        }
        if ($wr30 !== null && $wr30 >= 60 && ($avg30 ?? 0) >= 5) {
            return 'KEEP';
        }
        if ($wr30 !== null && $wr30 <= 35 && ($avg30 ?? 0) <= -5 && $n30 >= 5) {
            return 'PRUNE_CANDIDATE';
        }
        if ($wr15 !== null && $wr15 < 50 && ($wr30 ?? 50) < 50) {
            return 'TUNE';
        }
        return 'MONITOR';
    }
}
