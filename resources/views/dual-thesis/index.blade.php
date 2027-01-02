@extends('layouts.app')

@section('title', 'Dual-Index Stateful Thesis Engine | 1-Trade/Day Desk')

@push('styles')
<style>
    body { background: #060a12 !important; color: #e2e8f0; }
    .custom-scroll::-webkit-scrollbar { width: 5px; height: 5px; }
    .custom-scroll::-webkit-scrollbar-track { background: #0b1120; }
    .custom-scroll::-webkit-scrollbar-thumb { background: #334155; border-radius: 4px; }
</style>
@endpush

@section('content')
<div class="w-full px-3 py-2 space-y-3 text-slate-100">

    {{-- Header --}}
    <div class="flex flex-wrap items-center justify-between gap-2 bg-[#0d1424] border border-slate-800 rounded-xl px-3 py-2 shadow-lg">
        <div class="flex items-center gap-3 flex-wrap">
            <span class="px-2 py-0.5 rounded bg-gradient-to-r from-emerald-500 to-cyan-400 text-[10px] font-black tracking-wider text-slate-950 uppercase">STATEFUL V2</span>
            <h1 class="text-sm sm:text-base font-black tracking-tight text-white">Dual-Index Thesis Engine</h1>
            <span class="text-[10px] px-2 py-0.5 rounded-full bg-slate-900 border border-slate-700 text-slate-300 font-semibold">1 High-Conviction Trade / Day • Zero Whipsaw Flips</span>
            <a href="{{ url('/dual-index-confluence') }}" class="px-2 py-0.5 rounded bg-amber-500/15 border border-amber-500/40 text-amber-300 hover:bg-amber-500/25 text-[11px] font-bold">← Old Scorecard</a>
            <a href="{{ url('/basket-c-desk') }}" class="px-2 py-0.5 rounded bg-emerald-500/15 border border-emerald-500/40 text-emerald-300 hover:bg-emerald-500/25 text-[11px] font-bold">Basket C Desk ↗</a>
        </div>

        <div class="flex flex-wrap items-center gap-2 text-[11px]">
            <label class="flex items-center gap-1 text-slate-400">
                <span>Date</span>
                <select id="th-date" class="bg-slate-950 border border-slate-700 rounded px-2 py-1 text-slate-100 font-mono text-[11px]">
                    @foreach($availableDates as $d)
                        <option value="{{ $d }}" {{ $d === $selectedDate ? 'selected' : '' }}>{{ $d }}</option>
                    @endforeach
                </select>
            </label>
            <label class="flex items-center gap-1 text-slate-400">
                <span>As-Of</span>
                <input id="th-asof" type="time" class="bg-slate-950 border border-slate-700 rounded px-1.5 py-0.5 text-slate-100 font-mono text-[11px]">
            </label>
            <button id="th-live-btn" type="button" class="px-2 py-1 rounded bg-slate-800 border border-slate-600 text-slate-200 hover:bg-slate-700 font-bold cursor-pointer">Live</button>
            <button id="th-scan-btn" type="button" class="px-2.5 py-1 rounded bg-emerald-500 hover:bg-emerald-400 text-slate-950 font-black cursor-pointer">⚡ Scan &amp; Persist</button>
        </div>
    </div>

    {{-- Prior-Day Structural Anchor + FII/DII Context Strip --}}
    <div id="th-prior-strip" class="grid grid-cols-2 md:grid-cols-6 gap-2 text-[11px]">
        <div class="bg-[#0d1424] border border-slate-800 rounded-lg px-2.5 py-1.5">
            <div class="text-[9px] uppercase text-slate-400 font-bold">Open vs Prior Day</div>
            <div id="pd-open-pos" class="font-black text-amber-300 font-mono">--</div>
        </div>
        <div class="bg-[#0d1424] border border-slate-800 rounded-lg px-2.5 py-1.5">
            <div class="text-[9px] uppercase text-slate-400 font-bold">PDH / PDL</div>
            <div id="pd-hl" class="font-bold text-slate-100 font-mono">-- / --</div>
        </div>
        <div class="bg-[#0d1424] border border-slate-800 rounded-lg px-2.5 py-1.5">
            <div class="text-[9px] uppercase text-slate-400 font-bold">Prior VAH / VAL</div>
            <div id="pd-va" class="font-bold text-cyan-300 font-mono">-- / --</div>
        </div>
        <div class="bg-[#0d1424] border border-slate-800 rounded-lg px-2.5 py-1.5">
            <div class="text-[9px] uppercase text-slate-400 font-bold">Prior POC / Shape</div>
            <div id="pd-poc" class="font-bold text-slate-200 font-mono">--</div>
        </div>
        <div class="bg-[#0d1424] border border-slate-800 rounded-lg px-2.5 py-1.5">
            <div class="text-[9px] uppercase text-slate-400 font-bold">Opening Range (09:15–09:45)</div>
            <div id="or-range" class="font-bold text-indigo-300 font-mono">-- – --</div>
        </div>
        <div class="bg-[#0d1424] border border-slate-800 rounded-lg px-2.5 py-1.5">
            <div class="text-[9px] uppercase text-slate-400 font-bold">Prior FII Fut Long % (Context)</div>
            <div id="fii-ctx" class="font-bold text-slate-200 font-mono">--</div>
        </div>
    </div>

    {{-- Unified 5m Stateful Timeline Strip --}}
    <section class="bg-[#0d1424] border border-slate-800 rounded-xl overflow-hidden shadow-lg">
        <div class="px-3 py-1.5 bg-slate-950 border-b border-slate-800 flex flex-wrap items-center justify-between gap-2 text-[10px]">
            <div class="flex items-center gap-2">
                <span class="font-black uppercase tracking-wider text-cyan-300">🕒 Unified Causal 5m Timeline (Exact Match With Scorecard)</span>
                <span id="th-flips-badge" class="px-1.5 py-0.5 rounded bg-emerald-950 border border-emerald-500/40 text-emerald-300 font-mono font-bold">Flips: 0</span>
                <span id="th-trades-badge" class="px-1.5 py-0.5 rounded bg-sky-950 border border-sky-500/40 text-sky-300 font-mono font-bold">Trades: 0</span>
            </div>
            <div class="flex flex-wrap items-center gap-2 text-[9px] font-bold">
                <span class="flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-sm bg-slate-600"></span>Observing</span>
                <span class="flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-sm bg-slate-800 border border-slate-600"></span>Balanced</span>
                <span class="flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-sm bg-amber-400"></span>Prepare</span>
                <span class="flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-sm bg-emerald-400"></span>Buy/Hold CE</span>
                <span class="flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-sm bg-rose-400"></span>Buy/Hold PE</span>
                <span class="flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-sm bg-purple-500"></span>Invalidated/Cool</span>
                <span class="flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-sm bg-cyan-400"></span>Profit Lock</span>
            </div>
        </div>
        <div class="px-2.5 py-2">
            <div id="th-strip" class="flex w-full gap-0.5 min-h-[28px] items-center">
                <span class="text-[10px] text-slate-500">Loading timeline...</span>
            </div>
            <div class="flex w-full justify-between text-[8.5px] font-mono text-slate-500 mt-1 px-0.5">
                <span>09:15</span><span>10:30</span><span>11:45</span><span>13:00</span><span>14:15</span><span>15:25</span>
            </div>
        </div>
    </section>

    {{-- Hero Grid: Active Thesis | Events Log | Session Trades --}}
    <div class="grid grid-cols-1 xl:grid-cols-12 gap-3 items-start">

        {{-- Active Thesis Card --}}
        <section class="xl:col-span-5 bg-[#0d1424] border-2 border-slate-700 rounded-2xl p-4 shadow-2xl space-y-3" id="th-hero-card">
            <div class="flex items-center justify-between gap-2">
                <div>
                    <div class="text-[10px] uppercase tracking-widest font-black text-slate-400">Who Is In Control</div>
                    <div id="th-controller" class="text-lg font-black text-slate-200">--</div>
                </div>
                <div class="text-right">
                    <div class="text-[10px] uppercase text-slate-400 font-bold">As Of</div>
                    <div id="th-asof-lbl" class="font-mono text-sm font-black text-cyan-300">--:--</div>
                </div>
            </div>

            <div class="text-center py-3 rounded-xl bg-slate-950/90 border border-slate-800">
                <div id="th-state-badge" class="inline-block px-3 py-1 rounded-full text-xs font-black tracking-wider uppercase bg-slate-800 text-slate-300">BALANCED</div>
                <div id="th-verdict" class="mt-2 text-3xl sm:text-4xl font-black tracking-tight text-slate-200">WAIT / NO TRADE</div>
                <div id="th-note" class="mt-2 px-3 text-xs text-slate-300 leading-relaxed">--</div>
            </div>

            <div class="grid grid-cols-3 gap-2 text-center font-mono text-[11px]">
                <div class="rounded-lg bg-slate-950 border border-slate-800 p-2">
                    <div class="text-[9px] text-slate-400 uppercase font-sans font-bold">Control Score</div>
                    <div id="th-ctrl-score" class="text-lg font-black text-slate-200">0</div>
                </div>
                <div class="rounded-lg bg-slate-950 border border-slate-800 p-2">
                    <div class="text-[9px] text-slate-400 uppercase font-sans font-bold">3-Bar OFI (Δ/Vol)</div>
                    <div id="th-ofi" class="text-lg font-black text-cyan-300">0%</div>
                </div>
                <div class="rounded-lg bg-slate-950 border border-slate-800 p-2">
                    <div class="text-[9px] text-slate-400 uppercase font-sans font-bold">Protected Stop</div>
                    <div id="th-inv" class="text-lg font-black text-amber-300">--</div>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-2 text-[10.5px] font-mono">
                <div class="rounded-lg bg-slate-950 border border-slate-800 px-2.5 py-1.5 flex justify-between">
                    <span class="text-slate-400 font-sans">NIFTY Spot</span>
                    <span id="th-spot" class="font-bold text-white">--</span>
                </div>
                <div class="rounded-lg bg-slate-950 border border-slate-800 px-2.5 py-1.5 flex justify-between">
                    <span class="text-slate-400 font-sans">CVD / Bar Δ</span>
                    <span id="th-cvd" class="font-bold text-slate-200">--</span>
                </div>
                <div class="rounded-lg bg-slate-950 border border-slate-800 px-2.5 py-1.5 flex justify-between">
                    <span class="text-slate-400 font-sans">NF / BN 15m Story</span>
                    <span id="th-s15" class="font-bold text-slate-200">-- / --</span>
                </div>
                <div class="rounded-lg bg-slate-950 border border-slate-800 px-2.5 py-1.5 flex justify-between">
                    <span class="text-slate-400 font-sans">NF / BN OI Skew</span>
                    <span id="th-oi" class="font-bold text-slate-200">-- / --</span>
                </div>
            </div>
        </section>

        {{-- Session State Transitions & Trades --}}
        <section class="xl:col-span-7 space-y-3">
            <div class="bg-[#0d1424] border border-slate-800 rounded-xl overflow-hidden shadow-lg">
                <div class="px-3 py-1.5 bg-slate-950 border-b border-slate-800 text-[11px] font-black uppercase tracking-wider text-emerald-300">Session Trade Log (Selected Date)</div>
                <div id="th-day-trades" class="p-2.5 text-[11px] overflow-x-auto">
                    <div class="text-slate-500 text-center py-4">No confirmed primary trade on this date.</div>
                </div>
            </div>

            <div class="bg-[#0d1424] border border-slate-800 rounded-xl overflow-hidden shadow-lg">
                <div class="px-3 py-1.5 bg-slate-950 border-b border-slate-800 text-[11px] font-black uppercase tracking-wider text-amber-300">State Transitions (Why The Thesis Changed)</div>
                <div id="th-events" class="p-2 space-y-1.5 max-h-56 overflow-y-auto custom-scroll text-[11px]"></div>
            </div>
        </section>
    </div>

    {{-- 23-Day Causal Backtest Scorecard --}}
    <section class="bg-[#0d1424] border border-cyan-500/30 rounded-xl overflow-hidden shadow-lg">
        <div class="px-3 py-2 bg-slate-950 border-b border-slate-800 flex flex-wrap items-center justify-between gap-2">
            <div>
                <span class="text-xs font-black uppercase tracking-wider text-cyan-300">📊 1-Month Causal Backtest (Zero Look-Ahead)</span>
                <span id="bt-range" class="ml-2 text-[10px] font-mono text-slate-400">Loading...</span>
            </div>
            <button id="bt-refresh-btn" type="button" class="px-2.5 py-1 rounded bg-cyan-600/25 border border-cyan-500/50 text-cyan-200 hover:bg-cyan-600/40 text-[11px] font-bold cursor-pointer">↻ Run Backtest</button>
        </div>

        <div id="bt-kpis" class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-8 gap-2 p-3 text-center font-mono text-[11px]"></div>

        <div class="px-3 pb-3 overflow-x-auto">
            <table class="w-full text-[11px] font-mono border-collapse">
                <thead>
                    <tr class="bg-slate-950 text-slate-400 border-b border-slate-800 text-left">
                        <th class="px-2 py-1.5">Date</th>
                        <th class="px-2 py-1.5">Dir</th>
                        <th class="px-2 py-1.5">Entry</th>
                        <th class="px-2 py-1.5">Exit</th>
                        <th class="px-2 py-1.5">Stop/Inv</th>
                        <th class="px-2 py-1.5">Reason</th>
                        <th class="px-2 py-1.5 text-right">PnL (pts)</th>
                        <th class="px-2 py-1.5 text-right">MFE</th>
                        <th class="px-2 py-1.5 text-right">MAE</th>
                    </tr>
                </thead>
                <tbody id="bt-trades-body" class="divide-y divide-slate-800/70"></tbody>
            </table>
        </div>
    </section>
</div>

<script>
(() => {
    const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const fmt = (v, d = 1) => (v === null || v === undefined || v === '') ? '--' : Number(v).toFixed(d);

    const barColor = (s) => ({
        OBSERVING: 'bg-slate-600',
        BALANCED: 'bg-slate-800 border border-slate-600',
        CONFLICT_CHOP: 'bg-slate-700',
        PREPARE_CE: 'bg-amber-400',
        PREPARE_PE: 'bg-amber-500',
        BUY_CE: 'bg-emerald-300 ring-1 ring-white',
        HOLD_CE: 'bg-emerald-500',
        BUY_PE: 'bg-rose-300 ring-1 ring-white',
        HOLD_PE: 'bg-rose-500',
        INVALIDATED: 'bg-purple-500',
        COOLDOWN: 'bg-purple-700',
        PROFIT_LOCKED: 'bg-cyan-400',
    }[s] || 'bg-slate-700');

    const stateBadgeCls = (s) => {
        if (s === 'BUY_CE' || s === 'HOLD_CE') return 'bg-emerald-500/25 border border-emerald-400 text-emerald-300';
        if (s === 'BUY_PE' || s === 'HOLD_PE') return 'bg-rose-500/25 border border-rose-400 text-rose-300';
        if (s === 'PREPARE_CE' || s === 'PREPARE_PE') return 'bg-amber-500/25 border border-amber-400 text-amber-300';
        if (s === 'INVALIDATED' || s === 'COOLDOWN') return 'bg-purple-500/25 border border-purple-400 text-purple-300';
        if (s === 'PROFIT_LOCKED') return 'bg-cyan-500/25 border border-cyan-400 text-cyan-300';
        return 'bg-slate-800 text-slate-300';
    };

    function renderDay(data) {
        const pd = data.prior_day || {};
        const or = data.opening_range || {};
        const fii = data.fii_context;
        const cur = data.current;

        document.getElementById('pd-open-pos').textContent = (data.open_position || 'UNKNOWN').replaceAll('_', ' ');
        document.getElementById('pd-hl').textContent = `${fmt(pd.pdh)} / ${fmt(pd.pdl)}`;
        document.getElementById('pd-va').textContent = `${fmt(pd.vah, 0)} / ${fmt(pd.val, 0)}`;
        document.getElementById('pd-poc').textContent = `${fmt(pd.poc, 0)} (${pd.shape || '--'})`;
        document.getElementById('or-range').textContent = `${fmt(or.low)} – ${fmt(or.high)}`;
        document.getElementById('fii-ctx').textContent = fii ? `${fii.long_pct ?? '--'}% (${fii.regime.replaceAll('_', ' ')})` : '--';

        document.getElementById('th-flips-badge').textContent = `Flips: ${data.stats?.direction_flips ?? 0}`;
        document.getElementById('th-trades-badge').textContent = `Trades: ${data.stats?.primary_trades ?? 0}`;

        // Strip
        const strip = document.getElementById('th-strip');
        const selHm = document.getElementById('th-asof').value || '';
        const bars = data.bars || [];
        strip.innerHTML = bars.map((b) => {
            const isSel = selHm && b.time === selHm;
            return `<button type="button" data-hm="${esc(b.time)}" onclick="window.thJump('${esc(b.time)}')"
                title="${esc(b.time)} | ${esc(b.state)} | Ctrl: ${b.control_score} | OFI: ${b.ofi_3b}% | Close: ${b.c}"
                class="flex-1 min-w-[4px] h-7 rounded-[2px] cursor-pointer hover:brightness-125 transition ${barColor(b.state)} ${isSel ? 'ring-2 ring-white scale-y-125 z-10' : ''}"></button>`;
        }).join('') || '<span class="text-[10px] text-slate-500">No bars available for this date.</span>';

        if (!cur) return;

        document.getElementById('th-asof-lbl').textContent = cur.time;
        const ctrlEl = document.getElementById('th-controller');
        ctrlEl.textContent = cur.controller.replaceAll('_', ' ');
        ctrlEl.className = `text-lg font-black ${cur.controller === 'BUYERS_CONTROL' ? 'text-emerald-400' : (cur.controller === 'SELLERS_CONTROL' ? 'text-rose-400' : 'text-slate-300')}`;

        const badgeEl = document.getElementById('th-state-badge');
        badgeEl.textContent = cur.state.replaceAll('_', ' ');
        badgeEl.className = `inline-block px-3 py-1 rounded-full text-xs font-black tracking-wider uppercase ${stateBadgeCls(cur.state)}`;

        const vEl = document.getElementById('th-verdict');
        vEl.textContent = cur.state.replaceAll('_', ' ');
        vEl.className = `mt-2 text-3xl sm:text-4xl font-black tracking-tight ${cur.dir === 'BULLISH' ? 'text-emerald-400' : (cur.dir === 'BEARISH' ? 'text-rose-400' : 'text-slate-300')}`;
        document.getElementById('th-note').textContent = cur.note;

        const csEl = document.getElementById('th-ctrl-score');
        csEl.textContent = (cur.control_score > 0 ? '+' : '') + cur.control_score;
        csEl.className = `text-lg font-black ${cur.control_score >= 25 ? 'text-emerald-400' : (cur.control_score <= -25 ? 'text-rose-400' : 'text-slate-200')}`;

        document.getElementById('th-ofi').textContent = `${cur.ofi_3b > 0 ? '+' : ''}${cur.ofi_3b}%`;
        document.getElementById('th-inv').textContent = cur.invalidation ? fmt(cur.invalidation) : '--';
        document.getElementById('th-spot').textContent = fmt(cur.c, 2);
        document.getElementById('th-cvd').textContent = `${Number(cur.cvd).toLocaleString()} / ${cur.bar_delta > 0 ? '+' : ''}${Number(cur.bar_delta).toLocaleString()}`;
        document.getElementById('th-s15').textContent = `${cur.nf_s15} / ${cur.bn_s15}`;
        document.getElementById('th-oi').textContent = `${cur.nf_oi_skew ?? '--'} / ${cur.bn_oi_skew ?? '--'}`;

        // Trades
        const trEl = document.getElementById('th-day-trades');
        const tr = data.trades || [];
        if (!tr.length) {
            trEl.innerHTML = '<div class="text-slate-500 text-center py-4">No confirmed primary trade on this date — discipline protected capital.</div>';
        } else {
            trEl.innerHTML = tr.map((t) => {
                const win = Number(t.pnl_pts) > 0;
                return `<div class="flex flex-wrap items-center justify-between gap-2 rounded-lg border ${win ? 'border-emerald-500/40 bg-emerald-950/20' : 'border-rose-500/40 bg-rose-950/20'} px-3 py-2 font-mono">
                    <span class="font-black ${t.option_type === 'CE' ? 'text-emerald-300' : 'text-rose-300'}">${t.option_type} (${t.entry_time} → ${t.exit_time || '--'})</span>
                    <span>Entry: <b>${fmt(t.entry_price, 2)}</b> • Stop: <b>${fmt(t.invalidation)}</b> • Exit: <b>${fmt(t.exit_price, 2)}</b> (${esc(t.exit_reason)})</span>
                    <span class="font-black ${win ? 'text-emerald-400' : 'text-rose-400'}">${t.pnl_pts > 0 ? '+' : ''}${fmt(t.pnl_pts, 2)} pts <span class="text-slate-400 font-normal">(MFE ${fmt(t.mfe_pts)} / MAE ${fmt(t.mae_pts)})</span></span>
                </div>`;
            }).join('');
        }

        // Events
        const evEl = document.getElementById('th-events');
        const ev = data.events || [];
        evEl.innerHTML = ev.length ? ev.slice().reverse().map((e) => `
            <div class="rounded-lg border border-slate-800 bg-slate-950/70 px-2.5 py-1.5 flex items-start justify-between gap-2">
                <div>
                    <span class="px-1.5 py-0.5 rounded text-[9px] font-black ${stateBadgeCls(e.event)}">${esc(e.event.replaceAll('_', ' '))}</span>
                    <span class="ml-1.5 text-slate-200">${esc(e.note)}</span>
                </div>
                <span class="font-mono text-[10px] text-slate-400 whitespace-nowrap">${esc(e.time)} • ${fmt(e.price)}</span>
            </div>
        `).join('') : '<div class="text-slate-500 text-center py-4">No thesis transitions recorded yet.</div>';
    }

    async function loadDay(persist = false) {
        const d = document.getElementById('th-date').value;
        const asOf = document.getElementById('th-asof').value;
        const params = new URLSearchParams({ date: d });
        if (asOf) params.set('as_of', asOf);
        const url = persist ? '/api/dual-index-thesis/scan' : `/api/dual-index-thesis/data?${params}`;
        const opts = persist ? {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' },
            body: JSON.stringify({ date: d, as_of: asOf || null }),
        } : { headers: { Accept: 'application/json' } };
        const res = await fetch(url, opts);
        const json = await res.json();
        if (json?.ok && json.data) renderDay(json.data);
    }

    async function loadBacktest() {
        document.getElementById('bt-range').textContent = 'Running 23-day causal backtest...';
        const res = await fetch('/api/dual-index-thesis/backtest?days=30', { headers: { Accept: 'application/json' } });
        const json = await res.json();
        if (!json?.ok || !json.data) return;
        const bt = json.data;
        document.getElementById('bt-range').textContent = `${bt.date_range} (${bt.days_tested} trading days)`;

        const kpi = (label, val, cls = 'text-white') => `
            <div class="rounded-lg bg-slate-950 border border-slate-800 px-2 py-2">
                <div class="text-[9px] font-sans uppercase text-slate-400 font-bold">${label}</div>
                <div class="text-sm font-black ${cls}">${val}</div>
            </div>`;
        document.getElementById('bt-kpis').innerHTML = [
            kpi('Trades / Day', `${bt.total_trades} (${bt.trades_per_day})`, 'text-sky-300'),
            kpi('Direction Flips', bt.direction_flips, bt.direction_flips === 0 ? 'text-emerald-400' : 'text-amber-300'),
            kpi('Win Rate', `${bt.win_rate_pct}% (${bt.win_count}W/${bt.loss_count}L)`, bt.win_rate_pct >= 50 ? 'text-emerald-400' : 'text-amber-300'),
            kpi('Total PnL', `${bt.total_pnl_pts > 0 ? '+' : ''}${bt.total_pnl_pts} pts`, bt.total_pnl_pts >= 0 ? 'text-emerald-400' : 'text-rose-400'),
            kpi('Profit Factor', bt.profit_factor, bt.profit_factor >= 1.2 ? 'text-emerald-400' : 'text-amber-300'),
            kpi('Avg Win / Loss', `${bt.avg_win_pts} / ${bt.avg_loss_pts}`, 'text-slate-200'),
            kpi('Max Drawdown', `${bt.max_drawdown_pts} pts`, 'text-rose-300'),
            kpi('Avg MFE / MAE', `${bt.avg_mfe_pts} / ${bt.avg_mae_pts}`, 'text-cyan-300'),
        ].join('');

        document.getElementById('bt-trades-body').innerHTML = (bt.trades || []).map((t) => {
            const win = Number(t.pnl_pts) > 0;
            return `<tr class="hover:bg-slate-900/60">
                <td class="px-2 py-1.5 text-slate-300"><button type="button" class="underline hover:text-cyan-300 cursor-pointer" onclick="document.getElementById('th-date').value='${esc(t.trade_date)}';document.getElementById('th-asof').value='';window.thReload();">${esc(t.trade_date)}</button></td>
                <td class="px-2 py-1.5 font-black ${t.option_type === 'CE' ? 'text-emerald-400' : 'text-rose-400'}">${esc(t.option_type)}</td>
                <td class="px-2 py-1.5">${esc(t.entry_time)} @ ${fmt(t.entry_price, 2)}</td>
                <td class="px-2 py-1.5">${esc(t.exit_time)} @ ${fmt(t.exit_price, 2)}</td>
                <td class="px-2 py-1.5 text-amber-300">${fmt(t.invalidation)}</td>
                <td class="px-2 py-1.5 text-slate-400">${esc(t.exit_reason)}</td>
                <td class="px-2 py-1.5 text-right font-black ${win ? 'text-emerald-400' : 'text-rose-400'}">${t.pnl_pts > 0 ? '+' : ''}${fmt(t.pnl_pts, 2)}</td>
                <td class="px-2 py-1.5 text-right text-emerald-300">+${fmt(t.mfe_pts)}</td>
                <td class="px-2 py-1.5 text-right text-rose-300">${fmt(t.mae_pts)}</td>
            </tr>`;
        }).join('') || '<tr><td colspan="9" class="text-center py-4 text-slate-500">No trades generated.</td></tr>';
    }

    window.thJump = (hm) => { document.getElementById('th-asof').value = hm || ''; loadDay(false); };
    window.thReload = () => loadDay(false);

    document.getElementById('th-date').addEventListener('change', () => loadDay(false));
    document.getElementById('th-asof').addEventListener('change', () => loadDay(false));
    document.getElementById('th-live-btn').addEventListener('click', () => { document.getElementById('th-asof').value = ''; loadDay(false); });
    document.getElementById('th-scan-btn').addEventListener('click', () => loadDay(true));
    document.getElementById('bt-refresh-btn').addEventListener('click', loadBacktest);

    loadDay(false);
    loadBacktest();
})();
</script>
@endsection
