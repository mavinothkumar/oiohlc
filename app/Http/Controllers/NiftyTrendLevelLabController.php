<?php

namespace App\Http\Controllers;

use App\Models\NiftyTrendLevelEvent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class NiftyTrendLevelLabController extends Controller
{
    public function index(Request $request)
    {
        $tableExists = Schema::hasTable('nifty_trend_level_events');
        $levelsConfig = (array) config('trend_level_lab.levels', []);
        $windowsConfig = (array) config('trend_level_lab.time_windows', []);
        $factorsConfig = array_keys((array) config('trend_level_lab.factors', []));

        $filters = [
            'mode' => $request->input('mode', 'rej') === 'brk' ? 'brk' : 'rej',
            'time_window' => $request->input('time_window', 'all'),
            'level_name' => $request->input('level_name', 'all'),
            'vwap_side' => $request->input('vwap_side', 'all'),
            'touch_type' => $request->input('touch_type', 'all'),
            'confirmed_only' => $request->boolean('confirmed_only'),
            'expiry_filter' => $request->input('expiry_filter', 'all'),
            'open_type' => $request->input('open_type', 'all'),
            'market_type' => $request->input('market_type', 'all'),
            'absorption_filter' => $request->input('absorption_filter', 'all'),
            'from' => $request->input('from', ''),
            'to' => $request->input('to', ''),
        ];

        $totalStored = 0;
        $dateMin = null;
        $dateMax = null;
        $openTypes = [];
        $marketTypes = [];
        $bucketStats = [];
        $levelStats = [];
        $recentEvents = collect();

        if ($tableExists) {
            $totalStored = NiftyTrendLevelEvent::count();
            $dateMin = NiftyTrendLevelEvent::min('trade_date');
            $dateMax = NiftyTrendLevelEvent::max('trade_date');
            $openTypes = NiftyTrendLevelEvent::whereNotNull('open_type')->distinct()->orderBy('open_type')->pluck('open_type')->all();
            $marketTypes = NiftyTrendLevelEvent::whereNotNull('market_type')->distinct()->orderBy('market_type')->pluck('market_type')->all();

            $q = NiftyTrendLevelEvent::query();

            if ($filters['time_window'] !== 'all') {
                $q->where('time_window', $filters['time_window']);
            }
            if ($filters['level_name'] !== 'all') {
                $q->where('level_name', $filters['level_name']);
            }
            if ($filters['vwap_side'] !== 'all') {
                $q->where('vwap_side', $filters['vwap_side']);
            }
            if ($filters['touch_type'] === 'first') {
                $q->where('touch_number', 1);
            } elseif ($filters['touch_type'] === 'repeat') {
                $q->where('touch_number', '>=', 2);
            }
            if ($filters['confirmed_only']) {
                $q->where('is_confirmed_rejection', true);
            }
            if ($filters['expiry_filter'] === 'expiry') {
                $q->where('is_expiry_day', true);
            } elseif ($filters['expiry_filter'] === 'non_expiry') {
                $q->where('is_expiry_day', false);
            }
            if ($filters['open_type'] !== 'all') {
                $q->where('open_type', $filters['open_type']);
            }
            if ($filters['market_type'] !== 'all') {
                $q->where('market_type', $filters['market_type']);
            }
            if ($filters['absorption_filter'] === 'confirmed') {
                $q->where('has_absorption_data', true)->where('absorption_confirmed', true);
            } elseif ($filters['absorption_filter'] === 'available') {
                $q->where('has_absorption_data', true);
            }
            if ($filters['from']) {
                $q->where('trade_date', '>=', $filters['from']);
            }
            if ($filters['to']) {
                $q->where('trade_date', '<=', $filters['to']);
            }

            $rows = $q->get();
            $mode = $filters['mode'];

            $bucketLabels = [
                'A' => 'A — Level Only (Neither)',
                'B' => 'B — Strike ≥ 80% Only',
                'C' => 'C — Option ≥ 70% Only',
                'D' => 'D — Both (Strike + Option)',
            ];

            foreach ($bucketLabels as $bKey => $bLabel) {
                $sub = $rows->where('confluence_bucket', $bKey);
                $bucketStats[$bKey] = $this->summarizeGroup($sub, $bLabel, $mode);
            }

            foreach ($levelsConfig as $lvlKey => $lvlMeta) {
                $sub = $rows->where('level_name', $lvlKey);
                $levelStats[$lvlKey] = $this->summarizeGroup($sub, $lvlMeta['label'], $mode);
            }

            $recentEvents = $rows->sortByDesc(fn ($r) => $r->trade_date?->format('Y-m-d') . ' ' . $r->bar_time)->take(100)->values();
        }

        return view('labs.nifty-trend-levels', [
            'tableExists' => $tableExists,
            'totalStored' => $totalStored,
            'dateMin' => $dateMin,
            'dateMax' => $dateMax,
            'filters' => $filters,
            'levelsConfig' => $levelsConfig,
            'windowsConfig' => $windowsConfig,
            'factorsConfig' => $factorsConfig,
            'openTypes' => $openTypes,
            'marketTypes' => $marketTypes,
            'bucketStats' => $bucketStats,
            'levelStats' => $levelStats,
            'recentEvents' => $recentEvents,
            'stockThreshold' => (float) config('trend_level_lab.thresholds.stock_breadth_pct', 80),
            'optionThreshold' => (float) config('trend_level_lab.thresholds.option_breadth_pct', 70),
        ]);
    }

    protected function summarizeGroup($collection, string $label, string $mode): array
    {
        $n = $collection->count();
        if ($n === 0) {
            return [
                'label' => $label,
                'n' => 0,
                'wr_1_1' => null,
                'wr_1_15' => null,
                'wr_1_2' => null,
                'avg_mfe_30m' => null,
                'avg_mae_30m' => null,
                'avg_mfe_eod' => null,
            ];
        }

        $calcWr = function (string $col) use ($collection): ?float {
            $closed = $collection->whereIn($col, ['WIN', 'LOSS']);
            if ($closed->isEmpty()) {
                return null;
            }
            return round(($closed->where($col, 'WIN')->count() / $closed->count()) * 100, 1);
        };

        $mfe30Col = $mode === 'brk' ? 'brk_mfe_30m' : 'rej_mfe_30m';
        $mae30Col = $mode === 'brk' ? 'brk_mae_30m' : 'rej_mae_30m';
        $mfeEodCol = $mode === 'brk' ? 'brk_mfe_eod' : 'rej_mfe_eod';

        return [
            'label' => $label,
            'n' => $n,
            'wr_1_1' => $calcWr($mode . '_rr_1_1'),
            'wr_1_15' => $calcWr($mode . '_rr_1_15'),
            'wr_1_2' => $calcWr($mode . '_rr_1_2'),
            'avg_mfe_30m' => $collection->whereNotNull($mfe30Col)->avg($mfe30Col) !== null ? round((float) $collection->whereNotNull($mfe30Col)->avg($mfe30Col), 1) : null,
            'avg_mae_30m' => $collection->whereNotNull($mae30Col)->avg($mae30Col) !== null ? round((float) $collection->whereNotNull($mae30Col)->avg($mae30Col), 1) : null,
            'avg_mfe_eod' => $collection->whereNotNull($mfeEodCol)->avg($mfeEodCol) !== null ? round((float) $collection->whereNotNull($mfeEodCol)->avg($mfeEodCol), 1) : null,
        ];
    }
}
