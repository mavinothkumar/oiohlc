@extends('layouts.app')

@section('content')
<div class="max-w-7xl mx-auto px-4 py-6 space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">NIFTY Trend Level Lab</h1>
            <p class="text-sm text-slate-600 mt-1">
                2×2 Breadth Matrix (Strike ≥ {{ $stockThreshold }}% vs Option ≥ {{ $optionThreshold }}%) on
                <span class="font-semibold">/trend</span> levels (RES, SUP, E-H, E-L) with pluggable factors.
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2 text-xs">
            <span class="px-2.5 py-1 rounded-full bg-slate-100 text-slate-700 font-medium">Symbol: NIFTY</span>
            @if($tableExists && $totalStored > 0)
                <span class="px-2.5 py-1 rounded-full bg-emerald-100 text-emerald-800 font-medium">
                    {{ number_format($totalStored) }} events ({{ $dateMin }} → {{ $dateMax }})
                </span>
            @else
                <span class="px-2.5 py-1 rounded-full bg-amber-100 text-amber-800 font-medium">
                    Ready — run backfill after 15:45 IST
                </span>
            @endif
        </div>
    </div>

    @if(!$tableExists || $totalStored === 0)
        <div class="rounded-xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-900 space-y-3">
            <div class="font-semibold text-base">Backtest data has not been populated yet (safe during live market hours).</div>
            <p>
                To avoid putting any load on your live 1-minute collectors (<code>09:15–15:45 IST</code>), run these commands
                <strong>after 3:45 PM IST today</strong>:
            </p>
            <div class="bg-slate-900 text-slate-100 rounded-lg p-3 font-mono text-xs space-y-1 overflow-x-auto">
                <div>php artisan migrate</div>
                <div>php artisan backtest:nifty-trend-levels --limit=60   <span class="text-slate-400"># Quick 60-day test first</span></div>
                <div>php artisan backtest:nifty-trend-levels              <span class="text-slate-400"># Full 2+ year NIFTY run</span></div>
            </div>
            <div class="text-xs text-amber-800">
                Active pluggable factors registered in <code>config/trend_level_lab.php</code>:
                <span class="font-mono">{{ implode(', ', $factorsConfig) }}</span>
            </div>
        </div>
    @else
        {{-- Interactive Filter Bar --}}
        <form method="GET" action="{{ route('labs.nifty-trend-levels') }}"
              class="rounded-xl border border-slate-200 bg-white p-4 grid grid-cols-2 md:grid-cols-4 lg:grid-cols-6 gap-3 text-xs">
            <div>
                <label class="block text-slate-500 font-medium mb-1">Outcome Mode</label>
                <select name="mode" class="w-full rounded-lg border-slate-300 text-xs">
                    <option value="rej" @selected($filters['mode'] === 'rej')>Rejection (Fade)</option>
                    <option value="brk" @selected($filters['mode'] === 'brk')>Breakout (Follow)</option>
                </select>
            </div>
            <div>
                <label class="block text-slate-500 font-medium mb-1">Time Window</label>
                <select name="time_window" class="w-full rounded-lg border-slate-300 text-xs">
                    <option value="all" @selected($filters['time_window'] === 'all')>All Day</option>
                    @foreach($windowsConfig as $wk => $wm)
                        <option value="{{ $wk }}" @selected($filters['time_window'] === $wk)>{{ $wm['label'] }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-slate-500 font-medium mb-1">Level</label>
                <select name="level_name" class="w-full rounded-lg border-slate-300 text-xs">
                    <option value="all" @selected($filters['level_name'] === 'all')>All Levels</option>
                    @foreach($levelsConfig as $lk => $lm)
                        <option value="{{ $lk }}" @selected($filters['level_name'] === $lk)>{{ $lm['label'] }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-slate-500 font-medium mb-1">VWAP Side</label>
                <select name="vwap_side" class="w-full rounded-lg border-slate-300 text-xs">
                    <option value="all" @selected($filters['vwap_side'] === 'all')>Any</option>
                    <option value="above" @selected($filters['vwap_side'] === 'above')>Above VWAP</option>
                    <option value="below" @selected($filters['vwap_side'] === 'below')>Below VWAP</option>
                </select>
            </div>
            <div>
                <label class="block text-slate-500 font-medium mb-1">Touch Count</label>
                <select name="touch_type" class="w-full rounded-lg border-slate-300 text-xs">
                    <option value="all" @selected($filters['touch_type'] === 'all')>All Touches</option>
                    <option value="first" @selected($filters['touch_type'] === 'first')>1st Touch Only</option>
                    <option value="repeat" @selected($filters['touch_type'] === 'repeat')>Repeat (2+)</option>
                </select>
            </div>
            <div>
                <label class="block text-slate-500 font-medium mb-1">Expiry</label>
                <select name="expiry_filter" class="w-full rounded-lg border-slate-300 text-xs">
                    <option value="all" @selected($filters['expiry_filter'] === 'all')>All Days</option>
                    <option value="expiry" @selected($filters['expiry_filter'] === 'expiry')>Expiry Day</option>
                    <option value="non_expiry" @selected($filters['expiry_filter'] === 'non_expiry')>Non-Expiry</option>
                </select>
            </div>
            <div>
                <label class="block text-slate-500 font-medium mb-1">Open Type</label>
                <select name="open_type" class="w-full rounded-lg border-slate-300 text-xs">
                    <option value="all" @selected($filters['open_type'] === 'all')>All</option>
                    @foreach($openTypes as $ot)
                        <option value="{{ $ot }}" @selected($filters['open_type'] === $ot)>{{ $ot }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-slate-500 font-medium mb-1">Market Type</label>
                <select name="market_type" class="w-full rounded-lg border-slate-300 text-xs">
                    <option value="all" @selected($filters['market_type'] === 'all')>All</option>
                    @foreach($marketTypes as $mt)
                        <option value="{{ $mt }}" @selected($filters['market_type'] === $mt)>{{ $mt }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-slate-500 font-medium mb-1">Absorption</label>
                <select name="absorption_filter" class="w-full rounded-lg border-slate-300 text-xs">
                    <option value="all" @selected($filters['absorption_filter'] === 'all')>Ignore (Full 2+ Yr)</option>
                    <option value="available" @selected($filters['absorption_filter'] === 'available')>Has Flow Data</option>
                    <option value="confirmed" @selected($filters['absorption_filter'] === 'confirmed')>Absorption Confirmed</option>
                </select>
            </div>
            <div>
                <label class="block text-slate-500 font-medium mb-1">From</label>
                <input type="date" name="from" value="{{ $filters['from'] }}" class="w-full rounded-lg border-slate-300 text-xs">
            </div>
            <div>
                <label class="block text-slate-500 font-medium mb-1">To</label>
                <input type="date" name="to" value="{{ $filters['to'] }}" class="w-full rounded-lg border-slate-300 text-xs">
            </div>
            <div class="flex items-end gap-2">
                <label class="inline-flex items-center gap-1.5 mb-2 cursor-pointer">
                    <input type="checkbox" name="confirmed_only" value="1" @checked($filters['confirmed_only']) class="rounded border-slate-300">
                    <span>Confirmed Rej</span>
                </label>
                <button type="submit" class="ml-auto px-4 py-1.5 rounded-lg bg-indigo-600 text-white font-semibold hover:bg-indigo-700">
                    Apply
                </button>
            </div>
        </form>

        {{-- 2x2 Matrix Table --}}
        <div class="rounded-xl border border-slate-200 bg-white overflow-hidden">
            <div class="px-4 py-3 border-b border-slate-100 flex items-center justify-between">
                <h2 class="font-semibold text-slate-900">2×2 Breadth Matrix (Separately & Combined)</h2>
                <span class="text-xs text-slate-500">Mode: {{ $filters['mode'] === 'brk' ? 'Breakout' : 'Rejection' }}</span>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full text-xs">
                    <thead class="bg-slate-50 text-slate-600">
                        <tr>
                            <th class="px-4 py-2.5 text-left">Bucket</th>
                            <th class="px-3 py-2.5 text-right">N</th>
                            <th class="px-3 py-2.5 text-right">WR 1:1</th>
                            <th class="px-3 py-2.5 text-right">WR 1:1.5</th>
                            <th class="px-3 py-2.5 text-right">WR 1:2</th>
                            <th class="px-3 py-2.5 text-right">Avg MFE 30m</th>
                            <th class="px-3 py-2.5 text-right">Avg MAE 30m</th>
                            <th class="px-3 py-2.5 text-right">Avg MFE EOD</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($bucketStats as $row)
                            <tr class="hover:bg-slate-50">
                                <td class="px-4 py-2.5 font-medium text-slate-900">{{ $row['label'] }}</td>
                                <td class="px-3 py-2.5 text-right font-mono">{{ number_format($row['n']) }}</td>
                                <td class="px-3 py-2.5 text-right font-mono">{{ $row['wr_1_1'] !== null ? $row['wr_1_1'] . '%' : '—' }}</td>
                                <td class="px-3 py-2.5 text-right font-mono">{{ $row['wr_1_15'] !== null ? $row['wr_1_15'] . '%' : '—' }}</td>
                                <td class="px-3 py-2.5 text-right font-mono">{{ $row['wr_1_2'] !== null ? $row['wr_1_2'] . '%' : '—' }}</td>
                                <td class="px-3 py-2.5 text-right font-mono text-emerald-700">{{ $row['avg_mfe_30m'] !== null ? $row['avg_mfe_30m'] : '—' }}</td>
                                <td class="px-3 py-2.5 text-right font-mono text-rose-700">{{ $row['avg_mae_30m'] !== null ? $row['avg_mae_30m'] : '—' }}</td>
                                <td class="px-3 py-2.5 text-right font-mono text-slate-700">{{ $row['avg_mfe_eod'] !== null ? $row['avg_mfe_eod'] : '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Per-Level Breakdown --}}
        <div class="rounded-xl border border-slate-200 bg-white overflow-hidden">
            <div class="px-4 py-3 border-b border-slate-100">
                <h2 class="font-semibold text-slate-900">Per-Level Breakdown</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full text-xs">
                    <thead class="bg-slate-50 text-slate-600">
                        <tr>
                            <th class="px-4 py-2.5 text-left">Level</th>
                            <th class="px-3 py-2.5 text-right">N</th>
                            <th class="px-3 py-2.5 text-right">WR 1:1</th>
                            <th class="px-3 py-2.5 text-right">WR 1:1.5</th>
                            <th class="px-3 py-2.5 text-right">WR 1:2</th>
                            <th class="px-3 py-2.5 text-right">Avg MFE 30m</th>
                            <th class="px-3 py-2.5 text-right">Avg MAE 30m</th>
                            <th class="px-3 py-2.5 text-right">Avg MFE EOD</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($levelStats as $row)
                            <tr class="hover:bg-slate-50">
                                <td class="px-4 py-2.5 font-medium text-slate-900">{{ $row['label'] }}</td>
                                <td class="px-3 py-2.5 text-right font-mono">{{ number_format($row['n']) }}</td>
                                <td class="px-3 py-2.5 text-right font-mono">{{ $row['wr_1_1'] !== null ? $row['wr_1_1'] . '%' : '—' }}</td>
                                <td class="px-3 py-2.5 text-right font-mono">{{ $row['wr_1_15'] !== null ? $row['wr_1_15'] . '%' : '—' }}</td>
                                <td class="px-3 py-2.5 text-right font-mono">{{ $row['wr_1_2'] !== null ? $row['wr_1_2'] . '%' : '—' }}</td>
                                <td class="px-3 py-2.5 text-right font-mono text-emerald-700">{{ $row['avg_mfe_30m'] !== null ? $row['avg_mfe_30m'] : '—' }}</td>
                                <td class="px-3 py-2.5 text-right font-mono text-rose-700">{{ $row['avg_mae_30m'] !== null ? $row['avg_mae_30m'] : '—' }}</td>
                                <td class="px-3 py-2.5 text-right font-mono text-slate-700">{{ $row['avg_mfe_eod'] !== null ? $row['avg_mfe_eod'] : '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Sample Events --}}
        <div class="rounded-xl border border-slate-200 bg-white overflow-hidden">
            <div class="px-4 py-3 border-b border-slate-100 flex items-center justify-between">
                <h2 class="font-semibold text-slate-900">Recent Matching Events (up to 100)</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full text-xs">
                    <thead class="bg-slate-50 text-slate-600">
                        <tr>
                            <th class="px-3 py-2 text-left">Date</th>
                            <th class="px-3 py-2 text-left">Time</th>
                            <th class="px-3 py-2 text-left">Level</th>
                            <th class="px-3 py-2 text-right">Price</th>
                            <th class="px-3 py-2 text-center">Touch#</th>
                            <th class="px-3 py-2 text-center">Bucket</th>
                            <th class="px-3 py-2 text-center">VWAP</th>
                            <th class="px-3 py-2 text-right">OI Skew%</th>
                            <th class="px-3 py-2 text-center">1:1</th>
                            <th class="px-3 py-2 text-center">1:2</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($recentEvents as $ev)
                            <tr class="hover:bg-slate-50">
                                <td class="px-3 py-2 font-mono">{{ $ev->trade_date?->format('Y-m-d') }}</td>
                                <td class="px-3 py-2 font-mono">{{ $ev->bar_time }}</td>
                                <td class="px-3 py-2 font-medium">{{ $levelsConfig[$ev->level_name]['label'] ?? $ev->level_name }}</td>
                                <td class="px-3 py-2 text-right font-mono">{{ number_format($ev->level_price, 2) }}</td>
                                <td class="px-3 py-2 text-center font-mono">{{ $ev->touch_number }}</td>
                                <td class="px-3 py-2 text-center font-semibold">{{ $ev->confluence_bucket }}</td>
                                <td class="px-3 py-2 text-center uppercase text-[10px]">{{ $ev->vwap_side }}</td>
                                <td class="px-3 py-2 text-right font-mono">{{ $ev->oisq_diff_pct !== null ? number_format($ev->oisq_diff_pct, 1) : '—' }}</td>
                                <td class="px-3 py-2 text-center">{{ $filters['mode'] === 'brk' ? $ev->brk_rr_1_1 : $ev->rej_rr_1_1 }}</td>
                                <td class="px-3 py-2 text-center">{{ $filters['mode'] === 'brk' ? $ev->brk_rr_1_2 : $ev->rej_rr_1_2 }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>
@endsection
