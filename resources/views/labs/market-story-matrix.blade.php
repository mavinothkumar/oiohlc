@extends('layouts.app')

@section('content')
<style>
    .msm-panel {
        background: linear-gradient(180deg, rgba(16, 23, 39, 0.96) 0%, rgba(10, 15, 27, 0.98) 100%);
        border: 1px solid rgba(51, 65, 85, 0.65);
        box-shadow: 0 4px 20px -8px rgba(0, 0, 0, 0.65), inset 0 1px 0 rgba(148, 163, 184, 0.06);
    }
    .msm-glow-bull { box-shadow: 0 0 18px -6px rgba(16, 185, 129, 0.45), inset 0 1px 0 rgba(52, 211, 153, 0.25); }
    .msm-glow-bear { box-shadow: 0 0 18px -6px rgba(244, 63, 94, 0.45), inset 0 1px 0 rgba(251, 113, 133, 0.25); }
    .msm-glow-amber { box-shadow: 0 0 16px -6px rgba(245, 158, 11, 0.50), inset 0 1px 0 rgba(251, 191, 36, 0.25); }
    .msm-tabnums { font-variant-numeric: tabular-nums; }
    .msm-top1 { outline: 1.5px solid rgba(251, 191, 36, 0.95); outline-offset: -1.5px; z-index: 5; position: relative; }
    .msm-top2 { outline: 1px solid rgba(56, 189, 248, 0.80); outline-offset: -1px; }
    .msm-top3 { outline: 1px dashed rgba(192, 132, 252, 0.65); outline-offset: -1px; }
    #msm-hm-scroll::-webkit-scrollbar { width: 7px; height: 7px; }
    #msm-hm-scroll::-webkit-scrollbar-track { background: #070b14; }
    #msm-hm-scroll::-webkit-scrollbar-thumb { background: rgba(71, 85, 105, 0.75); border-radius: 9999px; }
    #msm-hm-scroll::-webkit-scrollbar-thumb:hover { background: rgba(56, 189, 248, 0.65); }
</style>

<div class="min-h-screen bg-[#050811] text-slate-100 px-2.5 py-2 sm:px-3.5 space-y-2 msm-tabnums">
    {{-- ── ENTERPRISE COMMAND BAR ── --}}
    <div class="msm-panel rounded-xl px-3 py-2 flex flex-wrap items-center justify-between gap-2">
        <div class="flex items-center gap-2.5 min-w-0">
            <div class="w-8 h-8 rounded-lg bg-gradient-to-br from-cyan-500/25 via-sky-600/20 to-indigo-600/25 border border-cyan-400/40 flex items-center justify-center shrink-0">
                <span class="text-cyan-300 font-black text-xs tracking-tighter">38F</span>
            </div>
            <div class="min-w-0">
                <div class="flex items-center gap-2">
                    <h1 class="text-sm sm:text-base font-black text-white tracking-tight truncate">Market Story Matrix</h1>
                    <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full bg-cyan-500/15 border border-cyan-400/35 text-cyan-300 text-[9px] font-black uppercase tracking-wider shrink-0">
                        <span class="w-1.5 h-1.5 rounded-full bg-cyan-400 animate-pulse"></span> Shadow Lab
                    </span>
                    <span id="msm-live-status" class="hidden sm:inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full bg-slate-800/80 border border-slate-700 text-slate-400 text-[9px] font-mono shrink-0">
                        Manual
                    </span>
                    <span class="hidden 2xl:inline text-[10px] text-slate-400 font-mono">NIFTY · ← / → Step · Space Play/Pause</span>
                </div>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-1.5 text-[11px]">
            <select id="msm-date" class="bg-[#070b14] border border-slate-700/80 rounded-lg px-2.5 py-1 font-mono text-slate-100 focus:outline-none focus:border-cyan-400 cursor-pointer">
                @forelse($dates as $d)
                    <option value="{{ $d }}" {{ $d === $selectedDate ? 'selected' : '' }}>{{ $d }}</option>
                @empty
                    <option value="{{ $selectedDate }}">{{ $selectedDate }}</option>
                @endforelse
            </select>
            <button type="button" id="msm-recompute" class="px-2 py-1 rounded-lg bg-slate-800/80 hover:bg-slate-700 border border-slate-600/70 text-slate-200 font-bold cursor-pointer transition" title="Recompute Day">↻</button>

            {{-- Heatmap Height Dropdown --}}
            <label class="flex items-center gap-1 bg-[#070b14] border border-slate-700/80 rounded-lg px-2 py-1 text-[10px] text-slate-400">
                <span class="uppercase font-bold hidden sm:inline">Height</span>
                <select id="msm-height" class="bg-transparent text-cyan-300 font-mono font-bold focus:outline-none cursor-pointer">
                    <option value="auto" class="bg-[#0b1120]">Auto Fit</option>
                    <option value="420px" class="bg-[#0b1120]">420px (Laptop)</option>
                    <option value="560px" class="bg-[#0b1120]">560px (Std)</option>
                    <option value="680px" class="bg-[#0b1120]">680px (Tall)</option>
                    <option value="820px" class="bg-[#0b1120]">820px (Monitor)</option>
                    <option value="960px" class="bg-[#0b1120]">960px (Ultra)</option>
                    <option value="none" class="bg-[#0b1120]">Full (No Scroll)</option>
                </select>
            </label>

            <button type="button" id="msm-density" class="px-2 py-1 rounded-lg bg-[#070b14] hover:bg-slate-800 border border-slate-700/80 text-slate-200 font-mono font-bold text-[10px] cursor-pointer transition" title="Toggle Compact / Normal row density">
                Compact
            </button>

            <div class="flex items-center bg-[#070b14] border border-slate-700/80 rounded-lg p-0.5 font-mono">
                <button type="button" id="msm-prev" class="px-2 py-0.5 hover:bg-slate-800 rounded cursor-pointer text-slate-300 hover:text-white" title="Previous Candle (←)">◀</button>
                <span id="msm-cur-time" class="px-2.5 py-0.5 text-cyan-300 font-black tracking-wide">--:--</span>
                <button type="button" id="msm-next" class="px-2 py-0.5 hover:bg-slate-800 rounded cursor-pointer text-slate-300 hover:text-white" title="Next Candle (→)">▶</button>
                <button type="button" id="msm-play" class="px-2.5 py-0.5 ml-0.5 rounded bg-cyan-500/20 border border-cyan-400/30 text-cyan-200 hover:bg-cyan-500/30 font-bold cursor-pointer transition" title="Play / Pause (Space)">Play</button>
            </div>
        </div>
    </div>

    {{-- ── EXECUTIVE METRICS DECK: 3 HORIZON GAUGES + REGIME + TIER S/A/B/C ── --}}
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-2">
        <div class="lg:col-span-5 grid grid-cols-3 gap-2">
            @foreach([['5m', '5M PULSE', 'Latest Bar'], ['15m', '15M MOM', '3-Bar Rolling'], ['day', 'DAY CUM', '09:15 → Now']] as [$key, $lbl, $sub])
                <div id="msm-card-{{ $key }}" class="msm-panel rounded-xl px-3 py-2 flex flex-col justify-between transition-all duration-200">
                    <div class="flex items-center justify-between gap-1">
                        <div>
                            <div class="text-[9px] font-black uppercase tracking-widest text-slate-400">{{ $lbl }}</div>
                            <div class="text-[8.5px] text-slate-500 font-mono">{{ $sub }}</div>
                        </div>
                        <span id="msm-dir-{{ $key }}" class="text-[9px] font-mono font-black px-1.5 py-0.5 rounded-md bg-slate-800 text-slate-300">--</span>
                    </div>
                    <div class="flex items-baseline justify-between mt-1">
                        <div id="msm-score-{{ $key }}" class="text-xl sm:text-2xl font-black font-mono leading-none tracking-tight text-white">0.0%</div>
                    </div>
                    <div class="mt-2 h-2 bg-[#060a14] rounded-full overflow-hidden border border-slate-800/90 relative">
                        <div class="absolute left-1/2 top-0 bottom-0 w-px bg-slate-500/80 z-10"></div>
                        <div id="msm-bar-{{ $key }}" class="h-full transition-all duration-200 rounded-full bg-slate-500" style="width:0%; margin-left:50%"></div>
                    </div>
                </div>
            @endforeach
        </div>

        <div id="msm-regime-card" class="lg:col-span-3 msm-panel rounded-xl px-3 py-2 flex flex-col justify-between transition-all duration-200">
            <div class="flex items-center justify-between gap-2">
                <div>
                    <div class="text-[9px] uppercase tracking-widest text-slate-400 font-bold">Market Regime</div>
                    <div id="msm-regime" class="text-base font-black font-mono leading-tight text-white mt-0.5">--</div>
                </div>
                <span id="msm-alignment" class="px-2 py-0.5 rounded-md text-[9.5px] font-black font-mono bg-slate-800 text-slate-200 border border-slate-700">--</span>
            </div>
            <div class="grid grid-cols-3 gap-1.5 pt-1.5 border-t border-slate-800/90 text-[10px] font-mono">
                <div class="bg-[#070b14] rounded px-1.5 py-0.5 flex flex-col">
                    <span class="text-[8px] text-slate-500 uppercase">Spot</span>
                    <strong id="msm-spot" class="text-white leading-tight">--</strong>
                </div>
                <div class="bg-[#070b14] rounded px-1.5 py-0.5 flex flex-col">
                    <span class="text-[8px] text-slate-500 uppercase">Streak</span>
                    <strong id="msm-streak" class="text-cyan-300 leading-tight">0b</strong>
                </div>
                <div class="bg-[#070b14] rounded px-1.5 py-0.5 flex flex-col">
                    <span class="text-[8px] text-slate-500 uppercase">Factors</span>
                    <strong id="msm-active" class="text-slate-200 leading-tight">0/38</strong>
                </div>
            </div>
        </div>

        {{-- Tier S / A / B / C Enterprise Trust Cards --}}
        <div class="lg:col-span-4 grid grid-cols-4 gap-1.5" id="msm-tier-cards"></div>
    </div>

    {{-- ── TOP-3 SO FAR (CAUSAL 09:15 → CURRENT BAR) + CLUSTER ALERT ── --}}
    <div class="msm-panel rounded-xl px-3 py-1.5 flex flex-wrap items-center justify-between gap-2 text-[10.5px] font-mono">
        <div class="flex flex-wrap items-center gap-1.5 min-w-0">
            <span class="px-1.5 py-0.5 rounded bg-amber-500/15 border border-amber-400/40 text-amber-300 text-[9px] font-black uppercase tracking-wider shrink-0">
                ★ Top-3 So Far <span id="msm-top3-cutoff" class="text-amber-200">(≤ --:--)</span>
            </span>
            <div id="msm-top3-list" class="flex flex-wrap items-center gap-1.5"></div>
            <span id="msm-cluster-alert" class="hidden px-2 py-0.5 rounded-full text-[9.5px] font-black uppercase tracking-wide border animate-pulse"></span>
        </div>
        <div id="msm-day-entries" class="flex flex-wrap items-center gap-1.5"></div>
    </div>

    {{-- ── STORY NARRATIVE LINE ── --}}
    <div class="msm-panel rounded-lg px-3 py-1 flex flex-wrap items-center justify-between gap-2 text-[10.5px] font-mono">
        <div class="truncate max-w-full xl:max-w-[70%]">
            <span class="text-cyan-400 font-black mr-1.5 tracking-wider">STORY</span>
            <span id="msm-story" class="text-slate-200">Loading…</span>
        </div>
        <div id="msm-prev-strip" class="hidden md:flex items-center gap-1.5 text-[9.5px] text-slate-400"></div>
    </div>

    {{-- ── 8 FACTOR GROUP CARDS WITH DIVERGING MINI SPARK-BARS (SINGLE ROW A–H) ── --}}
    <div id="msm-groups" class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-8 gap-1"></div>

    {{-- ── 44-FACTOR × 5-MIN TIMELINE HEATMAP MATRIX ── --}}
    <div class="msm-panel rounded-xl p-2 space-y-1.5">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex flex-wrap items-center gap-2">
                <h2 class="text-[11px] font-black uppercase tracking-widest text-slate-200"><span id="msm-factor-title-count">44</span>-Factor × 5-Min Heatmap</h2>
                <div class="hidden sm:flex items-center gap-1.5 text-[9px] font-mono text-slate-400">
                    <span class="inline-flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-sm bg-slate-800 inline-block" style="outline:1.5px solid rgba(251,191,36,0.95)"></span>#1 Peak</span>
                    <span class="inline-flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-sm bg-slate-800 inline-block" style="outline:1px solid rgba(56,189,248,0.8)"></span>#2</span>
                    <span class="inline-flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-sm bg-slate-800 inline-block" style="outline:1px dashed rgba(192,132,252,0.7)"></span>#3</span>
                    <span class="text-slate-600">·</span>
                    <label class="inline-flex items-center gap-1 cursor-pointer text-amber-300 font-bold">
                        <input type="checkbox" id="msm-show-top3" checked class="accent-amber-400 cursor-pointer">
                        Highlight Top-3 So Far
                    </label>
                </div>
            </div>
            <div class="flex items-center gap-2 text-[10px]">
                <div class="flex bg-[#070b14] border border-slate-700/80 rounded-lg p-0.5 font-mono">
                    <button type="button" data-hz="s5" class="msm-hz px-2 py-0.5 rounded text-slate-400 hover:text-white cursor-pointer">5m</button>
                    <button type="button" data-hz="s15" class="msm-hz px-2 py-0.5 rounded text-slate-400 hover:text-white cursor-pointer">15m</button>
                    <button type="button" data-hz="sd" class="msm-hz px-2 py-0.5 rounded bg-cyan-500 text-slate-950 font-black cursor-pointer">Day</button>
                </div>
                <div class="hidden sm:flex items-center gap-1 font-mono text-[9px]">
                    <span class="px-1.5 py-0.5 rounded bg-rose-600 text-white font-bold">-2</span>
                    <span class="px-1.5 py-0.5 rounded bg-rose-900/90 text-rose-200">-1</span>
                    <span class="px-1.5 py-0.5 rounded bg-slate-800 text-slate-400">0</span>
                    <span class="px-1.5 py-0.5 rounded bg-emerald-900/90 text-emerald-200">+1</span>
                    <span class="px-1.5 py-0.5 rounded bg-emerald-500 text-slate-950 font-bold">+2</span>
                </div>
            </div>
        </div>

        <div id="msm-hm-scroll" class="overflow-x-auto overflow-y-auto border border-slate-800/90 rounded-lg bg-[#060a14]" style="max-height: 62vh;">
            <table class="border-collapse font-mono w-max min-w-full" id="msm-heatmap">
                <thead id="msm-hm-head" class="sticky top-0 z-30"></thead>
                <tbody id="msm-hm-body"></tbody>
            </table>
        </div>
    </div>
</div>

<script>
(() => {
    const apiUrl = @json(route('api.labs.market-story-matrix.data'));
    let bars = [];
    let groupsMeta = @json($groupsMeta);
    let dayEntries = [];
    let tierSummary = {};
    let selectedIdx = 0;
    let horizon = 'sd';
    let compact = true;
    let showTop3 = true;
    let playTimer = null;

    const $ = id => document.getElementById(id);

    const TIER_STYLES = {
        TIER_S: { label: 'TIER S', border: 'border-amber-400/60', text: 'text-amber-300', bg: 'bg-gradient-to-b from-amber-950/45 to-[#0b1120]' },
        TIER_A: { label: 'TIER A', border: 'border-cyan-400/55', text: 'text-cyan-300', bg: 'bg-gradient-to-b from-cyan-950/40 to-[#0b1120]' },
        TIER_B: { label: 'TIER B', border: 'border-indigo-400/45', text: 'text-indigo-300', bg: 'bg-gradient-to-b from-indigo-950/35 to-[#0b1120]' },
        TIER_C: { label: 'TIER C', border: 'border-rose-400/40', text: 'text-rose-300', bg: 'bg-gradient-to-b from-rose-950/30 to-[#0b1120]' },
    };

    function applyHeight(val) {
        const box = $('msm-hm-scroll');
        if (!box) return;
        if (val === 'none') {
            box.style.maxHeight = 'none';
            box.style.overflowY = 'visible';
        } else if (val === 'auto') {
            const top = box.getBoundingClientRect().top;
            const avail = Math.max(360, window.innerHeight - top - 18);
            box.style.maxHeight = avail + 'px';
            box.style.overflowY = 'auto';
        } else {
            box.style.maxHeight = val;
            box.style.overflowY = 'auto';
        }
    }

    const savedH = localStorage.getItem('msm_hm_height') || 'auto';
    $('msm-height').value = savedH;
    $('msm-height').addEventListener('change', e => {
        localStorage.setItem('msm_hm_height', e.target.value);
        applyHeight(e.target.value);
    });
    window.addEventListener('resize', () => {
        if ($('msm-height').value === 'auto') applyHeight('auto');
    });

    function cellClass(val, active) {
        if (!active) return 'bg-[#070c17] text-slate-700';
        if (val >= 1.5) return 'bg-emerald-500 text-slate-950 font-black';
        if (val >= 0.5) return 'bg-emerald-800/90 text-emerald-100';
        if (val > 0.15) return 'bg-emerald-950/90 text-emerald-300';
        if (val <= -1.5) return 'bg-rose-600 text-white font-black';
        if (val <= -0.5) return 'bg-rose-900/90 text-rose-100';
        if (val < -0.15) return 'bg-rose-950/90 text-rose-300';
        return 'bg-slate-900/75 text-slate-500';
    }

    function scoreColor(pct) {
        if (pct >= 30) return 'text-emerald-400';
        if (pct >= 10) return 'text-emerald-300';
        if (pct <= -30) return 'text-rose-400';
        if (pct <= -10) return 'text-rose-300';
        return 'text-slate-300';
    }

    function setGauge(key, pct) {
        const val = Number(pct || 0);
        const scoreEl = $('msm-score-' + key);
        const dirEl = $('msm-dir-' + key);
        const barEl = $('msm-bar-' + key);
        const cardEl = $('msm-card-' + key);
        scoreEl.textContent = (val > 0 ? '+' : '') + val.toFixed(1) + '%';
        scoreEl.className = 'text-xl sm:text-2xl font-black font-mono leading-none tracking-tight ' + scoreColor(val);
        const dir = val >= 15 ? 'BULL' : (val <= -15 ? 'BEAR' : 'FLAT');
        dirEl.textContent = dir;
        dirEl.className = 'text-[9px] font-mono font-black px-1.5 py-0.5 rounded-md ' +
            (dir === 'BULL' ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-400/35' :
             (dir === 'BEAR' ? 'bg-rose-500/20 text-rose-300 border border-rose-400/35' : 'bg-slate-800 text-slate-400 border border-slate-700'));
        const halfW = Math.min(50, Math.abs(val) / 2);
        barEl.style.marginLeft = (val >= 0 ? 50 : 50 - halfW) + '%';
        barEl.style.width = halfW + '%';
        barEl.className = 'h-full transition-all duration-200 rounded-full ' + (val >= 0 ? 'bg-gradient-to-r from-emerald-500 to-teal-300' : 'bg-gradient-to-l from-rose-500 to-orange-400');
        cardEl.classList.remove('msm-glow-bull', 'msm-glow-bear');
        if (val >= 35) cardEl.classList.add('msm-glow-bull');
        else if (val <= -35) cardEl.classList.add('msm-glow-bear');
    }

    function computeCausalTop3() {
        // Strictly causal: look ONLY at bars[0 .. selectedIdx] using the ACTIVE horizon (5m / 15m / Day)
        const hzScoreKey = horizon === 's5' ? 'score_5m' : (horizon === 's15' ? 'score_15m' : 'score_day');
        const slice = bars.slice(0, selectedIdx + 1);
        const compRanked = slice.map((b, i) => ({
            idx: i,
            time: b.bar_time,
            val: Number(b[hzScoreKey] || 0),
            dayVal: Number(b.score_day || 0),
            abs: Math.abs(Number(b[hzScoreKey] || 0)),
            spot: Number(b.close_price || 0),
        })).sort((a, b) => b.abs - a.abs);

        const top3Bars = compRanked.slice(0, 3);
        const barRankMap = {};
        top3Bars.forEach((t, r) => { barRankMap[t.idx] = r + 1; });

        // Per-factor Top-3 bars up to selectedIdx (based on active horizon magnitude)
        const factorRanks = {}; // `${fIdx}|${barIdx}` => 1 | 2 | 3
        let curTop3ClusterBull = 0;
        let curTop3ClusterBear = 0;

        const refFactors = bars[0]?.factors_json || [];
        refFactors.forEach((rf, fIdx) => {
            const cands = [];
            for (let i = 0; i <= selectedIdx; i++) {
                const f = (bars[i].factors_json || [])[fIdx];
                if (!f || !f.active) continue;
                const v = Number(f[horizon] || 0);
                if (Math.abs(v) < 0.25) continue;
                cands.push({ i, abs: Math.abs(v), v });
            }
            cands.sort((a, b) => b.abs - a.abs || b.i - a.i);
            cands.slice(0, 3).forEach((c, r) => {
                factorRanks[`${fIdx}|${c.i}`] = r + 1;
                if (c.i === selectedIdx) {
                    if (c.v > 0) curTop3ClusterBull++;
                    else curTop3ClusterBear++;
                }
            });
        });

        return { top3Bars, barRankMap, factorRanks, curTop3ClusterBull, curTop3ClusterBear };
    }

    function renderTierCards() {
        // Compute selected-day Tier stats alongside 30-day cumulative benchmark
        const dayStats = {};
        ['TIER_S', 'TIER_A', 'TIER_B', 'TIER_C'].forEach(tk => {
            dayStats[tk] = { count: 0, wins: 0, tot_opt: 0 };
        });
        dayEntries.forEach(e => {
            if (!dayStats[e.tier]) return;
            dayStats[e.tier].count++;
            if (e.opt_pnl > 0) dayStats[e.tier].wins++;
            dayStats[e.tier].tot_opt += Number(e.opt_pnl || 0);
        });

        $('msm-tier-cards').innerHTML = ['TIER_S', 'TIER_A', 'TIER_B', 'TIER_C'].map(tk => {
            const st = TIER_STYLES[tk];
            const d = tierSummary[tk] || { count: 0, wr: 0, tot_opt: 0, avg_opt: 0, best: null, worst: null };
            const td = dayStats[tk];
            const tdPnl = Number(td.tot_opt.toFixed(1));
            const tdCls = tdPnl > 0 ? 'text-emerald-300' : (tdPnl < 0 ? 'text-rose-300' : 'text-slate-500');
            const pnlCls = d.tot_opt > 0 ? 'text-emerald-400' : (d.tot_opt < 0 ? 'text-rose-400' : 'text-slate-400');
            return `<div class="${st.bg} border ${st.border} rounded-xl px-2 py-1.5 flex flex-col justify-between" title="${st.label} (±30p Option TP/SL @ Δ=0.50)\nSelected Day: ${td.count} trade(s), ${td.wins}W, ${tdPnl > 0 ? '+' : ''}${tdPnl}p\nAll Days (30d): ${d.count} trades | WR: ${d.wr}% | Total: ${d.tot_opt > 0 ? '+' : ''}${d.tot_opt}p\nBest: ${d.best ?? '-'}p | Worst: ${d.worst ?? '-'}p">
                <div class="flex items-center justify-between">
                    <span class="text-[8.5px] font-black tracking-wider ${st.text}">${st.label}</span>
                    <span class="text-[8.5px] font-mono px-1 rounded bg-slate-900/80 ${td.count > 0 ? 'text-white font-bold' : 'text-slate-500'}">${td.count > 0 ? `${td.count}d` : '0d'}</span>
                </div>
                <div class="flex items-baseline justify-between gap-1">
                    <div class="text-sm font-black font-mono leading-tight ${d.wr >= 60 ? 'text-emerald-300' : 'text-white'}">${d.wr}%</div>
                    <div class="text-[9px] font-mono font-bold ${tdCls}">${td.count > 0 ? `${tdPnl > 0 ? '+' : ''}${tdPnl}p` : '—'}</div>
                </div>
                <div class="text-[8px] font-mono ${pnlCls} opacity-90">All(${d.count}): ${d.tot_opt > 0 ? '+' : ''}${d.tot_opt}p</div>
            </div>`;
        }).join('');
    }

    function renderDayEntries() {
        const el = $('msm-day-entries');
        if (!dayEntries.length) {
            el.innerHTML = '<span class="text-[10px] text-slate-500">No Tier entries today</span>';
            return;
        }
        el.innerHTML = dayEntries.map(e => {
            const st = TIER_STYLES[e.tier] || TIER_STYLES.TIER_C;
            const pnlCls = e.opt_pnl > 0 ? 'text-emerald-300' : (e.opt_pnl < 0 ? 'text-rose-300' : 'text-slate-300');
            return `<button type="button" onclick="window.__msmSelect(${e.bar_index}, true)"
                class="px-2 py-0.5 rounded-md border ${st.border} ${st.bg} hover:brightness-125 cursor-pointer text-[10px] flex items-center gap-1 transition"
                title="${e.reason}\nEntry @ ${e.entry_spot} → Exit ${e.exit_time} (${e.exit_reason})\nMax: +${e.max_opt}p | Min: ${e.min_opt}p\n5m:${e.score_5m}% 15m:${e.score_15m}% Day:${e.score_day}%">
                <span class="font-black ${st.text}">${st.label}</span>
                <span class="text-slate-200">${e.direction} ${e.entry_time}</span>
                <span class="font-black ${pnlCls}">${e.opt_pnl > 0 ? '+' : ''}${e.opt_pnl}p</span>
            </button>`;
        }).join('');
    }

    function applyTop3Highlights(top3) {
        // Clear previous rank rings
        document.querySelectorAll('.msm-top1, .msm-top2, .msm-top3').forEach(el => {
            el.classList.remove('msm-top1', 'msm-top2', 'msm-top3');
        });
        if (!showTop3) return;

        Object.entries(top3.factorRanks).forEach(([k, rank]) => {
            const td = document.querySelector(`td[data-frk="${k}"]`);
            if (td) td.classList.add('msm-top' + rank);
        });
        // Also highlight Top-3 So Far on the sticky TOTAL 38F row!
        Object.entries(top3.barRankMap).forEach(([barIdx, rank]) => {
            const th = document.querySelector(`th[data-total-idx="${barIdx}"]`);
            if (th) th.classList.add('msm-top' + rank);
        });
    }

    function scrollActiveColIntoView() {
        const th = document.querySelector(`#msm-hm-head th[data-col-idx="${selectedIdx}"]`);
        if (th) {
            th.scrollIntoView({ behavior: 'smooth', inline: 'center', block: 'nearest' });
        }
    }

    function renderSelectedBar(shouldScroll = false) {
        if (!bars.length) return;
        selectedIdx = Math.max(0, Math.min(bars.length - 1, selectedIdx));
        const b = bars[selectedIdx];

        $('msm-cur-time').textContent = b.bar_time;
        setGauge('5m', b.score_5m);
        setGauge('15m', b.score_15m);
        setGauge('day', b.score_day);

        const regEl = $('msm-regime');
        regEl.textContent = b.regime;
        regEl.className = 'text-base font-black font-mono leading-tight mt-0.5 ' +
            (b.regime === 'TREND_BULL' ? 'text-emerald-400' :
             b.regime === 'TREND_BEAR' ? 'text-rose-400' :
             b.regime === 'VOLATILE' ? 'text-amber-400' : 'text-slate-300');

        const rc = $('msm-regime-card');
        rc.classList.remove('msm-glow-bull', 'msm-glow-bear', 'msm-glow-amber');
        if (b.regime === 'TREND_BULL') rc.classList.add('msm-glow-bull');
        else if (b.regime === 'TREND_BEAR') rc.classList.add('msm-glow-bear');
        else if (b.regime === 'VOLATILE') rc.classList.add('msm-glow-amber');

        const alEl = $('msm-alignment');
        alEl.textContent = b.alignment_state;
        alEl.className = 'px-2 py-0.5 rounded-md text-[9.5px] font-black font-mono ' +
            (b.alignment_state === 'ALIGNED_BULL' ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-400/40' :
             b.alignment_state === 'ALIGNED_BEAR' ? 'bg-rose-500/20 text-rose-300 border border-rose-400/40' :
             b.alignment_state.startsWith('REVERSAL') ? 'bg-amber-500/20 text-amber-300 border border-amber-400/40' :
             b.alignment_state === 'CONFLICT' ? 'bg-purple-500/20 text-purple-300 border border-purple-400/40' :
             'bg-slate-800 text-slate-300 border border-slate-700');

        $('msm-spot').textContent = b.close_price ? Number(b.close_price).toFixed(1) : '--';
        const p = Number(b.persistence_bars || 0);
        $('msm-streak').textContent = p === 0 ? '0b' : (p > 0 ? `+${p} BULL` : `${p} BEAR`);
        $('msm-streak').className = 'leading-tight ' + (p > 0 ? 'text-emerald-400' : (p < 0 ? 'text-rose-400' : 'text-slate-400'));
        $('msm-active').textContent = `${b.active_factors_count}/38`;
        $('msm-story').textContent = b.story_text || '--';

        // Visually emphasize the ACTIVE horizon gauge (5m / 15m / Day)
        const activeGaugeKey = horizon === 's5' ? '5m' : (horizon === 's15' ? '15m' : 'day');
        ['5m', '15m', 'day'].forEach(k => {
            const c = $('msm-card-' + k);
            const isAct = k === activeGaugeKey;
            c.classList.toggle('ring-1', isAct);
            c.classList.toggle('ring-cyan-400/90', isAct);
            c.classList.toggle('opacity-65', !isAct);
        });

        // Update Top-3 label with active horizon + cutoff time
        const hzLabel = horizon === 's5' ? '5M' : (horizon === 's15' ? '15M' : 'DAY');
        $('msm-top3-cutoff').textContent = `(${hzLabel} ≤ ${b.bar_time})`;

        // 8 Group cards (A–H) in a single compact horizontal row
        const gData = b.groups_json || {};
        const compactNames = {
            A: 'Prior-Day',
            B: 'VWAP/Struct',
            C: 'VP Shape',
            D: 'Breadth',
            E: 'Options/OI',
            F: 'Order Flow',
            G: '30-DOM',
            H: 'Gamma/TPO',
        };
        const titleCntEl = $('msm-factor-title-count');
        if (titleCntEl && Array.isArray(b.factors_json) && b.factors_json.length > 0) {
            titleCntEl.textContent = String(b.factors_json.length);
        }
        $('msm-groups').innerHTML = Object.entries(groupsMeta).map(([gk, label]) => {
            const g = gData[gk] || { pct_5m: 0, pct_15m: 0, pct_day: 0, active: 0 };
            const shortLbl = compactNames[gk] || label.split(' ').slice(0, 2).join(' ');
            const miniBar = (val) => {
                const w = Math.min(50, Math.abs(val) / 2);
                const ml = val >= 0 ? 50 : 50 - w;
                const bg = val >= 0 ? 'bg-emerald-400' : 'bg-rose-500';
                return `<div class="h-1 bg-[#060a14] rounded-full relative overflow-hidden flex-1"><div class="absolute left-1/2 top-0 bottom-0 w-px bg-slate-700"></div><div class="h-full ${bg}" style="width:${w}%;margin-left:${ml}%"></div></div>`;
            };
            const rowCls = key => horizon === key ? 'bg-cyan-500/10 rounded px-0.5 font-bold' : 'opacity-65 px-0.5';
            return `<div class="msm-panel rounded-lg px-1.5 py-1 min-w-0">
                <div class="flex items-center justify-between text-[9px] gap-1">
                    <span class="font-bold text-slate-200 truncate" title="${label}"><span class="text-cyan-400 font-black mr-0.5">${gk}</span>${shortLbl}</span>
                    <span class="text-[8px] text-slate-500 shrink-0">${g.active}</span>
                </div>
                <div class="space-y-0.5 mt-0.5 text-[8px]">
                    <div class="flex items-center gap-0.5 ${rowCls('s5')}"><span class="w-3.5 text-slate-400 shrink-0">5m</span>${miniBar(g.pct_5m)}<strong class="w-6 text-right shrink-0 ${scoreColor(g.pct_5m)}">${g.pct_5m > 0 ? '+' : ''}${Number(g.pct_5m).toFixed(0)}</strong></div>
                    <div class="flex items-center gap-0.5 ${rowCls('s15')}"><span class="w-3.5 text-slate-400 shrink-0">15m</span>${miniBar(g.pct_15m)}<strong class="w-6 text-right shrink-0 ${scoreColor(g.pct_15m)}">${g.pct_15m > 0 ? '+' : ''}${Number(g.pct_15m).toFixed(0)}</strong></div>
                    <div class="flex items-center gap-0.5 ${rowCls('sd')}"><span class="w-3.5 text-slate-400 shrink-0">D</span>${miniBar(g.pct_day)}<strong class="w-6 text-right shrink-0 ${scoreColor(g.pct_day)}">${g.pct_day > 0 ? '+' : ''}${Number(g.pct_day).toFixed(0)}</strong></div>
                </div>
            </div>`;
        }).join('');

        // Top-3 So Far (Strictly Causal!)
        const top3 = computeCausalTop3();
        const rColors = [
            'bg-amber-500/20 border-amber-400/70 text-amber-200',
            'bg-sky-500/15 border-sky-400/60 text-sky-200',
            'bg-purple-500/15 border-purple-400/50 text-purple-200',
        ];
        $('msm-top3-list').innerHTML = top3.top3Bars.map((t, idx) => `
            <button type="button" onclick="window.__msmSelect(${t.idx}, true)"
                class="px-2 py-0.5 rounded-md border ${rColors[idx]} hover:brightness-125 cursor-pointer text-[9.5px] font-bold flex items-center gap-1 transition">
                <span>#${idx + 1}</span>
                <span class="text-white">${t.time}</span>
                <span class="${t.val >= 0 ? 'text-emerald-300' : 'text-rose-300'}">${t.val > 0 ? '+' : ''}${t.val.toFixed(0)}%</span>
            </button>`).join('');

        // Top-3 Cluster Alert Badge
        const ca = $('msm-cluster-alert');
        const cBull = top3.curTop3ClusterBull;
        const cBear = top3.curTop3ClusterBear;
        if (Math.max(cBull, cBear) >= 8) {
            ca.classList.remove('hidden');
            const isB = cBull >= cBear;
            ca.textContent = `🔥 ${Math.max(cBull, cBear)} factors at Top-3 ${isB ? 'BULL' : 'BEAR'}`;
            ca.className = 'px-2 py-0.5 rounded-full text-[9.5px] font-black uppercase tracking-wide border animate-pulse ' +
                (isB ? 'bg-emerald-500/20 border-emerald-400/60 text-emerald-200' : 'bg-rose-500/20 border-rose-400/60 text-rose-200');
        } else {
            ca.classList.add('hidden');
        }

        // Active column crosshair highlight
        document.querySelectorAll('[data-col-idx]').forEach(el => {
            const isSel = Number(el.dataset.colIdx) === selectedIdx;
            el.classList.toggle('ring-2', isSel);
            el.classList.toggle('ring-cyan-400', isSel);
            el.classList.toggle('ring-inset', isSel);
        });

        const fMap = {};
        (b.factors_json || []).forEach(f => { fMap[f.id] = f; });
        const totCurEl = $('msm-total-cur');
        if (totCurEl) {
            const fm = v => (v > 0 ? '+' : '') + Math.round(Number(v || 0));
            totCurEl.innerHTML = `<span class="${scoreColor(b.score_5m)}">${fm(b.score_5m)}</span>/<span class="${scoreColor(b.score_15m)}">${fm(b.score_15m)}</span>/<span class="${scoreColor(b.score_day)}">${fm(b.score_day)}</span>`;
        }
        document.querySelectorAll('[data-cur-fid]').forEach(el => {
            const f = fMap[el.dataset.curFid];
            if (!f) return;
            const fmt = v => (v > 0 ? '+' : '') + Number(v).toFixed(1).replace('.0', '');
            el.innerHTML = `<span class="${scoreColor(f.s5*50)}">${fmt(f.s5)}</span>/<span class="${scoreColor(f.s15*50)}">${fmt(f.s15)}</span>/<span class="${scoreColor(f.sd*50)}">${fmt(f.sd)}</span>`;
        });

        applyTop3Highlights(top3);
        if (shouldScroll) scrollActiveColIntoView();
    }

    function renderHeatmap() {
        const head = $('msm-hm-head');
        const body = $('msm-hm-body');
        if (!bars.length) {
            head.innerHTML = '';
            body.innerHTML = '<tr><td class="p-6 text-center text-slate-400">No bars available for this date.</td></tr>';
            return;
        }

        const entryByIdx = {};
        dayEntries.forEach(e => { entryByIdx[e.bar_index] = e; });

        const py = compact ? 'py-[1.5px]' : 'py-1';
        const txtSz = compact ? 'text-[8.5px] leading-[12px]' : 'text-[10px] leading-tight';
        const colW = compact ? 'min-w-[31px]' : 'min-w-[40px]';
        const hzScoreKey = horizon === 's5' ? 'score_5m' : (horizon === 's15' ? 'score_15m' : 'score_day');
        const hzLbl = horizon === 's5' ? '5M' : (horizon === 's15' ? '15M' : 'DAY');

        const totalCellCls = (pct) => {
            if (pct >= 35) return 'bg-emerald-500 text-slate-950 font-black';
            if (pct >= 12) return 'bg-emerald-800/95 text-emerald-100 font-bold';
            if (pct <= -35) return 'bg-rose-600 text-white font-black';
            if (pct <= -12) return 'bg-rose-900/95 text-rose-100 font-bold';
            return 'bg-slate-800 text-slate-300 font-semibold';
        };

        head.innerHTML = `<tr class="bg-[#090e1a] border-b border-slate-800 ${txtSz}">
            <th class="sticky left-0 z-40 bg-[#090e1a] text-left px-2 py-1 border-r border-slate-800 w-[178px] min-w-[178px] max-w-[178px] text-slate-300 uppercase tracking-wider">Factor</th>
            <th class="sticky left-[178px] z-40 bg-[#090e1a] text-center px-1 py-1 border-r border-slate-800 w-[86px] min-w-[86px] max-w-[86px] text-cyan-300">5/15/D</th>
            ${bars.map((b, i) => {
                const ent = entryByIdx[i];
                const hdrCls = ent
                    ? (ent.tier === 'TIER_S' ? 'bg-amber-500/35 text-amber-200 font-black' : 'bg-cyan-600/30 text-cyan-200 font-bold')
                    : (b.shadow_triggered ? 'bg-amber-950/35 text-amber-300' : 'text-slate-400');
                return `<th data-col-idx="${i}" onclick="window.__msmSelect(${i}, false)"
                    class="px-0.5 py-1 cursor-pointer hover:bg-slate-800 border-r border-slate-900 ${colW} ${hdrCls}"
                    title="${b.bar_time} | Spot ${b.close_price} | 5m:${b.score_5m}% 15m:${b.score_15m}% Day:${b.score_day}%${ent ? '\n' + ent.tier + ' ' + ent.direction + ' (' + ent.exit_reason + ')' : ''}">
                    ${b.bar_time}
                </th>`;
            }).join('')}
        </tr>
        <tr class="bg-[#0d1424] border-b-2 border-cyan-500/40 ${txtSz}">
            <th class="sticky left-0 z-40 bg-[#0d1424] text-left px-2 py-1 border-r border-slate-800 w-[178px] min-w-[178px] max-w-[178px] text-amber-300 font-black uppercase tracking-wider">
                ★ TOTAL 38F (${hzLbl})
            </th>
            <th id="msm-total-cur" class="sticky left-[178px] z-40 bg-[#0d1424] text-center px-1 py-1 border-r border-slate-800 w-[86px] min-w-[86px] max-w-[86px] text-[8.5px] whitespace-nowrap">--</th>
            ${bars.map((b, i) => {
                const v = Number(b[hzScoreKey] || 0);
                const lbl = (v > 0 ? '+' : '') + Math.round(v);
                return `<th data-col-idx="${i}" data-total-idx="${i}" onclick="window.__msmSelect(${i}, false)"
                    class="px-0 py-1 cursor-pointer hover:brightness-110 border-r border-slate-950/80 ${colW} ${totalCellCls(v)}"
                    title="${b.bar_time} · OVERALL 38F\n5m: ${b.score_5m}% | 15m: ${b.score_15m}% | Day: ${b.score_day}%\nBull/Bear: ${b.bull_factors_count}B / ${b.bear_factors_count}S (${b.active_factors_count} active)\n${b.regime} · ${b.alignment_state}">
                    ${lbl}
                </th>`;
            }).join('')}
        </tr>`;

        const refFactors = bars[0].factors_json || [];
        let lastGrp = '';
        const rows = [];

        refFactors.forEach((rf, fIdx) => {
            if (rf.group !== lastGrp) {
                lastGrp = rf.group;
                rows.push(`<tr class="bg-slate-900 border-y border-slate-700/70">
                    <td colspan="2" class="sticky left-0 z-20 bg-slate-900 px-2 ${compact ? 'py-[1.5px]' : 'py-0.5'} font-black text-cyan-300 text-[8.5px] uppercase tracking-wider border-r border-slate-800 w-[264px] min-w-[264px] whitespace-nowrap">
                        Group ${rf.group} · ${groupsMeta[rf.group] || ''}
                    </td>
                    <td colspan="${bars.length}" class="bg-slate-900/55"></td>
                </tr>`);
            }
            rows.push(`<tr class="border-b border-slate-900/75 hover:bg-slate-800/30 ${txtSz}">
                <td class="sticky left-0 z-10 bg-[#0a0f1c] px-2 ${py} border-r border-slate-800 text-slate-200 w-[178px] min-w-[178px] max-w-[178px] truncate whitespace-nowrap" title="${rf.id}. ${rf.name}">
                    <span class="text-slate-500 mr-1">${rf.id}.</span>${rf.name}
                </td>
                <td data-cur-fid="${rf.id}" class="sticky left-[178px] z-10 bg-[#0a0f1c] px-1 ${py} border-r border-slate-800 text-center w-[86px] min-w-[86px] max-w-[86px] whitespace-nowrap">--</td>
                ${bars.map((b, i) => {
                    const f = (b.factors_json || [])[fIdx] || { s5: 0, s15: 0, sd: 0, active: false, raw: '' };
                    const v = Number(f[horizon] || 0);
                    const cls = cellClass(v, f.active);
                    const txt = f.active ? (v === 0 ? '·' : (v > 0 ? `+${v.toFixed(1).replace('.0','')}` : v.toFixed(1).replace('.0',''))) : '';
                    return `<td data-col-idx="${i}" data-frk="${fIdx}|${i}" onclick="window.__msmSelect(${i}, false)"
                        class="text-center border-r border-slate-950/70 px-0 ${py} cursor-pointer ${colW} ${cls}"
                        title="${b.bar_time} · ${rf.name}\nRaw: ${f.raw}\n5m: ${f.s5} | 15m: ${f.s15} | Day: ${f.sd}">${txt}</td>`;
                }).join('')}
            </tr>`);
        });

        body.innerHTML = rows.join('');
    }

    function renderPrev(data) {
        const p = data.prev_day;
        const pEl = $('msm-prev-strip');
        if (p && p.prev_date) {
            pEl.innerHTML = [
                `Prev ${p.prev_date}`,
                p.high ? `H:${Number(p.high).toFixed(0)}` : '',
                p.low ? `L:${Number(p.low).toFixed(0)}` : '',
                p.poc ? `POC:${Number(p.poc).toFixed(0)}` : '',
                p.shape || '',
            ].filter(Boolean).map(s => `<span class="px-1.5 py-0.5 rounded bg-[#070b14] border border-slate-800">${s}</span>`).join('');
        } else {
            pEl.innerHTML = '';
        }
    }

    async function loadDate(date, recompute = false) {
        stopPlay();
        $('msm-story').textContent = 'Loading Market Story Matrix…';
        const res = await fetch(`${apiUrl}?date=${encodeURIComponent(date)}${recompute ? '&recompute=1' : ''}`);
        const data = await res.json();
        bars = data.bars || [];
        dayEntries = data.day_entries || [];
        tierSummary = data.tier_summary || {};
        selectedIdx = dayEntries.length > 0 ? dayEntries[0].bar_index : Math.max(0, bars.length - 1);
        renderTierCards();
        renderDayEntries();
        renderPrev(data);
        renderHeatmap();
        applyHeight($('msm-height').value);
        renderSelectedBar(true);
    }

    function stopPlay() {
        if (playTimer) { clearInterval(playTimer); playTimer = null; }
        $('msm-play').textContent = 'Play';
    }

    function togglePlay() {
        if (playTimer) { stopPlay(); return; }
        if (selectedIdx >= bars.length - 1) selectedIdx = 0;
        $('msm-play').textContent = 'Pause';
        playTimer = setInterval(() => {
            if (selectedIdx >= bars.length - 1) { stopPlay(); return; }
            selectedIdx++;
            renderSelectedBar(true);
        }, 550);
    }

    window.__msmSelect = (i, scroll = false) => { stopPlay(); selectedIdx = i; renderSelectedBar(scroll); };

    $('msm-date').addEventListener('change', e => loadDate(e.target.value));
    $('msm-recompute').addEventListener('click', () => loadDate($('msm-date').value, true));
    $('msm-prev').addEventListener('click', () => { stopPlay(); selectedIdx = Math.max(0, selectedIdx - 1); renderSelectedBar(true); });
    $('msm-next').addEventListener('click', () => { stopPlay(); selectedIdx = Math.min(bars.length - 1, selectedIdx + 1); renderSelectedBar(true); });
    $('msm-play').addEventListener('click', togglePlay);
    $('msm-show-top3').addEventListener('change', e => {
        showTop3 = e.target.checked;
        applyTop3Highlights(computeCausalTop3());
    });
    $('msm-density').addEventListener('click', () => {
        compact = !compact;
        $('msm-density').textContent = compact ? 'Compact' : 'Normal';
        renderHeatmap();
        applyHeight($('msm-height').value);
        renderSelectedBar(false);
    });

    document.addEventListener('keydown', e => {
        const tag = (e.target && e.target.tagName) ? e.target.tagName.toLowerCase() : '';
        if (tag === 'input' || tag === 'select' || tag === 'textarea') return;
        if (e.key === 'ArrowLeft') {
            e.preventDefault();
            stopPlay();
            selectedIdx = Math.max(0, selectedIdx - 1);
            renderSelectedBar(true);
        } else if (e.key === 'ArrowRight') {
            e.preventDefault();
            stopPlay();
            selectedIdx = Math.min(bars.length - 1, selectedIdx + 1);
            renderSelectedBar(true);
        } else if (e.key === ' ') {
            e.preventDefault();
            togglePlay();
        }
    });

    document.querySelectorAll('.msm-hz').forEach(btn => {
        btn.addEventListener('click', () => {
            horizon = btn.dataset.hz;
            document.querySelectorAll('.msm-hz').forEach(b => {
                const active = b.dataset.hz === horizon;
                b.className = 'msm-hz px-2 py-0.5 rounded cursor-pointer ' + (active ? 'bg-cyan-500 text-slate-950 font-black' : 'text-slate-400 hover:text-white');
            });
            renderHeatmap();
            renderSelectedBar(false);
        });
    });

    // Smart 5-minute live auto-refresh (only for today's date during 09:15–15:35 IST; never interrupts backtesting)
    const todayIst = (() => {
        const parts = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Kolkata', year: 'numeric', month: '2-digit', day: '2-digit' }).formatToParts(new Date());
        const m = {}; parts.forEach(p => { m[p.type] = p.value; });
        return `${m.year}-${m.month}-${m.day}`;
    })();

    function isLiveMarketIst() {
        const parts = new Intl.DateTimeFormat('en-GB', { timeZone: 'Asia/Kolkata', weekday: 'short', hour: '2-digit', minute: '2-digit', hour12: false }).formatToParts(new Date());
        const m = {}; parts.forEach(p => { m[p.type] = p.value; });
        if (m.weekday === 'Sat' || m.weekday === 'Sun') return false;
        const mins = Number(m.hour) * 60 + Number(m.minute);
        return mins >= (9 * 60 + 15) && mins <= (15 * 60 + 35);
    }

    function updateLiveStatusBadge() {
        const el = $('msm-live-status');
        if (!el) return;
        const activeDate = $('msm-date').value;
        const isLive = activeDate === todayIst && isLiveMarketIst();
        el.textContent = isLive ? '● Auto 5m Live' : 'History Mode';
        el.className = 'hidden sm:inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full text-[9px] font-mono shrink-0 ' +
            (isLive ? 'bg-emerald-500/15 border border-emerald-400/40 text-emerald-300' : 'bg-slate-800/80 border border-slate-700 text-slate-400');
    }

    async function silentLiveRefresh() {
        if ($('msm-date').value !== todayIst || !isLiveMarketIst() || playTimer) return;
        const wasAtLatest = bars.length > 0 && selectedIdx === bars.length - 1;
        const prevLen = bars.length;
        try {
            const res = await fetch(`${apiUrl}?date=${encodeURIComponent(todayIst)}&recompute=1`);
            const data = await res.json();
            bars = data.bars || [];
            dayEntries = data.day_entries || [];
            tierSummary = data.tier_summary || {};
            if (wasAtLatest || bars.length > prevLen) {
                selectedIdx = Math.max(0, bars.length - 1);
            }
            renderTierCards();
            renderDayEntries();
            renderPrev(data);
            renderHeatmap();
            renderSelectedBar(wasAtLatest);
        } catch (err) {
            console.warn('Market Story live refresh skipped:', err);
        }
    }

    function scheduleNext5mTick() {
        const now = new Date();
        const sec = now.getSeconds();
        const min = now.getMinutes();
        const nextMin = min + (5 - (min % 5));
        let waitSec = (nextMin - min) * 60 + (10 - sec); // fire at :10 past every 5m mark
        if (waitSec <= 5) waitSec += 300;
        setTimeout(() => {
            updateLiveStatusBadge();
            silentLiveRefresh();
            setInterval(() => {
                updateLiveStatusBadge();
                silentLiveRefresh();
            }, 300000);
        }, waitSec * 1000);
    }

    $('msm-date').addEventListener('change', updateLiveStatusBadge);
    updateLiveStatusBadge();
    scheduleNext5mTick();

    loadDate(@json($selectedDate));
})();
</script>
@include('components.unified-alert-center')
@endsection
