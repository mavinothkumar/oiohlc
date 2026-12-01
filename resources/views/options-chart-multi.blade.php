@extends('layouts.app')

@section('title', 'NIFTY Multi-Strike MidPoint Monitor')

@section('content')
<div class="w-full min-h-screen bg-slate-950 text-slate-100 px-3 py-3 space-y-3">

    {{-- Top Enterprise Control Bar --}}
    <div class="sticky top-12 z-30 bg-slate-900/95 backdrop-blur border border-slate-800 rounded-xl px-4 py-2.5 shadow-lg">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div class="flex flex-wrap items-end gap-3">
                {{-- Symbol --}}
                <div class="flex flex-col gap-1">
                    <label class="text-[10px] font-semibold uppercase tracking-wider text-slate-400">Index</label>
                    <div class="h-8 px-3 rounded-lg bg-slate-800 border border-slate-700 flex items-center text-xs font-bold text-indigo-300 tracking-wide">
                        NIFTY
                    </div>
                    <input type="hidden" id="symbolInput" value="{{ $symbol ?? 'NIFTY' }}">
                </div>

                {{-- Quote Date --}}
                <div class="flex flex-col gap-1">
                    <label for="quoteDateInput" class="text-[10px] font-semibold uppercase tracking-wider text-slate-400">Date</label>
                    <input type="date" id="quoteDateInput" value="{{ $quoteDate }}"
                        class="h-8 bg-slate-800 border border-slate-700 text-slate-100 rounded-lg px-2.5 text-xs focus:ring-2 focus:ring-indigo-500 outline-none">
                </div>

                {{-- Expiry --}}
                <div class="flex flex-col gap-1">
                    <label for="expirySelect" class="text-[10px] font-semibold uppercase tracking-wider text-slate-400">Expiry</label>
                    <select id="expirySelect"
                        class="h-8 bg-slate-800 border border-slate-700 text-slate-100 rounded-lg px-2.5 text-xs focus:ring-2 focus:ring-indigo-500 outline-none min-w-[130px]">
                        @forelse($expiries as $exp)
                            <option value="{{ $exp }}" {{ $exp === $expiryDate ? 'selected' : '' }}>{{ $exp }}</option>
                        @empty
                            <option value="">-- No Expiry --</option>
                        @endforelse
                    </select>
                </div>

                {{-- Center ATM Strike --}}
                <div class="flex flex-col gap-1">
                    <div class="flex items-center justify-between gap-2">
                        <label for="atmStrikeInput" class="text-[10px] font-semibold uppercase tracking-wider text-slate-400">Center Strike (ATM)</label>
                        <button type="button" id="resetAtmBtn" class="text-[10px] text-indigo-400 hover:text-indigo-300 underline">Open ATM</button>
                    </div>
                    <input type="number" step="50" id="atmStrikeInput" value="{{ $centerAtm }}"
                        class="h-8 w-28 bg-slate-800 border border-slate-700 text-amber-300 font-bold rounded-lg px-2.5 text-xs text-center tabular-nums focus:ring-2 focus:ring-indigo-500 outline-none">
                </div>

                {{-- +/- X Strikes --}}
                <div class="flex flex-col gap-1">
                    <label for="strikesEachSideSelect" class="text-[10px] font-semibold uppercase tracking-wider text-slate-400">Range (±X)</label>
                    <select id="strikesEachSideSelect"
                        class="h-8 bg-slate-800 border border-slate-700 text-slate-100 rounded-lg px-2.5 text-xs focus:ring-2 focus:ring-indigo-500 outline-none">
                        <option value="3" {{ $strikesEachSide == 3 ? 'selected' : '' }}>±3 (7 charts · 3 rows)</option>
                        <option value="4" {{ $strikesEachSide == 4 ? 'selected' : '' }}>±4 (9 charts · 3 rows)</option>
                        <option value="5" {{ $strikesEachSide == 5 ? 'selected' : '' }}>±5 (11 charts · 4 rows)</option>
                        <option value="6" {{ $strikesEachSide == 6 ? 'selected' : '' }}>±6 (13 charts · 5 rows)</option>
                        <option value="7" {{ $strikesEachSide == 7 ? 'selected' : '' }}>±7 (15 charts · 5 rows)</option>
                    </select>
                </div>

                {{-- Global Chart Type (Candle / Line) --}}
                <div class="flex flex-col gap-1">
                    <label class="text-[10px] font-semibold uppercase tracking-wider text-slate-400">Chart Type</label>
                    <div class="h-8 inline-flex rounded-lg bg-slate-800 border border-slate-700 p-0.5">
                        <button type="button" id="modeCandleBtn"
                            class="px-2.5 rounded-md text-xs font-semibold transition-colors">
                            Candle
                        </button>
                        <button type="button" id="modeLineBtn"
                            class="px-2.5 rounded-md text-xs font-semibold transition-colors">
                            Line
                        </button>
                    </div>
                </div>

                {{-- Load Button --}}
                <button type="button" id="applyBtn"
                    class="h-8 px-4 rounded-lg bg-indigo-600 hover:bg-indigo-500 active:bg-indigo-700 text-white text-xs font-semibold flex items-center gap-1.5 transition-colors">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582M20 20v-5h-.581M5.635 19A9 9 0 1 0 4.582 9"/>
                    </svg>
                    Load Charts
                </button>
            </div>

            {{-- KPIs & Legend --}}
            <div class="flex flex-wrap items-center gap-3 text-xs">
                <div class="px-2.5 py-1 rounded-lg bg-slate-800/80 border border-slate-700/80 flex items-center gap-1.5">
                    <span class="text-slate-400 text-[10px] uppercase">Open ATM</span>
                    <span id="kpi-open-atm" class="font-bold text-amber-300 tabular-nums">{{ $openAtmStrike ? number_format($openAtmStrike) : '—' }}</span>
                </div>
                <div class="px-2.5 py-1 rounded-lg bg-slate-800/80 border border-slate-700/80 flex items-center gap-1.5">
                    <span class="text-slate-400 text-[10px] uppercase">Prev Spot</span>
                    <span id="kpi-spot" class="font-bold text-slate-200 tabular-nums">{{ $spot ? number_format($spot, 2) : '—' }}</span>
                </div>
                <div class="px-2.5 py-1 rounded-lg bg-sky-950/60 border border-sky-700/60 flex items-center gap-1.5">
                    <span class="w-2.5 h-0.5 bg-sky-400 inline-block"></span>
                    <span class="text-sky-300 text-[10px] uppercase font-semibold">CW Mid</span>
                    <span id="kpi-cw-mid" class="font-bold text-sky-200 tabular-nums">{{ !is_null($cwMidPoint) ? number_format($cwMidPoint, 2) : '—' }}</span>
                </div>
                <div class="px-2.5 py-1 rounded-lg bg-amber-950/60 border border-amber-700/60 flex items-center gap-1.5">
                    <span class="w-2.5 h-0.5 border-t-2 border-dashed border-amber-400 inline-block"></span>
                    <span class="text-amber-300 text-[10px] uppercase font-semibold">NW Mid</span>
                    <span id="kpi-nw-mid" class="font-bold text-amber-200 tabular-nums">{{ !is_null($nwMidPoint) ? number_format($nwMidPoint, 2) : '—' }}</span>
                </div>
                <div class="hidden sm:flex items-center gap-2.5 text-[11px] text-slate-300 pl-1">
                    <span class="flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-sm bg-[#16a34a] inline-block"></span>LB</span>
                    <span class="flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-sm bg-[#dc2626] inline-block"></span>SB</span>
                    <span class="flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-sm bg-[#3b82f6] inline-block"></span>SC</span>
                    <span class="flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-sm bg-[#eab308] inline-block"></span>LU</span>
                    <span class="text-slate-600">|</span>
                    <span class="flex items-center gap-1 text-emerald-400"><span class="w-2 h-2 rounded-full border-2 border-emerald-400"></span>CE</span>
                    <span class="flex items-center gap-1 text-rose-400"><span class="w-2 h-2 rounded-full border-2 border-rose-400"></span>PE</span>
                </div>
            </div>
        </div>
    </div>

    {{-- Status / Error Banner --}}
    <div id="status-banner" class="hidden bg-rose-950/60 border border-rose-700 text-rose-200 px-4 py-2 rounded-lg text-xs"></div>

    {{-- Loading Overlay --}}
    <div id="grid-loader" class="hidden py-3 text-center text-xs text-indigo-300 font-medium">
        Loading NIFTY CE + PE strike charts…
    </div>

    {{-- 3-Per-Row Full-Width Charts Grid --}}
    <div id="charts-grid" class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-3"></div>

</div>

<script src="https://cdn.jsdelivr.net/npm/lightweight-charts@4.2.3/dist/lightweight-charts.standalone.production.js"></script>
<script>
    const EXPIRIES_URL = "{{ route('api.multi-chart-expiries') }}";
    const MULTI_OHLC_URL = "{{ route('api.multi-chart-ohlc') }}";

    const state = {
        symbol: @json($symbol ?? 'NIFTY'),
        date: @json($quoteDate),
        expiry: @json($expiryDate),
        openAtm: @json($openAtmStrike),
        centerAtm: @json($centerAtm),
        strikesEachSide: @json($strikesEachSide),
        cwMidPoint: @json($cwMidPoint),
        nwMidPoint: @json($nwMidPoint),
        spot: @json($spot),
        chartType: localStorage.getItem('optionsMultiChartType') || 'candle',
        lastChartsData: null,
        lastStrikes: [],
        charts: new Map(),
    };

    const istTimeFmt = new Intl.DateTimeFormat('en-IN', {
        timeZone: 'Asia/Kolkata',
        hour: '2-digit',
        minute: '2-digit',
        hour12: false,
    });

    function formatIst(unixSec) {
        return istTimeFmt.format(new Date(unixSec * 1000));
    }

    function showBanner(msg) {
        const el = document.getElementById('status-banner');
        if (!msg) {
            el.classList.add('hidden');
            el.textContent = '';
            return;
        }
        el.textContent = msg;
        el.classList.remove('hidden');
    }

    function computeStrikes(centerAtm, eachSide) {
        if (!centerAtm || isNaN(centerAtm)) return [];
        const step = 50;
        const list = [];
        for (let i = -eachSide; i <= eachSide; i++) {
            list.push(centerAtm + i * step);
        }
        return list;
    }

    function updateKpis() {
        document.getElementById('kpi-open-atm').textContent = state.openAtm ? Number(state.openAtm).toLocaleString('en-IN') : '—';
        document.getElementById('kpi-spot').textContent = state.spot != null ? Number(state.spot).toFixed(2) : '—';
        document.getElementById('kpi-cw-mid').textContent = state.cwMidPoint != null ? Number(state.cwMidPoint).toFixed(2) : '—';
        document.getElementById('kpi-nw-mid').textContent = state.nwMidPoint != null ? Number(state.nwMidPoint).toFixed(2) : '—';
    }

    function destroyAllCharts() {
        state.charts.forEach(entry => {
            try { entry.chart.remove(); } catch (_) {}
        });
        state.charts.clear();
    }

    function checkMidpointMeet(ceArr, peArr, midPoint) {
        if (midPoint == null || !ceArr.length || !peArr.length) return false;
        const peByTime = new Map(peArr.map(p => [p.time, p.close]));
        for (const c of ceArr) {
            const pClose = peByTime.get(c.time);
            if (pClose == null) continue;
            if (Math.abs(c.close - pClose) <= 12 && Math.abs(((c.close + pClose) / 2) - midPoint) <= 15) {
                return true;
            }
        }
        return false;
    }

    function buildCardHtml(strike, isAtm) {
        const atmBadge = isAtm
            ? `<span class="px-1.5 py-0.5 rounded bg-amber-500/20 text-amber-300 border border-amber-500/40 text-[10px] font-bold">ATM</span>`
            : '';

        return `
            <div id="card-${strike}" class="chart-card bg-slate-900 border ${isAtm ? 'border-amber-500/60 ring-1 ring-amber-500/30' : 'border-slate-800'} rounded-xl overflow-hidden flex flex-col shadow-sm">
                <div class="px-3 py-2 bg-slate-900/90 border-b border-slate-800 flex items-center justify-between gap-2">
                    <div class="flex items-center gap-2">
                        <span class="text-sm font-bold text-slate-100 tabular-nums">${Number(strike).toLocaleString('en-IN')}</span>
                        ${atmBadge}
                        <span id="meet-badge-${strike}" class="hidden px-1.5 py-0.5 rounded bg-emerald-500/20 text-emerald-300 border border-emerald-500/40 text-[10px] font-bold">MID MEET</span>
                    </div>
                    <div class="flex items-center gap-2.5 text-[11px] tabular-nums">
                        <span class="text-emerald-400 font-semibold">CE <span id="ce-last-${strike}">—</span></span>
                        <span class="text-rose-400 font-semibold">PE <span id="pe-last-${strike}">—</span></span>
                        <span class="text-slate-400">Δ <span id="diff-last-${strike}">—</span></span>
                        <button type="button" onclick="toggleFullscreen(${strike})"
                            class="px-2 py-0.5 rounded bg-slate-800 hover:bg-slate-700 text-slate-300 text-[10px] font-medium border border-slate-700 transition-colors">
                            Full
                        </button>
                    </div>
                </div>
                <div id="chart-box-${strike}" class="w-full h-[290px] relative bg-[#0b1220]"></div>
            </div>
        `;
    }

    const BU_COLORS = {
        LB: '#16a34a', // Long Build (Green)
        SB: '#dc2626', // Short Build (Red)
        SC: '#3b82f6', // Short Cover (Blue)
        LU: '#eab308', // Long Unwind (Yellow)
    };

    const BU_BADGE_CLASSES = {
        LB: 'text-emerald-400',
        SB: 'text-rose-400',
        SC: 'text-blue-400',
        LU: 'text-yellow-400',
    };

    function mapCandlesWithBu(raw, sideBorderColor) {
        return raw.map(d => {
            const fill = BU_COLORS[d.bu] || '#64748b';
            return {
                time: d.time,
                open: d.open,
                high: d.high,
                low: d.low,
                close: d.close,
                color: fill,
                wickColor: fill,
                borderColor: sideBorderColor,
                bu: d.bu || '—',
            };
        });
    }

    function renderStrikeChart(strike, payload) {
        const container = document.getElementById(`chart-box-${strike}`);
        if (!container) return;

        const ceRaw = payload?.ce || [];
        const peRaw = payload?.pe || [];
        const ceData = mapCandlesWithBu(ceRaw, '#34d399');
        const peData = mapCandlesWithBu(peRaw, '#fb7185');

        const ceMetaByTime = new Map(ceData.map(d => [d.time, d]));
        const peMetaByTime = new Map(peData.map(d => [d.time, d]));

        const lastCe = ceData.length ? ceData[ceData.length - 1].close : null;
        const lastPe = peData.length ? peData[peData.length - 1].close : null;
        document.getElementById(`ce-last-${strike}`).textContent = lastCe != null ? lastCe.toFixed(1) : '—';
        document.getElementById(`pe-last-${strike}`).textContent = lastPe != null ? lastPe.toFixed(1) : '—';
        document.getElementById(`diff-last-${strike}`).textContent = (lastCe != null && lastPe != null) ? Math.abs(lastCe - lastPe).toFixed(1) : '—';

        const metCw = checkMidpointMeet(ceRaw, peRaw, state.cwMidPoint);
        const metNw = checkMidpointMeet(ceRaw, peRaw, state.nwMidPoint);
        if (metCw || metNw) {
            const badge = document.getElementById(`meet-badge-${strike}`);
            badge.textContent = metCw && metNw ? 'CW+NW MEET' : (metCw ? 'CW MEET' : 'NW MEET');
            badge.classList.remove('hidden');
        }

        if (!ceData.length && !peData.length) {
            container.innerHTML = `<div class="h-full flex items-center justify-center text-xs text-slate-500">No 5m data for ${strike}</div>`;
            return;
        }

        const chart = LightweightCharts.createChart(container, {
            width: container.clientWidth,
            height: container.clientHeight,
            layout: {
                background: { type: 'solid', color: '#0b1220' },
                textColor: '#94a3b8',
                fontSize: 11,
            },
            grid: {
                vertLines: { color: '#1e293b' },
                horzLines: { color: '#1e293b' },
            },
            rightPriceScale: {
                borderColor: '#1e293b',
                scaleMargins: { top: 0.08, bottom: 0.08 },
            },
            timeScale: {
                borderColor: '#1e293b',
                timeVisible: true,
                secondsVisible: false,
                tickMarkFormatter: (time) => formatIst(time),
            },
            localization: {
                timeFormatter: (time) => formatIst(time),
            },
            crosshair: {
                mode: LightweightCharts.CrosshairMode.Normal,
            },
        });

        let ceSeries, peSeries;
        if (state.chartType === 'line') {
            ceSeries = chart.addLineSeries({
                color: '#22c55e',
                lineWidth: 2,
                priceLineVisible: false,
                lastValueVisible: true,
            });
            ceSeries.setData(ceData.map(d => ({ time: d.time, value: d.close })));

            peSeries = chart.addLineSeries({
                color: '#ef4444',
                lineWidth: 2,
                priceLineVisible: false,
                lastValueVisible: true,
            });
            peSeries.setData(peData.map(d => ({ time: d.time, value: d.close })));
        } else {
            ceSeries = chart.addCandlestickSeries({
                priceLineVisible: false,
                lastValueVisible: true,
            });
            ceSeries.setData(ceData);

            peSeries = chart.addCandlestickSeries({
                priceLineVisible: false,
                lastValueVisible: true,
            });
            peSeries.setData(peData);
        }

        const anchorSeries = ceData.length ? ceSeries : peSeries;

        if (state.cwMidPoint != null && !isNaN(state.cwMidPoint)) {
            anchorSeries.createPriceLine({
                price: Number(state.cwMidPoint),
                color: '#38bdf8',
                lineWidth: 2,
                lineStyle: LightweightCharts.LineStyle.Solid,
                axisLabelVisible: true,
                title: 'CW Mid',
            });
        }

        if (state.nwMidPoint != null && !isNaN(state.nwMidPoint)) {
            anchorSeries.createPriceLine({
                price: Number(state.nwMidPoint),
                color: '#f59e0b',
                lineWidth: 2,
                lineStyle: LightweightCharts.LineStyle.Dashed,
                axisLabelVisible: true,
                title: 'NW Mid',
            });
        }

        // Subtle 09:30 vertical reference line
        const baseSeries = ceData.length ? ceData : peData;
        const nineThirtyEpoch = Math.floor(new Date(`${state.date}T09:30:00+05:30`).getTime() / 1000);
        if (baseSeries.length && nineThirtyEpoch >= baseSeries[0].time && nineThirtyEpoch <= baseSeries[baseSeries.length - 1].time) {
            const vals = ceData.concat(peData).flatMap(p => [p.high, p.low]);
            if (state.cwMidPoint != null) vals.push(Number(state.cwMidPoint));
            if (state.nwMidPoint != null) vals.push(Number(state.nwMidPoint));
            const vLine = chart.addLineSeries({
                color: '#475569',
                lineWidth: 1,
                lineStyle: LightweightCharts.LineStyle.Dotted,
                priceLineVisible: false,
                lastValueVisible: false,
                crosshairMarkerVisible: false,
            });
            vLine.setData([
                { time: nineThirtyEpoch, value: Math.min(...vals) },
                { time: nineThirtyEpoch, value: Math.max(...vals) },
            ]);
        }

        // Floating tooltip
        const tooltip = document.createElement('div');
        tooltip.className = 'absolute top-2 left-2 z-20 pointer-events-none bg-slate-950/90 border border-slate-700 rounded px-2 py-1 text-[10px] text-slate-200 tabular-nums hidden';
        container.appendChild(tooltip);

        chart.subscribeCrosshairMove(param => {
            if (!param.time || !param.point || param.point.x < 0 || param.point.y < 0 || param.point.x > container.clientWidth || param.point.y > container.clientHeight) {
                tooltip.classList.add('hidden');
                return;
            }
            const ceBar = ceMetaByTime.get(param.time);
            const peBar = peMetaByTime.get(param.time);
            const ceVal = ceBar?.close;
            const peVal = peBar?.close;
            const ceBu = ceBar?.bu || '—';
            const peBu = peBar?.bu || '—';
            const ceCls = BU_BADGE_CLASSES[ceBu] || 'text-slate-400';
            const peCls = BU_BADGE_CLASSES[peBu] || 'text-slate-400';
            const diff = (ceVal != null && peVal != null) ? Math.abs(ceVal - peVal).toFixed(2) : '—';
            tooltip.innerHTML = `<span class="text-slate-400">${formatIst(param.time)}</span> · <span class="text-emerald-400">CE ${ceVal != null ? ceVal.toFixed(2) : '—'}</span> <span class="font-bold ${ceCls}">[${ceBu}]</span> · <span class="text-rose-400">PE ${peVal != null ? peVal.toFixed(2) : '—'}</span> <span class="font-bold ${peCls}">[${peBu}]</span> · <span class="text-slate-300">Δ ${diff}</span>`;
            tooltip.classList.remove('hidden');
        });

        chart.timeScale().fitContent();
        state.charts.set(strike, { chart, container });
    }

    function renderFromCache() {
        if (!state.lastChartsData || !state.lastStrikes.length) return;
        const grid = document.getElementById('charts-grid');
        destroyAllCharts();
        grid.innerHTML = state.lastStrikes.map(s => buildCardHtml(s, s === state.centerAtm)).join('');
        state.lastStrikes.forEach(s => {
            renderStrikeChart(s, state.lastChartsData[String(s)] || { ce: [], pe: [] });
        });
    }

    function updateChartTypeButtons() {
        const candleBtn = document.getElementById('modeCandleBtn');
        const lineBtn = document.getElementById('modeLineBtn');
        const activeCls = ['bg-indigo-600', 'text-white'];
        const idleCls = ['text-slate-400', 'hover:text-slate-200'];

        if (state.chartType === 'line') {
            lineBtn.classList.add(...activeCls);
            lineBtn.classList.remove(...idleCls);
            candleBtn.classList.remove(...activeCls);
            candleBtn.classList.add(...idleCls);
        } else {
            candleBtn.classList.add(...activeCls);
            candleBtn.classList.remove(...idleCls);
            lineBtn.classList.remove(...activeCls);
            lineBtn.classList.add(...idleCls);
        }
    }

    function setChartType(type) {
        state.chartType = type;
        localStorage.setItem('optionsMultiChartType', type);
        updateChartTypeButtons();
        renderFromCache();
    }

    async function loadGrid() {
        state.date = document.getElementById('quoteDateInput').value;
        state.expiry = document.getElementById('expirySelect').value;
        state.centerAtm = parseInt(document.getElementById('atmStrikeInput').value, 10);
        state.strikesEachSide = parseInt(document.getElementById('strikesEachSideSelect').value, 10) || 5;

        showBanner('');
        updateKpis();

        if (!state.date || !state.expiry || !state.centerAtm) {
            showBanner('Select a valid trading date, expiry, and center strike.');
            return;
        }

        const strikes = computeStrikes(state.centerAtm, state.strikesEachSide);
        const grid = document.getElementById('charts-grid');
        const loader = document.getElementById('grid-loader');

        destroyAllCharts();
        grid.innerHTML = strikes.map(s => buildCardHtml(s, s === state.centerAtm)).join('');
        loader.classList.remove('hidden');

        try {
            const params = new URLSearchParams({
                underlying_symbol: state.symbol,
                date: state.date,
                expiry: state.expiry,
                strikes: strikes.join(','),
            });
            const res = await fetch(`${MULTI_OHLC_URL}?${params.toString()}`);
            if (!res.ok) {
                showBanner(`Failed to load chart data (HTTP ${res.status}).`);
                return;
            }
            const data = await res.json();
            state.lastChartsData = data.charts || {};
            state.lastStrikes = strikes;
            strikes.forEach(s => {
                renderStrikeChart(s, state.lastChartsData[String(s)] || { ce: [], pe: [] });
            });
        } catch (err) {
            showBanner(`Error loading charts: ${err.message}`);
        } finally {
            loader.classList.add('hidden');
        }
    }

    async function refreshDateMeta(preserveExpiry = false) {
        const date = document.getElementById('quoteDateInput').value;
        if (!date) return;

        const expirySel = document.getElementById('expirySelect');
        const params = new URLSearchParams({
            underlying_symbol: state.symbol,
            date: date,
        });
        if (preserveExpiry && expirySel.value) {
            params.append('expiry', expirySel.value);
        }

        try {
            const res = await fetch(`${EXPIRIES_URL}?${params.toString()}`);
            if (!res.ok) {
                showBanner(`Failed to load expiries/midpoints (HTTP ${res.status}).`);
                return;
            }
            const data = await res.json();

            const expiries = data.expiries || [];
            expirySel.innerHTML = expiries.length
                ? expiries.map(e => `<option value="${e}" ${e === data.expiry ? 'selected' : ''}>${e}</option>`).join('')
                : '<option value="">-- No Expiry --</option>';

            state.openAtm = data.open_atm_strike || data.atm_strike || null;
            state.spot = data.spot ?? null;
            state.cwMidPoint = data.cw_mid_point ?? null;
            state.nwMidPoint = data.nw_mid_point ?? null;

            if (!preserveExpiry && state.openAtm) {
                document.getElementById('atmStrikeInput').value = state.openAtm;
            }

            await loadGrid();
        } catch (err) {
            showBanner(`Metadata error: ${err.message}`);
        }
    }

    let fullscreenStrike = null;
    function toggleFullscreen(strike) {
        const card = document.getElementById(`card-${strike}`);
        const entry = state.charts.get(strike);
        if (!card || !entry) return;

        if (fullscreenStrike === strike) {
            card.classList.remove('fixed', 'inset-3', 'z-50');
            entry.container.classList.remove('h-[calc(100vh-5rem)]');
            entry.container.classList.add('h-[290px]');
            fullscreenStrike = null;
        } else {
            if (fullscreenStrike !== null) toggleFullscreen(fullscreenStrike);
            card.classList.add('fixed', 'inset-3', 'z-50');
            entry.container.classList.remove('h-[290px]');
            entry.container.classList.add('h-[calc(100vh-5rem)]');
            fullscreenStrike = strike;
        }
        entry.chart.applyOptions({
            width: entry.container.clientWidth,
            height: entry.container.clientHeight,
        });
        entry.chart.timeScale().fitContent();
    }

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && fullscreenStrike !== null) {
            toggleFullscreen(fullscreenStrike);
        }
    });

    window.addEventListener('resize', () => {
        state.charts.forEach(entry => {
            entry.chart.applyOptions({
                width: entry.container.clientWidth,
                height: entry.container.clientHeight,
            });
        });
    });

    document.getElementById('quoteDateInput').addEventListener('change', () => refreshDateMeta(false));
    document.getElementById('expirySelect').addEventListener('change', () => refreshDateMeta(true));
    document.getElementById('strikesEachSideSelect').addEventListener('change', loadGrid);
    document.getElementById('applyBtn').addEventListener('click', loadGrid);
    document.getElementById('atmStrikeInput').addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
            e.preventDefault();
            loadGrid();
        }
    });
    document.getElementById('resetAtmBtn').addEventListener('click', () => {
        if (state.openAtm) {
            document.getElementById('atmStrikeInput').value = state.openAtm;
            loadGrid();
        }
    });

    document.getElementById('modeCandleBtn').addEventListener('click', () => setChartType('candle'));
    document.getElementById('modeLineBtn').addEventListener('click', () => setChartType('line'));

    document.addEventListener('DOMContentLoaded', () => {
        updateChartTypeButtons();
        updateKpis();
        loadGrid();
    });
</script>
@endsection
