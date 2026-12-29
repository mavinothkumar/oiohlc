@extends('layouts.app')

@section('title', 'Alert Audit & Governance Lab')

@section('content')
<div class="min-h-screen bg-[#050811] text-slate-100 rounded-xl border border-slate-800 shadow-2xl overflow-hidden font-mono">
    {{-- Top Command Bar --}}
    <div class="px-4 py-3 bg-[#0b1220] border-b border-slate-800 flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            <div class="w-9 h-9 rounded-lg bg-gradient-to-br from-emerald-500/25 via-cyan-500/20 to-indigo-500/25 border border-emerald-400/40 flex items-center justify-center text-emerald-300 font-black text-xs">
                AA
            </div>
            <div>
                <h1 class="text-sm sm:text-base font-black tracking-wide text-white flex items-center gap-2">
                    Alert Audit &amp; Governance Lab
                    <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-cyan-500/15 text-cyan-300 border border-cyan-400/35">Multi-Day Leaderboard</span>
                </h1>
                <p class="text-[11px] text-slate-400">
                    Daily scored <code class="text-slate-300">unified_alert_logs</code> &amp; cross-source combos · Evidence to <b class="text-emerald-300">Promote</b>, <b class="text-amber-300">Tune</b>, or <b class="text-rose-300">Prune</b>
                </p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2 text-xs">
            <label class="flex items-center gap-1.5 bg-slate-950 border border-slate-700 rounded-lg px-2 py-1">
                <span class="text-slate-400">Date</span>
                <select id="aa-date" class="bg-transparent text-slate-100 focus:outline-none text-xs">
                    <option value="ALL" class="bg-slate-900">All Days</option>
                    @foreach($dates as $d)
                        <option value="{{ $d }}" class="bg-slate-900">{{ $d }}</option>
                    @endforeach
                </select>
            </label>
            <button type="button" id="aa-run-btn" class="px-3 py-1.5 rounded-lg bg-emerald-600/90 hover:bg-emerald-500 text-white font-bold border border-emerald-400/40 transition cursor-pointer">
                ↻ Run Audit Now
            </button>
            <button type="button" onclick="window.UnifiedAlertLog?.openDrawer()" class="px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-100 font-bold border border-slate-600 transition cursor-pointer">
                🔔 Raw Alert History
            </button>
        </div>
    </div>

    <div id="aa-toast" class="hidden mx-4 mt-3 px-3 py-2 rounded-lg border border-emerald-500/40 bg-emerald-950/50 text-emerald-200 text-xs"></div>

    {{-- KPI Strip --}}
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-2.5 p-4 pb-2">
        <div class="rounded-lg bg-[#0b1322] border border-slate-800 p-3">
            <div class="text-[10px] uppercase tracking-wider text-slate-400">Alerts Audited</div>
            <div id="kpi-total" class="text-xl font-black text-white mt-1">—</div>
            <div id="kpi-days" class="text-[10px] text-slate-400 mt-0.5">— days tracked</div>
        </div>
        <div class="rounded-lg bg-[#071812] border border-emerald-500/35 p-3">
            <div class="text-[10px] uppercase tracking-wider text-emerald-300/80">Promote (Single)</div>
            <div id="kpi-promote" class="text-xl font-black text-emerald-300 mt-1">—</div>
            <div class="text-[10px] text-emerald-400/70 mt-0.5">WR30 ≥ 75% &amp; +15p</div>
        </div>
        <div class="rounded-lg bg-[#071622] border border-cyan-500/35 p-3">
            <div class="text-[10px] uppercase tracking-wider text-cyan-300/80">Winning Combos</div>
            <div id="kpi-combos" class="text-xl font-black text-cyan-300 mt-1">—</div>
            <div class="text-[10px] text-cyan-400/70 mt-0.5">2-source ±5m edge</div>
        </div>
        <div class="rounded-lg bg-[#1d0b10] border border-rose-500/35 p-3">
            <div class="text-[10px] uppercase tracking-wider text-rose-300/80">Prune Candidates</div>
            <div id="kpi-prune" class="text-xl font-black text-rose-300 mt-1">—</div>
            <div class="text-[10px] text-rose-400/70 mt-0.5">WR30 ≤ 35% (n≥5)</div>
        </div>
        <div class="rounded-lg bg-[#1b1407] border border-amber-500/35 p-3">
            <div class="text-[10px] uppercase tracking-wider text-amber-300/80">Open Findings</div>
            <div id="kpi-findings" class="text-xl font-black text-amber-300 mt-1">—</div>
            <div id="kpi-bugs" class="text-[10px] text-amber-400/70 mt-0.5">— bugs / leaks</div>
        </div>
        <div class="rounded-lg bg-[#0f131f] border border-slate-700 p-3">
            <div class="text-[10px] uppercase tracking-wider text-slate-400">Neutral Flood</div>
            <div id="kpi-noise" class="text-xl font-black text-slate-200 mt-1">—</div>
            <div class="text-[10px] text-slate-400 mt-0.5">non-directional rows</div>
        </div>
    </div>

    {{-- Tabs & Filters --}}
    <div class="px-4 py-2 border-b border-slate-800 flex flex-wrap items-center justify-between gap-2 bg-[#080f1c]">
        <div class="flex items-center gap-1.5 text-xs">
            <button type="button" data-tab="leaderboard" class="aa-tab px-3 py-1.5 rounded-lg font-bold bg-cyan-600 text-white border border-cyan-400/50 cursor-pointer">
                🏆 Leaderboard
            </button>
            <button type="button" data-tab="scorecards" class="aa-tab px-3 py-1.5 rounded-lg font-bold bg-slate-900 text-slate-300 border border-slate-700 hover:bg-slate-800 cursor-pointer">
                📅 Daily Scorecards
            </button>
            <button type="button" data-tab="findings" class="aa-tab px-3 py-1.5 rounded-lg font-bold bg-slate-900 text-slate-300 border border-slate-700 hover:bg-slate-800 cursor-pointer">
                🛠️ Findings &amp; Prune Queue
            </button>
            <button type="button" data-tab="calibration" class="aa-tab px-3 py-1.5 rounded-lg font-bold bg-slate-900 text-slate-300 border border-slate-700 hover:bg-slate-800 cursor-pointer">
                🎯 Meter Calibration
            </button>
        </div>

        <div class="flex flex-wrap items-center gap-1.5 text-[11px]">
            <select id="aa-type" class="rounded bg-slate-900 border border-slate-700 px-2 py-1 text-slate-100">
                <option value="ALL">Single + Combo</option>
                <option value="SINGLE">Single Only</option>
                <option value="COMBO">Combo Only</option>
            </select>
            <select id="aa-dir" class="rounded bg-slate-900 border border-slate-700 px-2 py-1 text-slate-100">
                <option value="ALL">All Bias</option>
                <option value="BULLISH">Bullish</option>
                <option value="BEARISH">Bearish</option>
                <option value="NEUTRAL">Neutral</option>
            </select>
            <select id="aa-verdict" class="rounded bg-slate-900 border border-slate-700 px-2 py-1 text-slate-100">
                <option value="ALL">All Verdicts</option>
                <option value="PROMOTE">PROMOTE</option>
                <option value="KEEP">KEEP</option>
                <option value="MONITOR">MONITOR</option>
                <option value="TUNE">TUNE</option>
                <option value="PRUNE_CANDIDATE">PRUNE_CANDIDATE</option>
                <option value="NOISE_NEUTRAL">NOISE_NEUTRAL</option>
                <option value="LOW_SAMPLE">LOW_SAMPLE</option>
            </select>
            <select id="aa-fcat" class="hidden rounded bg-slate-900 border border-slate-700 px-2 py-1 text-slate-100">
                <option value="ALL">All Categories</option>
                <option value="PRUNE">PRUNE</option>
                <option value="TUNE">TUNE</option>
                <option value="BUG">BUG</option>
                <option value="COMBO_EDGE">COMBO_EDGE</option>
                <option value="KEEP">KEEP</option>
            </select>
            <select id="aa-fstatus" class="hidden rounded bg-slate-900 border border-slate-700 px-2 py-1 text-slate-100">
                <option value="ALL">All Statuses</option>
                <option value="OPEN">OPEN</option>
                <option value="MONITORING">MONITORING</option>
                <option value="APPROVED">APPROVED</option>
                <option value="IMPLEMENTED">IMPLEMENTED</option>
                <option value="REMOVED">REMOVED</option>
                <option value="REJECTED">REJECTED</option>
            </select>
            <input id="aa-search" type="text" placeholder="Search source / alert..." class="rounded bg-slate-900 border border-slate-700 px-2.5 py-1 text-slate-100 placeholder-slate-500 w-44 focus:outline-none focus:border-cyan-400" />
        </div>
    </div>

    {{-- Tab Panels --}}
    <div class="p-4">
        {{-- Leaderboard --}}
        <div id="panel-leaderboard" class="overflow-x-auto rounded-lg border border-slate-800 bg-[#080e1a]">
            <table class="w-full text-[11px] text-left border-collapse">
                <thead class="bg-[#0e1729] text-slate-300 uppercase text-[10px] border-b border-slate-800">
                    <tr>
                        <th class="px-3 py-2">Type</th>
                        <th class="px-3 py-2">Source</th>
                        <th class="px-3 py-2">Alert Type / Combo</th>
                        <th class="px-3 py-2">Dir</th>
                        <th class="px-2 py-2 text-right">Days</th>
                        <th class="px-2 py-2 text-right">Total</th>
                        <th class="px-2 py-2 text-right">n30</th>
                        <th class="px-2 py-2 text-right">5m WR/Avg</th>
                        <th class="px-2 py-2 text-right">15m WR/Avg</th>
                        <th class="px-2 py-2 text-right">30m WR/Avg</th>
                        <th class="px-2 py-2 text-right">MFE30</th>
                        <th class="px-2 py-2 text-right">MAE30</th>
                        <th class="px-2 py-2 text-right">≥20p</th>
                        <th class="px-3 py-2 text-center">Verdict</th>
                    </tr>
                </thead>
                <tbody id="tbody-leaderboard" class="divide-y divide-slate-800/70"></tbody>
            </table>
        </div>

        {{-- Daily Scorecards --}}
        <div id="panel-scorecards" class="hidden overflow-x-auto rounded-lg border border-slate-800 bg-[#080e1a]">
            <table class="w-full text-[11px] text-left border-collapse">
                <thead class="bg-[#0e1729] text-slate-300 uppercase text-[10px] border-b border-slate-800">
                    <tr>
                        <th class="px-3 py-2">Date</th>
                        <th class="px-2 py-2">Type</th>
                        <th class="px-3 py-2">Source</th>
                        <th class="px-3 py-2">Alert Type</th>
                        <th class="px-2 py-2">Dir</th>
                        <th class="px-2 py-2 text-right">Cnt</th>
                        <th class="px-2 py-2 text-right">WR15</th>
                        <th class="px-2 py-2 text-right">WR30</th>
                        <th class="px-2 py-2 text-right">Avg30</th>
                        <th class="px-2 py-2 text-right">MFE/MAE</th>
                        <th class="px-2 py-2 text-center">Verdict</th>
                        <th class="px-3 py-2">Samples</th>
                    </tr>
                </thead>
                <tbody id="tbody-scorecards" class="divide-y divide-slate-800/70"></tbody>
            </table>
        </div>

        {{-- Findings Queue --}}
        <div id="panel-findings" class="hidden space-y-2.5"></div>

        {{-- Meter Calibration & Per-Source Thresholds --}}
        <div id="panel-calibration" class="hidden space-y-4">
            {{-- Controls bar --}}
            <div class="rounded-lg border border-slate-800 bg-[#080e1a] p-3 flex flex-wrap items-center justify-between gap-3 text-xs">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="font-black text-cyan-300">Meter Replay Backtest</span>
                    <span class="text-[10.5px] text-slate-400">Zero look-ahead simulation using current thresholds</span>
                </div>
                <div class="flex flex-wrap items-center gap-2 text-[11px]">
                    <label class="flex items-center gap-1.5 bg-slate-950 border border-slate-700 rounded px-2 py-1">
                        <span class="text-slate-400">Window</span>
                        <select id="cal-window" class="bg-transparent text-slate-100 focus:outline-none">
                            <option value="15m" class="bg-slate-900">15m</option>
                            <option value="30m" class="bg-slate-900">30m</option>
                            <option value="1h" class="bg-slate-900">1h</option>
                            <option value="session" class="bg-slate-900">Full Session</option>
                        </select>
                    </label>
                    <label class="flex items-center gap-1.5 bg-slate-950 border border-slate-700 rounded px-2 py-1">
                        <span class="text-slate-400">Step</span>
                        <select id="cal-step" class="bg-transparent text-slate-100 focus:outline-none">
                            <option value="5" class="bg-slate-900">5 min</option>
                            <option value="10" class="bg-slate-900">10 min</option>
                            <option value="15" class="bg-slate-900">15 min</option>
                        </select>
                    </label>
                    <button type="button" id="cal-run-btn" class="px-3 py-1 rounded bg-cyan-600 hover:bg-cyan-500 text-white font-bold border border-cyan-400/40 cursor-pointer">
                        ↻ Run Backtest
                    </button>
                </div>
            </div>

            {{-- Signal Bucket Backtest Table --}}
            <div class="overflow-x-auto rounded-lg border border-slate-800 bg-[#080e1a]">
                <div class="px-3 py-2 border-b border-slate-800 flex items-center justify-between">
                    <span class="text-[11px] font-black text-white">Aggregate Meter Performance by Signal Bucket</span>
                    <span id="cal-meta" class="text-[10px] text-slate-400">—</span>
                </div>
                <table class="w-full text-[11px] text-left border-collapse">
                    <thead class="bg-[#0e1729] text-slate-300 uppercase text-[10px] border-b border-slate-800">
                        <tr>
                            <th class="px-3 py-2">Signal State</th>
                            <th class="px-2 py-2 text-right">Checkpoints</th>
                            <th class="px-2 py-2 text-right">5m WR / Avg</th>
                            <th class="px-2 py-2 text-right">15m WR / Avg</th>
                            <th class="px-2 py-2 text-right">30m WR / Avg</th>
                            <th class="px-2 py-2 text-right">Avg MFE30</th>
                            <th class="px-2 py-2 text-right">Avg MAE30</th>
                        </tr>
                    </thead>
                    <tbody id="tbody-cal-buckets" class="divide-y divide-slate-800/70">
                        <tr><td colspan="7" class="px-4 py-6 text-center text-slate-400">Open this tab or click Run Backtest to simulate.</td></tr>
                    </tbody>
                </table>
            </div>

            {{-- Per-Source Classification & Threshold Editor --}}
            <div class="overflow-x-auto rounded-lg border border-slate-800 bg-[#080e1a]">
                <div class="px-3 py-2 border-b border-slate-800 flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <div class="text-[11px] font-black text-white">Per-Source Thresholds &amp; Classifications (<code class="text-cyan-300">alert_source_classifications</code>)</div>
                        <div class="text-[9.5px] text-slate-400">Changes apply immediately to the Alert History meter and the replay backtest above.</div>
                    </div>
                </div>
                <table class="w-full text-[10.5px] text-left border-collapse">
                    <thead class="bg-[#0e1729] text-slate-300 uppercase text-[9.5px] border-b border-slate-800">
                        <tr>
                            <th class="px-2.5 py-2">Source</th>
                            <th class="px-2 py-2">Pillar</th>
                            <th class="px-2 py-2">Verdict Override</th>
                            <th class="px-2 py-2 text-right">Weight ×</th>
                            <th class="px-2 py-2 text-right" title="Adverse move (pts) breaking anchor level">Inval Pts</th>
                            <th class="px-2 py-2 text-right" title="Favorable move (pts) confirming anchor">Conf Pts</th>
                            <th class="px-2 py-2 text-right" title="Move (pts) flagged as extended/late">Ext Pts</th>
                            <th class="px-2 py-2 text-center">Hide Def.</th>
                            <th class="px-2 py-2 text-center">Action</th>
                        </tr>
                    </thead>
                    <tbody id="tbody-cal-classes" class="divide-y divide-slate-800/70"></tbody>
                </table>
            </div>

            {{-- Recent Replay Checkpoints --}}
            <details class="rounded-lg border border-slate-800 bg-[#080e1a] overflow-hidden">
                <summary class="px-3 py-2 cursor-pointer text-[11px] font-black text-slate-200 hover:text-white select-none">
                    Recent Replay Checkpoints (click to expand)
                </summary>
                <div class="overflow-x-auto border-t border-slate-800">
                    <table class="w-full text-[10.5px] text-left border-collapse">
                        <thead class="bg-[#0e1729] text-slate-300 uppercase text-[9.5px] border-b border-slate-800">
                            <tr>
                                <th class="px-2.5 py-1.5">Date</th>
                                <th class="px-2 py-1.5">Time</th>
                                <th class="px-2 py-1.5">Signal</th>
                                <th class="px-2 py-1.5 text-right">Score</th>
                                <th class="px-2 py-1.5">Trust</th>
                                <th class="px-2 py-1.5 text-right">B / S</th>
                                <th class="px-2 py-1.5 text-right">Spot</th>
                                <th class="px-2 py-1.5 text-right">+5m</th>
                                <th class="px-2 py-1.5 text-right">+15m</th>
                                <th class="px-2 py-1.5 text-right">+30m</th>
                            </tr>
                        </thead>
                        <tbody id="tbody-cal-samples" class="divide-y divide-slate-800/60"></tbody>
                    </table>
                </div>
            </details>
        </div>
    </div>
</div>

<script>
(() => {
    const CSRF = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const API_DATA = @json(route('api.labs.alert-audit.data'));
    const API_RUN = @json(route('api.labs.alert-audit.run'));
    const API_FINDING_BASE = @json(url('/api/labs/alert-audit/findings'));
    const API_CALIBRATION = @json(route('api.labs.alert-audit.calibration'));
    const API_CLASS_SAVE = @json(route('api.labs.alert-audit.classifications.save'));

    let activeTab = 'leaderboard';
    let debounceTimer = null;

    const $ = (id) => document.getElementById(id);
    const esc = (s) => String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    const fmtP = (v) => v === null || v === undefined ? '—' : `${Number(v) >= 0 ? '+' : ''}${Number(v).toFixed(1)}p`;
    const fmtWr = (wr, avg) => wr === null || wr === undefined ? '—' : `<span class="${wr >= 70 ? 'text-emerald-300 font-bold' : (wr <= 35 ? 'text-rose-300 font-bold' : 'text-slate-200')}">${Number(wr).toFixed(0)}%</span> <span class="text-slate-400">(${fmtP(avg)})</span>`;

    const verdictBadge = (v) => {
        const map = {
            PROMOTE: 'bg-emerald-500/20 border-emerald-400/50 text-emerald-300',
            KEEP: 'bg-cyan-500/20 border-cyan-400/50 text-cyan-300',
            MONITOR: 'bg-slate-700/50 border-slate-500/50 text-slate-300',
            TUNE: 'bg-amber-500/20 border-amber-400/50 text-amber-300',
            PRUNE_CANDIDATE: 'bg-rose-500/25 border-rose-400/50 text-rose-300',
            NOISE_NEUTRAL: 'bg-purple-500/20 border-purple-400/40 text-purple-300',
            LOW_SAMPLE: 'bg-slate-800 border-slate-700 text-slate-400',
        };
        return `<span class="px-1.5 py-0.5 rounded border text-[9.5px] font-black whitespace-nowrap ${map[v] || map.MONITOR}">${esc(v)}</span>`;
    };

    const dirBadge = (d) => {
        if (d === 'BULLISH') return '<span class="text-emerald-300 font-bold">▲ BULL</span>';
        if (d === 'BEARISH') return '<span class="text-rose-300 font-bold">▼ BEAR</span>';
        return '<span class="text-slate-400">● NEUT</span>';
    };

    function showToast(msg, isErr = false) {
        const el = $('aa-toast');
        el.textContent = msg;
        el.className = `mx-4 mt-3 px-3 py-2 rounded-lg border text-xs ${isErr ? 'border-rose-500/40 bg-rose-950/50 text-rose-200' : 'border-emerald-500/40 bg-emerald-950/50 text-emerald-200'}`;
        setTimeout(() => el.classList.add('hidden'), 6000);
    }

    async function load() {
        const params = new URLSearchParams({
            date: $('aa-date').value || 'ALL',
            type: $('aa-type').value,
            direction: $('aa-dir').value,
            verdict: $('aa-verdict').value,
            finding_category: $('aa-fcat').value,
            finding_status: $('aa-fstatus').value,
            q: $('aa-search').value.trim(),
        });

        const res = await fetch(`${API_DATA}?${params.toString()}`, { headers: { Accept: 'application/json' } });
        if (!res.ok) {
            showToast('Failed to load Alert Audit data.', true);
            return;
        }
        const json = await res.json();

        // KPIs
        const k = json.kpis || {};
        $('kpi-total').textContent = (k.total_alerts ?? 0).toLocaleString();
        $('kpi-days').textContent = `${k.days_tracked ?? 0} day(s) tracked`;
        $('kpi-promote').textContent = k.promote_count ?? 0;
        $('kpi-combos').textContent = k.combo_edge_count ?? 0;
        $('kpi-prune').textContent = k.prune_count ?? 0;
        $('kpi-findings').textContent = k.open_findings ?? 0;
        $('kpi-bugs').textContent = `${k.bugs_open ?? 0} off-hours / bug(s)`;
        $('kpi-noise').textContent = (k.neutral_noise ?? 0).toLocaleString();

        // Leaderboard
        const lb = json.leaderboard || [];
        $('tbody-leaderboard').innerHTML = lb.length ? lb.map((r) => `
            <tr class="hover:bg-slate-800/40">
                <td class="px-3 py-2">${r.is_combo ? '<span class="px-1.5 py-0.5 rounded bg-cyan-500/20 text-cyan-300 text-[9.5px] font-bold">COMBO</span>' : '<span class="text-slate-400 text-[9.5px]">SINGLE</span>'}</td>
                <td class="px-3 py-2 font-bold text-slate-200 whitespace-nowrap">${esc(r.source)}</td>
                <td class="px-3 py-2 text-white font-semibold">${esc(r.alert_type)}</td>
                <td class="px-3 py-2 whitespace-nowrap">${dirBadge(r.direction)}</td>
                <td class="px-2 py-2 text-right text-slate-300">${r.days}</td>
                <td class="px-2 py-2 text-right text-slate-200 font-bold">${r.total_count}</td>
                <td class="px-2 py-2 text-right text-slate-300">${r.n30 ?? 0}</td>
                <td class="px-2 py-2 text-right whitespace-nowrap">${fmtWr(r.wr5, r.avg5)}</td>
                <td class="px-2 py-2 text-right whitespace-nowrap">${fmtWr(r.wr15, r.avg15)}</td>
                <td class="px-2 py-2 text-right whitespace-nowrap">${fmtWr(r.wr30, r.avg30)}</td>
                <td class="px-2 py-2 text-right text-emerald-300">${r.avg_mfe30 !== null ? fmtP(r.avg_mfe30) : '—'}</td>
                <td class="px-2 py-2 text-right text-rose-300">${r.avg_mae30 !== null ? fmtP(r.avg_mae30) : '—'}</td>
                <td class="px-2 py-2 text-right text-amber-300">${r.hit_20p ?? 0}</td>
                <td class="px-3 py-2 text-center">${verdictBadge(r.verdict)}</td>
            </tr>
        `).join('') : '<tr><td colspan="14" class="px-4 py-10 text-center text-slate-400">No leaderboard rows match filters.</td></tr>';

        // Daily Scorecards
        const sc = json.scorecards || [];
        $('tbody-scorecards').innerHTML = sc.length ? sc.map((r) => `
            <tr class="hover:bg-slate-800/40">
                <td class="px-3 py-2 text-slate-300 whitespace-nowrap">${esc(r.trade_date)}</td>
                <td class="px-2 py-2">${r.is_combo ? '<span class="text-cyan-300 font-bold text-[9.5px]">COMBO</span>' : '<span class="text-slate-400 text-[9.5px]">SINGLE</span>'}</td>
                <td class="px-3 py-2 text-slate-200 font-bold whitespace-nowrap">${esc(r.source)}</td>
                <td class="px-3 py-2 text-white">${esc(r.alert_type)}</td>
                <td class="px-2 py-2 whitespace-nowrap">${dirBadge(r.direction)}</td>
                <td class="px-2 py-2 text-right font-bold">${r.total_count}</td>
                <td class="px-2 py-2 text-right">${r.wr_15m !== null ? `${Number(r.wr_15m).toFixed(0)}%` : '—'}</td>
                <td class="px-2 py-2 text-right">${r.wr_30m !== null ? `${Number(r.wr_30m).toFixed(0)}%` : '—'}</td>
                <td class="px-2 py-2 text-right">${r.avg_30m !== null ? fmtP(r.avg_30m) : '—'}</td>
                <td class="px-2 py-2 text-right whitespace-nowrap"><span class="text-emerald-300">${r.avg_mfe_30m !== null ? fmtP(r.avg_mfe_30m) : '—'}</span> / <span class="text-rose-300">${r.avg_mae_30m !== null ? fmtP(r.avg_mae_30m) : '—'}</span></td>
                <td class="px-2 py-2 text-center">${verdictBadge(r.verdict)}</td>
                <td class="px-3 py-2 text-slate-400 text-[10px]">${esc((r.sample_times || []).join(', '))}</td>
            </tr>
        `).join('') : '<tr><td colspan="12" class="px-4 py-10 text-center text-slate-400">No daily scorecards match filters.</td></tr>';

        // Findings Queue
        const fs = json.findings || [];
        const catColor = {
            PRUNE: 'border-rose-500/40 bg-rose-950/20',
            BUG: 'border-amber-500/40 bg-amber-950/20',
            TUNE: 'border-purple-500/40 bg-purple-950/20',
            COMBO_EDGE: 'border-emerald-500/40 bg-emerald-950/20',
            KEEP: 'border-cyan-500/40 bg-cyan-950/20',
        };
        $('panel-findings').innerHTML = fs.length ? fs.map((f) => `
            <div class="rounded-lg border p-3 ${catColor[f.category] || 'border-slate-700 bg-slate-900/40'}">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div class="flex items-center gap-1.5 flex-wrap">
                        <span class="px-1.5 py-0.5 rounded bg-slate-900 border border-slate-600 text-[9.5px] font-black text-white">${esc(f.category)}</span>
                        <span class="px-1.5 py-0.5 rounded bg-slate-800 text-[9.5px] font-bold ${f.severity === 'HIGH' ? 'text-rose-300' : 'text-amber-300'}">${esc(f.severity)}</span>
                        <span class="text-[10px] text-slate-400">${esc(f.trade_date)} · ${esc(f.source)}</span>
                    </div>
                    <select data-finding-id="${f.id}" class="aa-status-sel rounded bg-slate-950 border border-slate-600 px-2 py-1 text-[10px] font-bold text-slate-100 cursor-pointer">
                        ${['OPEN', 'MONITORING', 'APPROVED', 'IMPLEMENTED', 'REMOVED', 'REJECTED'].map((s) => `<option value="${s}" ${f.status === s ? 'selected' : ''}>${s}</option>`).join('')}
                    </select>
                </div>
                <div class="mt-1.5 text-xs font-black text-white">${esc(f.title)}</div>
                <div class="mt-1 text-[11px] text-slate-300">${esc(f.evidence)}</div>
                ${f.proposed_action ? `<div class="mt-1 text-[10.5px] text-cyan-300">→ Action: ${esc(f.proposed_action)}</div>` : ''}
            </div>
        `).join('') : '<div class="rounded-lg border border-slate-800 bg-[#080e1a] p-10 text-center text-slate-400 text-xs">No findings match the selected filters.</div>';

        document.querySelectorAll('.aa-status-sel').forEach((sel) => {
            sel.addEventListener('change', async () => {
                const res = await fetch(`${API_FINDING_BASE}/${sel.dataset.findingId}/status`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF },
                    body: JSON.stringify({ status: sel.value }),
                });
                if (res.ok) {
                    showToast(`Finding #${sel.dataset.findingId} updated to ${sel.value}.`);
                    load();
                } else {
                    showToast('Failed to update finding status.', true);
                }
            });
        });
    }

    const sigBadge = (s) => {
        const map = {
            STRONG_BUY: 'bg-emerald-500/25 border-emerald-400 text-emerald-200',
            LEAN_BUY: 'bg-emerald-500/15 border-emerald-500/50 text-emerald-300',
            STRONG_SELL: 'bg-rose-500/25 border-rose-400 text-rose-200',
            LEAN_SELL: 'bg-rose-500/15 border-rose-500/50 text-rose-300',
            CONFLICT_CHOP: 'bg-amber-500/20 border-amber-400/60 text-amber-200',
            NO_SIGNAL: 'bg-slate-800 border-slate-600 text-slate-400',
        };
        return `<span class="px-1.5 py-0.5 rounded border text-[9.5px] font-black whitespace-nowrap ${map[s] || map.NO_SIGNAL}">${esc(s)}</span>`;
    };

    async function loadCalibration() {
        const btn = $('cal-run-btn');
        if (btn) { btn.disabled = true; btn.textContent = '⏳ Simulating...'; }
        $('tbody-cal-buckets').innerHTML = '<tr><td colspan="7" class="px-4 py-6 text-center text-sky-300">Running zero-lookahead replay backtest…</td></tr>';
        try {
            const params = new URLSearchParams({
                date: $('aa-date').value || 'ALL',
                window: $('cal-window').value || '15m',
                step_min: $('cal-step').value || '5',
            });
            const res = await fetch(`${API_CALIBRATION}?${params.toString()}`, { headers: { Accept: 'application/json' } });
            if (!res.ok) {
                showToast('Failed to run meter calibration backtest.', true);
                return;
            }
            const json = await res.json();
            const bt = json.backtest || {};
            $('cal-meta').textContent = `${(bt.dates || []).length} day(s) · ${bt.total_points ?? 0} checkpoints · ${bt.window || '15m'} window · ${bt.step_min || 5}m step`;

            const buckets = bt.buckets || [];
            $('tbody-cal-buckets').innerHTML = buckets.map((b) => {
                const wrCell = (wr, avg) => b.is_directional
                    ? fmtWr(wr, avg)
                    : (avg !== null ? `<span class="text-slate-400">|avg| ${Math.abs(Number(avg)).toFixed(1)}p</span>` : '—');
                return `
                <tr class="hover:bg-slate-800/40">
                    <td class="px-3 py-2">${sigBadge(b.signal)}</td>
                    <td class="px-2 py-2 text-right font-bold text-slate-200">${b.count}</td>
                    <td class="px-2 py-2 text-right whitespace-nowrap">${wrCell(b.wr5, b.avg5)}</td>
                    <td class="px-2 py-2 text-right whitespace-nowrap">${wrCell(b.wr15, b.avg15)}</td>
                    <td class="px-2 py-2 text-right whitespace-nowrap">${wrCell(b.wr30, b.avg30)}</td>
                    <td class="px-2 py-2 text-right text-emerald-300">${b.avg_mfe30 !== null ? fmtP(b.avg_mfe30) : '—'}</td>
                    <td class="px-2 py-2 text-right text-rose-300">${b.avg_mae30 !== null ? fmtP(b.avg_mae30) : '—'}</td>
                </tr>`;
            }).join('');

            const samples = bt.samples || [];
            $('tbody-cal-samples').innerHTML = samples.length ? samples.map((s) => `
                <tr class="hover:bg-slate-800/30">
                    <td class="px-2.5 py-1.5 text-slate-400 whitespace-nowrap">${esc(s.trade_date)}</td>
                    <td class="px-2 py-1.5 text-sky-300">${esc(s.time)}</td>
                    <td class="px-2 py-1.5">${sigBadge(s.signal)}</td>
                    <td class="px-2 py-1.5 text-right font-bold ${s.score >= 25 ? 'text-emerald-300' : (s.score <= -25 ? 'text-rose-300' : 'text-slate-300')}">${s.score > 0 ? '+' + s.score : s.score}</td>
                    <td class="px-2 py-1.5 text-slate-300">${esc(s.trust)}</td>
                    <td class="px-2 py-1.5 text-right text-slate-400">${s.bull_count}/${s.bear_count}</td>
                    <td class="px-2 py-1.5 text-right text-slate-200">${Number(s.spot).toFixed(1)}</td>
                    <td class="px-2 py-1.5 text-right ${s.f5 >= 0 ? 'text-emerald-300' : 'text-rose-300'}">${fmtP(s.f5)}</td>
                    <td class="px-2 py-1.5 text-right ${s.f15 >= 0 ? 'text-emerald-300' : 'text-rose-300'}">${fmtP(s.f15)}</td>
                    <td class="px-2 py-1.5 text-right ${s.f30 >= 0 ? 'text-emerald-300' : 'text-rose-300'}">${fmtP(s.f30)}</td>
                </tr>
            `).join('') : '<tr><td colspan="10" class="px-4 py-6 text-center text-slate-400">No replay checkpoints found.</td></tr>';

            const classes = json.classifications || [];
            $('tbody-cal-classes').innerHTML = classes.map((c, idx) => `
                <tr class="hover:bg-slate-800/30" data-cls-row="${idx}">
                    <td class="px-2.5 py-1.5 font-bold text-slate-100 whitespace-nowrap">
                        ${esc(c.source)}${c.alert_type && c.alert_type !== '*' ? `<div class="text-[9px] text-cyan-300 font-normal">${esc(c.alert_type)}</div>` : ''}
                        <input type="hidden" data-f="source" value="${esc(c.source)}" />
                        <input type="hidden" data-f="alert_type" value="${esc(c.alert_type || '*')}" />
                    </td>
                    <td class="px-2 py-1.5">
                        <select data-f="pillar" class="rounded bg-slate-950 border border-slate-700 px-1.5 py-0.5 text-[10px] text-slate-100">
                            ${['STRUCTURE', 'ORDER_FLOW', 'EXECUTION', 'NOISE'].map((p) => `<option value="${p}" ${c.pillar === p ? 'selected' : ''}>${p}</option>`).join('')}
                        </select>
                    </td>
                    <td class="px-2 py-1.5">
                        <select data-f="verdict_override" class="rounded bg-slate-950 border border-slate-700 px-1.5 py-0.5 text-[10px] text-slate-100">
                            <option value="">Auto (Scorecard)</option>
                            ${['PROMOTE', 'KEEP', 'MONITOR', 'TUNE', 'PRUNE_CANDIDATE', 'NOISE_NEUTRAL'].map((v) => `<option value="${v}" ${c.verdict_override === v ? 'selected' : ''}>${v}</option>`).join('')}
                        </select>
                    </td>
                    <td class="px-2 py-1.5 text-right">
                        <input data-f="weight_multiplier" type="number" step="0.1" min="0" max="5" placeholder="auto" value="${c.weight_multiplier !== null && c.weight_multiplier !== undefined ? c.weight_multiplier : ''}" class="w-14 text-right rounded bg-slate-950 border border-slate-700 px-1.5 py-0.5 text-[10px] text-slate-100" />
                    </td>
                    <td class="px-2 py-1.5 text-right">
                        <input data-f="invalidation_pts" type="number" step="1" min="1" max="200" value="${c.invalidation_pts}" class="w-14 text-right rounded bg-slate-950 border border-slate-700 px-1.5 py-0.5 text-[10px] text-rose-200" />
                    </td>
                    <td class="px-2 py-1.5 text-right">
                        <input data-f="confirmation_pts" type="number" step="1" min="1" max="200" value="${c.confirmation_pts}" class="w-14 text-right rounded bg-slate-950 border border-slate-700 px-1.5 py-0.5 text-[10px] text-emerald-200" />
                    </td>
                    <td class="px-2 py-1.5 text-right">
                        <input data-f="extension_pts" type="number" step="1" min="2" max="500" value="${c.extension_pts}" class="w-14 text-right rounded bg-slate-950 border border-slate-700 px-1.5 py-0.5 text-[10px] text-amber-200" />
                    </td>
                    <td class="px-2 py-1.5 text-center">
                        <input data-f="is_hidden_by_default" type="checkbox" ${c.is_hidden_by_default ? 'checked' : ''} class="accent-rose-400 cursor-pointer" />
                    </td>
                    <td class="px-2 py-1.5 text-center">
                        <button type="button" class="cal-save-btn px-2 py-0.5 rounded bg-emerald-600/80 hover:bg-emerald-500 text-white text-[9.5px] font-bold cursor-pointer">Save</button>
                    </td>
                </tr>
            `).join('');

            document.querySelectorAll('.cal-save-btn').forEach((sBtn) => {
                sBtn.addEventListener('click', async () => {
                    const tr = sBtn.closest('tr');
                    const payload = {
                        source: tr.querySelector('[data-f="source"]').value,
                        alert_type: tr.querySelector('[data-f="alert_type"]').value || '*',
                        pillar: tr.querySelector('[data-f="pillar"]').value,
                        verdict_override: tr.querySelector('[data-f="verdict_override"]').value || null,
                        weight_multiplier: tr.querySelector('[data-f="weight_multiplier"]').value !== '' ? Number(tr.querySelector('[data-f="weight_multiplier"]').value) : null,
                        invalidation_pts: Number(tr.querySelector('[data-f="invalidation_pts"]').value || 12),
                        confirmation_pts: Number(tr.querySelector('[data-f="confirmation_pts"]').value || 6),
                        extension_pts: Number(tr.querySelector('[data-f="extension_pts"]').value || 25),
                        is_hidden_by_default: tr.querySelector('[data-f="is_hidden_by_default"]').checked,
                        is_active: true,
                    };
                    sBtn.disabled = true;
                    sBtn.textContent = '...';
                    try {
                        const r = await fetch(API_CLASS_SAVE, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF },
                            body: JSON.stringify(payload),
                        });
                        if (r.ok) {
                            showToast(`Saved thresholds for ${payload.source}.`);
                            sBtn.textContent = '✓';
                            setTimeout(() => { sBtn.textContent = 'Save'; sBtn.disabled = false; }, 1200);
                        } else {
                            showToast(`Failed to save ${payload.source}.`, true);
                            sBtn.textContent = 'Save';
                            sBtn.disabled = false;
                        }
                    } catch (_) {
                        showToast(`Network error saving ${payload.source}.`, true);
                        sBtn.textContent = 'Save';
                        sBtn.disabled = false;
                    }
                });
            });
        } catch (_) {
            showToast('Network error running calibration backtest.', true);
        } finally {
            if (btn) { btn.disabled = false; btn.textContent = '↻ Run Backtest'; }
        }
    }

    function setTab(tab) {
        activeTab = tab;
        document.querySelectorAll('.aa-tab').forEach((btn) => {
            const active = btn.dataset.tab === tab;
            btn.className = `aa-tab px-3 py-1.5 rounded-lg font-bold cursor-pointer border ${active ? 'bg-cyan-600 text-white border-cyan-400/50' : 'bg-slate-900 text-slate-300 border-slate-700 hover:bg-slate-800'}`;
        });
        $('panel-leaderboard').classList.toggle('hidden', tab !== 'leaderboard');
        $('panel-scorecards').classList.toggle('hidden', tab !== 'scorecards');
        $('panel-findings').classList.toggle('hidden', tab !== 'findings');
        $('panel-calibration').classList.toggle('hidden', tab !== 'calibration');

        const isFindings = tab === 'findings';
        const isCal = tab === 'calibration';
        $('aa-type').classList.toggle('hidden', isFindings || isCal);
        $('aa-dir').classList.toggle('hidden', isFindings || isCal);
        $('aa-verdict').classList.toggle('hidden', isFindings || isCal);
        $('aa-fcat').classList.toggle('hidden', !isFindings);
        $('aa-fstatus').classList.toggle('hidden', !isFindings);
        if (isCal) {
            loadCalibration();
        }
    }

    document.querySelectorAll('.aa-tab').forEach((btn) => btn.addEventListener('click', () => setTab(btn.dataset.tab)));
    ['aa-date', 'aa-type', 'aa-dir', 'aa-verdict', 'aa-fcat', 'aa-fstatus'].forEach((id) => $(id).addEventListener('change', () => {
        if (activeTab === 'calibration' && id === 'aa-date') loadCalibration();
        else load();
    }));
    $('cal-run-btn').addEventListener('click', loadCalibration);
    $('cal-window').addEventListener('change', loadCalibration);
    $('cal-step').addEventListener('change', loadCalibration);
    $('aa-search').addEventListener('input', () => { clearTimeout(debounceTimer); debounceTimer = setTimeout(load, 250); });

    $('aa-run-btn').addEventListener('click', async () => {
        const btn = $('aa-run-btn');
        btn.disabled = true;
        btn.textContent = '⏳ Auditing...';
        try {
            const res = await fetch(API_RUN, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF },
                body: JSON.stringify({ date: $('aa-date').value || 'ALL' }),
            });
            const json = await res.json();
            showToast(json.output || 'Audit completed.');
            await load();
        } catch (_) {
            showToast('Error running alert audit.', true);
        } finally {
            btn.disabled = false;
            btn.textContent = '↻ Run Audit Now';
        }
    });

    load();
})();
</script>
@include('components.unified-alert-center')
@endsection
