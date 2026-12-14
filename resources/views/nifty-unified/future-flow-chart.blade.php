@extends('layouts.app')

@section('title', 'NIFTY Future Flow Candle Lab')

@push('styles')
    <script src="https://cdn.jsdelivr.net/npm/lightweight-charts@4.2.3/dist/lightweight-charts.standalone.production.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/protobufjs@7.2.5/dist/protobuf.min.js"></script>
    <style>
        body {
            background-color: #0b0e14 !important;
            color: #d1d5db;
        }
        header { padding: 0.4rem 1rem !important; }
        main { padding: 0.15rem !important; }
        .concept-btn.active {
            background: linear-gradient(135deg, rgba(14, 165, 233, 0.28), rgba(99, 102, 241, 0.25));
            border-color: #38bdf8;
            color: #f8fafc;
            box-shadow: 0 0 12px rgba(56, 189, 248, 0.25);
        }
    </style>
@endpush

@section('content')
<div class="w-full px-1.5 py-1 space-y-1.5 select-none">

    <!-- ── SINGLE-ROW COMPACT TOP BAR (CONCEPTS INLINE + SETTINGS DROPDOWN) ── -->
    <div class="relative flex flex-wrap items-center justify-between gap-1.5 bg-[#111622] border border-slate-800 rounded-lg px-2.5 py-1 shadow-lg">
        <div class="flex items-center gap-1.5 flex-wrap">
            <span class="inline-flex items-center justify-center w-6 h-6 rounded bg-sky-500/15 border border-sky-500/40 text-sky-400 text-xs font-black" title="NIFTY Future Flow Lab">FF</span>

            <!-- Date & Expiry -->
            <select id="ff-date" class="bg-[#0b0e14] border border-slate-700 rounded px-1.5 py-0.5 text-[11px] font-mono font-bold text-sky-300 focus:outline-none focus:border-sky-500" title="Trade Date">
                @foreach($availableDates as $d)
                    <option value="{{ $d }}" {{ $d === $selectedDate ? 'selected' : '' }}>{{ $d }}</option>
                @endforeach
            </select>
            <select id="ff-expiry" class="bg-[#0b0e14] border border-slate-700 rounded px-1.5 py-0.5 text-[11px] font-mono font-bold text-amber-300 focus:outline-none focus:border-amber-500" title="Expiry">
                @foreach($expiries as $exp)
                    <option value="{{ $exp }}" {{ $exp === $selectedExpiry ? 'selected' : '' }}>{{ $exp }}</option>
                @endforeach
            </select>

            <div class="h-4 w-px bg-slate-800 hidden sm:block"></div>

            <!-- 6 Compact Chart Type Pills (Inline in Top Navbar) -->
            <div class="flex items-center gap-1 flex-wrap">
                <button type="button" data-concept="1" onclick="setConcept(1)" class="concept-btn active px-2 py-0.5 rounded border border-slate-800 bg-[#0b0e14] hover:border-slate-600 text-[11px] font-black text-sky-300 transition cursor-pointer" title="Price vs 30D Delta + Wick Causes">1. Split</button>
                <button type="button" data-concept="2" onclick="setConcept(2)" class="concept-btn px-2 py-0.5 rounded border border-slate-800 bg-[#0b0e14] hover:border-slate-600 text-[11px] font-black text-emerald-300 transition cursor-pointer" title="Shield / Coil / Shatter / Hook / Spear">2. Glyphs</button>
                <button type="button" data-concept="3" onclick="setConcept(3)" class="concept-btn px-2 py-0.5 rounded border border-slate-800 bg-[#0b0e14] hover:border-slate-600 text-[11px] font-black text-purple-300 transition cursor-pointer" title="Battle Shape + Block Price Node">3. Profile</button>
                <button type="button" data-concept="4" onclick="setConcept(4)" class="concept-btn px-2 py-0.5 rounded border border-slate-800 bg-[#0b0e14] hover:border-slate-600 text-[11px] font-black text-amber-300 transition cursor-pointer" title="OI Frame + 30D Core + Vol Width">4. 3-Zone</button>
                <button type="button" data-concept="5" onclick="setConcept(5)" class="concept-btn px-2 py-0.5 rounded border border-slate-800 bg-[#0b0e14] hover:border-slate-600 text-[11px] font-black text-cyan-300 transition cursor-pointer" title="Noise-Fade + Option Medals">5. Heat</button>
                <button type="button" data-concept="0" onclick="setConcept(0)" class="concept-btn px-2 py-0.5 rounded border border-slate-800 bg-[#0b0e14] hover:border-slate-600 text-[11px] font-black text-slate-300 transition cursor-pointer" title="Standard Green/Red Baseline">0. OHLC</button>
            </div>
        </div>

        <div class="flex items-center gap-1.5 flex-wrap">
            <button id="ff-stop-siren-btn" type="button" onclick="stopContinuousAlarm()" class="hidden px-2 py-0.5 rounded bg-rose-600 hover:bg-rose-500 border border-rose-300 text-white text-[11px] font-black animate-pulse cursor-pointer">
                🔇 STOP ALARM
            </button>
            <button id="ff-backtest-btn" type="button" onclick="toggleBacktestMode()" class="px-2 py-0.5 rounded bg-indigo-950/80 hover:bg-indigo-900 border border-indigo-500/50 text-indigo-200 text-[11px] font-bold cursor-pointer" title="Toggle Step-by-Step 5m Bar Replay / Backtest [Hotkey: B]">
                🧪 Backtest
            </button>
            <div id="ff-replay-controls" class="hidden flex items-center gap-1 bg-[#0b0e14] border border-indigo-500/50 rounded px-1.5 py-0.5 font-mono text-[11px]">
                <button type="button" onclick="jumpReplay('start')" class="px-1 py-0.2 rounded hover:bg-slate-800 text-slate-300 font-bold cursor-pointer" title="Jump to 09:15 Start">⏮</button>
                <button type="button" onclick="stepReplay(-1)" class="px-1 py-0.2 rounded hover:bg-slate-800 text-slate-200 font-bold cursor-pointer" title="Step Back -5m [Left Arrow]">◀ -5m</button>
                <span id="ff-replay-counter" class="px-1 text-indigo-300 font-black">--:-- (0/0)</span>
                <button type="button" onclick="stepReplay(1)" class="px-1.5 py-0.2 rounded bg-indigo-600 hover:bg-indigo-500 text-white font-black cursor-pointer" title="Generate Next +5m Candle [Right Arrow]">▶ +5m</button>
                <button type="button" onclick="jumpReplay('end')" class="px-1 py-0.2 rounded hover:bg-slate-800 text-slate-300 font-bold cursor-pointer" title="Jump to Latest Candle">⏭</button>
            </div>
            <button id="ff-alarm-toggle-btn" type="button" onclick="toggleAlarmEnabled()" class="px-2 py-0.5 rounded bg-emerald-950/80 border border-emerald-500/50 text-emerald-300 text-[11px] font-bold cursor-pointer" title="Toggle Continuous Alarm for Confluence & Top-N Δ Signals">
                🔔 Alarm: ON
            </button>

            <!-- Settings Dropdown Button -->
            <div class="relative">
                <button id="ff-settings-dropdown-btn" type="button" onclick="toggleSettingsDropdown()" class="px-2 py-0.5 rounded bg-slate-800 hover:bg-slate-700 border border-slate-600 text-slate-100 text-[11px] font-bold cursor-pointer flex items-center gap-1">
                    ⚙ Settings ▾
                </button>
                <div id="ff-settings-dropdown" class="hidden absolute right-0 mt-1.5 w-80 bg-[#111622] border border-slate-700 rounded-xl shadow-2xl p-3 z-50 space-y-2.5 text-xs">
                    <div class="flex items-center justify-between border-b border-slate-800 pb-1.5">
                        <span class="text-[11px] font-black text-white uppercase tracking-wider">Chart &amp; Alarm Settings</span>
                        <button type="button" onclick="toggleSettingsDropdown()" class="text-slate-400 hover:text-white font-bold cursor-pointer">✕</button>
                    </div>

                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label for="ff-days-select" class="text-[10px] font-bold text-slate-400 uppercase block mb-0.5">Days View</label>
                            <select id="ff-days-select" onchange="onDaysViewChange(this.value)" class="w-full bg-[#0b0e14] border border-fuchsia-500/40 rounded px-2 py-1 text-xs font-mono font-bold text-fuchsia-300 focus:outline-none">
                                <option value="2" selected>2D (Prev + Today)</option>
                                <option value="1">1D (Selected)</option>
                            </select>
                        </div>
                        <div>
                            <label for="ff-align-select" class="text-[10px] font-bold text-slate-400 uppercase block mb-0.5">Chart Align</label>
                            <select id="ff-align-select" onchange="onChartAlignChange(this.value)" class="w-full bg-[#0b0e14] border border-slate-700 rounded px-2 py-1 text-xs font-mono font-bold text-slate-200 focus:outline-none">
                                <option value="right" selected>Right (Margin)</option>
                                <option value="left">Left (Margin)</option>
                            </select>
                        </div>
                        <div>
                            <label for="ff-topn-select" class="text-[10px] font-bold text-slate-400 uppercase block mb-0.5">Top-N Δ &amp; Ice</label>
                            <select id="ff-topn-select" onchange="onTopNChange(this.value)" class="w-full bg-[#0b0e14] border border-emerald-500/40 rounded px-2 py-1 text-xs font-mono font-bold text-emerald-300 focus:outline-none">
                                @for($n = 1; $n <= 10; $n++)
                                    <option value="{{ $n }}" {{ $n === 5 ? 'selected' : '' }}>Top {{ $n }} (±)</option>
                                @endfor
                            </select>
                        </div>
                        <div>
                            <label for="ff-min-magnet" class="text-[10px] font-bold text-slate-400 uppercase block mb-0.5">Magnet Min Qty</label>
                            <input id="ff-min-magnet" type="number" step="500" min="500" value="5000" onchange="onMinMagnetChange(this.value)" class="w-full bg-[#0b0e14] border border-slate-700 rounded px-2 py-1 text-xs font-mono font-bold text-amber-300 focus:outline-none">
                        </div>
                    </div>

                    <div class="flex items-center justify-between gap-2 bg-[#0b0e14] border border-emerald-500/40 rounded px-2 py-1.5">
                        <span class="text-[11px] text-emerald-300 font-bold">Alarm Min Confluence %</span>
                        <div class="flex items-center gap-1.5">
                            <input id="ff-alarm-pct-input" type="number" min="0" max="100" step="5" value="85" onchange="onAlarmPctChange(this.value)" class="w-12 bg-[#111622] border border-slate-700 rounded px-1 py-0.5 text-xs font-mono font-bold text-emerald-300 text-center">
                            <button type="button" onclick="toggleAlarmSettingsDrawer(); toggleSettingsDropdown();" class="px-1.5 py-0.5 rounded bg-slate-800 hover:bg-slate-700 text-slate-200 text-[10px] font-bold cursor-pointer">⚙ Factors</button>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-1.5 text-[11px]">
                        <label class="flex items-center gap-1.5 text-slate-300 cursor-pointer bg-[#0b0e14] border border-slate-800 rounded px-2 py-1">
                            <input id="ff-vwap-toggle" type="checkbox" checked onchange="toggleVwapVisibility(this.checked)" class="accent-fuchsia-400 cursor-pointer">
                            <span class="text-fuchsia-300 font-bold">VWAP</span>
                        </label>
                        <label class="flex items-center gap-1.5 text-slate-300 cursor-pointer bg-[#0b0e14] border border-slate-800 rounded px-2 py-1">
                            <input id="ff-ohlc-ticks" type="checkbox" checked onchange="redrawActiveConcept()" class="accent-sky-400 cursor-pointer">
                            <span>O/C Ticks</span>
                        </label>
                        <label class="flex items-center gap-1.5 text-slate-300 cursor-pointer bg-[#0b0e14] border border-slate-800 rounded px-2 py-1">
                            <input id="ff-activity-width" type="checkbox" checked onchange="toggleActivityWidth(true)" class="accent-cyan-400 cursor-pointer">
                            <span>Activity Width</span>
                        </label>
                        <label class="flex items-center gap-1.5 text-slate-300 cursor-pointer bg-[#0b0e14] border border-slate-800 rounded px-2 py-1">
                            <input id="ff-levels-toggle" type="checkbox" checked onchange="redrawActiveConcept()" class="accent-amber-400 cursor-pointer">
                            <span class="text-amber-300 font-bold">Levels &amp; Mag</span>
                        </label>
                        <label class="flex items-center gap-1.5 text-slate-300 cursor-pointer bg-[#0b0e14] border border-slate-800 rounded px-2 py-1">
                            <input id="ff-bar-labels" type="checkbox" checked onchange="redrawActiveConcept()" class="accent-amber-400 cursor-pointer">
                            <span>On-Bar Badges</span>
                        </label>
                        <label class="flex items-center gap-1.5 text-slate-300 cursor-pointer bg-[#0b0e14] border border-emerald-500/40 rounded px-2 py-1">
                            <input id="ff-conf-alarm-toggle" type="checkbox" checked onchange="toggleConfluenceAlarm(this.checked)" class="accent-emerald-400 cursor-pointer">
                            <span class="text-emerald-300 font-bold">Confluence Alarm</span>
                        </label>
                        <label class="col-span-2 flex items-center gap-1.5 text-slate-300 cursor-pointer bg-[#0b0e14] border border-amber-500/40 rounded px-2 py-1">
                            <input id="ff-topn-alarm-toggle" type="checkbox" onchange="toggleTopNAlarm(this.checked)" class="accent-amber-400 cursor-pointer">
                            <span class="text-amber-300 font-bold">Top-N Δ Alarm (≥85% Gold+)</span>
                        </label>
                    </div>

                    <button id="ff-reload-btn" type="button" onclick="loadAllFutureFlowData(true); toggleSettingsDropdown();"
                        class="w-full py-1.5 rounded bg-sky-600/25 hover:bg-sky-600/40 border border-sky-500/50 text-sky-200 text-xs font-bold transition cursor-pointer">
                        ↻ Sync &amp; Save to DB
                    </button>
                </div>
            </div>

            <span id="ff-live-badge" class="text-[10px] font-mono font-bold px-1.5 py-0.5 rounded bg-slate-900 border border-slate-700 text-slate-400">📜 HISTORY</span>
            <span id="ff-db-badge" class="text-[10px] font-mono px-1.5 py-0.5 rounded bg-emerald-950/60 border border-emerald-500/40 text-emerald-300 hidden">DB</span>
            <span id="ff-status-badge" class="text-[10px] font-mono px-1.5 py-0.5 rounded bg-slate-900 border border-slate-700 text-slate-400 hidden sm:inline">Ready</span>
            <button id="ff-inspector-toggle-btn" type="button" onclick="toggleRightInspector()" class="px-2 py-0.5 rounded bg-sky-950/90 border border-sky-400/60 text-sky-200 text-[11px] font-bold cursor-pointer">
                Panel: ON
            </button>
            <button type="button" onclick="window.toggleGlobalZenMode && window.toggleGlobalZenMode()" class="zen-mode-toggle-btn px-2 py-0.5 rounded bg-slate-800 hover:bg-slate-700 border border-slate-600 text-slate-200 text-[11px] font-bold cursor-pointer flex items-center gap-1" title="Toggle Fullscreen / Zen Mode (Esc)">
                <span class="zen-btn-icon">⛶</span>
                <span class="zen-btn-label">Zen</span>
            </button>
            <button type="button" onclick="toggleLegendDrawer()" class="px-2 py-0.5 rounded bg-slate-800 hover:bg-slate-700 border border-slate-700 text-slate-200 text-[11px] font-bold cursor-pointer">
                Guide
            </button>
            <a href="{{ route('nifty.multi.timeframe.monitor.v2', ['date' => $selectedDate, 'expiry' => $selectedExpiry]) }}"
               class="px-2 py-0.5 rounded bg-slate-800 hover:bg-slate-700 border border-slate-700 text-slate-200 text-[11px] font-bold transition">
                ← V2
            </a>
        </div>
    </div>

    <!-- ── MAIN WORKSPACE: CHART (9/12) + RIGHT INSPECTOR DEFAULT ON (3/12) ── -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-1.5">

        <!-- CHART (NO GRID LINES) -->
        <div id="ff-chart-col" class="lg:col-span-9 bg-[#0b0e14] border border-slate-800 rounded-lg p-1.5 flex flex-col relative">
            <div class="flex flex-wrap items-center justify-between gap-2 px-1.5 pb-1 border-b border-slate-800/70 text-[11px]">
                <div class="flex items-center gap-2 flex-wrap">
                    <span class="font-black text-white">NIFTY FUTURES (5M)</span>
                    <span id="ff-active-concept-pill" class="px-2 py-0.5 rounded bg-sky-950/80 border border-sky-500/40 text-sky-300 font-bold text-[10px]">
                        Concept 1: Split-Intent
                    </span>
                    <button id="ff-activity-width-pill" type="button" onclick="toggleActivityWidth()"
                        class="px-2 py-0.5 rounded border text-[10px] font-black transition cursor-pointer bg-cyan-950/80 border-cyan-400/60 text-cyan-200"
                        title="Toggle Dynamic Activity Width (scales candle width by Market Orders, Iceberg Reloads & Top-10 Accumulation)">
                        ↔ Activity Width: ON
                    </button>
                    <span id="ff-wyckoff-pill" class="px-2 py-0.5 rounded border text-[10px] font-black bg-slate-900 border-slate-700 text-slate-300" title="Data-Driven Wyckoff Market Behaviour Regime (VWAP + CVD + Absorption/Coiling + Stock/Option Weight)">
                        WYCKOFF: --
                    </span>
                    <span id="ff-stk-wt-pill" class="px-2 py-0.5 rounded border text-[10px] font-mono font-bold bg-slate-900 border-slate-700 text-slate-300" title="Nifty 50 Heavyweight Stock Breadth Weightage (Up% / Down%)">
                        STK: --/--
                    </span>
                    <span id="ff-conf-pill" class="px-2.5 py-0.5 rounded border text-xs font-mono font-black bg-slate-900 border-slate-700 text-slate-200 cursor-pointer" onclick="toggleRightInspector()" title="Selected/Hovered Candle Confluence Confidence % vs Alarm Min% (Click to open full 6-factor breakdown)">
                        CONF: --%
                    </span>
                </div>
                <div id="ff-hover-ohlc" class="font-mono text-[11px] text-slate-300 flex items-center gap-3 flex-wrap">
                    <span>Click any 5m candle to lock &amp; inspect details</span>
                </div>
            </div>

            <!-- 85%+ HIGH-ACCURACY CONFLUENCE ALERT BANNER -->
            <div id="ff-alert-banner" class="hidden mx-1 mt-1 px-3 py-1.5 rounded border flex flex-wrap items-center justify-between gap-2 text-xs">
                <div class="flex items-center gap-2 flex-wrap">
                    <span id="ff-alert-title" class="font-black tracking-wide">--</span>
                    <span id="ff-alert-factors" class="font-mono text-[11px] text-slate-200">--</span>
                </div>
                <div class="flex items-center gap-1.5">
                    <button type="button" onclick="acknowledgeAlertBanner()" class="px-2 py-0.5 rounded bg-slate-900/90 hover:bg-slate-800 border border-slate-600 text-[10px] font-bold text-slate-200 cursor-pointer">Acknowledge</button>
                </div>
            </div>

            <!-- ALARM REASON POP-UP MODAL -->
            <div id="ff-alarm-popup" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black/65 backdrop-blur-xs p-4">
                <div id="ff-alarm-popup-card" class="w-full max-w-md bg-[#111622] border-2 border-emerald-400 rounded-xl shadow-2xl p-4 space-y-3">
                    <div class="flex items-start justify-between gap-2 border-b border-slate-800 pb-2">
                        <div>
                            <span id="ff-popup-badge" class="inline-block px-2 py-0.5 rounded text-[10px] font-black uppercase tracking-wider bg-emerald-950 text-emerald-300 border border-emerald-500/50">LIVE ALARM</span>
                            <h2 id="ff-popup-title" class="text-base font-black text-white mt-1">--</h2>
                            <div id="ff-popup-subtitle" class="text-xs font-mono text-slate-300">--</div>
                        </div>
                        <button type="button" onclick="closeAlarmPopup(false)" class="text-slate-400 hover:text-white text-sm font-bold cursor-pointer">✕</button>
                    </div>
                    <div id="ff-popup-details" class="bg-[#0b0e14] border border-slate-800 rounded-lg p-3 space-y-1.5 font-mono text-xs text-slate-200"></div>
                    <div class="flex items-center justify-end gap-2 pt-1">
                        <button type="button" onclick="closeAlarmPopup(false)" class="px-3 py-1.5 rounded bg-slate-800 hover:bg-slate-700 border border-slate-600 text-xs font-bold text-slate-200 cursor-pointer">
                            Keep Sound &amp; Hide
                        </button>
                        <button type="button" onclick="closeAlarmPopup(true)" class="px-3.5 py-1.5 rounded bg-rose-600 hover:bg-rose-500 border border-rose-300 text-xs font-black text-white cursor-pointer">
                            🔇 Stop Alarm &amp; Close
                        </button>
                    </div>
                </div>
            </div>

            <div class="relative w-full" style="height: calc(100vh - 115px); min-height: 580px;">
                <div id="ff-chart-container" class="w-full h-full"></div>
                <div id="ff-loading-overlay" class="hidden absolute inset-0 bg-[#0b0e14]/75 backdrop-blur-xs flex items-center justify-center z-20">
                    <div class="text-xs font-mono font-bold text-sky-300 animate-pulse">Loading Futures, 30-Depth, Option Strikes &amp; Monitor v2 Tiers...</div>
                </div>

                <!-- Collapsible Floating Guide Drawer -->
                <div id="ff-legend-drawer" class="hidden absolute top-2 right-2 w-80 bg-[#111622]/95 border border-slate-700 rounded-lg p-3 shadow-2xl z-30 space-y-2">
                    <div class="flex items-center justify-between border-b border-slate-800 pb-1">
                        <span class="text-[11px] font-black text-white uppercase">Visual Reading Guide</span>
                        <button type="button" onclick="toggleLegendDrawer()" class="text-slate-400 hover:text-white text-xs font-bold cursor-pointer">✕</button>
                    </div>
                    <div id="ff-concept-legend" class="text-[10.5px] text-slate-300 space-y-1.5 leading-relaxed"></div>
                </div>

                <!-- Collapsible Customizable Confluence & Alarm Factor Drawer -->
                <div id="ff-alarm-settings-drawer" class="hidden absolute top-2 right-2 w-96 max-w-[95vw] bg-[#111622]/95 border border-emerald-500/50 rounded-lg p-3 shadow-2xl z-30 space-y-2.5 text-xs">
                    <div class="flex items-center justify-between border-b border-slate-800 pb-1.5">
                        <span class="text-[11px] font-black text-emerald-300 uppercase">⚙ Customizable Confluence &amp; Alarms</span>
                        <button type="button" onclick="toggleAlarmSettingsDrawer()" class="text-slate-400 hover:text-white text-xs font-bold cursor-pointer">✕</button>
                    </div>
                    <div class="grid grid-cols-2 gap-1.5 text-[11px]">
                        <label class="flex items-center gap-1.5 bg-[#0b0e14] border border-emerald-500/40 rounded px-2 py-1 cursor-pointer">
                            <input id="cfg-conf-enabled" type="checkbox" checked class="accent-emerald-400 cursor-pointer">
                            <span class="text-emerald-300 font-bold">Confluence Alarm</span>
                        </label>
                        <label class="flex items-center gap-1.5 bg-[#0b0e14] border border-amber-500/40 rounded px-2 py-1 cursor-pointer">
                            <input id="cfg-topn-enabled" type="checkbox" class="accent-amber-400 cursor-pointer">
                            <span class="text-amber-300 font-bold">Top-N Δ (Gold+)</span>
                        </label>
                    </div>
                    <div class="flex justify-between items-center bg-[#0b0e14] border border-slate-800 rounded px-2 py-1 font-mono text-[11px]">
                        <span class="text-slate-200 font-bold">Min Confluence %</span>
                        <input id="cfg-alarm-pct" type="number" min="0" max="100" step="5" value="85" class="w-16 bg-[#111622] border border-slate-700 rounded px-1.5 py-0.5 text-emerald-300 text-right font-bold">
                    </div>

                    <div class="bg-[#0b0e14] border border-slate-800 rounded p-1.5 space-y-1 text-[10.5px]">
                        <div class="flex items-center justify-between text-[10px] text-slate-400 uppercase">
                            <span>Alert Tiers to Trigger</span>
                            <div class="flex gap-1">
                                <button type="button" onclick="applyTierPreset('gdc')" class="px-1.5 py-0.2 rounded bg-amber-950/70 hover:bg-amber-900 text-amber-200 border border-amber-500/40 cursor-pointer">85/90/100</button>
                                <button type="button" onclick="applyTierPreset('all')" class="px-1.5 py-0.2 rounded bg-slate-800 hover:bg-slate-700 text-slate-200 border border-slate-600 cursor-pointer">All</button>
                            </div>
                        </div>
                        <div class="grid grid-cols-2 gap-1">
                            <label class="flex items-center gap-1.5 text-amber-300 font-bold cursor-pointer">
                                <input id="cfg-tier-gold" type="checkbox" checked class="accent-amber-400 cursor-pointer">
                                <span>🥇 Gold (85-89%)</span>
                            </label>
                            <label class="flex items-center gap-1.5 text-cyan-300 font-bold cursor-pointer">
                                <input id="cfg-tier-diamond" type="checkbox" checked class="accent-cyan-400 cursor-pointer">
                                <span>💎 Diamond (90-99%)</span>
                            </label>
                            <label class="flex items-center gap-1.5 text-amber-200 font-bold cursor-pointer">
                                <input id="cfg-tier-crown" type="checkbox" checked class="accent-amber-300 cursor-pointer">
                                <span>👑 Crown (100%)</span>
                            </label>
                            <label class="flex items-center gap-1.5 text-slate-300 font-bold cursor-pointer">
                                <input id="cfg-tier-below85" type="checkbox" class="accent-slate-400 cursor-pointer">
                                <span>⚪ All (&lt;85%)</span>
                            </label>
                        </div>
                    </div>

                    <div class="space-y-1.5 font-mono text-[11px] border-t border-slate-800 pt-2">
                        <div class="flex items-center justify-between text-[10px] font-sans text-slate-400 uppercase px-1">
                            <span>Factor (Enable / Weight %)</span>
                            <span>Threshold(s)</span>
                        </div>

                        <!-- 1. Delta -->
                        <div class="bg-[#0b0e14] border border-slate-800 rounded p-1.5 space-y-1">
                            <div class="flex items-center justify-between gap-2">
                                <label class="flex items-center gap-1.5 text-sky-300 font-bold cursor-pointer">
                                    <input id="cfg-en-delta" type="checkbox" checked onchange="updateCfgTotalWeightPreview()" class="accent-sky-400 cursor-pointer">
                                    <span>Delta</span>
                                </label>
                                <div class="flex items-center gap-1">
                                    <span class="text-[10px] text-slate-400">Wt%</span>
                                    <input id="cfg-wt-delta" type="number" min="0" max="100" step="5" value="20" oninput="updateCfgTotalWeightPreview()" class="w-12 bg-[#111622] border border-slate-700 rounded px-1 py-0.5 text-sky-300 text-right">
                                    <span class="text-[10px] text-slate-400 ml-1">MinΔ</span>
                                    <input id="cfg-min-delta" type="number" min="5000" step="5000" value="40000" class="w-16 bg-[#111622] border border-slate-700 rounded px-1 py-0.5 text-sky-200 text-right">
                                    <span class="text-[10px] text-slate-400">R</span>
                                    <input id="cfg-min-ratio" type="number" min="1.0" max="5.0" step="0.1" value="1.4" class="w-11 bg-[#111622] border border-slate-700 rounded px-1 py-0.5 text-sky-200 text-right">
                                </div>
                            </div>
                        </div>

                        <!-- 2. Opt / OI -->
                        <div class="bg-[#0b0e14] border border-slate-800 rounded p-1.5 space-y-1">
                            <div class="flex items-center justify-between gap-2">
                                <label class="flex items-center gap-1.5 text-amber-300 font-bold cursor-pointer">
                                    <input id="cfg-en-opt" type="checkbox" checked onchange="updateCfgTotalWeightPreview()" class="accent-amber-400 cursor-pointer">
                                    <span>Opt/OI</span>
                                </label>
                                <div class="flex items-center gap-1">
                                    <span class="text-[10px] text-slate-400">Wt%</span>
                                    <input id="cfg-wt-opt" type="number" min="0" max="100" step="5" value="20" oninput="updateCfgTotalWeightPreview()" class="w-12 bg-[#111622] border border-slate-700 rounded px-1 py-0.5 text-amber-300 text-right">
                                    <span class="text-[10px] text-slate-400 ml-1">Opt%</span>
                                    <input id="cfg-min-opt" type="number" min="50" max="95" step="1" value="68" class="w-12 bg-[#111622] border border-slate-700 rounded px-1 py-0.5 text-amber-200 text-right">
                                    <span class="text-[10px] text-slate-400">OI%</span>
                                    <input id="cfg-min-oi" type="number" min="0" max="80" step="5" value="20" class="w-12 bg-[#111622] border border-slate-700 rounded px-1 py-0.5 text-purple-300 text-right">
                                </div>
                            </div>
                        </div>

                        <!-- 3. Stock Breadth -->
                        <div class="bg-[#0b0e14] border border-slate-800 rounded p-1.5">
                            <div class="flex items-center justify-between gap-2">
                                <label class="flex items-center gap-1.5 text-cyan-300 font-bold cursor-pointer">
                                    <input id="cfg-en-stk" type="checkbox" checked onchange="updateCfgTotalWeightPreview()" class="accent-cyan-400 cursor-pointer">
                                    <span>Stock Wt</span>
                                </label>
                                <div class="flex items-center gap-1">
                                    <span class="text-[10px] text-slate-400">Wt%</span>
                                    <input id="cfg-wt-stk" type="number" min="0" max="100" step="5" value="15" oninput="updateCfgTotalWeightPreview()" class="w-12 bg-[#111622] border border-slate-700 rounded px-1 py-0.5 text-cyan-300 text-right">
                                    <span class="text-[10px] text-slate-400 ml-1">Min%</span>
                                    <input id="cfg-min-stk" type="number" min="50" max="95" step="1" value="60" class="w-14 bg-[#111622] border border-slate-700 rounded px-1 py-0.5 text-cyan-200 text-right">
                                </div>
                            </div>
                        </div>

                        <!-- 4. VWAP -->
                        <div class="bg-[#0b0e14] border border-slate-800 rounded p-1.5">
                            <div class="flex items-center justify-between gap-2">
                                <label class="flex items-center gap-1.5 text-fuchsia-300 font-bold cursor-pointer">
                                    <input id="cfg-en-vwap" type="checkbox" checked onchange="updateCfgTotalWeightPreview()" class="accent-fuchsia-400 cursor-pointer">
                                    <span>VWAP Align</span>
                                </label>
                                <div class="flex items-center gap-1">
                                    <span class="text-[10px] text-slate-400">Wt%</span>
                                    <input id="cfg-wt-vwap" type="number" min="0" max="100" step="5" value="15" oninput="updateCfgTotalWeightPreview()" class="w-12 bg-[#111622] border border-slate-700 rounded px-1 py-0.5 text-fuchsia-300 text-right">
                                    <span class="text-[10px] text-slate-500 ml-1">Price vs VWAP</span>
                                </div>
                            </div>
                        </div>

                        <!-- 5. Flow Trigger -->
                        <div class="bg-[#0b0e14] border border-slate-800 rounded p-1.5">
                            <div class="flex items-center justify-between gap-2">
                                <label class="flex items-center gap-1.5 text-emerald-300 font-bold cursor-pointer">
                                    <input id="cfg-en-trigger" type="checkbox" checked onchange="updateCfgTotalWeightPreview()" class="accent-emerald-400 cursor-pointer">
                                    <span>Flow Trigger</span>
                                </label>
                                <div class="flex items-center gap-1">
                                    <span class="text-[10px] text-slate-400">Wt%</span>
                                    <input id="cfg-wt-trigger" type="number" min="0" max="100" step="5" value="20" oninput="updateCfgTotalWeightPreview()" class="w-12 bg-[#111622] border border-slate-700 rounded px-1 py-0.5 text-emerald-300 text-right">
                                    <span class="text-[10px] text-slate-500 ml-1">Abs/Coil/Ice/Swp</span>
                                </div>
                            </div>
                        </div>

                        <!-- 6. Launch -->
                        <div class="bg-[#0b0e14] border border-slate-800 rounded p-1.5">
                            <div class="flex items-center justify-between gap-2">
                                <label class="flex items-center gap-1.5 text-slate-200 font-bold cursor-pointer">
                                    <input id="cfg-en-launch" type="checkbox" checked onchange="updateCfgTotalWeightPreview()" class="accent-slate-300 cursor-pointer">
                                    <span>Clean Launch</span>
                                </label>
                                <div class="flex items-center gap-1">
                                    <span class="text-[10px] text-slate-400">Wt%</span>
                                    <input id="cfg-wt-launch" type="number" min="0" max="100" step="5" value="10" oninput="updateCfgTotalWeightPreview()" class="w-12 bg-[#111622] border border-slate-700 rounded px-1 py-0.5 text-slate-200 text-right">
                                    <span class="text-[10px] text-slate-400 ml-1">MaxWick%</span>
                                    <input id="cfg-max-wick" type="number" min="10" max="90" step="5" value="35" class="w-12 bg-[#111622] border border-slate-700 rounded px-1 py-0.5 text-slate-200 text-right">
                                </div>
                            </div>
                        </div>

                        <div id="cfg-total-weight" class="text-[10px] font-sans text-slate-400 pt-1 border-t border-slate-800">
                            Active Weight Sum: 100% (normalized to 100%)
                        </div>
                        <div class="flex items-center gap-2 pt-0.5">
                            <button type="button" onclick="resetAlarmDefaults()" class="px-2.5 py-1 rounded bg-slate-800 hover:bg-slate-700 text-slate-300 font-sans font-bold text-xs cursor-pointer">
                                Reset
                            </button>
                            <button type="button" onclick="saveAlarmSettings()" class="flex-1 py-1 rounded bg-emerald-600 hover:bg-emerald-500 text-white font-sans font-bold text-xs cursor-pointer">
                                Apply &amp; Re-Evaluate
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- RIGHT BAR: SELECTED CANDLE DETAILS (ON BY DEFAULT) -->
        <div id="ff-right-panel" class="lg:col-span-3 bg-[#111622] border border-slate-800 rounded-lg p-3 flex flex-col gap-2 text-xs overflow-y-auto" style="max-height: calc(100vh - 75px);">
            <div class="flex items-center justify-between border-b border-slate-800 pb-1.5">
                <div>
                    <div class="text-[10px] font-black tracking-wider text-slate-400 uppercase">Selected Candle</div>
                    <div id="ins-time" class="font-mono text-base font-black text-sky-300">--:--</div>
                </div>
                <button id="ins-unlock-btn" type="button" onclick="unlockSelectedCandle()" class="hidden px-2 py-0.5 rounded bg-sky-950 border border-sky-500/50 text-[11px] font-bold text-sky-300 hover:bg-sky-900 cursor-pointer">
                    🔒 Locked ✕
                </button>
            </div>

            <!-- Big Confluence Confidence % + 6-Factor Breakdown -->
            <div class="bg-[#0b0e14] border border-slate-800 rounded p-2 space-y-1.5">
                <div class="flex items-center justify-between">
                    <div>
                        <div class="text-[9.5px] font-black text-slate-400 uppercase">Candle Confidence</div>
                        <div class="flex items-baseline gap-1.5">
                            <span id="ins-conf-pct" class="font-mono text-2xl font-black text-slate-200">--%</span>
                            <span id="ins-conf-dir" class="text-[11px] font-black text-slate-400">--</span>
                        </div>
                    </div>
                    <div class="text-right font-mono">
                        <div class="text-[9.5px] text-slate-500">Alarm Min</div>
                        <div id="ins-conf-min" class="text-sm font-black text-emerald-300">85%</div>
                    </div>
                </div>
                <div id="ins-conf-factors" class="space-y-0.5 pt-1 border-t border-slate-800/80 font-mono text-[10.5px]"></div>
            </div>

            <!-- Situation & Option Medal -->
            <div class="flex flex-wrap items-center gap-1.5">
                <span id="ins-situation-badge" class="px-2 py-0.5 rounded text-[11px] font-black bg-slate-800 text-slate-300 border border-slate-700">--</span>
                <span id="ins-tier-badge" class="hidden px-2 py-0.5 rounded text-[11px] font-black border"></span>
                <span id="ins-delta-rank-badge" class="hidden px-2 py-0.5 rounded text-[11px] font-black border"></span>
            </div>

            <!-- OHLC Compact Grid -->
            <div class="grid grid-cols-2 gap-1.5 bg-[#0b0e14] border border-slate-800 rounded p-2 font-mono text-xs">
                <div class="flex justify-between px-1"><span class="text-slate-400">O</span><span id="ins-o" class="font-bold text-slate-200">--</span></div>
                <div class="flex justify-between px-1"><span class="text-slate-400">H</span><span id="ins-h" class="font-bold text-emerald-300">--</span></div>
                <div class="flex justify-between px-1"><span class="text-slate-400">L</span><span id="ins-l" class="font-bold text-rose-300">--</span></div>
                <div class="flex justify-between px-1"><span class="text-slate-400">C</span><span id="ins-c" class="font-bold text-white">--</span></div>
            </div>

            <!-- Running Top-N Positive & Negative Delta So Far (Up to Selected Time) -->
            <div class="bg-[#0b0e14] border border-slate-800 rounded p-2 space-y-1.5">
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-black text-slate-300 uppercase">Top-<span id="ins-topn-label">3</span> Δ So Far</span>
                    <span id="ins-topn-until" class="font-mono text-[11px] font-bold text-sky-400">≤ --:--</span>
                </div>
                <div class="grid grid-cols-2 gap-2 font-mono text-[11.5px]">
                    <div class="space-y-0.5">
                        <div class="text-[10px] font-bold text-emerald-400 uppercase border-b border-emerald-900/60 pb-0.5">+ Positive</div>
                        <div id="ins-top-pos-list" class="space-y-0.5 text-slate-200">--</div>
                    </div>
                    <div class="space-y-0.5">
                        <div class="text-[10px] font-bold text-rose-400 uppercase border-b border-rose-900/60 pb-0.5">- Negative</div>
                        <div id="ins-top-neg-list" class="space-y-0.5 text-slate-200">--</div>
                    </div>
                </div>
            </div>

            <!-- Strikes, Options & Buildup Types -->
            <div class="bg-[#0b0e14] border border-slate-800 rounded p-2 space-y-1.5">
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-black text-slate-300 uppercase">Strikes &amp; Buildup</span>
                    <span id="ins-atm" class="font-mono text-xs font-bold text-amber-300">--</span>
                </div>
                <div class="flex justify-between font-mono text-xs">
                    <span class="text-slate-400">Opt Wt (U/D):</span>
                    <span id="ins-opt-wt" class="font-bold text-slate-100">--</span>
                </div>
                <div class="flex justify-between font-mono text-xs">
                    <span class="text-slate-400">Stk Wt (U/D):</span>
                    <span id="ins-stk-wt" class="font-bold text-slate-100">--</span>
                </div>
                <div class="flex justify-between font-mono text-xs">
                    <span class="text-slate-400">PCR / OI Wall:</span>
                    <span id="ins-pcr-oi" class="font-bold text-slate-100">--</span>
                </div>
                <div id="ins-opt-verdict" class="text-[11px] font-bold text-cyan-300 leading-snug">--</div>
                <div id="ins-strikes-list" class="space-y-1 pt-1 border-t border-slate-800/80 font-mono text-[11.5px]">
                    <div class="text-slate-500">No strike buildup data</div>
                </div>
            </div>

            <!-- Wick & Body Causes -->
            <div class="bg-[#0b0e14] border border-slate-800 rounded p-2 space-y-1 text-xs">
                <div class="text-[10px] font-black text-slate-400 uppercase">Candle Anatomy</div>
                <div class="flex justify-between gap-1"><span class="text-slate-400">Top Wick:</span><span id="ins-top-wick" class="font-bold text-slate-100 text-right">--</span></div>
                <div class="flex justify-between gap-1"><span class="text-slate-400">Bot Wick:</span><span id="ins-bot-wick" class="font-bold text-slate-100 text-right">--</span></div>
                <div id="ins-body-story" class="font-bold text-sky-300 leading-snug pt-0.5">--</div>
            </div>

            <!-- 30-Depth Order Flow + Executions + Iceberg -->
            <div class="bg-[#0b0e14] border border-slate-800 rounded p-2 space-y-1 font-mono text-xs">
                <div class="text-[10px] font-sans font-black text-slate-400 uppercase">30D Executions &amp; Iceberg</div>
                <div class="flex justify-between"><span class="text-slate-400">Buy/Sell:</span><span id="ins-bs-qty" class="font-bold text-slate-100">--</span></div>
                <div class="flex justify-between"><span class="text-slate-400">Trades (B/S):</span><span id="ins-bs-trades" class="font-bold text-slate-100">--</span></div>
                <div class="flex justify-between"><span class="text-slate-400">Avg Clip:</span><span id="ins-avg-clip" class="font-bold text-amber-300">--</span></div>
                <div class="flex justify-between"><span class="text-slate-400">Delta / CVD:</span><span id="ins-delta" class="font-bold">--</span></div>
                <div class="flex justify-between"><span class="text-slate-400">🧊 Iceberg B/S:</span><span id="ins-iceberg" class="font-bold text-cyan-300">--</span></div>
                <div class="flex justify-between"><span class="text-slate-400">Stealth / Spoof:</span><span id="ins-stealth-spoof" class="font-bold text-slate-200">--</span></div>
                <div class="flex justify-between"><span class="text-slate-400">Ask / Bid Blk:</span><span id="ins-blocks" class="font-bold text-slate-200">--</span></div>
            </div>

            <!-- Top-10 Accumulation Zones Inside This Bar -->
            <div class="bg-[#0b0e14] border border-slate-800 rounded p-2 space-y-1 font-mono text-xs">
                <div class="text-[10px] font-sans font-black text-amber-400 uppercase">Top-10 Accum Zones</div>
                <div id="ins-accum-zones" class="space-y-1 text-[11px] text-slate-300">None in this 5m bar</div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(() => {
    const IST_OFFSET_SEC = 19800;
    const TODAY_IST_STR = @json(\Illuminate\Support\Carbon::now('Asia/Kolkata')->toDateString());
    const AVAILABLE_DATES = @json($availableDates);
    const CSRF_TOKEN = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || @json(csrf_token());
    let selectedDate = @json($selectedDate);
    let selectedExpiry = @json($selectedExpiry);
    let daysView = Number(localStorage.getItem('ff_days_view') || 2);
    if (daysView !== 1 && daysView !== 2) daysView = 2;
    let chartAlign = localStorage.getItem('ff_chart_align') === 'left' ? 'left' : 'right';
    let activeConcept = 1;
    let topNSetting = Number(localStorage.getItem('ff_topn_setting') || 5);
    if (!Number.isInteger(topNSetting) || topNSetting < 1 || topNSetting > 10) topNSetting = 5;
    let isRightPanelOpen = true;

    let lockedBarTime = null;
    let chart = null;
    let baseSeries = null;
    let prevVwapSeries = null;
    let currVwapSeries = null;
    let contVwapSeries = null;
    let glyphPrimitive = null;
    let enrichedBars = [];
    let prevDayBars = [];
    let currDayBars = [];
    let fullCurrDayBars = [];
    let isReplayMode = false;
    let replayIndex = 0;

    // Live WebSocket & Auto-Sync State
    let liveWs = null;
    let protobufRoot = null;
    let futInstrumentKey = null;
    let liveSyncTimer = null;
    let prevVtt = null;
    let prevLtp = null;
    let lastBestBid = 0;
    let lastBestAsk = 0;
    let lastBidQty = 0;
    let lastAskQty = 0;
    let lastSyncedBucket = null;

    // Key Levels, DOM-30 Magnets & Editable Confluence Continuous Alarm State
    let minMagnetQty = Number(localStorage.getItem('ff_min_magnet') || 5000);
    if (!minMagnetQty || minMagnetQty < 500) minMagnetQty = 5000;
    let alarmEnabled = localStorage.getItem('ff_alarm_enabled') !== '0';
    const DEFAULT_ALARM_CONFIG = {
        confEnabled: true,
        minPct: 85,
        minDelta: 40000,
        minRatio: 1.4,
        minOptWt: 68,
        minOiPct: 20,
        minStkWt: 60,
        maxWickPct: 35,
        tiers: { below85: false, gold: true, diamond: true, crown: true },
        factors: {
            delta: { enabled: true, weight: 20 },
            opt: { enabled: true, weight: 20 },
            stk: { enabled: true, weight: 15 },
            vwap: { enabled: true, weight: 15 },
            trigger: { enabled: true, weight: 20 },
            launch: { enabled: true, weight: 10 },
        },
    };
    let alarmConfig = (() => {
        try {
            const saved = JSON.parse(localStorage.getItem('ff_alarm_config') || '{}');
            const sf = saved.factors || {};
            return {
                confEnabled: saved.confEnabled !== false,
                minPct: clamp(Number(saved.minPct ?? DEFAULT_ALARM_CONFIG.minPct), 0, 100),
                minDelta: Math.max(5000, Number(saved.minDelta ?? DEFAULT_ALARM_CONFIG.minDelta)),
                minRatio: clamp(Number(saved.minRatio ?? DEFAULT_ALARM_CONFIG.minRatio), 1.0, 5.0),
                minOptWt: clamp(Number(saved.minOptWt ?? DEFAULT_ALARM_CONFIG.minOptWt), 50, 95),
                minOiPct: clamp(Number(saved.minOiPct ?? DEFAULT_ALARM_CONFIG.minOiPct), 0, 80),
                minStkWt: clamp(Number(saved.minStkWt ?? DEFAULT_ALARM_CONFIG.minStkWt), 50, 95),
                maxWickPct: clamp(Number(saved.maxWickPct ?? DEFAULT_ALARM_CONFIG.maxWickPct), 10, 90),
                tiers: {
                    below85: saved.tiers?.below85 === true,
                    gold: saved.tiers?.gold !== false,
                    diamond: saved.tiers?.diamond !== false,
                    crown: saved.tiers?.crown !== false,
                },
                factors: {
                    delta: { enabled: sf.delta?.enabled !== false, weight: clamp(Number(sf.delta?.weight ?? 20), 0, 100) },
                    opt: { enabled: sf.opt?.enabled !== false, weight: clamp(Number(sf.opt?.weight ?? 20), 0, 100) },
                    stk: { enabled: sf.stk?.enabled !== false, weight: clamp(Number(sf.stk?.weight ?? 15), 0, 100) },
                    vwap: { enabled: sf.vwap?.enabled !== false, weight: clamp(Number(sf.vwap?.weight ?? 15), 0, 100) },
                    trigger: { enabled: sf.trigger?.enabled !== false, weight: clamp(Number(sf.trigger?.weight ?? 20), 0, 100) },
                    launch: { enabled: sf.launch?.enabled !== false, weight: clamp(Number(sf.launch?.weight ?? 10), 0, 100) },
                },
            };
        } catch (e) {
            return JSON.parse(JSON.stringify(DEFAULT_ALARM_CONFIG));
        }
    })();
    let sirenTimerId = null;
    let lastAlertedBarTime = null;
    let acknowledgedBannerBarTime = null;
    let topNAlarmEnabled = localStorage.getItem('ff_topn_alarm') === '1';
    let lastTopNAlertKey = null;
    let audioCtx = null;
    let sessionLevels = { pdh: null, pdl: null, orh: null, orl: null, magnets: [] };
    const TRADE_PTS = 20;
    let activeTradeSetup = null;

    const CONCEPT_META = {
        1: {
            pill: 'Concept 1: Split-Intent',
            legend: `
                <div><span class="text-sky-300 font-bold">Left Half:</span> Price Action (Green/Red). <span class="text-sky-300 font-bold">Right Half:</span> 30-Depth Net Delta.</div>
                <div><span class="text-amber-300 font-bold">Divergence (Green+Red):</span> Immediate visual proof of <b>Absorption</b> or <b>Coiling</b>.</div>
                <div><span class="text-emerald-300 font-bold">Green ▲1..▲N Below Bar:</span> Top-N Highest Positive Delta generated so far.</div>
                <div><span class="text-rose-300 font-bold">Red ▼1..▼N Below Bar:</span> Top-N Deepest Negative Delta generated so far.</div>
                <div><span class="text-cyan-300 font-bold">Top Medals (💎/🥇/🥈):</span> Strictly Option/Monitor-v2 high-level alerts + Top Strike Buildup.</div>
            `
        },
        2: {
            pill: 'Concept 2: Situation Glyphs',
            legend: `
                <div><span class="text-emerald-300 font-bold">Shield / Dome:</span> <b>Absorption</b> (Armored base for Bull Abs, roof for Bear Abs).</div>
                <div><span class="text-amber-300 font-bold">Cracked Box:</span> <b>Failed Absorption</b> (Defender trapped, fast flip!).</div>
                <div><span class="text-cyan-300 font-bold">Stacked Coil Bands:</span> <b>Volume Coiling</b> (Tight range + heavy 30D energy).</div>
                <div><span class="text-rose-300 font-bold">Hook / Wedge:</span> <b>Bull Fail / Bear Fail</b> (Tested wall &amp; rejected).</div>
                <div><span class="text-sky-300 font-bold">Spear:</span> Clean momentum; width scales with volume rank.</div>
            `
        },
        3: {
            pill: 'Concept 3: Order-Flow Profile',
            legend: `
                <div><span class="text-purple-300 font-bold">Profile Width (High→Low):</span> Shows where the 5m battle concentrated.</div>
                <div><span class="text-emerald-300 font-bold">Wide Base:</span> Bullish absorption at lows. <span class="text-rose-300 font-bold">Wide Top:</span> Bearish wall at highs.</div>
                <div><span class="text-amber-300 font-bold">Middle Bulge:</span> Coiling / balanced high-volume node.</div>
                <div><span class="text-white font-bold">Gold Dot:</span> Exact 30-Depth Bid/Ask Block price inside the bar.</div>
            `
        },
        4: {
            pill: 'Concept 4: 3-Zone Institutional',
            legend: `
                <div><span class="text-purple-300 font-bold">Outer Ghost Frame (High–Low):</span> Option Chain OI Skew (Put Floor = Emerald, Call Wall = Rose).</div>
                <div><span class="text-sky-300 font-bold">Inner Core (Open–Close):</span> 30-Depth Dynamics (Solid = Aligned, Band = Absorption, X = Failed Abs).</div>
                <div><span class="text-amber-300 font-bold">Width:</span> Scaled to 5m Total Volume (#1–#3 Session Volume widest).</div>
            `
        },
        5: {
            pill: 'Concept 5: Importance Heatmap',
            legend: `
                <div><span class="text-slate-400 font-bold">Slim Muted Tick:</span> Low-conviction drift (noise fades away).</div>
                <div><span class="text-sky-300 font-bold">Full-Width Bar:</span> Coiling, Absorption, or Top-N Delta spike.</div>
                <div><span class="text-cyan-300 font-bold">💎 / 🥇 / 🥈 Aura &amp; Badge:</span> Option/Strike-verified elite bars jump off the screen.</div>
            `
        },
        0: {
            pill: '0. Classic OHLC',
            legend: `<div>Standard green/red candlesticks based purely on Close vs Open, with Option medals and Top-N ±Delta numbers.</div>`
        }
    };

    window.toggleSettingsDropdown = function() {
        document.getElementById('ff-settings-dropdown')?.classList.toggle('hidden');
    };

    window.toggleLegendDrawer = function() {
        document.getElementById('ff-legend-drawer')?.classList.toggle('hidden');
    };

    window.toggleActivityWidth = function(fromCheckbox = false) {
        const cb = document.getElementById('ff-activity-width');
        const pill = document.getElementById('ff-activity-width-pill');
        if (!fromCheckbox && cb) {
            cb.checked = !cb.checked;
        }
        const isOn = cb ? cb.checked : true;
        if (pill) {
            pill.textContent = isOn ? '↔ Activity Width: ON' : '↔ Activity Width: OFF';
            pill.className = isOn
                ? 'px-2 py-0.5 rounded border text-[10px] font-black transition cursor-pointer bg-cyan-950/80 border-cyan-400/60 text-cyan-200'
                : 'px-2 py-0.5 rounded border text-[10px] font-black transition cursor-pointer bg-slate-900 border-slate-700 text-slate-400';
        }
        redrawActiveConcept();
    };

    window.unlockSelectedCandle = function() {
        lockedBarTime = null;
        document.getElementById('ins-unlock-btn')?.classList.add('hidden');
        if (glyphPrimitive) glyphPrimitive.setBars(enrichedBars);
    };

    window.toggleRightInspector = function() {
        isRightPanelOpen = !isRightPanelOpen;
        const panel = document.getElementById('ff-right-panel');
        const chartCol = document.getElementById('ff-chart-col');
        const btn = document.getElementById('ff-inspector-toggle-btn');
        if (panel && chartCol) {
            panel.classList.toggle('hidden', !isRightPanelOpen);
            chartCol.classList.toggle('lg:col-span-12', !isRightPanelOpen);
            chartCol.classList.toggle('lg:col-span-9', isRightPanelOpen);
        }
        if (btn) {
            btn.textContent = isRightPanelOpen ? 'Panel: ON' : 'Panel: OFF';
            btn.className = isRightPanelOpen
                ? 'px-2 py-0.5 rounded bg-sky-950/90 border border-sky-400/60 text-sky-200 text-[11px] font-bold cursor-pointer'
                : 'px-2 py-0.5 rounded bg-slate-800 hover:bg-slate-700 border border-slate-600 text-slate-200 text-[11px] font-bold cursor-pointer';
        }
        setTimeout(() => {
            const container = document.getElementById('ff-chart-container');
            if (chart && container) chart.applyOptions({ width: container.clientWidth, height: container.clientHeight });
        }, 50);
    };

    window.onTopNChange = function(val) {
        const n = Math.round(Number(val));
        topNSetting = (Number.isInteger(n) && n >= 1 && n <= 10) ? n : 5;
        localStorage.setItem('ff_topn_setting', String(topNSetting));
        document.getElementById('ins-topn-label').textContent = String(topNSetting);
        if (glyphPrimitive) glyphPrimitive.setBars(enrichedBars);
        const target = lockedBarTime !== null
            ? enrichedBars.find(b => b.time === lockedBarTime)
            : enrichedBars[enrichedBars.length - 1];
        if (target) updateInspector(target);
    };

    function formatIstHHMM(bar) {
        if (bar.time_str && /^\d{2}:\d{2}/.test(String(bar.time_str))) {
            return String(bar.time_str).slice(0, 5);
        }
        const ts = Number(bar.time || bar.timestamp || 0);
        const d = new Date((ts - IST_OFFSET_SEC) * 1000);
        return `${String(d.getUTCHours()).padStart(2, '0')}:${String(d.getUTCMinutes()).padStart(2, '0')}`;
    }

    function fmtQty(q) {
        const abs = Math.abs(Number(q || 0));
        if (abs >= 100000) return `${(abs / 100000).toFixed(1)}L`;
        if (abs >= 1000) return `${(abs / 1000).toFixed(0)}k`;
        return `${Math.round(abs)}`;
    }

    function clamp(val, min, max) {
        return Math.max(min, Math.min(max, val));
    }

    // Strict High-Accuracy Tiering:
    // - Diamond: |netDelta| >= 75,000 + Top-10 Δ + Directional Option/OI/Strike/Structure/Clip + Clean Launch (Max 2/day)
    // - Gold:    |netDelta| >= 50,000 (50k-74k+) + Top-10 Δ + Directional Option/OI/Structure (Max 3/day)
    // - Silver:  |netDelta| >= 40,000 (40k-50k+) + Top-10 Δ + Directional Option/OI/Clean Launch (Max 4/day)
    function applyStrictSessionTiers(bars, decByTime = {}) {
        let diamondCount = 0;
        let goldCount = 0;
        let silverCount = 0;
        let lastMedalIdx = -99;

        const clips = bars.map(b => Number(b.avgClipQty || 0)).filter(v => v > 0).sort((a, b) => a - b);
        const medianClip = clips.length ? clips[Math.floor(clips.length / 2)] : 0;

        for (let i = 0; i < bars.length; i++) {
            const b = bars[i];
            const prev = i > 0 ? bars[i - 1] : null;
            const dec = decByTime[b.timeStr] || null;
            b.tier = 'STANDARD';

            if (i - lastMedalIdx < 5) continue; // 5-bar (25 min) cooldown between medals

            const absDelta = Math.abs(b.netDelta || 0);
            if (absDelta < 40000) continue; // Minimum 40k Net Delta required for any medal

            const domOptWt = (b.optUpWt !== null && b.optDownWt !== null) ? Math.max(b.optUpWt, b.optDownWt) : 0;
            const optBull = (b.optUpWt || 0) >= (b.optDownWt || 0);
            const deltaMatchesDir = optBull ? (b.netDelta >= 40000) : (b.netDelta <= -40000);
            const isTop10Delta = optBull
                ? (b.posDeltaRank !== null && b.posDeltaRank <= 10)
                : (b.negDeltaRank !== null && b.negDeltaRank <= 10);

            if (!deltaMatchesDir || !isTop10Delta) continue;

            // Directional OI Skew alignment
            const oiMatch = (optBull && b.diffPct >= 22) || (!optBull && b.diffPct <= -22);
            const strongOiMatch = (optBull && b.diffPct >= 28) || (!optBull && b.diffPct <= -28);

            // Directional Price & Breakout Launch
            const isCleanCandle = optBull
                ? (b.isPriceUp && b.lowerWick <= b.span * 0.35)
                : (!b.isPriceUp && b.upperWick <= b.span * 0.35);
            const isBreakoutFollow = !prev || (optBull ? (b.close >= prev.close) : (b.close <= prev.close));
            const isCleanLaunch = isCleanCandle && isBreakoutFollow;

            // Directional Structure (Iceberg, Top-10 Accum Zone, Situation)
            const hasDirIceberg = optBull ? (b.icebergBuy > 0) : (b.icebergSell > 0);
            const hasDirAccum = Array.isArray(b.topVolZones) && b.topVolZones.some(z => optBull ? z.side === 'BID' : z.side === 'ASK');
            const hasDirSituation = optBull
                ? (b.situation === 'BULL_ABSORPTION' || b.situation === 'FAILED_BEAR_ABSORPTION' || b.situation === 'BULL_VOLUME_COILING' || b.situation === 'BEAR_FAIL')
                : (b.situation === 'BEAR_ABSORPTION' || b.situation === 'FAILED_BULL_ABSORPTION' || b.situation === 'BEAR_VOLUME_COILING' || b.situation === 'BULL_FAIL');
            const hasDirStructure = hasDirIceberg || hasDirAccum || hasDirSituation;

            // Directional Strike Buildup Support (PE SB / CE SC for Bull; CE SB / PE SC for Bear)
            const hasStrikeSupport = Array.isArray(b.topStrikes) && b.topStrikes.some(st => {
                const ot = String(st.option_type || '').toUpperCase();
                const bt = String(st.buildup_type || '').toUpperCase();
                return optBull
                    ? ((ot === 'PE' && bt === 'SB') || (ot === 'CE' && (bt === 'SC' || bt === 'LU')))
                    : ((ot === 'CE' && bt === 'SB') || (ot === 'PE' && (bt === 'SC' || bt === 'LU')));
            });

            // Institutional Clip Size check (when clip telemetry is present)
            const hasClipOk = (medianClip === 0 || b.avgClipQty === 0 || b.avgClipQty >= medianClip * 0.95);
            const isDecElite = dec && dec.action && dec.action !== 'NONE' && dec.action !== 'WAIT' && String(dec.tier || '').toUpperCase().includes('ELITE');

            // 💎 DIAMOND: >= 75,000 Net Delta + Top-10 Δ + Strong Option/OI + Directional Structure/Strike + Clean Launch + Clip
            if (diamondCount < 2 && absDelta >= 75000 && ((isDecElite && isCleanLaunch) || (domOptWt >= 74 && strongOiMatch && (hasDirStructure || hasStrikeSupport) && isCleanLaunch && hasClipOk))) {
                b.tier = 'DIAMOND';
                diamondCount++;
                lastMedalIdx = i;
            }
            // 🥇 GOLD: 50,000 - 74,999+ Net Delta + Top-10 Δ + Option/OI + (Structure or Strike Support) + Clean Launch
            else if (goldCount < 3 && absDelta >= 50000 && domOptWt >= 70 && oiMatch && (hasDirStructure || hasStrikeSupport) && isCleanLaunch) {
                b.tier = 'GOLD';
                goldCount++;
                lastMedalIdx = i;
            }
            // 🥈 SILVER: 40,000 - 49,999+ Net Delta + Top-10 Δ + Option/OI + Clean Launch
            else if (silverCount < 4 && absDelta >= 40000 && domOptWt >= 68 && oiMatch && isCleanLaunch) {
                b.tier = 'SILVER';
                silverCount++;
                lastMedalIdx = i;
            }
        }
    }
    // Recompute chronological (no-lookahead) Top-N Positive & Negative Delta AND Top-N Buy/Sell Iceberg ranks up to each bar
    function computeRunningDeltaRanks(bars) {
        const posSoFar = [];
        const negSoFar = [];
        const iceBuySoFar = [];
        const iceSellSoFar = [];
        for (let i = 0; i < bars.length; i++) {
            const b = bars[i];
            b.posDeltaRank = null;
            b.negDeltaRank = null;
            b.posIcebergRank = null;
            b.negIcebergRank = null;

            if (b.netDelta > 0) {
                posSoFar.push(b.netDelta);
                posSoFar.sort((a, x) => x - a);
                const rank = posSoFar.indexOf(b.netDelta) + 1;
                if (rank >= 1 && rank <= 10) b.posDeltaRank = rank;
            } else if (b.netDelta < 0) {
                negSoFar.push(b.netDelta);
                negSoFar.sort((a, x) => a - x);
                const rank = negSoFar.indexOf(b.netDelta) + 1;
                if (rank >= 1 && rank <= 10) b.negDeltaRank = rank;
            }

            if (b.icebergBuy > 0) {
                iceBuySoFar.push(b.icebergBuy);
                iceBuySoFar.sort((a, x) => x - a);
                const rank = iceBuySoFar.indexOf(b.icebergBuy) + 1;
                if (rank >= 1 && rank <= 10) b.posIcebergRank = rank;
            }
            if (b.icebergSell > 0) {
                iceSellSoFar.push(b.icebergSell);
                iceSellSoFar.sort((a, x) => x - a);
                const rank = iceSellSoFar.indexOf(b.icebergSell) + 1;
                if (rank >= 1 && rank <= 10) b.negIcebergRank = rank;
            }
        }
    }

    // ── Custom Canvas 2D Primitive (Strictly Bounded to [yHigh, yLow] + Option Medals & Running Top-N ±Delta) ──
    class FutureFlowGlyphPrimitive {
        constructor() {
            this._chart = null;
            this._series = null;
            this._requestUpdate = null;
            this._bars = [];
        }
        attached(param) {
            this._chart = param.chart;
            this._series = param.series;
            this._requestUpdate = param.requestUpdate;
        }
        detached() {
            this._chart = null;
            this._series = null;
            this._requestUpdate = null;
        }
        setBars(bars) {
            this._bars = Array.isArray(bars) ? bars : [];
            if (this._requestUpdate) this._requestUpdate();
        }
        updateAllViews() {}
        paneViews() {
            const self = this;
            return [{
                zOrder: () => 'top',
                renderer: () => ({
                    draw: (target) => {
                        if (!self._chart || !self._series || !self._bars.length) return;
                        const timeScale = self._chart.timeScale();
                        const showTicks = document.getElementById('ff-ohlc-ticks')?.checked ?? true;
                        const showLabels = document.getElementById('ff-bar-labels')?.checked ?? true;
                        const useActivityWidth = document.getElementById('ff-activity-width')?.checked ?? true;

                        target.useBitmapCoordinateSpace((scope) => {
                            const ctx = scope.context;
                            const hR = scope.horizontalPixelRatio;
                            const vR = scope.verticalPixelRatio;
                            const scale = Math.min(hR, vR);
                            const showLevels = document.getElementById('ff-levels-toggle')?.checked ?? true;

                            // ── DRAW DAY SEPARATOR VERTICAL LINE IN 2D VIEW ──
                            if (daysView === 2 && prevDayBars.length > 0 && currDayBars.length > 0) {
                                const xSplit = timeScale.timeToCoordinate(currDayBars[0].time);
                                if (xSplit !== null) {
                                    const sx = (xSplit * hR) - (6 * hR);
                                    ctx.save();
                                    ctx.strokeStyle = 'rgba(148, 163, 184, 0.55)';
                                    ctx.lineWidth = 1.5 * scale;
                                    ctx.setLineDash([6 * scale, 4 * scale]);
                                    ctx.beginPath();
                                    ctx.moveTo(sx, 0);
                                    ctx.lineTo(sx, scope.bitmapSize.height);
                                    ctx.stroke();
                                    ctx.setLineDash([]);

                                    ctx.font = `bold ${Math.round(9.5 * scale)}px ui-monospace, monospace`;
                                    ctx.fillStyle = 'rgba(56, 189, 248, 0.9)';
                                    ctx.textAlign = 'left';
                                    ctx.textBaseline = 'top';
                                    ctx.fillText(`│ ${selectedDate}`, sx + 4 * hR, 6 * vR);
                                    ctx.restore();
                                }
                            }

                            // ── DRAW PDH / PDL / 30m ORH / ORL & UNFILLED DOM-30 MAGNETS ──
                            if (showLevels && sessionLevels) {
                                ctx.save();
                                const rightX = scope.bitmapSize.width - 8 * hR;
                                const drawRefLine = (price, label, color, dash = [5 * scale, 4 * scale]) => {
                                    if (!price) return;
                                    const yc = self._series.priceToCoordinate(price);
                                    if (yc === null) return;
                                    const py = yc * vR;
                                    ctx.strokeStyle = color;
                                    ctx.lineWidth = 1.2 * scale;
                                    ctx.setLineDash(dash);
                                    ctx.beginPath();
                                    ctx.moveTo(0, py);
                                    ctx.lineTo(rightX, py);
                                    ctx.stroke();
                                    ctx.setLineDash([]);
                                    ctx.font = `bold ${Math.round(9.5 * scale)}px ui-monospace, monospace`;
                                    ctx.fillStyle = color;
                                    ctx.textAlign = 'right';
                                    ctx.textBaseline = 'bottom';
                                    ctx.fillText(`${label} ${Number(price).toFixed(1)}`, rightX, py - 2 * vR);
                                };
                                drawRefLine(sessionLevels.pdh, 'PDH', 'rgba(251, 113, 133, 0.75)');
                                drawRefLine(sessionLevels.pdl, 'PDL', 'rgba(52, 211, 153, 0.75)');
                                drawRefLine(sessionLevels.orh, 'ORH', 'rgba(56, 189, 248, 0.72)', [3 * scale, 3 * scale]);
                                drawRefLine(sessionLevels.orl, 'ORL', 'rgba(167, 139, 250, 0.72)', [3 * scale, 3 * scale]);

                                // Unfilled DOM-30 Resting Order Magnets (extending forward from creation bar)
                                if (Array.isArray(sessionLevels.magnets)) {
                                    for (const mag of sessionLevels.magnets) {
                                        const xStart = timeScale.timeToCoordinate(mag.time);
                                        const yMag = self._series.priceToCoordinate(mag.price);
                                        if (xStart === null || yMag === null) continue;
                                        const mx = xStart * hR;
                                        const my = yMag * vR;
                                        const mColor = mag.side === 'BID' ? 'rgba(52, 211, 153, 0.85)' : 'rgba(251, 191, 36, 0.85)';
                                        ctx.strokeStyle = mColor;
                                        ctx.lineWidth = 1.5 * scale;
                                        ctx.setLineDash([2 * scale, 2 * scale]);
                                        ctx.beginPath();
                                        ctx.moveTo(mx, my);
                                        ctx.lineTo(rightX, my);
                                        ctx.stroke();
                                        ctx.setLineDash([]);
                                        ctx.font = `bold ${Math.round(9 * scale)}px ui-monospace, monospace`;
                                        ctx.fillStyle = mColor;
                                        ctx.textAlign = 'right';
                                        ctx.textBaseline = 'bottom';
                                        ctx.fillText(`🧲${mag.side} ${fmtQty(mag.qty)} @ ${mag.price.toFixed(1)}`, rightX - 90 * hR, my - 2 * vR);
                                    }
                                }
                                ctx.restore();
                            }

                            // ── DRAW ACTIVE SIGNAL 20-PT TARGET (TP) & STOP LOSS (SL) ON CHART ──
                            if (activeTradeSetup) {
                                const xSig = timeScale.timeToCoordinate(activeTradeSetup.time);
                                const yEnt = self._series.priceToCoordinate(activeTradeSetup.entry);
                                const yTp = self._series.priceToCoordinate(activeTradeSetup.tp);
                                const ySl = self._series.priceToCoordinate(activeTradeSetup.sl);
                                if (yEnt !== null && yTp !== null && ySl !== null) {
                                    ctx.save();
                                    const sx = xSig !== null ? Math.max(0, xSig * hR) : 0;
                                    const rightX = scope.bitmapSize.width - 8 * hR;
                                    const ey = yEnt * vR;
                                    const ty = yTp * vR;
                                    const sy = ySl * vR;

                                    if (rightX > sx) {
                                        // Shaded TP & SL zones
                                        ctx.fillStyle = 'rgba(16, 185, 129, 0.08)';
                                        ctx.fillRect(sx, Math.min(ey, ty), rightX - sx, Math.abs(ty - ey));
                                        ctx.fillStyle = 'rgba(244, 63, 94, 0.08)';
                                        ctx.fillRect(sx, Math.min(ey, sy), rightX - sx, Math.abs(sy - ey));

                                        const drawTradeLine = (py, color, width, dash, label) => {
                                            ctx.strokeStyle = color;
                                            ctx.lineWidth = width * scale;
                                            ctx.setLineDash(dash);
                                            ctx.beginPath();
                                            ctx.moveTo(sx, py);
                                            ctx.lineTo(rightX, py);
                                            ctx.stroke();
                                            ctx.setLineDash([]);

                                            ctx.font = `900 ${Math.round(9.5 * scale)}px ui-monospace, monospace`;
                                            const tw = ctx.measureText(label).width + 10 * hR;
                                            const th = 14 * vR;
                                            ctx.fillStyle = 'rgba(11, 14, 20, 0.90)';
                                            ctx.fillRect(rightX - tw, py - th - 2 * vR, tw, th);
                                            ctx.strokeStyle = color;
                                            ctx.lineWidth = 1 * scale;
                                            ctx.strokeRect(rightX - tw, py - th - 2 * vR, tw, th);
                                            ctx.fillStyle = color;
                                            ctx.textAlign = 'right';
                                            ctx.textBaseline = 'middle';
                                            ctx.fillText(label, rightX - 5 * hR, py - th / 2 - 2 * vR);
                                        };

                                        const tpTag = activeTradeSetup.status === 'TP HIT' ? ` ✅ HIT @ ${activeTradeSetup.exitTime}` : '';
                                        const slTag = activeTradeSetup.status === 'SL HIT' ? ` ❌ HIT @ ${activeTradeSetup.exitTime}` : '';
                                        drawTradeLine(ty, '#10b981', 1.8, [], `🎯 TP +${TRADE_PTS}p: ${activeTradeSetup.tp.toFixed(1)}${tpTag}`);
                                        drawTradeLine(ey, '#38bdf8', 1.3, [4 * scale, 3 * scale], `▶ ${activeTradeSetup.tierIcon} ${activeTradeSetup.dir} ENTRY (${activeTradeSetup.timeStr}): ${activeTradeSetup.entry.toFixed(1)}`);
                                        drawTradeLine(sy, '#f43f5e', 1.8, [], `🛑 SL -${TRADE_PTS}p: ${activeTradeSetup.sl.toFixed(1)}${slTag}`);
                                    }
                                    ctx.restore();
                                }
                            }

                            let barSpacingPx = 12;
                            if (self._bars.length >= 2) {
                                const x0 = timeScale.timeToCoordinate(self._bars[0].time);
                                const x1 = timeScale.timeToCoordinate(self._bars[1].time);
                                if (x0 !== null && x1 !== null) {
                                    barSpacingPx = Math.abs(x1 - x0);
                                }
                            }
                            const baseBarPx = Math.max(4, Math.min(26, barSpacingPx * 0.70));

                            ctx.save();
                            ctx.textAlign = 'center';
                            ctx.textBaseline = 'middle';

                            for (let i = 0; i < self._bars.length; i++) {
                                const b = self._bars[i];
                                const widthMult = useActivityWidth ? clamp(Number(b.activityWidthMult || 1.0), 0.45, 1.40) : 1.0;
                                const wPx = Math.max(3, baseBarPx * widthMult) * hR;
                                const xCoord = timeScale.timeToCoordinate(b.time);
                                const yHCoord = self._series.priceToCoordinate(b.high);
                                const yLCoord = self._series.priceToCoordinate(b.low);
                                const yOCoord = self._series.priceToCoordinate(b.open);
                                const yCCoord = self._series.priceToCoordinate(b.close);
                                if (xCoord === null || yHCoord === null || yLCoord === null || yOCoord === null || yCCoord === null) continue;

                                const cx = xCoord * hR;
                                const topY = Math.min(yHCoord, yLCoord) * vR;
                                const botY = Math.max(yHCoord, yLCoord) * vR;
                                const spanH = Math.max(2 * vR, botY - topY);

                                const yO = clamp(yOCoord * vR, topY, botY);
                                const yC = clamp(yCCoord * vR, topY, botY);
                                const bodyTop = clamp(Math.min(yO, yC), topY, botY);
                                const bodyBot = clamp(Math.max(yO, yC), topY, botY);
                                const bodyH = Math.max(2 * vR, bodyBot - bodyTop);

                                if (lockedBarTime !== null && b.time === lockedBarTime) {
                                    const selW = wPx + 8 * hR;
                                    ctx.strokeStyle = '#38bdf8';
                                    ctx.lineWidth = 1.5 * scale;
                                    ctx.strokeRect(cx - selW / 2, topY - 2 * vR, selW, spanH + 4 * vR);
                                }

                                const conf = computeCandleConfluence(b);
                                const isConfBadge = doesScoreMatchAlarmFilter(conf.pctScore);

                                if (activeConcept !== 0) {
                                    if (isConfBadge && conf.pctScore >= 85) {
                                        const auraW = wPx + 6 * hR;
                                        ctx.fillStyle = conf.pctScore >= 100
                                            ? 'rgba(251, 191, 36, 0.22)'
                                            : (conf.pctScore >= 90 ? 'rgba(34, 211, 238, 0.22)' : 'rgba(245, 158, 11, 0.18)');
                                        ctx.fillRect(cx - auraW / 2, topY, auraW, spanH);
                                    }

                                    if (activeConcept === 1) {
                                        drawConcept1SplitIntent(ctx, b, cx, wPx, topY, botY, bodyTop, bodyBot, bodyH, hR, vR, scale);
                                    } else if (activeConcept === 2) {
                                        drawConcept2SituationGlyph(ctx, b, cx, wPx, topY, botY, spanH, bodyTop, bodyBot, bodyH, hR, vR, scale);
                                    } else if (activeConcept === 3) {
                                        drawConcept3OrderFlowProfile(ctx, b, cx, wPx, topY, botY, spanH, bodyTop, bodyBot, hR, vR, scale, self._series);
                                    } else if (activeConcept === 4) {
                                        drawConcept4ThreeZone(ctx, b, cx, wPx, topY, botY, spanH, bodyTop, bodyBot, bodyH, hR, vR, scale);
                                    } else if (activeConcept === 5) {
                                        drawConcept5Heatmap(ctx, b, cx, wPx, topY, botY, spanH, bodyTop, bodyBot, bodyH, hR, vR, scale);
                                    }

                                    if (showTicks && activeConcept !== 1) {
                                        const tickW = Math.max(3 * hR, wPx * 0.42);
                                        ctx.strokeStyle = '#94a3b8';
                                        ctx.lineWidth = Math.max(1, 1.3 * scale);
                                        ctx.beginPath(); ctx.moveTo(cx - tickW, yO); ctx.lineTo(cx, yO); ctx.stroke();

                                        ctx.strokeStyle = b.isPriceUp ? '#34d399' : '#fb7185';
                                        ctx.lineWidth = Math.max(1.2, 1.8 * scale);
                                        ctx.beginPath(); ctx.moveTo(cx, yC); ctx.lineTo(cx + tickW, yC); ctx.stroke();
                                    }
                                }

                                // ── TOP-10 ACCUMULATION VOLUME ZONES (Exact Price Shelf Inside [topY, botY]) ──
                                if (Array.isArray(b.topVolZones) && b.topVolZones.length > 0 && activeConcept !== 0) {
                                    const shelfHalfW = (wPx * 0.62) + 3 * hR;
                                    for (let z = 0; z < b.topVolZones.length; z++) {
                                        const zv = b.topVolZones[z];
                                        const yZ = self._series.priceToCoordinate(zv.price);
                                        if (yZ === null) continue;
                                        const zy = clamp(yZ * vR, topY, botY);
                                        ctx.strokeStyle = zv.side === 'BID' ? '#34d399' : '#fbbf24';
                                        ctx.lineWidth = Math.max(2, 2.5 * scale);
                                        ctx.beginPath();
                                        ctx.moveTo(cx - shelfHalfW, zy);
                                        ctx.lineTo(cx + shelfHalfW, zy);
                                        ctx.stroke();

                                        ctx.fillStyle = zv.side === 'BID' ? '#10b981' : '#f59e0b';
                                        ctx.beginPath();
                                        ctx.arc(cx + shelfHalfW, zy, 2.2 * scale, 0, Math.PI * 2);
                                        ctx.fill();
                                    }
                                }

                                // ── ON-BAR CONFLUENCE TIER (GOLD 85% / DIAMOND 90% / CROWN 100%) & TOP-N ICEBERGS (TOP) + TOP-N ±DELTA (BOTTOM) ──
                                if (showLabels) {
                                    const isTopBuyIce = (b.icebergBuy > 0 && b.posIcebergRank && b.posIcebergRank <= topNSetting);
                                    const isTopSellIce = (b.icebergSell > 0 && b.negIcebergRank && b.negIcebergRank <= topNSetting);
                                    const hasTopIceberg = isTopBuyIce || isTopSellIce;

                                    let nextTopY = topY - 11 * vR;

                                    // 1. Supply/Demand Colored Iceberg Count Pill (Green for Buy Demand, Red for Sell Supply)
                                    if (hasTopIceberg) {
                                        const isBuyDom = isTopBuyIce && (!isTopSellIce || b.icebergBuy >= b.icebergSell);
                                        const iceLabel = (isTopBuyIce && isTopSellIce)
                                            ? `🧊${b.icebergBuy}B/${b.icebergSell}S`
                                            : (isTopBuyIce ? `🧊${b.icebergBuy}B` : `🧊${b.icebergSell}S`);

                                        ctx.font = `900 ${Math.round(9.5 * scale)}px ui-monospace, monospace`;
                                        const iw = ctx.measureText(iceLabel).width + 7 * hR;
                                        const ih = 14 * vR;
                                        ctx.fillStyle = isBuyDom ? 'rgba(6, 78, 59, 0.94)' : 'rgba(136, 19, 55, 0.94)';
                                        ctx.strokeStyle = isBuyDom ? '#10b981' : '#fb7185';
                                        ctx.lineWidth = 1.3 * scale;
                                        ctx.fillRect(cx - iw / 2, nextTopY - ih / 2, iw, ih);
                                        ctx.strokeRect(cx - iw / 2, nextTopY - ih / 2, iw, ih);
                                        ctx.fillStyle = isBuyDom ? '#a7f3d0' : '#fecdd3';
                                        ctx.fillText(iceLabel, cx, nextTopY);
                                        nextTopY -= 16 * vR;
                                    }

                                    // 2. Confluence Tier Pill at Top of Candle (Gold 85%+, Diamond 90%+, Crown 100%)
                                    if (isConfBadge) {
                                        const cIcon = conf.pctScore >= 100 ? '👑' : (conf.pctScore >= 90 ? '💎' : (conf.pctScore >= 85 ? '🥇' : '⚪'));
                                        const cLabel = `${cIcon} ${conf.pctScore}%`;
                                        const cDirColor = conf.optBull ? '#34d399' : '#fb7185';
                                        const cBg = conf.pctScore >= 100
                                            ? 'rgba(8, 51, 68, 0.96)'
                                            : (conf.pctScore >= 90
                                                ? 'rgba(8, 51, 68, 0.92)'
                                                : (conf.pctScore >= 85 ? 'rgba(69, 26, 3, 0.92)' : 'rgba(15, 23, 42, 0.90)'));
                                        const cBorder = conf.pctScore >= 100
                                            ? '#fbbf24'
                                            : (conf.pctScore >= 90 ? '#22d3ee' : (conf.pctScore >= 85 ? '#f59e0b' : cDirColor));
                                        const cText = conf.pctScore >= 100
                                            ? '#fde68a'
                                            : (conf.pctScore >= 90 ? '#a5f3fc' : (conf.pctScore >= 85 ? '#fde68a' : '#e2e8f0'));

                                        ctx.font = `900 ${Math.round(9.5 * scale)}px ui-monospace, monospace`;
                                        const cw = ctx.measureText(cLabel).width + 8 * hR;
                                        const ch = 14 * vR;
                                        ctx.fillStyle = cBg;
                                        ctx.strokeStyle = cBorder;
                                        ctx.lineWidth = (conf.pctScore >= 100 ? 1.8 : 1.4) * scale;
                                        ctx.fillRect(cx - cw / 2, nextTopY - ch / 2, cw, ch);
                                        ctx.strokeRect(cx - cw / 2, nextTopY - ch / 2, cw, ch);
                                        ctx.fillStyle = cText;
                                        ctx.fillText(cLabel, cx, nextTopY);
                                        nextTopY -= 16 * vR;
                                    }

                                    // Running Top-N Positive (Green) or Negative (Red) Delta generated so far (Larger Readable Font)
                                    const isPosTop = (b.posDeltaRank && b.posDeltaRank <= topNSetting);
                                    const isNegTop = (b.negDeltaRank && b.negDeltaRank <= topNSetting);
                                    if (isPosTop || isNegTop) {
                                        const rankNum = isPosTop ? b.posDeltaRank : b.negDeltaRank;
                                        const arrow = isPosTop ? '▲' : '▼';
                                        const valStr = `${isPosTop ? '+' : '-'}${fmtQty(b.netDelta)}`;
                                        const lbl = `${arrow}${rankNum} ${valStr}`;
                                        const labelY = botY + 12 * vR;

                                        ctx.font = `900 ${Math.round(10.5 * scale)}px ui-monospace, monospace`;
                                        const lw = ctx.measureText(lbl).width + 8 * hR;
                                        const lh = 16 * vR;
                                        ctx.fillStyle = isPosTop
                                            ? (rankNum === 1 ? 'rgba(6, 78, 59, 0.96)' : 'rgba(6, 78, 59, 0.78)')
                                            : (rankNum === 1 ? 'rgba(136, 19, 55, 0.96)' : 'rgba(136, 19, 55, 0.78)');
                                        ctx.strokeStyle = isPosTop ? '#34d399' : '#fb7185';
                                        ctx.lineWidth = (rankNum === 1 ? 1.6 : 1.1) * scale;
                                        ctx.fillRect(cx - lw / 2, labelY - lh / 2, lw, lh);
                                        ctx.strokeRect(cx - lw / 2, labelY - lh / 2, lw, lh);

                                        ctx.fillStyle = isPosTop ? '#a7f3d0' : '#fecdd3';
                                        ctx.fillText(lbl, cx, labelY);
                                    }
                                }
                            }
                            ctx.restore();
                        });
                    }
                })
            }];
        }
    }

    function drawConcept1SplitIntent(ctx, b, cx, wPx, topY, botY, bodyTop, bodyBot, bodyH, hR, vR, scale) {
        const halfW = Math.max(2 * hR, wPx / 2);
        ctx.strokeStyle = '#64748b';
        ctx.lineWidth = Math.max(1, 1.4 * scale);
        if (bodyTop > topY) {
            ctx.beginPath(); ctx.moveTo(cx, topY); ctx.lineTo(cx, bodyTop); ctx.stroke();
            drawWickCap(ctx, cx, topY, wPx, b.topWickCause, true, hR, vR, scale);
        }
        if (botY > bodyBot) {
            ctx.beginPath(); ctx.moveTo(cx, bodyBot); ctx.lineTo(cx, botY); ctx.stroke();
            drawWickCap(ctx, cx, botY, wPx, b.botWickCause, false, hR, vR, scale);
        }
        ctx.fillStyle = b.isPriceUp ? '#10b981' : '#ef4444';
        ctx.fillRect(cx - halfW, bodyTop, halfW, bodyH);
        ctx.fillStyle = b.netDelta > 0 ? '#22c55e' : (b.netDelta < 0 ? '#f43f5e' : '#64748b');
        ctx.fillRect(cx, bodyTop, halfW, bodyH);
        ctx.strokeStyle = '#0b0e14';
        ctx.lineWidth = Math.max(1, scale);
        ctx.beginPath(); ctx.moveTo(cx, bodyTop); ctx.lineTo(cx, bodyBot); ctx.stroke();

        if (b.situation.includes('ABSORPTION') || b.tier !== 'STANDARD') {
            ctx.strokeStyle = b.situation.includes('FAILED') ? '#f59e0b' : (b.tier === 'DIAMOND' ? '#22d3ee' : (b.tier === 'GOLD' ? '#fbbf24' : '#e2e8f0'));
            ctx.lineWidth = 1.5 * scale;
            if (b.situation.includes('FAILED')) ctx.setLineDash([2 * scale, 2 * scale]);
            ctx.strokeRect(cx - halfW, bodyTop, halfW * 2, bodyH);
            ctx.setLineDash([]);
        }
    }

    function drawWickCap(ctx, cx, yTip, wPx, cause, isTop, hR, vR, scale) {
        const capW = Math.max(4 * hR, wPx * 0.75);
        if (cause === 'ASK_BLOCK' || cause === 'BID_BLOCK') {
            ctx.fillStyle = isTop ? '#fb7185' : '#34d399';
            const barH = 2.5 * vR;
            ctx.fillRect(cx - capW / 2, isTop ? yTip : yTip - barH, capW, barH);
        } else if (cause === 'CALL_OI_WALL' || cause === 'PUT_OI_WALL') {
            ctx.strokeStyle = '#c084fc';
            ctx.lineWidth = 1.6 * scale;
            ctx.setLineDash([2 * scale, 1.5 * scale]);
            ctx.beginPath(); ctx.moveTo(cx - capW / 2, yTip); ctx.lineTo(cx + capW / 2, yTip); ctx.stroke();
            ctx.setLineDash([]);
        }
    }

    function drawConcept2SituationGlyph(ctx, b, cx, wPx, topY, botY, spanH, bodyTop, bodyBot, bodyH, hR, vR, scale) {
        const sit = b.situation;
        const halfW = Math.max(3 * hR, wPx * 0.48);
        ctx.strokeStyle = 'rgba(148, 163, 184, 0.45)';
        ctx.lineWidth = 1.2 * scale;
        ctx.beginPath(); ctx.moveTo(cx, topY); ctx.lineTo(cx, botY); ctx.stroke();

        if (sit === 'BULL_ABSORPTION' || sit === 'BEAR_ABSORPTION') {
            const isBull = sit === 'BULL_ABSORPTION';
            ctx.fillStyle = isBull ? 'rgba(16, 185, 129, 0.85)' : 'rgba(239, 68, 68, 0.85)';
            ctx.strokeStyle = isBull ? '#6ee7b7' : '#fda4af';
            ctx.lineWidth = 1.5 * scale;
            ctx.beginPath();
            if (isBull) {
                ctx.moveTo(cx - halfW, bodyTop); ctx.lineTo(cx + halfW, bodyTop);
                ctx.lineTo(cx + halfW, botY - Math.min(4 * vR, spanH * 0.2));
                ctx.quadraticCurveTo(cx, botY + 1, cx - halfW, botY - Math.min(4 * vR, spanH * 0.2));
            } else {
                ctx.moveTo(cx - halfW, bodyBot); ctx.lineTo(cx + halfW, bodyBot);
                ctx.lineTo(cx + halfW, topY + Math.min(4 * vR, spanH * 0.2));
                ctx.quadraticCurveTo(cx, topY - 1, cx - halfW, topY + Math.min(4 * vR, spanH * 0.2));
            }
            ctx.closePath(); ctx.fill(); ctx.stroke();
        } else if (sit === 'FAILED_BULL_ABSORPTION' || sit === 'FAILED_BEAR_ABSORPTION') {
            const isBearFlip = sit === 'FAILED_BULL_ABSORPTION';
            ctx.fillStyle = isBearFlip ? 'rgba(244, 63, 94, 0.35)' : 'rgba(34, 197, 94, 0.35)';
            ctx.strokeStyle = '#f59e0b';
            ctx.lineWidth = 1.5 * scale;
            ctx.setLineDash([2.5 * scale, 2 * scale]);
            ctx.fillRect(cx - halfW, bodyTop, halfW * 2, bodyH);
            ctx.strokeRect(cx - halfW, bodyTop, halfW * 2, bodyH);
            ctx.setLineDash([]);
            ctx.strokeStyle = '#fbbf24';
            ctx.beginPath(); ctx.moveTo(cx - halfW, bodyTop); ctx.lineTo(cx + halfW, bodyBot); ctx.stroke();
        } else if (sit === 'BULL_VOLUME_COILING' || sit === 'BEAR_VOLUME_COILING') {
            ctx.strokeStyle = sit === 'BULL_VOLUME_COILING' ? '#22d3ee' : '#fb923c';
            ctx.lineWidth = Math.max(1.5, 2 * scale);
            for (let k = 0; k < 4; k++) {
                const yBand = topY + (spanH * (k + 0.5)) / 4;
                ctx.beginPath(); ctx.moveTo(cx - halfW, yBand); ctx.lineTo(cx + halfW, yBand); ctx.stroke();
            }
        } else if (sit === 'BULL_FAIL' || sit === 'BEAR_FAIL') {
            const isBullFail = sit === 'BULL_FAIL';
            ctx.fillStyle = isBullFail ? 'rgba(244, 63, 94, 0.8)' : 'rgba(16, 185, 129, 0.8)';
            ctx.beginPath();
            if (isBullFail) { ctx.moveTo(cx, topY); ctx.lineTo(cx + halfW, bodyBot); ctx.lineTo(cx - halfW, bodyBot); }
            else { ctx.moveTo(cx, botY); ctx.lineTo(cx + halfW, bodyTop); ctx.lineTo(cx - halfW, bodyTop); }
            ctx.closePath(); ctx.fill();
        } else {
            const spearW = halfW * (b.volRank && b.volRank <= 3 ? 1.1 : 0.78);
            ctx.fillStyle = b.isPriceUp ? '#10b981' : '#ef4444';
            ctx.beginPath();
            if (b.isPriceUp) { ctx.moveTo(cx, bodyTop); ctx.lineTo(cx + spearW, bodyBot); ctx.lineTo(cx - spearW, bodyBot); }
            else { ctx.moveTo(cx, bodyBot); ctx.lineTo(cx + spearW, bodyTop); ctx.lineTo(cx - spearW, bodyTop); }
            ctx.closePath(); ctx.fill();
        }
    }

    function drawConcept3OrderFlowProfile(ctx, b, cx, wPx, topY, botY, spanH, bodyTop, bodyBot, hR, vR, scale, series) {
        const maxW = Math.max(4 * hR, wPx * 0.52);
        const minW = Math.max(1.5 * hR, wPx * 0.14);
        let topW = minW, midW = maxW * 0.65, botW = minW;
        if (b.situation.includes('BULL_ABSORPTION') || b.situation === 'BEAR_FAIL') { botW = maxW; midW = maxW * 0.75; }
        else if (b.situation.includes('BEAR_ABSORPTION') || b.situation === 'BULL_FAIL') { topW = maxW; midW = maxW * 0.75; }
        else if (b.situation.includes('COILING')) { topW = minW * 1.2; midW = maxW; botW = minW * 1.2; }
        else if (b.isPriceUp) { topW = maxW * 0.85; botW = minW * 1.4; }
        else { topW = minW * 1.4; botW = maxW * 0.85; }

        const midY = (topY + botY) / 2;
        ctx.fillStyle = b.netDelta >= 0 ? 'rgba(16, 185, 129, 0.55)' : 'rgba(239, 68, 68, 0.55)';
        ctx.strokeStyle = b.netDelta >= 0 ? '#34d399' : '#fb7185';
        ctx.lineWidth = 1.2 * scale;
        ctx.beginPath();
        ctx.moveTo(cx - topW, topY);
        ctx.quadraticCurveTo(cx - midW, midY, cx - botW, botY);
        ctx.lineTo(cx + botW, botY);
        ctx.quadraticCurveTo(cx + midW, midY, cx + topW, topY);
        ctx.closePath(); ctx.fill(); ctx.stroke();

        const blockPrice = b.netDelta >= 0 ? b.bidBlockPrice : b.askBlockPrice;
        if (blockPrice > 0 && blockPrice >= b.low && blockPrice <= b.high) {
            const yBlk = series.priceToCoordinate(blockPrice);
            if (yBlk !== null) {
                ctx.fillStyle = '#fbbf24';
                ctx.beginPath();
                ctx.arc(cx, clamp(yBlk * vR, topY, botY), 2.5 * scale, 0, Math.PI * 2);
                ctx.fill();
            }
        }
    }

    function drawConcept4ThreeZone(ctx, b, cx, wPx, topY, botY, spanH, bodyTop, bodyBot, bodyH, hR, vR, scale) {
        const volMult = b.volRank === 1 ? 1.05 : (b.volRank && b.volRank <= 3 ? 0.92 : (b.isHighVol ? 0.82 : 0.58));
        const frameW = Math.max(4 * hR, wPx * volMult);
        const coreW = Math.max(2.5 * hR, frameW * 0.66);

        ctx.strokeStyle = b.oiBias === 'BULL' ? 'rgba(16, 185, 129, 0.7)' : (b.oiBias === 'BEAR' ? 'rgba(244, 63, 94, 0.7)' : 'rgba(148, 163, 184, 0.45)');
        ctx.fillStyle = b.oiBias === 'BULL' ? 'rgba(16, 185, 129, 0.08)' : (b.oiBias === 'BEAR' ? 'rgba(244, 63, 94, 0.08)' : 'rgba(148, 163, 184, 0.04)');
        ctx.lineWidth = 1.2 * scale;
        ctx.fillRect(cx - frameW / 2, topY, frameW, spanH);
        ctx.strokeRect(cx - frameW / 2, topY, frameW, spanH);

        ctx.fillStyle = b.netDelta >= 0 ? '#10b981' : '#ef4444';
        ctx.fillRect(cx - coreW / 2, bodyTop, coreW, bodyH);

        if (b.situation.includes('FAILED')) {
            ctx.strokeStyle = '#fbbf24';
            ctx.lineWidth = 1.4 * scale;
            ctx.beginPath();
            ctx.moveTo(cx - coreW / 2, bodyTop); ctx.lineTo(cx + coreW / 2, bodyBot);
            ctx.moveTo(cx + coreW / 2, bodyTop); ctx.lineTo(cx - coreW / 2, bodyBot);
            ctx.stroke();
        } else if (b.situation.includes('ABSORPTION')) {
            ctx.strokeStyle = '#f8fafc';
            ctx.lineWidth = 1.2 * scale;
            ctx.beginPath();
            ctx.moveTo(cx - coreW / 2, (bodyTop + bodyBot) / 2); ctx.lineTo(cx + coreW / 2, (bodyTop + bodyBot) / 2);
            ctx.stroke();
        }
    }

    function drawConcept5Heatmap(ctx, b, cx, wPx, topY, botY, spanH, bodyTop, bodyBot, bodyH, hR, vR, scale) {
        const isDeltaTop = (b.posDeltaRank && b.posDeltaRank <= topNSetting) || (b.negDeltaRank && b.negDeltaRank <= topNSetting);
        const isImportant = (b.tier !== 'STANDARD') || isDeltaTop || b.situation.includes('ABSORPTION') || b.situation.includes('COILING');
        if (!isImportant) {
            ctx.strokeStyle = 'rgba(100, 116, 139, 0.45)';
            ctx.lineWidth = 1.2 * scale;
            ctx.beginPath(); ctx.moveTo(cx, topY); ctx.lineTo(cx, botY); ctx.stroke();
            ctx.fillStyle = b.isPriceUp ? 'rgba(16, 185, 129, 0.35)' : 'rgba(239, 68, 68, 0.35)';
            const slimW = Math.max(2 * hR, wPx * 0.32);
            ctx.fillRect(cx - slimW / 2, bodyTop, slimW, bodyH);
            return;
        }
        ctx.strokeStyle = '#94a3b8';
        ctx.lineWidth = 1.4 * scale;
        ctx.beginPath(); ctx.moveTo(cx, topY); ctx.lineTo(cx, botY); ctx.stroke();
        ctx.fillStyle = b.isPriceUp ? '#10b981' : '#ef4444';
        ctx.fillRect(cx - wPx / 2, bodyTop, wPx, bodyH);
        ctx.strokeStyle = b.tier === 'DIAMOND' ? '#22d3ee' : (b.tier === 'GOLD' ? '#fbbf24' : (b.tier === 'SILVER' ? '#e2e8f0' : '#38bdf8'));
        ctx.lineWidth = 1.8 * scale;
        ctx.strokeRect(cx - wPx / 2, bodyTop, wPx, bodyH);
    }

    function initChart() {
        const container = document.getElementById('ff-chart-container');
        chart = LightweightCharts.createChart(container, {
            layout: {
                background: { type: 'solid', color: '#0b0e14' },
                textColor: '#94a3b8',
                fontSize: 11,
            },
            grid: {
                vertLines: { visible: false },
                horzLines: { visible: false },
            },
            crosshair: { mode: LightweightCharts.CrosshairMode.Normal },
            rightPriceScale: { borderColor: '#1e293b', scaleMargins: { top: 0.14, bottom: 0.16 } },
            timeScale: { borderColor: '#1e293b', timeVisible: true, secondsVisible: false },
            width: container.clientWidth,
            height: container.clientHeight,
        });

        baseSeries = chart.addCandlestickSeries({
            upColor: 'rgba(0,0,0,0)', downColor: 'rgba(0,0,0,0)',
            borderUpColor: 'rgba(0,0,0,0)', borderDownColor: 'rgba(0,0,0,0)',
            wickUpColor: 'rgba(0,0,0,0)', wickDownColor: 'rgba(0,0,0,0)',
        });

        glyphPrimitive = new FutureFlowGlyphPrimitive();
        baseSeries.attachPrimitive(glyphPrimitive);

        // 1. Intraday Session-Resetting VWAP (Fuchsia Solid - resets at 09:15 today)
        prevVwapSeries = chart.addLineSeries({
            color: 'rgba(217, 70, 239, 0.45)',
            lineWidth: 1.5,
            priceLineVisible: false,
            lastValueVisible: false,
            crosshairMarkerVisible: false,
            title: 'Prev VWAP',
        });
        currVwapSeries = chart.addLineSeries({
            color: '#d946ef',
            lineWidth: 2.5,
            priceLineVisible: true,
            lastValueVisible: true,
            crosshairMarkerVisible: true,
            title: 'VWAP',
        });
        // 2. Continuous 2-Day VWAP (Cyan Dashed - continues from Yesterday through Today without resetting)
        contVwapSeries = chart.addLineSeries({
            color: '#06b6d4',
            lineWidth: 2,
            lineStyle: 2,
            priceLineVisible: true,
            lastValueVisible: true,
            crosshairMarkerVisible: true,
            title: 'VWAP-2D',
        });

        new ResizeObserver(() => {
            if (chart && container) {
                chart.applyOptions({ width: container.clientWidth, height: container.clientHeight });
            }
        }).observe(container);

        chart.subscribeCrosshairMove(param => {
            if (!param || !param.time) return;
            const bar = enrichedBars.find(b => b.time === param.time);
            if (!bar) return;
            updateHoverStrip(bar);
            if (lockedBarTime === null) {
                updateInspector(bar);
            }
        });

        chart.subscribeClick(param => {
            if (!param || !param.time) return;
            const bar = enrichedBars.find(b => b.time === param.time);
            if (!bar) return;
            if (lockedBarTime === bar.time) {
                unlockSelectedCandle();
            } else {
                lockedBarTime = bar.time;
                document.getElementById('ins-unlock-btn')?.classList.remove('hidden');
                updateInspector(bar);
                glyphPrimitive.setBars(enrichedBars);
            }
        });
    }

    // Extract top strikes & buildup types for a given 5m column from trending-oi matrix
    function extractTopStrikesAtTime(toiMatrix, tStr) {
        if (!toiMatrix || !Array.isArray(toiMatrix.rows) || !Array.isArray(toiMatrix.columns)) return [];
        const targetCol = toiMatrix.columns.includes(tStr)
            ? tStr
            : toiMatrix.columns.slice().reverse().find(c => c <= tStr);
        if (!targetCol) return [];

        const items = [];
        for (const r of toiMatrix.rows) {
            const cell = r.cells ? r.cells[targetCol] : null;
            if (!cell || !cell.diff_oi) continue;
            const diffOi = Number(cell.diff_oi || 0);
            if (diffOi === 0) continue;
            const diffLtp = Number(cell.diff_ltp || 0);
            items.push({
                strike: r.strike_price,
                option_type: r.option_type,
                label: cell.strike || `${r.strike_price} ${r.option_type}`,
                buildup_type: cell.type || '',
                buildup_name: cell.name || '',
                diff_oi: diffOi,
                abs_diff_oi: Math.abs(diffOi),
                diff_oi_lakh: cell.diff_oi_lakh || `${diffOi >= 0 ? '+' : ''}${(diffOi / 100000).toFixed(1)}L`,
                diff_ltp: `${diffLtp >= 0 ? '+' : ''}${diffLtp.toFixed(1)}`
            });
        }
        items.sort((a, b) => b.abs_diff_oi - a.abs_diff_oi);
        return items.slice(0, 4);
    }

    function enrichCandles(rawCandles, of5mData, intelData, breadthData, toiData, decisionLogs, topVolData, futRes = null) {
        const buckets = of5mData?.buckets || [];
        const breadthByTime = breadthData?.breadth_by_time || {};
        const stkBreadthByTime = futRes?.breadth_by_time || {};
        const toiMatrix = toiData?.matrix || null;

        // Combine ASK and BID top traded volume prints for chronological Top-10 calculation
        const allTopVolPrints = [];
        if (topVolData) {
            const asks = Array.isArray(topVolData.ask) ? topVolData.ask : (Array.isArray(topVolData.top_ask) ? topVolData.top_ask : []);
            const bids = Array.isArray(topVolData.bid) ? topVolData.bid : (Array.isArray(topVolData.top_bid) ? topVolData.top_bid : []);
            for (const p of [...asks, ...bids]) {
                if (p && p.time && p.price && p.qty) {
                    allTopVolPrints.push({
                        time: String(p.time).slice(0, 8),
                        hhmm: String(p.time).slice(0, 5),
                        price: Number(p.price),
                        qty: Number(p.qty),
                        side: String(p.side || '').toUpperCase()
                    });
                }
            }
        }

        // Map Monitor v2 Decision Logs by candle_time
        const decByTime = {};
        if (Array.isArray(decisionLogs)) {
            for (const d of decisionLogs) {
                const kt = String(d.candle_time || '').slice(0, 5);
                if (kt) decByTime[kt] = d;
            }
        }

        const totals = buckets.map(bk => Number(bk.total_qty || (Number(bk.buy_qty || 0) + Number(bk.sell_qty || 0)))).filter(v => v > 0);
        const sortedTotals = [...totals].sort((a, b) => b - a);
        const medianVol = sortedTotals.length ? sortedTotals[Math.floor(sortedTotals.length / 2)] : 0;

        const clips = buckets.map(bk => Number(bk.avg_clip_qty || 0)).filter(v => v > 0).sort((a, b) => a - b);
        const medianClip = clips.length ? clips[Math.floor(clips.length / 2)] : 0;

        const ranges = rawCandles.map(c => Math.abs(Number(c.high) - Number(c.low))).filter(v => v > 0).sort((a, b) => a - b);
        const medianRange = ranges.length ? ranges[Math.floor(ranges.length / 2)] : 20;

        const bars = rawCandles.map((c, barIdx) => {
            const open = Number(c.open), high = Number(c.high), low = Number(c.low), close = Number(c.close);
            const tStr = formatIstHHMM(c);
            const nextBarTStr = rawCandles[barIdx + 1] ? formatIstHHMM(rawCandles[barIdx + 1]) : '15:35';
            const isPriceUp = close >= open;
            const span = Math.max(0.05, high - low);
            const bodySize = Math.abs(close - open);
            const upperWick = high - Math.max(open, close);
            const lowerWick = Math.min(open, close) - low;

            const bk = buckets.find(x => (x.time_bucket || x.time) === tStr) || null;
            const buyQty = bk ? Number(bk.buy_qty || 0) : 0;
            const sellQty = bk ? Number(bk.sell_qty || 0) : 0;
            const buyTrades = bk ? Number(bk.buy_trades || 0) : 0;
            const sellTrades = bk ? Number(bk.sell_trades || 0) : 0;
            const avgClipQty = bk ? Number(bk.avg_clip_qty || 0) : 0;
            const icebergBuy = bk ? Number(bk.iceberg_buy || 0) : 0;
            const icebergSell = bk ? Number(bk.iceberg_sell || 0) : 0;
            const spoofCount = bk ? Number(bk.spoof_count || 0) : 0;
            const slicingCount = bk ? Number(bk.slicing_count || 0) : 0;
            const isStealthSlicing = bk ? !!bk.is_stealth_slicing : false;
            const totalQty = bk ? Number(bk.total_qty || (buyQty + sellQty)) : Number(c.volume || 0);
            const netDelta = bk ? Number(bk.net_delta || (buyQty - sellQty)) : 0;
            const runningCvd = bk ? Number(bk.cvd ?? bk.running_cvd ?? 0) : 0;
            const dynamics = bk?.dynamics || 'NORMAL';
            const ratio = buyQty >= sellQty
                ? (sellQty > 0 ? buyQty / sellQty : (buyQty > 0 ? 9.9 : 1.0))
                : (buyQty > 0 ? sellQty / buyQty : (sellQty > 0 ? 9.9 : 1.0));

            let volRank = null;
            if (totalQty > 0 && sortedTotals.length > 0) {
                const idx = sortedTotals.indexOf(totalQty);
                if (idx >= 0 && idx < 3) volRank = idx + 1;
            }
            const isHighVol = medianVol > 0 && totalQty >= medianVol * 1.25;
            const askBlockQty = Number(bk?.ask_block_qty ?? intelData?.ask_block_qty ?? 0);
            const askBlockPrice = Number(bk?.ask_block_price ?? intelData?.ask_block_price ?? 0);
            const bidBlockQty = Number(bk?.bid_block_qty ?? intelData?.bid_block_qty ?? 0);
            const bidBlockPrice = Number(bk?.bid_block_price ?? intelData?.bid_block_price ?? 0);

            // Chronological Top-10 Accumulation Volume Zones up to end of this 5m bar
            const printsSoFar = allTopVolPrints
                .filter(p => p.hhmm < nextBarTStr)
                .sort((a, x) => x.qty - a.qty)
                .slice(0, 10)
                .map((p, idx) => ({ ...p, rank: idx + 1 }));
            const topVolZones = printsSoFar.filter(p => p.hhmm >= tStr && p.hhmm < nextBarTStr);

            // Option Chain / Breadth + Strike Buildups + Nifty 50 Stock Breadth
            const opt = breadthByTime[tStr] || null;
            const optUpWt = opt?.up_weight !== undefined ? Number(opt.up_weight) : null;
            const optDownWt = opt?.down_weight !== undefined ? Number(opt.down_weight) : null;
            const optVerdict = opt?.verdict || null;
            const stk = stkBreadthByTime[tStr] || null;
            const rawStkUp = stk ? (stk.green_weight ?? stk.up_weight) : null;
            const rawStkDn = stk ? (stk.red_weight ?? stk.down_weight) : null;
            const stkUpWt = (rawStkUp !== null && rawStkUp !== undefined && Number.isFinite(Number(rawStkUp))) ? Number(rawStkUp) : null;
            const stkDownWt = (rawStkDn !== null && rawStkDn !== undefined && Number.isFinite(Number(rawStkDn))) ? Number(rawStkDn) : null;
            const pcr = opt?.greeks?.pcr ?? opt?.pcr ?? null;
            const diffPct = Number(opt?.diff_pct ?? opt?.oi_diff_pct ?? decByTime[tStr]?.oi_diff_pct ?? 0);
            const oiBias = diffPct > 10 ? 'BULL' : (diffPct < -10 ? 'BEAR' : 'NEUTRAL');
            const atmStrike = Math.round(close / 50) * 50;
            const topStrikes = extractTopStrikesAtTime(toiMatrix, tStr);

            let situation = isPriceUp ? 'CLEAN_BULL' : 'CLEAN_BEAR';
            if (dynamics === 'FAILED_BULL_ABSORPTION') situation = 'FAILED_BULL_ABSORPTION';
            else if (dynamics === 'FAILED_BEAR_ABSORPTION') situation = 'FAILED_BEAR_ABSORPTION';
            else if (dynamics === 'BULL_ABSORPTION' || (netDelta <= -15000 && close > open)) situation = 'BULL_ABSORPTION';
            else if (dynamics === 'BEAR_ABSORPTION' || (netDelta >= 15000 && close < open)) situation = 'BEAR_ABSORPTION';
            else if (span <= medianRange * 0.85 && isHighVol) {
                situation = netDelta >= 0 ? 'BULL_VOLUME_COILING' : 'BEAR_VOLUME_COILING';
            } else if (upperWick >= span * 0.45 && (!isPriceUp || netDelta < 0)) {
                situation = 'BULL_FAIL';
            } else if (lowerWick >= span * 0.45 && (isPriceUp || netDelta > 0)) {
                situation = 'BEAR_FAIL';
            }

            let topWickCause = 'THIN_DRIFT';
            if (upperWick >= span * 0.22) {
                if (askBlockPrice > 0 && Math.abs(askBlockPrice - high) <= span * 0.45) topWickCause = 'ASK_BLOCK';
                else if (oiBias === 'BEAR') topWickCause = 'CALL_OI_WALL';
                else if (netDelta < 0) topWickCause = 'SUPPLY_REJECTION';
            }
            let botWickCause = 'THIN_DRIFT';
            if (lowerWick >= span * 0.22) {
                if (bidBlockPrice > 0 && Math.abs(bidBlockPrice - low) <= span * 0.45) botWickCause = 'BID_BLOCK';
                else if (oiBias === 'BULL') botWickCause = 'PUT_OI_WALL';
                else if (netDelta > 0) botWickCause = 'DEMAND_SUPPORT';
            }

            // Medals STRICTLY from Monitor v2 Decision Logs / Option & Strike Strength (never from 30D absorption alone)
            const dec = decByTime[tStr] || null;
            let tier = 'STANDARD';
            let confluenceScore = dec ? Number(dec.total_score || 0) : 0;

            if (dec && dec.action && dec.action !== 'NONE' && dec.action !== 'WAIT') {
                const rawTier = String(dec.tier || '').toUpperCase();
                if (rawTier.includes('ELITE') || rawTier === 'DIAMOND') tier = 'DIAMOND';
                else if (rawTier.includes('HIGH') || rawTier === 'GOLD') tier = 'GOLD';
                else if (rawTier === 'SILVER' || Number(dec.options_score || 0) >= 20) tier = 'SILVER';
            } else if (optUpWt !== null && optDownWt !== null) {
                // Fallback strictly based on Options + Strike OI dominance (only extreme Option spikes)
                const domOptWt = Math.max(optUpWt, optDownWt);
                const optBull = optUpWt > optDownWt;
                const oiMatch = (optBull && diffPct >= 30) || (!optBull && diffPct <= -30);
                if (domOptWt >= 78 && oiMatch && tStr < '12:00') tier = 'DIAMOND';
                else if (domOptWt >= 72 && oiMatch) tier = 'GOLD';
                else if (domOptWt >= 70 && Math.abs(diffPct) >= 20) tier = 'SILVER';
            }

            const bodyStory = (isPriceUp && netDelta < 0) ? 'Price Up vs Sell Delta (Bull Abs)'
                : (!isPriceUp && netDelta > 0) ? 'Price Down vs Buy Delta (Bear Abs)'
                : isPriceUp ? 'Aligned Bullish Flow' : 'Aligned Bearish Flow';

            // Dynamic Activity Width Multiplier (Sharper contrast: 0.48 quiet vs 1.38 high-activity)
            let activityWidthMult = 0.48;
            if (topVolZones.length > 0) activityWidthMult += 0.42;
            if (icebergBuy > 0 || icebergSell > 0 || isStealthSlicing) activityWidthMult += 0.30;
            if (isHighVol || (volRank && volRank <= 3)) activityWidthMult += 0.24;
            if ((medianClip > 0 && avgClipQty >= medianClip * 1.35) || situation.includes('ABSORPTION')) activityWidthMult += 0.18;
            activityWidthMult = Number(clamp(activityWidthMult, 0.46, 1.38).toFixed(2));

            return {
                time: Number(c.time || c.timestamp), timeStr: tStr,
                open, high, low, close, isPriceUp, span, bodySize, upperWick, lowerWick,
                buyQty, sellQty, buyTrades, sellTrades, avgClipQty, totalQty, netDelta, runningCvd, ratio,
                volRank, posDeltaRank: null, negDeltaRank: null, isHighVol,
                askBlockQty, askBlockPrice, bidBlockQty, bidBlockPrice,
                icebergBuy, icebergSell, spoofCount, slicingCount, isStealthSlicing, activityWidthMult,
                pcr, diffPct, oiBias, atmStrike,
                optUpWt, optDownWt, optVerdict, stkUpWt, stkDownWt, topStrikes, topVolZones,
                situation, topWickCause, botWickCause, bodyStory, tier: 'STANDARD', confluenceScore, sweepTag: null
            };
        });

        computeRunningDeltaRanks(bars);
        applyStrictSessionTiers(bars, decByTime);
        recomputeActivityWidths(bars);
        return bars;
    }

    function recomputeActivityWidths(bars) {
        const clips = bars.map(b => Number(b.avgClipQty || 0)).filter(v => v > 0).sort((a, b) => a - b);
        const medianClip = clips.length ? clips[Math.floor(clips.length / 2)] : 0;
        for (const b of bars) {
            let mult = 0.44;
            if (b.topVolZones && b.topVolZones.length > 0) mult += 0.45;
            if (b.icebergBuy > 0 || b.icebergSell > 0 || b.isStealthSlicing) mult += 0.34;
            if (b.isHighVol || (b.volRank && b.volRank <= 3)) mult += 0.28;
            if ((b.posDeltaRank && b.posDeltaRank <= 3) || (b.negDeltaRank && b.negDeltaRank <= 3)) mult += 0.22;
            if ((medianClip > 0 && b.avgClipQty >= medianClip * 1.35) || (b.situation && b.situation.includes('ABSORPTION'))) mult += 0.20;
            if (b.tier && b.tier !== 'STANDARD') mult += 0.16;
            b.activityWidthMult = Number(clamp(mult, 0.42, 1.45).toFixed(2));
        }
    }

    function mapDbRowsToBars(rows) {
        const bars = rows.map(r => ({
            time: Number(r.candle_ts), timeStr: r.candle_time,
            open: Number(r.open), high: Number(r.high), low: Number(r.low), close: Number(r.close),
            isPriceUp: !!r.is_price_up, span: Number(r.price_span), bodySize: Number(r.body_size),
            upperWick: Number(r.upper_wick), lowerWick: Number(r.lower_wick),
            buyQty: Number(r.buy_qty), sellQty: Number(r.sell_qty),
            buyTrades: Number(r.buy_trades || 0), sellTrades: Number(r.sell_trades || 0), avgClipQty: Number(r.avg_clip_qty || 0),
            totalQty: Number(r.total_qty),
            netDelta: Number(r.net_delta), runningCvd: Number(r.running_cvd), ratio: Number(r.buy_sell_ratio),
            volRank: r.vol_rank, posDeltaRank: r.pos_delta_rank, negDeltaRank: r.neg_delta_rank, isHighVol: !!r.is_high_vol,
            askBlockQty: Number(r.ask_block_qty), askBlockPrice: Number(r.ask_block_price),
            bidBlockQty: Number(r.bid_block_qty), bidBlockPrice: Number(r.bid_block_price),
            icebergBuy: Number(r.iceberg_buy || 0), icebergSell: Number(r.iceberg_sell || 0),
            spoofCount: Number(r.spoof_count || 0), slicingCount: Number(r.slicing_count || 0),
            isStealthSlicing: !!r.is_stealth_slicing,
            activityWidthMult: Number(r.activity_width_mult || 1.0),
            atmStrike: r.atm_strike, pcr: r.pcr !== null ? Number(r.pcr) : null,
            diffPct: r.oi_diff_pct !== null ? Number(r.oi_diff_pct) : 0, oiBias: r.oi_bias || 'NEUTRAL',
            optUpWt: r.opt_up_wt !== null ? Number(r.opt_up_wt) : null,
            optDownWt: r.opt_down_wt !== null ? Number(r.opt_down_wt) : null,
            optVerdict: r.opt_verdict || null,
            stkUpWt: r.stk_up_wt !== null && r.stk_up_wt !== undefined ? Number(r.stk_up_wt) : null,
            stkDownWt: r.stk_down_wt !== null && r.stk_down_wt !== undefined ? Number(r.stk_down_wt) : null,
            topStrikes: Array.isArray(r.top_strikes_json) ? r.top_strikes_json : [],
            topVolZones: Array.isArray(r.top_vol_zones_json) ? r.top_vol_zones_json : [],
            situation: r.situation, topWickCause: r.top_wick_cause, botWickCause: r.bot_wick_cause,
            bodyStory: r.body_story || '--', tier: r.tier || 'STANDARD', confluenceScore: Number(r.confluence_score || 0),
        }));
        computeRunningDeltaRanks(bars);
        applyStrictSessionTiers(bars);
        recomputeActivityWidths(bars);
        return bars;
    }

    async function persistBarsToDb(bars, targetDate = selectedDate) {
        if (!bars.length) return;
        try {
            const res = await fetch('/api/future-flow-chart/persist', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF_TOKEN, 'Accept': 'application/json' },
                body: JSON.stringify({ trade_date: targetDate, expiry: selectedExpiry, candles: bars })
            }).then(r => r.json());
            if (res?.success && targetDate === selectedDate) {
                const badge = document.getElementById('ff-db-badge');
                badge.textContent = `DB Saved (${res.saved})`;
                badge.classList.remove('hidden');
            }
        } catch (e) {
            console.warn('Persist future flow candles failed:', e);
        }
    }

    function updateHoverStrip(b) {
        document.getElementById('ff-hover-ohlc').innerHTML = `
            <span class="text-sky-300 font-bold">${b.timeStr}</span>
            <span>O:<b>${b.open.toFixed(1)}</b></span>
            <span class="text-emerald-300">H:<b>${b.high.toFixed(1)}</b></span>
            <span class="text-rose-300">L:<b>${b.low.toFixed(1)}</b></span>
            <span class="text-white">C:<b>${b.close.toFixed(1)}</b></span>
            <span class="text-amber-300">Δ:${b.netDelta >= 0 ? '+' : '-'}${fmtQty(b.netDelta)}</span>
        `;
    }

    function buildupBadgeClass(bType) {
        if (bType === 'LB') return 'bg-emerald-950 text-emerald-300 border-emerald-500/50';
        if (bType === 'SB') return 'bg-rose-950 text-rose-300 border-rose-500/50';
        if (bType === 'SC') return 'bg-blue-950 text-blue-300 border-blue-500/50';
        if (bType === 'LU') return 'bg-amber-950 text-amber-300 border-amber-500/50';
        return 'bg-slate-800 text-slate-300 border-slate-700';
    }

    function computeActiveTradeSetup(bars, preferredTime = null) {
        activeTradeSetup = null;
        if (!Array.isArray(bars) || bars.length === 0) return null;

        let targetIdx = -1;
        let targetConf = null;
        if (preferredTime !== null) {
            const idx = bars.findIndex(x => x.time === preferredTime);
            if (idx >= 0) {
                const c = computeCandleConfluence(bars[idx]);
                if (doesScoreMatchAlarmFilter(c.pctScore)) {
                    targetIdx = idx;
                    targetConf = c;
                }
            }
        }
        if (targetIdx < 0) {
            for (let i = bars.length - 1; i >= 0; i--) {
                const c = computeCandleConfluence(bars[i]);
                if (doesScoreMatchAlarmFilter(c.pctScore)) {
                    targetIdx = i;
                    targetConf = c;
                    break;
                }
            }
        }
        if (targetIdx < 0 || !targetConf) return null;

        const sig = bars[targetIdx];
        const entry = Number(sig.close);
        const tp = targetConf.optBull ? (entry + TRADE_PTS) : (entry - TRADE_PTS);
        const sl = targetConf.optBull ? (entry - TRADE_PTS) : (entry + TRADE_PTS);
        let status = 'OPEN';
        let exitTime = null;
        for (let j = targetIdx + 1; j < bars.length; j++) {
            const nb = bars[j];
            if (targetConf.optBull) {
                if (nb.low <= sl) { status = 'SL HIT'; exitTime = nb.timeStr; break; }
                if (nb.high >= tp) { status = 'TP HIT'; exitTime = nb.timeStr; break; }
            } else {
                if (nb.high >= sl) { status = 'SL HIT'; exitTime = nb.timeStr; break; }
                if (nb.low <= tp) { status = 'TP HIT'; exitTime = nb.timeStr; break; }
            }
        }
        activeTradeSetup = {
            time: sig.time,
            timeStr: sig.timeStr,
            dir: targetConf.optBull ? 'BULL' : 'BEAR',
            entry,
            tp,
            sl,
            tierIcon: targetConf.tierMeta.icon,
            tierLabel: targetConf.tierMeta.label,
            pctScore: targetConf.pctScore,
            status,
            exitTime,
        };
        return activeTradeSetup;
    }

    function updateInspector(b) {
        computeActiveTradeSetup(currDayBars, lockedBarTime);
        document.getElementById('ins-time').textContent = b.timeStr;
        document.getElementById('ins-o').textContent = b.open.toFixed(1);
        document.getElementById('ins-h').textContent = b.high.toFixed(1);
        document.getElementById('ins-l').textContent = b.low.toFixed(1);
        document.getElementById('ins-c').textContent = b.close.toFixed(1);

        // Update Big Confidence % in Chart Header & Right Inspector
        const conf = computeCandleConfluence(b);
        const meetsMin = alarmConfig.confEnabled && doesScoreMatchAlarmFilter(conf.pctScore);
        const confPill = document.getElementById('ff-conf-pill');
        if (confPill) {
            const tierTag = conf.pctScore >= 85 ? ` ${conf.tierMeta.icon} ${conf.tierMeta.label}` : '';
            confPill.textContent = `CONF (${b.timeStr}): ${conf.pctScore}%${tierTag}${meetsMin ? ' 🔔' : ''} / Min ${alarmConfig.minPct}%`;
            confPill.className = `px-2.5 py-0.5 rounded border text-xs font-mono font-black cursor-pointer ${
                conf.pctScore >= 100
                    ? 'bg-cyan-950/95 border-amber-400 text-amber-200'
                    : (conf.pctScore >= 90
                        ? 'bg-cyan-950/90 border-cyan-400 text-cyan-200'
                        : (conf.pctScore >= 85
                            ? 'bg-amber-950/90 border-amber-400 text-amber-200'
                            : (meetsMin
                                ? (conf.optBull ? 'bg-emerald-950/90 border-emerald-400 text-emerald-200' : 'bg-rose-950/90 border-rose-400 text-rose-200')
                                : (conf.pctScore >= 65 ? 'bg-amber-950/60 border-amber-500/50 text-amber-200' : 'bg-slate-900 border-slate-700 text-slate-300'))))
            }`;
        }
        const pctEl = document.getElementById('ins-conf-pct');
        const dirEl = document.getElementById('ins-conf-dir');
        const minEl = document.getElementById('ins-conf-min');
        const facEl = document.getElementById('ins-conf-factors');
        if (pctEl) {
            pctEl.textContent = `${conf.pctScore}%`;
            pctEl.className = `font-mono text-2xl font-black ${
                conf.pctScore >= 100 ? 'text-amber-300' : (conf.pctScore >= 90 ? 'text-cyan-300' : (conf.pctScore >= 85 ? 'text-amber-300' : (meetsMin ? (conf.optBull ? 'text-emerald-300' : 'text-rose-300') : 'text-slate-300')))
            }`;
        }
        if (dirEl) {
            dirEl.textContent = `${conf.optBull ? 'BULL' : 'BEAR'}${conf.pctScore >= 85 ? ` • ${conf.tierMeta.icon} ${conf.tierMeta.label}` : ''}${meetsMin ? ' ✓ ALARM' : (!alarmConfig.confEnabled ? ' (ALARM OFF)' : '')}`;
            dirEl.className = `text-[11px] font-black ${conf.optBull ? 'text-emerald-400' : 'text-rose-400'}`;
        }
        if (minEl) minEl.textContent = `${alarmConfig.minPct}%`;
        if (facEl) {
            facEl.innerHTML = conf.factors.map(f => {
                if (!f.enabled) {
                    return `
                        <div class="flex items-center justify-between gap-1 opacity-45">
                            <span class="text-slate-500 font-bold">– ${f.label}</span>
                            <span class="text-slate-500">DISABLED</span>
                        </div>
                    `;
                }
                return `
                    <div class="flex items-center justify-between gap-1">
                        <span class="${f.ok ? 'text-emerald-300' : 'text-slate-500'} font-bold">${f.ok ? '✓' : '✗'} ${f.label} (${f.weight}%)</span>
                        <span class="${f.ok ? 'text-slate-100' : 'text-slate-500'} truncate">${f.val}</span>
                    </div>
                `;
            }).join('');
        }

        const sitBadge = document.getElementById('ins-situation-badge');
        sitBadge.textContent = b.situation.replace(/_/g, ' ');
        sitBadge.className = 'px-1.5 py-0.5 rounded text-[9.5px] font-black border ' + (
            b.situation.includes('FAILED') ? 'bg-amber-950/80 text-amber-300 border-amber-500/50' :
            b.situation.includes('BULL') ? 'bg-emerald-950/80 text-emerald-300 border-emerald-500/50' :
            b.situation.includes('BEAR') ? 'bg-rose-950/80 text-rose-300 border-rose-500/50' :
            'bg-slate-800 text-slate-300 border-slate-700'
        );

        const tierBadge = document.getElementById('ins-tier-badge');
        if (conf.pctScore >= 85) {
            tierBadge.textContent = `${conf.tierMeta.icon} ${conf.tierMeta.label}`;
            tierBadge.className = `px-1.5 py-0.5 rounded text-[9.5px] font-black border ${conf.tierMeta.cls}`;
            tierBadge.classList.remove('hidden');
        } else {
            tierBadge.classList.add('hidden');
        }

        const drBadge = document.getElementById('ins-delta-rank-badge');
        if (b.posDeltaRank && b.posDeltaRank <= topNSetting) {
            drBadge.textContent = `▲#${b.posDeltaRank} +Δ`;
            drBadge.className = 'px-1.5 py-0.5 rounded text-[9.5px] font-black bg-emerald-950/80 text-emerald-300 border border-emerald-500/50';
            drBadge.classList.remove('hidden');
        } else if (b.negDeltaRank && b.negDeltaRank <= topNSetting) {
            drBadge.textContent = `▼#${b.negDeltaRank} -Δ`;
            drBadge.className = 'px-1.5 py-0.5 rounded text-[9.5px] font-black bg-rose-950/80 text-rose-300 border border-rose-500/50';
            drBadge.classList.remove('hidden');
        } else {
            drBadge.classList.add('hidden');
        }

        // Running Top-N Positive & Negative Delta So Far (bars <= b.time)
        document.getElementById('ins-topn-label').textContent = String(topNSetting);
        document.getElementById('ins-topn-until').textContent = `≤ ${b.timeStr}`;
        const dayPool = prevDayBars.some(x => x.time === b.time) ? prevDayBars : currDayBars;
        const soFar = dayPool.filter(x => x.time <= b.time);
        const topPos = soFar.filter(x => x.netDelta > 0).sort((a, x) => x.netDelta - a.netDelta).slice(0, topNSetting);
        const topNeg = soFar.filter(x => x.netDelta < 0).sort((a, x) => a.netDelta - x.netDelta).slice(0, topNSetting);

        document.getElementById('ins-top-pos-list').innerHTML = topPos.length
            ? topPos.map((x, idx) => `<div class="flex justify-between ${x.time === b.time ? 'bg-emerald-950/80 px-1 rounded text-emerald-200 font-bold' : ''}"><span>#${idx + 1} ${x.timeStr}</span><span class="text-emerald-300">+${fmtQty(x.netDelta)}</span></div>`).join('')
            : '<div class="text-slate-600">--</div>';

        document.getElementById('ins-top-neg-list').innerHTML = topNeg.length
            ? topNeg.map((x, idx) => `<div class="flex justify-between ${x.time === b.time ? 'bg-rose-950/80 px-1 rounded text-rose-200 font-bold' : ''}"><span>#${idx + 1} ${x.timeStr}</span><span class="text-rose-300">-${fmtQty(x.netDelta)}</span></div>`).join('')
            : '<div class="text-slate-600">--</div>';

        // Option & Strike Buildup Info
        document.getElementById('ins-atm').textContent = `${b.atmStrike} ATM`;
        document.getElementById('ins-opt-wt').textContent = (b.optUpWt !== null && b.optDownWt !== null)
            ? `${b.optUpWt.toFixed(0)}% / ${b.optDownWt.toFixed(0)}%`
            : '--';
        document.getElementById('ins-stk-wt').textContent = (b.stkUpWt !== null && b.stkDownWt !== null)
            ? `${b.stkUpWt.toFixed(0)}% / ${b.stkDownWt.toFixed(0)}%`
            : '--';
        const stkPill = document.getElementById('ff-stk-wt-pill');
        if (stkPill) {
            if (b.stkUpWt !== null && b.stkDownWt !== null && Number.isFinite(b.stkUpWt) && Number.isFinite(b.stkDownWt)) {
                stkPill.textContent = `STK (${b.timeStr}): ${Math.round(b.stkUpWt)}% / ${Math.round(b.stkDownWt)}%`;
                stkPill.className = `px-2 py-0.5 rounded border text-[10px] font-mono font-bold ${b.stkUpWt >= 60 ? 'bg-emerald-950/80 border-emerald-500/50 text-emerald-300' : (b.stkDownWt >= 60 ? 'bg-rose-950/80 border-rose-500/50 text-rose-300' : 'bg-slate-900 border-slate-700 text-slate-300')}`;
            } else {
                stkPill.textContent = 'STK: --/--';
            }
        }
        document.getElementById('ins-pcr-oi').textContent = `${b.pcr !== null ? Number(b.pcr).toFixed(2) : '--'} • ${b.oiBias}`;
        document.getElementById('ins-opt-verdict').textContent = b.optVerdict || 'Balanced Options';

        const strikesEl = document.getElementById('ins-strikes-list');
        if (b.topStrikes && b.topStrikes.length > 0) {
            strikesEl.innerHTML = b.topStrikes.map(st => `
                <div class="flex items-center justify-between gap-1">
                    <span class="text-slate-200 font-bold truncate">${st.label}</span>
                    <div class="flex items-center gap-1 shrink-0">
                        <span class="px-1 rounded border text-[8.5px] font-black ${buildupBadgeClass(st.buildup_type)}" title="${st.buildup_name || ''}">${st.buildup_type || '--'}</span>
                        <span class="text-slate-300">${st.diff_oi_lakh}</span>
                    </div>
                </div>
            `).join('');
        } else {
            strikesEl.innerHTML = '<div class="text-slate-500">No strike buildup data</div>';
        }

        document.getElementById('ins-top-wick').textContent = b.topWickCause.replace(/_/g, ' ');
        document.getElementById('ins-bot-wick').textContent = b.botWickCause.replace(/_/g, ' ');
        document.getElementById('ins-body-story').textContent = b.bodyStory;
        document.getElementById('ins-bs-qty').textContent = `${fmtQty(b.buyQty)}/${fmtQty(b.sellQty)}`;
        document.getElementById('ins-bs-trades').textContent = `${b.buyTrades || 0} / ${b.sellTrades || 0}`;
        document.getElementById('ins-avg-clip').textContent = b.avgClipQty ? `${fmtQty(b.avgClipQty)}/ord` : '--';
        const dEl = document.getElementById('ins-delta');
        dEl.textContent = `${b.netDelta >= 0 ? '+' : '-'}${fmtQty(b.netDelta)} / ${b.runningCvd >= 0 ? '+' : '-'}${fmtQty(b.runningCvd)}`;
        dEl.className = `font-bold ${b.netDelta >= 0 ? 'text-emerald-300' : 'text-rose-300'}`;
        document.getElementById('ins-iceberg').textContent = `${b.icebergBuy || 0}B / ${b.icebergSell || 0}S`;
        document.getElementById('ins-stealth-spoof').textContent = `${b.isStealthSlicing ? `SLICE(${b.slicingCount})` : '0'} / ${b.spoofCount || 0}`;
        const askTxt = b.askBlockPrice > 0 ? `${fmtQty(b.askBlockQty)}@${b.askBlockPrice.toFixed(0)}` : '--';
        const bidTxt = b.bidBlockPrice > 0 ? `${fmtQty(b.bidBlockQty)}@${b.bidBlockPrice.toFixed(0)}` : '--';
        document.getElementById('ins-blocks').textContent = `${askTxt} | ${bidTxt}`;

        const azEl = document.getElementById('ins-accum-zones');
        if (Array.isArray(b.topVolZones) && b.topVolZones.length > 0) {
            azEl.innerHTML = b.topVolZones.map(zv => `
                <div class="flex justify-between items-center">
                    <span class="${zv.side === 'BID' ? 'text-emerald-300' : 'text-amber-300'} font-bold">#${zv.rank} ${zv.time.slice(0, 5)} @ ${Number(zv.price).toFixed(1)}</span>
                    <span class="text-slate-200">${fmtQty(zv.qty)} ${zv.side}</span>
                </div>
            `).join('');
        } else {
            azEl.innerHTML = '<div class="text-slate-600">None in this 5m bar</div>';
        }
    }

    function applySeriesColorsForConcept() {
        if (!baseSeries) return;
        const c = activeConcept === 0
            ? { upColor: '#10b981', downColor: '#ef4444', borderUpColor: '#10b981', borderDownColor: '#ef4444', wickUpColor: '#10b981', wickDownColor: '#ef4444' }
            : { upColor: 'rgba(0,0,0,0)', downColor: 'rgba(0,0,0,0)', borderUpColor: 'rgba(0,0,0,0)', borderDownColor: 'rgba(0,0,0,0)', wickUpColor: 'rgba(0,0,0,0)', wickDownColor: 'rgba(0,0,0,0)' };
        baseSeries.applyOptions(c);
    }

    window.setConcept = function(id) {
        activeConcept = Number(id);
        document.querySelectorAll('.concept-btn').forEach(btn => btn.classList.toggle('active', Number(btn.dataset.concept) === activeConcept));
        const meta = CONCEPT_META[activeConcept] || CONCEPT_META[1];
        document.getElementById('ff-active-concept-pill').textContent = meta.pill;
        document.getElementById('ff-concept-legend').innerHTML = meta.legend;
        applySeriesColorsForConcept();
        redrawActiveConcept();
    };

    window.redrawActiveConcept = function() {
        if (glyphPrimitive) glyphPrimitive.setBars(enrichedBars);
    };

    window.onMinMagnetChange = function(val) {
        const n = Number(val);
        minMagnetQty = (!isNaN(n) && n >= 500) ? n : 5000;
        localStorage.setItem('ff_min_magnet', String(minMagnetQty));
        computeSessionLevelsAndMagnets(prevDayBars, currDayBars);
        computeActiveTradeSetup(currDayBars, lockedBarTime);
        redrawActiveConcept();
    };

    window.toggleAlarmEnabled = function() {
        alarmEnabled = !alarmEnabled;
        localStorage.setItem('ff_alarm_enabled', alarmEnabled ? '1' : '0');
        const btn = document.getElementById('ff-alarm-toggle-btn');
        if (btn) {
            btn.textContent = alarmEnabled ? '🔔 Alarm: ON' : '🔕 Alarm: OFF';
            btn.className = alarmEnabled
                ? 'px-2 py-0.5 rounded bg-emerald-950/80 border border-emerald-500/50 text-emerald-300 text-[11px] font-bold cursor-pointer'
                : 'px-2 py-0.5 rounded bg-slate-900 border border-slate-700 text-slate-400 text-[11px] font-bold cursor-pointer';
        }
        if (!alarmEnabled) stopContinuousAlarm();
    };

    function playAlarmChime() {
        try {
            if (!audioCtx) audioCtx = new (window.AudioContext || window.webkitAudioContext)();
            if (audioCtx.state === 'suspended') audioCtx.resume();
            const now = audioCtx.currentTime;
            const freqs = [880, 1174.66, 1567.98];
            freqs.forEach((freq, idx) => {
                const osc = audioCtx.createOscillator();
                const gain = audioCtx.createGain();
                osc.type = 'triangle';
                osc.frequency.setValueAtTime(freq, now + idx * 0.12);
                gain.gain.setValueAtTime(0.001, now + idx * 0.12);
                gain.gain.exponentialRampToValueAtTime(0.16, now + idx * 0.12 + 0.03);
                gain.gain.exponentialRampToValueAtTime(0.001, now + idx * 0.12 + 0.25);
                osc.connect(gain);
                gain.connect(audioCtx.destination);
                osc.start(now + idx * 0.12);
                osc.stop(now + idx * 0.12 + 0.26);
            });
        } catch (e) {}
    }

    window.startContinuousAlarm = function() {
        if (!alarmEnabled) return;
        document.getElementById('ff-stop-siren-btn')?.classList.remove('hidden');
        if (sirenTimerId) return;
        playAlarmChime();
        sirenTimerId = setInterval(() => {
            if (alarmEnabled) playAlarmChime();
            else stopContinuousAlarm();
        }, 3000);
    };

    window.showAlarmPopup = function({ badge, title, subtitle, detailsHtml, isBull }) {
        const modal = document.getElementById('ff-alarm-popup');
        const card = document.getElementById('ff-alarm-popup-card');
        const badgeEl = document.getElementById('ff-popup-badge');
        const titleEl = document.getElementById('ff-popup-title');
        const subEl = document.getElementById('ff-popup-subtitle');
        const detEl = document.getElementById('ff-popup-details');
        if (!modal || !card) return;

        card.className = `w-full max-w-md bg-[#111622] border-2 rounded-xl shadow-2xl p-4 space-y-3 ${isBull ? 'border-emerald-400' : 'border-rose-400'}`;
        if (badgeEl) {
            badgeEl.textContent = badge || 'LIVE ALARM';
            badgeEl.className = `inline-block px-2 py-0.5 rounded text-[10px] font-black uppercase tracking-wider border ${isBull ? 'bg-emerald-950 text-emerald-300 border-emerald-500/50' : 'bg-rose-950 text-rose-300 border-rose-500/50'}`;
        }
        if (titleEl) titleEl.textContent = title || 'Signal Triggered';
        if (subEl) subEl.textContent = subtitle || '';
        if (detEl) detEl.innerHTML = detailsHtml || '';
        modal.classList.remove('hidden');
    };

    window.closeAlarmPopup = function(stopSound = true) {
        document.getElementById('ff-alarm-popup')?.classList.add('hidden');
        if (stopSound) stopContinuousAlarm();
    };

    window.acknowledgeAlertBanner = function() {
        const latest = currDayBars && currDayBars.length ? currDayBars[currDayBars.length - 1] : null;
        if (latest) acknowledgedBannerBarTime = latest.time;
        document.getElementById('ff-alert-banner')?.classList.add('hidden');
        stopContinuousAlarm();
    };

    window.stopContinuousAlarm = function() {
        if (sirenTimerId) {
            clearInterval(sirenTimerId);
            sirenTimerId = null;
        }
        document.getElementById('ff-stop-siren-btn')?.classList.add('hidden');
        document.getElementById('ff-alarm-popup')?.classList.add('hidden');
    };

    function computeSessionLevelsAndMagnets(prevBars, currBars) {
        let pdh = null, pdl = null, orh = null, orl = null;
        if (Array.isArray(prevBars) && prevBars.length > 0) {
            pdh = Math.max(...prevBars.map(b => b.high));
            pdl = Math.min(...prevBars.map(b => b.low));
        }
        const orBars = Array.isArray(currBars) ? currBars.filter(b => b.timeStr >= '09:15' && b.timeStr <= '09:40') : [];
        if (orBars.length > 0) {
            orh = Math.max(...orBars.map(b => b.high));
            orl = Math.min(...orBars.map(b => b.low));
        }

        // Track Unfilled DOM-30 Resting Order Magnets (unconsumed by any subsequent bar)
        const magnets = [];
        for (let i = 0; i < currBars.length; i++) {
            const b = currBars[i];
            b.sweepTag = null;
            if (pdh && b.high > pdh && b.close < pdh && (b.netDelta < 0 || b.icebergSell > 0 || b.situation.includes('BEAR'))) b.sweepTag = 'BSL PDH';
            else if (pdl && b.low < pdl && b.close > pdl && (b.netDelta > 0 || b.icebergBuy > 0 || b.situation.includes('BULL'))) b.sweepTag = 'SSL PDL';
            else if (orh && b.timeStr > '09:40' && b.high > orh && b.close < orh && b.netDelta < 0) b.sweepTag = 'BSL ORH';
            else if (orl && b.timeStr > '09:40' && b.low < orl && b.close > orl && b.netDelta > 0) b.sweepTag = 'SSL ORL';

            if (b.askBlockQty >= minMagnetQty && b.askBlockPrice > 0) {
                const consumed = currBars.slice(i + 1).some(nb => nb.high >= b.askBlockPrice);
                if (!consumed) magnets.push({ time: b.time, price: b.askBlockPrice, qty: b.askBlockQty, side: 'ASK' });
            }
            if (b.bidBlockQty >= minMagnetQty && b.bidBlockPrice > 0) {
                const consumed = currBars.slice(i + 1).some(nb => nb.low <= b.bidBlockPrice);
                if (!consumed) magnets.push({ time: b.time, price: b.bidBlockPrice, qty: b.bidBlockQty, side: 'BID' });
            }
        }

        // Deduplicate close prices and keep top 6 largest unfilled magnets
        magnets.sort((a, x) => x.qty - a.qty);
        const dedup = [];
        for (const m of magnets) {
            if (!dedup.some(d => Math.abs(d.price - m.price) <= 5 && d.side === m.side)) {
                dedup.push(m);
                if (dedup.length >= 6) break;
            }
        }
        sessionLevels = { pdh, pdl, orh, orl, magnets: dedup };
    }

    function computeWyckoffRegime(currBars) {
        const pill = document.getElementById('ff-wyckoff-pill');
        const stkPill = document.getElementById('ff-stk-wt-pill');
        if (!pill || !currBars || currBars.length === 0) return;

        const latest = currBars[currBars.length - 1];
        if (stkPill) {
            if (latest.stkUpWt !== null && latest.stkDownWt !== null) {
                stkPill.textContent = `STK: ${Math.round(latest.stkUpWt)}% / ${Math.round(latest.stkDownWt)}%`;
                stkPill.className = `px-2 py-0.5 rounded border text-[10px] font-mono font-bold ${latest.stkUpWt >= 60 ? 'bg-emerald-950/80 border-emerald-500/50 text-emerald-300' : (latest.stkDownWt >= 60 ? 'bg-rose-950/80 border-rose-500/50 text-rose-300' : 'bg-slate-900 border-slate-700 text-slate-300')}`;
            } else {
                stkPill.textContent = 'STK: --/--';
            }
        }

        const recent = currBars.slice(-4);
        const avgSpan = recent.reduce((s, x) => s + x.span, 0) / recent.length;
        const spans = currBars.map(x => x.span).sort((a, b) => a - b);
        const medSpan = spans.length ? spans[Math.floor(spans.length / 2)] : avgSpan;
        const aboveVwap = latest.vwap ? latest.close >= latest.vwap : true;
        const cvdSlope = recent.length >= 2 ? (recent[recent.length - 1].runningCvd - recent[0].runningCvd) : latest.netDelta;
        const hasBullAbs = recent.some(x => x.situation === 'BULL_ABSORPTION' || x.situation === 'BULL_VOLUME_COILING' || x.icebergBuy >= 2);
        const hasBearAbs = recent.some(x => x.situation === 'BEAR_ABSORPTION' || x.situation === 'BEAR_VOLUME_COILING' || x.icebergSell >= 2);

        let regime = 'CONSOLIDATION';
        let cls = 'bg-slate-900 border-slate-700 text-slate-300';

        if (avgSpan <= medSpan * 0.65 && (hasBullAbs || hasBearAbs)) {
            regime = 'SQUEEZE / COILING';
            cls = 'bg-cyan-950/80 border-cyan-400/60 text-cyan-200';
        } else if (aboveVwap && cvdSlope > 0 && (latest.stkUpWt ?? 50) >= 55 && (latest.optUpWt ?? 50) >= 55) {
            regime = hasBullAbs ? 'RE-ACCUMULATION' : 'BULL TREND';
            cls = 'bg-emerald-950/80 border-emerald-400/60 text-emerald-200';
        } else if (!aboveVwap && cvdSlope < 0 && (latest.stkDownWt ?? 50) >= 55 && (latest.optDownWt ?? 50) >= 55) {
            regime = hasBearAbs ? 'REDISTRIBUTION' : 'BEAR TREND';
            cls = 'bg-rose-950/80 border-rose-400/60 text-rose-200';
        } else if (!aboveVwap && (hasBullAbs || cvdSlope > 15000)) {
            regime = 'ACCUMULATION';
            cls = 'bg-teal-950/80 border-teal-400/60 text-teal-200';
        } else if (aboveVwap && (hasBearAbs || cvdSlope < -15000)) {
            regime = 'DISTRIBUTION';
            cls = 'bg-amber-950/80 border-amber-400/60 text-amber-200';
        }

        pill.textContent = `WYCKOFF: ${regime}`;
        pill.className = `px-2 py-0.5 rounded border text-[10px] font-black ${cls}`;
    }

    function doesScoreMatchAlarmFilter(pctScore) {
        if (pctScore < alarmConfig.minPct) return false;
        const t = alarmConfig.tiers || DEFAULT_ALARM_CONFIG.tiers;
        if (pctScore >= 100) return !!t.crown;
        if (pctScore >= 90) return !!t.diamond;
        if (pctScore >= 85) return !!t.gold;
        return !!t.below85;
    }

    window.applyTierPreset = function(mode) {
        if (mode === 'all') {
            document.getElementById('cfg-tier-gold').checked = true;
            document.getElementById('cfg-tier-diamond').checked = true;
            document.getElementById('cfg-tier-crown').checked = true;
            document.getElementById('cfg-tier-below85').checked = true;
            document.getElementById('cfg-alarm-pct').value = '0';
        } else {
            document.getElementById('cfg-tier-gold').checked = true;
            document.getElementById('cfg-tier-diamond').checked = true;
            document.getElementById('cfg-tier-crown').checked = true;
            document.getElementById('cfg-tier-below85').checked = false;
            document.getElementById('cfg-alarm-pct').value = '85';
        }
    };

    window.onAlarmPctChange = function(val) {
        alarmConfig.minPct = clamp(Number(val ?? 85), 0, 100);
        localStorage.setItem('ff_alarm_config', JSON.stringify(alarmConfig));
        const inp = document.getElementById('ff-alarm-pct-input');
        const cfgInp = document.getElementById('cfg-alarm-pct');
        if (inp) inp.value = String(alarmConfig.minPct);
        if (cfgInp) cfgInp.value = String(alarmConfig.minPct);
        evaluate85Confluence(currDayBars, false);
        redrawActiveConcept();
        const curBar = (lockedBarTime !== null ? enrichedBars.find(b => b.time === lockedBarTime) : null) || currDayBars[currDayBars.length - 1];
        if (curBar) updateInspector(curBar);
    };

    window.toggleConfluenceAlarm = function(checked) {
        alarmConfig.confEnabled = !!checked;
        localStorage.setItem('ff_alarm_config', JSON.stringify(alarmConfig));
        const ddEl = document.getElementById('ff-conf-alarm-toggle');
        const cfgEl = document.getElementById('cfg-conf-enabled');
        if (ddEl) ddEl.checked = alarmConfig.confEnabled;
        if (cfgEl) cfgEl.checked = alarmConfig.confEnabled;
        if (!alarmConfig.confEnabled) {
            lastAlertedBarTime = null;
        }
        evaluate85Confluence(currDayBars, false);
        redrawActiveConcept();
        const curBar = (lockedBarTime !== null ? enrichedBars.find(b => b.time === lockedBarTime) : null) || currDayBars[currDayBars.length - 1];
        if (curBar) updateInspector(curBar);
    };

    window.updateCfgTotalWeightPreview = function() {
        const keys = ['delta', 'opt', 'stk', 'vwap', 'trigger', 'launch'];
        let sum = 0;
        let activeCount = 0;
        keys.forEach(k => {
            const en = document.getElementById(`cfg-en-${k}`)?.checked;
            const wt = Math.max(0, Number(document.getElementById(`cfg-wt-${k}`)?.value || 0));
            if (en) {
                sum += wt;
                activeCount++;
            }
        });
        const el = document.getElementById('cfg-total-weight');
        if (el) {
            el.textContent = activeCount > 0
                ? `Active Factors: ${activeCount}/6 | Weight Sum: ${sum}% (normalized to 100%)`
                : 'No active factors selected — Confluence will score 0%';
            el.className = activeCount > 0 && sum > 0
                ? 'text-[10px] font-sans text-emerald-300/90 pt-1 border-t border-slate-800'
                : 'text-[10px] font-sans text-rose-400 pt-1 border-t border-slate-800';
        }
    };

    function populateAlarmSettingsDrawer() {
        document.getElementById('cfg-conf-enabled').checked = alarmConfig.confEnabled;
        document.getElementById('cfg-topn-enabled').checked = topNAlarmEnabled;
        document.getElementById('cfg-alarm-pct').value = String(alarmConfig.minPct);
        document.getElementById('cfg-min-delta').value = String(alarmConfig.minDelta);
        document.getElementById('cfg-min-ratio').value = String(alarmConfig.minRatio);
        document.getElementById('cfg-min-opt').value = String(alarmConfig.minOptWt);
        document.getElementById('cfg-min-oi').value = String(alarmConfig.minOiPct);
        document.getElementById('cfg-min-stk').value = String(alarmConfig.minStkWt);
        document.getElementById('cfg-max-wick').value = String(alarmConfig.maxWickPct);
        const t = alarmConfig.tiers || DEFAULT_ALARM_CONFIG.tiers;
        document.getElementById('cfg-tier-gold').checked = !!t.gold;
        document.getElementById('cfg-tier-diamond').checked = !!t.diamond;
        document.getElementById('cfg-tier-crown').checked = !!t.crown;
        document.getElementById('cfg-tier-below85').checked = !!t.below85;
        ['delta', 'opt', 'stk', 'vwap', 'trigger', 'launch'].forEach(k => {
            document.getElementById(`cfg-en-${k}`).checked = alarmConfig.factors[k].enabled;
            document.getElementById(`cfg-wt-${k}`).value = String(alarmConfig.factors[k].weight);
        });
        updateCfgTotalWeightPreview();
    }

    window.toggleAlarmSettingsDrawer = function() {
        const d = document.getElementById('ff-alarm-settings-drawer');
        if (!d) return;
        const willOpen = d.classList.contains('hidden');
        d.classList.toggle('hidden');
        if (willOpen) populateAlarmSettingsDrawer();
    };

    window.resetAlarmDefaults = function() {
        alarmConfig = JSON.parse(JSON.stringify(DEFAULT_ALARM_CONFIG));
        topNAlarmEnabled = false;
        localStorage.setItem('ff_alarm_config', JSON.stringify(alarmConfig));
        localStorage.setItem('ff_topn_alarm', '0');
        populateAlarmSettingsDrawer();
        const inp = document.getElementById('ff-alarm-pct-input');
        if (inp) inp.value = String(alarmConfig.minPct);
        const ddConf = document.getElementById('ff-conf-alarm-toggle');
        if (ddConf) ddConf.checked = alarmConfig.confEnabled;
        const ddTopN = document.getElementById('ff-topn-alarm-toggle');
        if (ddTopN) ddTopN.checked = topNAlarmEnabled;
        evaluate85Confluence(currDayBars, false);
        redrawActiveConcept();
        const curBar = (lockedBarTime !== null ? enrichedBars.find(b => b.time === lockedBarTime) : null) || currDayBars[currDayBars.length - 1];
        if (curBar) updateInspector(curBar);
    };

    window.saveAlarmSettings = function() {
        alarmConfig.confEnabled = !!document.getElementById('cfg-conf-enabled')?.checked;
        topNAlarmEnabled = !!document.getElementById('cfg-topn-enabled')?.checked;
        alarmConfig.minPct = clamp(Number(document.getElementById('cfg-alarm-pct')?.value ?? 85), 0, 100);
        alarmConfig.tiers = {
            gold: !!document.getElementById('cfg-tier-gold')?.checked,
            diamond: !!document.getElementById('cfg-tier-diamond')?.checked,
            crown: !!document.getElementById('cfg-tier-crown')?.checked,
            below85: !!document.getElementById('cfg-tier-below85')?.checked,
        };
        alarmConfig.minDelta = Math.max(5000, Number(document.getElementById('cfg-min-delta')?.value || 40000));
        alarmConfig.minRatio = clamp(Number(document.getElementById('cfg-min-ratio')?.value || 1.4), 1.0, 5.0);
        alarmConfig.minOptWt = clamp(Number(document.getElementById('cfg-min-opt')?.value || 68), 50, 95);
        alarmConfig.minOiPct = clamp(Number(document.getElementById('cfg-min-oi')?.value ?? 20), 0, 80);
        alarmConfig.minStkWt = clamp(Number(document.getElementById('cfg-min-stk')?.value || 60), 50, 95);
        alarmConfig.maxWickPct = clamp(Number(document.getElementById('cfg-max-wick')?.value || 35), 10, 90);
        ['delta', 'opt', 'stk', 'vwap', 'trigger', 'launch'].forEach(k => {
            alarmConfig.factors[k] = {
                enabled: !!document.getElementById(`cfg-en-${k}`)?.checked,
                weight: clamp(Number(document.getElementById(`cfg-wt-${k}`)?.value ?? 0), 0, 100),
            };
        });
        localStorage.setItem('ff_alarm_config', JSON.stringify(alarmConfig));
        localStorage.setItem('ff_topn_alarm', topNAlarmEnabled ? '1' : '0');

        const inp = document.getElementById('ff-alarm-pct-input');
        if (inp) inp.value = String(alarmConfig.minPct);
        const ddConf = document.getElementById('ff-conf-alarm-toggle');
        if (ddConf) ddConf.checked = alarmConfig.confEnabled;
        const ddTopN = document.getElementById('ff-topn-alarm-toggle');
        if (ddTopN) ddTopN.checked = topNAlarmEnabled;

        document.getElementById('ff-alarm-settings-drawer')?.classList.add('hidden');
        evaluate85Confluence(currDayBars, false);
        redrawActiveConcept();
        const curBar = (lockedBarTime !== null ? enrichedBars.find(b => b.time === lockedBarTime) : null) || currDayBars[currDayBars.length - 1];
        if (curBar) updateInspector(curBar);
    };

    function getConfluenceTierMeta(pctScore) {
        if (pctScore >= 100) return { key: 'CROWN', icon: '👑', label: '100% CROWN MAX', cls: 'bg-cyan-950/95 border-amber-400 text-amber-200' };
        if (pctScore >= 90)  return { key: 'DIAMOND', icon: '💎', label: 'DIAMOND', cls: 'bg-cyan-950/90 border-cyan-400 text-cyan-200' };
        if (pctScore >= 85)  return { key: 'GOLD', icon: '🥇', label: 'GOLD', cls: 'bg-amber-950/90 border-amber-400 text-amber-200' };
        return { key: 'BELOW_GOLD', icon: '⚪', label: 'BELOW GOLD (<85%)', cls: 'bg-slate-900 border-slate-600 text-slate-300' };
    }

    function computeCandleConfluence(b) {
        if (!b) return { pctScore: 0, optBull: true, domOptWt: 0, domStkWt: 0, earnedWeight: 0, totalActiveWeight: 0, tierMeta: getConfluenceTierMeta(0), factors: [] };
        const optBull = (b.optUpWt || 0) >= (b.optDownWt || 0);
        const domOptWt = (b.optUpWt !== null && b.optDownWt !== null) ? Math.max(b.optUpWt, b.optDownWt) : 0;
        const domStkWt = optBull ? (b.stkUpWt ?? 0) : (b.stkDownWt ?? 0);

        const f1Delta = optBull
            ? (b.netDelta >= alarmConfig.minDelta && b.ratio >= alarmConfig.minRatio)
            : (b.netDelta <= -alarmConfig.minDelta && b.ratio >= alarmConfig.minRatio);
        const f2OptOi = domOptWt >= alarmConfig.minOptWt && (optBull ? b.diffPct >= alarmConfig.minOiPct : b.diffPct <= -alarmConfig.minOiPct);
        const hasStkData = (b.stkUpWt !== null && b.stkUpWt !== undefined);
        const f3Stk = hasStkData ? (domStkWt >= alarmConfig.minStkWt) : false;
        const f4Vwap = b.vwap ? (optBull ? b.close >= b.vwap : b.close <= b.vwap) : true;
        const f5Trigger = optBull
            ? (b.situation === 'BULL_ABSORPTION' || b.situation === 'FAILED_BEAR_ABSORPTION' || b.situation === 'BULL_VOLUME_COILING' || (!!b.sweepTag && b.sweepTag.includes('SSL')) || (b.icebergBuy > 0 && b.situation !== 'BEAR_ABSORPTION'))
            : (b.situation === 'BEAR_ABSORPTION' || b.situation === 'FAILED_BULL_ABSORPTION' || b.situation === 'BEAR_VOLUME_COILING' || (!!b.sweepTag && b.sweepTag.includes('BSL')) || (b.icebergSell > 0 && b.situation !== 'BULL_ABSORPTION'));
        const maxWickFrac = (alarmConfig.maxWickPct || 35) / 100;
        const f6Launch = b.span > 0
            ? (optBull ? (b.isPriceUp && b.lowerWick <= b.span * maxWickFrac) : (!b.isPriceUp && b.upperWick <= b.span * maxWickFrac))
            : false;

        const fc = alarmConfig.factors;
        const factors = [
            { key: 'delta', label: 'Delta', enabled: fc.delta.enabled, weight: fc.delta.weight, ok: f1Delta, val: `${b.netDelta >= 0 ? '+' : '-'}${fmtQty(b.netDelta)} (${b.ratio.toFixed(1)}x ≥${fmtQty(alarmConfig.minDelta)})` },
            { key: 'opt', label: 'Opt/OI', enabled: fc.opt.enabled, weight: fc.opt.weight, ok: f2OptOi, val: `${domOptWt.toFixed(0)}% / ${b.diffPct.toFixed(0)}%` },
            { key: 'stk', label: 'Stock Wt', enabled: fc.stk.enabled && hasStkData, weight: fc.stk.weight, ok: f3Stk, val: hasStkData ? `${domStkWt.toFixed(0)}% (≥${alarmConfig.minStkWt}%)` : 'N/A (Excluded)' },
            { key: 'vwap', label: 'VWAP Align', enabled: fc.vwap.enabled, weight: fc.vwap.weight, ok: f4Vwap, val: f4Vwap ? 'Aligned' : 'Opposed' },
            { key: 'trigger', label: 'Flow Trigger', enabled: fc.trigger.enabled, weight: fc.trigger.weight, ok: f5Trigger, val: b.sweepTag || b.situation.replace(/_/g, ' ') },
            { key: 'launch', label: 'Clean Launch', enabled: fc.launch.enabled, weight: fc.launch.weight, ok: f6Launch, val: f6Launch ? 'Clean' : 'Wick/Opp' },
        ];

        let earnedWeight = 0;
        let totalActiveWeight = 0;
        factors.forEach(f => {
            if (f.enabled && f.weight > 0) {
                totalActiveWeight += f.weight;
                if (f.ok) earnedWeight += f.weight;
            }
        });
        let pctScore = totalActiveWeight > 0 ? Math.round((earnedWeight / totalActiveWeight) * 100) : 0;
        // Mandatory Direction gate: never classify a counter-direction close as Gold/Diamond/Crown,
        // while allowing same-direction absorption/hammer candles (e.g. 90% Diamond) to alert cleanly.
        const isDirClose = optBull ? b.isPriceUp : !b.isPriceUp;
        if (fc.launch.enabled && !isDirClose) {
            pctScore = Math.min(pctScore, 79);
        }
        const tierMeta = getConfluenceTierMeta(pctScore);

        return { pctScore, optBull, domOptWt, domStkWt, earnedWeight, totalActiveWeight, tierMeta, factors };
    }

    function buildConfluenceStatusSummary(b, conf) {
        const activeFactors = conf.factors.filter(f => f.enabled && f.weight > 0);
        const passed = activeFactors.filter(f => f.ok).map(f => `${f.label}(${f.weight}%)`);
        const failed = activeFactors.filter(f => !f.ok).map(f => `${f.label}(${f.weight}%)`);
        const isPosTopN = (b.posDeltaRank !== null && b.posDeltaRank <= topNSetting && b.netDelta > 0);
        const isNegTopN = (b.negDeltaRank !== null && b.negDeltaRank <= topNSetting && b.netDelta < 0);
        const activeAlarms = [];
        if (alarmConfig.confEnabled && doesScoreMatchAlarmFilter(conf.pctScore)) {
            activeAlarms.push(`${conf.optBull ? 'BULLISH' : 'BEARISH'} CONFLUENCE ${conf.pctScore}% (≥${alarmConfig.minPct}%)`);
        }
        if (topNAlarmEnabled && (isPosTopN || isNegTopN)) {
            activeAlarms.push(`TOP-${topNSetting} Δ #${isPosTopN ? b.posDeltaRank : b.negDeltaRank} ${isPosTopN ? 'POS' : 'NEG'}`);
        }
        return { activeFactors, passed, failed, activeAlarms };
    }

    function buildAlarmPopupHtml(whatHappenedText, b, conf) {
        const { activeAlarms } = buildConfluenceStatusSummary(b, conf);
        const activeAlarmsText = activeAlarms.length
            ? activeAlarms.join(' + ')
            : `None active (Confluence ${conf.pctScore}% / Min ${alarmConfig.minPct}%${alarmConfig.confEnabled ? '' : ' • Conf Alarm OFF'})`;

        const factorRows = conf.factors.map(f => {
            if (!f.enabled) {
                return `
                    <div class="flex justify-between items-center gap-2 opacity-45">
                        <span class="text-slate-500">– ${f.label}</span>
                        <span class="text-slate-500">DISABLED</span>
                    </div>
                `;
            }
            return `
                <div class="flex justify-between items-center gap-2">
                    <span class="${f.ok ? 'text-emerald-300 font-bold' : 'text-slate-500'}">${f.ok ? '✓' : '✗'} ${f.label} (${f.weight}%)</span>
                    <span class="${f.ok ? 'text-white font-bold' : 'text-slate-500'}">${f.val}</span>
                </div>
            `;
        }).join('');

        return `
            <div class="rounded border border-sky-500/40 bg-sky-950/30 p-2 space-y-1">
                <div class="text-[10px] font-black uppercase tracking-wider text-sky-300">What Happened</div>
                <div class="text-[11px] text-slate-100 leading-snug">${whatHappenedText}</div>
            </div>
            <div class="rounded border border-amber-500/40 bg-amber-950/25 p-2 space-y-1">
                <div class="flex items-center justify-between gap-2">
                    <div class="text-[10px] font-black uppercase tracking-wider text-amber-300">Current Confluence Alarms (${conf.pctScore}% / Min ${alarmConfig.minPct}%)</div>
                    <span class="px-1.5 py-0.5 rounded border text-[10px] font-black ${conf.tierMeta.cls}">${conf.tierMeta.icon} ${conf.tierMeta.label}</span>
                </div>
                <div class="text-[11px] font-bold text-amber-100">${activeAlarmsText}</div>
            </div>
            <div class="space-y-1 pt-1">${factorRows}</div>
        `;
    }

    function evaluate85Confluence(currBars, triggerAlarmIfNew = false) {
        const banner = document.getElementById('ff-alert-banner');
        const titleEl = document.getElementById('ff-alert-title');
        const factorsEl = document.getElementById('ff-alert-factors');
        if (!banner || !currBars || currBars.length < 2) return;

        const b = currBars[currBars.length - 1];
        const conf = computeCandleConfluence(b);
        const { pctScore, optBull, tierMeta, factors } = conf;

        if (alarmConfig.confEnabled && doesScoreMatchAlarmFilter(pctScore)) {
            if (acknowledgedBannerBarTime === b.time) {
                banner.classList.add('hidden');
                return;
            }
            const tpPrice = optBull ? (b.close + TRADE_PTS) : (b.close - TRADE_PTS);
            const slPrice = optBull ? (b.close - TRADE_PTS) : (b.close + TRADE_PTS);
            const { activeAlarms } = buildConfluenceStatusSummary(b, conf);
            const sitText = b.situation.replace(/_/g, ' ');
            const whatHappened = `${optBull ? 'Bullish' : 'Bearish'} candle closed at ${b.close.toFixed(1)} (${sitText}), Net Δ ${b.netDelta >= 0 ? '+' : '-'}${fmtQty(b.netDelta)} (${b.ratio.toFixed(2)}x), Iceberg ${b.icebergBuy || 0}B/${b.icebergSell || 0}S, reaching ${pctScore}% (${tierMeta.icon} ${tierMeta.label}, ≥${alarmConfig.minPct}%).`;

            banner.className = `mx-1 mt-1 px-3 py-1.5 rounded border flex flex-wrap items-center justify-between gap-2 text-xs ${
                pctScore >= 100
                    ? 'bg-cyan-950/95 border-amber-400 text-amber-100'
                    : (pctScore >= 90
                        ? 'bg-cyan-950/90 border-cyan-400 text-cyan-100'
                        : (optBull ? 'bg-emerald-950/90 border-emerald-400 text-emerald-100' : 'bg-rose-950/90 border-rose-400 text-rose-100'))
            }`;
            titleEl.textContent = `${tierMeta.icon} ${tierMeta.label} • ${optBull ? 'BULLISH' : 'BEARISH'} ${pctScore}% @ ${b.timeStr} • Entry ${b.close.toFixed(1)} (TP ${tpPrice.toFixed(1)} / SL ${slPrice.toFixed(1)})`;
            factorsEl.textContent = `Alarms: ${activeAlarms.join(' + ')} | ` + factors.filter(f => f.enabled).map(f => `${f.label}:${f.val} ${f.ok ? '✓' : '✗'}`).join(' | ');
            banner.classList.remove('hidden');

            if (triggerAlarmIfNew && (isReplayMode || selectedDate === TODAY_IST_STR) && lastAlertedBarTime !== b.time) {
                lastAlertedBarTime = b.time;
                showAlarmPopup({
                    badge: `${tierMeta.icon} ${tierMeta.label} (${pctScore}% ≥ ${alarmConfig.minPct}%)`,
                    title: `${optBull ? '🟢' : '🔴'} ${optBull ? 'BULLISH' : 'BEARISH'} ${pctScore}% • ${tierMeta.icon} ${tierMeta.label}`,
                    subtitle: `Time: ${b.timeStr} | Entry: ${b.close.toFixed(1)} | TP (+${TRADE_PTS}p): ${tpPrice.toFixed(1)} | SL (-${TRADE_PTS}p): ${slPrice.toFixed(1)}`,
                    detailsHtml: buildAlarmPopupHtml(whatHappened, b, conf),
                    isBull: optBull,
                });
                startContinuousAlarm();
            }
        } else {
            banner.classList.add('hidden');
        }
    }

    window.toggleTopNAlarm = function(checked) {
        topNAlarmEnabled = !!checked;
        localStorage.setItem('ff_topn_alarm', topNAlarmEnabled ? '1' : '0');
        const ddTopN = document.getElementById('ff-topn-alarm-toggle');
        const cfgTopN = document.getElementById('cfg-topn-enabled');
        if (ddTopN) ddTopN.checked = topNAlarmEnabled;
        if (cfgTopN) cfgTopN.checked = topNAlarmEnabled;
    };

    // Continuous Alarm whenever the current forming/latest candle enters Top-N Positive or Negative Delta So Far (only Gold 85%+ / Diamond / Crown)
    function checkTopNDeltaAlarm(currBars, triggerAlarm = true) {
        if (!topNAlarmEnabled || !currBars || currBars.length <= topNSetting) return;
        const b = currBars[currBars.length - 1];
        const isPosEntry = (b.posDeltaRank !== null && b.posDeltaRank <= topNSetting && b.netDelta > 0);
        const isNegEntry = (b.negDeltaRank !== null && b.negDeltaRank <= topNSetting && b.netDelta < 0);
        if (!isPosEntry && !isNegEntry) return;

        const conf = computeCandleConfluence(b);
        if (!doesScoreMatchAlarmFilter(conf.pctScore)) return;

        const side = isPosEntry ? 'POS' : 'NEG';
        const rank = isPosEntry ? b.posDeltaRank : b.negDeltaRank;
        const key = `${b.time}_${side}`;
        if (lastTopNAlertKey === key) return;

        lastTopNAlertKey = key;
        const { activeAlarms } = buildConfluenceStatusSummary(b, conf);
        const sitText = b.situation.replace(/_/g, ' ');
        const whatHappened = `Candle @ ${b.timeStr} entered #${rank} ${isPosEntry ? 'Positive' : 'Negative'} Delta so far with Net Δ ${b.netDelta >= 0 ? '+' : '-'}${fmtQty(b.netDelta)} (${b.ratio.toFixed(2)}x), Close ${b.close.toFixed(1)}, Situation: ${sitText}, Iceberg ${b.icebergBuy || 0}B/${b.icebergSell || 0}S.`;

        const banner = document.getElementById('ff-alert-banner');
        const titleEl = document.getElementById('ff-alert-title');
        const factorsEl = document.getElementById('ff-alert-factors');
        if (banner && titleEl && factorsEl && banner.classList.contains('hidden')) {
            banner.className = `mx-1 mt-1 px-3 py-1.5 rounded border flex flex-wrap items-center justify-between gap-2 text-xs ${isPosEntry ? 'bg-emerald-950/90 border-emerald-400 text-emerald-100' : 'bg-rose-950/90 border-rose-400 text-rose-100'}`;
            titleEl.textContent = `${isPosEntry ? '▲' : '▼'} NEW TOP-${topNSetting} Δ ENTRY (#${rank} ${isPosEntry ? 'POSITIVE' : 'NEGATIVE'}) @ ${b.timeStr}`;
            factorsEl.textContent = `Net Δ: ${b.netDelta >= 0 ? '+' : '-'}${fmtQty(b.netDelta)} | Conf: ${conf.pctScore}% (Min ${alarmConfig.minPct}%) | Active Alarms: ${activeAlarms.join(' + ') || 'Top-N Δ Only'}`;
            banner.classList.remove('hidden');
        }
        if (triggerAlarm && (isReplayMode || selectedDate === TODAY_IST_STR)) {
            showAlarmPopup({
                badge: `TOP-${topNSetting} DELTA ENTRY ALARM`,
                title: `${isPosEntry ? '🟢 ▲' : '🔴 ▼'} #${rank} ${isPosEntry ? 'POSITIVE' : 'NEGATIVE'} DELTA SO FAR`,
                subtitle: `Time: ${b.timeStr} | Close: ${b.close.toFixed(1)} | Confluence: ${conf.pctScore}% / Min ${alarmConfig.minPct}%`,
                detailsHtml: buildAlarmPopupHtml(whatHappened, b, conf),
                isBull: isPosEntry,
            });
            startContinuousAlarm();
        }
    }

    window.toggleVwapVisibility = function(visible) {
        const v = !!visible;
        if (prevVwapSeries) prevVwapSeries.applyOptions({ visible: v });
        if (currVwapSeries) currVwapSeries.applyOptions({ visible: v });
        if (contVwapSeries) contVwapSeries.applyOptions({ visible: v });
    };

    window.onDaysViewChange = function(val) {
        daysView = Number(val) === 1 ? 1 : 2;
        localStorage.setItem('ff_days_view', String(daysView));
        loadAllFutureFlowData(false);
    };

    // Compute Session-Resetting Intraday VWAP for a single day's bars
    function computeSessionVwap(bars) {
        let cumPv = 0;
        let cumVol = 0;
        for (let i = 0; i < bars.length; i++) {
            const b = bars[i];
            const typical = (Number(b.high) + Number(b.low) + Number(b.close)) / 3;
            const vol = Number(b.totalQty) > 0 ? Number(b.totalQty) : 1;
            cumPv += typical * vol;
            cumVol += vol;
            b.vwap = cumVol > 0 ? Number((cumPv / cumVol).toFixed(2)) : b.close;
        }
        return bars;
    }

    // Compute Continuous 2-Day VWAP (Yesterday + Today without resetting at 09:15 today)
    function computeContinuous2dVwap(bars) {
        let cumPv = 0;
        let cumVol = 0;
        for (let i = 0; i < bars.length; i++) {
            const b = bars[i];
            const typical = (Number(b.high) + Number(b.low) + Number(b.close)) / 3;
            const vol = Number(b.totalQty) > 0 ? Number(b.totalQty) : 1;
            cumPv += typical * vol;
            cumVol += vol;
            b.contVwap = cumVol > 0 ? Number((cumPv / cumVol).toFixed(2)) : b.close;
        }
        return bars;
    }

    function getPreviousTradingDate(dateStr) {
        const idx = Array.isArray(AVAILABLE_DATES) ? AVAILABLE_DATES.indexOf(dateStr) : -1;
        if (idx >= 0 && idx + 1 < AVAILABLE_DATES.length) {
            return AVAILABLE_DATES[idx + 1];
        }
        return null;
    }

    window.onChartAlignChange = function(val) {
        chartAlign = (val === 'left') ? 'left' : 'right';
        localStorage.setItem('ff_chart_align', chartAlign);
        applyChartAlignment();
    };

    function applyChartAlignment() {
        if (!chart || !enrichedBars.length) return;
        const ts = chart.timeScale();
        if (chartAlign === 'left') {
            ts.applyOptions({ rightOffset: 8 });
            const total = enrichedBars.length;
            ts.setVisibleLogicalRange({
                from: -4,
                to: Math.max(55, total + 8),
            });
        } else {
            ts.applyOptions({ rightOffset: 10 });
            ts.fitContent();
        }
    }

    function renderCombinedBarsAndVwap(fit = false) {
        enrichedBars = (daysView === 2 && prevDayBars.length > 0)
            ? [...prevDayBars, ...currDayBars]
            : [...currDayBars];

        computeContinuous2dVwap(enrichedBars);
        computeSessionLevelsAndMagnets(prevDayBars, currDayBars);
        computeActiveTradeSetup(currDayBars, lockedBarTime);
        computeWyckoffRegime(currDayBars);
        evaluate85Confluence(currDayBars, false);

        baseSeries.setData(enrichedBars.map(b => ({ time: b.time, open: b.open, high: b.high, low: b.low, close: b.close })));
        if (prevVwapSeries) {
            prevVwapSeries.setData((daysView === 2 && prevDayBars.length > 0)
                ? prevDayBars.map(b => ({ time: b.time, value: b.vwap }))
                : []);
        }
        if (currVwapSeries) {
            currVwapSeries.setData(currDayBars.map(b => ({ time: b.time, value: b.vwap })));
        }
        if (contVwapSeries) {
            contVwapSeries.setData((daysView === 2 && prevDayBars.length > 0)
                ? enrichedBars.map(b => ({ time: b.time, value: b.contVwap }))
                : []);
        }
        glyphPrimitive.setBars(enrichedBars);
        if (fit) applyChartAlignment();
    }

    function setLiveBadge(mode, text) {
        const el = document.getElementById('ff-live-badge');
        if (!el) return;
        el.textContent = text;
        if (mode === 'live') {
            el.className = 'text-[10px] font-mono font-bold px-2 py-0.5 rounded bg-emerald-950/90 border border-emerald-400/60 text-emerald-300 animate-pulse';
        } else if (mode === 'sync') {
            el.className = 'text-[10px] font-mono font-bold px-2 py-0.5 rounded bg-amber-950/90 border border-amber-400/60 text-amber-300';
        } else {
            el.className = 'text-[10px] font-mono font-bold px-2 py-0.5 rounded bg-slate-900 border border-slate-700 text-slate-400';
        }
    }

    function stopLiveMarketFeed() {
        if (liveSyncTimer) {
            clearInterval(liveSyncTimer);
            liveSyncTimer = null;
        }
        if (liveWs) {
            try { liveWs.onclose = null; liveWs.close(); } catch (e) {}
            liveWs = null;
        }
        prevVtt = null;
        prevLtp = null;
    }

    function getCurrentIst5mBucket() {
        const nowIstMs = Date.now() + IST_OFFSET_SEC * 1000;
        const d = new Date(nowIstMs);
        const hh = d.getUTCHours();
        const mm = Math.floor(d.getUTCMinutes() / 5) * 5;
        const timeStr = `${String(hh).padStart(2, '0')}:${String(mm).padStart(2, '0')}`;
        const bucketSec = Math.floor(Date.UTC(d.getUTCFullYear(), d.getUTCMonth(), d.getUTCDate(), hh, mm, 0) / 1000);
        return { timeStr, bucketSec };
    }

    let lastWsDrawMs = 0;
    function handleLiveFutureFeed(buffer) {
        if (!protobufRoot || !futInstrumentKey || selectedDate !== TODAY_IST_STR) return;
        try {
            const arr = new Uint8Array(buffer);
            if (arr.length > 0 && arr[0] === 123) return;
            const FeedResponse = protobufRoot.lookupType('com.upstox.marketdatafeederv3udapi.rpc.proto.FeedResponse');
            const msg = FeedResponse.decode(arr);
            const obj = FeedResponse.toObject(msg, { enums: String, bytes: String });
            const feed = obj?.feeds?.[futInstrumentKey];
            if (!feed) return;

            const marketFF = feed.fullFeed?.marketFF;
            const ltp = Number(marketFF?.ltpc?.ltp ?? feed.ltpc?.ltp ?? 0);
            if (!ltp) return;

            const vtt = Number(marketFF?.vtt ?? 0);
            const quotes = marketFF?.marketLevel?.bidAskQuote || [];
            const bestBid = Number(quotes[0]?.bidP ?? 0);
            const bestAsk = Number(quotes[0]?.askP ?? 0);
            const bestBidQty = Number(quotes[0]?.bidQ ?? 0);
            const bestAskQty = Number(quotes[0]?.askQ ?? 0);

            // Compute traded volume delta & aggressive side
            let vttDelta = 0;
            if (prevVtt !== null && vtt > prevVtt) {
                vttDelta = vtt - prevVtt;
            }
            prevVtt = vtt;

            let side = null;
            if (vttDelta > 0) {
                if (bestAsk > 0 && ltp >= bestAsk) side = 'BUY';
                else if (bestBid > 0 && ltp <= bestBid) side = 'SELL';
                else if (prevLtp !== null) side = (ltp >= prevLtp) ? 'BUY' : 'SELL';
                else side = 'BUY';
            }

            // Detect 30-Depth Bid/Ask Blocks & Iceberg Reloads on active tick
            let maxBidBlock = { qty: 0, price: 0 };
            let maxAskBlock = { qty: 0, price: 0 };
            for (const q of quotes) {
                const bq = Number(q.bidQ || 0), bp = Number(q.bidP || 0);
                const aq = Number(q.askQ || 0), ap = Number(q.askP || 0);
                if (bq > maxBidBlock.qty) maxBidBlock = { qty: bq, price: bp };
                if (aq > maxAskBlock.qty) maxAskBlock = { qty: aq, price: ap };
            }

            let iceBuyInc = 0, iceSellInc = 0;
            if (vttDelta > 0 && bestBid > 0 && bestBid === lastBestBid && side === 'SELL' && bestBidQty >= lastBidQty) {
                iceBuyInc = 1;
            }
            if (vttDelta > 0 && bestAsk > 0 && bestAsk === lastBestAsk && side === 'BUY' && bestAskQty >= lastAskQty) {
                iceSellInc = 1;
            }
            lastBestBid = bestBid; lastBestAsk = bestAsk;
            lastBidQty = bestBidQty; lastAskQty = bestAskQty;
            prevLtp = ltp;

            const { timeStr, bucketSec } = getCurrentIst5mBucket();
            let bar = currDayBars.find(b => b.timeStr === timeStr || b.time === bucketSec);

            if (!bar) {
                // New 5m candle started -> persist previous bar & trigger background sync
                const prevBar = currDayBars[currDayBars.length - 1];
                const newBar = {
                    time: bucketSec, timeStr,
                    open: ltp, high: ltp, low: ltp, close: ltp,
                    isPriceUp: true, span: 0.05, bodySize: 0, upperWick: 0, lowerWick: 0,
                    buyQty: side === 'BUY' ? vttDelta : 0,
                    sellQty: side === 'SELL' ? vttDelta : 0,
                    buyTrades: side === 'BUY' ? 1 : 0,
                    sellTrades: side === 'SELL' ? 1 : 0,
                    avgClipQty: vttDelta,
                    totalQty: vttDelta,
                    netDelta: side === 'BUY' ? vttDelta : (side === 'SELL' ? -vttDelta : 0),
                    runningCvd: (prevBar?.runningCvd || 0) + (side === 'BUY' ? vttDelta : -vttDelta),
                    ratio: 1.0, volRank: null, posDeltaRank: null, negDeltaRank: null, isHighVol: false,
                    askBlockQty: maxAskBlock.qty, askBlockPrice: maxAskBlock.price,
                    bidBlockQty: maxBidBlock.qty, bidBlockPrice: maxBidBlock.price,
                    icebergBuy: iceBuyInc, icebergSell: iceSellInc,
                    spoofCount: 0, slicingCount: 0, isStealthSlicing: false, activityWidthMult: 0.65,
                    pcr: prevBar?.pcr ?? null, diffPct: prevBar?.diffPct ?? 0, oiBias: prevBar?.oiBias ?? 'NEUTRAL',
                    atmStrike: Math.round(ltp / 50) * 50,
                    optUpWt: prevBar?.optUpWt ?? null, optDownWt: prevBar?.optDownWt ?? null,
                    optVerdict: prevBar?.optVerdict ?? null, topStrikes: prevBar?.topStrikes ?? [], topVolZones: [],
                    situation: 'CLEAN_BULL', topWickCause: 'THIN_DRIFT', botWickCause: 'THIN_DRIFT',
                    bodyStory: 'Live Forming Bar', tier: 'STANDARD', confluenceScore: 0, vwap: ltp
                };
                currDayBars.push(newBar);
                enrichedBars = (daysView === 2 && prevDayBars.length > 0) ? [...prevDayBars, ...currDayBars] : [...currDayBars];
                bar = newBar;
                if (lastSyncedBucket !== timeStr) {
                    lastSyncedBucket = timeStr;
                    persistBarsToDb(currDayBars);
                    loadAllFutureFlowData(true, true);
                }
            } else {
                bar.high = Math.max(bar.high, ltp);
                bar.low = Math.min(bar.low, ltp);
                bar.close = ltp;
                bar.isPriceUp = bar.close >= bar.open;
                bar.span = Math.max(0.05, bar.high - bar.low);
                bar.bodySize = Math.abs(bar.close - bar.open);
                bar.upperWick = bar.high - Math.max(bar.open, bar.close);
                bar.lowerWick = Math.min(bar.open, bar.close) - bar.low;
                if (vttDelta > 0) {
                    if (side === 'BUY') { bar.buyQty += vttDelta; bar.buyTrades += 1; }
                    else { bar.sellQty += vttDelta; bar.sellTrades += 1; }
                    bar.totalQty = bar.buyQty + bar.sellQty;
                    bar.netDelta = bar.buyQty - bar.sellQty;
                    bar.runningCvd += (side === 'BUY' ? vttDelta : -vttDelta);
                    const totTrades = bar.buyTrades + bar.sellTrades;
                    if (totTrades > 0) bar.avgClipQty = Math.round(bar.totalQty / totTrades);
                    bar.ratio = bar.buyQty >= bar.sellQty
                        ? (bar.sellQty > 0 ? bar.buyQty / bar.sellQty : 9.9)
                        : (bar.buyQty > 0 ? bar.sellQty / bar.buyQty : 9.9);
                }
                if (maxAskBlock.qty > bar.askBlockQty) { bar.askBlockQty = maxAskBlock.qty; bar.askBlockPrice = maxAskBlock.price; }
                if (maxBidBlock.qty > bar.bidBlockQty) { bar.bidBlockQty = maxBidBlock.qty; bar.bidBlockPrice = maxBidBlock.price; }
                bar.icebergBuy += iceBuyInc;
                bar.icebergSell += iceSellInc;
            }

            computeSessionVwap(currDayBars);
            enrichedBars = (daysView === 2 && prevDayBars.length > 0) ? [...prevDayBars, ...currDayBars] : [...currDayBars];
            computeContinuous2dVwap(enrichedBars);
            baseSeries.update({ time: bar.time, open: bar.open, high: bar.high, low: bar.low, close: bar.close });
            if (currVwapSeries && bar.vwap) {
                currVwapSeries.update({ time: bar.time, value: bar.vwap });
            }
            if (contVwapSeries && daysView === 2 && prevDayBars.length > 0 && bar.contVwap) {
                contVwapSeries.update({ time: bar.time, value: bar.contVwap });
            }

            const nowMs = Date.now();
            if (nowMs - lastWsDrawMs >= 250) {
                lastWsDrawMs = nowMs;
                computeRunningDeltaRanks(currDayBars);
                recomputeActivityWidths(currDayBars);
                computeSessionLevelsAndMagnets(prevDayBars, currDayBars);
        computeActiveTradeSetup(currDayBars, lockedBarTime);
                computeWyckoffRegime(currDayBars);
                evaluate85Confluence(currDayBars, true);
                checkTopNDeltaAlarm(currDayBars, true);
                enrichedBars = (daysView === 2 && prevDayBars.length > 0) ? [...prevDayBars, ...currDayBars] : [...currDayBars];
                glyphPrimitive.setBars(enrichedBars);
                if (lockedBarTime === null || lockedBarTime === bar.time) {
                    updateInspector(bar);
                }
                updateHoverStrip(bar);
            }
        } catch (e) {
            // ignore transient decode errors
        }
    }

    async function startLiveMarketFeed() {
        stopLiveMarketFeed();
        if (selectedDate !== TODAY_IST_STR) {
            setLiveBadge('history', '📜 HISTORY');
            return;
        }

        setLiveBadge('sync', '🟡 CONNECTING WS');
        // 1. Start 15-second silent Option/30D/DB sync loop
        liveSyncTimer = setInterval(() => {
            if (selectedDate === TODAY_IST_STR) {
                loadAllFutureFlowData(true, true);
            }
        }, 15000);

        // 2. Connect Upstox full_d30 WebSocket
        try {
            if (!protobufRoot && typeof protobuf !== 'undefined') {
                protobufRoot = await protobuf.load('/MarketDataFeed_v3.proto');
            }
            if (!futInstrumentKey) {
                const cRes = await fetch('/api/order-flow/contracts?symbol=NIFTY').then(r => r.json()).catch(() => null);
                futInstrumentKey = cRes?.contracts?.future?.instrument_key || cRes?.future?.instrument_key || null;
            }
            const wsRes = await fetch('/api/order-flow/ws-url').then(r => r.json()).catch(() => null);
            const wsUrl = wsRes?.authorizedRedirectUri || wsRes?.data?.authorizedRedirectUri || null;
            if (!wsUrl || !futInstrumentKey || !protobufRoot) {
                setLiveBadge('sync', '🟡 15s AUTO-SYNC');
                return;
            }

            liveWs = new WebSocket(wsUrl);
            liveWs.binaryType = 'arraybuffer';
            liveWs.onopen = () => {
                setLiveBadge('live', '🟢 LIVE WS (30D)');
                const subMsg = {
                    guid: 'ff_fut_' + Date.now(),
                    method: 'sub',
                    data: { mode: 'full_d30', instrumentKeys: [futInstrumentKey] }
                };
                liveWs.send(new TextEncoder().encode(JSON.stringify(subMsg)));
            };
            liveWs.onmessage = (ev) => {
                if (typeof ev.data !== 'string') handleLiveFutureFeed(ev.data);
            };
            liveWs.onclose = () => {
                if (selectedDate === TODAY_IST_STR) {
                    setLiveBadge('sync', '🟡 WS RETRYING');
                    setTimeout(() => {
                        if (selectedDate === TODAY_IST_STR) startLiveMarketFeed();
                    }, 5000);
                }
            };
            liveWs.onerror = () => setLiveBadge('sync', '🟡 15s AUTO-SYNC');
        } catch (e) {
            setLiveBadge('sync', '🟡 15s AUTO-SYNC');
        }
    }

    async function loadSingleDayBars(dateStr, expiryStr, forceRecompute = false) {
        if (!forceRecompute) {
            const storedRes = await fetch(`/api/future-flow-chart/stored?date=${encodeURIComponent(dateStr)}&expiry=${encodeURIComponent(expiryStr)}`).then(r => r.json()).catch(() => null);
            const hasNewSchemaData = storedRes?.success && storedRes.candles?.length > 0 && storedRes.candles.some(c => c.stk_up_wt !== null && (Number(c.activity_width_mult || 1.0) !== 1.0 || Number(c.avg_clip_qty || 0) > 0));
            if (hasNewSchemaData) {
                const bars = computeSessionVwap(mapDbRowsToBars(storedRes.candles));
                return { bars, fromDb: true };
            }
        }

        const [futRes, ofRes, intelRes, optRes, toiRes, decRes, topVolRes] = await Promise.all([
            fetch(`/api/nifty-weightage-monitor/data?date=${encodeURIComponent(dateStr)}&interval=5&basis=future&_t=${Date.now()}`).then(r => r.json()),
            fetch(`/api/order-flow/5m-volume-flow?symbol=NIFTY&date=${encodeURIComponent(dateStr)}&_t=${Date.now()}`).then(r => r.json()).catch(() => null),
            fetch(`/api/order-flow/intelligence/latest?symbol=NIFTY&date=${encodeURIComponent(dateStr)}&_t=${Date.now()}`).then(r => r.json()).catch(() => null),
            fetch(`/api/options-breadth-monitor/data?symbol=NIFTY&date=${encodeURIComponent(dateStr)}&range=5&expiry=${encodeURIComponent(expiryStr)}&basket_mode=fixed&interval=5&basis=future&_t=${Date.now()}`).then(r => r.json()).catch(() => null),
            fetch(`/api/trending-oi/data?mode=history&expiry=${encodeURIComponent(expiryStr)}&date=${encodeURIComponent(dateStr)}&underlying=NSE_INDEX|Nifty 50&interval=5&lookback=auto&skip_open=0&_t=${Date.now()}`).then(r => r.json()).catch(() => null),
            fetch(`/api/multi-timeframe-v2/decision-logs?date=${encodeURIComponent(dateStr)}&limit=200&_t=${Date.now()}`).then(r => r.json()).catch(() => null),
            fetch(`/api/order-flow/top-traded-volume?symbol=NIFTY&date=${encodeURIComponent(dateStr)}&limit=40&skip=none&_t=${Date.now()}`).then(r => r.json()).catch(() => null),
        ]);

        const rawCandles = futRes?.candles || futRes?.nifty_candles || [];
        const bars = computeSessionVwap(enrichCandles(rawCandles, ofRes, intelRes?.snapshot || null, optRes, toiRes, decRes?.logs || [], topVolRes, futRes));
        await persistBarsToDb(bars, dateStr);
        return { bars, fromDb: false };
    }

    window.loadAllFutureFlowData = async function(forceRecompute = false, isSilentBackground = false) {
        selectedDate = document.getElementById('ff-date').value;
        selectedExpiry = document.getElementById('ff-expiry').value;
        if (!isSilentBackground) {
            lockedBarTime = null;
            document.getElementById('ins-unlock-btn')?.classList.add('hidden');
            document.getElementById('ff-loading-overlay').classList.remove('hidden');
            document.getElementById('ff-status-badge').textContent = 'Loading...';
            document.getElementById('ff-db-badge').classList.add('hidden');
        }

        try {
            const prevDate = (daysView === 2) ? getPreviousTradingDate(selectedDate) : null;

            if (isSilentBackground) {
                if (isReplayMode) return; // Do not overwrite replay slice while backtesting
                // During live 15s background sync, only recompute today's bars; keep prevDayBars intact
                const currRes = await loadSingleDayBars(selectedDate, selectedExpiry, true);
                fullCurrDayBars = currRes.bars;
                currDayBars = [...fullCurrDayBars];
                renderCombinedBarsAndVwap(false);
                if (selectedDate === TODAY_IST_STR) {
                    evaluate85Confluence(currDayBars, true);
                    checkTopNDeltaAlarm(currDayBars, true);
                }
                if (currDayBars.length > 0 && lockedBarTime === null) {
                    updateInspector(currDayBars[currDayBars.length - 1]);
                }
                document.getElementById('ff-status-badge').textContent = `${enrichedBars.length} Bars Synced`;
                return;
            }

            const [currRes, prevRes] = await Promise.all([
                loadSingleDayBars(selectedDate, selectedExpiry, forceRecompute),
                prevDate ? loadSingleDayBars(prevDate, selectedExpiry, false) : Promise.resolve({ bars: [], fromDb: true }),
            ]);

            fullCurrDayBars = currRes.bars;
            prevDayBars = prevRes.bars;
            if (isReplayMode && fullCurrDayBars.length > 0) {
                replayIndex = clamp(replayIndex, 0, fullCurrDayBars.length - 1);
                applyReplaySlice(false);
            } else {
                currDayBars = [...fullCurrDayBars];
                renderCombinedBarsAndVwap(true);
                if (enrichedBars.length > 0) {
                    updateInspector(enrichedBars[enrichedBars.length - 1]);
                }
            }
            document.getElementById('ff-status-badge').textContent = `${enrichedBars.length} Bars (${daysView === 2 && prevDayBars.length ? '2D' : '1D'})`;

            if (currRes.fromDb) {
                const badge = document.getElementById('ff-db-badge');
                badge.textContent = `DB Cached (${currDayBars.length})`;
                badge.classList.remove('hidden');
                if (selectedDate === TODAY_IST_STR) {
                    loadAllFutureFlowData(true, true);
                }
            }
        } catch (err) {
            console.error('Future Flow Chart load error:', err);
            if (!isSilentBackground) document.getElementById('ff-status-badge').textContent = 'Load Error';
        } finally {
            if (!isSilentBackground) document.getElementById('ff-loading-overlay').classList.add('hidden');
        }
    };

    document.getElementById('ff-date').addEventListener('change', async () => {
        await loadAllFutureFlowData(false);
        startLiveMarketFeed();
    });
    document.getElementById('ff-expiry').addEventListener('change', async () => {
        await loadAllFutureFlowData(false);
        startLiveMarketFeed();
    });

    // ── TRUE BAR REPLAY / STEP-BY-STEP BACKTEST ENGINE ──
    function applyReplaySlice(triggerAlarms = false) {
        if (!fullCurrDayBars || fullCurrDayBars.length === 0) return;
        replayIndex = clamp(replayIndex, 0, fullCurrDayBars.length - 1);

        // Slice strictly up to replayIndex (zero lookahead)
        currDayBars = fullCurrDayBars.slice(0, replayIndex + 1).map(b => ({ ...b }));
        computeRunningDeltaRanks(currDayBars);
        applyStrictSessionTiers(currDayBars);
        recomputeActivityWidths(currDayBars);
        computeSessionVwap(currDayBars);

        renderCombinedBarsAndVwap(false);

        const activeBar = currDayBars[currDayBars.length - 1];
        if (activeBar) {
            lockedBarTime = activeBar.time;
            document.getElementById('ins-unlock-btn')?.classList.remove('hidden');
            updateHoverStrip(activeBar);
            updateInspector(activeBar);
            const ctr = document.getElementById('ff-replay-counter');
            if (ctr) ctr.textContent = `${activeBar.timeStr} (${replayIndex + 1}/${fullCurrDayBars.length})`;
        }

        if (triggerAlarms) {
            evaluate85Confluence(currDayBars, true);
            checkTopNDeltaAlarm(currDayBars, true);
        }
    }

    window.toggleBacktestMode = function() {
        isReplayMode = !isReplayMode;
        const btn = document.getElementById('ff-backtest-btn');
        const ctrls = document.getElementById('ff-replay-controls');
        if (isReplayMode) {
            if (!fullCurrDayBars.length && currDayBars.length) fullCurrDayBars = [...currDayBars];
            replayIndex = 0; // Start from 09:15 (first candle)
            lastAlertedBarTime = null;
            lastTopNAlertKey = null;
            acknowledgedBannerBarTime = null;
            stopContinuousAlarm();

            if (!isRightPanelOpen) toggleRightInspector();
            if (btn) {
                btn.textContent = '⏹ Exit Backtest';
                btn.className = 'px-2.5 py-0.5 rounded bg-indigo-600 hover:bg-indigo-500 border border-indigo-300 text-white text-[11px] font-black cursor-pointer';
            }
            if (ctrls) ctrls.classList.remove('hidden');
            applyReplaySlice(false);
        } else {
            stopContinuousAlarm();
            if (btn) {
                btn.textContent = '🧪 Backtest';
                btn.className = 'px-2.5 py-0.5 rounded bg-indigo-950/80 hover:bg-indigo-900 border border-indigo-500/50 text-indigo-200 text-[11px] font-bold cursor-pointer';
            }
            if (ctrls) ctrls.classList.add('hidden');
            currDayBars = [...fullCurrDayBars];
            lockedBarTime = null;
            document.getElementById('ins-unlock-btn')?.classList.add('hidden');
            renderCombinedBarsAndVwap(true);
            if (currDayBars.length > 0) updateInspector(currDayBars[currDayBars.length - 1]);
        }
    };

    window.stepReplay = function(delta) {
        if (!isReplayMode || !fullCurrDayBars.length) return;
        const next = clamp(replayIndex + delta, 0, fullCurrDayBars.length - 1);
        if (next === replayIndex) return;
        const isForward = next > replayIndex;
        replayIndex = next;
        applyReplaySlice(isForward);
    };

    window.jumpReplay = function(pos) {
        if (!isReplayMode || !fullCurrDayBars.length) return;
        replayIndex = (pos === 'start') ? 0 : (fullCurrDayBars.length - 1);
        applyReplaySlice(false);
    };

    // Keyboard Shortcuts: Left/Right Arrow (steps +5m/-5m in Backtest Mode, or inspects candles normally) & [B] toggles Backtest
    window.addEventListener('keydown', (e) => {
        const tag = (e.target && e.target.tagName) ? e.target.tagName.toUpperCase() : '';
        if (tag === 'INPUT' || tag === 'SELECT' || tag === 'TEXTAREA') return;

        if (e.key === 'b' || e.key === 'B') {
            e.preventDefault();
            toggleBacktestMode();
            return;
        }

        if (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight') return;
        e.preventDefault();

        if (isReplayMode) {
            stepReplay(e.key === 'ArrowRight' ? 1 : -1);
            return;
        }

        if (!enrichedBars || enrichedBars.length === 0) return;
        let idx = lockedBarTime !== null
            ? enrichedBars.findIndex(b => b.time === lockedBarTime)
            : enrichedBars.length - 1;
        if (idx < 0) idx = enrichedBars.length - 1;

        const nextIdx = e.key === 'ArrowLeft'
            ? Math.max(0, idx - 1)
            : Math.min(enrichedBars.length - 1, idx + 1);
        const bar = enrichedBars[nextIdx];
        if (!bar) return;

        lockedBarTime = bar.time;
        document.getElementById('ins-unlock-btn')?.classList.remove('hidden');
        updateHoverStrip(bar);
        updateInspector(bar);
        if (glyphPrimitive) glyphPrimitive.setBars(enrichedBars);
    });

    document.addEventListener('DOMContentLoaded', async () => {
        document.getElementById('ff-topn-select').value = String(topNSetting);
        document.getElementById('ff-days-select').value = String(daysView);
        const alignEl = document.getElementById('ff-align-select');
        if (alignEl) alignEl.value = chartAlign;
        const minMagEl = document.getElementById('ff-min-magnet');
        if (minMagEl) minMagEl.value = String(minMagnetQty);
        const alarmPctEl = document.getElementById('ff-alarm-pct-input');
        if (alarmPctEl) alarmPctEl.value = String(alarmConfig.minPct);
        const confAlarmEl = document.getElementById('ff-conf-alarm-toggle');
        if (confAlarmEl) confAlarmEl.checked = alarmConfig.confEnabled;
        const topNAlarmEl = document.getElementById('ff-topn-alarm-toggle');
        if (topNAlarmEl) topNAlarmEl.checked = topNAlarmEnabled;
        const alarmBtn = document.getElementById('ff-alarm-toggle-btn');
        if (alarmBtn) {
            alarmBtn.textContent = alarmEnabled ? '🔔 Alarm: ON' : '🔕 Alarm: OFF';
            alarmBtn.className = alarmEnabled
                ? 'px-2 py-0.5 rounded bg-emerald-950/80 border border-emerald-500/50 text-emerald-300 text-[11px] font-bold cursor-pointer'
                : 'px-2 py-0.5 rounded bg-slate-900 border border-slate-700 text-slate-400 text-[11px] font-bold cursor-pointer';
        }
        initChart();
        setConcept(1);
        await loadAllFutureFlowData(false);
        startLiveMarketFeed();
    });
})();
</script>
@endpush
