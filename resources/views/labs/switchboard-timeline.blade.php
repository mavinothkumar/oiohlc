@extends('layouts.app')

@section('title', 'Switchboard Full-Day Timeline (09:15 – 15:25)')

@section('content')
<div class="min-h-screen bg-[#050811] text-slate-100 rounded-xl border border-slate-800 shadow-2xl overflow-hidden font-mono">
    {{-- Top Command Bar --}}
    <div class="px-4 py-3 bg-[#091221] border-b border-slate-800 flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            <div class="w-9 h-9 rounded-lg bg-gradient-to-br from-cyan-500/25 via-emerald-500/20 to-rose-500/20 border border-cyan-400/40 flex items-center justify-center text-cyan-200 font-black text-sm">
                ⚡
            </div>
            <div>
                <h1 class="text-sm sm:text-base font-black tracking-wide text-white flex items-center gap-2">
                    Switchboard Full-Day Timeline
                    <span id="sbt-headline-badge" class="text-[10px] font-black px-2 py-0.5 rounded-full bg-slate-800 text-slate-300 border border-slate-600">—</span>
                </h1>
                <p id="sbt-headline-narrative" class="text-[10.5px] text-slate-400 mt-0.5">Loading 5m stacked Bull vs Bear switch history (09:15 – 15:25 IST)…</p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2 text-xs">
            <input type="date" id="sbt-date" value="{{ $defaultDate }}"
                class="rounded-lg bg-slate-950 border border-slate-700 px-2.5 py-1.5 text-xs text-slate-100 focus:outline-none focus:border-cyan-400" />
            <label class="flex items-center gap-1.5 bg-slate-950 border border-slate-700 rounded-lg px-2 py-1">
                <span class="text-[10px] text-slate-400">Zone ±</span>
                <input type="number" id="sbt-tol" value="15" min="5" max="50" step="5"
                    class="w-12 bg-transparent text-cyan-200 text-xs font-bold text-center focus:outline-none" />
            </label>
            <div class="flex items-center bg-slate-950 border border-slate-700 rounded-lg p-0.5 text-[10.5px]">
                <button type="button" data-mode="score" class="sbt-mode-btn px-2.5 py-1 rounded font-bold cursor-pointer bg-cyan-600 text-white">Score</button>
                <button type="button" data-mode="count" class="sbt-mode-btn px-2.5 py-1 rounded font-bold cursor-pointer text-slate-400 hover:text-white">Count</button>
            </div>
            <label class="flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-slate-950 border border-slate-700 text-[10.5px] text-slate-300 cursor-pointer select-none">
                <input type="checkbox" id="sbt-auto" class="accent-emerald-400" />
                Auto 60s
            </label>
            <button type="button" id="sbt-refresh-btn" class="px-3 py-1.5 rounded-lg bg-cyan-600/90 hover:bg-cyan-500 text-white font-bold border border-cyan-400/40 cursor-pointer">
                ↻ Refresh
            </button>
        </div>
    </div>

    {{-- Stacked 5m Diverging Column Chart --}}
    <div class="p-4 space-y-3">
        <div class="rounded-xl border border-slate-800 bg-[#070d18] p-3 overflow-x-auto">
            <div class="flex items-center justify-between mb-2 text-[10px] text-slate-400">
                <div class="flex items-center gap-3">
                    <span class="inline-flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-sm bg-emerald-400 inline-block"></span> Bull Active (upward)</span>
                    <span class="inline-flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-sm bg-rose-400 inline-block"></span> Bear Active (downward)</span>
                    <span class="text-slate-500">Click any 5m bar to inspect exact switches at that minute</span>
                </div>
                <span id="sbt-meta" class="tabular-nums">—</span>
            </div>

            <div class="min-w-[920px]">
                {{-- Diverging bar container --}}
                <div id="sbt-chart" class="relative h-[280px] flex items-center gap-[2px] border-y border-slate-800/70 px-1">
                    <div class="absolute left-0 right-0 top-1/2 h-px bg-slate-600/70 pointer-events-none"></div>
                    <div class="w-full text-center text-xs text-slate-400">Loading timeline…</div>
                </div>

                {{-- Alignment ribbon --}}
                <div id="sbt-ribbon" class="mt-1.5 flex items-center gap-[2px] px-1 h-4"></div>

                {{-- Time ticks --}}
                <div id="sbt-ticks" class="mt-1 flex items-center gap-[2px] px-1 text-[8px] text-slate-500 tabular-nums"></div>
            </div>
        </div>

        {{-- Selected Minute Inspector --}}
        <div class="rounded-xl border border-slate-800 bg-[#070d18] overflow-hidden">
            <div class="px-3.5 py-2.5 bg-[#0a1322] border-b border-slate-800 flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2">
                    <span class="text-xs font-black text-white">Minute Inspector</span>
                    <span id="sbt-sel-time" class="px-2 py-0.5 rounded bg-cyan-500/20 border border-cyan-400/50 text-cyan-200 text-[10px] font-black">—</span>
                    <span id="sbt-sel-align" class="px-2 py-0.5 rounded bg-slate-800 border border-slate-600 text-slate-300 text-[10px] font-black">—</span>
                    <span id="sbt-sel-score" class="text-xs font-black tabular-nums text-slate-200">0</span>
                </div>
                <div id="sbt-sel-meta" class="text-[10px] text-slate-400">Click any 5m bar above to load its full Bear/Bull split.</div>
            </div>

            <div id="sbt-inspector-body" class="p-3 grid grid-cols-1 md:grid-cols-2 gap-3 items-start">
                <div class="text-xs text-slate-400 col-span-full text-center py-6">Select a 5m column above to inspect active switches.</div>
            </div>
        </div>
    </div>
</div>

<script>
(() => {
    const API_TIMELINE = @json(route('api.switchboard.timeline'));
    const API_SNAPSHOT = @json(route('api.switchboard.index'));
    const $ = (id) => document.getElementById(id);
    const esc = (s) => String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');

    let mode = 'score';
    let timeline = [];
    let alertsByTime = {};
    let selectedTime = null;
    let autoTimer = null;

    const alignColor = (a) => ({
        BULL_ALIGNED: 'bg-emerald-500',
        LEAN_BULL: 'bg-emerald-400/70',
        BEAR_ALIGNED: 'bg-rose-500',
        LEAN_BEAR: 'bg-rose-400/70',
        OBSERVING: 'bg-sky-500/60',
        CHOP_TRANSITION: 'bg-amber-400/70',
    }[a] || 'bg-slate-700');

    const alignBadgeCls = (a) => ({
        BULL_ALIGNED: 'bg-emerald-500/25 border-emerald-400 text-emerald-200',
        LEAN_BULL: 'bg-emerald-500/15 border-emerald-500/50 text-emerald-300',
        BEAR_ALIGNED: 'bg-rose-500/25 border-rose-400 text-rose-200',
        LEAN_BEAR: 'bg-rose-500/15 border-rose-500/50 text-rose-300',
        OBSERVING: 'bg-sky-500/20 border-sky-400/60 text-sky-200',
        CHOP_TRANSITION: 'bg-amber-500/20 border-amber-400/60 text-amber-200',
    }[a] || 'bg-slate-800 border-slate-600 text-slate-300');

    function renderChart() {
        const chartEl = $('sbt-chart');
        const ribbonEl = $('sbt-ribbon');
        const ticksEl = $('sbt-ticks');
        if (!timeline.length) {
            chartEl.innerHTML = '<div class="w-full text-center text-xs text-slate-400">No 5m switchboard data found for this date.</div>';
            ribbonEl.innerHTML = '';
            ticksEl.innerHTML = '';
            return;
        }

        const maxVal = Math.max(1, ...timeline.map((b) => Math.max(
            mode === 'score' ? Number(b.bull_score || 0) : Number(b.bull_active || 0),
            mode === 'score' ? Number(b.bear_score || 0) : Number(b.bear_active || 0)
        )));

        chartEl.innerHTML = '<div class="absolute left-0 right-0 top-1/2 h-px bg-slate-600/80 pointer-events-none z-0"></div>' +
            timeline.map((b) => {
                const bv = mode === 'score' ? Number(b.bull_score || 0) : Number(b.bull_active || 0);
                const sv = mode === 'score' ? Number(b.bear_score || 0) : Number(b.bear_active || 0);
                const bullH = Math.round((bv / maxVal) * 44);
                const bearH = Math.round((sv / maxVal) * 44);
                const sel = b.time === selectedTime;
                const barAlerts = alertsByTime[b.time] || [];
                const alertTip = barAlerts.length
                    ? '\n---\n' + barAlerts.map((a) => `⚡ ${a.badge || a.alert_type} [${a.direction}]: ${a.title}`).join('\n')
                    : '';
                const tip = `${b.time} | Spot ${b.spot ?? '—'} | Net ${b.net_score > 0 ? '+' : ''}${b.net_score} | ${b.alignment_label}\nBull: ${b.bull_active} (${b.bull_score}) | Bear: ${b.bear_active} (${b.bear_score})${alertTip}`;

                const hasBullAlert = barAlerts.some((a) => a.direction === 'BULLISH');
                const hasBearAlert = barAlerts.some((a) => a.direction === 'BEARISH');
                const hasBroken = barAlerts.some((a) => String(a.alert_type || '').startsWith('MAJOR_ZONE_BROKEN'));
                const dotColor = hasBroken ? 'bg-amber-400 ring-amber-200/70' : (hasBullAlert ? 'bg-emerald-400 ring-emerald-200/70' : 'bg-rose-400 ring-rose-200/70');
                const markerHtml = barAlerts.length
                    ? `<span class="absolute left-1/2 -translate-x-1/2 ${hasBullAlert && !hasBearAlert ? 'top-1' : 'bottom-1'} z-20 inline-flex items-center justify-center w-4 h-4 rounded-full ${dotColor} text-[#050811] text-[8.5px] font-black ring-1 shadow-lg">⚡</span>`
                    : '';

                return `
                <button type="button" data-time="${esc(b.time)}" title="${esc(tip)}"
                    class="sbt-bar relative flex-1 h-full cursor-pointer group z-10 focus:outline-none ${sel ? 'bg-cyan-400/15 ring-1 ring-cyan-400/70 rounded-sm' : 'hover:bg-slate-700/25'}">
                    ${markerHtml}
                    <div class="absolute left-[1px] right-[1px] bottom-1/2 bg-gradient-to-t from-emerald-500 to-emerald-300 rounded-t-[2px] transition-all" style="height:${bullH}%"></div>
                    <div class="absolute left-[1px] right-[1px] top-1/2 bg-gradient-to-b from-rose-500 to-rose-300 rounded-b-[2px] transition-all" style="height:${bearH}%"></div>
                </button>`;
            }).join('');

        ribbonEl.innerHTML = timeline.map((b) => `
            <div title="${esc(b.time + ' · ' + b.alignment_label)}" class="flex-1 h-full rounded-[2px] ${alignColor(b.alignment)} ${b.time === selectedTime ? 'ring-1 ring-white' : ''}"></div>
        `).join('');

        ticksEl.innerHTML = timeline.map((b, i) => {
            const show = (i % 6 === 0) || i === timeline.length - 1;
            return `<div class="flex-1 text-center truncate">${show ? esc(b.time) : ''}</div>`;
        }).join('');

        document.querySelectorAll('.sbt-bar').forEach((btn) => {
            btn.addEventListener('click', () => inspectMinute(btn.dataset.time));
        });
    }

    function renderCard(s) {
        const isBull = s.direction === 'BULL';
        const m = s.meta_json || {};
        const peakFav = Number(m.peak_favor_pts || 0);
        const rw = m.reward_state === 'EXTENDED'
            ? `<span class="px-1 py-0.5 rounded bg-sky-500/20 border border-sky-400/60 text-sky-200 text-[7.5px] font-black">🏆 +${peakFav.toFixed(0)}p</span>`
            : (m.reward_state === 'PROVEN'
                ? `<span class="px-1 py-0.5 rounded bg-teal-500/20 border border-teal-400/60 text-teal-200 text-[7.5px] font-black">✓ +${peakFav.toFixed(0)}p</span>`
                : '');
        const retr = Number(s.retrace_pct || 0);
        const isZoned = ['ABSORPTION', 'EXHAUSTION', 'POC_TANK'].includes(s.category);
        const hold = Math.max(0, Math.min(100, Math.round(100 - retr)));
        const border = (isZoned && retr >= 75)
            ? 'border-orange-500/55 border-dashed bg-[#170f09] opacity-70'
            : ((isZoned && retr >= 50)
                ? 'border-amber-400/55 bg-[#16120b] opacity-85'
                : (isBull ? 'border-emerald-500/50 bg-[#061510]' : 'border-rose-500/50 bg-[#17090d]'));

        return `
        <div class="rounded-lg border px-2.5 py-1.5 ${border}">
            <div class="flex items-center justify-between gap-2">
                <div class="flex items-center gap-1 flex-nowrap min-w-0">
                    <span class="px-1 py-0.5 rounded bg-slate-800 border border-slate-600 text-[7.5px] font-black text-sky-200 shrink-0">${esc(s.category)}</span>
                    <span class="px-1 py-0.5 rounded text-[7.5px] font-black ${isBull ? 'bg-emerald-500/20 text-emerald-300' : 'bg-rose-500/20 text-rose-300'}">${isBull ? '▲' : '▼'}</span>
                    ${s.stack_count > 1 ? `<span class="px-1 py-0.5 rounded bg-amber-500/20 text-amber-200 text-[7.5px] font-black">×${s.stack_count}</span>` : ''}
                </div>
                <span class="text-[8px] text-slate-400 whitespace-nowrap tabular-nums">Since ${esc(s.activated_at)}</span>
            </div>
            <div class="mt-0.5 flex items-center justify-between gap-2">
                <div class="text-[10.5px] font-black text-white truncate">${esc(s.label)}</div>
                <div class="flex items-center gap-1 shrink-0 whitespace-nowrap">
                    ${rw}
                    <span class="text-[8px] text-slate-400">${m.live_weight_pct !== undefined ? `${m.live_weight_pct}%` : ''}</span>
                    <span class="text-[9.5px] font-black ${isBull ? 'text-emerald-300' : 'text-rose-300'}">${s.strength_score}</span>
                </div>
            </div>
            <div class="mt-0.5 flex items-center justify-between gap-2 text-[8px] text-slate-400">
                <span class="truncate">Zone ${Number(s.zone_low).toFixed(1)}${s.zone_high !== s.zone_low ? '–' + Number(s.zone_high).toFixed(1) : ''} · ${esc(s.source_hint || '')}</span>
                ${isZoned ? `<span class="whitespace-nowrap shrink-0">Hold ${hold}%</span>` : ''}
            </div>
        </div>`;
    }

    async function inspectMinute(hm) {
        selectedTime = hm;
        renderChart();
        $('sbt-sel-time').textContent = hm;
        $('sbt-inspector-body').innerHTML = '<div class="col-span-full text-center text-sky-300 text-xs py-6">Loading switches @ ' + esc(hm) + '…</div>';

        const params = new URLSearchParams({
            date: $('sbt-date').value,
            symbol: 'NIFTY',
            as_of: hm,
            zone_tol: $('sbt-tol').value || '15',
        });
        const res = await fetch(`${API_SNAPSHOT}?${params.toString()}`, { headers: { Accept: 'application/json' } });
        if (!res.ok) return;
        const json = await res.json();
        const d = json.data || {};
        const bears = (d.active || []).filter((s) => s.direction === 'BEAR');
        const bulls = (d.active || []).filter((s) => s.direction === 'BULL');

        $('sbt-sel-align').textContent = d.alignment_label || '—';
        $('sbt-sel-align').className = `px-2 py-0.5 rounded border text-[10px] font-black ${alignBadgeCls(d.alignment)}`;
        $('sbt-sel-score').textContent = d.net_score > 0 ? `+${d.net_score}` : String(d.net_score ?? 0);
        $('sbt-sel-meta').textContent = `Spot ${d.latest_spot ?? '—'} · Bear ${bears.length} (${d.bear_score}) vs Bull ${bulls.length} (${d.bull_score})`;

        const barAlerts = alertsByTime[hm] || [];
        const alertsBanner = barAlerts.length
            ? `<div class="col-span-full space-y-1.5">${barAlerts.map((a) => {
                const isBull = a.direction === 'BULLISH';
                const isBroken = String(a.alert_type || '').startsWith('MAJOR_ZONE_BROKEN');
                const cls = isBroken
                    ? 'border-amber-400/70 bg-amber-950/35'
                    : (isBull ? 'border-emerald-400/70 bg-emerald-950/35' : 'border-rose-400/70 bg-rose-950/35');
                const dirCls = isBull ? 'bg-emerald-500/25 border-emerald-400 text-emerald-200' : 'bg-rose-500/25 border-rose-400 text-rose-200';
                return `
                <div class="rounded-lg border px-3 py-2 flex flex-wrap items-center justify-between gap-2 ${cls}">
                    <div class="flex items-center gap-2 flex-wrap min-w-0">
                        <span class="text-xs">⚡</span>
                        <span class="px-1.5 py-0.5 rounded bg-slate-900 border border-slate-600 text-[8.5px] font-black text-cyan-200">${esc(a.badge || a.alert_type)}</span>
                        <span class="px-1.5 py-0.5 rounded border text-[8.5px] font-black ${dirCls}">${isBull ? '▲ BULL / BUY' : '▼ BEAR / SELL'}</span>
                        <span class="text-[11px] font-black text-white">${esc(a.title)}</span>
                    </div>
                    <span class="text-[9.5px] text-slate-300 tabular-nums shrink-0">${a.price !== null ? `PX ${Number(a.price).toFixed(1)}` : ''}</span>
                </div>`;
            }).join('')}</div>`
            : '';

        $('sbt-inspector-body').innerHTML = `
            ${alertsBanner}
            <section class="space-y-1.5 min-w-0">
                <div class="flex items-center justify-between px-2 py-1 rounded bg-rose-950/90 border border-rose-500/45 text-[9.5px] font-black text-rose-200">
                    <span>▼ SELLING / BEAR</span><span>${bears.length}</span>
                </div>
                ${bears.length ? bears.map(renderCard).join('') : '<div class="text-center text-slate-500 text-[10px] py-4">No active Bear switches</div>'}
            </section>
            <section class="space-y-1.5 min-w-0">
                <div class="flex items-center justify-between px-2 py-1 rounded bg-emerald-950/90 border border-emerald-500/45 text-[9.5px] font-black text-emerald-200">
                    <span>▲ BUYING / BULL</span><span>${bulls.length}</span>
                </div>
                ${bulls.length ? bulls.map(renderCard).join('') : '<div class="text-center text-slate-500 text-[10px] py-4">No active Bull switches</div>'}
            </section>
        `;
    }

    async function load() {
        const params = new URLSearchParams({
            date: $('sbt-date').value,
            symbol: 'NIFTY',
            zone_tol: $('sbt-tol').value || '15',
        });
        const res = await fetch(`${API_TIMELINE}?${params.toString()}`, { headers: { Accept: 'application/json' } });
        if (!res.ok) return;
        const json = await res.json();
        timeline = json.timeline || [];
        alertsByTime = {};
        (json.alerts || []).forEach((a) => {
            const t = String(a.bar_time || '').slice(0, 5);
            if (!t) return;
            if (!alertsByTime[t]) alertsByTime[t] = [];
            alertsByTime[t].push(a);
        });

        $('sbt-headline-badge').textContent = `${json.alignment_label || '—'} ${json.net_score > 0 ? '+' : ''}${json.net_score ?? 0}`;
        $('sbt-headline-badge').className = `text-[10px] font-black px-2 py-0.5 rounded-full border ${alignBadgeCls(json.alignment)}`;
        $('sbt-headline-narrative').textContent = json.narrative || '';
        $('sbt-meta').textContent = `${timeline.length} bars · ${(json.alerts || []).length} alerts · Spot ${json.latest_spot ?? '—'}`;

        if (!selectedTime || !timeline.some((b) => b.time === selectedTime)) {
            selectedTime = timeline.length ? timeline[timeline.length - 1].time : null;
        }
        renderChart();
        if (selectedTime) inspectMinute(selectedTime);
    }

    document.querySelectorAll('.sbt-mode-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
            mode = btn.dataset.mode;
            document.querySelectorAll('.sbt-mode-btn').forEach((b) => {
                b.className = b.dataset.mode === mode
                    ? 'sbt-mode-btn px-2.5 py-1 rounded font-bold cursor-pointer bg-cyan-600 text-white'
                    : 'sbt-mode-btn px-2.5 py-1 rounded font-bold cursor-pointer text-slate-400 hover:text-white';
            });
            renderChart();
        });
    });

    $('sbt-date').addEventListener('change', () => { selectedTime = null; load(); });
    $('sbt-tol').addEventListener('change', load);
    $('sbt-refresh-btn').addEventListener('click', load);
    $('sbt-auto').addEventListener('change', (e) => {
        if (autoTimer) { clearInterval(autoTimer); autoTimer = null; }
        if (e.target.checked) autoTimer = setInterval(load, 60000);
    });

    load();
})();
</script>
@endsection
