{{-- Centralized Unified Alert & Missed-Alerts History Drawer --}}
<div id="unified-alert-center" class="font-mono">
    {{-- Sleek Right-Edge Floating Pill Button --}}
    <button type="button"
        id="unified-alert-launcher"
        onclick="window.UnifiedAlertLog?.openDrawer()"
        title="Open Missed Alerts & Persistent DB Alert History"
        class="fixed right-3 bottom-16 z-[9990] flex items-center gap-1.5 rounded-full border border-emerald-400/60 bg-[#07111b]/95 px-3 py-1.5 text-[11px] font-bold text-slate-100 shadow-2xl backdrop-blur hover:border-emerald-300 hover:bg-[#0d1f30] transition cursor-pointer">
        <span>🔔</span>
        <span>Alerts</span>
        <span id="unified-alert-unread-badge"
            class="hidden min-w-[18px] h-[18px] px-1 rounded-full bg-rose-500 text-white text-[9.5px] font-black leading-[18px] text-center">0</span>
    </button>

    {{-- Slide-Over Drawer Backdrop --}}
    <div id="unified-alert-backdrop"
        onclick="window.UnifiedAlertLog?.closeDrawer()"
        class="hidden fixed inset-0 z-[9995] bg-black/60 backdrop-blur-[1px]"></div>

    {{-- Slide-Over Drawer --}}
    <aside id="unified-alert-drawer"
        class="hidden fixed top-0 right-0 bottom-0 z-[9996] w-[460px] max-w-[96vw] bg-[#070d16] border-l border-slate-700/90 shadow-2xl flex flex-col text-slate-100">
        {{-- Header --}}
        <div class="px-4 py-3 border-b border-slate-700/80 bg-[#0b1320] flex items-center justify-between gap-2">
            <div>
                <div class="flex items-center gap-2">
                    <span class="text-sm font-black tracking-wide text-white">🔔 Alert History</span>
                    <span id="unified-alert-summary-pill"
                        class="px-1.5 py-0.5 rounded bg-slate-800 border border-slate-600 text-[9.5px] font-bold text-slate-300">0 total</span>
                </div>
                <div class="text-[9.5px] text-slate-400 mt-0.5">Saved in DB (`unified_alert_logs`) · survives reload & cache clear</div>
            </div>
            <div class="flex items-center gap-1.5">
                <button type="button" onclick="window.UnifiedAlertLog?.ackAll()"
                    class="px-2 py-1 rounded bg-emerald-500/15 border border-emerald-400/50 text-emerald-300 hover:bg-emerald-500/25 text-[9.5px] font-bold cursor-pointer">
                    Mark All Read
                </button>
                <button type="button" onclick="window.UnifiedAlertLog?.refresh()"
                    class="px-2 py-1 rounded bg-slate-800 border border-slate-600 text-slate-200 hover:text-white text-[9.5px] font-bold cursor-pointer" title="Refresh">
                    ↻
                </button>
                <button type="button" onclick="window.UnifiedAlertLog?.closeDrawer()"
                    class="px-2 py-1 rounded bg-slate-800 border border-slate-600 text-slate-300 hover:text-white text-xs font-bold cursor-pointer">
                    ✕
                </button>
            </div>
        </div>

        {{-- Filters --}}
        <div class="px-4 py-2.5 border-b border-slate-800 bg-[#09101b] space-y-2">
            <div class="flex items-center gap-2">
                <input type="date" id="unified-alert-date"
                    onchange="window.UnifiedAlertLog?.refresh()"
                    class="flex-1 rounded bg-slate-900 border border-slate-700 px-2 py-1 text-[10.5px] text-slate-100 focus:outline-none focus:border-sky-400" />
                <select id="unified-alert-source"
                    onchange="window.UnifiedAlertLog?.refresh()"
                    class="rounded bg-slate-900 border border-slate-700 px-2 py-1 text-[10.5px] text-slate-100 focus:outline-none focus:border-sky-400">
                    <option value="ALL">All Sources</option>
                    <option value="VD_PROFILE">VD Profile</option>
                    <option value="OHL_STATUS">OHL Status</option>
                    <option value="DOM30_TOPN">30-DOM Top-N</option>
                    <option value="SELLER_PANIC">Seller Panic</option>
                    <option value="V3_MACRO">V3 Macro</option>
                    <option value="V2_VIDEO">V2 Video</option>
                </select>
                <select id="unified-alert-direction"
                    onchange="window.UnifiedAlertLog?.refresh()"
                    class="rounded bg-slate-900 border border-slate-700 px-2 py-1 text-[10.5px] text-slate-100 focus:outline-none focus:border-sky-400">
                    <option value="ALL">All Bias</option>
                    <option value="BULLISH">Bullish</option>
                    <option value="BEARISH">Bearish</option>
                    <option value="NEUTRAL">Neutral</option>
                </select>
            </div>
            <div class="flex items-center gap-2">
                <input type="text" id="unified-alert-search"
                    placeholder="Search title, detail, POC, strike..."
                    oninput="window.UnifiedAlertLog?.debouncedRefresh()"
                    class="flex-1 rounded bg-slate-900 border border-slate-700 px-2 py-1 text-[10.5px] text-slate-100 placeholder-slate-500 focus:outline-none focus:border-sky-400" />
                <label class="flex items-center gap-1 text-[10px] text-slate-300 cursor-pointer shrink-0 select-none">
                    <input type="checkbox" id="unified-alert-unacked" onchange="window.UnifiedAlertLog?.refresh()" class="accent-rose-400" />
                    Unread only
                </label>
            </div>
        </div>

        {{-- Alert List --}}
        <div id="unified-alert-list" class="flex-1 overflow-y-auto p-3 space-y-2.5">
            <div class="text-center text-[11px] text-slate-400 py-10">Open drawer or wait for alerts to load…</div>
        </div>
    </aside>
</div>

<script>
(() => {
    if (window.UnifiedAlertLog) return;

    const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const getPageDate = () => {
        const el = document.getElementById('date-select') || document.querySelector('input[type="date"]');
        if (el && el.value) return String(el.value).trim();
        return new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Kolkata' });
    };
    const getPageTf = () => {
        const el = document.getElementById('w-tf-select');
        return (el && el.value) ? String(el.value).trim() : '5m';
    };
    const esc = (s) => String(s ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');

    const seenKeys = new Set();
    let searchTimer = null;

    function updateBadge(unacked, total) {
        const badge = document.getElementById('unified-alert-unread-badge');
        const pill = document.getElementById('unified-alert-summary-pill');
        if (badge) {
            if (unacked > 0) {
                badge.textContent = unacked > 99 ? '99+' : String(unacked);
                badge.classList.remove('hidden');
            } else {
                badge.classList.add('hidden');
            }
        }
        if (pill && typeof total === 'number') {
            pill.textContent = `${total} total · ${unacked} unread`;
        }
    }

    function fmtTime(isoStr) {
        if (!isoStr) return '';
        try {
            return new Date(isoStr).toLocaleTimeString('en-IN', {
                timeZone: 'Asia/Kolkata',
                hour: '2-digit',
                minute: '2-digit',
                second: '2-digit',
                hour12: false,
            });
        } catch (_) {
            return String(isoStr);
        }
    }

    async function record(data) {
        if (!data || !data.source || !data.title) return;
        const alertKey = data.alert_key ? String(data.alert_key) : null;
        if (alertKey && seenKeys.has(alertKey)) return;
        if (alertKey) seenKeys.add(alertKey);

        const payload = {
            alert_key: alertKey,
            source: String(data.source),
            alert_type: data.alert_type ? String(data.alert_type) : String(data.source),
            symbol: data.symbol ? String(data.symbol) : 'NIFTY',
            trade_date: data.trade_date || getPageDate(),
            timeframe: data.timeframe || getPageTf(),
            direction: data.direction || null,
            badge: data.badge || null,
            title: String(data.title),
            detail: data.detail || null,
            reasons: Array.isArray(data.reasons) ? data.reasons : null,
            price: (data.price !== undefined && data.price !== null && Number.isFinite(Number(data.price))) ? Number(data.price) : null,
            bar_time: data.bar_time || null,
            payload: (data.payload && typeof data.payload === 'object') ? data.payload : null,
            triggered_at: data.triggered_at || null,
        };

        try {
            const res = await fetch('/api/alerts/logs', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    ...(csrfToken() ? { 'X-CSRF-TOKEN': csrfToken() } : {}),
                },
                body: JSON.stringify(payload),
            });
            if (res.ok) {
                const json = await res.json();
                if (json.created) {
                    const drawer = document.getElementById('unified-alert-drawer');
                    if (drawer && !drawer.classList.contains('hidden')) {
                        refresh();
                    } else {
                        fetchCounts();
                    }
                }
            }
        } catch (_) {}
    }

    async function fetchCounts() {
        const dt = document.getElementById('unified-alert-date')?.value || getPageDate();
        try {
            const res = await fetch(`/api/alerts/logs?date=${encodeURIComponent(dt)}&limit=1`, { headers: { Accept: 'application/json' } });
            if (!res.ok) return;
            const json = await res.json();
            updateBadge(json.unacked_count || 0, json.total_count || 0);
        } catch (_) {}
    }

    async function refresh() {
        const listEl = document.getElementById('unified-alert-list');
        if (!listEl) return;

        const dateEl = document.getElementById('unified-alert-date');
        if (dateEl && !dateEl.value) dateEl.value = getPageDate();

        const params = new URLSearchParams({
            date: dateEl?.value || getPageDate(),
            source: document.getElementById('unified-alert-source')?.value || 'ALL',
            direction: document.getElementById('unified-alert-direction')?.value || 'ALL',
            q: document.getElementById('unified-alert-search')?.value || '',
            limit: '250',
        });
        if (document.getElementById('unified-alert-unacked')?.checked) {
            params.set('unacked_only', '1');
        }

        try {
            const res = await fetch(`/api/alerts/logs?${params.toString()}`, { headers: { Accept: 'application/json' } });
            if (!res.ok) {
                listEl.innerHTML = '<div class="text-center text-rose-300 text-[11px] py-8">Failed to load alert history.</div>';
                return;
            }
            const json = await res.json();
            updateBadge(json.unacked_count || 0, json.total_count || 0);

            const rows = Array.isArray(json.data) ? json.data : [];
            if (!rows.length) {
                listEl.innerHTML = '<div class="text-center text-slate-400 text-[11px] py-10">No alerts recorded for the selected filters.</div>';
                return;
            }

            listEl.innerHTML = rows.map((row) => {
                const isBull = row.direction === 'BULLISH';
                const isBear = row.direction === 'BEARISH';
                const borderCls = isBull
                    ? 'border-emerald-500/60 bg-[#071510]'
                    : (isBear ? 'border-rose-500/60 bg-[#190a0e]' : 'border-slate-700 bg-[#0c1421]');
                const dirBadge = isBull
                    ? '<span class="px-1.5 py-0.5 rounded bg-emerald-500/20 border border-emerald-400/50 text-emerald-300 text-[8.5px] font-black">▲ BULLISH</span>'
                    : (isBear
                        ? '<span class="px-1.5 py-0.5 rounded bg-rose-500/20 border border-rose-400/50 text-rose-300 text-[8.5px] font-black">▼ BEARISH</span>'
                        : '<span class="px-1.5 py-0.5 rounded bg-slate-700/60 border border-slate-500/50 text-slate-300 text-[8.5px] font-black">● NEUTRAL</span>');
                const reasonsHtml = (Array.isArray(row.reasons) && row.reasons.length)
                    ? `<div class="mt-2 flex flex-wrap gap-1">${row.reasons.map((r) => `<span class="px-1.5 py-0.5 rounded bg-amber-500/15 border border-amber-400/40 text-amber-200 text-[8.5px] font-bold">${esc(r)}</span>`).join('')}</div>`
                    : '';
                const isUnread = !row.acknowledged_at;
                const payloadHtml = row.payload
                    ? `<details class="mt-2 text-[9px] text-slate-400">
                            <summary class="cursor-pointer hover:text-slate-200 select-none">Snapshot / Backtest JSON</summary>
                            <pre class="mt-1 p-2 rounded bg-black/50 border border-slate-800 overflow-x-auto text-slate-300">${esc(JSON.stringify(row.payload, null, 2))}</pre>
                       </details>`
                    : '';

                return `
                <div class="rounded-lg border p-3 ${borderCls} ${isUnread ? 'ring-1 ring-amber-400/35' : 'opacity-85'}">
                    <div class="flex items-start justify-between gap-2">
                        <div class="flex items-center gap-1 flex-wrap">
                            <span class="px-1.5 py-0.5 rounded bg-sky-500/20 border border-sky-400/50 text-sky-200 text-[8.5px] font-black">${esc(row.source)}</span>
                            ${row.badge ? `<span class="px-1.5 py-0.5 rounded bg-slate-800 border border-slate-600 text-white text-[8.5px] font-bold">${esc(row.badge)}</span>` : ''}
                            ${dirBadge}
                        </div>
                        <div class="text-[9px] text-slate-400 shrink-0">${esc(fmtTime(row.triggered_at))}</div>
                    </div>
                    <div class="mt-1.5 flex items-baseline justify-between gap-2">
                        <div class="text-[11.5px] font-black text-white">${esc(row.title)}</div>
                        <div class="text-[9.5px] text-sky-300 shrink-0">${esc(row.bar_time || row.timeframe || '')}</div>
                    </div>
                    ${row.detail ? `<div class="mt-1 text-[10.5px] text-slate-200 leading-snug">${esc(row.detail)}</div>` : ''}
                    ${reasonsHtml}
                    <div class="mt-2 flex items-center justify-between gap-2 text-[9px] text-slate-400">
                        <div class="flex items-center gap-2">
                            <span>${esc(row.symbol)} · ${esc(row.timeframe)}</span>
                            ${row.price !== null ? `<span>PX: <strong class="text-white">${Number(row.price).toFixed(2)}</strong></span>` : ''}
                        </div>
                        ${isUnread
                            ? `<button type="button" onclick="window.UnifiedAlertLog?.ack(${row.id})" class="px-1.5 py-0.5 rounded bg-emerald-500/15 border border-emerald-400/40 text-emerald-300 hover:bg-emerald-500/25 font-bold cursor-pointer">Mark Read</button>`
                            : `<span class="text-emerald-400/80">✓ Read</span>`}
                    </div>
                    ${payloadHtml}
                </div>`;
            }).join('');
        } catch (_) {
            listEl.innerHTML = '<div class="text-center text-rose-300 text-[11px] py-8">Network error loading alert history.</div>';
        }
    }

    async function ack(id) {
        try {
            const res = await fetch(`/api/alerts/logs/${id}/ack`, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    ...(csrfToken() ? { 'X-CSRF-TOKEN': csrfToken() } : {}),
                },
            });
            if (res.ok) refresh();
        } catch (_) {}
    }

    async function ackAll() {
        const dt = document.getElementById('unified-alert-date')?.value || getPageDate();
        try {
            const res = await fetch('/api/alerts/logs/ack-all', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    ...(csrfToken() ? { 'X-CSRF-TOKEN': csrfToken() } : {}),
                },
                body: JSON.stringify({ date: dt }),
            });
            if (res.ok) refresh();
        } catch (_) {}
    }

    function openDrawer() {
        const dateEl = document.getElementById('unified-alert-date');
        if (dateEl) dateEl.value = getPageDate();
        document.getElementById('unified-alert-backdrop')?.classList.remove('hidden');
        document.getElementById('unified-alert-drawer')?.classList.remove('hidden');
        refresh();
    }

    function closeDrawer() {
        document.getElementById('unified-alert-backdrop')?.classList.add('hidden');
        document.getElementById('unified-alert-drawer')?.classList.add('hidden');
    }

    function debouncedRefresh() {
        if (searchTimer) clearTimeout(searchTimer);
        searchTimer = setTimeout(refresh, 250);
    }

    window.UnifiedAlertLog = {
        record,
        refresh,
        debouncedRefresh,
        ack,
        ackAll,
        openDrawer,
        closeDrawer,
        fetchCounts,
    };

    document.addEventListener('DOMContentLoaded', () => {
        fetchCounts();
        setInterval(fetchCounts, 30000);
    });
})();
</script>
