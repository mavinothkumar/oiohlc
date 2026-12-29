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

    {{-- Transparent Backdrop (no dim/blur so background charts stay crisp and clickable) --}}
    <div id="unified-alert-backdrop"
        class="hidden fixed inset-0 z-[9995] pointer-events-none"></div>

    {{-- Standalone Floating Drawer (~58% viewport height, independent of Trade Cockpit) --}}
    <aside id="unified-alert-drawer"
        style="height: 58vh; min-height: 420px; max-height: 85vh;"
        class="hidden fixed top-1/2 -translate-y-1/2 right-4 z-[9996] w-[480px] max-w-[96vw] rounded-xl bg-[#070d16] border border-slate-700/90 shadow-2xl flex flex-col overflow-hidden text-slate-100">
        {{-- Header (drag handle to reposition popup anywhere on screen) --}}
        <div id="unified-alert-drag-handle"
            title="Drag to move Alert History window"
            class="px-4 py-3 border-b border-slate-700/80 bg-[#0b1320] flex items-center justify-between gap-2 cursor-move select-none">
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
                <button type="button" id="unified-alert-refresh-btn" onclick="window.UnifiedAlertLog?.refresh()"
                    class="inline-flex items-center justify-center w-7 h-7 rounded bg-slate-800 border border-slate-600 text-slate-200 hover:text-white hover:border-sky-400 disabled:opacity-60 disabled:cursor-wait cursor-pointer text-xs font-bold transition" title="Refresh Alert History">
                    <span id="unified-alert-refresh-icon" class="inline-block">↻</span>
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
                    <option value="TRADE_COCKPIT_V2">Trade Cockpit V2 (Entries)</option>
                    <option value="CPR_INTELLIGENCE">CPR Intelligence (Levels &amp; DOM-30)</option>
                    <option value="MARKET_STORY_MATRIX">Market Story Matrix (8-Group Turns)</option>
                    <option value="V3_MACRO">V3 Macro &amp; Dual Cycle</option>
                    <option value="ORDER_FLOW_PRED">Order Flow (Reload / Iceberg / Sweep)</option>
                    <option value="VD_PROFILE">VD Profile (POC / HVN / A+)</option>
                    <option value="DOM30_TOPN">30-DOM Top-N Delta</option>
                    <option value="SELLER_PANIC">Seller Panic</option>
                    <option value="OHL_STATUS">OHL Status</option>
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

        {{-- Subtle loading bar shown while fetching --}}
        <div id="unified-alert-loading-bar" class="hidden px-4 py-1.5 border-b border-sky-500/30 bg-sky-950/50 text-[10px] text-sky-200 flex items-center gap-2">
            <span class="inline-block w-3 h-3 rounded-full border-2 border-sky-400/40 border-t-sky-300 animate-spin"></span>
            <span>Loading latest alerts from database…</span>
        </div>

        {{-- Alert List --}}
        <div id="unified-alert-list" class="flex-1 overflow-y-auto p-3 space-y-2.5 transition-opacity duration-150">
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

    function isLiveMarketWindowIst(tradeDate) {
        try {
            const now = new Date();
            const todayIst = now.toLocaleDateString('en-CA', { timeZone: 'Asia/Kolkata' });
            if (tradeDate && tradeDate !== todayIst) return false;
            const hhmm = now.toLocaleTimeString('en-GB', { timeZone: 'Asia/Kolkata', hour: '2-digit', minute: '2-digit', hour12: false });
            return hhmm >= '09:15' && hhmm <= '15:40';
        } catch (_) {
            return true;
        }
    }

    async function record(data) {
        if (!data || !data.source || !data.title) return;
        const tradeDate = data.trade_date || getPageDate();
        // Skip persisting browser-triggered replay/backtest/after-hours alerts into DB history
        if (!data.triggered_at && !isLiveMarketWindowIst(tradeDate)) return;

        const alertKey = data.alert_key ? String(data.alert_key) : null;
        if (alertKey && seenKeys.has(alertKey)) return;
        if (alertKey) seenKeys.add(alertKey);

        const payload = {
            alert_key: alertKey,
            source: String(data.source),
            alert_type: data.alert_type ? String(data.alert_type) : String(data.source),
            symbol: data.symbol ? String(data.symbol) : 'NIFTY',
            trade_date: tradeDate,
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

        const refBtn = document.getElementById('unified-alert-refresh-btn');
        const refIcon = document.getElementById('unified-alert-refresh-icon');
        const loadingBar = document.getElementById('unified-alert-loading-bar');
        const setLoading = (on) => {
            if (refBtn) refBtn.disabled = on;
            if (refIcon) refIcon.classList.toggle('animate-spin', on);
            if (loadingBar) loadingBar.classList.toggle('hidden', !on);
            listEl.classList.toggle('opacity-55', on);
            listEl.classList.toggle('pointer-events-none', on);
        };
        setLoading(true);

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
        } finally {
            setLoading(false);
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

    function ensureBodyPortal() {
        const root = document.getElementById('unified-alert-center');
        if (root && root.parentElement !== document.body) {
            document.body.appendChild(root);
        }
    }

    function applySavedDrawerPos() {
        const drawer = document.getElementById('unified-alert-drawer');
        if (!drawer) return;
        try {
            const saved = JSON.parse(localStorage.getItem('unified_alert_drawer_pos') || 'null');
            if (saved && typeof saved.left === 'number' && typeof saved.top === 'number') {
                const maxLeft = Math.max(8, window.innerWidth - (drawer.offsetWidth || 480) - 8);
                const maxTop = Math.max(8, window.innerHeight - 120);
                const left = Math.max(8, Math.min(maxLeft, saved.left));
                const top = Math.max(8, Math.min(maxTop, saved.top));
                drawer.style.left = `${left}px`;
                drawer.style.top = `${top}px`;
                drawer.style.right = 'auto';
                drawer.style.transform = 'none';
            }
        } catch (_) {}
    }

    function initDrawerDrag() {
        const drawer = document.getElementById('unified-alert-drawer');
        const handle = document.getElementById('unified-alert-drag-handle');
        if (!drawer || !handle || handle.dataset.dragBound === '1') return;
        handle.dataset.dragBound = '1';

        let dragging = false;
        let offsetX = 0;
        let offsetY = 0;

        handle.addEventListener('pointerdown', (e) => {
            if (e.target.closest('button, input, select')) return;
            const rect = drawer.getBoundingClientRect();
            dragging = true;
            offsetX = e.clientX - rect.left;
            offsetY = e.clientY - rect.top;
            drawer.style.left = `${rect.left}px`;
            drawer.style.top = `${rect.top}px`;
            drawer.style.right = 'auto';
            drawer.style.transform = 'none';
            handle.setPointerCapture?.(e.pointerId);
        });

        window.addEventListener('pointermove', (e) => {
            if (!dragging) return;
            const maxLeft = Math.max(8, window.innerWidth - drawer.offsetWidth - 8);
            const maxTop = Math.max(8, window.innerHeight - 80);
            const left = Math.max(8, Math.min(maxLeft, e.clientX - offsetX));
            const top = Math.max(8, Math.min(maxTop, e.clientY - offsetY));
            drawer.style.left = `${left}px`;
            drawer.style.top = `${top}px`;
        });

        window.addEventListener('pointerup', () => {
            if (!dragging) return;
            dragging = false;
            const rect = drawer.getBoundingClientRect();
            try {
                localStorage.setItem('unified_alert_drawer_pos', JSON.stringify({ left: Math.round(rect.left), top: Math.round(rect.top) }));
            } catch (_) {}
        });
    }

    function openDrawer() {
        ensureBodyPortal();
        initDrawerDrag();
        const dateEl = document.getElementById('unified-alert-date');
        if (dateEl) dateEl.value = getPageDate();
        document.getElementById('unified-alert-backdrop')?.classList.remove('hidden');
        document.getElementById('unified-alert-drawer')?.classList.remove('hidden');
        applySavedDrawerPos();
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
        ensureBodyPortal();
        initDrawerDrag();
        fetchCounts();
        setInterval(fetchCounts, 30000);
    });
})();
</script>
