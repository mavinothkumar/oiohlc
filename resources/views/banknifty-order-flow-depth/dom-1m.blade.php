@extends('layouts.app')

@section('title', 'BANK NIFTY 1-Minute 30-DOM Snapshot Explorer')

@push('styles')
<style>
    body {
        background-color: #0b0f19 !important;
    }
    .custom-scrollbar {
        scrollbar-width: thin;
        scrollbar-color: #334155 #0b0f19;
    }
    .custom-scrollbar::-webkit-scrollbar {
        width: 6px;
        height: 6px;
    }
    .custom-scrollbar::-webkit-scrollbar-track {
        background: #090d16;
    }
    .custom-scrollbar::-webkit-scrollbar-thumb {
        background: #334155;
        border-radius: 4px;
    }
</style>
@endpush

@section('content')
<div class="w-full px-2 sm:px-4 py-2 space-y-3 text-slate-100 font-sans">

    {{-- Header & Controls --}}
    <div class="bg-slate-900 border border-slate-800 rounded-xl px-4 py-3 shadow-lg">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center flex-wrap gap-3">
                <a href="{{ route('banknifty-order-flow-depth.index') }}" class="px-2.5 py-1 rounded-lg bg-slate-950 border border-indigo-500/50 hover:border-indigo-400 text-indigo-300 hover:text-white text-xs font-bold transition">
                    ← Bank Nifty Live
                </a>
                <a href="{{ route('order-flow-depth.confluence', ['date' => $selectedDate]) }}" class="px-2.5 py-1 rounded-lg bg-amber-950/60 border border-amber-500/50 hover:border-amber-400 text-amber-200 hover:text-white text-xs font-bold transition">
                    ⚖️ Nifty vs BNF
                </a>
                <div>
                    <h1 class="text-base sm:text-lg font-black tracking-tight bg-gradient-to-r from-indigo-400 via-amber-300 to-cyan-300 bg-clip-text text-transparent">
                        🏦 BANK NIFTY 1-Minute 30-DOM Data
                    </h1>
                    <p class="text-[11px] text-slate-400">
                        Consolidated minute-by-minute order book depth, walls, OHLC, delta, big bubbles, whales, icebergs & spoofs
                    </p>
                </div>
            </div>

            <form method="GET" action="{{ route('banknifty-order-flow-depth.dom-1m') }}" class="flex items-center flex-wrap gap-2">
                <div class="flex items-center gap-1.5 bg-slate-950 border border-indigo-500/40 rounded-lg px-2.5 py-1">
                    <span class="text-[10px] uppercase font-bold text-slate-400">Symbol:</span>
                    <span class="text-xs font-black text-indigo-300">BANKNIFTY</span>
                </div>
                <div class="flex items-center gap-1.5 bg-slate-950 border border-slate-700 rounded-lg px-2.5 py-1">
                    <span class="text-[10px] uppercase font-bold text-slate-400">Date:</span>
                    <input type="date" name="date" value="{{ $selectedDate }}" max="{{ $todayDate }}" onchange="this.form.submit()" class="bg-transparent text-xs font-mono font-bold text-cyan-300 focus:outline-none cursor-pointer">
                </div>
                <button type="submit" class="px-3 py-1 rounded-lg bg-cyan-600 hover:bg-cyan-500 text-white text-xs font-bold transition cursor-pointer">
                    Load Day
                </button>
                <button type="button" onclick="exportDomCsv()" class="px-3 py-1 rounded-lg bg-emerald-700 hover:bg-emerald-600 text-white text-xs font-bold transition cursor-pointer">
                    ⬇ Export CSV
                </button>
            </form>
        </div>

        {{-- Available Days Quick Jump Pills --}}
        <div class="mt-3 pt-2.5 border-t border-slate-800 flex items-center flex-wrap gap-1.5">
            <span class="text-[10px] uppercase font-bold text-slate-400 mr-1">Available Days ({{ $availableDates->count() }}):</span>
            @forelse($availableDates as $d)
                @php
                    $dStr = \Carbon\Carbon::parse($d->trade_date)->toDateString();
                    $isActive = $dStr === $selectedDate;
                    $hasDepth = ((int) $d->depth_rows) > 0;
                @endphp
                <a href="{{ route('banknifty-order-flow-depth.dom-1m', ['date' => $dStr]) }}"
                   class="px-2 py-0.5 rounded-md border text-[11px] font-mono font-bold flex items-center gap-1.5 transition {{ $isActive ? 'bg-cyan-600/25 border-cyan-400 text-cyan-200' : 'bg-slate-950 border-slate-800 text-slate-300 hover:border-slate-600' }}"
                   title="{{ $d->first_min }} → {{ $d->last_min }} | {{ $d->depth_rows }}/{{ $d->row_count }} rows with full depth">
                    <span class="h-1.5 w-1.5 rounded-full {{ $hasDepth ? 'bg-emerald-400' : 'bg-amber-500' }}"></span>
                    <span>{{ $dStr }}</span>
                    <span class="text-[10px] opacity-75">({{ $d->row_count }})</span>
                </a>
            @empty
                <span class="text-xs text-slate-500">No 1-minute DOM snapshots stored yet.</span>
            @endforelse
            <span class="ml-auto text-[10px] text-slate-500 hidden md:inline">
                <span class="inline-block h-1.5 w-1.5 rounded-full bg-emerald-400 mr-1"></span>Has 30-Depth Book
                <span class="inline-block h-1.5 w-1.5 rounded-full bg-amber-500 ml-2 mr-1"></span>Price/Delta Only
            </span>
        </div>
    </div>

    {{-- Day KPI Summary Strip --}}
    <div class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-8 gap-2">
        <div class="bg-slate-900 border border-slate-800 rounded-lg px-3 py-2">
            <div class="text-[10px] uppercase font-bold text-slate-400">Minutes</div>
            <div class="text-sm font-black font-mono text-white">{{ number_format($summary['total_rows']) }}</div>
            <div class="text-[10px] text-slate-500 font-mono">{{ $summary['first_min'] ?? '--' }} → {{ $summary['last_min'] ?? '--' }}</div>
        </div>
        <div class="bg-slate-900 border border-slate-800 rounded-lg px-3 py-2">
            <div class="text-[10px] uppercase font-bold text-slate-400">With 30-Depth</div>
            <div class="text-sm font-black font-mono {{ $summary['depth_rows'] > 0 ? 'text-emerald-400' : 'text-amber-400' }}">{{ number_format($summary['depth_rows']) }}</div>
            <div class="text-[10px] text-slate-500">Avg OBI: <span class="font-mono text-slate-300">{{ number_format($summary['avg_obi'], 2) }}x</span></div>
        </div>
        <div class="bg-slate-900 border border-slate-800 rounded-lg px-3 py-2">
            <div class="text-[10px] uppercase font-bold text-slate-400">Cum Buy / Sell</div>
            <div class="text-xs font-black font-mono text-emerald-400">+{{ number_format($summary['cum_buy_last']) }}</div>
            <div class="text-xs font-black font-mono text-rose-400">-{{ number_format($summary['cum_sell_last']) }}</div>
        </div>
        <div class="bg-slate-900 border border-slate-800 rounded-lg px-3 py-2">
            <div class="text-[10px] uppercase font-bold text-slate-400">1m Sum Delta</div>
            @php $netSum = $summary['min_buy_sum'] - $summary['min_sell_sum']; @endphp
            <div class="text-sm font-black font-mono {{ $netSum >= 0 ? 'text-emerald-400' : 'text-rose-400' }}">
                {{ $netSum >= 0 ? '+' : '' }}{{ number_format($netSum) }}
            </div>
            <div class="text-[10px] text-slate-500 font-mono">B:{{ number_format($summary['min_buy_sum']) }}</div>
        </div>
        <div class="bg-slate-900 border border-slate-800 rounded-lg px-3 py-2">
            <div class="text-[10px] uppercase font-bold text-slate-400">Big Buy (≥1.8k)</div>
            <div class="text-sm font-black font-mono text-emerald-300">{{ number_format($summary['big_buy_qty']) }}</div>
            <div class="text-[10px] text-slate-500">{{ number_format($summary['big_buy_count']) }} prints</div>
        </div>
        <div class="bg-slate-900 border border-slate-800 rounded-lg px-3 py-2">
            <div class="text-[10px] uppercase font-bold text-slate-400">Big Sell (≥1.8k)</div>
            <div class="text-sm font-black font-mono text-rose-300">{{ number_format($summary['big_sell_qty']) }}</div>
            <div class="text-[10px] text-slate-500">{{ number_format($summary['big_sell_count']) }} prints</div>
        </div>
        <div class="bg-slate-900 border border-slate-800 rounded-lg px-3 py-2">
            <div class="text-[10px] uppercase font-bold text-slate-400">Whales (≥8k)</div>
            <div class="text-xs font-black font-mono text-emerald-300">B: {{ number_format($summary['whale_buy_qty']) }}</div>
            <div class="text-xs font-black font-mono text-rose-300">S: {{ number_format($summary['whale_sell_qty']) }}</div>
        </div>
        <div class="bg-slate-900 border border-slate-800 rounded-lg px-3 py-2">
            <div class="text-[10px] uppercase font-bold text-slate-400">Ice / Spoof / Sig</div>
            <div class="text-sm font-black font-mono text-cyan-300">{{ $summary['iceberg_sum'] }} / {{ $summary['spoof_sum'] }}</div>
            <div class="text-[10px] text-amber-300">{{ $summary['wall_signal_rows'] }} wall setups</div>
        </div>
    </div>

    {{-- Table Filter Bar --}}
    <div class="bg-slate-900 border border-slate-800 rounded-xl overflow-hidden shadow-lg">
        <div class="px-3 py-2 border-b border-slate-800 flex flex-wrap items-center gap-2 text-xs">
            <input type="text" id="dom-search" oninput="applyDomFilters()" placeholder="Filter time (e.g. 10:3) or signal..."
                   class="bg-slate-950 border border-slate-700 rounded-lg px-2.5 py-1 text-xs text-slate-200 focus:outline-none focus:border-cyan-500 w-56">
            <label class="flex items-center gap-1.5 cursor-pointer text-slate-300 px-2 py-1 rounded bg-slate-950 border border-slate-800">
                <input type="checkbox" id="flt-depth-only" onchange="applyDomFilters()" class="accent-emerald-500">
                <span>Depth Only</span>
            </label>
            <label class="flex items-center gap-1.5 cursor-pointer text-slate-300 px-2 py-1 rounded bg-slate-950 border border-slate-800">
                <input type="checkbox" id="flt-signal-only" onchange="applyDomFilters()" class="accent-amber-500">
                <span>Wall Setups</span>
            </label>
            <label class="flex items-center gap-1.5 cursor-pointer text-slate-300 px-2 py-1 rounded bg-slate-950 border border-slate-800">
                <input type="checkbox" id="flt-liq-only" onchange="applyDomFilters()" class="accent-cyan-500">
                <span>Iceberg / Spoof</span>
            </label>
            <label class="flex items-center gap-1.5 cursor-pointer text-slate-300 px-2 py-1 rounded bg-slate-950 border border-slate-800">
                <input type="checkbox" id="flt-bubble-only" onchange="applyDomFilters()" class="accent-rose-500">
                <span>Big Bubbles (≥1.8k)</span>
            </label>
            <button type="button" id="btn-sort-dir" onclick="toggleSortOrder()" class="ml-auto px-2.5 py-1 rounded bg-slate-950 border border-slate-700 hover:border-cyan-500 text-slate-200 font-bold cursor-pointer">
                Sort: Time ASC ↑
            </button>
            <span id="visible-count" class="text-[11px] font-mono text-slate-400">
                Showing {{ $snapshots->count() }} / {{ $snapshots->count() }}
            </span>
        </div>

        {{-- 1-Minute Data Table --}}
        <div class="overflow-x-auto max-h-[72vh] custom-scrollbar">
            <table class="w-full text-left border-collapse text-[11px] font-mono" id="dom-1m-table">
                <thead class="sticky top-0 z-10 bg-slate-950 text-slate-300 uppercase text-[10px] border-b border-slate-700">
                    <tr>
                        <th class="px-2 py-2 whitespace-nowrap">Time</th>
                        <th class="px-2 py-2 whitespace-nowrap">Src</th>
                        <th class="px-2 py-2 text-right whitespace-nowrap">LTP / Spot</th>
                        <th class="px-2 py-2 text-right whitespace-nowrap">1m OHLC</th>
                        <th class="px-2 py-2 text-right whitespace-nowrap">ATP</th>
                        <th class="px-2 py-2 text-right whitespace-nowrap">Bid / Ask (Spr)</th>
                        <th class="px-2 py-2 text-right whitespace-nowrap">Micro</th>
                        <th class="px-2 py-2 text-right whitespace-nowrap">1m Buy / Sell</th>
                        <th class="px-2 py-2 text-right whitespace-nowrap">1m Delta</th>
                        <th class="px-2 py-2 text-right whitespace-nowrap">Big (≥1.8k)</th>
                        <th class="px-2 py-2 text-right whitespace-nowrap">Whale (≥8k)</th>
                        <th class="px-2 py-2 text-right whitespace-nowrap">Cum Delta / CVD</th>
                        <th class="px-2 py-2 text-right whitespace-nowrap">Depth (Lvls)</th>
                        <th class="px-2 py-2 text-right whitespace-nowrap">TBQ / TSQ</th>
                        <th class="px-2 py-2 text-right whitespace-nowrap">OBI (5/10/20/30)</th>
                        <th class="px-2 py-2 whitespace-nowrap">Top Bid / Ask Walls</th>
                        <th class="px-2 py-2 text-center whitespace-nowrap">Ice/Spf</th>
                        <th class="px-2 py-2 whitespace-nowrap">Signal</th>
                        <th class="px-2 py-2 text-center whitespace-nowrap">Book</th>
                    </tr>
                </thead>
                <tbody id="dom-1m-tbody" class="divide-y divide-slate-800/70">
                    @forelse($snapshots as $idx => $s)
                        @php
                            $hasDepth = ($s->total_bid_depth ?? 0) > 0 && ($s->total_ask_depth ?? 0) > 0;
                            $hasSignal = !empty($s->wall_setup_signal);
                            $hasLiq = (($s->iceberg_count ?? 0) + ($s->spoof_count ?? 0)) > 0;
                            $hasBubble = (($s->min_big_buy_count ?? 0) + ($s->min_big_sell_count ?? 0)) > 0;
                            $bidWalls = is_array($s->top_bid_walls_json) ? $s->top_bid_walls_json : [];
                            $askWalls = is_array($s->top_ask_walls_json) ? $s->top_ask_walls_json : [];
                            $topBw = $bidWalls[0] ?? null;
                            $topAw = $askWalls[0] ?? null;
                        @endphp
                        <tr class="dom-row hover:bg-slate-800/60 transition"
                            data-idx="{{ $idx }}"
                            data-time="{{ $s->minute_time }}"
                            data-signal="{{ strtolower((string) ($s->wall_setup_signal . ' ' . $s->wall_setup_reason)) }}"
                            data-has-depth="{{ $hasDepth ? '1' : '0' }}"
                            data-has-signal="{{ $hasSignal ? '1' : '0' }}"
                            data-has-liq="{{ $hasLiq ? '1' : '0' }}"
                            data-has-bubble="{{ $hasBubble ? '1' : '0' }}">
                            <td class="px-2 py-1.5 font-black text-cyan-300 whitespace-nowrap">{{ $s->minute_time }}</td>
                            <td class="px-2 py-1.5 whitespace-nowrap">
                                <span class="px-1 py-0.5 rounded text-[9px] font-bold {{ ($s->source ?? 'BROWSER') === 'HEADLESS_DAEMON' ? 'bg-purple-500/20 text-purple-300 border border-purple-500/40' : 'bg-slate-800 text-slate-300 border border-slate-700' }}">
                                    {{ ($s->source ?? 'BROWSER') === 'HEADLESS_DAEMON' ? 'DAEMON' : 'WEB' }}
                                </span>
                            </td>
                            <td class="px-2 py-1.5 text-right whitespace-nowrap">
                                <div class="text-white font-bold">{{ number_format((float) $s->ltp, 2) }}</div>
                                @if($s->index_ltp)
                                    <div class="text-[9.5px] text-slate-500">{{ number_format((float) $s->index_ltp, 1) }}</div>
                                @endif
                            </td>
                            <td class="px-2 py-1.5 text-right whitespace-nowrap text-[10px]">
                                @if($s->open_price)
                                    <span class="text-slate-400">{{ number_format((float) $s->open_price, 1) }}</span> /
                                    <span class="text-emerald-400">{{ number_format((float) $s->high_price, 1) }}</span> /
                                    <span class="text-rose-400">{{ number_format((float) $s->low_price, 1) }}</span> /
                                    <span class="text-white">{{ number_format((float) $s->close_price, 1) }}</span>
                                @else
                                    <span class="text-slate-600">--</span>
                                @endif
                            </td>
                            <td class="px-2 py-1.5 text-right whitespace-nowrap text-slate-300">
                                {{ $s->atp ? number_format((float) $s->atp, 2) : '--' }}
                            </td>
                            <td class="px-2 py-1.5 text-right whitespace-nowrap">
                                @if($s->best_bid || $s->best_ask)
                                    <span class="text-emerald-400">{{ $s->best_bid ? number_format((float) $s->best_bid, 1) : '--' }}</span>
                                    <span class="text-slate-600">/</span>
                                    <span class="text-rose-400">{{ $s->best_ask ? number_format((float) $s->best_ask, 1) : '--' }}</span>
                                    <span class="text-[9.5px] text-amber-300">({{ number_format((float) $s->spread, 2) }})</span>
                                @else
                                    <span class="text-slate-600">--</span>
                                @endif
                            </td>
                            <td class="px-2 py-1.5 text-right whitespace-nowrap text-amber-200">
                                {{ $s->micro_price ? number_format((float) $s->micro_price, 2) : '--' }}
                            </td>
                            <td class="px-2 py-1.5 text-right whitespace-nowrap">
                                <span class="text-emerald-400">{{ number_format((int) $s->min_buy_qty) }}</span>
                                <span class="text-slate-600">/</span>
                                <span class="text-rose-400">{{ number_format((int) $s->min_sell_qty) }}</span>
                                @if(($s->min_buy_trades ?? 0) + ($s->min_sell_trades ?? 0) > 0)
                                    <div class="text-[9.5px] text-slate-500">{{ (int) $s->min_buy_trades }}t / {{ (int) $s->min_sell_trades }}t</div>
                                @endif
                            </td>
                            <td class="px-2 py-1.5 text-right whitespace-nowrap font-bold {{ (int) $s->min_net_delta >= 0 ? 'text-emerald-400' : 'text-rose-400' }}">
                                {{ (int) $s->min_net_delta >= 0 ? '+' : '' }}{{ number_format((int) $s->min_net_delta) }}
                            </td>
                            <td class="px-2 py-1.5 text-right whitespace-nowrap text-[10px]">
                                @if($hasBubble)
                                    <div class="text-emerald-300">B:{{ number_format((int) $s->min_big_buy_qty) }} ({{ (int) $s->min_big_buy_count }})</div>
                                    <div class="text-rose-300">S:{{ number_format((int) $s->min_big_sell_qty) }} ({{ (int) $s->min_big_sell_count }})</div>
                                @else
                                    <span class="text-slate-600">--</span>
                                @endif
                            </td>
                            <td class="px-2 py-1.5 text-right whitespace-nowrap text-[10px]">
                                @if(($s->min_whale_buy_qty ?? 0) + ($s->min_whale_sell_qty ?? 0) > 0)
                                    <div class="text-emerald-300 font-bold">B:{{ number_format((int) $s->min_whale_buy_qty) }}</div>
                                    <div class="text-rose-300 font-bold">S:{{ number_format((int) $s->min_whale_sell_qty) }}</div>
                                @else
                                    <span class="text-slate-600">--</span>
                                @endif
                            </td>
                            <td class="px-2 py-1.5 text-right whitespace-nowrap">
                                <div class="font-bold {{ (int) $s->cum_net_delta >= 0 ? 'text-emerald-400' : 'text-rose-400' }}">
                                    {{ (int) $s->cum_net_delta >= 0 ? '+' : '' }}{{ number_format((int) $s->cum_net_delta) }}
                                </div>
                                <div class="text-[9.5px] text-slate-500">CVD: {{ number_format((int) $s->cvd) }}</div>
                            </td>
                            <td class="px-2 py-1.5 text-right whitespace-nowrap">
                                @if($hasDepth)
                                    <div>
                                        <span class="text-emerald-400">{{ number_format((int) $s->total_bid_depth) }}</span>
                                        <span class="text-slate-600">/</span>
                                        <span class="text-rose-400">{{ number_format((int) $s->total_ask_depth) }}</span>
                                    </div>
                                    <div class="text-[9.5px] text-slate-500">{{ (int) $s->bid_levels_count }}/{{ (int) $s->ask_levels_count }} lvls</div>
                                @else
                                    <span class="text-slate-600">0 / 0</span>
                                @endif
                            </td>
                            <td class="px-2 py-1.5 text-right whitespace-nowrap text-[10px]">
                                @if(($s->tbq ?? 0) > 0 || ($s->tsq ?? 0) > 0)
                                    <div class="text-emerald-300">{{ number_format((int) $s->tbq) }}</div>
                                    <div class="text-rose-300">{{ number_format((int) $s->tsq) }}</div>
                                @else
                                    <span class="text-slate-600">--</span>
                                @endif
                            </td>
                            <td class="px-2 py-1.5 text-right whitespace-nowrap">
                                <div class="font-bold {{ (float) $s->obi_ratio >= 1.2 ? 'text-emerald-400' : ((float) $s->obi_ratio <= 0.8 ? 'text-rose-400' : 'text-slate-300') }}">
                                    {{ number_format((float) $s->obi_ratio, 2) }}x
                                </div>
                                @if($s->obi_5 !== null || $s->obi_30 !== null)
                                    <div class="text-[9.5px] text-slate-500">
                                        {{ $s->obi_5 !== null ? number_format((float) $s->obi_5, 1) : '-' }}/{{ $s->obi_10 !== null ? number_format((float) $s->obi_10, 1) : '-' }}/{{ $s->obi_20 !== null ? number_format((float) $s->obi_20, 1) : '-' }}/{{ $s->obi_30 !== null ? number_format((float) $s->obi_30, 1) : '-' }}
                                    </div>
                                @endif
                            </td>
                            <td class="px-2 py-1.5 whitespace-nowrap text-[10px]">
                                @if($topBw || $topAw)
                                    @if($topBw)
                                        <div class="text-emerald-300">B: {{ $topBw['price'] ?? '-' }} × {{ number_format((int) ($topBw['qty'] ?? 0)) }}</div>
                                    @endif
                                    @if($topAw)
                                        <div class="text-rose-300">A: {{ $topAw['price'] ?? '-' }} × {{ number_format((int) ($topAw['qty'] ?? 0)) }}</div>
                                    @endif
                                @else
                                    <span class="text-slate-600">--</span>
                                @endif
                            </td>
                            <td class="px-2 py-1.5 text-center whitespace-nowrap">
                                <span class="{{ (int) $s->iceberg_count > 0 ? 'text-cyan-300 font-bold' : 'text-slate-600' }}">{{ (int) $s->iceberg_count }}</span>
                                <span class="text-slate-600">/</span>
                                <span class="{{ (int) $s->spoof_count > 0 ? 'text-amber-300 font-bold' : 'text-slate-600' }}">{{ (int) $s->spoof_count }}</span>
                            </td>
                            <td class="px-2 py-1.5 whitespace-nowrap max-w-[180px] truncate" title="{{ $s->wall_setup_reason }}">
                                @if($hasSignal)
                                    <span class="px-1.5 py-0.5 rounded bg-amber-500/20 border border-amber-500/40 text-amber-300 text-[10px] font-bold">
                                        {{ $s->wall_setup_signal }}
                                    </span>
                                @else
                                    <span class="text-slate-600">--</span>
                                @endif
                            </td>
                            <td class="px-2 py-1.5 text-center whitespace-nowrap">
                                <button type="button" onclick="openBookModal({{ $idx }})" class="px-2 py-0.5 rounded bg-slate-800 hover:bg-cyan-600 text-slate-200 hover:text-white border border-slate-700 text-[10px] font-bold cursor-pointer transition">
                                    View
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="19" class="px-4 py-10 text-center text-slate-500 text-sm">
                                No 1-minute DOM snapshots found for <strong class="text-slate-300">{{ $selectedDate }}</strong>.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

{{-- Raw 30-Depth Ladder Modal --}}
<div id="book-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/75 p-4 backdrop-blur-sm">
    <div class="bg-slate-900 border border-slate-700 rounded-xl w-full max-w-4xl max-h-[88vh] flex flex-col shadow-2xl">
        <div class="px-4 py-3 border-b border-slate-800 flex items-center justify-between">
            <div>
                <h2 class="text-sm font-black text-cyan-300" id="book-modal-title">30-Depth Snapshot</h2>
                <p class="text-[11px] text-slate-400 font-mono" id="book-modal-sub"></p>
            </div>
            <button type="button" onclick="closeBookModal()" class="px-2.5 py-1 rounded bg-slate-800 hover:bg-rose-600 text-slate-300 hover:text-white text-xs font-bold cursor-pointer">
                ✕ Close
            </button>
        </div>
        <div class="p-4 overflow-y-auto custom-scrollbar space-y-3 flex-1">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                <div class="bg-slate-950 border border-emerald-900/50 rounded-lg overflow-hidden">
                    <div class="px-3 py-1.5 bg-emerald-950/40 text-emerald-300 text-xs font-bold">Bids (Support)</div>
                    <table class="w-full text-[11px] font-mono">
                        <thead class="text-slate-400 text-[10px] border-b border-slate-800">
                            <tr>
                                <th class="px-2 py-1 text-left">#</th>
                                <th class="px-2 py-1 text-right">Price</th>
                                <th class="px-2 py-1 text-right">Qty</th>
                                <th class="px-2 py-1 text-right">Orders</th>
                            </tr>
                        </thead>
                        <tbody id="modal-bids-body" class="divide-y divide-slate-800/50"></tbody>
                    </table>
                </div>
                <div class="bg-slate-950 border border-rose-900/50 rounded-lg overflow-hidden">
                    <div class="px-3 py-1.5 bg-rose-950/40 text-rose-300 text-xs font-bold">Asks (Resistance)</div>
                    <table class="w-full text-[11px] font-mono">
                        <thead class="text-slate-400 text-[10px] border-b border-slate-800">
                            <tr>
                                <th class="px-2 py-1 text-left">#</th>
                                <th class="px-2 py-1 text-right">Price</th>
                                <th class="px-2 py-1 text-right">Qty</th>
                                <th class="px-2 py-1 text-right">Orders</th>
                            </tr>
                        </thead>
                        <tbody id="modal-asks-body" class="divide-y divide-slate-800/50"></tbody>
                    </table>
                </div>
            </div>
            <div class="bg-slate-950 border border-slate-800 rounded-lg p-3">
                <div class="text-[10px] uppercase font-bold text-slate-400 mb-1">Meta / Stacks / Signal</div>
                <pre id="modal-meta-json" class="text-[11px] font-mono text-slate-300 whitespace-pre-wrap break-all"></pre>
            </div>
        </div>
    </div>
</div>

<script>
    const DOM_ROWS = @json($snapshots->values());
    let sortAsc = true;

    function applyDomFilters() {
        const q = (document.getElementById('dom-search')?.value || '').trim().toLowerCase();
        const depthOnly = document.getElementById('flt-depth-only')?.checked;
        const signalOnly = document.getElementById('flt-signal-only')?.checked;
        const liqOnly = document.getElementById('flt-liq-only')?.checked;
        const bubbleOnly = document.getElementById('flt-bubble-only')?.checked;

        const rows = document.querySelectorAll('.dom-row');
        let visible = 0;
        rows.forEach(tr => {
            const matchText = !q || tr.dataset.time.includes(q) || tr.dataset.signal.includes(q);
            const matchDepth = !depthOnly || tr.dataset.hasDepth === '1';
            const matchSignal = !signalOnly || tr.dataset.hasSignal === '1';
            const matchLiq = !liqOnly || tr.dataset.hasLiq === '1';
            const matchBubble = !bubbleOnly || tr.dataset.hasBubble === '1';
            const show = matchText && matchDepth && matchSignal && matchLiq && matchBubble;
            tr.style.display = show ? '' : 'none';
            if (show) visible++;
        });

        const countEl = document.getElementById('visible-count');
        if (countEl) countEl.textContent = `Showing ${visible} / ${rows.length}`;
    }

    function toggleSortOrder() {
        sortAsc = !sortAsc;
        const tbody = document.getElementById('dom-1m-tbody');
        const rows = Array.from(tbody.querySelectorAll('.dom-row'));
        rows.sort((a, b) => {
            const ta = a.dataset.time || '';
            const tb = b.dataset.time || '';
            return sortAsc ? ta.localeCompare(tb) : tb.localeCompare(ta);
        });
        rows.forEach(r => tbody.appendChild(r));
        document.getElementById('btn-sort-dir').textContent = sortAsc ? 'Sort: Time ASC ↑' : 'Sort: Time DESC ↓';
    }

    function openBookModal(idx) {
        const s = DOM_ROWS[idx];
        if (!s) return;

        document.getElementById('book-modal-title').textContent = `30-Depth Book · ${s.symbol} · ${s.trade_date} ${s.minute_time}`;
        document.getElementById('book-modal-sub').textContent = `LTP: ${s.ltp} | Bid: ${s.best_bid ?? '--'} | Ask: ${s.best_ask ?? '--'} | Spread: ${s.spread} | OBI: ${s.obi_ratio}x | Depth: ${s.total_bid_depth}/${s.total_ask_depth}`;

        const renderSide = (arr, cls) => {
            if (!Array.isArray(arr) || arr.length === 0) {
                return `<tr><td colspan="4" class="px-2 py-4 text-center text-slate-500">No level data captured for this minute.</td></tr>`;
            }
            return arr.map((lv, i) => `
                <tr class="hover:bg-slate-900">
                    <td class="px-2 py-1 text-slate-500">${i + 1}</td>
                    <td class="px-2 py-1 text-right ${cls} font-bold">${Number(lv.price || 0).toFixed(2)}</td>
                    <td class="px-2 py-1 text-right text-slate-200">${Number(lv.qty || 0).toLocaleString()}</td>
                    <td class="px-2 py-1 text-right text-slate-400">${lv.orders ?? 1}</td>
                </tr>
            `).join('');
        };

        document.getElementById('modal-bids-body').innerHTML = renderSide(s.bids_30_json, 'text-emerald-400');
        document.getElementById('modal-asks-body').innerHTML = renderSide(s.asks_30_json, 'text-rose-400');

        document.getElementById('modal-meta-json').textContent = JSON.stringify({
            source: s.source,
            instrument: s.instrument,
            wall_setup_signal: s.wall_setup_signal,
            wall_setup_price: s.wall_setup_price,
            wall_setup_reason: s.wall_setup_reason,
            bid_stack_json: s.bid_stack_json,
            ask_stack_json: s.ask_stack_json,
            top_bid_walls_json: s.top_bid_walls_json,
            top_ask_walls_json: s.top_ask_walls_json,
            meta_json: s.meta_json,
        }, null, 2);

        const modal = document.getElementById('book-modal');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }

    function closeBookModal() {
        const modal = document.getElementById('book-modal');
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }

    function exportDomCsv() {
        if (!DOM_ROWS.length) return;
        const cols = [
            'trade_date','minute_time','symbol','source','instrument','ltp','index_ltp','atp','vtt','tbq','tsq',
            'open_price','high_price','low_price','close_price','best_bid','best_ask','spread','micro_price','mid_price',
            'min_buy_qty','min_sell_qty','min_net_delta','min_buy_trades','min_sell_trades',
            'min_big_buy_qty','min_big_sell_qty','min_big_buy_count','min_big_sell_count',
            'min_whale_buy_qty','min_whale_sell_qty','cum_buy_qty','cum_sell_qty','cum_net_delta','cvd',
            'total_bid_depth','total_ask_depth','bid_levels_count','ask_levels_count',
            'obi_ratio','obi_5','obi_10','obi_20','obi_30','book_slope_ratio',
            'iceberg_count','spoof_count','wall_setup_signal','wall_setup_price','wall_setup_reason'
        ];
        const esc = v => {
            const str = v === null || v === undefined ? '' : String(v);
            return /[",\n]/.test(str) ? `"${str.replace(/"/g, '""')}"` : str;
        };
        const lines = [cols.join(',')];
        DOM_ROWS.forEach(r => lines.push(cols.map(c => esc(r[c])).join(',')));
        const blob = new Blob([lines.join('\n')], { type: 'text/csv;charset=utf-8;' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = `dom_1m_{{ $symbol }}_{{ $selectedDate }}.csv`;
        a.click();
        URL.revokeObjectURL(url);
    }

    document.getElementById('book-modal')?.addEventListener('click', (e) => {
        if (e.target.id === 'book-modal') closeBookModal();
    });
</script>
@endsection
