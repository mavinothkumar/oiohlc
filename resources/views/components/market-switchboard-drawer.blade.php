{{-- Stateful Market Switchboard Drawer (Stretchable · Collapsible · Expandable · Draggable) --}}
<div id="market-switchboard-root" class="font-mono">
    {{-- Right-Edge Floating Launcher Pill (capsule meter showing Monitored Bear vs Bull split) --}}
    <button type="button"
        id="msw-launcher"
        onclick="window.MarketSwitchboard?.openDrawer()"
        title="Open Stateful Market Switchboard (Active / Stacked / Exited Switches)"
        class="fixed right-3 bottom-28 z-[9989] flex items-center gap-2 rounded-full border border-cyan-400/60 bg-[#06111d]/95 px-2.5 py-1.5 text-[11px] font-bold text-slate-100 shadow-2xl backdrop-blur hover:border-cyan-300 hover:bg-[#0c2033] transition cursor-pointer">
        <span id="msw-launcher-dot" class="inline-block w-2 h-2 rounded-full bg-slate-400 shrink-0"></span>
        <span>Switches</span>
        <span id="msw-launcher-capsule" class="relative inline-flex items-center justify-between w-[58px] h-[18px] rounded-full bg-slate-900 border border-slate-600/80 overflow-hidden px-1.5 text-[8.5px] font-black tabular-nums leading-none shrink-0">
            <span id="msw-cap-bear-bg" class="absolute left-0 top-0 bottom-0 bg-rose-500/80 transition-all duration-300" style="width:0%"></span>
            <span id="msw-cap-bull-bg" class="absolute right-0 top-0 bottom-0 bg-emerald-500/80 transition-all duration-300" style="width:0%"></span>
            <span id="msw-cap-bear-txt" class="relative z-10 text-white drop-shadow">—</span>
            <span id="msw-cap-bull-txt" class="relative z-10 text-white drop-shadow">—</span>
        </span>
    </button>

    {{-- Distinct Center-Screen Switchboard Alert Modal + Continuous Alarm (DB-backed) --}}
    <div id="msw-alert-popup" class="hidden fixed inset-0 z-[9999] flex items-center justify-center bg-black/60 backdrop-blur-sm p-4 font-mono">
        <div id="msw-popup-card" class="relative w-[460px] max-w-[94vw] rounded-2xl bg-[#050b14] border-2 border-cyan-400 shadow-2xl overflow-hidden">
            <div id="msw-popup-accent" class="h-2 w-full bg-cyan-400"></div>
            <div class="p-5">
                <div class="flex items-center justify-between gap-2">
                    <div class="flex items-center gap-2 min-w-0 flex-wrap">
                        <span class="text-lg animate-pulse">⚡</span>
                        <span class="text-[11px] font-black tracking-widest text-cyan-300">SWITCHBOARD</span>
                        <span id="msw-popup-badge" class="px-2 py-0.5 rounded text-[9px] font-black bg-cyan-500/20 border border-cyan-400/50 text-cyan-200 whitespace-nowrap">ALERT</span>
                        <span id="msw-popup-dir" class="px-2 py-0.5 rounded text-[9px] font-black bg-slate-800 border border-slate-600 text-slate-200 whitespace-nowrap">● NEUTRAL</span>
                    </div>
                    <span id="msw-popup-time" class="text-[11px] font-bold text-slate-300 tabular-nums shrink-0">—</span>
                </div>
                <div id="msw-popup-title" class="mt-3 text-base font-black text-white leading-snug">—</div>
                <div id="msw-popup-detail" class="mt-1.5 text-xs text-slate-300 leading-relaxed">—</div>
                <div class="mt-3 flex items-center justify-between text-xs">
                    <span id="msw-popup-px" class="font-black text-slate-100 tabular-nums">—</span>
                    <span id="msw-popup-alarm-state" class="text-[10px] font-bold text-amber-300 animate-pulse">🔔 ALARM ACTIVE</span>
                </div>
                <div class="mt-4 flex items-center gap-2">
                    <button type="button" onclick="window.MarketSwitchboard?.dismissPopup()" class="flex-1 px-3 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-black cursor-pointer">
                        ✓ Acknowledge &amp; Stop Alarm
                    </button>
                    <button type="button" id="msw-popup-mute" onclick="window.MarketSwitchboard?.toggleMute()" title="Mute/Unmute Alarm" class="px-2.5 py-2 rounded-lg bg-slate-800 border border-slate-600 text-xs text-slate-200 hover:text-white cursor-pointer">🔔</button>
                    <button type="button" onclick="window.MarketSwitchboard?.dismissPopup(); window.MarketSwitchboard?.openDrawer();" class="px-3 py-2 rounded-lg bg-cyan-600/90 hover:bg-cyan-500 text-white text-xs font-bold cursor-pointer">Board</button>
                </div>
            </div>
        </div>
    </div>

    {{-- Stretchable / Draggable Floating Drawer --}}
    <aside id="msw-drawer"
        style="width: 860px; height: 74vh; min-width: 440px; min-height: 180px; max-width: calc(100vw - 16px); max-height: calc(100vh - 24px); top: 10vh; left: 24px; resize: both;"
        class="hidden fixed z-[9994] rounded-xl bg-[#060c15]/98 border border-cyan-500/40 shadow-2xl flex flex-col overflow-hidden text-slate-100 backdrop-blur">
        {{-- Header / Drag Handle --}}
        <div id="msw-drag-handle"
            title="Drag to move · drag bottom-right corner to resize"
            class="px-3 py-2 border-b border-slate-700/80 bg-[#091423] flex items-center justify-between gap-2 cursor-move select-none shrink-0">
            <div class="flex items-center gap-2 min-w-0">
                <span class="text-[12.5px] font-black tracking-wide text-white whitespace-nowrap">⚡ Switchboard</span>
                <span id="msw-align-badge" class="px-1.5 py-0.5 rounded border border-slate-600 bg-slate-800 text-[9px] font-black text-slate-300 whitespace-nowrap">NO DATA</span>
                <span id="msw-net-score" class="text-xs font-black text-slate-200 tabular-nums">0</span>
            </div>
            <div class="flex items-center gap-1 shrink-0">
                <a id="msw-timeline-link" href="/labs/switchboard-timeline" target="_blank" rel="noopener"
                    onclick="this.href='/labs/switchboard-timeline?date='+encodeURIComponent(document.getElementById('msw-date')?.value||'')"
                    title="Open Full-Day 5m Stacked Timeline (09:15 – 15:25)"
                    class="inline-flex items-center gap-1 px-1.5 h-6 rounded bg-cyan-500/15 border border-cyan-400/50 text-cyan-200 hover:bg-cyan-500/25 hover:text-white text-[9px] font-black whitespace-nowrap">
                    📊 Full Day
                </a>
                <button type="button" id="msw-collapse-btn" onclick="window.MarketSwitchboard?.toggleCollapse()"
                    title="Collapse / Expand body"
                    class="inline-flex items-center justify-center w-6 h-6 rounded bg-slate-800 border border-slate-600 text-slate-200 hover:text-white hover:border-cyan-400 cursor-pointer text-[10px]">▾</button>
                <button type="button" id="msw-expand-btn" onclick="window.MarketSwitchboard?.toggleExpand()"
                    title="Expand / Restore size"
                    class="inline-flex items-center justify-center w-6 h-6 rounded bg-slate-800 border border-slate-600 text-slate-200 hover:text-white hover:border-cyan-400 cursor-pointer text-[10px]">⤢</button>
                <button type="button" id="msw-refresh-btn" onclick="window.MarketSwitchboard?.refresh()"
                    title="Refresh Switchboard"
                    class="inline-flex items-center justify-center w-6 h-6 rounded bg-slate-800 border border-slate-600 text-slate-200 hover:text-white hover:border-cyan-400 cursor-pointer text-[11px] font-bold">
                    <span id="msw-refresh-icon" class="inline-block">↻</span>
                </button>
                <button type="button" onclick="window.MarketSwitchboard?.closeDrawer()"
                    title="Close"
                    class="inline-flex items-center justify-center w-6 h-6 rounded bg-slate-800 border border-slate-600 text-slate-300 hover:text-white cursor-pointer text-[11px] font-bold">✕</button>
            </div>
        </div>

        {{-- Always-Visible Headline Alignment Strip (stays visible even when collapsed!) --}}
        <div class="px-3 py-1.5 border-b border-slate-800 bg-[#07101c] space-y-1 shrink-0">
            <div class="flex items-center gap-2">
                <span id="msw-bear-stat" class="text-[9px] font-bold text-rose-300 whitespace-nowrap tabular-nums">BEAR 0</span>
                <div class="relative flex-1 h-2 rounded-full bg-slate-900 border border-slate-800 overflow-hidden">
                    <div class="absolute left-1/2 top-0 bottom-0 w-px bg-slate-500/80 z-10"></div>
                    <div id="msw-fill-bear" class="absolute right-1/2 top-0 bottom-0 bg-gradient-to-l from-rose-500 to-rose-400 transition-all duration-300" style="width:0%"></div>
                    <div id="msw-fill-bull" class="absolute left-1/2 top-0 bottom-0 bg-gradient-to-r from-emerald-500 to-emerald-400 transition-all duration-300" style="width:0%"></div>
                </div>
                <span id="msw-bull-stat" class="text-[9px] font-bold text-emerald-300 whitespace-nowrap tabular-nums">BULL 0</span>
                <span id="msw-asof-meta" class="text-[8.5px] text-slate-400 whitespace-nowrap">—</span>
            </div>
            <div id="msw-narrative" class="text-[9.5px] text-slate-300 leading-snug truncate" title="">Loading live stateful switches…</div>
        </div>

        {{-- Collapsible Body --}}
        <div id="msw-body" class="flex-1 flex flex-col min-h-0 overflow-hidden">
            {{-- Compact Embedded 5m Diverging Timeline Chart (Blue/Green/Yellow/Red ribbon + Alert Markers) --}}
            <div class="px-2.5 py-1.5 border-b border-slate-800 bg-[#060d18] shrink-0">
                <div class="flex items-center justify-between gap-2 mb-1">
                    <div class="flex items-center gap-2 text-[8.5px] text-slate-400">
                        <span class="font-black uppercase tracking-wider text-slate-300">5m Flow &amp; Alerts</span>
                        <span class="inline-flex items-center gap-1"><span class="w-1.5 h-1.5 rounded-full bg-sky-400 inline-block"></span>Obs</span>
                        <span class="inline-flex items-center gap-1"><span class="w-1.5 h-1.5 rounded-full bg-emerald-400 inline-block"></span>Bull</span>
                        <span class="inline-flex items-center gap-1"><span class="w-1.5 h-1.5 rounded-full bg-amber-400 inline-block"></span>Chop</span>
                        <span class="inline-flex items-center gap-1"><span class="w-1.5 h-1.5 rounded-full bg-rose-400 inline-block"></span>Bear</span>
                        <span id="msw-mini-tl-meta" class="text-slate-500">—</span>
                    </div>
                    <button type="button" id="msw-mini-tl-toggle" onclick="window.MarketSwitchboard?.toggleMiniTimeline()"
                        class="text-[8.5px] text-cyan-300 hover:text-cyan-200 cursor-pointer whitespace-nowrap">Chart ▾</button>
                </div>
                <div id="msw-mini-tl-wrap">
                    <div id="msw-mini-tl-bars" class="relative h-[110px] flex items-center gap-[2px] border-y border-slate-800/80 px-0.5 overflow-x-auto msw-slim-scroll">
                        <div class="w-full text-center text-[9px] text-slate-500">Loading 5m timeline…</div>
                    </div>
                    <div id="msw-mini-tl-ribbon" class="mt-1 flex items-center gap-[2px] px-0.5 h-2"></div>
                    <div id="msw-mini-tl-alert-hint" class="hidden mt-1 rounded border px-2 py-1 text-[8.5px] flex items-center justify-between gap-2"></div>
                </div>
            </div>

            {{-- 3-Column Monitored Switches Overview Matrix (hover any tile for exact triggering values) --}}
            <div class="px-2.5 py-2 border-b border-slate-800 bg-[#070f1b] shrink-0">
                <div class="flex items-center justify-between mb-1">
                    <span class="text-[8.5px] font-black uppercase tracking-wider text-slate-400">Monitored Switches (hover for values · click to filter)</span>
                    <button type="button" id="msw-clear-cat-btn" onclick="window.MarketSwitchboard?.setCategoryFilter('ALL')"
                        class="hidden text-[8.5px] text-cyan-300 hover:text-cyan-200 underline cursor-pointer">Clear filter</button>
                </div>
                <div id="msw-matrix-grid" class="grid grid-cols-2 sm:grid-cols-5 gap-1"></div>
            </div>

            {{-- Tabs & Controls (single line) --}}
            <div class="px-2.5 py-1.5 border-b border-slate-800 bg-[#08121f] flex flex-nowrap items-center justify-between gap-2 overflow-x-auto shrink-0 msw-slim-scroll">
                <div class="flex items-center gap-1 text-[9px] shrink-0 whitespace-nowrap">
                    <button type="button" data-tab="active" onclick="window.MarketSwitchboard?.setTab('active')"
                        class="msw-tab px-2 py-0.5 rounded font-black border cursor-pointer bg-cyan-600 border-cyan-400/60 text-white whitespace-nowrap">ACTIVE <span id="msw-cnt-active">0</span></button>
                    <button type="button" data-tab="stacked" onclick="window.MarketSwitchboard?.setTab('stacked')"
                        class="msw-tab px-2 py-0.5 rounded font-black border cursor-pointer bg-slate-900 border-slate-700 text-slate-400 hover:text-white whitespace-nowrap">STACKED <span id="msw-cnt-stacked">0</span></button>
                    <button type="button" data-tab="exited" onclick="window.MarketSwitchboard?.setTab('exited')"
                        class="msw-tab px-2 py-0.5 rounded font-black border cursor-pointer bg-slate-900 border-slate-700 text-slate-400 hover:text-white whitespace-nowrap">EXITED <span id="msw-cnt-exited">0</span></button>
                    <button type="button" data-tab="events" onclick="window.MarketSwitchboard?.setTab('events')"
                        class="msw-tab px-2 py-0.5 rounded font-black border cursor-pointer bg-slate-900 border-slate-700 text-slate-400 hover:text-white whitespace-nowrap">LOG <span id="msw-cnt-events">0</span></button>
                </div>
                <div class="flex items-center gap-1 text-[9px] shrink-0 whitespace-nowrap">
                    <button type="button" id="msw-sync-btn" onclick="window.MarketSwitchboard?.toggleSync()"
                        title="Automatically follow V2 master replay/backtest time & date"
                        class="px-1.5 py-0.5 rounded border text-[8.5px] font-black cursor-pointer bg-emerald-500/20 border-emerald-400/60 text-emerald-200 whitespace-nowrap">
                        Sync V2
                    </button>
                    <input type="date" id="msw-date" onchange="window.MarketSwitchboard?.onManualDate()"
                        class="rounded bg-slate-950 border border-slate-700 px-1 py-0.5 text-[9px] text-slate-100 focus:outline-none focus:border-cyan-400" />
                    <input type="time" id="msw-asof" onchange="window.MarketSwitchboard?.onManualAsOf()" title="Replay cutoff (HH:MM) — auto-updates when Sync V2 is ON"
                        class="rounded bg-slate-950 border border-slate-700 px-1 py-0.5 text-[9px] text-slate-100 focus:outline-none focus:border-cyan-400" />
                    <input type="number" id="msw-tol" value="15" min="5" max="50" step="5" onchange="window.MarketSwitchboard?.refresh()" title="Zone merge tolerance (±pts)"
                        class="w-10 text-center rounded bg-slate-950 border border-slate-700 px-1 py-0.5 text-[9px] text-cyan-200 focus:outline-none focus:border-cyan-400" />
                </div>
            </div>

            {{-- Queue / Log Content --}}
            <div id="msw-list" class="flex-1 overflow-y-auto p-2.5 space-y-1.5 msw-slim-scroll">
                <div class="text-center text-[11px] text-slate-400 py-8">Open drawer to load switches…</div>
            </div>
        </div>
    </aside>
</div>

<style>
    .msw-slim-scroll::-webkit-scrollbar { width: 6px; }
    .msw-slim-scroll::-webkit-scrollbar-track { background: #060c15; }
    .msw-slim-scroll::-webkit-scrollbar-thumb { background: #26354a; border-radius: 9999px; }
    .msw-slim-scroll::-webkit-scrollbar-thumb:hover { background: #3b5272; }
</style>

<script>
(() => {
    if (window.MarketSwitchboard) return;

    const getPageDate = () => {
        const el = document.getElementById('date-select') || document.querySelector('input[type="date"]');
        if (el && el.value) return String(el.value).trim();
        return new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Kolkata' });
    };
    const esc = (s) => String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');

    const MONITORED_CATEGORIES = [
        { key: 'ABSORPTION',      label: 'Absorption' },
        { key: 'EXHAUSTION',      label: 'Exhaustion' },
        { key: 'POC_TANK',        label: 'POC Tank' },
        { key: 'VWAP',            label: 'VWAP' },
        { key: 'OI_SKEW',         label: 'OI Diff Skew' },
        { key: 'DELTA_TOP10',     label: 'Top-10 Delta' },
        { key: 'STOCK_WEIGHT_80', label: (window.MTF_CONFIG && window.MTF_CONFIG.symbol === 'BANKNIFTY' ? 'BN Banks ≥80%' : 'Nifty50 ≥80%') },
        { key: 'OPT_FLOW_70',     label: 'Opt Flow >70' },
        { key: 'EXPANSION',       label: 'Vol Expansion' },
        { key: 'DUAL_SURGE',      label: 'Dual Surge' },
    ];

    let activeTab = 'active';
    let categoryFilter = 'ALL';
    let syncWithV2 = localStorage.getItem('msw_sync_v2') !== '0';
    let miniTlHidden = localStorage.getItem('msw_mini_tl_hidden') === '1';
    let miniTimeline = [];
    let miniAlertsByTime = {};
    let lastTlDate = '';
    let lastSyncedSignature = '';
    let syncTimer = null;
    let debounceRefreshTimer = null;
    let lastData = null;
    let collapsed = localStorage.getItem('msw_collapsed') === '1';
    let expanded = false;
    let prevGeom = null;
    let autoTimer = null;

    function getV2ReplayTime() {
        const sel = document.getElementById('master-time-select');
        if (sel && sel.selectedIndex >= 0) {
            const opt = sel.options[sel.selectedIndex];
            const txt = String(opt?.textContent || opt?.value || '').trim();
            const m = txt.match(/(\d{2}:\d{2})/);
            if (m) return m[1];
        }
        return null;
    }

    function syncFromV2(force = false) {
        if (!syncWithV2 && !force) return;
        const dt = getPageDate();
        const hm = getV2ReplayTime();
        const sig = `${dt}|${hm || ''}`;
        if (!force && sig === lastSyncedSignature) return;
        lastSyncedSignature = sig;

        const dateEl = document.getElementById('msw-date');
        const asOfEl = document.getElementById('msw-asof');
        if (dateEl && dt) dateEl.value = dt;
        if (asOfEl) asOfEl.value = hm || '';

        if (debounceRefreshTimer) clearTimeout(debounceRefreshTimer);
        debounceRefreshTimer = setTimeout(refresh, 180);
    }

    function syncButtonUi() {
        const btn = document.getElementById('msw-sync-btn');
        if (!btn) return;
        btn.className = syncWithV2
            ? 'px-1.5 py-0.5 rounded border text-[8.5px] font-black cursor-pointer bg-emerald-500/20 border-emerald-400/60 text-emerald-200'
            : 'px-1.5 py-0.5 rounded border text-[8.5px] font-bold cursor-pointer bg-slate-900 border-slate-700 text-slate-400 hover:text-white';
        btn.textContent = syncWithV2 ? 'Sync V2 ●' : 'Sync V2';
    }

    function buildTooltip(s) {
        if (!s) return 'Not triggered yet up to selected time.';
        const lines = [];
        lines.push(`${s.label || s.category} [${s.direction} · ${s.status}]`);
        lines.push(`Time: ${s.activated_at || '—'}${s.last_reinforced_at && s.last_reinforced_at !== s.activated_at ? ` (last +${s.last_reinforced_at})` : ''}${s.deactivated_at ? ` → EXITED ${s.deactivated_at}` : ''}`);
        if (s.zone_low !== null && s.zone_high !== null) {
            lines.push(`Zone: ${Number(s.zone_low).toFixed(2)} – ${Number(s.zone_high).toFixed(2)} | Strength: ${s.strength_score}`);
        }
        if (s.stack_count > 1) lines.push(`Stack Count: ×${s.stack_count}`);
        if (s.peak_volume > 0) lines.push(`Peak Vol: ${Number(s.peak_volume).toLocaleString()} | Top-3 Sum: ${Number(s.top3_volume_sum || 0).toLocaleString()}`);
        if (s.retrace_pct > 0 || (s.meta_json?.max_retrace_pct > 0)) {
            lines.push(`Retrace: ${Number(s.retrace_pct || 0).toFixed(1)}% live | ${Number(s.meta_json?.max_retrace_pct || s.retrace_pct || 0).toFixed(1)}% deepest test`);
        }
        if (s.meta_json?.dwell_bars > 1) {
            lines.push(`Zone Dwell: ${s.meta_json.dwell_bars} bars (distinct visits: ${s.stack_count})`);
        }
        if (s.meta_json?.age_min !== undefined && s.meta_json?.age_min !== null) {
            const am = Number(s.meta_json.age_min);
            const ageStr = am >= 60 ? `${Math.floor(am / 60)}h ${am % 60}m` : `${am}m`;
            lines.push(`Age: ${ageStr} | Live Wt: ${s.meta_json.live_weight_pct ?? 100}%`);
        }
        if (s.meta_json?.peak_favor_pts !== undefined && s.meta_json.peak_favor_pts > 0) {
            lines.push(`Reward: ${s.meta_json.favor_pts >= 0 ? '+' : ''}${Number(s.meta_json.favor_pts || 0).toFixed(1)}p now | Peak +${Number(s.meta_json.peak_favor_pts).toFixed(1)}p (${s.meta_json.reward_state || ''})`);
        }
        const m = s.meta_json || {};
        const extra = [];
        if (m.vwap !== undefined) extra.push(`VWAP=${m.vwap}`);
        if (m.spot !== undefined) extra.push(`Spot=${m.spot}`);
        if (m.delta !== undefined) extra.push(`Delta=${m.delta}`);
        if (m.oisq_total_pct !== undefined) extra.push(`OI Net=${m.oisq_total_pct}%`);
        if (m.net_diff_l !== undefined && m.net_diff_l !== null) extra.push(`PE-CE=${m.net_diff_l}L`);
        if (m.oisq_diff_pct !== undefined && m.oisq_diff_pct !== null) extra.push(`5mΔ=${m.oisq_diff_pct}%`);
        if (m.stk_up_wt !== undefined) extra.push(`Stk UP=${m.stk_up_wt}% DN=${m.stk_down_wt}%`);
        if (m.opt_up_wt !== undefined) extra.push(`Opt UP=${m.opt_up_wt}% DN=${m.opt_down_wt}%`);
        if (m.rank !== undefined) extra.push(`Delta Rank=#${m.rank}`);
        if (m.body !== undefined) extra.push(`Body=${m.body}p`);
        if (extra.length) lines.push(`Values: ${extra.join(' | ')}`);
        if (s.exit_reason) lines.push(`Exit Reason: ${s.exit_reason}`);
        if (s.source_hint) lines.push(`Source: ${s.source_hint}`);
        return lines.join('\n');
    }

    function renderMatrix(d) {
        const grid = document.getElementById('msw-matrix-grid');
        if (!grid) return;

        const clearBtn = document.getElementById('msw-clear-cat-btn');
        if (clearBtn) clearBtn.classList.toggle('hidden', categoryFilter === 'ALL');

        // Pick best active item (highest strength) or most recent exited item per category
        const bestByCat = {};
        const countsByCat = {};
        (d.active || []).forEach((s) => {
            countsByCat[s.category] = (countsByCat[s.category] || 0) + 1;
            if (!bestByCat[s.category] || s.strength_score > bestByCat[s.category].strength_score) {
                bestByCat[s.category] = s;
            }
        });
        const lastExitedByCat = {};
        (d.exited || []).forEach((s) => {
            if (!lastExitedByCat[s.category]) lastExitedByCat[s.category] = s;
        });

        grid.innerHTML = MONITORED_CATEGORIES.map((cat) => {
            const act = bestByCat[cat.key];
            const ext = lastExitedByCat[cat.key];
            const item = act || ext || null;
            const isSelected = categoryFilter === cat.key;
            const tip = buildTooltip(item);

            let cls = 'border-slate-800 bg-[#050a12] text-slate-500';
            let statusTxt = 'OFF';
            let timeTxt = '—';
            let dirArrow = '';

            if (act) {
                const isBull = act.direction === 'BULL';
                const isZoned = ['ABSORPTION', 'EXHAUSTION', 'POC_TANK'].includes(act.category);
                const retr = Number(act.retrace_pct || 0);
                const holdP = Math.max(0, Math.min(100, Math.round(100 - retr)));
                if (isZoned && retr >= 75) {
                    cls = 'border-orange-500/60 border-dashed bg-[#18100a] text-orange-200/85 opacity-70';
                } else if (isZoned && retr >= 50) {
                    cls = isBull
                        ? 'border-amber-400/60 bg-[#12160c] text-emerald-200/85 opacity-85'
                        : 'border-amber-400/60 bg-[#19110d] text-rose-200/85 opacity-85';
                } else {
                    cls = isBull
                        ? 'border-emerald-500/55 bg-[#071912] text-emerald-200'
                        : 'border-rose-500/55 bg-[#1a0a0f] text-rose-200';
                }
                dirArrow = isBull ? '▲' : '▼';
                const cnt = countsByCat[cat.key] || 1;
                statusTxt = isZoned && retr >= 75
                    ? `WEAK ${holdP}%`
                    : (isZoned && retr >= 50
                        ? `TST ${holdP}%`
                        : (act.status === 'STACKED' ? `×${act.stack_count}` : (cnt > 1 ? `ON(${cnt})` : 'ON')));
                timeTxt = act.activated_at || '—';
            } else if (ext) {
                cls = 'border-slate-700/80 bg-[#0c111a] text-slate-400';
                dirArrow = ext.direction === 'BULL' ? '▲' : '▼';
                statusTxt = 'OFF';
                timeTxt = `${ext.activated_at || ''}→${ext.deactivated_at || ''}`;
            }

            if (isSelected) {
                cls += ' ring-1 ring-cyan-400 border-cyan-400';
            }

            return `
            <button type="button"
                onclick="window.MarketSwitchboard?.setCategoryFilter('${esc(cat.key)}', ${act ? 'false' : (ext ? 'true' : 'false')})"
                title="${esc(tip)}"
                class="rounded border px-1 py-0.5 text-left cursor-pointer transition hover:border-cyan-400/70 min-w-0 ${cls}">
                <div class="flex items-center justify-between gap-0.5 leading-none">
                    <span class="text-[8px] font-bold truncate">${dirArrow ? `${dirArrow}` : ''}${esc(cat.label)}</span>
                    <span class="text-[7px] font-black shrink-0">${esc(statusTxt)}</span>
                </div>
                <div class="mt-0.5 text-[7px] opacity-75 tabular-nums truncate">${esc(timeTxt)}</div>
            </button>`;
        }).join('');
    }

    function clampPos(drawer, left, top) {
        const w = drawer.offsetWidth || 560;
        const h = drawer.offsetHeight || 420;
        const maxLeft = Math.max(8, window.innerWidth - Math.min(w, window.innerWidth - 16) - 8);
        const maxTop = Math.max(8, window.innerHeight - Math.min(h, window.innerHeight - 16) - 8);
        return {
            left: Math.max(8, Math.min(maxLeft, left)),
            top: Math.max(8, Math.min(maxTop, top)),
        };
    }

    let isDocked = false;

    function applyDockedStyles(drawer) {
        if (!drawer) return;
        drawer.classList.remove('fixed', 'z-[9994]', 'hidden');
        drawer.classList.add('relative', 'w-full');
        drawer.style.top = '';
        drawer.style.left = '';
        drawer.style.width = '100%';
        drawer.style.height = 'auto';
        drawer.style.minWidth = '0';
        drawer.style.minHeight = '0';
        drawer.style.maxWidth = '100%';
        drawer.style.maxHeight = 'none';
        drawer.style.resize = 'none';
        drawer.style.translate = 'none';
        drawer.style.transform = 'none';
        const body = document.getElementById('msw-body');
        if (body) {
            body.classList.add('max-h-[800px]', 'overflow-y-auto', 'msw-slim-scroll');
        }
        const handle = document.getElementById('msw-drag-handle');
        if (handle) handle.classList.remove('cursor-move');
        const closeBtn = drawer.querySelector('button[onclick*="closeDrawer"]');
        if (closeBtn) closeBtn.classList.add('hidden');
    }

    function dockIntoCol3() {
        const dock = document.getElementById('msw-col3-dock');
        const drawer = document.getElementById('msw-drawer');
        const launcher = document.getElementById('msw-launcher');
        if (!dock || !drawer) return false;
        isDocked = true;
        collapsed = false;
        if (drawer.parentElement !== dock) dock.appendChild(drawer);
        if (launcher) launcher.classList.add('hidden');
        applyDockedStyles(drawer);
        syncButtonUi();
        syncCollapseUi();
        syncFromV2(true);
        if (!syncTimer) {
            syncTimer = setInterval(() => {
                if (!document.getElementById('msw-drawer')?.classList.contains('hidden')) {
                    syncFromV2(false);
                }
            }, 450);
        }
        if (!autoTimer) {
            autoTimer = setInterval(() => {
                if (!document.getElementById('msw-drawer')?.classList.contains('hidden') && !syncWithV2) refresh();
            }, 60000);
        }
        return true;
    }

    function applyGeom() {
        if (isDocked && !expanded) return;
        const drawer = document.getElementById('msw-drawer');
        if (!drawer) return;
        drawer.style.translate = 'none';
        drawer.style.transform = 'none';
        try {
            const saved = JSON.parse(localStorage.getItem('msw_geom') || 'null');
            if (saved && typeof saved.left === 'number' && typeof saved.top === 'number') {
                if (saved.width) drawer.style.width = `${Math.max(440, Math.min(window.innerWidth - 16, saved.width))}px`;
                if (saved.height && !collapsed) drawer.style.height = `${Math.max(220, Math.min(window.innerHeight - 24, saved.height))}px`;
                const pos = clampPos(drawer, saved.left, saved.top);
                drawer.style.left = `${pos.left}px`;
                drawer.style.top = `${pos.top}px`;
                return;
            }
        } catch (_) {}
        const pos = clampPos(drawer, 24, Math.round(window.innerHeight * 0.1));
        drawer.style.left = `${pos.left}px`;
        drawer.style.top = `${pos.top}px`;
    }

    function saveGeom() {
        const drawer = document.getElementById('msw-drawer');
        if (!drawer || expanded || isDocked) return;
        const r = drawer.getBoundingClientRect();
        try {
            localStorage.setItem('msw_geom', JSON.stringify({
                left: Math.round(r.left),
                top: Math.round(r.top),
                width: Math.round(r.width),
                height: collapsed ? (prevGeom?.height || Math.round(window.innerHeight * 0.68)) : Math.round(r.height),
            }));
        } catch (_) {}
    }

    function syncCollapseUi() {
        const drawer = document.getElementById('msw-drawer');
        const body = document.getElementById('msw-body');
        const btn = document.getElementById('msw-collapse-btn');
        if (body) body.classList.toggle('hidden', collapsed);
        if (btn) btn.textContent = collapsed ? '▸' : '▾';
        if (drawer && !isDocked) {
            if (collapsed) {
                if (!prevGeom) prevGeom = { height: drawer.style.height || '68vh' };
                drawer.style.minHeight = '92px';
                drawer.style.height = 'auto';
                drawer.style.resize = 'horizontal';
            } else {
                drawer.style.minHeight = '220px';
                drawer.style.height = prevGeom?.height || '68vh';
                drawer.style.resize = 'both';
            }
        }
    }

    function syncTabStyles() {
        document.querySelectorAll('.msw-tab').forEach((btn) => {
            const on = btn.dataset.tab === activeTab;
            btn.className = on
                ? 'msw-tab px-2 py-0.5 rounded font-black border cursor-pointer bg-cyan-600 border-cyan-400/60 text-white'
                : 'msw-tab px-2 py-0.5 rounded font-black border cursor-pointer bg-slate-900 border-slate-700 text-slate-400 hover:text-white';
        });
    }

    function renderSwitchRow(s, isExited = false) {
        const isBull = s.direction === 'BULL';
        const isBear = s.direction === 'BEAR';
        const isZoned = ['ABSORPTION', 'EXHAUSTION', 'POC_TANK'].includes(s.category);
        const retr = Number(s.retrace_pct || 0);
        const holdPct = Math.max(0, Math.min(100, Math.round(100 - retr)));
        const isStacked = s.status === 'STACKED';
        const isWeak75 = !isExited && isZoned && (s.status === 'WEAKENING' || retr >= 75);
        const isTested50 = !isExited && isZoned && !isWeak75 && retr >= 50;

        const borderCls = isExited
            ? 'border-slate-700/70 bg-[#0b1019] opacity-65'
            : (isWeak75
                ? 'border-orange-500/55 border-dashed bg-[#170f09] opacity-65'
                : (isTested50
                    ? (isBull
                        ? 'border-amber-400/55 bg-[#10140b] opacity-85'
                        : 'border-amber-400/55 bg-[#19100b] opacity-85')
                    : (isBull
                        ? 'border-emerald-500/50 bg-[#061510]'
                        : (isBear ? 'border-rose-500/50 bg-[#17090d]' : 'border-slate-700 bg-[#0c1421]'))));
        const dirBadge = isBull
            ? `<span class="px-1 py-0.5 rounded border text-[7.5px] font-black ${isWeak75 ? 'bg-orange-500/15 border-orange-400/50 text-orange-200' : (isTested50 ? 'bg-amber-500/15 border-amber-400/50 text-amber-200' : 'bg-emerald-500/20 border-emerald-400/50 text-emerald-300')}">▲ BULL</span>`
            : `<span class="px-1 py-0.5 rounded border text-[7.5px] font-black ${isWeak75 ? 'bg-orange-500/15 border-orange-400/50 text-orange-200' : (isTested50 ? 'bg-amber-500/15 border-amber-400/50 text-amber-200' : 'bg-rose-500/20 border-rose-400/50 text-rose-300')}">▼ BEAR</span>`;
        const statusChip = isExited
            ? `<span class="px-1 py-0.5 rounded bg-slate-800 border border-slate-600 text-slate-300 text-[7.5px] font-bold">EXITED</span>`
            : (isWeak75
                ? `<span class="px-1 py-0.5 rounded bg-orange-500/25 border border-orange-400/60 text-orange-200 text-[7.5px] font-black">WEAK ${retr.toFixed(0)}%</span>`
                : (isTested50
                    ? `<span class="px-1 py-0.5 rounded bg-amber-500/20 border border-amber-400/60 text-amber-200 text-[7.5px] font-black">TESTED ${retr.toFixed(0)}%</span>`
                    : (isStacked
                        ? `<span class="px-1 py-0.5 rounded bg-amber-500/20 border border-amber-400/60 text-amber-200 text-[7.5px] font-black">STACK ×${s.stack_count}</span>`
                        : `<span class="px-1 py-0.5 rounded bg-cyan-500/15 border border-cyan-400/40 text-cyan-200 text-[7.5px] font-bold">ON</span>`)));

        const timeText = isExited
            ? `${esc(s.activated_at)} → ${esc(s.deactivated_at || '—')}`
            : `Since ${esc(s.activated_at)}${s.last_reinforced_at && s.last_reinforced_at !== s.activated_at ? ` · +${esc(s.last_reinforced_at)}` : ''}`;

        const zoneText = s.zone_low !== null && s.zone_high !== null
            ? (s.zone_low === s.zone_high ? `${Number(s.zone_low).toFixed(1)}` : `${Number(s.zone_low).toFixed(1)}–${Number(s.zone_high).toFixed(1)}`)
            : '';

        const isPower = s.category === 'STOCK_WEIGHT_80' || s.category === 'OPT_FLOW_70';
        const hits = Array.isArray(s.meta_json?.hits) ? s.meta_json.hits : [];
        const hitsHtml = (hits.length > 1)
            ? `<div class="mt-1 flex flex-wrap gap-1">${hits.map((h) => {
                const stateTag = isExited ? 'BRK' : (isWeak75 ? 'WEAK' : (isTested50 ? 'TST' : 'HLD'));
                const chipCls = isExited
                    ? 'bg-slate-800/80 border-slate-700 text-slate-400'
                    : (isWeak75
                        ? 'bg-orange-500/15 border-orange-400/45 text-orange-200/90'
                        : (isTested50
                            ? 'bg-amber-500/15 border-amber-400/45 text-amber-200/90'
                            : (isBull ? 'bg-emerald-500/10 border-emerald-500/35 text-emerald-200' : 'bg-rose-500/10 border-rose-500/35 text-rose-200')));
                return `<span title="${esc(`${h.t} · ${h.px} · ${h.src} · ${h.lbl || ''}`)}" class="px-1 py-0 rounded border text-[7.5px] font-bold tabular-nums ${chipCls}">${esc(h.t)} ${stateTag}</span>`;
            }).join('')}</div>`
            : '';

        const barColor = isWeak75 ? 'bg-orange-400' : (isTested50 ? 'bg-amber-400' : (isBull ? 'bg-emerald-400' : 'bg-rose-400'));
        const holdHtml = isExited
            ? `<span class="text-rose-300 whitespace-nowrap shrink-0">${esc(s.exit_reason || 'DEACTIVATED')}</span>`
            : (isZoned
                ? `<span class="inline-flex items-center gap-1 whitespace-nowrap shrink-0">
                        <span class="w-12 h-1.5 rounded-full bg-slate-900 border border-slate-700/80 overflow-hidden inline-block shrink-0">
                            <span class="block h-full ${barColor}" style="width:${holdPct}%"></span>
                        </span>
                        <span class="${isWeak75 ? 'text-orange-300 font-bold' : (isTested50 ? 'text-amber-300 font-bold' : 'text-slate-300')}">Hold ${holdPct}%</span>
                   </span>`
                : '');

        const m = s.meta_json || {};
        const ageMin = (m.age_min !== undefined && m.age_min !== null) ? Number(m.age_min) : null;
        const ageLabel = ageMin === null ? '' : (ageMin >= 60 ? `${Math.floor(ageMin / 60)}h${ageMin % 60 ? `${ageMin % 60}m` : ''}` : `${ageMin}m`);
        const liveWtPct = m.live_weight_pct !== undefined ? Number(m.live_weight_pct) : 100;
        const peakFav = Number(m.peak_favor_pts || 0);
        const rewardState = String(m.reward_state || '');
        const rewardBadge = (!isExited && rewardState === 'EXTENDED')
            ? `<span title="Major move already delivered (keeps S/R memory, decayed live entry weight to ${liveWtPct}%)" class="px-1 py-0.5 rounded bg-sky-500/20 border border-sky-400/60 text-sky-200 text-[7.5px] font-black tabular-nums">🏆 +${peakFav.toFixed(0)}p</span>`
            : ((!isExited && rewardState === 'PROVEN')
                ? `<span title="Proven zone (reward delivered, live entry weight ${liveWtPct}%)" class="px-1 py-0.5 rounded bg-teal-500/20 border border-teal-400/60 text-teal-200 text-[7.5px] font-black tabular-nums">✓ +${peakFav.toFixed(0)}p</span>`
                : '');
        const ageChip = (!isExited && ageLabel)
            ? `<span title="Time since last reinforcement · live score weight ${liveWtPct}%" class="text-[7.5px] tabular-nums ${liveWtPct <= 50 ? 'text-amber-300/80' : 'text-slate-400'}">${ageLabel}${liveWtPct < 100 ? ` · ${liveWtPct}%` : ''}</span>`
            : '';

        return `
        <div class="rounded-lg border px-2.5 py-1.5 ${borderCls} ${isPower ? 'ring-1 ring-amber-400/40' : ''}">
            <div class="flex items-center justify-between gap-1.5 min-w-0">
                <div class="flex items-center gap-1 flex-nowrap min-w-0 overflow-hidden">
                    <span class="px-1 py-0.5 rounded bg-slate-800 border border-slate-600 text-[7.5px] font-black text-sky-200 whitespace-nowrap shrink-0">${esc(s.category)}</span>
                    ${dirBadge}
                    ${statusChip}
                </div>
                <span class="text-[8px] text-slate-400 whitespace-nowrap tabular-nums shrink-0">${timeText}</span>
            </div>
            <div class="mt-0.5 flex items-center justify-between gap-1.5 min-w-0">
                <div class="text-[10.5px] font-black text-white truncate min-w-0">${esc(s.label)}</div>
                <div class="flex items-center gap-1 shrink-0 whitespace-nowrap">
                    ${rewardBadge}
                    ${ageChip}
                    <span class="text-[9px] font-black tabular-nums ${isWeak75 ? 'text-orange-300' : (isTested50 ? 'text-amber-300' : (isBull ? 'text-emerald-300' : 'text-rose-300'))}">${s.strength_score}</span>
                </div>
            </div>
            ${hitsHtml}
            <div class="mt-0.5 flex items-center justify-between gap-2 text-[8px] text-slate-400 min-w-0">
                <span class="truncate min-w-0">${zoneText ? `Zone ${zoneText}` : ''}${s.source_hint ? ` · ${esc(s.source_hint)}` : ''}</span>
                ${holdHtml}
            </div>
        </div>`;
    }

    function renderEventRow(e) {
        const cls = {
            ACTIVATED: 'text-emerald-300 border-emerald-500/40 bg-emerald-950/20',
            REINFORCED: 'text-amber-200 border-amber-500/40 bg-amber-950/20',
            FLIPPED: 'text-cyan-200 border-cyan-500/40 bg-cyan-950/20',
            WEAKENING: 'text-orange-300 border-orange-500/40 bg-orange-950/20',
            DEACTIVATED: 'text-rose-300 border-rose-500/40 bg-rose-950/20',
        }[e.event_type] || 'text-slate-300 border-slate-700 bg-slate-900/40';
        return `
        <div class="rounded border px-2 py-1 flex items-center justify-between gap-2 text-[9px] ${cls}">
            <div class="min-w-0 truncate">
                <span class="font-black">${esc(e.event_time)}</span>
                <span class="mx-1 opacity-70">·</span>
                <span class="font-bold">${esc(e.event_type)}</span>
                <span class="mx-1 opacity-70">·</span>
                <span class="text-white">${esc(e.category)} ${esc(e.direction)}</span>
                ${e.reason ? `<span class="text-slate-400 ml-1">— ${esc(e.reason)}</span>` : ''}
            </div>
            ${e.price !== null ? `<span class="text-slate-300 tabular-nums shrink-0">${Number(e.price).toFixed(1)}</span>` : ''}
        </div>`;
    }

    function render() {
        if (!lastData) return;
        const d = lastData;
        const score = Number(d.net_score || 0);
        const half = Math.min(50, Math.abs(score) / 2);

        const styles = {
            BULL_ALIGNED: 'bg-emerald-500/25 border-emerald-400 text-emerald-200',
            LEAN_BULL: 'bg-emerald-500/15 border-emerald-500/50 text-emerald-300',
            BEAR_ALIGNED: 'bg-rose-500/25 border-rose-400 text-rose-200',
            LEAN_BEAR: 'bg-rose-500/15 border-rose-500/50 text-rose-300',
            OBSERVING: 'bg-sky-500/20 border-sky-400/60 text-sky-200',
            CHOP_TRANSITION: 'bg-amber-500/20 border-amber-400/60 text-amber-200',
            NO_DATA: 'bg-slate-800 border-slate-600 text-slate-300',
        };

        const alignEl = document.getElementById('msw-align-badge');
        if (alignEl) {
            alignEl.textContent = d.alignment_label || 'NO DATA';
            alignEl.className = `px-1.5 py-0.5 rounded border text-[9px] font-black whitespace-nowrap ${styles[d.alignment] || styles.NO_DATA}`;
        }
        const scoreEl = document.getElementById('msw-net-score');
        if (scoreEl) {
            scoreEl.textContent = score > 0 ? `+${score}` : String(score);
            scoreEl.className = `text-xs font-black tabular-nums ${score >= 20 ? 'text-emerald-300' : (score <= -20 ? 'text-rose-300' : 'text-slate-200')}`;
        }
        const fBear = document.getElementById('msw-fill-bear');
        const fBull = document.getElementById('msw-fill-bull');
        if (fBear) fBear.style.width = score < 0 ? `${half}%` : '0%';
        if (fBull) fBull.style.width = score > 0 ? `${half}%` : '0%';

        document.getElementById('msw-bear-stat').textContent = `BEAR ${d.bear_active || 0} (${Number(d.bear_score || 0).toFixed(0)})`;
        document.getElementById('msw-bull-stat').textContent = `BULL ${d.bull_active || 0} (${Number(d.bull_score || 0).toFixed(0)})`;
        document.getElementById('msw-asof-meta').textContent = d.as_of ? `@ ${d.as_of}${d.latest_spot ? ` · ${Number(d.latest_spot).toFixed(0)}` : ''}` : '—';

        const narEl = document.getElementById('msw-narrative');
        if (narEl) {
            narEl.textContent = d.narrative || '';
            narEl.title = d.narrative || '';
        }

        const c = d.counts || {};
        document.getElementById('msw-cnt-active').textContent = c.active ?? 0;
        document.getElementById('msw-cnt-stacked').textContent = c.stacked ?? 0;
        document.getElementById('msw-cnt-exited').textContent = c.exited ?? 0;
        document.getElementById('msw-cnt-events').textContent = c.events ?? 0;

        // Launcher pill capsule meter (based on the 10 monitored categories split: Bear red | Bull green)
        const bestDirByCat = {};
        (d.active || []).forEach((s) => {
            if (!bestDirByCat[s.category] || s.strength_score > bestDirByCat[s.category].strength_score) {
                bestDirByCat[s.category] = s;
            }
        });
        let monBear = 0;
        let monBull = 0;
        MONITORED_CATEGORIES.forEach((cat) => {
            const act = bestDirByCat[cat.key];
            if (!act) return;
            if (act.direction === 'BEAR') monBear++;
            else if (act.direction === 'BULL') monBull++;
        });
        const monTotal = monBear + monBull;
        const bearPct = monTotal > 0 ? Math.round((monBear / monTotal) * 100) : 0;
        const bullPct = monTotal > 0 ? 100 - bearPct : 0;

        const lDot = document.getElementById('msw-launcher-dot');
        const capBearBg = document.getElementById('msw-cap-bear-bg');
        const capBullBg = document.getElementById('msw-cap-bull-bg');
        const capBearTxt = document.getElementById('msw-cap-bear-txt');
        const capBullTxt = document.getElementById('msw-cap-bull-txt');
        const launcher = document.getElementById('msw-launcher');
        if (lDot) {
            lDot.className = `inline-block w-2 h-2 rounded-full shrink-0 ${score >= 20 ? 'bg-emerald-400' : (score <= -20 ? 'bg-rose-400' : 'bg-amber-400')}`;
        }
        if (capBearBg) capBearBg.style.width = `${bearPct}%`;
        if (capBullBg) capBullBg.style.width = `${bullPct}%`;
        if (capBearTxt) capBearTxt.textContent = String(monBear);
        if (capBullTxt) capBullTxt.textContent = String(monBull);
        if (launcher) {
            launcher.title = `Monitored Switches: ${monBear} BEAR / ${monBull} BULL (${c.active ?? 0} total active: ${d.bear_active ?? 0} Bear, ${d.bull_active ?? 0} Bull)`;
        }

        syncTabStyles();
        syncButtonUi();
        renderMatrix(d);
        const listEl = document.getElementById('msw-list');
        if (!listEl) return;

        const matchCat = (row) => categoryFilter === 'ALL' || row.category === categoryFilter;

        const renderSplitColumns = (rows, rowRenderer, emptyMsg) => {
            const bearRows = rows.filter((r) => r.direction === 'BEAR');
            const bullRows = rows.filter((r) => r.direction === 'BULL');
            const bearHtml = bearRows.length
                ? bearRows.map(rowRenderer).join('')
                : `<div class="text-center text-slate-500 text-[9.5px] py-6">${emptyMsg}</div>`;
            const bullHtml = bullRows.length
                ? bullRows.map(rowRenderer).join('')
                : `<div class="text-center text-slate-500 text-[9.5px] py-6">${emptyMsg}</div>`;

            return `
            <div class="grid grid-cols-1 md:grid-cols-2 gap-2.5 items-start">
                <section class="min-w-0 space-y-1.5">
                    <div class="sticky top-0 z-10 flex items-center justify-between px-2 py-1 rounded-md bg-rose-950/90 border border-rose-500/45 backdrop-blur">
                        <span class="text-[9.5px] font-black text-rose-200 tracking-wide">▼ SELLING / BEAR</span>
                        <span class="px-1.5 py-0.5 rounded-full bg-rose-500/25 border border-rose-400/60 text-rose-100 text-[8.5px] font-black tabular-nums">${bearRows.length}</span>
                    </div>
                    <div class="space-y-1.5">${bearHtml}</div>
                </section>
                <section class="min-w-0 space-y-1.5">
                    <div class="sticky top-0 z-10 flex items-center justify-between px-2 py-1 rounded-md bg-emerald-950/90 border border-emerald-500/45 backdrop-blur">
                        <span class="text-[9.5px] font-black text-emerald-200 tracking-wide">▲ BUYING / BULL</span>
                        <span class="px-1.5 py-0.5 rounded-full bg-emerald-500/25 border border-emerald-400/60 text-emerald-100 text-[8.5px] font-black tabular-nums">${bullRows.length}</span>
                    </div>
                    <div class="space-y-1.5">${bullHtml}</div>
                </section>
            </div>`;
        };

        if (activeTab === 'active') {
            const rows = (d.active || []).filter(matchCat);
            listEl.innerHTML = renderSplitColumns(rows, (s) => renderSwitchRow(s, false), 'No active switches');
        } else if (activeTab === 'stacked') {
            const rows = (d.stacked || []).filter(matchCat);
            listEl.innerHTML = renderSplitColumns(rows, (s) => renderSwitchRow(s, false), 'No stacked zones');
        } else if (activeTab === 'exited') {
            const rows = (d.exited || []).filter(matchCat);
            listEl.innerHTML = renderSplitColumns(rows, (s) => renderSwitchRow(s, true), 'No exited switches');
        } else {
            const rows = (d.events || []).filter(matchCat);
            listEl.innerHTML = renderSplitColumns(rows, renderEventRow, 'No events');
        }
    }

    async function refresh() {
        const icon = document.getElementById('msw-refresh-icon');
        if (icon) icon.classList.add('animate-spin');
        const dateEl = document.getElementById('msw-date');
        if (dateEl && !dateEl.value) dateEl.value = getPageDate();
        const mswSym = (window.MTF_CONFIG && window.MTF_CONFIG.symbol) ? String(window.MTF_CONFIG.symbol).toUpperCase() : 'NIFTY';
        const mswDefaultTol = (window.MTF_CONFIG && window.MTF_CONFIG.zoneTol) ? String(window.MTF_CONFIG.zoneTol) : (mswSym === 'BANKNIFTY' ? '35' : '15');
        const params = new URLSearchParams({
            date: dateEl?.value || getPageDate(),
            symbol: mswSym,
            zone_tol: document.getElementById('msw-tol')?.value || mswDefaultTol,
        });
        const asOfVal = document.getElementById('msw-asof')?.value;
        if (asOfVal) params.set('as_of', asOfVal);

        try {
            const res = await fetch(`/api/switchboard?${params.toString()}`, { headers: { Accept: 'application/json' } });
            if (!res.ok) return;
            const json = await res.json();
            if (json?.ok && json.data) {
                lastData = json.data;
                render();
            }
            loadMiniTimeline(params.get('date'), params.get('zone_tol') || mswDefaultTol);
        } catch (_) {}
        finally {
            if (icon) icon.classList.remove('animate-spin');
        }
    }

    const alignRibbonCls = (a) => ({
        BULL_ALIGNED: 'bg-emerald-500',
        LEAN_BULL: 'bg-emerald-400/70',
        BEAR_ALIGNED: 'bg-rose-500',
        LEAN_BEAR: 'bg-rose-400/70',
        OBSERVING: 'bg-sky-500/70',
        CHOP_TRANSITION: 'bg-amber-400/80',
    }[a] || 'bg-slate-700');

    function renderMiniTimeline() {
        const wrap = document.getElementById('msw-mini-tl-wrap');
        const tbtn = document.getElementById('msw-mini-tl-toggle');
        if (wrap) wrap.classList.toggle('hidden', miniTlHidden);
        if (tbtn) tbtn.textContent = miniTlHidden ? 'Chart ▸' : 'Chart ▾';

        const barsEl = document.getElementById('msw-mini-tl-bars');
        const ribEl = document.getElementById('msw-mini-tl-ribbon');
        const metaEl = document.getElementById('msw-mini-tl-meta');
        if (!barsEl || !ribEl) return;

        if (!miniTimeline.length) {
            barsEl.innerHTML = '<div class="w-full text-center text-[9px] text-slate-500">No timeline bars</div>';
            ribEl.innerHTML = '';
            return;
        }
        const totalAlerts = Object.values(miniAlertsByTime).reduce((acc, arr) => acc + arr.length, 0);
        if (metaEl) metaEl.textContent = `${miniTimeline.length} bars · ${totalAlerts} ⚡`;

        const maxVal = Math.max(1, ...miniTimeline.map((b) => Math.max(Number(b.bull_score || 0), Number(b.bear_score || 0))));
        const currentAsOf = document.getElementById('msw-asof')?.value || '';

        barsEl.innerHTML = '<div class="absolute left-0 right-0 top-1/2 h-px bg-slate-600/80 pointer-events-none z-0"></div>' +
            miniTimeline.map((b) => {
                const bh = Math.round((Number(b.bull_score || 0) / maxVal) * 44);
                const sh = Math.round((Number(b.bear_score || 0) / maxVal) * 44);
                const isSel = currentAsOf && b.time === currentAsOf;
                const al = miniAlertsByTime[b.time] || [];
                const alertLine = al.length
                    ? '\n' + al.map((a) => `⚡ ${a.badge || a.alert_type} [${a.direction}]: ${a.title}`).join('\n')
                    : '';
                const tip = `${b.time} | Net ${b.net_score > 0 ? '+' : ''}${b.net_score} | ${b.alignment_label}${alertLine}`;
                const dotColor = al.some((a) => String(a.alert_type || '').startsWith('MAJOR_ZONE_BROKEN'))
                    ? 'bg-amber-400'
                    : (al.some((a) => a.direction === 'BULLISH') ? 'bg-emerald-400' : 'bg-rose-400');
                const dot = al.length ? `<span class="absolute left-1/2 -translate-x-1/2 top-0 w-2 h-2 rounded-full ${dotColor} ring-1 ring-white/70 z-20"></span>` : '';

                return `
                <button type="button" onclick="window.MarketSwitchboard?.jumpToTime('${esc(b.time)}')" title="${esc(tip)}"
                    class="relative flex-1 min-w-[6px] h-full cursor-pointer z-10 ${isSel ? 'bg-cyan-400/20 ring-1 ring-cyan-400/80 rounded-sm' : 'hover:bg-slate-700/30'}">
                    ${dot}
                    <div class="absolute left-[1px] right-[1px] bottom-1/2 bg-gradient-to-t from-emerald-500 to-emerald-300 rounded-t-[1px]" style="height:${bh}%"></div>
                    <div class="absolute left-[1px] right-[1px] top-1/2 bg-gradient-to-b from-rose-500 to-rose-300 rounded-b-[1px]" style="height:${sh}%"></div>
                </button>`;
            }).join('');

        ribEl.innerHTML = miniTimeline.map((b) => `
            <div title="${esc(b.time + ' · ' + b.alignment_label)}" class="flex-1 min-w-[6px] h-full rounded-[1px] ${alignRibbonCls(b.alignment)} ${currentAsOf && b.time === currentAsOf ? 'ring-1 ring-white' : ''}"></div>
        `).join('');

        // Show selected-minute alert banner if an alert fired at this bar
        const hintEl = document.getElementById('msw-mini-tl-alert-hint');
        if (hintEl) {
            const al = currentAsOf ? (miniAlertsByTime[currentAsOf] || []) : [];
            if (!al.length) {
                hintEl.classList.add('hidden');
            } else {
                const first = al[0];
                const isBull = first.direction === 'BULLISH';
                hintEl.className = `mt-1 rounded border px-2 py-1 text-[8.5px] flex items-center justify-between gap-2 ${isBull ? 'border-emerald-400/60 bg-emerald-950/40 text-emerald-200' : 'border-rose-400/60 bg-rose-950/40 text-rose-200'}`;
                hintEl.innerHTML = `<span class="truncate"><strong>⚡ ${esc(first.bar_time)} ${esc(first.badge || first.alert_type)} [${isBull ? '▲ BULL' : '▼ BEAR'}]:</strong> ${esc(first.title)}${al.length > 1 ? ` (+${al.length - 1} more)` : ''}</span>`;
            }
        }
    }

    async function loadMiniTimeline(dateStr, zoneTol) {
        if (!dateStr) return;
        const mswSym = (window.MTF_CONFIG && window.MTF_CONFIG.symbol) ? String(window.MTF_CONFIG.symbol).toUpperCase() : 'NIFTY';
        try {
            const res = await fetch(`/api/switchboard/timeline?date=${encodeURIComponent(dateStr)}&symbol=${encodeURIComponent(mswSym)}&zone_tol=${encodeURIComponent(zoneTol)}`, { headers: { Accept: 'application/json' } });
            if (!res.ok) return;
            const json = await res.json();
            miniTimeline = Array.isArray(json.timeline) ? json.timeline : [];
            miniAlertsByTime = {};
            (json.alerts || []).forEach((a) => {
                const t = String(a.bar_time || '').slice(0, 5);
                if (!t) return;
                if (!miniAlertsByTime[t]) miniAlertsByTime[t] = [];
                miniAlertsByTime[t].push(a);
            });
            lastTlDate = dateStr;
            renderMiniTimeline();
        } catch (_) {}
    }

    function toggleMiniTimeline() {
        miniTlHidden = !miniTlHidden;
        try { localStorage.setItem('msw_mini_tl_hidden', miniTlHidden ? '1' : '0'); } catch (_) {}
        renderMiniTimeline();
    }

    function jumpToTime(hm) {
        syncWithV2 = false;
        try { localStorage.setItem('msw_sync_v2', '0'); } catch (_) {}
        const asOfEl = document.getElementById('msw-asof');
        if (asOfEl) asOfEl.value = hm;
        syncButtonUi();
        refresh();
    }

    function initDragAndResize() {
        const drawer = document.getElementById('msw-drawer');
        const handle = document.getElementById('msw-drag-handle');
        if (!drawer || !handle || handle.dataset.bound === '1') return;
        handle.dataset.bound = '1';

        let dragging = false;
        let ox = 0;
        let oy = 0;
        handle.addEventListener('pointerdown', (e) => {
            if (e.target.closest('button, input, select')) return;
            drawer.style.translate = 'none';
            drawer.style.transform = 'none';
            const r = drawer.getBoundingClientRect();
            dragging = true;
            ox = e.clientX - r.left;
            oy = e.clientY - r.top;
            handle.setPointerCapture?.(e.pointerId);
        });
        window.addEventListener('pointermove', (e) => {
            if (!dragging) return;
            const pos = clampPos(drawer, e.clientX - ox, e.clientY - oy);
            drawer.style.left = `${pos.left}px`;
            drawer.style.top = `${pos.top}px`;
        });
        window.addEventListener('pointerup', () => {
            if (!dragging) return;
            dragging = false;
            saveGeom();
        });
        if (window.ResizeObserver) {
            new ResizeObserver(() => {
                if (!drawer.classList.contains('hidden') && !collapsed && !expanded) saveGeom();
            }).observe(drawer);
        }
        window.addEventListener('resize', () => {
            if (!drawer.classList.contains('hidden') && !expanded) applyGeom();
        });
    }

    function ensureBodyPortal() {
        const root = document.getElementById('market-switchboard-root');
        if (root && root.parentElement !== document.body) document.body.appendChild(root);
    }

    function openDrawer() {
        if (isDocked && !expanded) {
            collapsed = false;
            syncCollapseUi();
            syncFromV2(true);
            return;
        }
        ensureBodyPortal();
        initDragAndResize();
        syncButtonUi();
        document.getElementById('msw-drawer')?.classList.remove('hidden');
        syncCollapseUi();
        applyGeom();
        syncFromV2(true);
        if (!syncTimer) {
            // Lightweight watcher so programmatic V2 replay stepping (master-time-select / date-select) auto-updates the switchboard
            syncTimer = setInterval(() => {
                if (!document.getElementById('msw-drawer')?.classList.contains('hidden')) {
                    syncFromV2(false);
                }
            }, 450);
        }
        if (!autoTimer) {
            autoTimer = setInterval(() => {
                if (!document.getElementById('msw-drawer')?.classList.contains('hidden') && !syncWithV2) refresh();
            }, 60000);
        }
    }

    function closeDrawer() {
        if (isDocked) {
            if (expanded) toggleExpand();
            return;
        }
        document.getElementById('msw-drawer')?.classList.add('hidden');
    }

    function toggleCollapse() {
        collapsed = !collapsed;
        try { localStorage.setItem('msw_collapsed', collapsed ? '1' : '0'); } catch (_) {}
        syncCollapseUi();
        applyGeom();
    }

    function toggleExpand() {
        const drawer = document.getElementById('msw-drawer');
        if (!drawer) return;
        if (!expanded) {
            if (isDocked) {
                document.body.appendChild(drawer);
                drawer.classList.remove('relative', 'w-full');
                drawer.classList.add('fixed', 'z-[9994]');
                const body = document.getElementById('msw-body');
                if (body) body.classList.remove('max-h-[800px]');
            }
            const r = drawer.getBoundingClientRect();
            prevGeom = { left: r.left, top: r.top, width: `${r.width}px`, height: `${r.height}px` };
            expanded = true;
            collapsed = false;
            syncCollapseUi();
            drawer.style.left = '12px';
            drawer.style.top = '12px';
            drawer.style.width = `${window.innerWidth - 24}px`;
            drawer.style.height = `${window.innerHeight - 24}px`;
        } else {
            expanded = false;
            if (isDocked) {
                const dock = document.getElementById('msw-col3-dock');
                if (dock && drawer.parentElement !== dock) dock.appendChild(drawer);
                applyDockedStyles(drawer);
                return;
            }
            drawer.style.width = prevGeom?.width || '860px';
            drawer.style.height = prevGeom?.height || '74vh';
            const pos = clampPos(drawer, prevGeom?.left ?? 24, prevGeom?.top ?? Math.round(window.innerHeight * 0.14));
            drawer.style.left = `${pos.left}px`;
            drawer.style.top = `${pos.top}px`;
        }
    }

    function setTab(t) {
        activeTab = t;
        render();
    }

    function setCategoryFilter(cat, jumpToExited = false) {
        if (cat === 'ALL' || categoryFilter === cat) {
            categoryFilter = 'ALL';
        } else {
            categoryFilter = cat;
            if (jumpToExited) activeTab = 'exited';
            else if (activeTab === 'exited') activeTab = 'active';
        }
        render();
    }

    function toggleSync() {
        syncWithV2 = !syncWithV2;
        try { localStorage.setItem('msw_sync_v2', syncWithV2 ? '1' : '0'); } catch (_) {}
        syncButtonUi();
        if (syncWithV2) syncFromV2(true);
    }

    function onManualDate() {
        syncWithV2 = false;
        try { localStorage.setItem('msw_sync_v2', '0'); } catch (_) {}
        syncButtonUi();
        refresh();
    }

    function onManualAsOf() {
        syncWithV2 = false;
        try { localStorage.setItem('msw_sync_v2', '0'); } catch (_) {}
        syncButtonUi();
        refresh();
    }

    let popupTimer = null;
    let alarmInterval = null;
    let alarmStopTimer = null;
    let muted = localStorage.getItem('msw_alert_muted') === '1';

    function stopAlarm() {
        if (alarmInterval) { clearInterval(alarmInterval); alarmInterval = null; }
        if (alarmStopTimer) { clearTimeout(alarmStopTimer); alarmStopTimer = null; }
        const stateEl = document.getElementById('msw-popup-alarm-state');
        if (stateEl) stateEl.textContent = muted ? '🔇 MUTED' : 'Alarm stopped';
    }

    function playChime(isBull) {
        if (muted) return;
        try {
            const ctx = new (window.AudioContext || window.webkitAudioContext)();
            const freqs = isBull ? [659.25, 880, 1046.5] : [523.25, 392, 329.63];
            freqs.forEach((f, idx) => {
                const osc = ctx.createOscillator();
                const gain = ctx.createGain();
                osc.type = 'triangle';
                osc.frequency.value = f;
                gain.gain.setValueAtTime(0.11, ctx.currentTime + idx * 0.14);
                gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + idx * 0.14 + 0.28);
                osc.connect(gain);
                gain.connect(ctx.destination);
                osc.start(ctx.currentTime + idx * 0.14);
                osc.stop(ctx.currentTime + idx * 0.14 + 0.30);
            });
        } catch (_) {}
    }

    function showSwitchboardPopup(alert) {
        const el = document.getElementById('msw-alert-popup');
        if (!el || !alert) return;
        stopAlarm();

        const isBroken = String(alert.alert_type || '').startsWith('MAJOR_ZONE_BROKEN');
        const dirUpper = String(alert.direction || '').toUpperCase();
        const isBull = dirUpper === 'BULLISH' || dirUpper === 'BULL' || dirUpper === 'BUY';
        const isBear = dirUpper === 'BEARISH' || dirUpper === 'BEAR' || dirUpper === 'SELL';
        const accentCls = isBroken ? 'bg-amber-400' : (isBull ? 'bg-emerald-400' : (isBear ? 'bg-rose-400' : 'bg-cyan-400'));
        const cardBorder = isBroken ? 'border-amber-400' : (isBull ? 'border-emerald-400' : (isBear ? 'border-rose-400' : 'border-cyan-400'));
        const badgeCls = isBroken
            ? 'bg-amber-500/20 border-amber-400/60 text-amber-200'
            : (isBull ? 'bg-emerald-500/20 border-emerald-400/60 text-emerald-200' : 'bg-rose-500/20 border-rose-400/60 text-rose-200');

        const dirEl = document.getElementById('msw-popup-dir');
        if (dirEl) {
            if (isBull) {
                dirEl.textContent = '▲ BULL / BUY';
                dirEl.className = 'px-2 py-0.5 rounded text-[9px] font-black border whitespace-nowrap bg-emerald-500/25 border-emerald-400 text-emerald-200';
            } else if (isBear) {
                dirEl.textContent = '▼ BEAR / SELL';
                dirEl.className = 'px-2 py-0.5 rounded text-[9px] font-black border whitespace-nowrap bg-rose-500/25 border-rose-400 text-rose-200';
            } else {
                dirEl.textContent = '● NEUTRAL';
                dirEl.className = 'px-2 py-0.5 rounded text-[9px] font-black border whitespace-nowrap bg-slate-800 border-slate-600 text-slate-300';
            }
        }

        document.getElementById('msw-popup-accent').className = `h-2 w-full ${accentCls}`;
        document.getElementById('msw-popup-card').className = `relative w-[460px] max-w-[94vw] rounded-2xl bg-[#050b14] border-2 ${cardBorder} shadow-2xl overflow-hidden`;
        const badgeEl = document.getElementById('msw-popup-badge');
        badgeEl.textContent = alert.badge || alert.alert_type || 'ALERT';
        badgeEl.className = `px-2 py-0.5 rounded text-[9px] font-black border whitespace-nowrap ${badgeCls}`;
        document.getElementById('msw-popup-time').textContent = alert.bar_time || '';
        document.getElementById('msw-popup-title').textContent = alert.title || '';
        document.getElementById('msw-popup-detail').textContent = alert.detail || '';
        document.getElementById('msw-popup-px').textContent = alert.price !== null && alert.price !== undefined ? `NIFTY ${Number(alert.price).toFixed(1)}` : '';
        document.getElementById('msw-popup-mute').textContent = muted ? '🔇' : '🔔';
        const stateEl = document.getElementById('msw-popup-alarm-state');
        if (stateEl) stateEl.textContent = muted ? '🔇 MUTED' : '🔔 ALARM ACTIVE';

        el.classList.remove('hidden');
        // Continuous alarm until user acknowledges (safety-capped at 60s)
        playChime(isBull);
        if (!muted) {
            alarmInterval = setInterval(() => playChime(isBull), 2200);
            alarmStopTimer = setTimeout(stopAlarm, 60000);
        }
    }

    function dismissPopup() {
        stopAlarm();
        document.getElementById('msw-alert-popup')?.classList.add('hidden');
    }

    function toggleMute() {
        muted = !muted;
        try { localStorage.setItem('msw_alert_muted', muted ? '1' : '0'); } catch (_) {}
        const mBtn = document.getElementById('msw-popup-mute');
        if (mBtn) mBtn.textContent = muted ? '🔇' : '🔔';
        if (muted) stopAlarm();
    }

    async function pollSwitchboardAlerts() {
        try {
            const todayIst = new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Kolkata' });
            const mswSym = (window.MTF_CONFIG && window.MTF_CONFIG.symbol) ? String(window.MTF_CONFIG.symbol).toUpperCase() : 'NIFTY';
            const [resSw, resDual] = await Promise.all([
                fetch(`/api/alerts/logs?source=SWITCHBOARD&symbol=${encodeURIComponent(mswSym)}&date=${encodeURIComponent(todayIst)}&limit=5`, { headers: { Accept: 'application/json' } }),
                fetch(`/api/alerts/logs?source=DUAL_CONFLUENCE&symbol=DUAL_NF_BN&date=${encodeURIComponent(todayIst)}&limit=5`, { headers: { Accept: 'application/json' } }),
            ]);
            const rows = [];
            if (resSw.ok) {
                const j1 = await resSw.json();
                if (Array.isArray(j1.data)) rows.push(...j1.data);
            }
            if (resDual.ok) {
                const j2 = await resDual.json();
                if (Array.isArray(j2.data)) rows.push(...j2.data);
            }
            if (!rows.length) return;
            rows.sort((a, b) => Number(b.id) - Number(a.id));
            const latest = rows[0];
            const lastSeenId = Number(localStorage.getItem(`msw_last_popup_id_${mswSym}`) || 0);
            if (lastSeenId === 0) {
                // Seed baseline on first load so historical alerts don't spam immediately
                localStorage.setItem(`msw_last_popup_id_${mswSym}`, String(latest.id));
                return;
            }
            if (Number(latest.id) > lastSeenId) {
                localStorage.setItem(`msw_last_popup_id_${mswSym}`, String(latest.id));
                showSwitchboardPopup(latest);
            }
        } catch (_) {}
    }

    window.MarketSwitchboard = {
        openDrawer,
        closeDrawer,
        toggleCollapse,
        toggleExpand,
        setTab,
        setCategoryFilter,
        toggleSync,
        onManualDate,
        onManualAsOf,
        dismissPopup,
        toggleMute,
        toggleMiniTimeline,
        jumpToTime,
        showPopup: showSwitchboardPopup,
        refresh,
    };

    document.addEventListener('DOMContentLoaded', () => {
        ensureBodyPortal();
        if (!dockIntoCol3()) {
            initDragAndResize();
        }
        pollSwitchboardAlerts();
        if (!popupTimer) popupTimer = setInterval(pollSwitchboardAlerts, 30000);
    });
})();
</script>
