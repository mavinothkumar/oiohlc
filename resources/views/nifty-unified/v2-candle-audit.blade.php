@extends('layouts.app')

@section('title', 'V2 5M Stored Candle Decision & L3 Audit')

@section('content')
<div class="min-h-screen bg-[#090d16] text-gray-200 px-3 sm:px-6 py-4 space-y-4">
    <!-- Header -->
    <div class="bg-[#0f1422] border border-gray-800 rounded-xl p-4 flex flex-col xl:flex-row xl:items-center xl:justify-between gap-3 shadow-lg">
        <div>
            <div class="flex items-center gap-2.5 flex-wrap">
                <span class="text-xl">🗄️</span>
                <h1 class="text-lg sm:text-xl font-black tracking-wide text-sky-300">V2 5-MINUTE STORED DECISION &amp; L3 AUDIT</h1>
                <span class="px-2.5 py-0.5 rounded text-xs font-mono font-bold bg-sky-950 text-sky-300 border border-sky-700/70">FULL DAY 5M TIMELINE</span>
            </div>
            <p class="text-xs sm:text-sm text-gray-400 mt-1">
                Complete per-candle (<code class="text-cyan-300">09:15–15:25</code>) audit: <strong class="text-white">Trade Lifecycle (Armed → Entry → Holding → Exit)</strong>, <strong class="text-emerald-300">Stocks / Options / OI</strong>, <strong class="text-cyan-300">Full 30-Depth L3 Microstructure</strong>, and <strong class="text-amber-300">Why Taken / Why Blocked</strong>.
            </p>
        </div>
        <div class="flex items-center gap-2 flex-wrap">
            <label class="px-2.5 py-1.5 rounded-lg bg-[#0a0e18] border border-gray-700 text-xs font-mono text-gray-300 flex items-center gap-1.5 cursor-pointer">
                <input id="chk-auto-refresh" type="checkbox" onchange="toggleAutoRefresh()" class="accent-emerald-400">
                <span>🔄 Auto-Refresh (30s)</span>
            </label>
            <button id="btn-toggle-expand-all" onclick="toggleExpandAll()" class="px-3 py-1.5 rounded-lg bg-indigo-950 hover:bg-indigo-900 text-indigo-200 border border-indigo-700/70 text-xs font-mono font-bold transition cursor-pointer">
                ⊞ Expand All L3 Details
            </button>
            <button onclick="exportAuditCsv()" class="px-3 py-1.5 rounded-lg bg-emerald-950 hover:bg-emerald-900 text-emerald-200 border border-emerald-700/70 text-xs font-mono font-bold transition cursor-pointer">
                ⬇ Export CSV
            </button>
            <a href="{{ route('nifty.multi.timeframe.monitor.v2') }}" class="px-3 py-1.5 rounded-lg bg-slate-900 hover:bg-slate-800 text-gray-200 border border-slate-700 text-xs font-mono font-bold transition">
                ← Back to V2 Cockpit
            </a>
        </div>
    </div>

    <!-- Query Filters -->
    <div class="bg-[#0f1422] border border-gray-800 rounded-xl p-3.5 grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-8 gap-2.5 items-end text-xs font-mono">
        <div>
            <label class="block text-gray-400 mb-1">Single Date</label>
            <input id="flt-date" type="date" value="{{ $selectedDate }}" class="w-full bg-[#0a0e18] border border-gray-700 rounded px-2 py-1.5 text-white">
        </div>
        <div>
            <label class="block text-gray-400 mb-1">From Date (Range)</label>
            <input id="flt-from" type="date" value="" class="w-full bg-[#0a0e18] border border-gray-700 rounded px-2 py-1.5 text-white">
        </div>
        <div>
            <label class="block text-gray-400 mb-1">To Date (Range)</label>
            <input id="flt-to" type="date" value="" class="w-full bg-[#0a0e18] border border-gray-700 rounded px-2 py-1.5 text-white">
        </div>
        <div>
            <label class="block text-gray-400 mb-1">Direction</label>
            <select id="flt-dir" class="w-full bg-[#0a0e18] border border-gray-700 rounded px-2 py-1.5 text-white">
                <option value="">ALL</option>
                <option value="BULL">BULL</option>
                <option value="BEAR">BEAR</option>
            </select>
        </div>
        <div>
            <label class="block text-gray-400 mb-1">Candle State</label>
            <select id="flt-state" class="w-full bg-[#0a0e18] border border-gray-700 rounded px-2 py-1.5 text-white">
                <option value="">ALL STATES</option>
                <option value="ENTRY">ENTRY</option>
                <option value="VETOED">VETOED</option>
                <option value="ARMED">ARMED</option>
                <option value="TARGET_HIT">TARGET_HIT</option>
                <option value="STOP_LOSS">STOP_LOSS</option>
                <option value="STANDBY">STANDBY</option>
            </select>
        </div>
        <div>
            <label class="block text-gray-400 mb-1">Min Score</label>
            <select id="flt-min-score" class="w-full bg-[#0a0e18] border border-gray-700 rounded px-2 py-1.5 text-white">
                <option value="">0+ (All)</option>
                <option value="70">70%+</option>
                <option value="80">80%+ (Qualified)</option>
                <option value="90">90%+ (Climax)</option>
            </select>
        </div>
        <div>
            <label class="block text-gray-400 mb-1">Limit Rows</label>
            <select id="flt-limit" class="w-full bg-[#0a0e18] border border-gray-700 rounded px-2 py-1.5 text-white">
                <option value="200">200</option>
                <option value="500" selected>500</option>
                <option value="1000">1000</option>
            </select>
        </div>
        <div>
            <button onclick="loadAuditData()" class="w-full bg-sky-600 hover:bg-sky-500 text-white font-bold py-1.5 px-3 rounded-lg transition cursor-pointer">
                🔍 Load Stored Logs
            </button>
        </div>
    </div>

    <!-- KPI Strip -->
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-2.5 font-mono">
        <div class="bg-[#0f1422] border border-gray-800 rounded-xl p-3">
            <div class="text-[10px] text-gray-400 uppercase">5m Candles Stored</div>
            <div id="kpi-total" class="text-xl font-black text-white mt-0.5">-</div>
        </div>
        <div class="bg-[#0f1422] border border-emerald-900/60 rounded-xl p-3">
            <div class="text-[10px] text-emerald-400 uppercase">80%+ Signals</div>
            <div id="kpi-80plus" class="text-xl font-black text-emerald-300 mt-0.5">-</div>
        </div>
        <div class="bg-[#0f1422] border border-cyan-900/60 rounded-xl p-3">
            <div class="text-[10px] text-cyan-400 uppercase">Live Trade Bars</div>
            <div id="kpi-entries" class="text-xl font-black text-cyan-300 mt-0.5">-</div>
        </div>
        <div class="bg-[#0f1422] border border-amber-900/60 rounded-xl p-3">
            <div class="text-[10px] text-amber-400 uppercase">Vetoed Traps</div>
            <div id="kpi-vetoed" class="text-xl font-black text-amber-300 mt-0.5">-</div>
        </div>
        <div class="bg-[#0f1422] border border-rose-900/60 rounded-xl p-3">
            <div class="text-[10px] text-rose-400 uppercase">VWAP Blocked</div>
            <div id="kpi-vwap-blk" class="text-xl font-black text-rose-300 mt-0.5">-</div>
        </div>
        <div class="bg-[#0f1422] border border-purple-900/60 rounded-xl p-3">
            <div class="text-[10px] text-purple-400 uppercase">Stored Live Trades</div>
            <div id="kpi-trades" class="text-xl font-black text-purple-300 mt-0.5">-</div>
        </div>
    </div>

    <!-- Stored Live Trades Strip -->
    <div id="stored-trades-panel" class="hidden bg-[#0f1422] border border-purple-800/60 rounded-xl p-3.5 space-y-2">
        <div class="text-xs font-mono font-bold text-purple-300 uppercase">💎 Stored Live Session Trades (`v2_session_trades`)</div>
        <div id="stored-trades-list" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-2.5 text-xs font-mono"></div>
    </div>

    <!-- VP Shape Alerts & Daily Success Ratio Panel (volume_profile_shape_snapshots) -->
    <div id="vp-shape-audit-panel" class="bg-[#0f1422] border border-amber-500/40 rounded-xl p-3.5 space-y-2.5">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-2 flex-wrap">
                <span class="text-xs font-mono font-black text-amber-300 uppercase">📐 Stored VP Shape Alerts &amp; Daily Success Ratio</span>
                <span id="vp-audit-stats-badge" class="px-2 py-0.5 rounded bg-slate-900 border border-slate-700 text-[11px] font-mono font-bold text-emerald-300">Loading...</span>
            </div>
            <div class="flex items-center gap-2 text-[11px] font-mono">
                <label class="flex items-center gap-1 text-emerald-300 font-bold cursor-pointer"><input type="checkbox" id="vp-audit-g-aplus" checked onchange="renderVpAuditAlerts()" class="accent-emerald-500" />A+</label>
                <label class="flex items-center gap-1 text-cyan-300 font-bold cursor-pointer"><input type="checkbox" id="vp-audit-g-a" checked onchange="renderVpAuditAlerts()" class="accent-cyan-500" />A</label>
                <label class="flex items-center gap-1 text-slate-400 cursor-pointer"><input type="checkbox" id="vp-audit-g-b" onchange="renderVpAuditAlerts()" class="accent-slate-500" />B</label>
            </div>
        </div>
        <div id="vp-audit-alerts-grid" class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-2 text-xs font-mono">
            <div class="text-gray-500 text-xs">Loading VP Shape alerts...</div>
        </div>
    </div>

    <!-- Quick Client-Side Filter Bar & Column Toggles -->
    <div class="bg-[#0f1422] border border-gray-800 rounded-xl px-3.5 py-2.5 flex flex-wrap items-center justify-between gap-2 text-xs font-mono">
        <div class="flex items-center gap-1.5 flex-wrap" id="quick-filter-bar">
            <span class="text-gray-400 mr-1">Quick View:</span>
            <button data-qf="all" onclick="setQuickFilter('all')" class="qf-btn px-2.5 py-1 rounded-lg bg-sky-600 text-white font-bold cursor-pointer">All Candles</button>
            <button data-qf="lifecycle" onclick="setQuickFilter('lifecycle')" class="qf-btn px-2.5 py-1 rounded-lg bg-slate-900 text-cyan-300 border border-cyan-800/60 hover:bg-slate-800 cursor-pointer">🚀 Trade Lifecycle Only</button>
            <button data-qf="80plus" onclick="setQuickFilter('80plus')" class="qf-btn px-2.5 py-1 rounded-lg bg-slate-900 text-emerald-300 border border-emerald-800/60 hover:bg-slate-800 cursor-pointer">⚡ 80%+ Matrix</button>
            <button data-qf="stk80" onclick="setQuickFilter('stk80')" class="qf-btn px-2.5 py-1 rounded-lg bg-slate-900 text-amber-300 border border-amber-800/60 hover:bg-slate-800 cursor-pointer">📊 Stocks ≥80%</button>
            <button data-qf="vetoed" onclick="setQuickFilter('vetoed')" class="qf-btn px-2.5 py-1 rounded-lg bg-slate-900 text-rose-300 border border-rose-800/60 hover:bg-slate-800 cursor-pointer">⛔ Blocked / Vetoed</button>
            <button data-qf="l3" onclick="setQuickFilter('l3')" class="qf-btn px-2.5 py-1 rounded-lg bg-slate-900 text-purple-300 border border-purple-800/60 hover:bg-slate-800 cursor-pointer">🔬 L3 Clues (Abs/Exp/Ice)</button>
        </div>
        <div class="flex items-center gap-2">
            <input id="flt-search" oninput="renderAuditTable()" type="text" placeholder="Search time, reason, dynamics..." class="bg-[#0a0e18] border border-gray-700 rounded px-2.5 py-1 text-white text-xs w-52">
            <label class="flex items-center gap-1 text-gray-300 cursor-pointer">
                <input id="chk-show-l3" type="checkbox" checked onchange="renderAuditTable()" class="accent-cyan-400">
                <span>Show L3 Depth</span>
            </label>
            <label class="flex items-center gap-1 text-gray-300 cursor-pointer">
                <input id="chk-show-reason" type="checkbox" checked onchange="renderAuditTable()" class="accent-amber-400">
                <span>Show Reason</span>
            </label>
        </div>
    </div>

    <!-- Main 5m Candle Decision Table -->
    <div class="bg-[#0f1422] border border-gray-800 rounded-xl overflow-hidden shadow-lg">
        <div class="overflow-x-auto max-h-[74vh]">
            <table class="w-full text-left font-mono text-xs border-collapse min-w-[1480px]">
                <thead class="bg-[#0a0e18] text-gray-400 uppercase text-[10.5px] sticky top-0 z-10 border-b border-gray-800">
                    <tr>
                        <th class="py-3 px-3">Date / 5m Time</th>
                        <th class="py-3 px-3">Trade Lifecycle (Start → Hold → Exit)</th>
                        <th class="py-3 px-3">Spot / VWAP / Dist</th>
                        <th class="py-3 px-3">Matrix Score / Tier</th>
                        <th class="py-3 px-3">Stocks (Cnt / Wt)</th>
                        <th class="py-3 px-3">Options (Up / Dn)</th>
                        <th class="py-3 px-3">OI Skew / Unwind / Wall</th>
                        <th class="py-3 px-3 col-l3">30-Depth L3 Microstructure</th>
                        <th class="py-3 px-3">State / Verdict</th>
                        <th class="py-3 px-3 col-reason min-w-[300px]">Why Taken / Why Blocked</th>
                        <th class="py-3 px-2 text-center">Raw</th>
                    </tr>
                </thead>
                <tbody id="audit-tbody" class="divide-y divide-gray-800/70">
                    <tr><td colspan="11" class="py-10 text-center text-gray-500">Loading stored 5-minute candle decision logs...</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
let CURRENT_LOGS = [];
let CURRENT_TRADES = [];
let QUICK_FILTER = 'all';
let EXPAND_ALL = false;
const EXPANDED_ROWS = new Set();

function fmtDelta(v) {
    const n = Number(v || 0);
    const abs = Math.abs(n);
    const sign = n < 0 ? '-' : '+';
    if (abs >= 100000) return `${sign}${(abs / 100000).toFixed(1)}L`;
    if (abs >= 1000) return `${sign}${(abs / 1000).toFixed(1)}k`;
    return `${sign}${abs}`;
}

function setQuickFilter(qf) {
    QUICK_FILTER = qf;
    document.querySelectorAll('.qf-btn').forEach(btn => {
        const active = btn.dataset.qf === qf;
        btn.className = active
            ? 'qf-btn px-2.5 py-1 rounded-lg bg-sky-600 text-white font-bold cursor-pointer'
            : 'qf-btn px-2.5 py-1 rounded-lg bg-slate-900 text-gray-300 border border-gray-700 hover:bg-slate-800 cursor-pointer';
    });
    renderAuditTable();
}

function toggleExpandAll() {
    EXPAND_ALL = !EXPAND_ALL;
    const btn = document.getElementById('btn-toggle-expand-all');
    if (btn) btn.textContent = EXPAND_ALL ? '⊟ Collapse All L3 Details' : '⊞ Expand All L3 Details';
    renderAuditTable();
}

function toggleRowDetail(rowKey) {
    if (EXPANDED_ROWS.has(rowKey)) EXPANDED_ROWS.delete(rowKey);
    else EXPANDED_ROWS.add(rowKey);
    renderAuditTable();
}

function getTradeLifecycleForCandle(tradeDate, candleTime, spotPrice) {
    const matches = [];
    for (const t of CURRENT_TRADES) {
        if (t.trade_date !== tradeDate) continue;
        let tm = {};
        try { tm = typeof t.meta_json === 'string' ? JSON.parse(t.meta_json) : (t.meta_json || {}); } catch (_) {}
        const sigT = tm.signal_time || null;
        const entT = t.entry_time || null;
        const extT = t.exit_time || null;
        const ver  = tm.engine_version || 'V1';
        const isBull = (t.direction === 'BULL');
        const entrySpot = Number(t.entry_spot || 0);
        const liveSpotMove = entrySpot > 0 ? Math.round((isBull ? (spotPrice - entrySpot) : (entrySpot - spotPrice)) * 10) / 10 : 0;

        let phase = null;
        if (entT && candleTime === entT) phase = 'START';
        else if (extT && candleTime === extT) phase = 'EXIT';
        else if (sigT && candleTime === sigT && sigT !== entT) phase = 'ARMED';
        else if (entT && candleTime > entT && (!extT || candleTime <= extT)) phase = 'HOLD';

        if (phase) {
            matches.push({ trade: t, meta: tm, phase, ver, liveSpotMove });
        }
    }
    return matches;
}

async function loadAuditData() {
    const dateVal = document.getElementById('flt-date').value;
    const fromVal = document.getElementById('flt-from').value;
    const toVal   = document.getElementById('flt-to').value;
    const dirVal  = document.getElementById('flt-dir').value;
    const stVal   = document.getElementById('flt-state').value;
    const minSc   = document.getElementById('flt-min-score').value;
    const limit   = document.getElementById('flt-limit').value;

    const qs = new URLSearchParams({ include_trades: '1', limit });
    if (fromVal || toVal) {
        if (fromVal) qs.set('from_date', fromVal);
        if (toVal) qs.set('to_date', toVal);
    } else if (dateVal) {
        qs.set('date', dateVal);
    }
    if (dirVal) qs.set('direction', dirVal);
    if (stVal) qs.set('candle_state', stVal);
    if (minSc) qs.set('min_score', minSc);

    const tbody = document.getElementById('audit-tbody');
    tbody.innerHTML = '<tr><td colspan="11" class="py-10 text-center text-sky-400">Querying v2_candle_decision_logs &amp; v2_session_trades...</td></tr>';

    try {
        const res = await fetch('/api/multi-timeframe-v2/decision-logs?' + qs.toString(), { headers: { 'Accept': 'application/json' } });
        const data = await res.json();
        if (!data.success) throw new Error(data.message || 'Query failed');
        CURRENT_LOGS = data.logs || [];
        CURRENT_TRADES = data.trades || [];

        let lifecycleBars = 0;
        for (const r of CURRENT_LOGS) {
            if (getTradeLifecycleForCandle(r.trade_date, r.candle_time, Number(r.spot || 0)).length > 0) lifecycleBars++;
        }

        document.getElementById('kpi-total').textContent = CURRENT_LOGS.length;
        document.getElementById('kpi-80plus').textContent = CURRENT_LOGS.filter(r => Number(r.total_score) >= 80).length;
        document.getElementById('kpi-entries').textContent = lifecycleBars;
        document.getElementById('kpi-vetoed').textContent = CURRENT_LOGS.filter(r => r.candle_state === 'VETOED' || r.candle_state === 'DIVERGENCE').length;
        document.getElementById('kpi-vwap-blk').textContent = CURRENT_LOGS.filter(r => !r.vwap_valid && Number(r.total_score) >= 80).length;
        document.getElementById('kpi-trades').textContent = CURRENT_TRADES.length;

        const tp = document.getElementById('stored-trades-panel');
        const tl = document.getElementById('stored-trades-list');
        if (CURRENT_TRADES.length > 0) {
            tp.classList.remove('hidden');
            tl.innerHTML = CURRENT_TRADES.map(t => {
                let meta = {};
                try { meta = typeof t.meta_json === 'string' ? JSON.parse(t.meta_json) : (t.meta_json || {}); } catch (_) {}
                const pnl = Number(t.pnl_rupees || 0);
                const badge = meta.setup_badge || t.setup_type || 'LIVE';
                const ver = meta.engine_version || 'V1';
                return `<div class="bg-[#0a0e18] border ${pnl >= 0 ? 'border-emerald-700/60' : 'border-rose-700/60'} rounded-lg p-2.5">
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-bold text-white">${t.trade_date} • Signal ${meta.signal_time || t.entry_time} &rarr; Entry ${t.entry_time} &rarr; Exit ${t.exit_time || 'OPEN'} (${ver})</span>
                        <span class="font-black ${pnl >= 0 ? 'text-emerald-300' : 'text-rose-300'}">${pnl >= 0 ? '+' : ''}₹${pnl.toLocaleString('en-IN')} (${t.pnl_points > 0 ? '+' : ''}${t.pnl_points}p)</span>
                    </div>
                    <div class="text-[11px] text-amber-300 mt-1">${badge} • ${t.action} ${t.instrument || ''} @ ${t.entry_spot} (Opt ${t.entry_opt_price ?? '--'}) &rarr; ${t.exit_spot ?? '--'}</div>
                    <div class="text-[10px] text-gray-400 mt-0.5">${t.exit_reason || t.status}</div>
                </div>`;
            }).join('');
        } else {
            tp.classList.add('hidden');
        }

        renderAuditTable();
    } catch (e) {
        tbody.innerHTML = `<tr><td colspan="11" class="py-10 text-center text-rose-400">Error: ${e.message}</td></tr>`;
    }
}

function renderAuditTable() {
    const tbody = document.getElementById('audit-tbody');
    const showL3 = document.getElementById('chk-show-l3').checked;
    const showReason = document.getElementById('chk-show-reason').checked;
    const q = (document.getElementById('flt-search').value || '').trim().toLowerCase();

    document.querySelectorAll('.col-l3').forEach(el => el.classList.toggle('hidden', !showL3));
    document.querySelectorAll('.col-reason').forEach(el => el.classList.toggle('hidden', !showReason));

    const filtered = CURRENT_LOGS.filter(r => {
        let m = {};
        try { m = typeof r.matrix_json === 'string' ? JSON.parse(r.matrix_json) : (r.matrix_json || {}); } catch (_) {}
        const lc = getTradeLifecycleForCandle(r.trade_date, r.candle_time, Number(r.spot || 0));

        if (QUICK_FILTER === 'lifecycle' && lc.length === 0) return false;
        if (QUICK_FILTER === '80plus' && Number(r.total_score || 0) < 80) return false;
        if (QUICK_FILTER === 'stk80' && Math.max(Number(r.stk_bull_wt_pct || 0), Number(r.stk_bear_wt_pct || 0), Number(r.stk_bull_cnt_pct || 0), Number(r.stk_bear_cnt_pct || 0)) < 80) return false;
        if (QUICK_FILTER === 'vetoed' && !['VETOED', 'DIVERGENCE'].includes(r.candle_state) && !(!r.vwap_valid && Number(r.total_score) >= 80)) return false;
        if (QUICK_FILTER === 'l3') {
            const dyn = m.dynamics || '';
            const hasIce = Number(m.iceberg_buy || 0) > 0 || Number(m.iceberg_sell || 0) > 0;
            if ((dyn === 'NORMAL' || dyn === 'NONE' || !dyn) && !hasIce && Number(m.live30_score || 0) < 65) return false;
        }
        if (q) {
            const blob = `${r.trade_date} ${r.candle_time} ${r.direction} ${r.candle_state} ${r.verdict_text || ''} ${r.diagnostic_reason || ''} ${m.dynamics || ''} ${m.tier_badge || ''}`.toLowerCase();
            if (!blob.includes(q)) return false;
        }
        return true;
    });

    if (filtered.length === 0) {
        tbody.innerHTML = '<tr><td colspan="11" class="py-10 text-center text-gray-500">No 5m candles match the current filter.</td></tr>';
        return;
    }

    tbody.innerHTML = filtered.map(r => {
        let m = {};
        try { m = typeof r.matrix_json === 'string' ? JSON.parse(r.matrix_json) : (r.matrix_json || {}); } catch (_) {}
        const rowKey = `${r.trade_date}|${r.candle_time}`;
        const isExpanded = EXPAND_ALL || EXPANDED_ROWS.has(rowKey);
        const lcList = getTradeLifecycleForCandle(r.trade_date, r.candle_time, Number(r.spot || 0));

        const isBull = r.direction === 'BULL';
        const dirCls = isBull ? 'text-emerald-300' : 'text-rose-300';
        const score = Number(r.total_score || 0);
        const scoreCls = score >= 80 ? 'bg-emerald-950 text-emerald-300 border-emerald-700' : (score >= 70 ? 'bg-amber-950 text-amber-300 border-amber-700' : 'bg-slate-900 text-gray-400 border-slate-700');

        const lifecycleHtml = lcList.length > 0
            ? lcList.map(x => {
                const badge = x.meta.setup_badge || x.trade.setup_type || '';
                if (x.phase === 'START') {
                    return `<div class="px-2 py-1 rounded bg-emerald-950/90 border border-emerald-500/70 text-emerald-200 text-[10.5px]">
                        <div class="font-black">🚀 START (${x.ver}) • ${x.trade.action} ${x.trade.instrument}</div>
                        <div class="text-[10px] text-amber-300">@ ${x.trade.entry_spot} (Opt ${x.trade.entry_opt_price ?? '--'}) • ${badge}</div>
                    </div>`;
                }
                if (x.phase === 'EXIT') {
                    const pnl = Number(x.trade.pnl_rupees || 0);
                    return `<div class="px-2 py-1 rounded ${pnl >= 0 ? 'bg-cyan-950/90 border-cyan-500/70 text-cyan-200' : 'bg-rose-950/90 border-rose-500/70 text-rose-200'} border text-[10.5px]">
                        <div class="font-black">🏁 EXIT (${x.ver}) • ${pnl >= 0 ? '+' : ''}₹${pnl.toLocaleString('en-IN')} (${x.trade.pnl_points > 0 ? '+' : ''}${x.trade.pnl_points}p)</div>
                        <div class="text-[10px] text-gray-300">@ ${x.trade.exit_spot} • ${x.trade.exit_reason || ''}</div>
                    </div>`;
                }
                if (x.phase === 'ARMED') {
                    return `<div class="px-2 py-1 rounded bg-amber-950/80 border border-amber-500/60 text-amber-200 text-[10.5px]">
                        <div class="font-black">⏳ SIGNAL ARMED (${x.ver})</div>
                        <div class="text-[10px]">${badge} • Entered @ ${x.trade.entry_time}</div>
                    </div>`;
                }
                return `<div class="px-2 py-1 rounded bg-slate-900/90 border border-emerald-700/50 text-emerald-300 text-[10.5px]">
                    <div class="font-bold">🟢 IN TRADE (${x.ver}) ${x.trade.strike || ''}${x.trade.opt_type || ''}</div>
                    <div class="text-[10px] ${x.liveSpotMove >= 0 ? 'text-emerald-300' : 'text-rose-300'}">Spot Δ: ${x.liveSpotMove >= 0 ? '+' : ''}${x.liveSpotMove}p from ${x.trade.entry_spot}</div>
                </div>`;
            }).join('')
            : '<span class="text-gray-600 text-[10.5px]">— Flat / Scanning —</span>';

        const rowHighlight = lcList.some(x => x.phase === 'START' || x.phase === 'EXIT')
            ? 'bg-emerald-950/20'
            : (lcList.length > 0 ? 'bg-slate-900/40' : '');

        const tierBadge = m.tier_badge
            ? `<div class="text-[10px] text-amber-300 font-bold mt-0.5">${m.tier_badge}</div>`
            : '';

        const stateCls = r.candle_state === 'ENTRY' ? 'bg-emerald-950 text-emerald-300 border-emerald-600'
            : (r.candle_state === 'VETOED' ? 'bg-amber-950 text-amber-300 border-amber-600'
            : (r.candle_state === 'STOP_LOSS' ? 'bg-rose-950 text-rose-300 border-rose-600'
            : (r.candle_state === 'TARGET_HIT' ? 'bg-cyan-950 text-cyan-300 border-cyan-600' : 'bg-slate-900 text-gray-400 border-slate-700')));

        const vwapBadge = r.vwap_valid
            ? `<span class="text-emerald-400">✓ ${r.vwap_dist ?? '--'}p</span>`
            : `<span class="text-rose-400">✗ ${r.vwap_state || 'VWAP BLK'} (${r.vwap_dist ?? '--'}p)</span>`;

        const unwTags = [];
        if (m.is_put_unwinding) unwTags.push('PU');
        if (m.is_call_unwinding) unwTags.push('CU');

        const intraBadges = [];
        if (m.of_event) {
            intraBadges.push(`<span class="px-1.5 py-0.2 rounded bg-slate-800 border border-slate-600 text-amber-300 text-[9.5px]">${m.of_event}</span>`);
        }
        if (m.dynamics_tag) {
            intraBadges.push(`<span class="px-1.5 py-0.2 rounded bg-indigo-950 border border-indigo-600/60 text-indigo-200 text-[9.5px]">${m.dynamics_tag}</span>`);
        } else if (m.dynamics && m.dynamics !== 'NORMAL' && m.dynamics !== 'NONE') {
            intraBadges.push(`<span class="px-1.5 py-0.2 rounded bg-indigo-950 border border-indigo-600/60 text-indigo-200 text-[9.5px]">${m.dynamics}</span>`);
        }
        if (m.intra_bar_events && typeof m.intra_bar_events === 'object') {
            for (const [ek, ev] of Object.entries(m.intra_bar_events)) {
                if (ek === m.dynamics) continue;
                const isBullEv = ek.includes('BULL') && !ek.includes('FAILED_BULL');
                const cls = isBullEv ? 'bg-emerald-950 border-emerald-700/60 text-emerald-300' : 'bg-rose-950 border-rose-700/60 text-rose-300';
                intraBadges.push(`<span class="px-1.5 py-0.2 rounded border text-[9.5px] ${cls}">${ek} (x${ev.count || 1}${ev.lastSeen ? ' @ ' + ev.lastSeen : ''})</span>`);
            }
        }
        if (Number(m.iceberg_buy || 0) > 0 || Number(m.iceberg_sell || 0) > 0) {
            intraBadges.push(`<span class="px-1.5 py-0.2 rounded bg-cyan-950 border border-cyan-700/60 text-cyan-200 text-[9.5px]">🧊 ICE B:${m.iceberg_buy||0} S:${m.iceberg_sell||0}</span>`);
        }

        const sessHtml = (m.sess_total_vol !== undefined && m.sess_total_vol > 0)
            ? `<div class="text-[10px] text-purple-300 mt-0.5">Sess: <span class="text-emerald-300">B:${fmtDelta(m.sess_buy_qty).replace('+','')} (${m.sess_buy_pct}%)</span> / <span class="text-rose-300">S:${fmtDelta(m.sess_sell_qty).replace('+','')} (${m.sess_sell_pct}%)</span> • CVD ${fmtDelta(m.sess_net_cvd)} • ${m.sess_vol_ratio ?? '--'}x (${m.sess_edge || ''})</div>`
            : '';

        const l3Html = m.live30_score !== undefined
            ? `<div class="text-[11px]"><span class="text-cyan-300 font-bold">L3: ${m.live30_score}/100</span> • <span class="text-emerald-300">B:${fmtDelta(m.buy_qty || 0).replace('+','')} (${m.buy_trades||0})</span> / <span class="text-rose-300">S:${fmtDelta(m.sell_qty || 0).replace('+','')} (${m.sell_trades||0})</span></div>
               <div class="text-[10.5px] text-white">Δ ${fmtDelta(m.net_delta)} • ${r.depth_ratio ?? '--'}x ${m.dominant_side || r.depth_bias || ''} • <span class="${Number(m.fut_price_change||0)>=0?'text-emerald-300':'text-rose-300'}">${m.fut_price_change !== null && m.fut_price_change !== undefined ? (Number(m.fut_price_change)>=0?'+':'')+Number(m.fut_price_change).toFixed(1)+'p' : '--'}</span> • Spf:${m.spoof_count || 0} • TBQ:${m.tbq_tsq_ratio ?? '--'}${m.vol_rank ? ' • #' + m.vol_rank + ' VOL' : ''}</div>
               <div class="flex flex-wrap gap-1 mt-1">${intraBadges.join('')}</div>
               ${sessHtml}`
            : `<div class="text-[11px]">${r.depth_ratio ?? '--'}x ${r.depth_bias || 'NEUTRAL'} <span class="text-gray-400">(${r.depth_score}/10)</span></div>`;

        const mainRow = `<tr class="hover:bg-slate-900/70 transition ${rowHighlight}">
            <td class="py-3 px-3 whitespace-nowrap">
                <div class="font-bold text-white text-sm">${r.candle_time}</div>
                <div class="text-[10px] text-gray-500">${r.trade_date} (${r.timeframe})</div>
            </td>
            <td class="py-3 px-3 whitespace-nowrap min-w-[230px]">${lifecycleHtml}</td>
            <td class="py-3 px-3 whitespace-nowrap">
                <div class="text-white font-bold">${Number(r.spot).toFixed(1)} <span class="text-[10px] text-gray-400 font-normal">/ V:${Number(r.vwap || 0).toFixed(1)}</span></div>
                <div class="text-[10px]">${vwapBadge}</div>
            </td>
            <td class="py-3 px-3 whitespace-nowrap">
                <span class="px-2 py-0.5 rounded border font-black ${scoreCls}">${score}%</span>
                <span class="ml-1 font-bold ${dirCls}">${r.direction}</span>
                ${tierBadge}
            </td>
            <td class="py-3 px-3 whitespace-nowrap">
                <div><span class="text-emerald-300 font-bold">${Math.round(r.stk_bull_cnt_pct)}%/${Math.round(r.stk_bull_wt_pct)}%</span> | <span class="text-rose-300 font-bold">${Math.round(r.stk_bear_cnt_pct)}%/${Math.round(r.stk_bear_wt_pct)}%</span></div>
                <div class="text-[10px] text-gray-400">Score: ${r.stock_score}/40</div>
            </td>
            <td class="py-3 px-3 whitespace-nowrap">
                <div><span class="text-emerald-300">Up ${Math.round(r.opt_up_wt_pct)}%</span> / <span class="text-rose-300">Dn ${Math.round(r.opt_down_wt_pct)}%</span></div>
                <div class="text-[10px] text-gray-400">Score: ${r.options_score}/30</div>
            </td>
            <td class="py-3 px-3 whitespace-nowrap">
                <div>${Number(r.oi_diff_pct) >= 0 ? '+' : ''}${Number(r.oi_diff_pct).toFixed(1)}% ${unwTags.length ? `<span class="text-amber-300 font-bold">[${unwTags.join(',')}]</span>` : ''}</div>
                <div class="text-[10px] text-gray-400">Wall: ${r.oi_wall_score}/10 • Sqz: ${r.oi_squeeze_score}/10</div>
            </td>
            <td class="py-3 px-3 whitespace-nowrap col-l3 ${showL3 ? '' : 'hidden'}">${l3Html}</td>
            <td class="py-3 px-3 whitespace-nowrap">
                <span class="px-2 py-0.5 rounded border font-bold text-[10px] ${stateCls}">${r.candle_state}</span>
                <div class="text-[10px] text-gray-300 mt-0.5">${r.verdict_text || '-'}</div>
            </td>
            <td class="py-3 px-3 text-[11px] text-gray-300 leading-snug col-reason ${showReason ? '' : 'hidden'}">${r.diagnostic_reason || '-'}</td>
            <td class="py-3 px-2 text-center">
                <button onclick="toggleRowDetail('${rowKey}')" class="px-2 py-1 rounded bg-slate-800 hover:bg-slate-700 text-sky-300 border border-slate-700 text-[10px] cursor-pointer">${isExpanded ? '−' : '+'}</button>
            </td>
        </tr>`;

        if (!isExpanded) return mainRow;

        const intraEvStr = m.intra_bar_events
            ? Object.entries(m.intra_bar_events).map(([ek, ev]) => `${ek} (x${ev.count || 1}${ev.lastSeen ? ' @ ' + ev.lastSeen : ''})`).join(', ')
            : 'None';

        const detailRow = `<tr class="bg-[#0a0e18] border-b border-gray-800">
            <td colspan="11" class="px-4 py-3 text-[11px] text-gray-300">
                <div class="grid grid-cols-2 md:grid-cols-4 lg:grid-cols-6 gap-3">
                    <div><span class="text-gray-500 block">FUT OHLC / Move</span><strong class="text-white">O:${m.fut_open ?? '--'} H:${m.fut_high ?? '--'} L:${m.fut_low ?? '--'} C:${m.fut_close ?? '--'} (${m.fut_price_change ?? '--'}p / R:${m.fut_price_range ?? '--'}p)</strong></div>
                    <div><span class="text-gray-500 block">Market Buy / Sell</span><strong class="text-emerald-300">${m.buy_qty ?? '--'} (${m.buy_trades ?? 0} trd)</strong> / <strong class="text-rose-300">${m.sell_qty ?? '--'} (${m.sell_trades ?? 0} trd)</strong></div>
                    <div><span class="text-gray-500 block">L3 Δ &amp; Effort Pts</span><strong class="text-cyan-300">Δ:${m.delta_pts ?? '--'}/30 • Eff:${m.effort_pts ?? '--'}/30 (${m.dynamics || 'NORMAL'})</strong></div>
                    <div><span class="text-gray-500 block">L3 CVD / Clip / Slice</span><strong class="text-cyan-300">CVD:${m.cvd_pts ?? '--'}/15 (${fmtDelta(m.cvd)}) • Clip:${m.avg_clip_qty ?? 0}</strong></div>
                    <div><span class="text-gray-500 block">Iceberg / Spoof / TBQ</span><strong class="text-cyan-300">Stl:${m.stealth_pts ?? '--'}/15 (B:${m.iceberg_buy||0} S:${m.iceberg_sell||0} Spf:${m.spoof_count||0}) • Book:${m.tbq_pts ?? '--'}/10 (${m.tbq_tsq_ratio ?? '--'})</strong></div>
                    <div><span class="text-gray-500 block">Intra-Bar L3 Events</span><strong class="text-amber-300">${intraEvStr}</strong></div>
                </div>
            </td>
        </tr>`;
        return mainRow + detailRow;
    }).join('');
}

function exportAuditCsv() {
    if (!CURRENT_LOGS.length) return;
    const headers = ['trade_date','candle_time','trade_lifecycle','spot','vwap','vwap_dist','vwap_state','vwap_valid','direction','total_score','candle_state','verdict_text','stk_bull_wt','stk_bear_wt','opt_up_wt','opt_down_wt','oi_diff_pct','depth_ratio','depth_bias','live30_score','net_delta','cvd','dynamics','intra_bar_events','sess_buy_qty','sess_sell_qty','sess_net_cvd','sess_vol_ratio','sess_edge','iceberg_buy','iceberg_sell','spoof_count','tbq_tsq_ratio','tier','diagnostic_reason'];
    const lines = [headers.join(',')];
    for (const r of CURRENT_LOGS) {
        let m = {};
        try { m = typeof r.matrix_json === 'string' ? JSON.parse(r.matrix_json) : (r.matrix_json || {}); } catch (_) {}
        const lc = getTradeLifecycleForCandle(r.trade_date, r.candle_time, Number(r.spot || 0)).map(x => `${x.phase}:${x.ver}:${x.trade.instrument}`).join(' | ');
        const intraStr = m.intra_bar_events ? Object.entries(m.intra_bar_events).map(([ek, ev]) => `${ek}(x${ev.count||1})`).join(' | ') : '';
        const row = [
            r.trade_date, r.candle_time, `"${lc}"`, r.spot, r.vwap, r.vwap_dist, r.vwap_state, r.vwap_valid,
            r.direction, r.total_score, r.candle_state, `"${(r.verdict_text||'').replace(/"/g,'""')}"`,
            r.stk_bull_wt_pct, r.stk_bear_wt_pct, r.opt_up_wt_pct, r.opt_down_wt_pct, r.oi_diff_pct,
            r.depth_ratio, r.depth_bias, m.live30_score ?? '', m.net_delta ?? '', m.cvd ?? '',
            m.dynamics ?? '', `"${intraStr}"`, m.sess_buy_qty ?? '', m.sess_sell_qty ?? '', m.sess_net_cvd ?? '', m.sess_vol_ratio ?? '', m.sess_edge ?? '',
            m.iceberg_buy ?? '', m.iceberg_sell ?? '', m.spoof_count ?? '', m.tbq_tsq_ratio ?? '', m.tier ?? '',
            `"${(r.diagnostic_reason||'').replace(/"/g,'""')}"`
        ];
        lines.push(row.join(','));
    }
    const blob = new Blob([lines.join('\n')], { type: 'text/csv' });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = `v2_candle_audit_${document.getElementById('flt-date').value || 'range'}.csv`;
    a.click();
}

let _auditAutoTimer = null;
function toggleAutoRefresh() {
    if (_auditAutoTimer) {
        clearInterval(_auditAutoTimer);
        _auditAutoTimer = null;
    }
    if (document.getElementById('chk-auto-refresh')?.checked) {
        _auditAutoTimer = setInterval(() => { loadAuditData(); loadVpAuditAlerts(); }, 30000);
    }
}

let _vpAuditAlerts = [];
async function loadVpAuditAlerts() {
    const dateVal = document.getElementById('flt-date')?.value || '{{ $selectedDate }}';
    try {
        const res = await fetch(`/api/multi-timeframe-v2/vp-shape-signal?date=${encodeURIComponent(dateVal)}`);
        const data = await res.json();
        _vpAuditAlerts = (data && data.success && Array.isArray(data.alerts)) ? data.alerts : [];
        renderVpAuditAlerts();
    } catch (_) {}
}

function renderVpAuditAlerts() {
    const showAPlus = document.getElementById('vp-audit-g-aplus')?.checked ?? true;
    const showA = document.getElementById('vp-audit-g-a')?.checked ?? true;
    const showB = document.getElementById('vp-audit-g-b')?.checked ?? false;

    const list = _vpAuditAlerts.filter(a => {
        if (a.grade === 'A+') return showAPlus;
        if (a.grade === 'A') return showA;
        return showB;
    });

    const wins = list.filter(a => a.outcome === 'T1_HIT' || a.outcome === 'IN_PROFIT').length;
    const total = list.length;
    const wr = total > 0 ? ((wins / total) * 100).toFixed(1) : '0.0';
    const netPts = list.reduce((s, a) => s + Number(a.outcome_pts || 0), 0).toFixed(1);

    const badge = document.getElementById('vp-audit-stats-badge');
    if (badge) {
        badge.textContent = total > 0
            ? `Win Rate: ${wr}% (${wins}/${total}) | Net: ${Number(netPts) >= 0 ? '+' : ''}${netPts} pts`
            : '0 alerts for selected grades';
        badge.className = `px-2 py-0.5 rounded bg-slate-900 border border-slate-700 text-[11px] font-mono font-bold ${Number(wr) >= 70 ? 'text-emerald-300' : 'text-amber-300'}`;
    }

    const grid = document.getElementById('vp-audit-alerts-grid');
    if (!grid) return;
    if (!list.length) {
        grid.innerHTML = '<div class="text-gray-500 text-xs col-span-full py-2">No VP Shape alerts stored for this date / grade filter.</div>';
        return;
    }

    grid.innerHTML = list.map(a => {
        const isWin = (a.outcome === 'T1_HIT' || a.outcome === 'IN_PROFIT');
        const outBadge = a.outcome === 'T1_HIT'
            ? `<span class="px-1.5 py-0.2 rounded bg-emerald-500/20 text-emerald-300 border border-emerald-500/40 font-black">✅ T1 HIT (+${a.outcome_pts}p @ ${a.exit_time})</span>`
            : (a.outcome === 'SL_HIT'
                ? `<span class="px-1.5 py-0.2 rounded bg-rose-500/20 text-rose-300 border border-rose-500/40 font-black">🛑 SL HIT (${a.outcome_pts}p @ ${a.exit_time})</span>`
                : `<span class="px-1.5 py-0.2 rounded ${isWin ? 'bg-emerald-950 text-emerald-300' : 'bg-rose-950 text-rose-300'} border border-slate-700 font-bold">${a.outcome} (${Number(a.outcome_pts) >= 0 ? '+' : ''}${a.outcome_pts}p)</span>`);
        const gCls = a.grade === 'A+' ? 'bg-emerald-500/20 text-emerald-300 border-emerald-400/50' : (a.grade === 'A' ? 'bg-cyan-500/20 text-cyan-300 border-cyan-400/50' : 'bg-slate-700 text-slate-300 border-slate-500');
        return `<div class="p-2.5 rounded-xl bg-[#0a0e18] border border-slate-800 space-y-1.5">
            <div class="flex items-center justify-between gap-1.5 flex-wrap">
                <div class="flex items-center gap-1.5">
                    <span class="px-1.5 py-0.2 rounded border text-[10px] font-black ${gCls}">${a.grade}</span>
                    <span class="font-black text-amber-300">${a.bar_time} · ${a.option_label || a.direction}</span>
                </div>
                ${outBadge}
            </div>
            <div class="text-[11px] text-gray-300">${a.reason}</div>
            <div class="text-[10px] text-gray-400 flex items-center justify-between border-t border-slate-800/80 pt-1">
                <span>Entry: <strong class="text-white">${a.price}</strong></span>
                <span>SL: <strong class="text-rose-300">${a.sl_price}</strong></span>
                <span>T1: <strong class="text-emerald-300">${a.t1_price}</strong></span>
                <span>Δ ${a.net_delta >= 0 ? '+' : ''}${a.net_delta}</span>
            </div>
        </div>`;
    }).join('');
}

document.getElementById('flt-date')?.addEventListener('change', loadVpAuditAlerts);
document.addEventListener('DOMContentLoaded', () => { loadAuditData(); loadVpAuditAlerts(); });
</script>
@endsection
