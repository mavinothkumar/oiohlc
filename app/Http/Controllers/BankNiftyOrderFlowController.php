<?php

namespace App\Http\Controllers;

use App\Models\OrderFlowDomSnapshot1m;
use App\Models\OrderFlowDomSnapshot1mHistory;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class BankNiftyOrderFlowController extends Controller
{
    public const SYMBOL = 'BANKNIFTY';

    public function index(Request $request): View
    {
        $data = app(OrderFlowStrategyController::class)->buildOrderFlowViewData($request, self::SYMBOL);

        Log::channel('banknifty_orderflow')->info(
            "[PAGE_LOAD] /banknifty-order-flow-depth date={$data['workingDate']} historical=" . ($data['isHistorical'] ? '1' : '0') . " spot={$data['spotPrice']} atm={$data['atmStrike']}"
        );

        return view('banknifty-order-flow-depth.index', $data);
    }

    public function domSnapshots1mPage(Request $request): View
    {
        $symbol = self::SYMBOL;

        $liveDates = OrderFlowDomSnapshot1m::query()
            ->where('symbol', $symbol)
            ->selectRaw("trade_date, COUNT(*) as row_count, SUM(CASE WHEN total_bid_depth > 0 AND total_ask_depth > 0 THEN 1 ELSE 0 END) as depth_rows, MIN(minute_time) as first_min, MAX(minute_time) as last_min")
            ->groupBy('trade_date')
            ->get()
            ->keyBy(fn ($r) => Carbon::parse($r->trade_date)->toDateString());

        $historyDates = collect();
        if (Schema::hasTable('order_flow_dom_snapshots_1m_history')) {
            $historyDates = OrderFlowDomSnapshot1mHistory::query()
                ->where('symbol', $symbol)
                ->selectRaw("trade_date, COUNT(*) as row_count, SUM(CASE WHEN total_bid_depth > 0 AND total_ask_depth > 0 THEN 1 ELSE 0 END) as depth_rows, MIN(minute_time) as first_min, MAX(minute_time) as last_min")
                ->groupBy('trade_date')
                ->get()
                ->keyBy(fn ($r) => Carbon::parse($r->trade_date)->toDateString());
        }

        $availableDates = $historyDates->merge($liveDates)->sortKeysDesc()->values();

        $defaultDate = $availableDates->first()?->trade_date
            ? Carbon::parse($availableDates->first()->trade_date)->toDateString()
            : Carbon::today('Asia/Kolkata')->toDateString();

        $selectedDate = $request->filled('date')
            ? Carbon::parse($request->input('date'))->toDateString()
            : $defaultDate;

        $snapshots = OrderFlowDomSnapshot1m::query()
            ->where('symbol', $symbol)
            ->where('trade_date', $selectedDate)
            ->orderBy('minute_time')
            ->get();

        if ($snapshots->isEmpty() && Schema::hasTable('order_flow_dom_snapshots_1m_history')) {
            $snapshots = OrderFlowDomSnapshot1mHistory::query()
                ->where('symbol', $symbol)
                ->where('trade_date', $selectedDate)
                ->orderBy('minute_time')
                ->get();
        }

        $summary = [
            'total_rows'       => $snapshots->count(),
            'depth_rows'       => $snapshots->filter(fn ($s) => ($s->total_bid_depth ?? 0) > 0 && ($s->total_ask_depth ?? 0) > 0)->count(),
            'first_min'        => $snapshots->first()?->minute_time,
            'last_min'         => $snapshots->last()?->minute_time,
            'min_buy_sum'      => $snapshots->sum('min_buy_qty'),
            'min_sell_sum'     => $snapshots->sum('min_sell_qty'),
            'big_buy_qty'      => $snapshots->sum('min_big_buy_qty'),
            'big_sell_qty'     => $snapshots->sum('min_big_sell_qty'),
            'big_buy_count'    => $snapshots->sum('min_big_buy_count'),
            'big_sell_count'   => $snapshots->sum('min_big_sell_count'),
            'whale_buy_qty'    => $snapshots->sum('min_whale_buy_qty'),
            'whale_sell_qty'   => $snapshots->sum('min_whale_sell_qty'),
            'iceberg_sum'      => $snapshots->sum('iceberg_count'),
            'spoof_sum'        => $snapshots->sum('spoof_count'),
            'wall_signal_rows' => $snapshots->filter(fn ($s) => !empty($s->wall_setup_signal))->count(),
            'avg_obi'          => $snapshots->count() > 0 ? round($snapshots->avg('obi_ratio'), 3) : 1.0,
            'cum_buy_last'     => $snapshots->last()?->cum_buy_qty ?? 0,
            'cum_sell_last'    => $snapshots->last()?->cum_sell_qty ?? 0,
        ];

        return view('banknifty-order-flow-depth.dom-1m', [
            'symbol'         => $symbol,
            'selectedDate'   => $selectedDate,
            'todayDate'      => Carbon::today('Asia/Kolkata')->toDateString(),
            'availableDates' => $availableDates,
            'snapshots'      => $snapshots,
            'summary'        => $summary,
            'flowConfig'     => config('order_flow.symbols.BANKNIFTY', []),
        ]);
    }

    /**
     * Nifty 50 ↔ Bank Nifty Dual 30-DOM Confluence & Divergence View (joins live + history).
     */
    public function confluence(Request $request): View
    {
        $todayDate = Carbon::today('Asia/Kolkata')->toDateString();

        $niftyLiveDates = OrderFlowDomSnapshot1m::where('symbol', 'NIFTY')->distinct()->pluck('trade_date')->map(fn ($d) => Carbon::parse($d)->toDateString());
        $bnfLiveDates = OrderFlowDomSnapshot1m::where('symbol', 'BANKNIFTY')->distinct()->pluck('trade_date')->map(fn ($d) => Carbon::parse($d)->toDateString());

        $niftyHistDates = Schema::hasTable('order_flow_dom_snapshots_1m_history')
            ? OrderFlowDomSnapshot1mHistory::where('symbol', 'NIFTY')->distinct()->pluck('trade_date')->map(fn ($d) => Carbon::parse($d)->toDateString())
            : collect();
        $bnfHistDates = Schema::hasTable('order_flow_dom_snapshots_1m_history')
            ? OrderFlowDomSnapshot1mHistory::where('symbol', 'BANKNIFTY')->distinct()->pluck('trade_date')->map(fn ($d) => Carbon::parse($d)->toDateString())
            : collect();

        $availableDates = $niftyLiveDates->merge($bnfLiveDates)->merge($niftyHistDates)->merge($bnfHistDates)
            ->unique()->sortDesc()->values();

        $selectedDate = $request->filled('date')
            ? Carbon::parse($request->input('date'))->toDateString()
            : ($availableDates->first() ?? $todayDate);

        $loadForSymbol = function (string $sym) use ($selectedDate) {
            $rows = OrderFlowDomSnapshot1m::where('symbol', $sym)
                ->where('trade_date', $selectedDate)
                ->orderBy('minute_time')
                ->get();
            if ($rows->isEmpty() && Schema::hasTable('order_flow_dom_snapshots_1m_history')) {
                $rows = OrderFlowDomSnapshot1mHistory::where('symbol', $sym)
                    ->where('trade_date', $selectedDate)
                    ->orderBy('minute_time')
                    ->get();
            }
            return $rows->keyBy('minute_time');
        };

        $niftyMap = $loadForSymbol('NIFTY');
        $bnfMap = $loadForSymbol('BANKNIFTY');

        $allMinutes = $niftyMap->keys()->merge($bnfMap->keys())->unique()->sort()->values();

        $aligned = [];
        $stats = ['total' => 0, 'both' => 0, 'bull_align' => 0, 'bear_align' => 0, 'diverge' => 0];

        foreach ($allMinutes as $min) {
            $n = $niftyMap->get($min);
            $b = $bnfMap->get($min);
            $stats['total']++;

            $alignment = 'SINGLE';
            if ($n && $b) {
                $stats['both']++;
                $nDelta = (int) $n->min_net_delta;
                $bDelta = (int) $b->min_net_delta;
                if ($nDelta > 0 && $bDelta > 0) {
                    $alignment = 'BULL_ALIGN';
                    $stats['bull_align']++;
                } elseif ($nDelta < 0 && $bDelta < 0) {
                    $alignment = 'BEAR_ALIGN';
                    $stats['bear_align']++;
                } elseif (($nDelta > 0 && $bDelta < 0) || ($nDelta < 0 && $bDelta > 0)) {
                    $alignment = 'DIVERGE';
                    $stats['diverge']++;
                } else {
                    $alignment = 'NEUTRAL';
                }
            }

            $aligned[] = [
                'minute_time' => $min,
                'nifty'       => $n,
                'banknifty'   => $b,
                'alignment'   => $alignment,
            ];
        }

        return view('order-flow-depth.confluence', [
            'selectedDate'   => $selectedDate,
            'todayDate'      => $todayDate,
            'availableDates' => $availableDates,
            'aligned'        => $aligned,
            'stats'          => $stats,
        ]);
    }
}
