@extends('layouts.app')

@section('title', 'Dual 30-DOM Confluence Lab (NIFTY 50 + BANK NIFTY)')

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
    $n = $analysis['nifty'];
    $b = $analysis['banknifty'];
    $match = $analysis['match'];
    $wOrder = $analysis['windows_order'];
    $curAlerts = $analysis['current_alerts'];
    $timeline = $analysis['timeline_alerts'];
    $tStats = $analysis['timeline_stats'];
    $weights = $analysis['weights'];

    $matchCls = match ($match['tier']) {
        'A_PLUS_GOLD'   => 'border-emerald-400/70 bg-emerald-950/40 text-emerald-200',
        'A_HIGH'        => 'border-cyan-400/70 bg-cyan-950/40 text-cyan-200',
        'DIVERGENCE'    => 'border-amber-400/70 bg-amber-950/40 text-amber-200',
        'B_WATCH'       => 'border-indigo-400/70 bg-indigo-950/40 text-indigo-200',
        'SINGLE_STRONG' => 'border-emerald-500/50 bg-slate-900 text-emerald-300',
        default         => 'border-slate-700 bg-slate-900 text-slate-300',
    };
@endphp

<div class="w-full px-2 sm:px-4 py-2 space-y-3 text-slate-100 font-sans">

    {{-- Top Control Bar --}}
    <div class="bg-slate-900 border border-slate-800 rounded-xl px-4 py-3 shadow-lg">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center flex-wrap gap-2.5">
                <a href="{{ route('order-flow-depth.index') }}" class="px-2 py-1 rounded-lg bg-slate-950 border border-slate-700 hover:border-emerald-500 text-slate-300 text-[11px] font-bold">← Nifty DOM</a>
                <a href="{{ route('banknifty-order-flow-depth.index') }}" class="px-2 py-1 rounded-lg bg-slate-950 border border-indigo-500/50 hover:border-indigo-400 text-indigo-300 text-[11px] font-bold">🏦 BNF DOM</a>
                <a href="{{ route('order-flow-depth.feature-lab') }}" class="px-2 py-1 rounded-lg bg-slate-950 border border-cyan-500/50 hover:border-cyan-400 text-cyan-300 text-[11px] font-bold">🔬 Feature Lab</a>
                <div>
                    <h1 class="text-base sm:text-lg font-black tracking-tight bg-gradient-to-r from-emerald-300 via-amber-300 to-cyan-300 bg-clip-text text-transparent">
                        🧪 DUAL 30-DOM CONFLUENCE LAB (NIFTY 50 + BANK NIFTY)
                    </h1>
                    <p class="text-[11px] text-slate-400">
                        Testing & investigation engine · Absorption, Exhaustion, Big Bubbles, Whales, Delta, OBI &amp; Multi-TF Shifts
                    </p>
                </div>
            </div>

            <form method="GET" action="{{ route('order-flow-depth.confluence-lab') }}" id="lab-form" class="flex items-center flex-wrap gap-2 text-xs">
                <input type="date" name="date" value="{{ $selectedDate }}" max="{{ $todayDate }}" onchange="this.form.submit()" class="bg-slate-950 border border-slate-700 rounded-lg px-2.5 py-1 font-mono font-bold text-cyan-300">
                <button type="button" onclick="toggleWeightsPanel()" class="px-2.5 py-1 rounded-lg bg-slate-950 border border-amber-500/50 text-amber-300 font-bold cursor-pointer hover:border-amber-400">
                    ⚙ Weights
                </button>
                <select id="auto-refresh-sel" onchange="setLabRefresh(this.value)" class="bg-slate-950 border border-slate-700 rounded-lg px-2 py-1 text-slate-300 font-bold cursor-pointer">
                    <option value="0">Auto: OFF</option>
                    <option value="15000">Auto: 15s (Live)</option>
                    <option value="30000">Auto: 30s</option>
                    <option value="60000">Auto: 60s</option>
                    <option value="900000">Auto: 15m</option>
                </select>
                <button type="button" id="btn-sound-toggle" onclick="toggleLabSound()" class="px-2 py-1 rounded-lg bg-slate-950 border border-emerald-500/50 text-emerald-300 font-bold cursor-pointer" title="Toggle Alert Chime Sound">
                    🔊 Sound
                </button>
                <button type="button" onclick="triggerTestAlert()" class="px-2.5 py-1 rounded-lg bg-amber-600 hover:bg-amber-500 text-white font-bold cursor-pointer shadow" title="Fire a sample A+ GOLD alert to preview sound, popup & action guide">
                    🔔 Test Alert
                </button>
                <button type="button" onclick="openAlertLogModal()" class="px-2.5 py-1 rounded-lg bg-slate-950 border border-cyan-500/50 hover:border-cyan-400 text-cyan-200 font-bold cursor-pointer" title="Open full Alert Log for this day">
                    📜 Log (<span id="alert-log-count">0</span>)
                </button>
                <span id="live-poll-status" class="text-[10px] font-mono text-slate-500"></span>
                <button type="button" onclick="exportLabJson()" class="px-2.5 py-1 rounded-lg bg-slate-800 hover:bg-slate-700 border border-slate-600 text-slate-200 font-bold cursor-pointer">JSON</button>
                <button type="button" onclick="exportTimelineCsv()" class="px-2.5 py-1 rounded-lg bg-emerald-700 hover:bg-emerald-600 text-white font-bold cursor-pointer">CSV</button>
            </form>
        </div>

        {{-- Available Days Quick Jump --}}
        <div class="mt-2.5 pt-2 border-t border-slate-800 flex items-center flex-wrap gap-1.5">
            <span class="text-[10px] uppercase font-bold text-slate-400 mr-1">Available Days ({{ $availableDates->count() }}):</span>
            @foreach($availableDates->take(16) as $d)
                <a href="{{ route('order-flow-depth.confluence-lab', ['date' => $d]) }}"
                   class="px-2 py-0.5 rounded border text-[10.5px] font-mono font-bold transition {{ $d === $selectedDate ? 'bg-cyan-500/20 border-cyan-400 text-cyan-200' : 'bg-slate-950 border-slate-800 text-slate-400 hover:text-white' }}">
                    {{ $d }}
                </a>
            @endforeach
            <span class="ml-auto text-[10px] text-slate-500 font-mono">Generated: {{ $analysis['generated_at'] }}</span>
        </div>

        {{-- Collapsible Extensible Factor Weights Tuner --}}
        <div id="weights-panel" class="hidden mt-3 pt-3 border-t border-slate-800">
            <form method="GET" action="{{ route('order-flow-depth.confluence-lab') }}" class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-9 gap-2 items-end text-[11px]">
                <input type="hidden" name="date" value="{{ $selectedDate }}">
                @foreach($defaultWeights as $k => $def)
                    <div>
                        <label class="block text-[10px] uppercase font-bold text-slate-400 mb-0.5">{{ str_replace('_', ' ', $k) }} (%)</label>
                        <input type="number" step="1" min="0" max="100" name="w_{{ $k }}" value="{{ $weights[$k] ?? $def }}"
                               class="w-full bg-slate-950 border border-slate-700 rounded px-2 py-1 font-mono text-white">
                    </div>
                @endforeach
                <div class="flex gap-1.5">
                    <button type="submit" class="px-3 py-1.5 rounded bg-amber-600 hover:bg-amber-500 text-white font-bold cursor-pointer">Apply</button>
                    <a href="{{ route('order-flow-depth.confluence-lab', ['date' => $selectedDate]) }}" class="px-2 py-1.5 rounded bg-slate-800 text-slate-300 font-bold">Reset</a>
                </div>
            </form>
        </div>
    </div>

    {{-- Dual Index Hero Score Banner + Anchors --}}
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-2.5">
        {{-- NIFTY 50 Card --}}
        <div class="lg:col-span-4 bg-slate-900 border border-emerald-500/40 rounded-xl p-3.5 shadow-lg">
            <div class="flex items-center justify-between">
                <div>
                    <div class="text-[10px] uppercase font-bold text-emerald-400">NIFTY 50 COMPOSITE</div>
                    <div class="text-2xl font-black font-mono text-white mt-0.5">
                        {{ $n['current']['score_pct'] }}%
                        <span class="text-xs px-1.5 py-0.5 rounded border align-middle {{ $n['current']['bias'] === 'BULL' ? 'bg-emerald-500/20 border-emerald-400 text-emerald-300' : ($n['current']['bias'] === 'BEAR' ? 'bg-rose-500/20 border-rose-400 text-rose-300' : 'bg-slate-800 border-slate-700 text-slate-300') }}">
                            {{ $n['current']['bias'] }}
                        </span>
                    </div>
                </div>
                <div class="text-right text-[10px] font-mono text-slate-400">
                    <div>Aligned: <strong class="text-white">{{ $n['current']['aligned_windows'] }}/{{ $n['current']['total_windows'] }}</strong> TFs</div>
                    <div>1m DOM: <strong class="text-cyan-300">{{ $n['counts']['dom_1m'] }}</strong> · 5m: <strong class="text-white">{{ $n['counts']['candles_5m'] }}</strong></div>
                    <div>Prints: <strong class="text-amber-300">{{ number_format($n['counts']['trades']) }}</strong> · Liq: {{ $n['counts']['liq_alerts'] }}</div>
                </div>
            </div>
            <div class="mt-2 h-2 rounded-full bg-slate-950 overflow-hidden">
                <div class="h-full {{ $n['current']['bias'] === 'BULL' ? 'bg-emerald-400' : ($n['current']['bias'] === 'BEAR' ? 'bg-rose-400' : 'bg-slate-600') }}" style="width: {{ $n['current']['score_pct'] }}%"></div>
            </div>
            <div class="mt-2.5 grid grid-cols-4 gap-1.5 text-[10px] font-mono">
                <div class="bg-slate-950 rounded px-2 py-1"><span class="text-slate-500 block">Yest Close</span><strong class="text-slate-200">{{ $n['anchors']['prev_close'] ? number_format($n['anchors']['prev_close'], 1) : '--' }}</strong></div>
                <div class="bg-slate-950 rounded px-2 py-1"><span class="text-slate-500 block">Today Open</span><strong class="text-slate-200">{{ $n['anchors']['today_open'] ? number_format($n['anchors']['today_open'], 1) : '--' }}</strong></div>
                <div class="bg-slate-950 rounded px-2 py-1"><span class="text-slate-500 block">Gap</span><strong class="{{ ($n['anchors']['gap_pts'] ?? 0) >= 0 ? 'text-emerald-400' : 'text-rose-400' }}">{{ $n['anchors']['gap_pts'] !== null ? ($n['anchors']['gap_pts'] >= 0 ? '+' : '') . $n['anchors']['gap_pts'] : '--' }}</strong></div>
                <div class="bg-slate-950 rounded px-2 py-1"><span class="text-slate-500 block">LTP (Δ)</span><strong class="{{ ($n['anchors']['intraday_pts'] ?? 0) >= 0 ? 'text-emerald-400' : 'text-rose-400' }}">{{ $n['anchors']['intraday_pts'] !== null ? ($n['anchors']['intraday_pts'] >= 0 ? '+' : '') . $n['anchors']['intraday_pts'] : '--' }}</strong></div>
            </div>
        </div>

        {{-- Combined Match Tier Center Card --}}
        <div class="lg:col-span-4 border-2 rounded-xl p-3.5 shadow-lg flex flex-col justify-center items-center text-center {{ $matchCls }}">
            <div class="text-[10px] uppercase font-black tracking-widest opacity-80">DUAL CONFLUENCE VERDICT</div>
            <div class="text-3xl font-black font-mono mt-1">{{ $match['combined_score'] }}%</div>
            <div class="text-xs font-black mt-1">{{ $match['label'] }}</div>
            <div class="mt-2.5 flex items-center gap-2 text-[10px] font-mono">
                <span class="px-2 py-0.5 rounded bg-black/30">A+ Gold: <strong>{{ $tStats['a_plus'] }}</strong></span>
                <span class="px-2 py-0.5 rounded bg-black/30">A High: <strong>{{ $tStats['a_high'] }}</strong></span>
                <span class="px-2 py-0.5 rounded bg-black/30">Diverge: <strong>{{ $tStats['divergence'] }}</strong></span>
            </div>
        </div>

        {{-- BANK NIFTY Card --}}
        <div class="lg:col-span-4 bg-slate-900 border border-indigo-500/40 rounded-xl p-3.5 shadow-lg">
            <div class="flex items-center justify-between">
                <div>
                    <div class="text-[10px] uppercase font-bold text-indigo-400">BANK NIFTY COMPOSITE</div>
                    <div class="text-2xl font-black font-mono text-white mt-0.5">
                        {{ $b['current']['score_pct'] }}%
                        <span class="text-xs px-1.5 py-0.5 rounded border align-middle {{ $b['current']['bias'] === 'BULL' ? 'bg-emerald-500/20 border-emerald-400 text-emerald-300' : ($b['current']['bias'] === 'BEAR' ? 'bg-rose-500/20 border-rose-400 text-rose-300' : 'bg-slate-800 border-slate-700 text-slate-300') }}">
                            {{ $b['current']['bias'] }}
                        </span>
                    </div>
                </div>
                <div class="text-right text-[10px] font-mono text-slate-400">
                    <div>Aligned: <strong class="text-white">{{ $b['current']['aligned_windows'] }}/{{ $b['current']['total_windows'] }}</strong> TFs</div>
                    <div>1m DOM: <strong class="text-cyan-300">{{ $b['counts']['dom_1m'] }}</strong> · 5m: <strong class="text-white">{{ $b['counts']['candles_5m'] }}</strong></div>
                    <div>Prints: <strong class="text-amber-300">{{ number_format($b['counts']['trades']) }}</strong> · Liq: {{ $b['counts']['liq_alerts'] }}</div>
                </div>
            </div>
            <div class="mt-2 h-2 rounded-full bg-slate-950 overflow-hidden">
                <div class="h-full {{ $b['current']['bias'] === 'BULL' ? 'bg-emerald-400' : ($b['current']['bias'] === 'BEAR' ? 'bg-rose-400' : 'bg-slate-600') }}" style="width: {{ $b['current']['score_pct'] }}%"></div>
            </div>
            <div class="mt-2.5 grid grid-cols-4 gap-1.5 text-[10px] font-mono">
                <div class="bg-slate-950 rounded px-2 py-1"><span class="text-slate-500 block">Yest Close</span><strong class="text-slate-200">{{ $b['anchors']['prev_close'] ? number_format($b['anchors']['prev_close'], 1) : '--' }}</strong></div>
                <div class="bg-slate-950 rounded px-2 py-1"><span class="text-slate-500 block">Today Open</span><strong class="text-slate-200">{{ $b['anchors']['today_open'] ? number_format($b['anchors']['today_open'], 1) : '--' }}</strong></div>
                <div class="bg-slate-950 rounded px-2 py-1"><span class="text-slate-500 block">Gap</span><strong class="{{ ($b['anchors']['gap_pts'] ?? 0) >= 0 ? 'text-emerald-400' : 'text-rose-400' }}">{{ $b['anchors']['gap_pts'] !== null ? ($b['anchors']['gap_pts'] >= 0 ? '+' : '') . $b['anchors']['gap_pts'] : '--' }}</strong></div>
                <div class="bg-slate-950 rounded px-2 py-1"><span class="text-slate-500 block">LTP (Δ)</span><strong class="{{ ($b['anchors']['intraday_pts'] ?? 0) >= 0 ? 'text-emerald-400' : 'text-rose-400' }}">{{ $b['anchors']['intraday_pts'] !== null ? ($b['anchors']['intraday_pts'] >= 0 ? '+' : '') . $b['anchors']['intraday_pts'] : '--' }}</strong></div>
            </div>
        </div>
    </div>

    {{-- Compact Clickable Alert Time Strip (Quick Replay for Missed Alerts) --}}
    <div id="alert-chips-bar" class="hidden bg-slate-900 border border-slate-800 rounded-xl px-3 py-2 flex items-center flex-wrap gap-1.5">
        <span class="text-[10px] uppercase font-black text-slate-400 mr-1">Alert Times:</span>
        <div id="alert-chips-list" class="flex items-center flex-wrap gap-1.5"></div>
    </div>

    {{-- Full Day Alert Log Modal --}}
    <div id="lab-log-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/75 backdrop-blur-sm p-4" onclick="if (event.target.id === 'lab-log-modal') closeAlertLogModal()">
        <div class="w-full max-w-3xl max-h-[85vh] bg-slate-900 border border-slate-700 rounded-2xl shadow-2xl flex flex-col overflow-hidden">
            <div class="px-4 py-3 border-b border-slate-800 flex items-center justify-between bg-slate-950">
                <div>
                    <h3 class="text-sm font-black text-cyan-300">📜 Day Alert Log · {{ $selectedDate }}</h3>
                    <p class="text-[10.5px] text-slate-400">Click any alert to open the full details, rationale &amp; action guide</p>
                </div>
                <div class="flex items-center gap-2">
                    <button type="button" onclick="clearDayAlertLog()" class="px-2 py-1 rounded bg-slate-800 hover:bg-rose-700 text-slate-300 hover:text-white text-[10.5px] font-bold cursor-pointer">Clear Session Log</button>
                    <button type="button" onclick="closeAlertLogModal()" class="px-2.5 py-1 rounded bg-slate-800 hover:bg-slate-700 text-slate-200 text-xs font-bold cursor-pointer">✕</button>
                </div>
            </div>
            <div id="lab-log-body" class="p-3 overflow-y-auto custom-scrollbar space-y-1.5 flex-1"></div>
        </div>
    </div>

    {{-- Centered Single Live Alert Modal (Never stacks over the page!) --}}
    <div id="lab-alert-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/70 backdrop-blur-sm p-4" onclick="if (event.target.id === 'lab-alert-modal') closeLabAlertModal()">
        <div id="lab-alert-modal-card" class="w-full max-w-lg border-2 rounded-2xl p-5 shadow-2xl bg-slate-950 text-slate-100 border-emerald-400">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <div id="lab-modal-meta" class="text-[10px] uppercase font-black tracking-wider text-emerald-300"></div>
                    <h3 id="lab-modal-title" class="text-base font-black text-white mt-0.5"></h3>
                </div>
                <button type="button" onclick="closeLabAlertModal()" class="px-2 py-0.5 rounded-lg bg-slate-800 hover:bg-rose-600 text-slate-300 hover:text-white text-xs font-bold cursor-pointer">✕</button>
            </div>
            <div class="mt-3 space-y-2.5 text-xs leading-relaxed">
                <div class="p-2.5 rounded-lg bg-slate-900 border border-slate-800">
                    <span class="text-[10px] uppercase font-black text-amber-300 block mb-0.5">Why It Matters</span>
                    <p id="lab-modal-why" class="text-slate-200"></p>
                </div>
                <div id="lab-modal-causes" class="flex flex-wrap gap-1.5"></div>
                <div id="lab-modal-proceed-box" class="p-2.5 rounded-lg bg-slate-900 border border-cyan-500/30">
                    <span class="text-[10px] uppercase font-black text-cyan-300 block mb-0.5">How To Proceed</span>
                    <p id="lab-modal-proceed" class="text-slate-200"></p>
                </div>
                <div class="p-2.5 rounded-lg bg-emerald-950/30 border border-emerald-500/40">
                    <span class="text-[10px] uppercase font-black text-emerald-300 block mb-0.5">Action To Take</span>
                    <p id="lab-modal-action" class="text-emerald-100"></p>
                </div>
            </div>
            <div class="mt-4 flex items-center justify-between gap-2">
                <span id="lab-modal-countdown" class="text-[11px] font-mono text-slate-400"></span>
                <button type="button" onclick="closeLabAlertModal()" class="px-4 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold cursor-pointer">
                    Got It · Dismiss
                </button>
            </div>
        </div>
    </div>

    {{-- Plain-English Active Alert Cards (Why + Causes + Playbook) --}}
    <div id="active-alerts-section" class="space-y-2 {{ empty($curAlerts) ? 'hidden' : '' }}">
        <h2 class="text-xs uppercase font-black tracking-wider text-amber-300">⚡ Active Confluence &amp; Shift Alerts</h2>
        <div id="active-alerts-grid" class="grid grid-cols-1 lg:grid-cols-2 gap-2.5">
            @foreach($curAlerts as $al)
                @php
                    $acls = match ($al['tier']) {
                        'A+ GOLD' => 'border-emerald-500/60 bg-emerald-950/25',
                        'A HIGH'  => 'border-cyan-500/60 bg-cyan-950/25',
                        'CAUTION' => 'border-amber-500/60 bg-amber-950/25',
                        'SHIFT'   => 'border-purple-500/60 bg-purple-950/25',
                        default   => 'border-slate-700 bg-slate-900',
                    };
                @endphp
                <div class="active-alert-card border rounded-xl p-3 shadow {{ $acls }}">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-black text-white">{{ $al['title'] }}</span>
                        <div class="flex items-center gap-1.5 shrink-0">
                            <span class="text-[10px] font-mono px-1.5 py-0.5 rounded bg-black/40 text-slate-300">{{ $al['tier'] }} · {{ $al['time'] }}</span>
                            <button type="button" onclick="dismissActiveAlertCard(this)" class="px-1.5 py-0.5 rounded bg-slate-800 hover:bg-rose-600 text-slate-300 hover:text-white text-[10px] font-bold cursor-pointer" title="Close alert">✕</button>
                        </div>
                    </div>
                    <p class="text-[11px] text-slate-200 mt-1.5"><strong>Why:</strong> {{ $al['why'] }}</p>
                    @if(!empty($al['causes']))
                        <div class="mt-1.5 flex flex-wrap gap-1">
                            @foreach($al['causes'] as $c)
                                <span class="text-[10px] font-mono px-1.5 py-0.5 rounded bg-slate-950 border border-slate-700 text-cyan-300">{{ $c }}</span>
                            @endforeach
                        </div>
                    @endif
                    <p class="text-[10.5px] text-amber-200 mt-1.5"><strong>Playbook:</strong> {{ $al['playbook'] }}</p>
                </div>
            @endforeach
        </div>
    </div>

    {{-- Rolling Multi-Timeframe Matrix (5m, 10m, 15m, 30m, 40m, 45m, 50m, ALL) --}}
    <div class="bg-slate-900 border border-slate-800 rounded-xl overflow-hidden shadow-lg">
        <div class="px-3 py-2 border-b border-slate-800 bg-slate-950 flex items-center justify-between">
            <h2 class="text-xs font-black uppercase text-cyan-300">📊 Rolling Multi-Timeframe Matrix (5m · 10m · 15m · 30m · 40m · 45m · 50m · Overall)</h2>
            <span class="text-[10px] text-slate-500">Compare shifts across short vs medium vs full-session windows</span>
        </div>
        <div class="overflow-x-auto custom-scrollbar">
            <table class="w-full text-[11px] font-mono border-collapse">
                <thead class="bg-slate-950/70 text-slate-400 text-[10px] uppercase border-b border-slate-800">
                    <tr>
                        <th class="px-2 py-2 text-left">TF</th>
                        <th class="px-2 py-2 text-center text-emerald-300">NIFTY Score</th>
                        <th class="px-2 py-2 text-right text-emerald-300">NIFTY Δ</th>
                        <th class="px-2 py-2 text-right text-emerald-300">OBI</th>
                        <th class="px-2 py-2 text-right text-emerald-300">Bubbles (B/S)</th>
                        <th class="px-2 py-2 text-right text-emerald-300">Move</th>
                        <th class="px-2 py-2 text-center text-emerald-300">Abs (B/S)</th>
                        <th class="px-2 py-2 text-center text-indigo-300 border-l border-slate-800">BNF Score</th>
                        <th class="px-2 py-2 text-right text-indigo-300">BNF Δ</th>
                        <th class="px-2 py-2 text-right text-indigo-300">OBI</th>
                        <th class="px-2 py-2 text-right text-indigo-300">Bubbles (B/S)</th>
                        <th class="px-2 py-2 text-right text-indigo-300">Move</th>
                        <th class="px-2 py-2 text-center text-indigo-300">Abs (B/S)</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/70">
                    @foreach($wOrder as $wk)
                        @php
                            $nw = $n['windows'][$wk];
                            $bw = $b['windows'][$wk];
                            $badge = fn($bias) => $bias === 'BULL' ? 'bg-emerald-500/20 text-emerald-300 border-emerald-500/40' : ($bias === 'BEAR' ? 'bg-rose-500/20 text-rose-300 border-rose-500/40' : 'bg-slate-800 text-slate-400 border-slate-700');
                        @endphp
                        <tr class="hover:bg-slate-800/50">
                            <td class="px-2 py-1.5 font-black text-cyan-300">{{ $wk }}</td>
                            <td class="px-2 py-1.5 text-center">
                                <span class="px-1.5 py-0.5 rounded border text-[10px] font-bold {{ $badge($nw['bias']) }}">{{ $nw['score_pct'] }}% {{ $nw['bias'] }}</span>
                            </td>
                            <td class="px-2 py-1.5 text-right {{ $nw['net_delta'] >= 0 ? 'text-emerald-400' : 'text-rose-400' }}">{{ $nw['samples'] ? number_format($nw['net_delta']) : '--' }}</td>
                            <td class="px-2 py-1.5 text-right text-slate-200">{{ $nw['samples'] ? number_format($nw['avg_obi'], 2) . 'x' : '--' }}</td>
                            <td class="px-2 py-1.5 text-right text-[10px]">{{ $nw['samples'] ? "{$nw['big_buy_cnt']}/{$nw['big_sell_cnt']}" : '--' }}</td>
                            <td class="px-2 py-1.5 text-right {{ $nw['price_chg'] >= 0 ? 'text-emerald-300' : 'text-rose-300' }}">{{ $nw['samples'] ? ($nw['price_chg'] >= 0 ? '+' : '') . $nw['price_chg'] : '--' }}</td>
                            <td class="px-2 py-1.5 text-center text-[10px]">
                                {{ $nw['samples'] ? "{$nw['bull_abs']}/{$nw['bear_abs']}" : '--' }}
                                @if($nw['exhaustion'] !== 'NONE')
                                    <span class="block text-[9px] text-amber-300 font-bold">{{ $nw['exhaustion'] === 'BUY_EXHAUSTION' ? 'BUY_EXH' : 'SELL_EXH' }}</span>
                                @endif
                            </td>
                            <td class="px-2 py-1.5 text-center border-l border-slate-800">
                                <span class="px-1.5 py-0.5 rounded border text-[10px] font-bold {{ $badge($bw['bias']) }}">{{ $bw['samples'] ? "{$bw['score_pct']}% {$bw['bias']}" : 'NO DATA' }}</span>
                            </td>
                            <td class="px-2 py-1.5 text-right {{ $bw['net_delta'] >= 0 ? 'text-emerald-400' : 'text-rose-400' }}">{{ $bw['samples'] ? number_format($bw['net_delta']) : '--' }}</td>
                            <td class="px-2 py-1.5 text-right text-slate-200">{{ $bw['samples'] ? number_format($bw['avg_obi'], 2) . 'x' : '--' }}</td>
                            <td class="px-2 py-1.5 text-right text-[10px]">{{ $bw['samples'] ? "{$bw['big_buy_cnt']}/{$bw['big_sell_cnt']}" : '--' }}</td>
                            <td class="px-2 py-1.5 text-right {{ $bw['price_chg'] >= 0 ? 'text-emerald-300' : 'text-rose-300' }}">{{ $bw['samples'] ? ($bw['price_chg'] >= 0 ? '+' : '') . $bw['price_chg'] : '--' }}</td>
                            <td class="px-2 py-1.5 text-center text-[10px]">
                                {{ $bw['samples'] ? "{$bw['bull_abs']}/{$bw['bear_abs']}" : '--' }}
                                @if($bw['exhaustion'] !== 'NONE')
                                    <span class="block text-[9px] text-amber-300 font-bold">{{ $bw['exhaustion'] === 'BUY_EXHAUSTION' ? 'BUY_EXH' : 'SELL_EXH' }}</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    {{-- Historical Alert Timeline with Forward Outcome (+5m / +15m / +30m) --}}
    <div class="bg-slate-900 border border-slate-800 rounded-xl overflow-hidden shadow-lg">
        <div class="px-3 py-2 border-b border-slate-800 bg-slate-950 flex flex-wrap items-center justify-between gap-2 text-xs">
            <h2 class="font-black uppercase text-amber-300">🕒 Alert Timeline &amp; Forward Price Reaction ({{ count($timeline) }} events)</h2>
            <select id="timeline-tier-filter" onchange="filterTimeline()" class="bg-slate-900 border border-slate-700 rounded px-2 py-0.5 text-[11px] text-slate-200">
                <option value="ALL">All Tiers</option>
                <option value="A_PLUS_GOLD">A+ GOLD (≥80% Both)</option>
                <option value="A_HIGH">A HIGH (Leader+Confirm)</option>
                <option value="DIVERGENCE">DIVERGENCE</option>
                <option value="SINGLE_STRONG">SINGLE ≥80%</option>
            </select>
        </div>
        <div class="overflow-x-auto max-h-[55vh] custom-scrollbar">
            <table class="w-full text-[11px] font-mono border-collapse">
                <thead class="sticky top-0 bg-slate-950 text-slate-400 text-[10px] uppercase border-b border-slate-800">
                    <tr>
                        <th class="px-2 py-2 text-left">Time</th>
                        <th class="px-2 py-2 text-left">Tier / Match</th>
                        <th class="px-2 py-2 text-center">Dir</th>
                        <th class="px-2 py-2 text-right">Combined</th>
                        <th class="px-2 py-2 text-right text-emerald-300">NIFTY Score</th>
                        <th class="px-2 py-2 text-right text-emerald-300">NIFTY LTP</th>
                        <th class="px-2 py-2 text-right text-indigo-300">BNF Score</th>
                        <th class="px-2 py-2 text-right text-indigo-300">BNF LTP</th>
                        <th class="px-2 py-2 text-right">+5m Pts</th>
                        <th class="px-2 py-2 text-right">+15m Pts</th>
                        <th class="px-2 py-2 text-right">+30m Pts</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/60" id="timeline-tbody">
                    @forelse($timeline as $row)
                        <tr class="tl-row hover:bg-slate-800/50" data-tier="{{ $row['tier'] }}">
                            <td class="px-2 py-1.5 font-black text-cyan-300">{{ $row['time'] }}</td>
                            <td class="px-2 py-1.5 text-slate-200">{{ $row['label'] }}</td>
                            <td class="px-2 py-1.5 text-center font-bold {{ $row['direction'] === 'BULL' ? 'text-emerald-400' : ($row['direction'] === 'BEAR' ? 'text-rose-400' : 'text-amber-300') }}">{{ $row['direction'] }}</td>
                            <td class="px-2 py-1.5 text-right font-black text-white">{{ $row['combined'] }}%</td>
                            <td class="px-2 py-1.5 text-right text-emerald-300">{{ $row['nifty_score'] }}% ({{ $row['nifty_bias'] }})</td>
                            <td class="px-2 py-1.5 text-right text-slate-200">{{ $row['nifty_ltp'] ? number_format($row['nifty_ltp'], 1) : '--' }}</td>
                            <td class="px-2 py-1.5 text-right text-indigo-300">{{ $row['bnf_score'] }}% ({{ $row['bnf_bias'] }})</td>
                            <td class="px-2 py-1.5 text-right text-slate-200">{{ $row['bnf_ltp'] ? number_format($row['bnf_ltp'], 1) : '--' }}</td>
                            <td class="px-2 py-1.5 text-right {{ ($row['fwd_5m'] ?? 0) >= 0 ? 'text-emerald-400' : 'text-rose-400' }}">{{ $row['fwd_5m'] !== null ? ($row['fwd_5m'] >= 0 ? '+' : '') . $row['fwd_5m'] : '--' }}</td>
                            <td class="px-2 py-1.5 text-right {{ ($row['fwd_15m'] ?? 0) >= 0 ? 'text-emerald-400' : 'text-rose-400' }}">{{ $row['fwd_15m'] !== null ? ($row['fwd_15m'] >= 0 ? '+' : '') . $row['fwd_15m'] : '--' }}</td>
                            <td class="px-2 py-1.5 text-right {{ ($row['fwd_30m'] ?? 0) >= 0 ? 'text-emerald-400' : 'text-rose-400' }}">{{ $row['fwd_30m'] !== null ? ($row['fwd_30m'] >= 0 ? '+' : '') . $row['fwd_30m'] : '--' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="11" class="px-4 py-10 text-center text-slate-500">No timeline alerts generated for {{ $selectedDate }}.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
    let LAB_DATA = @json($analysis);
    const LAB_DATE = @json($selectedDate);
    const IS_TODAY = @json($selectedDate === $todayDate);
    const LOG_STORAGE_KEY = `confluence_lab_alert_log_${LAB_DATE}`;
    let refreshTimer = null;
    let soundEnabled = true;
    const seenAlertKeys = new Set();
    let alertLog = [];

    // Load persisted alert log + seed current/timeline alerts so missed alerts are always viewable
    try {
        const saved = JSON.parse(localStorage.getItem(LOG_STORAGE_KEY) || '[]');
        if (Array.isArray(saved)) alertLog = saved;
    } catch (_) {}

    function pushToAlertLog(al) {
        const key = `${al.type || al.tier}|${al.direction}|${al.time}|${al.title}`;
        if (alertLog.some(x => x._key === key)) return;
        alertLog.unshift({ ...al, _key: key });
        if (alertLog.length > 200) alertLog = alertLog.slice(0, 200);
        try { localStorage.setItem(LOG_STORAGE_KEY, JSON.stringify(alertLog)); } catch (_) {}
        renderAlertLogUI();
    }

    function renderAlertLogUI() {
        const countEl = document.getElementById('alert-log-count');
        if (countEl) countEl.textContent = alertLog.length;

        const bar = document.getElementById('alert-chips-bar');
        const list = document.getElementById('alert-chips-list');
        if (bar && list) {
            if (alertLog.length === 0) {
                bar.classList.add('hidden');
            } else {
                bar.classList.remove('hidden');
                list.innerHTML = alertLog.slice(0, 24).map((al, i) => {
                    const cls = al.tier === 'A+ GOLD'
                        ? 'bg-emerald-500/20 border-emerald-400/60 text-emerald-200'
                        : (al.tier === 'CAUTION' || al.tier === 'DIVERGENCE'
                            ? 'bg-amber-500/20 border-amber-400/60 text-amber-200'
                            : 'bg-cyan-500/15 border-cyan-500/50 text-cyan-200');
                    const shortTime = String(al.time || '--:--').slice(0, 5);
                    return `<button type="button" onclick="openLoggedAlert(${i})" title="${al.title}" class="px-2 py-0.5 rounded border text-[10px] font-mono font-bold cursor-pointer hover:brightness-125 transition ${cls}">${shortTime} · ${al.tier}</button>`;
                }).join('');
            }
        }

        const body = document.getElementById('lab-log-body');
        if (body) {
            if (alertLog.length === 0) {
                body.innerHTML = `<div class="py-10 text-center text-slate-500 text-xs">No alerts logged yet for ${LAB_DATE}.</div>`;
            } else {
                body.innerHTML = alertLog.map((al, i) => {
                    const dotCls = al.tier === 'A+ GOLD' ? 'text-emerald-300' : (al.tier === 'CAUTION' || al.tier === 'DIVERGENCE' ? 'text-amber-300' : 'text-cyan-300');
                    return `<button type="button" onclick="closeAlertLogModal(); openLoggedAlert(${i})" class="w-full text-left p-2.5 rounded-lg bg-slate-950 hover:bg-slate-800 border border-slate-800 hover:border-slate-600 transition cursor-pointer">
                        <div class="flex items-center justify-between gap-2 text-[10.5px] font-mono">
                            <span class="font-black ${dotCls}">${al.tier}${al.is_test ? ' · TEST' : ''}</span>
                            <span class="text-slate-400">${al.time || '--:--'}</span>
                        </div>
                        <div class="text-xs font-bold text-white mt-0.5">${al.title}</div>
                        <div class="text-[10.5px] text-slate-400 truncate mt-0.5">${al.why || ''}</div>
                    </button>`;
                }).join('');
            }
        }
    }

    function openLoggedAlert(idx) {
        const al = alertLog[idx];
        if (al) showLabToast(al, true);
    }

    function openAlertLogModal() {
        renderAlertLogUI();
        const m = document.getElementById('lab-log-modal');
        if (m) { m.classList.remove('hidden'); m.classList.add('flex'); }
    }

    function closeAlertLogModal() {
        const m = document.getElementById('lab-log-modal');
        if (m) { m.classList.add('hidden'); m.classList.remove('flex'); }
    }

    function clearDayAlertLog() {
        alertLog = [];
        try { localStorage.removeItem(LOG_STORAGE_KEY); } catch (_) {}
        renderAlertLogUI();
    }

    // Seed initial seen alerts + notable historical timeline items into Alert Log
    (LAB_DATA.current_alerts || []).forEach(al => {
        seenAlertKeys.add(`${al.type}|${al.direction}|${al.time}`);
        pushToAlertLog(al);
    });
    (LAB_DATA.timeline_alerts || [])
        .filter(t => ['A_PLUS_GOLD', 'A_HIGH', 'DIVERGENCE', 'SINGLE_STRONG'].includes(t.tier))
        .forEach(t => {
            pushToAlertLog({
                time: t.time,
                type: t.tier,
                tier: t.tier === 'A_PLUS_GOLD' ? 'A+ GOLD' : (t.tier === 'A_HIGH' ? 'A HIGH' : (t.tier === 'DIVERGENCE' ? 'CAUTION' : 'SINGLE')),
                direction: t.direction,
                title: `${t.label} — NIFTY ${t.nifty_score}% (${t.nifty_bias}) / BNF ${t.bnf_score}% (${t.bnf_bias})`,
                why: `Recorded at ${t.time} with combined score ${t.combined}%. Forward Nifty move: +5m=${t.fwd_5m ?? '--'}, +15m=${t.fwd_15m ?? '--'}, +30m=${t.fwd_30m ?? '--'} pts.`,
                causes: [`NIFTY: ${t.nifty_ltp ?? '--'}`, `BNF: ${t.bnf_ltp ?? '--'}`, `Combined: ${t.combined}%`],
                proceed: 'Review the 5m–50m matrix and absorption/exhaustion counts at this timestamp to evaluate setup quality.',
                playbook: t.direction === 'BULL' ? 'Bullish alignment recorded — track pullback hold & follow-through.' : (t.direction === 'BEAR' ? 'Bearish alignment recorded — track rejection & follow-through.' : 'Divergence warning — wait for alignment before sizing up.'),
            });
        });
    renderAlertLogUI();

    function toggleWeightsPanel() {
        document.getElementById('weights-panel')?.classList.toggle('hidden');
    }

    function toggleLabSound() {
        soundEnabled = !soundEnabled;
        const btn = document.getElementById('btn-sound-toggle');
        if (btn) {
            btn.textContent = soundEnabled ? '🔊 Sound' : '🔇 Muted';
            btn.className = soundEnabled
                ? 'px-2 py-1 rounded-lg bg-slate-950 border border-emerald-500/50 text-emerald-300 font-bold cursor-pointer'
                : 'px-2 py-1 rounded-lg bg-slate-950 border border-slate-700 text-slate-500 font-bold cursor-pointer';
        }
    }

    function playAlertChime(tier = 'A+ GOLD') {
        if (!soundEnabled) return;
        try {
            const ctx = new (window.AudioContext || window.webkitAudioContext)();
            const freqs = tier === 'A+ GOLD' ? [523.25, 659.25, 783.99] : (tier === 'CAUTION' ? [440, 349.23] : [587.33, 739.99]);
            freqs.forEach((f, i) => {
                const osc = ctx.createOscillator();
                const gain = ctx.createGain();
                osc.type = 'sine';
                osc.frequency.value = f;
                gain.gain.setValueAtTime(0.001, ctx.currentTime + i * 0.14);
                gain.gain.exponentialRampToValueAtTime(0.18, ctx.currentTime + i * 0.14 + 0.03);
                gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + i * 0.14 + 0.35);
                osc.connect(gain);
                gain.connect(ctx.destination);
                osc.start(ctx.currentTime + i * 0.14);
                osc.stop(ctx.currentTime + i * 0.14 + 0.38);
            });
        } catch (_) {}
    }

    let modalAutoCloseTimer = null;

    function closeLabAlertModal() {
        if (modalAutoCloseTimer) {
            clearInterval(modalAutoCloseTimer);
            modalAutoCloseTimer = null;
        }
        const cdEl = document.getElementById('lab-modal-countdown');
        if (cdEl) cdEl.textContent = '';
        const modal = document.getElementById('lab-alert-modal');
        if (!modal) return;
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }

    function dismissActiveAlertCard(btn) {
        const card = btn.closest('.active-alert-card');
        if (card) card.remove();
        const grid = document.getElementById('active-alerts-grid');
        const sec = document.getElementById('active-alerts-section');
        if (grid && sec && grid.children.length === 0) {
            sec.classList.add('hidden');
        }
    }

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') { closeLabAlertModal(); closeAlertLogModal(); }
    });

    function showLabToast(al, silent = false) {
        const modal = document.getElementById('lab-alert-modal');
        const card = document.getElementById('lab-alert-modal-card');
        if (!modal || !card) return;

        const isGold = al.tier === 'A+ GOLD';
        const isWarn = al.tier === 'CAUTION';
        card.className = `w-full max-w-lg border-2 rounded-2xl p-5 shadow-2xl bg-slate-950 text-slate-100 ${
            isGold ? 'border-emerald-400 shadow-emerald-500/20' : (isWarn ? 'border-amber-400 shadow-amber-500/20' : 'border-cyan-400 shadow-cyan-500/20')
        }`;

        const metaEl = document.getElementById('lab-modal-meta');
        metaEl.className = `text-[10px] uppercase font-black tracking-wider ${isGold ? 'text-emerald-300' : (isWarn ? 'text-amber-300' : 'text-cyan-300')}`;
        metaEl.textContent = `${al.tier} · ${al.time || 'LIVE'}${al.is_test ? ' · SAMPLE TEST ALERT' : ''}`;

        document.getElementById('lab-modal-title').textContent = al.title || '';
        document.getElementById('lab-modal-why').textContent = al.why || '';
        document.getElementById('lab-modal-causes').innerHTML = (al.causes || [])
            .map(c => `<span class="text-[10.5px] font-mono px-2 py-0.5 rounded bg-slate-900 border border-slate-700 text-cyan-300">${c}</span>`)
            .join('');

        const proceedBox = document.getElementById('lab-modal-proceed-box');
        if (al.proceed) {
            proceedBox.classList.remove('hidden');
            document.getElementById('lab-modal-proceed').textContent = al.proceed;
        } else {
            proceedBox.classList.add('hidden');
        }
        document.getElementById('lab-modal-action').textContent = al.playbook || '';

        modal.classList.remove('hidden');
        modal.classList.add('flex');

        // Start 15s auto-close countdown when triggered live/test (stay open when replaying from log)
        if (modalAutoCloseTimer) clearInterval(modalAutoCloseTimer);
        const cdEl = document.getElementById('lab-modal-countdown');
        if (!silent) {
            let secs = 15;
            if (cdEl) cdEl.textContent = `Auto-closing in ${secs}s...`;
            modalAutoCloseTimer = setInterval(() => {
                secs--;
                if (secs <= 0) {
                    closeLabAlertModal();
                } else if (cdEl) {
                    cdEl.textContent = `Auto-closing in ${secs}s...`;
                }
            }, 1000);
        } else if (cdEl) {
            cdEl.textContent = '';
        }

        if (!silent) {
            playAlertChime(al.tier);
            if (window.Notification && Notification.permission === 'granted' && !al.is_test) {
                new Notification(al.title, { body: al.why });
            }
        }
    }

    function triggerTestAlert() {
        const nowIst = new Date(new Date().toLocaleString('en-US', { timeZone: 'Asia/Kolkata' }));
        const ts = `${String(nowIst.getHours()).padStart(2, '0')}:${String(nowIst.getMinutes()).padStart(2, '0')}:${String(nowIst.getSeconds()).padStart(2, '0')}`;

        const sampleAlert = {
            is_test: true,
            time: ts,
            type: 'DUAL_A_PLUS',
            tier: 'A+ GOLD',
            direction: 'BULL',
            title: '🏆 A+ GOLD LONG / CALLS: NIFTY 88% + BNF 83%',
            why: 'Both NIFTY 50 and BANK NIFTY are aligned strongly bullish across 5m, 10m, 15m, and 30m windows — aggressive buyers are lifting asks with rising OBI and institutional whale participation, confirming real demand rather than a single-index spike.',
            causes: ['NIFTY Δ +1.8L', 'BNF Δ +92k', 'OBI 1.65x / 1.48x', 'Bubbles +6 / +4', 'Whale BUY', 'BullAbs: 2'],
            proceed: 'Wait for a minor 1m–5m pullback that holds above the latest absorbed bid / 5m open without heavy aggressive selling or pulled bid walls (spoof).',
            playbook: 'Enter ATM CE (or Bull Put Spread) on confirmation hold. Place hard invalidation if BOTH indices flip 5m delta negative below the absorbed zone. Book partial at 15–25 pts NIFTY (40–60 pts BNF) and trail the rest.',
        };

        pushToAlertLog(sampleAlert);
        showLabToast(sampleAlert);

        // Show only a single latest test card inside Active Alerts grid (never duplicate stack)
        const sec = document.getElementById('active-alerts-section');
        const grid = document.getElementById('active-alerts-grid');
        if (sec && grid) {
            sec.classList.remove('hidden');
            document.getElementById('lab-test-card')?.remove();
            const card = document.createElement('div');
            card.id = 'lab-test-card';
            card.className = 'active-alert-card border rounded-xl p-3 shadow border-emerald-500/60 bg-emerald-950/25 lg:col-span-2';
            card.innerHTML = `
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-black text-white">${sampleAlert.title}</span>
                    <div class="flex items-center gap-1.5 shrink-0">
                        <span class="text-[10px] font-mono px-1.5 py-0.5 rounded bg-black/40 text-emerald-300">TEST · ${ts}</span>
                        <button type="button" onclick="dismissActiveAlertCard(this)" class="px-1.5 py-0.5 rounded bg-slate-800 hover:bg-rose-600 text-slate-300 hover:text-white text-[10px] font-bold cursor-pointer" title="Close alert">✕</button>
                    </div>
                </div>
                <p class="text-[11px] text-slate-200 mt-1.5"><strong>Why it matters:</strong> ${sampleAlert.why}</p>
                <div class="mt-1.5 flex flex-wrap gap-1">${sampleAlert.causes.map(c => `<span class="text-[10px] font-mono px-1.5 py-0.5 rounded bg-slate-950 border border-slate-700 text-cyan-300">${c}</span>`).join('')}</div>
                <p class="text-[10.5px] text-cyan-200 mt-1.5"><strong>How to proceed:</strong> ${sampleAlert.proceed}</p>
                <p class="text-[10.5px] text-emerald-200 mt-1"><strong>Action to take:</strong> ${sampleAlert.playbook}</p>
            `;
            grid.prepend(card);
        }
    }

    async function pollLabLive() {
        const statusEl = document.getElementById('live-poll-status');
        try {
            const url = `/api/order-flow/confluence-lab/data?date=${encodeURIComponent(LAB_DATE)}`;
            const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
            const json = await res.json();
            if (!json.success || !json.data) return;

            LAB_DATA = json.data;
            const nowIst = new Date(new Date().toLocaleString('en-US', { timeZone: 'Asia/Kolkata' }));
            if (statusEl) statusEl.textContent = `Live ${String(nowIst.getHours()).padStart(2, '0')}:${String(nowIst.getMinutes()).padStart(2, '0')}:${String(nowIst.getSeconds()).padStart(2, '0')}`;

            // Detect brand-new alerts and pop toast + chime
            const incoming = LAB_DATA.current_alerts || [];
            let hasNew = false;
            incoming.forEach(al => {
                const key = `${al.type}|${al.direction}|${al.time}`;
                if (!seenAlertKeys.has(key)) {
                    seenAlertKeys.add(key);
                    hasNew = true;
                    const enriched = {
                        ...al,
                        proceed: 'Verify 5m/10m delta alignment holds with no heavy opposing spoof pull before entering.',
                    };
                    pushToAlertLog(enriched);
                    showLabToast(enriched);
                }
            });

            // Re-render Active Alerts grid smoothly
            const sec = document.getElementById('active-alerts-section');
            const grid = document.getElementById('active-alerts-grid');
            if (sec && grid && incoming.length > 0) {
                sec.classList.remove('hidden');
                if (hasNew) {
                    grid.innerHTML = incoming.map(al => `
                        <div class="active-alert-card border rounded-xl p-3 shadow ${al.tier === 'A+ GOLD' ? 'border-emerald-500/60 bg-emerald-950/25' : (al.tier === 'CAUTION' ? 'border-amber-500/60 bg-amber-950/25' : 'border-cyan-500/60 bg-cyan-950/25')}">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-xs font-black text-white">${al.title}</span>
                                <div class="flex items-center gap-1.5 shrink-0">
                                    <span class="text-[10px] font-mono px-1.5 py-0.5 rounded bg-black/40 text-slate-300">${al.tier} · ${al.time}</span>
                                    <button type="button" onclick="dismissActiveAlertCard(this)" class="px-1.5 py-0.5 rounded bg-slate-800 hover:bg-rose-600 text-slate-300 hover:text-white text-[10px] font-bold cursor-pointer" title="Close alert">✕</button>
                                </div>
                            </div>
                            <p class="text-[11px] text-slate-200 mt-1.5"><strong>Why:</strong> ${al.why}</p>
                            <div class="mt-1.5 flex flex-wrap gap-1">${(al.causes || []).map(c => `<span class="text-[10px] font-mono px-1.5 py-0.5 rounded bg-slate-950 border border-slate-700 text-cyan-300">${c}</span>`).join('')}</div>
                            <p class="text-[10.5px] text-amber-200 mt-1.5"><strong>Action:</strong> ${al.playbook}</p>
                        </div>
                    `).join('');
                }
            }
        } catch (_) {
            if (statusEl) statusEl.textContent = 'Poll err';
        }
    }

    function setLabRefresh(ms) {
        if (refreshTimer) clearInterval(refreshTimer);
        const n = parseInt(ms || '0', 10);
        const statusEl = document.getElementById('live-poll-status');
        if (n > 0) {
            refreshTimer = setInterval(pollLabLive, n);
            if (statusEl) statusEl.textContent = `Polling ${n >= 60000 ? (n / 60000) + 'm' : (n / 1000) + 's'}`;
        } else if (statusEl) {
            statusEl.textContent = '';
        }
    }

    // Auto-enable 15s silent live polling on today's date
    if (IS_TODAY) {
        const sel = document.getElementById('auto-refresh-sel');
        if (sel) sel.value = '15000';
        setLabRefresh(15000);
    }

    function filterTimeline() {
        const tier = document.getElementById('timeline-tier-filter')?.value || 'ALL';
        document.querySelectorAll('.tl-row').forEach(tr => {
            tr.style.display = (tier === 'ALL' || tr.dataset.tier === tier) ? '' : 'none';
        });
    }

    function exportLabJson() {
        const blob = new Blob([JSON.stringify(LAB_DATA, null, 2)], { type: 'application/json' });
        const a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = `confluence_lab_{{ $selectedDate }}.json`;
        a.click();
    }

    function exportTimelineCsv() {
        const rows = LAB_DATA.timeline_alerts || [];
        if (!rows.length) return;
        const cols = ['time','tier','label','direction','combined','nifty_score','nifty_bias','nifty_ltp','bnf_score','bnf_bias','bnf_ltp','fwd_5m','fwd_15m','fwd_30m'];
        const lines = [cols.join(',')];
        rows.forEach(r => lines.push(cols.map(c => `"${String(r[c] ?? '').replace(/"/g, '""')}"`).join(',')));
        const blob = new Blob([lines.join('\n')], { type: 'text/csv;charset=utf-8;' });
        const a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = `confluence_timeline_{{ $selectedDate }}.csv`;
        a.click();
    }
</script>
@endsection
