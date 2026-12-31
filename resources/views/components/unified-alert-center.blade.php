{{-- Centralized Unified Alert & Signal Conviction History Drawer --}}
<div id="unified-alert-center" class="font-mono">
    {{-- Sleek Right-Edge Floating Pill Button --}}
    <button type="button"
        id="unified-alert-launcher"
        onclick="window.UnifiedAlertLog?.openDrawer()"
        title="Open Signal Conviction Meter & Alert History"
        class="fixed right-3 bottom-16 z-[9990] flex items-center gap-1.5 rounded-full border border-emerald-400/60 bg-[#07111b]/95 px-3 py-1.5 text-[11px] font-bold text-slate-100 shadow-2xl backdrop-blur hover:border-emerald-300 hover:bg-[#0d1f30] transition cursor-pointer">
        <span>🔔</span>
        <span>Alerts</span>
        <span id="unified-alert-unread-badge"
            class="hidden min-w-[18px] h-[18px] px-1 rounded-full bg-rose-500 text-white text-[9.5px] font-black leading-[18px] text-center">0</span>
    </button>

    {{-- Transparent Backdrop (no dim/blur so background charts stay crisp and clickable) --}}
    <div id="unified-alert-backdrop"
        class="hidden fixed inset-0 z-[9995] pointer-events-none"></div>

    {{-- Standalone Floating Drawer (compact, crisp, independent of Trade Cockpit) --}}
    <aside id="unified-alert-drawer"
        style="height: 80vh; min-height: 460px; max-height: calc(100vh - 24px); top: 10vh; right: 16px;"
        class="hidden fixed z-[9996] w-[520px] max-w-[96vw] rounded-xl bg-[#070d16] border border-slate-700/90 shadow-2xl flex flex-col overflow-hidden text-slate-100">
        {{-- Compact Header (drag handle) --}}
        <div id="unified-alert-drag-handle"
            title="Drag to move Alert History window"
            class="px-3 py-2 border-b border-slate-700/80 bg-[#0b1320] flex items-center justify-between gap-2 cursor-move select-none shrink-0">
            <div class="flex items-center gap-2 min-w-0">
                <span class="text-[13px] font-black tracking-wide text-white whitespace-nowrap">🔔 Alert History</span>
                <span id="unified-alert-summary-pill"
                    class="px-1.5 py-0.5 rounded bg-slate-800 border border-slate-600 text-[8.5px] font-bold text-slate-300 whitespace-nowrap">0 total</span>
            </div>
            <div class="flex items-center gap-1 shrink-0">
                <button type="button" onclick="window.UnifiedAlertLog?.ackAll()"
                    class="px-2 py-1 rounded bg-emerald-500/15 border border-emerald-400/50 text-emerald-300 hover:bg-emerald-500/25 text-[9px] font-bold cursor-pointer whitespace-nowrap">
                    Mark All Read
                </button>
                <button type="button" id="unified-alert-refresh-btn" onclick="window.UnifiedAlertLog?.refresh()"
                    class="inline-flex items-center justify-center w-6 h-6 rounded bg-slate-800 border border-slate-600 text-slate-200 hover:text-white hover:border-sky-400 disabled:opacity-60 disabled:cursor-wait cursor-pointer text-[11px] font-bold transition" title="Refresh Alert History">
                    <span id="unified-alert-refresh-icon" class="inline-block">↻</span>
                </button>
                <button type="button" onclick="window.UnifiedAlertLog?.closeDrawer()"
                    class="inline-flex items-center justify-center w-6 h-6 rounded bg-slate-800 border border-slate-600 text-slate-300 hover:text-white text-[11px] font-bold cursor-pointer">
                    ✕
                </button>
            </div>
        </div>

        {{-- Signal Conviction Meter (ALWAYS shows headline score in header bar, even when collapsed!) --}}
        <div id="unified-alert-meter-panel" class="px-3 py-2 border-b border-slate-800 bg-[#08101c] space-y-1.5 shrink-0">
            {{-- Always-visible headline strip: Signal + Score + Mini Bar + Window Toggle + Collapse --}}
            <div class="flex items-center justify-between gap-2">
                <div class="flex items-center gap-1.5 min-w-0 flex-1">
                    <span id="ua-signal-badge" class="px-1.5 py-0.5 rounded text-[9px] font-black border bg-slate-800 border-slate-600 text-slate-300 whitespace-nowrap shrink-0">NO SIGNAL</span>
                    <span id="ua-score-val" class="text-xs font-black text-slate-200 tabular-nums shrink-0">0</span>
                    {{-- Compact inline diverging bar (always visible even when collapsed) --}}
                    <div class="relative flex-1 min-w-[54px] max-w-[140px] h-1.5 rounded-full bg-slate-900 border border-slate-800 overflow-hidden">
                        <div class="absolute left-1/2 top-0 bottom-0 w-px bg-slate-500/80 z-10"></div>
                        <div id="ua-meter-fill-bear" class="absolute right-1/2 top-0 bottom-0 bg-gradient-to-l from-rose-500 to-rose-400 transition-all duration-300" style="width: 0%;"></div>
                        <div id="ua-meter-fill-bull" class="absolute left-1/2 top-0 bottom-0 bg-gradient-to-r from-emerald-500 to-emerald-400 transition-all duration-300" style="width: 0%;"></div>
                    </div>
                </div>
                <div class="flex items-center gap-1 shrink-0">
                    <div class="flex items-center gap-0.5 bg-slate-950/90 border border-slate-800 rounded p-0.5" id="ua-window-group">
                        <button type="button" data-window="15m" onclick="window.UnifiedAlertLog?.setWindow('15m')"
                            class="ua-win-btn px-1.5 py-0.5 rounded text-[8.5px] font-black cursor-pointer transition bg-sky-600 text-white">15m</button>
                        <button type="button" data-window="30m" onclick="window.UnifiedAlertLog?.setWindow('30m')"
                            class="ua-win-btn px-1.5 py-0.5 rounded text-[8.5px] font-black cursor-pointer transition text-slate-400 hover:text-white">30m</button>
                        <button type="button" data-window="1h" onclick="window.UnifiedAlertLog?.setWindow('1h')"
                            class="ua-win-btn px-1.5 py-0.5 rounded text-[8.5px] font-black cursor-pointer transition text-slate-400 hover:text-white">1h</button>
                        <button type="button" data-window="session" onclick="window.UnifiedAlertLog?.setWindow('session')"
                            class="ua-win-btn px-1.5 py-0.5 rounded text-[8.5px] font-black cursor-pointer transition text-slate-400 hover:text-white">All</button>
                    </div>
                    <button type="button" onclick="window.UnifiedAlertLog?.toggleMeter()" id="ua-meter-toggle-btn"
                        class="inline-flex items-center justify-center w-5 h-5 rounded bg-slate-800/90 border border-slate-700 text-slate-300 hover:text-white hover:border-sky-400 cursor-pointer text-[9px]" title="Expand/Collapse Pillar Details">
                        ▾
                    </button>
                </div>
            </div>

            {{-- Always-visible compact metrics line --}}
            <div class="flex items-center justify-between gap-2 text-[8.5px] text-slate-400 leading-none">
                <div class="flex items-center gap-2">
                    <span id="ua-bear-summary" class="text-rose-300/90">S 0 (0.0w)</span>
                    <span id="ua-bull-summary" class="text-emerald-300/90">B 0 (0.0w)</span>
                    <span id="ua-price-confirm-summary">✓ 0 · ✕ 0</span>
                </div>
                <div class="flex items-center gap-2 truncate">
                    <span id="ua-trust-meta">Trust: <strong class="text-slate-200">—</strong></span>
                    <span id="ua-ref-meta" class="text-slate-500">—</span>
                </div>
            </div>

            {{-- Collapsible 3-Column Pillar Cards --}}
            <div id="ua-meter-body" class="pt-0.5">
                <div id="ua-pillars-grid" class="grid grid-cols-3 gap-1.5"></div>
            </div>

            {{-- Visibility Toggle Pills + Inline Date/Source Filters Toggle --}}
            <div class="flex items-center justify-between gap-1.5 pt-0.5">
                <div class="flex items-center gap-1" id="ua-visibility-group">
                    <button type="button" data-vis="clean" onclick="window.UnifiedAlertLog?.setVisibility('clean')"
                        class="ua-vis-btn px-2 py-0.5 rounded-full text-[8.5px] font-bold border cursor-pointer transition bg-emerald-500/20 border-emerald-400/60 text-emerald-200">
                        High-Prob <span id="ua-cnt-clean" class="opacity-80">0</span>
                    </button>
                    <button type="button" data-vis="all" onclick="window.UnifiedAlertLog?.setVisibility('all')"
                        class="ua-vis-btn px-2 py-0.5 rounded-full text-[8.5px] font-bold border cursor-pointer transition bg-slate-900 border-slate-700 text-slate-400 hover:text-slate-200">
                        All <span id="ua-cnt-all" class="opacity-80">0</span>
                    </button>
                    <button type="button" data-vis="noise" onclick="window.UnifiedAlertLog?.setVisibility('noise')"
                        class="ua-vis-btn px-2 py-0.5 rounded-full text-[8.5px] font-bold border cursor-pointer transition bg-slate-900 border-slate-700 text-slate-400 hover:text-rose-200">
                        Noise <span id="ua-cnt-noise" class="opacity-80">0</span>
                    </button>
                </div>
                <div class="flex items-center gap-1.5">
                    <button type="button" id="ua-clear-pillar-btn" onclick="window.UnifiedAlertLog?.setPillar('ALL')"
                        class="hidden text-[8.5px] text-sky-300 hover:text-sky-200 underline cursor-pointer">
                        Clear pillar
                    </button>
                    <button type="button" id="ua-filters-toggle-btn" onclick="window.UnifiedAlertLog?.toggleFilters()"
                        class="px-1.5 py-0.5 rounded bg-slate-900 border border-slate-700 text-[8.5px] text-slate-300 hover:text-white cursor-pointer">
                        Filters ▾
                    </button>
                </div>
            </div>
        </div>

        {{-- Compact Filters (collapsible on demand) --}}
        <div id="ua-filters-panel" class="px-3 py-1.5 border-b border-slate-800 bg-[#09101b] space-y-1 shrink-0">
            <div class="flex items-center gap-1.5">
                <input type="date" id="unified-alert-date"
                    onchange="window.UnifiedAlertLog?.refresh()"
                    class="rounded bg-slate-900 border border-slate-700 px-1.5 py-0.5 text-[9.5px] text-slate-100 focus:outline-none focus:border-sky-400" />
                <select id="unified-alert-source"
                    onchange="window.UnifiedAlertLog?.refresh()"
                    class="flex-1 min-w-0 rounded bg-slate-900 border border-slate-700 px-1.5 py-0.5 text-[9.5px] text-slate-100 focus:outline-none focus:border-sky-400">
                    <option value="ALL">All Sources</option>
                    <option value="PRE_MARKET_REGIME">🌅 Day Regime (Pre-Market)</option>
                    <option value="A_PLUS_CONFLUENCE">⭐ Tier S / A Confluence (3/3 &amp; 2/3)</option>
                    <option value="SWITCHBOARD">⚡ Switchboard (Regime / Power / Tank)</option>
                    <option value="TRADE_COCKPIT_V2">Trade Cockpit V2</option>
                    <option value="MTF_V2_DECK5">MTF V2 Deck 5</option>
                    <option value="CPR_INTELLIGENCE">CPR Intelligence</option>
                    <option value="MARKET_STORY_MATRIX">Market Story Matrix</option>
                    <option value="V3_MACRO">V3 Macro &amp; Dual Cycle</option>
                    <option value="ORDER_FLOW_PRED">Order Flow (Reload/Iceberg/Sweep)</option>
                    <option value="VD_PROFILE">VD Profile (POC/HVN/A+)</option>
                    <option value="DOM30_TOPN">30-DOM Top-N Delta</option>
                    <option value="SELLER_PANIC">Seller Panic</option>
                    <option value="OHL_STATUS">OHL Status</option>
                    <option value="V2_VIDEO">V2 Video</option>
                </select>
                <select id="unified-alert-direction"
                    onchange="window.UnifiedAlertLog?.refresh()"
                    class="rounded bg-slate-900 border border-slate-700 px-1.5 py-0.5 text-[9.5px] text-slate-100 focus:outline-none focus:border-sky-400">
                    <option value="ALL">Bias</option>
                    <option value="BULLISH">Bullish</option>
                    <option value="BEARISH">Bearish</option>
                    <option value="NEUTRAL">Neutral</option>
                </select>
            </div>
            <div class="flex items-center gap-2">
                <input type="text" id="unified-alert-search"
                    placeholder="Search title, detail, POC, strike..."
                    oninput="window.UnifiedAlertLog?.debouncedRefresh()"
                    class="flex-1 rounded bg-slate-900 border border-slate-700 px-2 py-0.5 text-[9.5px] text-slate-100 placeholder-slate-500 focus:outline-none focus:border-sky-400" />
                <label class="flex items-center gap-1 text-[9px] text-slate-300 cursor-pointer shrink-0 select-none">
                    <input type="checkbox" id="unified-alert-unacked" onchange="window.UnifiedAlertLog?.refresh()" class="accent-rose-400" />
                    Unread
                </label>
            </div>
        </div>

        {{-- Subtle loading bar shown while fetching --}}
        <div id="unified-alert-loading-bar" class="hidden px-3 py-1 border-b border-sky-500/30 bg-sky-950/50 text-[9px] text-sky-200 flex items-center gap-2 shrink-0">
            <span class="inline-block w-2.5 h-2.5 rounded-full border-2 border-sky-400/40 border-t-sky-300 animate-spin"></span>
            <span>Analyzing alerts &amp; price confirmation…</span>
        </div>

        {{-- Alert List (slim dark scrollbar) --}}
        <div id="unified-alert-list" class="flex-1 overflow-y-auto p-2 space-y-1.5 transition-opacity duration-150 ua-slim-scroll">
            <div class="text-center text-[11px] text-slate-400 py-10">Open drawer or wait for alerts to load…</div>
        </div>
    </aside>
</div>

<style>
    .ua-slim-scroll::-webkit-scrollbar { width: 6px; }
    .ua-slim-scroll::-webkit-scrollbar-track { background: #070d16; }
    .ua-slim-scroll::-webkit-scrollbar-thumb { background: #26354a; border-radius: 9999px; }
    .ua-slim-scroll::-webkit-scrollbar-thumb:hover { background: #3b5272; }
</style>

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

    // Analyzer view state (persisted in localStorage for convenience)
    let activeWindow = localStorage.getItem('ua_meter_window') || '15m';
    let activeVisibility = localStorage.getItem('ua_meter_visibility') || 'clean';
    let activePillar = 'ALL';
    let meterCollapsed = localStorage.getItem('ua_meter_collapsed') === '1';
    let filtersCollapsed = localStorage.getItem('ua_filters_collapsed') === '1';

    if (!['15m', '30m', '1h', 'session'].includes(activeWindow)) activeWindow = '15m';
    if (!['clean', 'all', 'noise'].includes(activeVisibility)) activeVisibility = 'clean';

    function syncControlStyles() {
        document.querySelectorAll('.ua-win-btn').forEach((btn) => {
            const on = btn.dataset.window === activeWindow;
            btn.className = on
                ? 'ua-win-btn px-1.5 py-0.5 rounded text-[8.5px] font-black cursor-pointer transition bg-sky-600 text-white'
                : 'ua-win-btn px-1.5 py-0.5 rounded text-[8.5px] font-black cursor-pointer transition text-slate-400 hover:text-white';
        });
        document.querySelectorAll('.ua-vis-btn').forEach((btn) => {
            const vis = btn.dataset.vis;
            const on = vis === activeVisibility;
            if (on) {
                const cls = vis === 'clean'
                    ? 'bg-emerald-500/20 border-emerald-400/60 text-emerald-200'
                    : (vis === 'noise' ? 'bg-rose-500/20 border-rose-400/60 text-rose-200' : 'bg-sky-500/20 border-sky-400/60 text-sky-200');
                btn.className = `ua-vis-btn px-2 py-0.5 rounded-full text-[8.5px] font-bold border cursor-pointer transition ${cls}`;
            } else {
                btn.className = 'ua-vis-btn px-2 py-0.5 rounded-full text-[8.5px] font-bold border cursor-pointer transition bg-slate-900 border-slate-700 text-slate-400 hover:text-slate-200';
            }
        });
        const body = document.getElementById('ua-meter-body');
        const tbtn = document.getElementById('ua-meter-toggle-btn');
        if (body) body.classList.toggle('hidden', meterCollapsed);
        if (tbtn) tbtn.textContent = meterCollapsed ? '▸' : '▾';
        const fPanel = document.getElementById('ua-filters-panel');
        const fBtn = document.getElementById('ua-filters-toggle-btn');
        if (fPanel) fPanel.classList.toggle('hidden', filtersCollapsed);
        if (fBtn) fBtn.textContent = filtersCollapsed ? 'Filters ▸' : 'Filters ▾';
        const clearP = document.getElementById('ua-clear-pillar-btn');
        if (clearP) clearP.classList.toggle('hidden', activePillar === 'ALL');
    }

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

    function renderAnalysis(analysis) {
        if (!analysis) return;

        const score = Number(analysis.score || 0);
        const absScore = Math.abs(score);
        const sig = String(analysis.signal || 'NO_SIGNAL');

        const badgeEl = document.getElementById('ua-signal-badge');
        const scoreEl = document.getElementById('ua-score-val');
        const bullFill = document.getElementById('ua-meter-fill-bull');
        const bearFill = document.getElementById('ua-meter-fill-bear');
        const trustEl = document.getElementById('ua-trust-meta');
        const refEl = document.getElementById('ua-ref-meta');
        const bullSum = document.getElementById('ua-bull-summary');
        const bearSum = document.getElementById('ua-bear-summary');
        const pxSum = document.getElementById('ua-price-confirm-summary');

        const sigStyles = {
            STRONG_BUY:    'bg-emerald-500/25 border-emerald-400 text-emerald-200',
            LEAN_BUY:      'bg-emerald-500/15 border-emerald-500/50 text-emerald-300',
            STRONG_SELL:   'bg-rose-500/25 border-rose-400 text-rose-200',
            LEAN_SELL:     'bg-rose-500/15 border-rose-500/50 text-rose-300',
            CONFLICT_CHOP: 'bg-amber-500/20 border-amber-400/60 text-amber-200',
            NO_SIGNAL:     'bg-slate-800 border-slate-600 text-slate-300',
        };
        if (badgeEl) {
            badgeEl.textContent = analysis.signal_label || 'NO SIGNAL';
            badgeEl.className = `px-1.5 py-0.5 rounded text-[9px] font-black border whitespace-nowrap shrink-0 ${sigStyles[sig] || sigStyles.NO_SIGNAL}`;
        }
        if (scoreEl) {
            scoreEl.textContent = score > 0 ? `+${score}` : String(score);
            scoreEl.className = `text-xs font-black tabular-nums shrink-0 ${score >= 25 ? 'text-emerald-300' : (score <= -25 ? 'text-rose-300' : 'text-slate-200')}`;
        }
        const halfPct = Math.min(50, absScore / 2);
        if (bullFill) bullFill.style.width = score > 0 ? `${halfPct}%` : '0%';
        if (bearFill) bearFill.style.width = score < 0 ? `${halfPct}%` : '0%';

        const trustCls = analysis.trust_level === 'HIGH'
            ? 'text-emerald-300'
            : (analysis.trust_level === 'MODERATE' ? 'text-amber-300' : 'text-slate-300');
        if (trustEl) {
            trustEl.innerHTML = `<strong class="${trustCls}">${esc(analysis.trust_level || 'NONE')}</strong> · ${analysis.pillar_agree || 0}/3`;
        }
        if (refEl) {
            const parts = [];
            if (analysis.reference_time) parts.push(`${analysis.reference_time}`);
            if (analysis.latest_spot !== null && analysis.latest_spot !== undefined) parts.push(`${Number(analysis.latest_spot).toFixed(0)}`);
            refEl.textContent = parts.join(' · ') || '—';
        }
        if (bullSum) bullSum.textContent = `B ${analysis.bull_count || 0} (${Number(analysis.bull_weight || 0).toFixed(1)}w)`;
        if (bearSum) bearSum.textContent = `S ${analysis.bear_count || 0} (${Number(analysis.bear_weight || 0).toFixed(1)}w)`;

        const counts = analysis.counts || {};
        if (pxSum) {
            pxSum.innerHTML = `<span class="text-emerald-400">✓${counts.confirmed || 0}</span> · <span class="text-rose-400">✕${counts.invalidated || 0}</span>`;
        }
        const cClean = document.getElementById('ua-cnt-clean');
        const cAll = document.getElementById('ua-cnt-all');
        const cNoise = document.getElementById('ua-cnt-noise');
        if (cClean) cClean.textContent = counts.clean ?? 0;
        if (cAll) cAll.textContent = counts.total ?? 0;
        if (cNoise) cNoise.textContent = counts.noise_hidden ?? 0;

        // Render compact 3-column pillar cards
        const grid = document.getElementById('ua-pillars-grid');
        if (grid && Array.isArray(analysis.pillars)) {
            const shortNames = {
                STRUCTURE: 'Structure',
                ORDER_FLOW: 'Order Flow',
                EXECUTION: 'Execution',
            };
            grid.innerHTML = analysis.pillars.map((p) => {
                const ps = Number(p.score || 0);
                const pHalf = Math.min(50, Math.abs(ps) / 2);
                const selected = activePillar === p.key;
                const rowBorder = selected
                    ? 'border-sky-400 bg-sky-950/50 ring-1 ring-sky-400/40'
                    : 'border-slate-800 bg-[#050b14] hover:border-slate-600';
                const sColor = ps >= 25 ? 'text-emerald-300' : (ps <= -25 ? 'text-rose-300' : 'text-slate-400');
                const shortLabel = shortNames[p.key] || p.label;
                return `
                <button type="button" onclick="window.UnifiedAlertLog?.setPillar('${esc(p.key)}')"
                    title="${esc(p.label)} (${p.bull_count} Bull / ${p.bear_count} Bear · Click to filter)"
                    class="rounded-md border px-2 py-1 text-left cursor-pointer transition ${rowBorder}">
                    <div class="flex items-center justify-between gap-1">
                        <span class="text-[8.5px] font-bold text-slate-300 truncate">${esc(shortLabel)}</span>
                        <span class="text-[9px] font-black tabular-nums ${sColor}">${ps > 0 ? '+' + ps : ps}</span>
                    </div>
                    <div class="relative mt-1 h-1.5 rounded-full bg-slate-900 overflow-hidden">
                        <div class="absolute left-1/2 top-0 bottom-0 w-px bg-slate-600/80 z-10"></div>
                        <div class="absolute right-1/2 top-0 bottom-0 bg-gradient-to-l from-rose-500 to-rose-400" style="width:${ps < 0 ? pHalf : 0}%"></div>
                        <div class="absolute left-1/2 top-0 bottom-0 bg-gradient-to-r from-emerald-500 to-emerald-400" style="width:${ps > 0 ? pHalf : 0}%"></div>
                    </div>
                    <div class="mt-0.5 flex items-center justify-between text-[7.5px] text-slate-500 tabular-nums">
                        <span class="text-emerald-400/80">${p.bull_count}B</span>
                        <span class="text-rose-400/80">${p.bear_count}S</span>
                    </div>
                </button>`;
            }).join('');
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

    function renderMetaChips(a) {
        if (!a) return '';
        const chips = [];

        // Edge tier chip
        const tierCls = a.edge_tier === 'A+'
            ? 'bg-emerald-500/25 border-emerald-400 text-emerald-200'
            : (a.edge_tier === 'B'
                ? 'bg-cyan-500/20 border-cyan-400/60 text-cyan-200'
                : (a.edge_tier === 'NOISE'
                    ? 'bg-slate-700/70 border-slate-500/60 text-slate-300'
                    : 'bg-amber-500/15 border-amber-400/50 text-amber-200'));
        const wrText = (a.wr_30m !== null && a.wr_30m !== undefined) ? ` · ${a.wr_30m}%` : '';
        chips.push(`<span class="px-1.5 py-0.5 rounded border text-[8px] font-black ${tierCls}">EDGE ${esc(a.edge_tier)}${wrText}</span>`);

        // Timing chip
        const timeCls = a.timing === 'FRESH'
            ? 'bg-emerald-500/20 border-emerald-400/50 text-emerald-200'
            : (a.timing === 'ACTIVE'
                ? 'bg-sky-500/15 border-sky-400/50 text-sky-200'
                : (a.timing === 'LATE'
                    ? 'bg-amber-500/15 border-amber-400/50 text-amber-200'
                    : 'bg-slate-800 border-slate-600 text-slate-400'));
        const ageTxt = (a.age_min !== null && a.age_min !== undefined) ? ` ${a.age_min}m` : '';
        chips.push(`<span class="px-1.5 py-0.5 rounded border text-[8px] font-bold ${timeCls}">${esc(a.timing)}${ageTxt}</span>`);

        // Impact chip (only highlight MEDIUM/HIGH/CRITICAL)
        if (a.impact === 'CRITICAL' || a.impact === 'HIGH') {
            const impCls = a.impact === 'CRITICAL'
                ? 'bg-fuchsia-500/25 border-fuchsia-400/70 text-fuchsia-200'
                : 'bg-amber-500/20 border-amber-400/60 text-amber-200';
            chips.push(`<span class="px-1.5 py-0.5 rounded border text-[8px] font-black ${impCls}">${esc(a.impact)}</span>`);
        }

        // Price Confirmation / Invalidation chip (anchor-based!)
        const deltaTxt = (a.price_delta !== null && a.price_delta !== undefined)
            ? ` ${a.price_delta >= 0 ? '+' : ''}${Number(a.price_delta).toFixed(1)}p`
            : '';
        if (a.price_state === 'CONFIRMED') {
            chips.push(`<span class="px-1.5 py-0.5 rounded border bg-emerald-500/20 border-emerald-400/70 text-emerald-200 text-[8px] font-black">✓ CONFIRMED${deltaTxt}</span>`);
        } else if (a.price_state === 'EXTENDED') {
            chips.push(`<span class="px-1.5 py-0.5 rounded border bg-amber-500/20 border-amber-400/70 text-amber-200 text-[8px] font-black">⚠ EXTENDED${deltaTxt}</span>`);
        } else if (a.price_state === 'INVALIDATED') {
            chips.push(`<span class="px-1.5 py-0.5 rounded border bg-rose-500/25 border-rose-400/80 text-rose-200 text-[8px] font-black">✕ INVALIDATED${deltaTxt}</span>`);
        } else if (a.price_state === 'HOLDING') {
            chips.push(`<span class="px-1.5 py-0.5 rounded border bg-slate-800 border-slate-600 text-slate-200 text-[8px] font-bold">● HOLDING${deltaTxt}</span>`);
        } else if (a.price_state === 'PENDING') {
            chips.push(`<span class="px-1.5 py-0.5 rounded border bg-slate-800/80 border-slate-700 text-slate-400 text-[8px] font-bold">… PENDING</span>`);
        }

        // Combo chip
        if (a.is_combo && Array.isArray(a.combo_with) && a.combo_with.length) {
            chips.push(`<span class="px-1.5 py-0.5 rounded border bg-cyan-500/20 border-cyan-400/60 text-cyan-200 text-[8px] font-black">⚡ +${esc(a.combo_with.join(', '))}</span>`);
        }

        return `<div class="mt-1.5 flex flex-wrap gap-1">${chips.join('')}</div>`;
    }

    async function refresh() {
        const listEl = document.getElementById('unified-alert-list');
        if (!listEl) return;
        syncControlStyles();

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
            include_analysis: '1',
            window: activeWindow,
            visibility: activeVisibility,
            pillar: activePillar,
            limit: '500',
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
            renderAnalysis(json.analysis);

            const rows = Array.isArray(json.data) ? json.data : [];
            if (!rows.length) {
                const msg = activeVisibility === 'clean'
                    ? 'No high-probability alerts match these filters. Try switching to <b>All</b> or <b>Noise / Pruned</b>.'
                    : 'No alerts recorded for the selected filters.';
                listEl.innerHTML = `<div class="text-center text-slate-400 text-[10.5px] py-10 px-4">${msg}</div>`;
                return;
            }

            listEl.innerHTML = rows.map((row) => {
                const a = row.analysis || {};
                const isBull = row.direction === 'BULLISH';
                const isBear = row.direction === 'BEARISH';
                const isInvalidated = a.price_state === 'INVALIDATED';
                const borderCls = isInvalidated
                    ? 'border-rose-500/40 bg-[#140b0e] opacity-70'
                    : (isBull
                        ? 'border-emerald-500/60 bg-[#071510]'
                        : (isBear ? 'border-rose-500/60 bg-[#190a0e]' : 'border-slate-700 bg-[#0c1421]'));
                const dirBadge = isBull
                    ? '<span class="px-1.5 py-0.5 rounded bg-emerald-500/20 border border-emerald-400/50 text-emerald-300 text-[8px] font-black">▲ BULL</span>'
                    : (isBear
                        ? '<span class="px-1.5 py-0.5 rounded bg-rose-500/20 border border-rose-400/50 text-rose-300 text-[8px] font-black">▼ BEAR</span>'
                        : '<span class="px-1.5 py-0.5 rounded bg-slate-700/60 border border-slate-500/50 text-slate-300 text-[8px] font-black">● NEUT</span>');
                const reasonsHtml = (Array.isArray(row.reasons) && row.reasons.length)
                    ? `<div class="mt-1.5 flex flex-wrap gap-1">${row.reasons.map((r) => `<span class="px-1.5 py-0.5 rounded bg-amber-500/15 border border-amber-400/40 text-amber-200 text-[8px] font-bold">${esc(r)}</span>`).join('')}</div>`
                    : '';
                const isUnread = !row.acknowledged_at;
                const payloadHtml = row.payload
                    ? `<details class="mt-1.5 text-[8.5px] text-slate-400">
                            <summary class="cursor-pointer hover:text-slate-200 select-none">Snapshot / Backtest JSON</summary>
                            <pre class="mt-1 p-2 rounded bg-black/50 border border-slate-800 overflow-x-auto text-slate-300">${esc(JSON.stringify(row.payload, null, 2))}</pre>
                       </details>`
                    : '';

                return `
                <div class="rounded-lg border px-2.5 py-2 ${borderCls} ${isUnread ? 'ring-1 ring-amber-400/30' : 'opacity-85'}">
                    <div class="flex items-start justify-between gap-2">
                        <div class="flex items-center gap-1 flex-wrap">
                            <span class="px-1 py-0.5 rounded bg-sky-500/20 border border-sky-400/50 text-sky-200 text-[7.5px] font-black">${esc(row.source)}</span>
                            ${row.badge ? `<span class="px-1 py-0.5 rounded bg-slate-800 border border-slate-600 text-white text-[7.5px] font-bold">${esc(row.badge)}</span>` : ''}
                            ${dirBadge}
                        </div>
                        <div class="text-[8px] text-slate-400 shrink-0 tabular-nums">${esc(row.bar_time || row.timeframe || '')} · ${esc(fmtTime(row.triggered_at))}</div>
                    </div>
                    <div class="mt-0.5 text-[10.5px] font-black text-white leading-snug">${esc(row.title)}</div>
                    ${renderMetaChips(a)}
                    ${row.detail ? `<div class="mt-1 text-[9.5px] text-slate-200 leading-snug">${esc(row.detail)}</div>` : ''}
                    ${reasonsHtml}
                    <div class="mt-1 flex items-center justify-between gap-2 text-[8px] text-slate-400">
                        <div class="flex items-center gap-2">
                            <span>${esc(a.pillar_label || row.symbol)}</span>
                            ${row.price !== null ? `<span>Anchor: <strong class="text-white">${Number(row.price).toFixed(2)}</strong></span>` : ''}
                            ${payloadHtml ? `<span class="text-slate-500">·</span>` : ''}
                        </div>
                        ${isUnread
                            ? `<button type="button" onclick="window.UnifiedAlertLog?.ack(${row.id})" class="px-1.5 py-0.5 rounded bg-emerald-500/15 border border-emerald-400/40 text-emerald-300 hover:bg-emerald-500/25 font-bold cursor-pointer">Read</button>`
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

    function setWindow(w) {
        if (!['15m', '30m', '1h', 'session'].includes(w)) return;
        activeWindow = w;
        try { localStorage.setItem('ua_meter_window', w); } catch (_) {}
        refresh();
    }

    function setVisibility(v) {
        if (!['clean', 'all', 'noise'].includes(v)) return;
        activeVisibility = v;
        if (v === 'noise') activePillar = 'ALL';
        try { localStorage.setItem('ua_meter_visibility', v); } catch (_) {}
        refresh();
    }

    function setPillar(p) {
        activePillar = (activePillar === p && p !== 'ALL') ? 'ALL' : p;
        if (activePillar !== 'ALL' && activeVisibility === 'noise') {
            activeVisibility = 'clean';
        }
        refresh();
    }

    function toggleMeter() {
        meterCollapsed = !meterCollapsed;
        try { localStorage.setItem('ua_meter_collapsed', meterCollapsed ? '1' : '0'); } catch (_) {}
        syncControlStyles();
    }

    function toggleFilters() {
        filtersCollapsed = !filtersCollapsed;
        try { localStorage.setItem('ua_filters_collapsed', filtersCollapsed ? '1' : '0'); } catch (_) {}
        syncControlStyles();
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

    function clampDrawerPos(drawer, left, top) {
        const w = drawer.offsetWidth || 520;
        const h = drawer.offsetHeight || Math.min(window.innerHeight - 24, 600);
        const maxLeft = Math.max(8, window.innerWidth - Math.min(w, window.innerWidth - 16) - 8);
        const maxTop = Math.max(8, window.innerHeight - Math.min(h, window.innerHeight - 16) - 8);
        return {
            left: Math.max(8, Math.min(maxLeft, left)),
            top: Math.max(8, Math.min(maxTop, top)),
        };
    }

    function applySavedDrawerPos() {
        const drawer = document.getElementById('unified-alert-drawer');
        if (!drawer) return;
        // Cancel Tailwind v4 `translate` property and CSS transform so the header never shifts off-screen
        drawer.style.translate = 'none';
        drawer.style.transform = 'none';
        const w = drawer.offsetWidth || 520;
        const h = drawer.offsetHeight || Math.round(window.innerHeight * 0.8);
        const defaultLeft = Math.max(8, window.innerWidth - w - 16);
        const defaultTop = Math.max(8, Math.round((window.innerHeight - h) / 2));

        try {
            const saved = JSON.parse(localStorage.getItem('unified_alert_drawer_pos') || 'null');
            if (saved && typeof saved.left === 'number' && typeof saved.top === 'number') {
                const pos = clampDrawerPos(drawer, saved.left, saved.top);
                drawer.style.left = `${pos.left}px`;
                drawer.style.top = `${pos.top}px`;
                drawer.style.right = 'auto';
                return;
            }
        } catch (_) {}

        const pos = clampDrawerPos(drawer, defaultLeft, defaultTop);
        drawer.style.left = `${pos.left}px`;
        drawer.style.top = `${pos.top}px`;
        drawer.style.right = 'auto';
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
            drawer.style.translate = 'none';
            drawer.style.transform = 'none';
            const rect = drawer.getBoundingClientRect();
            dragging = true;
            offsetX = e.clientX - rect.left;
            offsetY = e.clientY - rect.top;
            drawer.style.left = `${rect.left}px`;
            drawer.style.top = `${rect.top}px`;
            drawer.style.right = 'auto';
            handle.setPointerCapture?.(e.pointerId);
        });

        window.addEventListener('pointermove', (e) => {
            if (!dragging) return;
            const pos = clampDrawerPos(drawer, e.clientX - offsetX, e.clientY - offsetY);
            drawer.style.left = `${pos.left}px`;
            drawer.style.top = `${pos.top}px`;
        });

        window.addEventListener('pointerup', () => {
            if (!dragging) return;
            dragging = false;
            const rect = drawer.getBoundingClientRect();
            const pos = clampDrawerPos(drawer, rect.left, rect.top);
            drawer.style.left = `${pos.left}px`;
            drawer.style.top = `${pos.top}px`;
            try {
                localStorage.setItem('unified_alert_drawer_pos', JSON.stringify({ left: Math.round(pos.left), top: Math.round(pos.top) }));
            } catch (_) {}
        });

        window.addEventListener('resize', () => {
            if (drawer.classList.contains('hidden')) return;
            applySavedDrawerPos();
        });
    }

    function openDrawer() {
        ensureBodyPortal();
        initDrawerDrag();
        syncControlStyles();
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
        setWindow,
        setVisibility,
        setPillar,
        toggleMeter,
        toggleFilters,
        ack,
        ackAll,
        openDrawer,
        closeDrawer,
        fetchCounts,
    };

    document.addEventListener('DOMContentLoaded', () => {
        ensureBodyPortal();
        initDrawerDrag();
        syncControlStyles();
        fetchCounts();
        setInterval(fetchCounts, 30000);
    });
})();
</script>

{{-- Centered Continuous-Alarm Modal for TIER S (3/3) & TIER A (2/3) Confluence Alerts --}}
<div id="tier-confluence-alarm-overlay"
    class="hidden fixed inset-0 z-[10050] bg-black/80 backdrop-blur-sm flex items-center justify-center p-4 font-mono">
    <div id="tier-confluence-alarm-card"
        class="w-full max-w-xl rounded-2xl border-2 border-rose-400 bg-[#0b0710] shadow-[0_0_80px_rgba(244,63,94,0.45)] overflow-hidden text-slate-100 animate-pulse-slow">
        {{-- Header Bar --}}
        <div id="tca-header" class="px-5 py-3 bg-rose-950/70 border-b border-rose-500/40 flex items-center justify-between gap-3">
            <div class="flex items-center gap-2">
                <span class="text-lg">🚨</span>
                <span id="tca-tier-badge" class="px-2.5 py-0.5 rounded-full bg-rose-500/25 border border-rose-400/70 text-rose-200 text-xs font-black tracking-wider">TIER S (3/3)</span>
                <span id="tca-preview-chip" class="hidden px-2 py-0.5 rounded bg-amber-500/25 border border-amber-400/60 text-amber-200 text-[10px] font-black">SIMULATION PREVIEW</span>
            </div>
            <div class="flex items-center gap-2 text-xs text-slate-200">
                <span id="tca-time" class="font-black text-white">11:50</span>
                <button type="button" onclick="window.TierConfluenceAlarm?.stop()"
                    class="w-7 h-7 rounded-lg bg-slate-900/80 border border-slate-600 hover:border-white text-slate-200 font-bold cursor-pointer">✕</button>
            </div>
        </div>

        {{-- Body --}}
        <div class="p-6 space-y-4">
            <div class="flex items-center justify-between gap-4">
                <div>
                    <div id="tca-direction" class="text-3xl sm:text-4xl font-black tracking-tight text-rose-300">▼ BEARISH</div>
                    <div id="tca-subtitle" class="text-sm font-bold text-slate-200 mt-1">3/3 Independent Pillars Aligned Within 5m</div>
                </div>
                <div class="text-right shrink-0">
                    <div class="text-[10px] uppercase tracking-wider text-slate-400">NIFTY Spot</div>
                    <div id="tca-price" class="text-2xl font-black text-white">—</div>
                </div>
            </div>

            {{-- 3-Pillar Cards --}}
            <div id="tca-pillars" class="grid grid-cols-1 gap-2"></div>

            {{-- Guidance --}}
            <div class="rounded-lg border border-amber-400/40 bg-amber-950/30 px-3.5 py-2 text-[11px] text-amber-200 flex items-center gap-2">
                <span>⚡</span>
                <span id="tca-note">MONITORING MODE · Scalp <strong>5–10 opt pts</strong> or trail runner · Align with VWAP before executing.</span>
            </div>

            {{-- Actions --}}
            <div class="flex flex-wrap items-center gap-2.5 pt-1">
                <button type="button" onclick="window.TierConfluenceAlarm?.stop()"
                    class="flex-1 min-w-[180px] py-3 rounded-xl bg-rose-600 hover:bg-rose-500 border border-rose-300/60 text-white text-sm font-black tracking-wide shadow-lg cursor-pointer transition">
                    🔕 Stop Alarm (ESC)
                </button>
                <button type="button" onclick="window.TierConfluenceAlarm?.openHistory()"
                    class="px-4 py-3 rounded-xl bg-slate-800 hover:bg-slate-700 border border-slate-600 text-slate-100 text-xs font-bold cursor-pointer transition">
                    📋 Alert History
                </button>
            </div>
            <div class="text-center text-[10px] text-slate-400">
                Continuous Web Audio alarm loops until dismissed or <strong>ESC</strong> is pressed
            </div>
        </div>
    </div>
</div>

<style>
    @keyframes tcaPulseSlow {
        0%, 100% { transform: scale(1); }
        50% { transform: scale(1.012); }
    }
    .animate-pulse-slow { animation: tcaPulseSlow 1.15s ease-in-out infinite; }
</style>

<script>
(() => {
    if (window.TierConfluenceAlarm) return;

    const seenIds = new Set();
    let seeded = false;
    let audioCtx = null;
    let alarmTimer = null;
    let activeAlertId = null;

    const esc = (s) => String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    const getTodayIst = () => new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Kolkata' });

    function getBarAgeMinutes(alert) {
        if (!alert) return null;
        const rawTime = String(alert.bar_time || '').trim();
        const m = rawTime.match(/(\d{1,2}):(\d{2})/) || String(alert.triggered_at || '').match(/(\d{1,2}):(\d{2})/);
        if (!m) return null;
        const barMin = (parseInt(m[1], 10) * 60) + parseInt(m[2], 10);
        const nowIstStr = new Date().toLocaleTimeString('en-GB', { timeZone: 'Asia/Kolkata', hour12: false, hour: '2-digit', minute: '2-digit' });
        const nm = nowIstStr.match(/(\d{2}):(\d{2})/);
        if (!nm) return null;
        const nowMin = (parseInt(nm[1], 10) * 60) + parseInt(nm[2], 10);
        return nowMin - barMin;
    }

    function ensureAudioCtx() {
        const AC = window.AudioContext || window.webkitAudioContext;
        if (!AC) return null;
        if (!audioCtx) audioCtx = new AC();
        if (audioCtx.state === 'suspended') audioCtx.resume().catch(() => {});
        return audioCtx;
    }

    function playChime(direction) {
        const ctx = ensureAudioCtx();
        if (!ctx) return;
        const now = ctx.currentTime;
        const freqs = direction === 'BULLISH' ? [784, 1046.5] : [622.25, 440];
        freqs.forEach((f, idx) => {
            const osc = ctx.createOscillator();
            const gain = ctx.createGain();
            osc.type = 'sawtooth';
            osc.frequency.setValueAtTime(f, now + idx * 0.19);
            gain.gain.setValueAtTime(0.001, now + idx * 0.19);
            gain.gain.exponentialRampToValueAtTime(0.22, now + idx * 0.19 + 0.02);
            gain.gain.exponentialRampToValueAtTime(0.001, now + idx * 0.19 + 0.17);
            osc.connect(gain);
            gain.connect(ctx.destination);
            osc.start(now + idx * 0.19);
            osc.stop(now + idx * 0.19 + 0.18);
        });
    }

    function startAudioLoop(direction) {
        stopAudioLoop();
        playChime(direction);
        alarmTimer = setInterval(() => playChime(direction), 1100);
    }

    function stopAudioLoop() {
        if (alarmTimer) {
            clearInterval(alarmTimer);
            alarmTimer = null;
        }
    }

    function show(alert, isPreview = false) {
        const overlay = document.getElementById('tier-confluence-alarm-overlay');
        if (!overlay) return;
        if (overlay.parentElement !== document.body) document.body.appendChild(overlay);

        const isBull = alert.direction === 'BULLISH';
        const isTierS = String(alert.alert_type || '').includes('TIER_S') || String(alert.badge || '').includes('TIER S');
        activeAlertId = isPreview ? null : (alert.id || null);

        const card = document.getElementById('tier-confluence-alarm-card');
        const header = document.getElementById('tca-header');
        const badge = document.getElementById('tca-tier-badge');
        const dirEl = document.getElementById('tca-direction');
        const stopBtn = overlay.querySelector('button[onclick*="stop()"]');

        card.className = `w-full max-w-xl rounded-2xl border-2 overflow-hidden text-slate-100 animate-pulse-slow ${
            isBull
                ? 'border-emerald-400 bg-[#07130f] shadow-[0_0_80px_rgba(16,185,129,0.5)]'
                : 'border-rose-400 bg-[#12070b] shadow-[0_0_80px_rgba(244,63,94,0.5)]'
        }`;
        header.className = `px-5 py-3 border-b flex items-center justify-between gap-3 ${
            isBull ? 'bg-emerald-950/75 border-emerald-500/40' : 'bg-rose-950/75 border-rose-500/40'
        }`;
        badge.className = `px-2.5 py-0.5 rounded-full border text-xs font-black tracking-wider ${
            isBull ? 'bg-emerald-500/25 border-emerald-300/70 text-emerald-200' : 'bg-rose-500/25 border-rose-300/70 text-rose-200'
        }`;
        badge.textContent = alert.badge || (isTierS ? 'TIER S (3/3)' : 'TIER A (2/3)');
        dirEl.className = `text-3xl sm:text-4xl font-black tracking-tight ${isBull ? 'text-emerald-300' : 'text-rose-300'}`;
        dirEl.textContent = isBull ? '▲ BULLISH' : '▼ BEARISH';
        if (stopBtn) {
            stopBtn.className = `flex-1 min-w-[180px] py-3 rounded-xl border text-white text-sm font-black tracking-wide shadow-lg cursor-pointer transition ${
                isBull ? 'bg-emerald-600 hover:bg-emerald-500 border-emerald-300/60' : 'bg-rose-600 hover:bg-rose-500 border-rose-300/60'
            }`;
        }

        document.getElementById('tca-preview-chip').classList.toggle('hidden', !isPreview);
        const ageMin = !isPreview ? getBarAgeMinutes(alert) : null;
        const ageSuffix = (ageMin !== null && ageMin >= 0)
            ? (ageMin === 0 ? ' · LIVE' : (ageMin > 10 ? ` · STALE ${ageMin}m ago` : ` · ${ageMin}m ago`))
            : '';
        document.getElementById('tca-time').textContent = `${alert.bar_time || ''} IST${ageSuffix}`;
        document.getElementById('tca-subtitle').textContent = isTierS
            ? '3/3 Independent Pillars Aligned Within 5m'
            : '2/3 Independent Pillars Aligned Within 5m';
        document.getElementById('tca-price').textContent = alert.price && Number(alert.price) > 0
            ? Number(alert.price).toFixed(2)
            : 'LIVE';

        const reasons = Array.isArray(alert.reasons) ? alert.reasons : [];
        document.getElementById('tca-pillars').innerHTML = reasons.map((r) => {
            const parts = String(r).split(':');
            const pName = (parts.shift() || 'PILLAR').trim();
            const pBody = parts.join(':').trim();
            const pillCls = pName === 'STRUCTURE'
                ? 'border-sky-400/50 bg-sky-950/40 text-sky-200'
                : (pName === 'REGIME'
                    ? 'border-violet-400/50 bg-violet-950/40 text-violet-200'
                    : 'border-amber-400/50 bg-amber-950/40 text-amber-200');
            return `<div class="rounded-lg border px-3 py-2 flex items-center justify-between gap-2 ${pillCls}">
                <span class="text-[10px] font-black tracking-wider px-1.5 py-0.5 rounded bg-black/35">${esc(pName)}</span>
                <span class="text-[11.5px] font-bold text-white truncate">${esc(pBody)}</span>
                <span class="text-emerald-300 text-xs font-black">✓</span>
            </div>`;
        }).join('');

        overlay.classList.remove('hidden');
        startAudioLoop(alert.direction);
    }

    function stop() {
        stopAudioLoop();
        const overlay = document.getElementById('tier-confluence-alarm-overlay');
        if (overlay) overlay.classList.add('hidden');
        if (activeAlertId && window.UnifiedAlertLog?.ack) {
            window.UnifiedAlertLog.ack(activeAlertId);
        }
        activeAlertId = null;
    }

    function openHistory() {
        stop();
        if (!window.UnifiedAlertLog) return;
        window.UnifiedAlertLog.openDrawer();
        const srcEl = document.getElementById('unified-alert-source');
        if (srcEl) srcEl.value = 'A_PLUS_CONFLUENCE';
        window.UnifiedAlertLog.setWindow('session');
        window.UnifiedAlertLog.setVisibility('all');
        window.UnifiedAlertLog.refresh();
    }

    function preview(tier = 'TIER_S', direction = 'BEARISH') {
        const isBull = String(direction).toUpperCase().includes('BULL');
        const isS = String(tier).toUpperCase().includes('S');
        show({
            id: null,
            alert_type: isS ? 'TIER_S_CONFLUENCE' : 'TIER_A_CONFLUENCE',
            badge: isS ? 'TIER S (3/3)' : 'TIER A (2/3)',
            direction: isBull ? 'BULLISH' : 'BEARISH',
            bar_time: isBull ? '10:20' : '11:50',
            price: isBull ? 25328.00 : 25257.90,
            reasons: isBull
                ? [
                    'STRUCTURE: CPR_INTELLIGENCE CPR_LEVEL_SUPPORT @10:15',
                    'REGIME: MARKET_STORY_MATRIX MSM_RALLY_IGNITION_FLIP @10:15',
                    ...(isS ? ['FLOW: ORDER_FLOW_PRED 5M_VOLUME_SURGE @10:18'] : []),
                ]
                : [
                    'STRUCTURE: TRADE_COCKPIT_V2 BREAKOUT_CONFIRMED @11:50',
                    'REGIME: SWITCHBOARD REGIME_FLIP_BEAR @11:50',
                    ...(isS ? ['FLOW: V2_VIDEO V2_ALIGNED_REJECTION @11:45'] : []),
                ],
        }, true);
    }

    async function pollLive() {
        const includeTierA = localStorage.getItem('tca_include_tier_a') === '1';
        try {
            const url = `/api/alerts/logs?source=A_PLUS_CONFLUENCE&date=${encodeURIComponent(getTodayIst())}&limit=30&window=session&visibility=all`;
            const res = await fetch(url, { headers: { Accept: 'application/json' } });
            if (!res.ok) return;
            const json = await res.json();
            const rows = Array.isArray(json.data) ? json.data : [];

            if (!seeded) {
                rows.forEach((r) => seenIds.add(r.id));
                seeded = true;
                return;
            }

            const fresh = rows.find((r) => {
                if (seenIds.has(r.id) || r.acknowledged_at) return false;
                // Strictly suppress live alarm popups/sirens for stale historical candles (>10m old IST)
                const ageMin = getBarAgeMinutes(r);
                if (ageMin !== null && (ageMin > 10 || ageMin < -2)) return false;
                if (r.alert_type === 'TIER_S_CONFLUENCE') return true;
                return includeTierA && String(r.alert_type || '').startsWith('TIER_A_');
            });
            rows.forEach((r) => seenIds.add(r.id));
            if (fresh) show(fresh, false);
        } catch (_) {}
    }

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            const ov = document.getElementById('tier-confluence-alarm-overlay');
            if (ov && !ov.classList.contains('hidden')) stop();
        }
    });

    // Unlock Web Audio on first user interaction so live alarms can play immediately
    ['click', 'keydown'].forEach((ev) => {
        document.addEventListener(ev, () => {
            if (!audioCtx) ensureAudioCtx();
        }, { once: true, passive: true });
    });

    window.TierConfluenceAlarm = {
        show,
        stop,
        openHistory,
        preview,
        setIncludeTierA: (on) => {
            localStorage.setItem('tca_include_tier_a', on ? '1' : '0');
            console.log(`TierConfluenceAlarm: TIER A alarm ${on ? 'ENABLED' : 'DISABLED'}.`);
        },
    };

    document.addEventListener('DOMContentLoaded', () => {
        pollLive();
        setInterval(pollLive, 10000);
    });
})();
</script>
@include('components.day-regime-pill')
