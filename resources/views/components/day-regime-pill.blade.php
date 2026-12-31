{{-- Floating Day Regime & DOM-30 Delta Health Pill + Popover --}}
<div id="day-regime-root" class="font-mono">
    <button type="button"
        id="day-regime-pill"
        onclick="window.DayRegimeWidget?.toggle()"
        title="Click to inspect Day Regime (CPR Width, Expiry, FII/DII, Live Δ Health, Top-5 Δ)"
        class="fixed left-3 bottom-16 z-[9989] flex items-center gap-1.5 rounded-full border border-slate-600/80 bg-[#07111b]/95 px-2.5 py-1.5 text-[10.5px] font-bold text-slate-100 shadow-2xl backdrop-blur hover:border-cyan-400 transition cursor-pointer">
        <span id="dr-icon">⏳</span>
        <span id="dr-label">Day Regime</span>
        <span id="dr-delta-chip" class="hidden px-1.5 py-0.5 rounded-full text-[9px] font-black border"></span>
    </button>

    <div id="day-regime-popover"
        class="hidden fixed left-3 bottom-28 z-[9994] w-[360px] max-w-[94vw] rounded-xl bg-[#070d16] border border-slate-700/90 shadow-2xl overflow-hidden text-slate-100 text-[11px]">
        <div class="px-3.5 py-2.5 bg-[#0b1320] border-b border-slate-700/80 flex items-center justify-between gap-2">
            <div class="font-black text-white flex items-center gap-1.5">
                <span id="drp-icon">⚖️</span>
                <span id="drp-title">Day Regime Brief</span>
            </div>
            <button type="button" onclick="window.DayRegimeWidget?.close()" class="px-1.5 py-0.5 rounded bg-slate-800 border border-slate-600 text-slate-300 hover:text-white text-[10px] font-bold cursor-pointer">✕</button>
        </div>
        <div id="drp-body" class="p-3.5 space-y-2.5 text-[10.5px] max-h-[65vh] overflow-y-auto">
            <div class="text-slate-400">Loading pre-market regime &amp; live delta health…</div>
        </div>
    </div>
</div>

<script>
(() => {
    if (window.DayRegimeWidget) return;

    const esc = (s) => String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    const getPageDate = () => {
        const el = document.getElementById('date-select') || document.getElementById('cpr-date-select') || document.getElementById('msm-date') || document.querySelector('input[type="date"]');
        if (el && el.value) return String(el.value).trim();
        return new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Kolkata' });
    };

    function render(d) {
        const pill = document.getElementById('day-regime-pill');
        const chip = document.getElementById('dr-delta-chip');
        if (!pill || !d) return;

        const borderMap = {
            amber: 'border-amber-400/70 hover:border-amber-300',
            emerald: 'border-emerald-400/70 hover:border-emerald-300',
            sky: 'border-sky-400/70 hover:border-sky-300',
        };
        pill.className = `fixed left-3 bottom-16 z-[9989] flex items-center gap-1.5 rounded-full border bg-[#07111b]/95 px-2.5 py-1.5 text-[10.5px] font-bold text-slate-100 shadow-2xl backdrop-blur transition cursor-pointer ${borderMap[d.color] || 'border-slate-600'}`;
        document.getElementById('dr-icon').textContent = d.icon || '⚖️';
        document.getElementById('dr-label').textContent = `${d.label} · ${d.cpr?.width_bucket || ''}`;

        const dh = d.delta_health || {};
        if (dh.status && dh.status !== 'NO_DATA') {
            chip.classList.remove('hidden');
            const isThin = dh.status === 'THIN_CHOP';
            chip.className = `px-1.5 py-0.5 rounded-full text-[9px] font-black border ${isThin ? 'bg-amber-500/20 border-amber-400/60 text-amber-200' : 'bg-emerald-500/20 border-emerald-400/60 text-emerald-200'}`;
            chip.textContent = isThin ? `THIN Δ ${(dh.avg_abs_5m / 1000).toFixed(1)}k` : `Δ ${(dh.avg_abs_5m / 1000).toFixed(1)}k`;
        } else {
            chip.classList.add('hidden');
        }

        document.getElementById('drp-icon').textContent = d.icon || '⚖️';
        document.getElementById('drp-title').textContent = `${d.label} (${d.trade_date})`;

        const fii = d.fii;
        const posRows = (dh.top5_pos || []).slice(0, 3).map((x, i) => `<span class="text-emerald-300">#${i + 1} ${esc(x.time)} (+${(x.delta / 1000).toFixed(1)}k)</span>`).join(' · ');
        const negRows = (dh.top5_neg || []).slice(0, 3).map((x, i) => `<span class="text-rose-300">#${i + 1} ${esc(x.time)} (${(x.delta / 1000).toFixed(1)}k)</span>`).join(' · ');

        document.getElementById('drp-body').innerHTML = `
            <div class="rounded-lg border border-slate-700/80 bg-[#0b1322] p-2.5 space-y-1">
                <div class="flex flex-wrap gap-1">${(d.tags || []).map((t) => `<span class="px-1.5 py-0.5 rounded bg-slate-800 border border-slate-600 text-[9px] font-bold text-slate-200">${esc(t)}</span>`).join('')}</div>
                <div class="text-white font-bold mt-1">${esc(d.bias_hint)}</div>
                <div class="text-amber-200 text-[10px] leading-snug">Tip: ${esc(d.tip)}</div>
            </div>
            <div class="grid grid-cols-2 gap-2">
                <div class="rounded-lg border border-slate-800 bg-slate-950/70 p-2">
                    <div class="text-[9px] uppercase text-slate-400">CPR Width</div>
                    <div class="text-white font-black">${esc(d.cpr?.width_bucket)} (${Number(d.cpr?.width_pts || 0).toFixed(1)}p)</div>
                    <div class="text-[9.5px] text-slate-400">Rank ${esc(d.cpr?.width_rank_pct)}% · ${esc(d.cpr?.value_rel)}</div>
                </div>
                <div class="rounded-lg border border-slate-800 bg-slate-950/70 p-2">
                    <div class="text-[9px] uppercase text-slate-400">Live 5m Δ Health</div>
                    <div class="${dh.status === 'ACTIVE' ? 'text-emerald-300' : 'text-amber-300'} font-black">${esc(dh.label || 'No Data')}</div>
                    <div class="text-[9.5px] text-slate-400">Avg |Δ| ${((dh.avg_abs_5m || 0) / 1000).toFixed(1)}k · Last ${((dh.latest_5m_delta || 0) / 1000).toFixed(1)}k</div>
                </div>
            </div>
            ${fii ? `<div class="rounded-lg border border-slate-800 bg-slate-950/70 p-2 flex items-center justify-between text-[10px]">
                <span class="text-slate-400">FII Fut (${esc(fii.trade_date)})</span>
                <span class="${fii.fii_idx_fut_net >= 0 ? 'text-emerald-300' : 'text-rose-300'} font-bold">${fii.fii_idx_fut_net >= 0 ? '+' : ''}${fii.fii_idx_fut_net.toFixed(0)} Cr (${fii.fii_idx_fut_long_pct}% long)</span>
            </div>` : ''}
            <div class="rounded-lg border border-slate-800 bg-slate-950/70 p-2 space-y-1 text-[9.5px]">
                <div class="text-slate-400 uppercase text-[9px] font-bold">Top 5m Delta Today (DOM-30)</div>
                <div>${posRows || '<span class="text-slate-500">No +Δ yet</span>'}</div>
                <div>${negRows || '<span class="text-slate-500">No -Δ yet</span>'}</div>
            </div>
        `;
    }

    async function refresh() {
        try {
            const dt = getPageDate();
            const res = await fetch(`/api/pre-market-regime?date=${encodeURIComponent(dt)}`, { headers: { Accept: 'application/json' } });
            if (!res.ok) return;
            render(await res.json());
        } catch (_) {}
    }

    function toggle() {
        const pop = document.getElementById('day-regime-popover');
        if (!pop) return;
        pop.classList.toggle('hidden');
        if (!pop.classList.contains('hidden')) refresh();
    }

    function close() {
        document.getElementById('day-regime-popover')?.classList.add('hidden');
    }

    window.DayRegimeWidget = { refresh, toggle, close };

    document.addEventListener('DOMContentLoaded', () => {
        refresh();
        setInterval(refresh, 60000);
    });
})();
</script>
