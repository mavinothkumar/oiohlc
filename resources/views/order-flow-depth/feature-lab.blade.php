@extends('layouts.app')

@section('title', 'DOM 30 Feature Research Lab')

@push('styles')
<style>
    body { background-color: #080c15 !important; }
    .custom-scrollbar { scrollbar-width: thin; scrollbar-color: #334155 #080c15; }
    .custom-scrollbar::-webkit-scrollbar { width: 6px; height: 6px; }
    .custom-scrollbar::-webkit-scrollbar-track { background: #080c15; }
    .custom-scrollbar::-webkit-scrollbar-thumb { background: #334155; border-radius: 4px; }
</style>
@endpush

@section('content')
@php
    $meta = $analysis['meta'];
    $cov = $analysis['dom_coverage'];
    $live = $analysis['live_state'];
    $features = $analysis['features'];
    $daily = $analysis['daily_summary'];
    $signals = $analysis['recent_signals'];
@endphp

<div class="w-full px-2 sm:px-4 py-2 space-y-3 text-slate-100 font-sans">

    {{-- Top Control Bar --}}
    <div class="bg-slate-900 border border-slate-800 rounded-xl px-4 py-3 shadow-lg">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center flex-wrap gap-2">
                <a href="{{ route('order-flow-depth.index') }}" class="px-2 py-1 rounded-lg bg-slate-950 border border-slate-700 hover:border-emerald-500 text-slate-300 text-[11px] font-bold">← Nifty DOM</a>
                <a href="{{ route('order-flow-depth.confluence-lab') }}" class="px-2 py-1 rounded-lg bg-slate-950 border border-amber-500/50 hover:border-amber-400 text-amber-300 text-[11px] font-bold">🧪 Confluence Lab</a>
                <a href="{{ route('banknifty-order-flow-depth.index') }}" class="px-2 py-1 rounded-lg bg-slate-950 border border-indigo-500/50 hover:border-indigo-400 text-indigo-300 text-[11px] font-bold">🏦 BNF DOM</a>
                <div>
                    <h1 class="text-base sm:text-lg font-black tracking-tight bg-gradient-to-r from-cyan-300 via-emerald-300 to-amber-300 bg-clip-text text-transparent">
                        🔬 DOM 30 FEATURE RESEARCH LAB
                    </h1>
                    <p class="text-[11px] text-slate-400">
                        Live Watcher &amp; Multi-Day Percentage Backtester · Track Tape &amp; 30-Level Book Features before Production
                    </p>
                </div>
            </div>

            <form method="GET" action="{{ route('order-flow-depth.feature-lab') }}" id="flab-form" class="flex items-center flex-wrap gap-2 text-xs">
                <select name="symbol" onchange="clearDatesAndSubmit()" class="bg-slate-950 border border-slate-700 rounded-lg px-2 py-1 font-bold text-emerald-300 cursor-pointer">
                    <option value="NIFTY" {{ $meta['symbol'] === 'NIFTY' ? 'selected' : '' }}>NIFTY</option>
                    <option value="BANKNIFTY" {{ $meta['symbol'] === 'BANKNIFTY' ? 'selected' : '' }}>BANKNIFTY</option>
                </select>
                <select name="tf" onchange="this.form.submit()" class="bg-slate-950 border border-slate-700 rounded-lg px-2 py-1 font-mono font-bold text-amber-300 cursor-pointer">
                    @foreach([1, 3, 5, 15] as $tfOpt)
                        <option value="{{ $tfOpt }}" {{ (int)$meta['tf'] === $tfOpt ? 'selected' : '' }}>{{ $tfOpt }}m</option>
                    @endforeach
                </select>
                <div class="flex items-center gap-1 bg-slate-950 border border-slate-700 rounded-lg px-2 py-0.5">
                    <span class="text-[10px] text-slate-400 font-bold">FROM</span>
                    <input type="date" name="from_date" id="inp-from" value="{{ $meta['from_date'] }}" max="{{ $todayDate }}" class="bg-transparent text-cyan-300 font-mono font-bold focus:outline-none">
                </div>
                <div class="flex items-center gap-1 bg-slate-950 border border-slate-700 rounded-lg px-2 py-0.5">
                    <span class="text-[10px] text-slate-400 font-bold">TO</span>
                    <input type="date" name="to_date" id="inp-to" value="{{ $meta['to_date'] }}" max="{{ $todayDate }}" class="bg-transparent text-cyan-300 font-mono font-bold focus:outline-none">
                </div>
                <input type="hidden" name="dates" id="inp-dates" value="{{ implode(',', $explicitDates) }}">
                <button type="submit" onclick="document.getElementById('inp-dates').value=''" class="px-3 py-1 rounded-lg bg-cyan-600 hover:bg-cyan-500 text-white font-bold cursor-pointer">
                    Run Range
                </button>
                <select id="auto-refresh-sel" onchange="setFlabRefresh(this.value)" class="bg-slate-950 border border-slate-700 rounded-lg px-2 py-1 text-slate-300 font-bold cursor-pointer">
                    <option value="0">Live: OFF</option>
                    <option value="10000">Live: 10s</option>
                    <option value="30000">Live: 30s</option>
                    <option value="60000">Live: 60s</option>
                </select>
                <button type="button" onclick="exportScorecardCsv()" class="px-2.5 py-1 rounded-lg bg-emerald-700 hover:bg-emerald-600 text-white font-bold cursor-pointer">CSV</button>
                <button type="button" onclick="exportLabJson()" class="px-2.5 py-1 rounded-lg bg-slate-800 hover:bg-slate-700 border border-slate-600 text-slate-200 font-bold cursor-pointer">JSON</button>
            </form>
        </div>

        {{-- Specific Days Quick Picker --}}
        <div class="mt-2.5 pt-2 border-t border-slate-800 space-y-1.5">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2 text-[10.5px] text-slate-400">
                    <span class="uppercase font-bold">Specific Days Picker ({{ $availableMeta->count() }} available):</span>
                    <span class="px-1.5 py-0.5 rounded bg-emerald-950 text-emerald-300 border border-emerald-700/50 font-mono text-[9.5px]">T = Ticks</span>
                    <span class="px-1.5 py-0.5 rounded bg-indigo-950 text-indigo-300 border border-indigo-700/50 font-mono text-[9.5px]">D = DOM 1m</span>
                    <span class="px-1.5 py-0.5 rounded bg-amber-950 text-amber-300 border border-amber-700/50 font-mono text-[9.5px]">X = Expanded DOM 30</span>
                </div>
                <div class="flex items-center gap-1.5 text-[10.5px]">
                    <button type="button" onclick="pickTodayOnly()" class="px-2 py-0.5 rounded bg-slate-950 border border-emerald-500/50 text-emerald-300 hover:border-emerald-400 font-bold cursor-pointer">Today (Live)</button>
                    <button type="button" onclick="applySpecificDates()" class="px-2.5 py-0.5 rounded bg-indigo-600 hover:bg-indigo-500 text-white font-bold cursor-pointer">Apply Checked Days (<span id="checked-cnt">{{ count($explicitDates) }}</span>)</button>
                    <span id="live-poll-status" class="font-mono text-slate-500 ml-1"></span>
                </div>
            </div>
            <div class="flex flex-wrap gap-1.5 max-h-24 overflow-y-auto custom-scrollbar pr-1">
                @foreach($availableMeta as $dm)
                    @php
                        $isChecked = in_array($dm['date'], $selectedDates, true);
                    @endphp
                    <label class="inline-flex items-center gap-1 px-2 py-0.5 rounded border text-[10px] font-mono cursor-pointer transition {{ $isChecked ? 'bg-cyan-950/60 border-cyan-500/70 text-cyan-200' : 'bg-slate-950 border-slate-800 text-slate-400 hover:text-slate-200' }}">
                        <input type="checkbox" class="day-chk accent-cyan-400" value="{{ $dm['date'] }}" {{ $isChecked ? 'checked' : '' }} onchange="updateCheckedCount()">
                        <span>{{ substr($dm['date'], 5) }}</span>
                        @if($dm['has_ticks'])<span class="text-emerald-400 font-bold">T</span>@endif
                        @if($dm['has_dom'])<span class="text-indigo-400 font-bold">D</span>@endif
                        @if($dm['has_expanded'])<span class="text-amber-300 font-bold">X</span>@endif
                    </label>
                @endforeach
            </div>
        </div>
    </div>

    {{-- Top KPI Summary Strip --}}
    <div class="grid grid-cols-2 md:grid-cols-5 gap-2.5">
        <div class="bg-slate-900 border border-slate-800 rounded-xl p-3">
            <div class="text-[10px] uppercase font-bold text-slate-400">Dataset Window</div>
            <div class="text-sm font-mono font-black text-cyan-300 mt-1" id="kpi-range">{{ $meta['from_date'] }} → {{ $meta['to_date'] }}</div>
            <div class="text-[11px] text-slate-400 mt-0.5" id="kpi-days">{{ $meta['valid_days'] }} days · {{ number_format($meta['total_bars']) }} bars ({{ $meta['tf'] }}m)</div>
        </div>
        <div class="bg-slate-900 border border-slate-800 rounded-xl p-3">
            <div class="text-[10px] uppercase font-bold text-slate-400">DOM 30 Data Readiness</div>
            <div class="text-lg font-mono font-black mt-0.5 {{ $cov['ready_columns'] >= 10 ? 'text-emerald-300' : ($cov['ready_columns'] > 0 ? 'text-amber-300' : 'text-rose-300') }}" id="kpi-dom-ready">
                {{ $cov['ready_columns'] }} / {{ $cov['total_columns'] }} cols
            </div>
            <div class="text-[11px] text-slate-400" id="kpi-dom-rows">{{ number_format($cov['total_dom_rows']) }} DOM 1m snapshots</div>
        </div>
        <div class="bg-slate-900 border border-slate-800 rounded-xl p-3">
            <div class="text-[10px] uppercase font-bold text-slate-400">Latest Bar Price</div>
            <div class="text-lg font-mono font-black text-white mt-0.5" id="kpi-price">{{ $live['bar'] ? number_format($live['bar']['price'], 2) : '--' }}</div>
            <div class="text-[11px] text-slate-400 font-mono" id="kpi-time">{{ $live['bar'] ? $live['bar']['date'] . ' ' . $live['bar']['time'] : 'No bar' }}</div>
        </div>
        <div class="bg-slate-900 border border-slate-800 rounded-xl p-3">
            <div class="text-[10px] uppercase font-bold text-slate-400">Latest Bar Tape Metrics</div>
            <div class="text-xs font-mono font-bold text-slate-200 mt-1" id="kpi-tape">
                @if($live['bar'])
                    Δ {{ $live['bar']['delta_pct'] >= 0 ? '+' : '' }}{{ $live['bar']['delta_pct'] }}% · Vol {{ $live['bar']['vol_ratio'] }}× · Imp {{ $live['bar']['imp_ratio'] }}×
                @else
                    --
                @endif
            </div>
            <div class="text-[11px] text-slate-400 font-mono mt-0.5" id="kpi-tape2">
                @if($live['bar'])
                    AvgSz {{ $live['bar']['avg_size'] }} ({{ $live['bar']['sz_ratio'] }}×) · ClosePos {{ $live['bar']['close_pos'] }}%
                @else
                    --
                @endif
            </div>
        </div>
        <div class="bg-slate-900 border border-slate-800 rounded-xl p-3">
            <div class="text-[10px] uppercase font-bold text-slate-400">Last Calculated</div>
            <div class="text-xs font-mono font-bold text-emerald-300 mt-1" id="kpi-updated">{{ $meta['generated_at'] }}</div>
            <div class="text-[11px] text-slate-400 mt-0.5">IST · Pure-data engine</div>
        </div>
    </div>

    {{-- Live Feature Watch Grid --}}
    <div class="bg-slate-900 border border-slate-800 rounded-xl p-3.5 shadow-lg">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-2.5">
            <div>
                <h2 class="text-sm font-black text-slate-100">⚡ LIVE FEATURE WATCH (Latest Bar State)</h2>
                <p class="text-[11px] text-slate-400">Watch in real market hours whether each feature is firing, watching, or waiting for DOM 30 recorder data.</p>
            </div>
            <div class="flex items-center gap-2 text-[10px] font-bold">
                <span class="px-2 py-0.5 rounded bg-emerald-950/70 border border-emerald-500/60 text-emerald-300">FIRING LONG</span>
                <span class="px-2 py-0.5 rounded bg-rose-950/70 border border-rose-500/60 text-rose-300">FIRING SHORT</span>
                <span class="px-2 py-0.5 rounded bg-slate-950 border border-slate-700 text-slate-400">WATCHING</span>
                <span class="px-2 py-0.5 rounded bg-amber-950/40 border border-amber-700/50 text-amber-300">WAITING DATA</span>
            </div>
        </div>
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-2" id="live-watch-grid">
            @foreach($live['features'] as $lf)
                @php
                    $cardCls = match(true) {
                        $lf['state'] === 'FIRING' && $lf['direction'] === 'LONG'  => 'bg-emerald-950/50 border-emerald-500/70',
                        $lf['state'] === 'FIRING' && $lf['direction'] === 'SHORT' => 'bg-rose-950/50 border-rose-500/70',
                        $lf['state'] === 'NO_DATA'                                => 'bg-amber-950/20 border-amber-900/50',
                        default                                                   => 'bg-slate-950/70 border-slate-800',
                    };
                    $badgeCls = match(true) {
                        $lf['state'] === 'FIRING' && $lf['direction'] === 'LONG'  => 'bg-emerald-500/20 text-emerald-300',
                        $lf['state'] === 'FIRING' && $lf['direction'] === 'SHORT' => 'bg-rose-500/20 text-rose-300',
                        $lf['state'] === 'NO_DATA'                                => 'bg-amber-500/15 text-amber-300',
                        default                                                   => 'bg-slate-800 text-slate-400',
                    };
                    $badgeTxt = $lf['state'] === 'FIRING' ? $lf['direction'] : ($lf['state'] === 'NO_DATA' ? 'NO DATA' : 'IDLE');
                @endphp
                <div class="border rounded-lg p-2 {{ $cardCls }}">
                    <div class="flex items-center justify-between gap-1">
                        <span class="text-[11px] font-bold text-slate-200 truncate" title="{{ $lf['short'] }}">{{ $lf['short'] }}</span>
                        <span class="px-1.5 py-0.5 rounded text-[9px] font-mono font-black {{ $badgeCls }}">{{ $badgeTxt }}</span>
                    </div>
                    <div class="text-[10px] text-slate-400 font-mono mt-1 truncate" title="{{ $lf['reading'] }}">{{ $lf['reading'] }}</div>
                </div>
            @endforeach
        </div>
    </div>

    {{-- Feature Percentage Scorecard --}}
    <div class="bg-slate-900 border border-slate-800 rounded-xl p-3.5 shadow-lg">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-2.5">
            <div>
                <h2 class="text-sm font-black text-slate-100">📊 FEATURE PERCENTAGE SCORECARD ({{ $meta['from_date'] }} → {{ $meta['to_date'] }})</h2>
                <p class="text-[11px] text-slate-400">Win Rate %, Avg Points, Median (+15m), Winning Days %, and Edge vs. Naive Delta-Following Baseline.</p>
            </div>
            <div class="flex items-center gap-1.5 text-[11px] font-bold">
                <button type="button" onclick="filterGroup('ALL', this)" class="grp-btn px-2.5 py-1 rounded-lg bg-cyan-600 text-white cursor-pointer">ALL</button>
                <button type="button" onclick="filterGroup('TAPE', this)" class="grp-btn px-2.5 py-1 rounded-lg bg-slate-950 border border-slate-700 text-slate-300 cursor-pointer">TAPE</button>
                <button type="button" onclick="filterGroup('BOOK_30', this)" class="grp-btn px-2.5 py-1 rounded-lg bg-slate-950 border border-slate-700 text-slate-300 cursor-pointer">BOOK 30</button>
                <button type="button" onclick="filterGroup('BASELINE', this)" class="grp-btn px-2.5 py-1 rounded-lg bg-slate-950 border border-slate-700 text-slate-300 cursor-pointer">BASELINE</button>
            </div>
        </div>
        <div class="overflow-x-auto custom-scrollbar">
            <table class="w-full text-left text-[11.5px] border-collapse">
                <thead>
                    <tr class="border-b border-slate-800 text-[10px] uppercase text-slate-400">
                        <th class="py-2 pr-2">Feature / Rule</th>
                        <th class="py-2 px-2 text-center">Src</th>
                        <th class="py-2 px-2 text-center">N</th>
                        <th class="py-2 px-2 text-right">+5m (WR / Avg)</th>
                        <th class="py-2 px-2 text-right">+15m (WR / Avg)</th>
                        <th class="py-2 px-2 text-right">Med 15m</th>
                        <th class="py-2 px-2 text-right">+30m (WR / Avg)</th>
                        <th class="py-2 px-2 text-right">Win Days</th>
                        <th class="py-2 px-2 text-right">Edge vs Base</th>
                        <th class="py-2 pl-2 text-right">L / S (+15m WR)</th>
                    </tr>
                </thead>
                <tbody id="scorecard-tbody" class="divide-y divide-slate-800/70 font-mono">
                    @foreach($features as $f)
                        @php
                            $wr15Cls = $f['wr_15'] === null ? 'text-slate-500' : ($f['wr_15'] >= 55 ? 'text-emerald-300 font-black' : ($f['wr_15'] <= 45 ? 'text-rose-300' : 'text-amber-200'));
                            $edgeCls = $f['edge_wr_15'] === null ? 'text-slate-500' : ($f['edge_wr_15'] > 5 ? 'text-emerald-300 font-black' : ($f['edge_wr_15'] < -2 ? 'text-rose-300' : 'text-slate-300'));
                        @endphp
                        <tr class="feat-row hover:bg-slate-800/40" data-group="{{ $f['group'] }}">
                            <td class="py-2 pr-2 font-sans">
                                <div class="font-bold text-slate-100">{{ $f['name'] }}</div>
                                <div class="text-[10px] text-slate-400">{{ $f['formula'] }}</div>
                            </td>
                            <td class="py-2 px-2 text-center">
                                <span class="px-1.5 py-0.5 rounded text-[9.5px] font-bold {{ $f['data_source'] === 'TAPE' ? 'bg-emerald-950 text-emerald-300 border border-emerald-800/60' : 'bg-indigo-950 text-indigo-300 border border-indigo-800/60' }}">
                                    {{ $f['data_source'] === 'TAPE' ? 'TAPE' : 'DOM30' }}
                                </span>
                            </td>
                            <td class="py-2 px-2 text-center {{ $f['has_data'] ? 'text-slate-200' : 'text-amber-400/70' }}">
                                {{ $f['has_data'] ? $f['n'] : '—' }}
                            </td>
                            <td class="py-2 px-2 text-right text-slate-300">
                                @if($f['wr_5'] !== null){{ $f['wr_5'] }}% / {{ $f['avg_5'] >= 0 ? '+' : '' }}{{ $f['avg_5'] }}p @else <span class="text-slate-600">—</span> @endif
                            </td>
                            <td class="py-2 px-2 text-right {{ $wr15Cls }}">
                                @if($f['wr_15'] !== null){{ $f['wr_15'] }}% / {{ $f['avg_15'] >= 0 ? '+' : '' }}{{ $f['avg_15'] }}p @else <span class="text-amber-500/70 font-sans text-[10px]">Waiting Data</span> @endif
                            </td>
                            <td class="py-2 px-2 text-right {{ $f['med_15'] !== null && $f['med_15'] > 0 ? 'text-emerald-300' : 'text-slate-400' }}">
                                @if($f['med_15'] !== null){{ $f['med_15'] >= 0 ? '+' : '' }}{{ $f['med_15'] }}p @else — @endif
                            </td>
                            <td class="py-2 px-2 text-right text-slate-300">
                                @if($f['wr_30'] !== null){{ $f['wr_30'] }}% / {{ $f['avg_30'] >= 0 ? '+' : '' }}{{ $f['avg_30'] }}p @else <span class="text-slate-600">—</span> @endif
                            </td>
                            <td class="py-2 px-2 text-right">
                                @if($f['win_days_pct'] !== null)
                                    <span class="{{ $f['win_days_pct'] >= 65 ? 'text-emerald-300 font-bold' : 'text-slate-300' }}">
                                        {{ $f['win_days'] }}/{{ $f['active_days'] }} ({{ $f['win_days_pct'] }}%)
                                    </span>
                                @else — @endif
                            </td>
                            <td class="py-2 px-2 text-right {{ $edgeCls }}">
                                @if($f['key'] === 'baseline_follow_delta')
                                    <span class="text-slate-500">REF</span>
                                @elseif($f['edge_wr_15'] !== null)
                                    {{ $f['edge_wr_15'] >= 0 ? '+' : '' }}{{ $f['edge_wr_15'] }}%
                                @else — @endif
                            </td>
                            <td class="py-2 pl-2 text-right text-[10.5px]">
                                @if($f['bull_wr_15'] !== null || $f['bear_wr_15'] !== null)
                                    <span class="text-emerald-300">{{ $f['bull_wr_15'] ?? '-' }}%</span> /
                                    <span class="text-rose-300">{{ $f['bear_wr_15'] ?? '-' }}%</span>
                                @else — @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    {{-- Bottom Split: DOM Column Coverage Audit + Day-by-Day Summary --}}
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-3">
        <div class="lg:col-span-5 bg-slate-900 border border-slate-800 rounded-xl p-3.5 shadow-lg">
            <h2 class="text-sm font-black text-slate-100 mb-1">🗄 DOM 30 Column Fill Audit</h2>
            <p class="text-[11px] text-slate-400 mb-2.5">Verify which columns in <code class="text-cyan-300">order_flow_dom_snapshots_1m</code> are actually being recorded across the selected days.</p>
            <div class="space-y-1.5 max-h-72 overflow-y-auto custom-scrollbar pr-1" id="coverage-list">
                @foreach($cov['columns'] as $c)
                    @php
                        $barColor = $c['pct'] >= 60 ? 'bg-emerald-500' : ($c['pct'] > 0 ? 'bg-amber-500' : 'bg-slate-700');
                    @endphp
                    <div>
                        <div class="flex justify-between text-[11px] font-mono">
                            <span class="text-slate-300">{{ $c['label'] }} <span class="text-slate-500">({{ $c['column'] }})</span></span>
                            <span class="{{ $c['pct'] >= 60 ? 'text-emerald-300' : ($c['pct'] > 0 ? 'text-amber-300' : 'text-rose-400') }} font-bold">{{ $c['pct'] }}%</span>
                        </div>
                        <div class="w-full h-1.5 bg-slate-950 rounded-full overflow-hidden mt-0.5">
                            <div class="h-full {{ $barColor }}" style="width: {{ max(1, $c['pct']) }}%"></div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="lg:col-span-7 bg-slate-900 border border-slate-800 rounded-xl p-3.5 shadow-lg">
            <h2 class="text-sm font-black text-slate-100 mb-1">📅 Day-by-Day Breakdown</h2>
            <p class="text-[11px] text-slate-400 mb-2.5">Quick check for consistency across individual sessions in your selected range.</p>
            <div class="overflow-x-auto max-h-72 overflow-y-auto custom-scrollbar">
                <table class="w-full text-left text-[11px] border-collapse font-mono">
                    <thead class="sticky top-0 bg-slate-900">
                        <tr class="border-b border-slate-800 text-[10px] uppercase text-slate-400">
                            <th class="py-1.5 pr-2">Date</th>
                            <th class="py-1.5 px-2 text-right">Bars</th>
                            <th class="py-1.5 px-2 text-right">Ticks</th>
                            <th class="py-1.5 px-2 text-right">Chg (pts)</th>
                            <th class="py-1.5 px-2 text-right">DOM Bars</th>
                            <th class="py-1.5 px-2 text-right">Effort/Res (W/N)</th>
                            <th class="py-1.5 pl-2 text-right">AvgSz Fade (W/N)</th>
                        </tr>
                    </thead>
                    <tbody id="daily-tbody" class="divide-y divide-slate-800/60">
                        @foreach($daily as $d)
                            <tr class="hover:bg-slate-800/40">
                                <td class="py-1.5 pr-2 text-cyan-300 font-bold">{{ $d['date'] }}</td>
                                <td class="py-1.5 px-2 text-right text-slate-300">{{ $d['bars'] }}</td>
                                <td class="py-1.5 px-2 text-right text-slate-400">{{ number_format($d['ticks']) }}</td>
                                <td class="py-1.5 px-2 text-right {{ $d['chg'] >= 0 ? 'text-emerald-300' : 'text-rose-300' }}">{{ $d['chg'] >= 0 ? '+' : '' }}{{ $d['chg'] }}</td>
                                <td class="py-1.5 px-2 text-right {{ $d['dom_bars'] > 0 ? 'text-indigo-300 font-bold' : 'text-slate-600' }}">{{ $d['dom_bars'] }}</td>
                                <td class="py-1.5 px-2 text-right text-slate-200">{{ $d['er_hits'] > 0 ? $d['er_wins'] . '/' . $d['er_hits'] : '—' }}</td>
                                <td class="py-1.5 pl-2 text-right text-slate-200">{{ $d['sz_hits'] > 0 ? $d['sz_wins'] . '/' . $d['sz_hits'] : '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- Recent Signal Timeline --}}
    <div class="bg-slate-900 border border-slate-800 rounded-xl p-3.5 shadow-lg">
        <h2 class="text-sm font-black text-slate-100 mb-1">🕒 Recent Feature Signals Feed (Latest 100)</h2>
        <p class="text-[11px] text-slate-400 mb-2.5">Inspect individual triggers with the exact metric readings and realized +5m / +15m / +30m price outcomes.</p>
        <div class="overflow-x-auto max-h-96 overflow-y-auto custom-scrollbar">
            <table class="w-full text-left text-[11px] border-collapse font-mono">
                <thead class="sticky top-0 bg-slate-900">
                    <tr class="border-b border-slate-800 text-[10px] uppercase text-slate-400">
                        <th class="py-1.5 pr-2">Date</th>
                        <th class="py-1.5 px-2">Time</th>
                        <th class="py-1.5 px-2">Feature</th>
                        <th class="py-1.5 px-2 text-center">Dir</th>
                        <th class="py-1.5 px-2 text-right">Price</th>
                        <th class="py-1.5 px-2">Reason / Metrics</th>
                        <th class="py-1.5 px-2 text-right">+5m</th>
                        <th class="py-1.5 px-2 text-right">+15m</th>
                        <th class="py-1.5 pl-2 text-right">+30m</th>
                    </tr>
                </thead>
                <tbody id="signals-tbody" class="divide-y divide-slate-800/60">
                    @forelse($signals as $sig)
                        <tr class="hover:bg-slate-800/40">
                            <td class="py-1.5 pr-2 text-slate-400">{{ $sig['date'] }}</td>
                            <td class="py-1.5 px-2 text-cyan-300 font-bold">{{ $sig['time'] }}</td>
                            <td class="py-1.5 px-2 font-sans font-bold text-slate-200">{{ $sig['label'] }}</td>
                            <td class="py-1.5 px-2 text-center">
                                <span class="px-1.5 py-0.5 rounded text-[9.5px] font-black {{ $sig['direction'] === 'LONG' ? 'bg-emerald-950 text-emerald-300' : 'bg-rose-950 text-rose-300' }}">{{ $sig['direction'] }}</span>
                            </td>
                            <td class="py-1.5 px-2 text-right text-slate-200">{{ number_format($sig['price'], 1) }}</td>
                            <td class="py-1.5 px-2 text-slate-400">{{ $sig['reason'] }}</td>
                            <td class="py-1.5 px-2 text-right {{ $sig['fwd_5m'] === null ? 'text-slate-600' : ($sig['fwd_5m'] > 0 ? 'text-emerald-300' : 'text-rose-300') }}">{{ $sig['fwd_5m'] !== null ? ($sig['fwd_5m'] >= 0 ? '+' : '') . $sig['fwd_5m'] : '—' }}</td>
                            <td class="py-1.5 px-2 text-right {{ $sig['fwd_15m'] === null ? 'text-slate-600' : ($sig['fwd_15m'] > 0 ? 'text-emerald-300 font-bold' : 'text-rose-300 font-bold') }}">{{ $sig['fwd_15m'] !== null ? ($sig['fwd_15m'] >= 0 ? '+' : '') . $sig['fwd_15m'] : '—' }}</td>
                            <td class="py-1.5 pl-2 text-right {{ $sig['fwd_30m'] === null ? 'text-slate-600' : ($sig['fwd_30m'] > 0 ? 'text-emerald-300' : 'text-rose-300') }}">{{ $sig['fwd_30m'] !== null ? ($sig['fwd_30m'] >= 0 ? '+' : '') . $sig['fwd_30m'] : '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="py-4 text-center text-slate-500 font-sans">No signals triggered for the selected range.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
let LAB_DATA = @json($analysis);
let refreshTimer = null;
const TODAY_DATE = @json($todayDate);

function clearDatesAndSubmit() {
    document.getElementById('inp-dates').value = '';
    document.getElementById('flab-form').submit();
}

function updateCheckedCount() {
    const cnt = document.querySelectorAll('.day-chk:checked').length;
    document.getElementById('checked-cnt').textContent = cnt;
}

function applySpecificDates() {
    const checked = Array.from(document.querySelectorAll('.day-chk:checked')).map(el => el.value);
    document.getElementById('inp-dates').value = checked.join(',');
    document.getElementById('flab-form').submit();
}

function pickTodayOnly() {
    document.getElementById('inp-from').value = TODAY_DATE;
    document.getElementById('inp-to').value = TODAY_DATE;
    document.getElementById('inp-dates').value = TODAY_DATE;
    document.getElementById('flab-form').submit();
}

function filterGroup(grp, btn) {
    document.querySelectorAll('.grp-btn').forEach(b => {
        b.classList.remove('bg-cyan-600', 'text-white');
        b.classList.add('bg-slate-950', 'border', 'border-slate-700', 'text-slate-300');
    });
    btn.classList.add('bg-cyan-600', 'text-white');
    btn.classList.remove('bg-slate-950', 'border', 'border-slate-700', 'text-slate-300');

    document.querySelectorAll('.feat-row').forEach(row => {
        row.style.display = (grp === 'ALL' || row.dataset.group === grp) ? '' : 'none';
    });
}

function setFlabRefresh(ms) {
    if (refreshTimer) { clearInterval(refreshTimer); refreshTimer = null; }
    const val = parseInt(ms, 10) || 0;
    const statusEl = document.getElementById('live-poll-status');
    if (val <= 0) { statusEl.textContent = ''; return; }
    statusEl.textContent = `Polling every ${val/1000}s`;
    refreshTimer = setInterval(pollLabData, val);
}

async function pollLabData() {
    const statusEl = document.getElementById('live-poll-status');
    const qs = new URLSearchParams(new FormData(document.getElementById('flab-form'))).toString();
    try {
        statusEl.textContent = 'Refreshing...';
        const res = await fetch(`{{ route('api.order-flow.feature-lab.data') }}?${qs}`);
        const json = await res.json();
        if (json.success && json.data) {
            LAB_DATA = json.data;
            renderUpdatedLab(json.data);
            statusEl.textContent = `Live @ ${json.data.meta.generated_at.slice(11)}`;
        }
    } catch (e) {
        statusEl.textContent = 'Poll error';
    }
}

function fmtSigned(v, suffix = '') {
    if (v === null || v === undefined) return '—';
    return (v >= 0 ? '+' : '') + v + suffix;
}

function renderUpdatedLab(data) {
    const m = data.meta, cov = data.dom_coverage, live = data.live_state;
    document.getElementById('kpi-range').textContent = `${m.from_date} → ${m.to_date}`;
    document.getElementById('kpi-days').textContent = `${m.valid_days} days · ${m.total_bars.toLocaleString()} bars (${m.tf}m)`;
    document.getElementById('kpi-dom-ready').textContent = `${cov.ready_columns} / ${cov.total_columns} cols`;
    document.getElementById('kpi-dom-rows').textContent = `${cov.total_dom_rows.toLocaleString()} DOM 1m snapshots`;
    document.getElementById('kpi-updated').textContent = m.generated_at;
    if (live.bar) {
        document.getElementById('kpi-price').textContent = Number(live.bar.price).toFixed(2);
        document.getElementById('kpi-time').textContent = `${live.bar.date} ${live.bar.time}`;
        document.getElementById('kpi-tape').textContent = `Δ ${fmtSigned(live.bar.delta_pct, '%')} · Vol ${live.bar.vol_ratio}× · Imp ${live.bar.imp_ratio}×`;
        document.getElementById('kpi-tape2').textContent = `AvgSz ${live.bar.avg_size} (${live.bar.sz_ratio}×) · ClosePos ${live.bar.close_pos}%`;
    }
    const grid = document.getElementById('live-watch-grid');
    grid.innerHTML = live.features.map(lf => {
        const isLong = lf.state === 'FIRING' && lf.direction === 'LONG';
        const isShort = lf.state === 'FIRING' && lf.direction === 'SHORT';
        const isNo = lf.state === 'NO_DATA';
        const cardCls = isLong ? 'bg-emerald-950/50 border-emerald-500/70' : (isShort ? 'bg-rose-950/50 border-rose-500/70' : (isNo ? 'bg-amber-950/20 border-amber-900/50' : 'bg-slate-950/70 border-slate-800'));
        const badgeCls = isLong ? 'bg-emerald-500/20 text-emerald-300' : (isShort ? 'bg-rose-500/20 text-rose-300' : (isNo ? 'bg-amber-500/15 text-amber-300' : 'bg-slate-800 text-slate-400'));
        const badgeTxt = lf.state === 'FIRING' ? lf.direction : (isNo ? 'NO DATA' : 'IDLE');
        return `<div class="border rounded-lg p-2 ${cardCls}">
            <div class="flex items-center justify-between gap-1">
                <span class="text-[11px] font-bold text-slate-200 truncate">${lf.short}</span>
                <span class="px-1.5 py-0.5 rounded text-[9px] font-mono font-black ${badgeCls}">${badgeTxt}</span>
            </div>
            <div class="text-[10px] text-slate-400 font-mono mt-1 truncate">${lf.reading}</div>
        </div>`;
    }).join('');
}

function exportLabJson() {
    const blob = new Blob([JSON.stringify(LAB_DATA, null, 2)], { type: 'application/json' });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = `dom-feature-lab-${LAB_DATA.meta.symbol}-${LAB_DATA.meta.from_date}-to-${LAB_DATA.meta.to_date}.json`;
    a.click();
}

function exportScorecardCsv() {
    const headers = ['Feature','Group','Source','N','WR_5m','Avg_5m','WR_15m','Avg_15m','Med_15m','WR_30m','Avg_30m','WinDays','ActiveDays','WinDaysPct','Edge_WR_15m','Long_WR_15m','Short_WR_15m'];
    const rows = LAB_DATA.features.map(f => [
        `"${f.name.replace(/"/g, '""')}"`, f.group, f.data_source, f.n,
        f.wr_5 ?? '', f.avg_5 ?? '', f.wr_15 ?? '', f.avg_15 ?? '', f.med_15 ?? '',
        f.wr_30 ?? '', f.avg_30 ?? '', f.win_days, f.active_days, f.win_days_pct ?? '',
        f.edge_wr_15 ?? '', f.bull_wr_15 ?? '', f.bear_wr_15 ?? ''
    ].join(','));
    const csv = [headers.join(','), ...rows].join('\n');
    const blob = new Blob([csv], { type: 'text/csv' });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = `dom-feature-scorecard-${LAB_DATA.meta.symbol}-${LAB_DATA.meta.from_date}-to-${LAB_DATA.meta.to_date}.csv`;
    a.click();
}
</script>
@endpush
