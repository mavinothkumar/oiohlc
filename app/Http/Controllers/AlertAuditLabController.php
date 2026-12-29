<?php

namespace App\Http\Controllers;

use App\Models\AlertDailyScorecard;
use App\Models\AlertSourceClassification;
use App\Models\AlertTuningFinding;
use App\Models\UnifiedAlertLog;
use App\Services\AlertSignalAnalyzer;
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

    public function calibration(Request $request, AlertSignalAnalyzer $analyzer): JsonResponse
    {
        $dateParam = (string) $request->query('date', 'ALL');
        $window = (string) $request->query('window', '15m');
        $stepMin = max(5, min(30, (int) $request->query('step_min', 5)));

        if ($dateParam !== 'ALL' && $dateParam !== '') {
            $dates = [Carbon::parse($dateParam, 'Asia/Kolkata')->toDateString()];
        } else {
            $dates = UnifiedAlertLog::query()
                ->selectRaw('DISTINCT trade_date')
                ->orderBy('trade_date')
                ->pluck('trade_date')
                ->map(fn ($d) => Carbon::parse($d)->toDateString())
                ->all();
        }

        $backtest = $analyzer->backtestMeter($dates, $window, $stepMin);

        // Merge saved classification overrides with all known sources so every source is tunable
        $saved = AlertSourceClassification::query()
            ->orderBy('source')
            ->orderBy('alert_type')
            ->get()
            ->keyBy(fn ($r) => strtoupper($r->source) . '|' . strtoupper($r->alert_type ?: '*'));

        $sources = UnifiedAlertLog::query()
            ->selectRaw('DISTINCT source')
            ->orderBy('source')
            ->pluck('source')
            ->map(fn ($s) => strtoupper((string) $s))
            ->merge(array_keys($analyzer->defaultSourcePillars()))
            ->unique()
            ->sort()
            ->values();

        $defaults = $analyzer->defaultSourcePillars();
        $rows = [];
        $seen = [];

        foreach ($sources as $src) {
            $key = "{$src}|*";
            $seen[$key] = true;
            $existing = $saved->get($key);
            $rows[] = [
                'id'                   => $existing?->id,
                'source'               => $src,
                'alert_type'           => '*',
                'pillar'               => $existing?->pillar ?? ($defaults[$src] ?? 'STRUCTURE'),
                'verdict_override'     => $existing?->verdict_override,
                'weight_multiplier'    => $existing?->weight_multiplier,
                'invalidation_pts'     => $existing ? (float) $existing->invalidation_pts : 12.0,
                'confirmation_pts'     => $existing ? (float) $existing->confirmation_pts : 6.0,
                'extension_pts'        => $existing ? (float) $existing->extension_pts : 25.0,
                'is_hidden_by_default' => (bool) ($existing?->is_hidden_by_default ?? false),
                'is_active'            => (bool) ($existing?->is_active ?? true),
                'is_saved'             => $existing !== null,
            ];
        }

        // Include any per-alert_type overrides as well
        foreach ($saved as $key => $existing) {
            if (isset($seen[$key])) {
                continue;
            }
            $rows[] = [
                'id'                   => $existing->id,
                'source'               => strtoupper($existing->source),
                'alert_type'           => strtoupper($existing->alert_type),
                'pillar'               => strtoupper($existing->pillar),
                'verdict_override'     => $existing->verdict_override,
                'weight_multiplier'    => $existing->weight_multiplier,
                'invalidation_pts'     => (float) $existing->invalidation_pts,
                'confirmation_pts'     => (float) $existing->confirmation_pts,
                'extension_pts'        => (float) $existing->extension_pts,
                'is_hidden_by_default' => (bool) $existing->is_hidden_by_default,
                'is_active'            => (bool) $existing->is_active,
                'is_saved'             => true,
            ];
        }

        return response()->json([
            'ok'              => true,
            'backtest'        => $backtest,
            'classifications' => $rows,
        ]);
    }

    public function saveClassification(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'source'               => 'required|string|max:64',
            'alert_type'           => 'nullable|string|max:96',
            'pillar'               => 'required|in:STRUCTURE,ORDER_FLOW,EXECUTION,NOISE',
            'verdict_override'     => 'nullable|in:PROMOTE,KEEP,MONITOR,TUNE,PRUNE_CANDIDATE,NOISE_NEUTRAL',
            'weight_multiplier'    => 'nullable|numeric|min:0|max:5',
            'invalidation_pts'     => 'required|numeric|min:1|max:200',
            'confirmation_pts'     => 'required|numeric|min:1|max:200',
            'extension_pts'        => 'required|numeric|min:2|max:500',
            'is_hidden_by_default' => 'boolean',
            'is_active'            => 'boolean',
            'notes'                => 'nullable|string|max:500',
        ]);

        $source = strtoupper(trim($validated['source']));
        $alertType = strtoupper(trim((string) ($validated['alert_type'] ?? '*'))) ?: '*';

        $record = AlertSourceClassification::updateOrCreate(
            ['source' => $source, 'alert_type' => $alertType],
            [
                'pillar'               => $validated['pillar'],
                'verdict_override'     => $validated['verdict_override'] ?: null,
                'weight_multiplier'    => $validated['weight_multiplier'] !== null && $validated['weight_multiplier'] !== '' ? (float) $validated['weight_multiplier'] : null,
                'invalidation_pts'     => (float) $validated['invalidation_pts'],
                'confirmation_pts'     => (float) $validated['confirmation_pts'],
                'extension_pts'        => (float) $validated['extension_pts'],
                'is_hidden_by_default' => (bool) ($validated['is_hidden_by_default'] ?? false),
                'is_active'            => (bool) ($validated['is_active'] ?? true),
                'notes'                => $validated['notes'] ?? null,
            ]
        );

        return response()->json([
            'ok'             => true,
            'classification' => $record,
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
