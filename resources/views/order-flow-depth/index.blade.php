@extends('layouts.app')

@section('title', '30-Depth Order Flow & High-Probability Strategy Confluence Radar')

@push('styles')
<style>
    body {
        background-color: #0b0f19 !important;
    }

    /* Sleek Custom Dark Scrollbar for Engine Inspector & data panels */
    .custom-scrollbar {
        scrollbar-width: thin;
        scrollbar-color: #334155 #0b0f19;
    }
    .custom-scrollbar::-webkit-scrollbar {
        width: 5px;
        height: 5px;
    }
    .custom-scrollbar::-webkit-scrollbar-track {
        background: #090d16;
        border-radius: 4px;
    }
    .custom-scrollbar::-webkit-scrollbar-thumb {
        background: #334155;
        border-radius: 4px;
    }
    .custom-scrollbar::-webkit-scrollbar-thumb:hover {
        background: #475569;
    }

    /* Global Dark Scrollbars for Webkit */
    ::-webkit-scrollbar {
        width: 5px;
        height: 5px;
    }
    ::-webkit-scrollbar-track {
        background: #090d16;
    }
    ::-webkit-scrollbar-thumb {
        background: #334155;
        border-radius: 4px;
    }
    ::-webkit-scrollbar-thumb:hover {
        background: #475569;
    }

    .no-scrollbar::-webkit-scrollbar {
        display: none;
    }
    .no-scrollbar {
        -ms-overflow-style: none;
        scrollbar-width: none;
    }
</style>
@endpush

@section('content')
<div class="w-full px-2 sm:px-3 py-1 space-y-2 text-slate-100 font-sans" id="order-flow-app">

    {{-- ════════════════════════ 1. COMPACT TOP HEADER & CONTROLS ════════════════════════ --}}
    <div class="bg-slate-900 border border-slate-800 rounded-xl px-2 py-1 shadow-lg backdrop-blur-md relative z-30">
        @php
            $openPriceVal = (float) ($openPrice ?? $spotPrice ?? 0);
            $dayChange = ($openPriceVal > 0) ? (($spotPrice - $openPriceVal) / $openPriceVal) * 100 : 0.0;
            $dayChangeSign = $dayChange >= 0 ? '+' : '';
            $dayChangeColor = $dayChange >= 0 ? 'text-emerald-400' : 'text-rose-400';
        @endphp
        <div class="flex items-center justify-between gap-1.5 flex-nowrap">
            
            {{-- Left: Logo + Selectors --}}
            <div class="flex items-center flex-nowrap gap-1 shrink-0">
                <div class="flex items-center gap-1 pr-1.5 border-r border-slate-800 shrink-0" title="30-Depth Order Flow">
                    <span class="flex h-2 w-2 relative">
                        <span id="pulse-indicator" class="animate-ping absolute inline-flex h-full w-full rounded-full bg-rose-400 opacity-75"></span>
                        <span id="dot-indicator" class="relative inline-flex rounded-full h-2 w-2 bg-rose-500"></span>
                    </span>
                    <span class="text-sm leading-none select-none">🌊</span>
                </div>

                {{-- Expiry Selector --}}
                <div class="flex items-center gap-0.5 bg-slate-950 px-1.5 py-0.5 rounded border border-slate-800 text-[10px] shrink-0">
                    <select id="sel-expiry" class="bg-transparent text-[10px] text-emerald-300 font-bold focus:outline-none cursor-pointer" title="Expiry">
                        @foreach($expiries as $exp)
                            <option value="{{ $exp->expiry_date }}" {{ $exp->expiry_date == $selectedExpiry ? 'selected' : '' }}>
                                {{ \Carbon\Carbon::parse($exp->expiry_date)->format('d M') }} {{ $exp->is_current ? '⭐' : '' }}
                            </option>
                        @endforeach
                    </select>
                </div>

                {{-- Session Date Selector --}}
                <div class="flex items-center gap-0.5 bg-slate-950 px-1.5 py-0.5 rounded border {{ !empty($isHistorical) ? 'border-cyan-500/60' : 'border-slate-800' }} text-[10px] shrink-0">
                    <input type="date" id="sel-session-date" value="{{ $workingDate }}" max="{{ $todayDate ?? date('Y-m-d') }}" onchange="switchSessionDate(this.value)" class="bg-transparent text-[10px] {{ !empty($isHistorical) ? 'text-cyan-300 font-black' : 'text-slate-200 font-bold' }} font-mono focus:outline-none cursor-pointer w-[92px]">
                    @if(!empty($isHistorical))
                        <a href="{{ route('order-flow-depth.index') }}" class="px-1 py-0.2 rounded text-[8px] font-bold bg-cyan-950 text-cyan-300 hover:text-white border border-cyan-700 shrink-0" title="Return to Live">LIVE ↩</a>
                    @endif
                </div>

                {{-- Active Instrument --}}
                <div class="flex items-center bg-slate-950 px-1.5 py-0.5 rounded border border-slate-800 text-[10px] shrink-0">
                    <select id="sel-target-contract" class="bg-transparent text-[10px] text-amber-200 font-bold focus:outline-none cursor-pointer max-w-[140px] truncate" title="Stream Target Contract">
                        @if(!empty($contracts['future']))
                            <option value="{{ $contracts['future']['instrument_key'] }}" data-type="FUT" data-strike="0">
                                🚀 {{ $contracts['future']['trading_symbol'] }} (Future)
                            </option>
                        @endif
                        @if(!empty($contracts['atm_ce']))
                            <option value="{{ $contracts['atm_ce']['instrument_key'] }}" data-type="CE" data-strike="{{ $contracts['atm_ce']['strike'] }}">
                                🟢 ATM CALL: {{ $contracts['atm_ce']['trading_symbol'] }}
                            </option>
                        @endif
                        @if(!empty($contracts['atm_pe']))
                            <option value="{{ $contracts['atm_pe']['instrument_key'] }}" data-type="PE" data-strike="{{ $contracts['atm_pe']['strike'] }}">
                                🔴 ATM PUT: {{ $contracts['atm_pe']['trading_symbol'] }}
                            </option>
                        @endif
                        @foreach($contracts['strikes'] as $strike => $pair)
                            @if(isset($pair['CE']) && $pair['CE']['instrument_key'] !== ($contracts['atm_ce']['instrument_key'] ?? ''))
                                <option value="{{ $pair['CE']['instrument_key'] }}" data-type="CE" data-strike="{{ $strike }}">
                                    CE {{ $strike }}
                                </option>
                            @endif
                            @if(isset($pair['PE']) && $pair['PE']['instrument_key'] !== ($contracts['atm_pe']['instrument_key'] ?? ''))
                                <option value="{{ $pair['PE']['instrument_key'] }}" data-type="PE" data-strike="{{ $strike }}">
                                    PE {{ $strike }}
                                </option>
                            @endif
                        @endforeach
                    </select>
                </div>
            </div>

            {{-- Center: All 6 Live KPI Metrics Inline on the Same Single Line --}}
            <div class="flex items-center gap-1 flex-nowrap overflow-x-auto no-scrollbar min-w-0">
                <div class="bg-slate-950/80 px-1.5 py-0.5 rounded border border-slate-800 flex items-baseline gap-1 shrink-0 whitespace-nowrap" title="NIFTY Index Spot">
                    <span class="text-[8px] uppercase font-bold text-slate-500">SPOT</span>
                    <span id="val-spot-price" class="font-black text-white text-[10.5px] font-mono">₹{{ number_format($spotPrice, 2) }}</span>
                    <span id="val-spot-change" class="text-[8px] font-bold {{ $dayChangeColor }} font-mono">{{ $dayChangeSign }}{{ number_format($dayChange, 2) }}%</span>
                </div>
                <div class="bg-slate-950/80 px-1.5 py-0.5 rounded border border-slate-800 flex items-baseline gap-1 shrink-0 whitespace-nowrap" title="Target Contract LTP">
                    <span class="text-[8px] uppercase font-bold text-slate-500">LTP</span>
                    <span id="val-target-ltp" class="font-black text-amber-300 text-[10.5px] font-mono">₹--</span>
                    <span id="val-target-tick-dir" class="text-[8px] font-bold text-slate-400 font-mono">--</span>
                </div>
                <div class="bg-slate-950/80 px-1.5 py-0.5 rounded border border-slate-800 flex items-baseline gap-0.5 shrink-0 whitespace-nowrap" title="Bid-Ask Spread">
                    <span class="text-[8px] uppercase font-bold text-slate-500">SPR</span>
                    <span id="val-spread" class="font-black text-slate-200 text-[10.5px] font-mono">0.05</span>
                </div>
                <div class="bg-slate-950/80 px-1.5 py-0.5 rounded border border-slate-800 flex items-baseline gap-1 shrink-0 whitespace-nowrap" title="ATP (VWAP)">
                    <span class="text-[8px] uppercase font-bold text-slate-500">VWAP</span>
                    <span id="val-atp" class="font-black text-cyan-300 text-[10.5px] font-mono">₹--</span>
                    <span id="val-atp-status" class="text-[8px] font-bold text-emerald-400 font-mono">Above</span>
                </div>
                <div class="bg-slate-950/80 px-1.5 py-0.5 rounded border border-slate-800 flex items-baseline gap-0.5 shrink-0 whitespace-nowrap" title="Total Buy Qty / Total Sell Qty Ratio">
                    <span class="text-[8px] uppercase font-bold text-slate-500">TBQ/S</span>
                    <span id="val-ratio-tbq-tsq" class="font-black text-emerald-400 text-[10.5px] font-mono">--</span>
                </div>
                <div class="bg-slate-950/80 px-1.5 py-0.5 rounded border border-slate-800 flex items-baseline gap-1 shrink-0 whitespace-nowrap" title="4-Pillar Confluence Score">
                    <span class="text-[8px] uppercase font-bold text-slate-500">CONF</span>
                    <span id="val-hero-confluence" class="font-black text-rose-400 text-[10.5px] font-mono">--%</span>
                    <span id="val-hero-badge" class="px-1 py-0.2 rounded text-[7.5px] font-bold bg-slate-800 text-slate-300 uppercase">WAIT</span>
                </div>
            </div>

            {{-- Right: Live/Sim Toggle, Status, Settings Dropdown Menu & Zen --}}
            <div class="flex items-center gap-1 text-[10px] flex-nowrap shrink-0">
                <div class="flex items-center bg-slate-950 p-0.5 rounded border border-slate-800 shrink-0">
                    <button id="btn-mode-live" class="px-1.5 py-0.5 rounded font-bold text-[10px] bg-emerald-600 text-white transition shadow-sm whitespace-nowrap">🔴 Live</button>
                    <button id="btn-mode-sim" class="px-1.5 py-0.5 rounded font-bold text-[10px] text-slate-400 hover:text-white transition whitespace-nowrap">🧪 Sim</button>
                </div>

                <div id="feed-status-pill" class="flex items-center gap-1 px-1.5 py-0.5 rounded text-[9.5px] font-semibold bg-slate-950 border border-slate-800 text-slate-300 shrink-0 whitespace-nowrap">
                    <span id="feed-status-dot" class="h-1.5 w-1.5 rounded-full bg-amber-400 animate-pulse"></span>
                    <span id="feed-status-text">Connecting...</span>
                </div>

                {{-- Consolidated Settings Dropdown Menu (1m DOM, BNF Lab, EOD Report, Alert Rules, Sound, Layout) --}}
                <div class="relative shrink-0" id="of-top-settings-wrap">
                    <button type="button" onclick="document.getElementById('of-top-settings-menu')?.classList.toggle('hidden')" class="px-2 py-0.5 rounded bg-slate-950 border border-amber-500/40 hover:bg-slate-800 text-amber-300 hover:text-white transition text-[10px] font-bold flex items-center gap-1 cursor-pointer whitespace-nowrap" title="Open Settings, Reports, Lab & Layout Menu">
                        <span>⚙️</span><span>Settings</span><span class="text-[8px]">▾</span>
                    </button>
                    <div id="of-top-settings-menu" class="hidden absolute right-0 mt-1.5 w-52 rounded-xl bg-slate-900 border border-slate-700 shadow-2xl p-2 space-y-1.5 z-[9999] text-[10.5px]">
                        <a href="{{ route('order-flow-depth.dom-1m', ['date' => $workingDate]) }}" target="_blank" class="w-full px-2 py-1 rounded-lg bg-slate-950 border border-cyan-500/40 hover:border-cyan-400 text-cyan-300 hover:text-white transition flex items-center gap-2 font-bold">
                            <span>🗂️</span><span>1m DOM Explorer</span>
                        </a>
                        <a href="{{ route('order-flow-depth.confluence-lab', ['date' => $workingDate]) }}" target="_blank" class="w-full px-2 py-1 rounded-lg bg-indigo-950/70 border border-indigo-500/40 hover:border-indigo-400 text-indigo-200 hover:text-white transition flex items-center gap-2 font-bold">
                            <span>🧪</span><span>BNF Confluence Lab</span>
                        </a>
                        <button id="btn-open-eod-report" onclick="document.getElementById('of-top-settings-menu')?.classList.add('hidden'); openCumulativeReportModal();" class="w-full px-2 py-1 rounded-lg bg-gradient-to-r from-indigo-950 via-slate-900 to-amber-950 border border-amber-500/40 hover:border-amber-400 text-amber-300 hover:text-white transition flex items-center justify-between font-bold cursor-pointer">
                            <span class="flex items-center gap-2"><span>📊</span><span>EOD Report</span></span>
                            <span class="h-1.5 w-1.5 rounded-full bg-amber-400 animate-pulse"></span>
                        </button>
                        <button id="btn-open-settings" onclick="document.getElementById('of-top-settings-menu')?.classList.add('hidden'); toggleSettingsModal(true);" class="w-full px-2 py-1 rounded-lg bg-slate-950 border border-amber-500/30 hover:bg-slate-800 text-amber-200 hover:text-white transition flex items-center gap-2 font-bold cursor-pointer">
                            <span>⚙️</span><span>Alert Rules</span>
                        </button>
                        <button id="btn-sound-toggle" class="w-full px-2 py-1 rounded-lg bg-slate-950 border border-slate-800 hover:bg-slate-800 text-slate-200 hover:text-white transition flex items-center gap-2 font-bold cursor-pointer">
                            <span id="sound-icon">🔔</span><span>Toggle Sound Alert</span>
                        </button>
                        <div class="pt-1 border-t border-slate-800">
                            <span class="text-[8.5px] uppercase font-bold text-slate-500 block mb-1 px-1">Layout Orientation</span>
                            <div class="grid grid-cols-2 gap-1 bg-slate-950 p-0.5 rounded-lg border border-slate-800 font-bold">
                                <button type="button" id="btn-layout-landscape" onclick="switchOrderFlowLayout('landscape'); document.getElementById('of-top-settings-menu')?.classList.add('hidden');" class="px-1.5 py-0.5 rounded transition cursor-pointer flex items-center justify-center gap-1 bg-indigo-600 text-white text-[10px]">
                                    <span>🖥️</span><span>Landscape</span>
                                </button>
                                <button type="button" id="btn-layout-portrait" onclick="switchOrderFlowLayout('portrait'); document.getElementById('of-top-settings-menu')?.classList.add('hidden');" class="px-1.5 py-0.5 rounded transition cursor-pointer flex items-center justify-center gap-1 text-slate-400 hover:text-white text-[10px]">
                                    <span>📱</span><span>Portrait</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <button id="btn-zen-mode" onclick="toggleGlobalZenMode()" title="Toggle Zen Mode (Esc)" class="px-1.5 py-0.5 rounded bg-slate-950 border border-slate-800 hover:bg-slate-800 text-slate-300 hover:text-white transition text-[10px] flex items-center gap-1 font-bold shadow-sm cursor-pointer zen-mode-toggle-btn shrink-0">
                    <span id="zen-btn-icon" class="zen-btn-icon">⛶</span>
                    <span id="zen-btn-label" class="zen-btn-label hidden sm:inline">Zen</span>
                </button>
            </div>
        </div>
    </div>
    <script>
        document.addEventListener('click', (e) => {
            const wrap = document.getElementById('of-top-settings-wrap');
            const menu = document.getElementById('of-top-settings-menu');
            if (wrap && menu && !wrap.contains(e.target)) menu.classList.add('hidden');
        });
    </script>

    {{-- ════════════════════════ 2. THREE-COLUMN COMMAND DASHBOARD (NO SCROLL) ════════════════════════ --}}
    <div id="order-flow-dashboard-grid" class="grid grid-cols-1 lg:grid-cols-12 gap-2.5 items-start">
        
        {{-- ───────────────────── COLUMN 1: LIVE 30-LEVEL ORDER BOOK (DOM) ───────────────────── --}}
        <div id="col-dom-wrapper" class="lg:col-span-5 xl:col-span-4 space-y-2.5">
            <div id="dom-card" class="bg-slate-900 border border-slate-800 rounded-xl p-2.5 shadow-xl flex flex-col justify-between">
                <div>
                    {{-- DOM Header with Target & Dynamic Legend (Single Strict Line) --}}
                <div class="flex items-center justify-between pb-1.5 mb-1.5 border-b border-slate-800 text-xs overflow-x-auto overflow-y-hidden whitespace-nowrap gap-1.5 no-scrollbar">
                    <div class="flex items-center gap-1.5 shrink-0">
                        <span id="dom-depth-title" class="font-black text-white text-xs sm:text-sm whitespace-nowrap">🌊 30-Level</span>
                        <div class="inline-flex items-center bg-slate-950 p-0.5 rounded border border-slate-700/80 text-[9.5px] font-black">
                            <button type="button" id="btn-depth-30d" onclick="setDepthStreamMode('full_d30')" class="px-1.5 py-0.2 rounded bg-cyan-500/25 text-cyan-300 border border-cyan-500/50 transition" title="Upstox 30-Level Depth (full_d30)">30D</button>
                            <button type="button" id="btn-depth-5d" onclick="setDepthStreamMode('full')" class="px-1.5 py-0.2 rounded text-slate-400 hover:text-white transition" title="Upstox 5-Level Depth (full)">5D</button>
                        </div>
                        <span id="dom-contract-name" class="text-[10px] font-bold text-amber-300 bg-amber-500/10 px-1.5 py-0.5 rounded border border-amber-500/30 truncate max-w-[130px]" title="Streaming Target Contract">
                            Loading...
                        </span>
                    </div>

                    <div class="flex items-center gap-1 text-[10px] shrink-0">
                        <span id="legend-block-tag" class="px-1.5 py-0.5 rounded bg-amber-500/20 border border-amber-400/50 text-amber-300 font-black text-[9px] whitespace-nowrap" title="Heavy Institutional Block Wall">⚡ Block</span>
                        <span id="legend-stack-tag" class="px-1.5 py-0.5 rounded bg-cyan-500/20 border border-cyan-400/50 text-cyan-300 font-black text-[9px] whitespace-nowrap" title="Consecutive Liquidity Order Stack">🌊 Stack</span>
                        <span id="legend-market-tag" class="px-1.5 py-0.5 rounded bg-emerald-500/20 border border-emerald-400/50 text-emerald-300 font-black text-[9px] whitespace-nowrap" title="Heavy Aggressive Market Order Sweep">💥 Trade</span>
                        <span id="dom-header-vpoc" class="px-1.5 py-0.5 rounded bg-slate-950 border border-slate-800 text-slate-400 font-mono font-black text-[9.5px] whitespace-nowrap shadow-xs" title="Session Executed Volume Point of Control (Absorption Support / Trap)">
                            🎯 VPOC: --
                        </span>
                        <span id="dom-header-poc" class="px-1.5 py-0.5 rounded bg-slate-950 border border-slate-800 text-slate-400 font-mono font-black text-[9.5px] whitespace-nowrap shadow-xs" title="Order Book Point of Control (Highest Limit Volume)">
                            👑 POC: --
                        </span>
                        <span id="dom-header-vpshape" onclick="document.getElementById('depth-vp-shape-strip')?.scrollIntoView({behavior:'smooth', block:'nearest'})" class="px-1.5 py-0.5 rounded bg-amber-500/15 border border-amber-500/40 text-amber-300 font-mono font-black text-[9.5px] whitespace-nowrap shadow-xs cursor-pointer" title="Developing Volume Profile Shape (D / P / b / 2-Dist / Thin)">
                            📐 VP: --
                        </span>
                    </div>
                </div>

                {{-- Prominent Current Trading Price (LTP) Sticky Highlight Bar with Micro-Price Pull Vector & Spread Guard (Single Strict Line) --}}
                <div id="dom-ltp-highlight-banner" class="mb-1.5 py-1 px-2.5 rounded-lg bg-gradient-to-r from-amber-500/15 via-amber-500/25 to-amber-500/15 border border-amber-400/80 flex items-center justify-between overflow-x-auto overflow-y-hidden whitespace-nowrap gap-1.5 text-xs font-black shadow-md shadow-amber-500/5 no-scrollbar">
                    <div class="flex items-center gap-1.5 shrink-0">
                        <span class="relative flex h-2 w-2">
                            <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-amber-400 opacity-75"></span>
                            <span class="relative inline-flex rounded-full h-2 w-2 bg-amber-400"></span>
                        </span>
                        <span class="text-slate-300 text-[10px] uppercase tracking-wider font-extrabold">LTP:</span>
                        <span id="banner-ltp-val" class="text-xs sm:text-sm font-black text-white bg-slate-950 px-2 py-0.2 rounded border border-amber-400/60 font-mono">
                            ₹--
                        </span>
                        {{-- Directional Vector Pull Arrow --}}
                        <div id="banner-micro-vector" class="ml-1 px-1.5 py-0.2 rounded bg-slate-950/80 border border-slate-700/60 text-[10px] font-mono">
                            <span class="text-slate-400">➔ BALANCED</span>
                        </div>
                    </div>

                    {{-- Dynamic Order Flow Execution Capsule: Lifting the Offer vs Hitting the Bid --}}
                    <div id="banner-tape-capsule" class="px-2 py-0.5 rounded text-[9.5px] font-black font-mono tracking-wider flex items-center gap-1.5 bg-slate-950 text-slate-400 border border-slate-800 shrink-0 shadow-xs transition-all duration-150 cursor-help" title="Tape Execution State: Real-time aggressive market orders vs resting liquidity">
                        <span id="tape-capsule-icon">⚖️</span>
                        <span id="tape-capsule-text">BALANCED AUCTION</span>
                    </div>

                    <div class="flex items-center gap-1.5 text-[10px] shrink-0">
                        {{-- Spread Traffic Light Guard --}}
                        <span id="banner-spread-guard" class="px-1.5 py-0.2 rounded text-[9px] font-black bg-emerald-500/20 text-emerald-300 border border-emerald-500/40">
                            🟢 TIGHT
                        </span>
                        <span class="text-slate-400">Spread: <strong id="banner-spread-val" class="text-white font-mono">0.05 pts</strong></span>
                        <span id="banner-vwap-pill" class="px-1.5 py-0.2 rounded bg-slate-950 text-cyan-300 border border-slate-800 font-mono">
                            VWAP: ₹--
                        </span>
                    </div>
                </div>

                {{-- DOM Table Column Headers --}}
                <div class="grid grid-cols-12 gap-1 text-[10px] font-black text-slate-400 uppercase bg-slate-950 px-1.5 py-1 rounded-lg mb-1 border border-slate-800">
                    <div class="col-span-2 text-left">Orders</div>
                    <div class="col-span-2 text-right">Bid Qty</div>
                    <div class="col-span-2 text-right text-emerald-400">Bid ₹</div>
                    <div class="col-span-2 text-left text-rose-400 pl-1.5">Ask ₹</div>
                    <div class="col-span-2 text-left pl-1">Ask Qty</div>
                    <div class="col-span-2 text-right">Orders</div>
                </div>

                {{-- 30-Depth Scrollable Visual Rows (Auto fits ~550px height) --}}
                <div id="dom-rows-container" class="space-y-0.5 max-h-[calc(100vh-255px)] min-h-[460px] overflow-y-auto pr-0.5 select-none font-mono text-[11px]">
                    <div class="text-center py-16 text-slate-500 text-xs">
                        Connecting to Upstox 30-Depth Live Feed...
                    </div>
                </div>
            </div>

            {{-- Depth Summary Footer Bar --}}
            <div class="grid grid-cols-2 gap-2 mt-1.5 pt-1.5 border-t border-slate-800 text-[11px]">
                <div class="flex items-center justify-between px-2 py-1 rounded-lg bg-emerald-950/40 border border-emerald-900/50">
                    <span class="text-emerald-400 font-bold text-[10px] uppercase">Total 30 Bid</span>
                    <span id="val-total-bid-depth" class="font-black text-emerald-300 font-mono">--</span>
                </div>

                <div class="flex items-center justify-between px-2 py-1 rounded-lg bg-rose-950/40 border border-rose-900/50">
                    <span class="text-rose-400 font-bold text-[10px] uppercase">Total 30 Ask</span>
                    <span id="val-total-ask-depth" class="font-black text-rose-300 font-mono">--</span>
                </div>
            </div>
        </div>


        </div>

                        {{-- ───────────────────── COLUMN 2: RIGHT SIDE (RADAR + ACCUMULATED VOLUME + HIGHEST TRADED) ───────────────────── --}}
        <div id="col-intel-container" class="lg:col-span-7 xl:col-span-8 space-y-1.5">
            
            {{-- 1. MICROSTRUCTURE RADAR + BUY/SELL FLOW CHART (50%) + SESSION ORDER FLOW DOMINANCE (50%) --}}
            @php
                $initBuyQty = (int) ($sessionTotals['buy_qty'] ?? 0);
                $initSellQty = (int) ($sessionTotals['sell_qty'] ?? 0);
                $initBuyTrd = (int) ($sessionTotals['buy_trades'] ?? 0);
                $initSellTrd = (int) ($sessionTotals['sell_trades'] ?? 0);
                $initTotVol = $initBuyQty + $initSellQty;
                $initTotTrd = $initBuyTrd + $initSellTrd;
                $initNetDelta = $initBuyQty - $initSellQty;
                $initBuyPct = $initTotVol > 0 ? round(($initBuyQty / $initTotVol) * 100, 1) : 50.0;
                $initSellPct = $initTotVol > 0 ? round(($initSellQty / $initTotVol) * 100, 1) : 50.0;
                $initRatio = $initSellQty > 0 ? round($initBuyQty / $initSellQty, 2) : ($initBuyQty > 0 ? 99.0 : 1.0);
                $initSellRatio = $initBuyQty > 0 ? round($initSellQty / $initBuyQty, 2) : ($initSellQty > 0 ? 99.0 : 1.0);

                $fmtInitQty = function($q) {
                    $abs = abs($q);
                    if ($abs >= 10000000) return number_format($q / 10000000, 2) . 'Cr';
                    if ($abs >= 100000) return number_format($q / 100000, 1) . 'L';
                    if ($abs >= 1000) return number_format($q / 1000, 1) . 'k';
                    return number_format($q);
                };
            @endphp
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-2.5 items-stretch">
                {{-- Col 1 (33% width): Enterprise Radar (Priority Alert Banner OR Cumulative Buy vs Sell Line Chart) --}}
                <div class="lg:col-span-4 xl:col-span-4 flex flex-col justify-stretch">
                    <div id="liquidity-alert-banner" class="bg-gradient-to-br from-slate-900 via-slate-900 to-slate-950 border border-slate-800 rounded-xl p-2 shadow-xl transition-all duration-300 h-full flex flex-col justify-between relative overflow-hidden">
                        {{-- Default View (No Active Alert): Cumulative Total Buy vs Total Sell Line Chart --}}
                        <div id="radar-chart-view" class="flex flex-col justify-between h-full gap-1">
                            {{-- Top Enterprise Header --}}
                            <div class="flex items-center justify-between gap-2 pb-1 border-b border-slate-800/80">
                                <div class="flex items-center gap-1.5 min-w-0">
                                    <span class="relative flex h-2 w-2 shrink-0">
                                        <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-60"></span>
                                        <span class="relative inline-flex rounded-full h-2 w-2 bg-emerald-500"></span>
                                    </span>
                                    <span class="text-[10px] sm:text-[10.5px] font-black uppercase text-white tracking-wider flex items-center gap-1.5 truncate">
                                        <span class="truncate">🛡️ RADAR · BUY vs SELL FLOW</span>
                                        <span id="radar-status-badge" class="text-[7.5px] bg-emerald-950/80 text-emerald-400 border border-emerald-700/60 px-1.5 py-0.2 rounded font-mono shrink-0">CLEAN</span>
                                    </span>
                                </div>
                                {{-- Live Inline Legend & Gap Pill --}}
                                <div class="flex items-center gap-2 text-[9px] font-mono shrink-0">
                                    <span class="flex items-center gap-1 text-emerald-300 font-bold" title="Cumulative Session Buy (Ask)">
                                        <span class="w-2 h-0.5 bg-emerald-400 rounded-full inline-block"></span>
                                        <span>B:</span>
                                        <strong id="radar-legend-buy" class="font-black">{{ $fmtInitQty($initBuyQty) }}</strong>
                                    </span>
                                    <span class="flex items-center gap-1 text-rose-300 font-bold" title="Cumulative Session Sell (Bid)">
                                        <span class="w-2 h-0.5 bg-rose-400 rounded-full inline-block"></span>
                                        <span>S:</span>
                                        <strong id="radar-legend-sell" class="font-black">{{ $fmtInitQty($initSellQty) }}</strong>
                                    </span>
                                    <span id="radar-legend-gap" class="px-1.5 py-0.2 rounded text-[8px] font-black border {{ $initNetDelta >= 0 ? 'bg-emerald-500/15 text-emerald-300 border-emerald-500/35' : 'bg-rose-500/15 text-rose-300 border-rose-500/35' }}">
                                        {{ ($initNetDelta >= 0 ? '+' : '') . $fmtInitQty($initNetDelta) }}
                                    </span>
                                </div>
                            </div>

                            {{-- Canvas Line Chart Container --}}
                            <div id="radar-chart-wrapper" class="relative w-full h-[250px] bg-slate-950/70 rounded-lg border border-slate-800/70 overflow-hidden">
                                <canvas id="radar-buysell-line-chart" class="w-full h-full block"></canvas>
                                <div id="radar-chart-empty" class="hidden absolute inset-0 flex items-center justify-center text-[10px] font-mono text-slate-500">
                                    Syncing cumulative Buy / Sell curve...
                                </div>
                                <div id="radar-chart-tooltip" class="hidden absolute pointer-events-none bg-slate-950/95 border border-slate-700/90 rounded-lg px-2 py-1.5 text-[9.5px] font-mono text-slate-200 shadow-2xl z-30 space-y-0.5 backdrop-blur-xs"></div>
                            </div>

                            {{-- Bottom Enterprise Micro-Strip --}}
                            <div class="pt-1 border-t border-slate-800/80 flex items-center justify-between text-[8.5px] text-slate-400 font-mono gap-2">
                                <span id="radar-footer-status" class="truncate text-slate-400">Tape Monitor · No active alerts</span>
                                <span id="radar-footer-insight" class="font-bold shrink-0 {{ $initNetDelta >= 0 ? 'text-emerald-400' : 'text-rose-400' }}">
                                    {{ $initBuyQty >= $initSellQty ? 'Buyers +' . $fmtInitQty($initNetDelta) . ' (' . number_format($initDomRatio ?? $initRatio, 2) . 'x)' : 'Sellers +' . $fmtInitQty(abs($initNetDelta)) . ' (' . number_format($initSellRatio, 2) . 'x)' }}
                                </span>
                            </div>
                        </div>

                        {{-- Priority Alert View (Shown ONLY when an active alert triggers & is not dismissed) --}}
                        <div id="radar-alert-view" class="hidden flex-col justify-between h-full"></div>
                    </div>
                </div>

                {{-- Col 2 (70% width): Session Overall Dominance Radar (75% Flow Bars + 25% Net CVD & Ratio Hero) --}}
                @php
                    $initIsBuyDom = $initBuyQty > $initSellQty * 1.15;
                    $initIsSellDom = $initSellQty > $initBuyQty * 1.15;
                    $initDomRatio = $initBuyQty >= $initSellQty ? $initRatio : $initSellRatio;
                    $initDomSide = $initBuyQty >= $initSellQty ? 'BUY' : 'SELL';
                    $initHeroBoxClass = $initIsBuyDom
                        ? 'bg-emerald-950/35 border-emerald-500/40 shadow-inner shadow-emerald-500/10'
                        : ($initIsSellDom
                            ? 'bg-rose-950/35 border-rose-500/40 shadow-inner shadow-rose-500/10'
                            : 'bg-slate-950/70 border-slate-800');
                    if ($initIsBuyDom && $initRatio >= 2.0) {
                        $initBiasText = 'BUY ON DIP';
                        $initBiasClass = 'bg-emerald-500/20 text-emerald-300 border-emerald-500/40';
                    } elseif ($initIsBuyDom) {
                        $initBiasText = 'BULLISH EDGE';
                        $initBiasClass = 'bg-emerald-500/10 text-emerald-400 border-emerald-500/30';
                    } elseif ($initIsSellDom && $initSellRatio >= 2.0) {
                        $initBiasText = 'SELL ON RALLY';
                        $initBiasClass = 'bg-rose-500/20 text-rose-300 border-rose-500/40';
                    } elseif ($initIsSellDom) {
                        $initBiasText = 'BEARISH EDGE';
                        $initBiasClass = 'bg-rose-500/10 text-rose-400 border-rose-500/30';
                    } else {
                        $initBiasText = 'BALANCED';
                        $initBiasClass = 'bg-slate-900 text-slate-400 border-slate-700/60';
                    }
                @endphp
                <div class="lg:col-span-4 xl:col-span-4 flex flex-col justify-stretch">
                    <div id="session-dominance-radar" class="bg-gradient-to-br from-slate-900 via-slate-900 to-slate-950 border border-indigo-900/60 rounded-xl p-2 shadow-xl transition-all duration-300 h-full">
                        <div class="flex flex-col justify-between gap-2 h-full">
                            {{-- Row 1: Header + Total Buy / Sell Bars + Volume/Trades Strip --}}
                            <div class="flex flex-col justify-between gap-1.5 min-w-0 flex-1">
                                {{-- Top Header: Title & Dynamic Market Dominance Verdict Pill --}}
                                <div class="flex items-center justify-between gap-1.5 pb-1 border-b border-slate-800/80">
                                    <div class="flex items-center gap-1.5 min-w-0">
                                        <span class="text-xs shrink-0">📊</span>
                                        <div class="min-w-0">
                                            <h3 class="text-[10px] sm:text-[10.5px] font-black text-white uppercase tracking-wider flex items-center gap-1.5 flex-nowrap leading-tight">
                                                <span class="truncate">SESSION ORDER FLOW DOMINANCE</span>
                                                <span class="px-1 py-0.2 rounded text-[7.5px] font-mono font-bold bg-indigo-500/15 text-indigo-300 border border-indigo-500/30 shrink-0">09:15 → NOW</span>
                                            </h3>
                                        </div>
                                    </div>

                                    {{-- Dynamic Dominance Verdict Pill --}}
                                    <div class="flex items-center gap-1.5 shrink-0">
                                        <div id="session-dominance-pill" class="px-2 py-0.5 rounded text-[8.5px] sm:text-[9px] font-black font-mono border transition-all duration-300 flex items-center gap-1 {{ $initIsBuyDom ? 'bg-emerald-500/20 text-emerald-300 border-emerald-500/40 shadow-xs shadow-emerald-500/20' : ($initIsSellDom ? 'bg-rose-500/20 text-rose-300 border-rose-500/40 shadow-xs shadow-rose-500/20' : 'bg-slate-950 text-slate-400 border-slate-800') }}">
                                            @if ($initIsBuyDom)
                                                <span>🟢 BUYERS DOMINANT</span>
                                            @elseif ($initIsSellDom)
                                                <span>🔴 SELLERS DOMINANT</span>
                                            @else
                                                <span>⚖️ BALANCED TAPE</span>
                                            @endif
                                        </div>
                                    </div>
                                </div>

                                {{-- Dual Left-to-Right Horizontal Progress Charts --}}
                                <div class="space-y-2 my-auto py-0.5">
                                    {{-- 1. TOTAL BUY (ASK / Lifting Offer) --}}
                                    <div class="space-y-1">
                                        <div class="flex items-center justify-between text-[10px] font-mono leading-tight gap-2">
                                            <span class="flex items-center gap-1.5 font-bold text-emerald-400 shrink-0">
                                                <span class="w-2 h-2 rounded-full bg-emerald-400 shrink-0"></span>
                                                <span class="text-[9.5px] sm:text-[10px] tracking-wide">TOTAL BUY (ASK)</span>
                                            </span>
                                            <span class="text-slate-300 text-[9.5px] sm:text-[10px] truncate">
                                                <strong id="session-buy-vol" class="font-black text-emerald-300 text-xs sm:text-[13px] font-mono">{{ $fmtInitQty($initBuyQty) }}</strong> <span class="text-slate-500 text-[8.5px]">Qty</span>
                                                <span class="text-slate-400 text-[9px] font-sans">(<strong id="session-buy-pct" class="text-emerald-400 font-bold">{{ number_format($initBuyPct, 1) }}%</strong>)</span>
                                                <span class="text-slate-600 font-sans mx-0.5">·</span>
                                                <strong id="session-buy-trades" class="text-slate-200 font-bold">{{ number_format($initBuyTrd) }}</strong> <span class="text-slate-500 text-[8.5px]">trades</span>
                                            </span>
                                        </div>
                                        <div class="w-full h-3 sm:h-3.5 bg-slate-950 rounded-full overflow-hidden border border-slate-800/90 relative p-0.5">
                                            <div id="session-buy-bar" class="h-full bg-gradient-to-r from-emerald-600 via-emerald-500 to-teal-400 rounded-full transition-all duration-500 relative shadow-xs shadow-emerald-500/20" style="width: {{ max(2, min(100, $initBuyPct)) }}%;"></div>
                                        </div>
                                    </div>

                                    {{-- 2. TOTAL SELL (BID / Hitting Bid) --}}
                                    <div class="space-y-1">
                                        <div class="flex items-center justify-between text-[10px] font-mono leading-tight gap-2">
                                            <span class="flex items-center gap-1.5 font-bold text-rose-400 shrink-0">
                                                <span class="w-2 h-2 rounded-full bg-rose-400 shrink-0"></span>
                                                <span class="text-[9.5px] sm:text-[10px] tracking-wide">TOTAL SELL (BID)</span>
                                            </span>
                                            <span class="text-slate-300 text-[9.5px] sm:text-[10px] truncate">
                                                <strong id="session-sell-vol" class="font-black text-rose-300 text-xs sm:text-[13px] font-mono">{{ $fmtInitQty($initSellQty) }}</strong> <span class="text-slate-500 text-[8.5px]">Qty</span>
                                                <span class="text-slate-400 text-[9px] font-sans">(<strong id="session-sell-pct" class="text-rose-400 font-bold">{{ number_format($initSellPct, 1) }}%</strong>)</span>
                                                <span class="text-slate-600 font-sans mx-0.5">·</span>
                                                <strong id="session-sell-trades" class="text-slate-200 font-bold">{{ number_format($initSellTrd) }}</strong> <span class="text-slate-500 text-[8.5px]">trades</span>
                                            </span>
                                        </div>
                                        <div class="w-full h-3 sm:h-3.5 bg-slate-950 rounded-full overflow-hidden border border-slate-800/90 relative p-0.5">
                                            <div id="session-sell-bar" class="h-full bg-gradient-to-r from-rose-600 via-rose-500 to-pink-500 rounded-full transition-all duration-500 relative shadow-xs shadow-rose-500/20" style="width: {{ max(2, min(100, $initSellPct)) }}%;"></div>
                                        </div>
                                    </div>
                                </div>

                                {{-- Summary Micro-Strip: Totals --}}
                                <div class="flex items-center justify-between text-[8px] sm:text-[8.5px] font-mono pt-1 border-t border-slate-800/80 text-slate-400 flex-wrap gap-1">
                                    <div class="flex items-center gap-2">
                                        <span>TOTAL VOL: <strong id="session-total-vol" class="text-slate-200 font-bold">{{ $fmtInitQty($initTotVol) }}</strong></span>
                                        <span class="text-slate-700">|</span>
                                        <span>TOTAL TRADES: <strong id="session-total-trades" class="text-slate-200 font-bold">{{ number_format($initTotTrd) }}</strong></span>
                                    </div>
                                    <span class="text-[8px] text-slate-500 font-sans hidden sm:inline">Aggressive Market Prints (Ask vs Bid)</span>
                                </div>
                            </div>

                            {{-- Row 2: 2-Column Hero Strip (Left: Net CVD | Right: Vol Ratio + Actionable Bias) --}}
                            <div id="session-hero-panel" class="grid grid-cols-2 divide-x divide-slate-800/80 items-center rounded-lg border px-2 py-2.5 text-center transition-all duration-300 {{ $initHeroBoxClass }}">
                                {{-- Left Column: Net CVD --}}
                                <div class="flex flex-col items-center justify-center px-2">
                                    <span class="text-[8px] font-black uppercase tracking-widest text-slate-400 leading-none mb-1">NET CVD</span>
                                    <strong id="session-net-delta" class="text-xl sm:text-2xl font-black font-mono leading-none tracking-tight {{ $initNetDelta >= 0 ? 'text-emerald-300' : 'text-rose-300' }}">
                                        {{ ($initNetDelta >= 0 ? '+' : '') . $fmtInitQty($initNetDelta) }}
                                    </strong>
                                </div>

                                {{-- Right Column: Vol Ratio + Tactical Bias --}}
                                <div class="flex flex-col items-center justify-center px-2">
                                    <span class="text-[8px] font-black uppercase tracking-widest text-slate-400 leading-none mb-1">VOL RATIO</span>
                                    <div class="flex items-baseline justify-center gap-1 leading-none">
                                        <strong id="session-ratio-val" class="text-xl sm:text-2xl font-black font-mono tracking-tight {{ $initBuyQty >= $initSellQty ? 'text-emerald-300' : 'text-rose-300' }}">{{ number_format($initDomRatio, 2) }}x</strong>
                                        <span id="session-ratio-side" class="text-[9px] font-black font-mono {{ $initBuyQty >= $initSellQty ? 'text-emerald-400' : 'text-rose-400' }}">{{ $initDomSide }}</span>
                                    </div>
                                    <span id="session-bias-badge" class="mt-1 px-1.5 py-0.5 rounded text-[7.5px] font-black uppercase tracking-wider border leading-none {{ $initBiasClass }}">
                                        {{ $initBiasText }}
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Col 3 (33% width): L2 Microstructure, MTF Confluence, Reversal %, Heatmap & Replay --}}
                <div class="lg:col-span-4 xl:col-span-4 flex flex-col justify-stretch min-w-0">
        {{-- Phase-1 Microstructure Telemetry & Live MTF Confluence Card --}}
        <div id="phase1-micro-card" class="bg-slate-900 border border-cyan-900/50 rounded-xl p-2 shadow-xl flex flex-col justify-between gap-1.5 text-[9.5px] h-full">
            <div class="flex items-center justify-between gap-2 border-b border-slate-800/90 pb-1">
                <span class="font-black text-cyan-300 uppercase tracking-wider text-[9.5px] flex items-center gap-1">
                    <span>🧬</span> L2 INTEL &amp; MTF
                </span>
                <div class="flex items-center gap-1">
                    <button type="button" id="p1-alert-toggle-drawer" onclick="window.phaseAlertEngine.toggleDrawer()" class="px-1.5 py-0.5 rounded text-[8.5px] font-mono font-bold bg-amber-500/15 hover:bg-amber-500/25 text-amber-300 border border-amber-500/40 cursor-pointer" title="Configure Predictive Alerts & Strictness Thresholds">
                        🔔 Alerts <span id="p1-alert-status-dot" class="text-emerald-400">●</span>
                    </button>
                    <button type="button" id="p1-alert-toggle-log" onclick="window.phaseAlertEngine.toggleLogDrawer()" class="px-1.5 py-0.5 rounded text-[8.5px] font-mono font-bold bg-cyan-500/15 hover:bg-cyan-500/25 text-cyan-300 border border-cyan-500/40 cursor-pointer" title="View Previous L2 & MTF Alert Logs">
                        📋 Log <span id="p1-alert-log-count" class="px-1 rounded bg-slate-950/80 text-cyan-200 text-[8px]">0</span>
                    </button>
                    <span id="p1-mtf-align-badge" class="px-1.5 py-0.5 rounded text-[8.5px] font-mono font-black bg-slate-950 text-slate-400 border border-slate-800">
                        MTF: SYNCING
                    </span>
                </div>
            </div>

            {{-- Collapsible Adjustable Predictive Alert Rules Drawer --}}
            <div id="p1-alert-settings-drawer" class="hidden p-2 rounded-lg bg-slate-950/95 border border-amber-500/40 space-y-2 text-[9px] font-mono">
                <div class="flex items-center justify-between gap-1 flex-wrap">
                    <span class="font-black text-amber-300 uppercase text-[8.5px]">⚙ Predictive Alert Rules (Auto-Saved)</span>
                    <div class="flex items-center gap-1">
                        <button type="button" onclick="window.phaseAlertEngine.applyPreset('normal')" class="px-1.5 py-0.5 rounded bg-slate-900 hover:bg-slate-800 text-slate-300 border border-slate-700 text-[8px] cursor-pointer">Normal</button>
                        <button type="button" onclick="window.phaseAlertEngine.applyPreset('strict')" class="px-1.5 py-0.5 rounded bg-amber-500/20 hover:bg-amber-500/30 text-amber-300 border border-amber-500/40 text-[8px] cursor-pointer">Strict</button>
                        <button type="button" onclick="window.phaseAlertEngine.applyPreset('ultra')" class="px-1.5 py-0.5 rounded bg-rose-500/20 hover:bg-rose-500/30 text-rose-300 border border-rose-500/40 text-[8px] cursor-pointer">Ultra</button>
                        <button type="button" onclick="window.phaseAlertEngine.testAlert()" class="px-1.5 py-0.5 rounded bg-cyan-500/20 hover:bg-cyan-500/30 text-cyan-300 border border-cyan-500/40 text-[8px] cursor-pointer">Test</button>
                    </div>
                </div>

                <div class="flex items-center gap-3 flex-wrap text-[8.5px]">
                    <label class="inline-flex items-center gap-1 cursor-pointer text-slate-200"><input type="checkbox" id="pa-enabled" class="accent-emerald-500" onchange="window.phaseAlertEngine.saveFromUi()"> Master ON</label>
                    <label class="inline-flex items-center gap-1 cursor-pointer text-slate-200"><input type="checkbox" id="pa-sound" class="accent-amber-500" onchange="window.phaseAlertEngine.saveFromUi()"> Sound</label>
                    <label class="inline-flex items-center gap-1 cursor-pointer text-slate-200"><input type="checkbox" id="pa-notify" class="accent-cyan-500" onchange="window.phaseAlertEngine.onBrowserNotifyToggle(this.checked)"> Browser Popup</label>
                    <label class="inline-flex items-center gap-1 text-slate-400">Cooldown(s): <input type="number" id="pa-cooldown" min="15" max="600" class="w-12 bg-slate-900 border border-slate-700 rounded px-1 py-0.5 text-amber-200" onchange="window.phaseAlertEngine.saveFromUi()"></label>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-3 gap-1.5 text-[8.5px]">
                    <label class="p-1 rounded bg-slate-900/90 border border-slate-800 flex items-center justify-between gap-1">
                        <span class="flex items-center gap-1 text-emerald-300"><input type="checkbox" id="pa-rev-on" class="accent-emerald-500" onchange="window.phaseAlertEngine.saveFromUi()"> Rev %</span>
                        <input type="number" id="pa-rev-min" min="40" max="95" class="w-11 bg-slate-950 border border-slate-700 rounded px-1 text-right text-white" onchange="window.phaseAlertEngine.saveFromUi()">
                    </label>
                    <label class="p-1 rounded bg-slate-900/90 border border-slate-800 flex items-center justify-between gap-1">
                        <span class="flex items-center gap-1 text-cyan-300"><input type="checkbox" id="pa-ice-on" class="accent-cyan-500" onchange="window.phaseAlertEngine.saveFromUi()"> Ice %</span>
                        <input type="number" id="pa-ice-min" min="40" max="95" class="w-11 bg-slate-950 border border-slate-700 rounded px-1 text-right text-white" onchange="window.phaseAlertEngine.saveFromUi()">
                    </label>
                    <label class="p-1 rounded bg-slate-900/90 border border-slate-800 flex items-center justify-between gap-1">
                        <span class="flex items-center gap-1 text-rose-300"><input type="checkbox" id="pa-swp-on" class="accent-rose-500" onchange="window.phaseAlertEngine.saveFromUi()"> Swp Lvl</span>
                        <input type="number" id="pa-swp-lvl" min="2" max="10" class="w-11 bg-slate-950 border border-slate-700 rounded px-1 text-right text-white" onchange="window.phaseAlertEngine.saveFromUi()">
                    </label>
                    <label class="p-1 rounded bg-slate-900/90 border border-slate-800 flex items-center justify-between gap-1">
                        <span class="flex items-center gap-1 text-indigo-300"><input type="checkbox" id="pa-rel-on" class="accent-indigo-500" onchange="window.phaseAlertEngine.saveFromUi()"> Reloads</span>
                        <input type="number" id="pa-rel-min" min="1" max="15" class="w-11 bg-slate-950 border border-slate-700 rounded px-1 text-right text-white" onchange="window.phaseAlertEngine.saveFromUi()">
                    </label>
                    <label class="p-1 rounded bg-slate-900/90 border border-slate-800 flex items-center justify-between gap-1">
                        <span class="flex items-center gap-1 text-amber-300"><input type="checkbox" id="pa-mtf-on" class="accent-amber-500" onchange="window.phaseAlertEngine.saveFromUi()"> MTF /4</span>
                        <input type="number" id="pa-mtf-min" min="3" max="4" class="w-11 bg-slate-950 border border-slate-700 rounded px-1 text-right text-white" onchange="window.phaseAlertEngine.saveFromUi()">
                    </label>
                    <label class="p-1 rounded bg-slate-900/90 border border-slate-800 flex items-center justify-between gap-1">
                        <span class="flex items-center gap-1 text-purple-300"><input type="checkbox" id="pa-ph-on" class="accent-purple-500" onchange="window.phaseAlertEngine.saveFromUi()"> A/D Shift</span>
                        <span class="text-[7.5px] text-slate-500">ON/OFF</span>
                    </label>
                </div>
                <div id="p1-alert-last-fired" class="text-[8px] text-slate-400 truncate">Last alert: None yet</div>
            </div>

            {{-- Collapsible L2 & MTF Notification History Log Drawer --}}
            <div id="p1-alert-log-drawer" class="hidden p-2 rounded-lg bg-slate-950/95 border border-cyan-500/40 space-y-1.5 text-[9px] font-mono">
                <div class="flex items-center justify-between gap-1 flex-wrap">
                    <span class="font-black text-cyan-300 uppercase text-[8.5px]">📋 L2 &amp; MTF Alert Log <span id="p1-log-summary-count" class="text-slate-400 font-bold">(0)</span></span>
                    <div class="flex items-center gap-1">
                        <button type="button" onclick="window.phaseAlertEngine.refreshLog()" class="px-1.5 py-0.5 rounded bg-slate-900 hover:bg-slate-800 text-cyan-300 border border-slate-700 text-[8px] cursor-pointer" title="Reload saved alerts from database">↻ Refresh</button>
                        <button type="button" onclick="window.phaseAlertEngine.toggleLogDrawer()" class="px-1.5 py-0.5 rounded bg-slate-900 hover:bg-slate-800 text-slate-300 border border-slate-700 text-[8px] cursor-pointer">✕</button>
                    </div>
                </div>
                <div class="flex items-center gap-1 flex-wrap" id="p1-log-filter-bar">
                    <button type="button" data-p1-filter="ALL" onclick="window.phaseAlertEngine.setLogFilter('ALL')" class="px-1.5 py-0.5 rounded text-[7.5px] font-bold border cursor-pointer bg-cyan-500/20 text-cyan-200 border-cyan-500/50">ALL</button>
                    <button type="button" data-p1-filter="REV" onclick="window.phaseAlertEngine.setLogFilter('REV')" class="px-1.5 py-0.5 rounded text-[7.5px] font-bold border cursor-pointer bg-slate-900 text-slate-400 border-slate-700 hover:text-white">REV</button>
                    <button type="button" data-p1-filter="MTF" onclick="window.phaseAlertEngine.setLogFilter('MTF')" class="px-1.5 py-0.5 rounded text-[7.5px] font-bold border cursor-pointer bg-slate-900 text-slate-400 border-slate-700 hover:text-white">MTF</button>
                    <button type="button" data-p1-filter="ICEBERG" onclick="window.phaseAlertEngine.setLogFilter('ICEBERG')" class="px-1.5 py-0.5 rounded text-[7.5px] font-bold border cursor-pointer bg-slate-900 text-slate-400 border-slate-700 hover:text-white">ICE</button>
                    <button type="button" data-p1-filter="SWEEP" onclick="window.phaseAlertEngine.setLogFilter('SWEEP')" class="px-1.5 py-0.5 rounded text-[7.5px] font-bold border cursor-pointer bg-slate-900 text-slate-400 border-slate-700 hover:text-white">SWP</button>
                    <button type="button" data-p1-filter="RELOAD" onclick="window.phaseAlertEngine.setLogFilter('RELOAD')" class="px-1.5 py-0.5 rounded text-[7.5px] font-bold border cursor-pointer bg-slate-900 text-slate-400 border-slate-700 hover:text-white">REL</button>
                    <button type="button" data-p1-filter="AD_" onclick="window.phaseAlertEngine.setLogFilter('AD_')" class="px-1.5 py-0.5 rounded text-[7.5px] font-bold border cursor-pointer bg-slate-900 text-slate-400 border-slate-700 hover:text-white">A/D</button>
                </div>
                <div id="p1-alert-log-list" class="max-h-56 overflow-y-auto space-y-1 pr-0.5 custom-scrollbar">
                    <div class="text-center py-4 text-slate-500 text-[8.5px]">No L2 / MTF predictive alerts logged yet today.</div>
                </div>
                <div class="text-[7.5px] text-slate-500 flex items-center justify-between gap-2 pt-0.5 border-t border-slate-800/80">
                    <span>Auto-saved to DB &amp; synced with Mini → Alerts tab</span>
                    <span id="p1-log-last-sync">--:--:--</span>
                </div>
            </div>

            {{-- Book Diff / Reload / Sweep / Iceberg Score --}}
            <div class="grid grid-cols-4 gap-1.5 font-mono text-center">
                <div class="p-1.5 rounded-lg bg-slate-950/90 border border-slate-800/80" title="1-Minute Price-Level Book Diff (Added vs Pulled vs Executed)">
                    <span class="text-[8px] font-sans font-bold uppercase text-slate-400 block">Book Diff</span>
                    <span id="p1-book-diff" class="text-[9.5px] font-black text-slate-200 block truncate">+0 / -0</span>
                    <span id="p1-book-exec" class="text-[8px] text-amber-300/90 block truncate">Exec 0</span>
                </div>
                <div class="p-1.5 rounded-lg bg-slate-950/90 border border-slate-800/80" title="1-Minute Liquidity Replenishment / Reload Events (≥70% refill within 30s)">
                    <span class="text-[8px] font-sans font-bold uppercase text-slate-400 block">Reloads</span>
                    <span id="p1-reload-count" class="text-[11px] font-black text-cyan-300 block">0</span>
                    <span id="p1-reload-last" class="text-[8px] text-slate-500 block truncate">--</span>
                </div>
                <div class="p-1.5 rounded-lg bg-slate-950/90 border border-slate-800/80" title="1-Minute Multi-Level Liquidity Sweeps (≥3 levels cleared in ≤2.5s)">
                    <span class="text-[8px] font-sans font-bold uppercase text-slate-400 block">Sweeps</span>
                    <span id="p1-sweep-count" class="text-[11px] font-black text-rose-300 block">0</span>
                    <span id="p1-sweep-last" class="text-[8px] text-slate-500 block truncate">--</span>
                </div>
                <div class="p-1.5 rounded-lg bg-slate-950/90 border border-slate-800/80" title="Highest Active Iceberg Probability Score (0–100%)">
                    <span class="text-[8px] font-sans font-bold uppercase text-slate-400 block">Iceberg %</span>
                    <span id="p1-iceberg-max" class="text-[11px] font-black text-indigo-300 block">0%</span>
                    <span id="p1-iceberg-lvl" class="text-[8px] text-slate-500 block truncate">--</span>
                </div>
            </div>

            {{-- Live MTF Confluence Matrix (1m / 3m / 5m / 15m) --}}
            <div class="grid grid-cols-4 gap-1.5 font-mono text-center" id="p1-mtf-grid">
                <div id="p1-mtf-1m" class="p-1 rounded bg-slate-950 border border-slate-800 text-slate-400">
                    <span class="text-[8px] font-bold block text-slate-500">1M</span>
                    <span class="text-[9.5px] font-black block p1-val">--</span>
                    <span class="text-[8px] block p1-sub">CVD --</span>
                </div>
                <div id="p1-mtf-3m" class="p-1 rounded bg-slate-950 border border-slate-800 text-slate-400">
                    <span class="text-[8px] font-bold block text-slate-500">3M</span>
                    <span class="text-[9.5px] font-black block p1-val">--</span>
                    <span class="text-[8px] block p1-sub">CVD --</span>
                </div>
                <div id="p1-mtf-5m" class="p-1 rounded bg-slate-950 border border-slate-800 text-slate-400">
                    <span class="text-[8px] font-bold block text-slate-500">5M</span>
                    <span class="text-[9.5px] font-black block p1-val">--</span>
                    <span class="text-[8px] block p1-sub">CVD --</span>
                </div>
                <div id="p1-mtf-15m" class="p-1 rounded bg-slate-950 border border-slate-800 text-slate-400">
                    <span class="text-[8px] font-bold block text-slate-500">15M</span>
                    <span class="text-[9.5px] font-black block p1-val">--</span>
                    <span class="text-[8px] block p1-sub">CVD --</span>
                </div>
            </div>

            {{-- Phase-2: Market State, 3-Axis Regime, A/D Phase, Reversal Probability & Dynamic S/R --}}
            <div class="pt-1.5 border-t border-slate-800/80 space-y-1.5" id="phase2-intel-section">
                <div class="flex items-center justify-between gap-1 flex-wrap font-mono">
                    <span id="p2-market-state" class="px-1.5 py-0.5 rounded text-[8.5px] font-black bg-slate-950 text-slate-300 border border-slate-700" title="Unified Market State (incl. Reversal Candidates)">
                        STATE: CONSOLIDATION
                    </span>
                    <span id="p2-ad-phase" class="px-1.5 py-0.5 rounded text-[8.5px] font-black bg-slate-950 text-slate-400 border border-slate-800" title="Accumulation / Distribution / Markup / Markdown Phase">
                        PHASE: NEUTRAL
                    </span>
                    <span id="p2-regime-label" class="px-1.5 py-0.5 rounded text-[8px] font-bold bg-slate-950 text-cyan-300/90 border border-slate-800 truncate max-w-full" title="3-Axis Regime: Trend | Volatility | Book Depth">
                        RANGE | NORMAL_VOL | NORMAL_BOOK
                    </span>
                </div>

                {{-- Dual Reversal Probability Gauge (0–100%) --}}
                <div class="grid grid-cols-2 gap-1.5 font-mono">
                    <div class="p-1 rounded bg-slate-950/90 border border-emerald-900/40 space-y-0.5" title="Bullish Reversal Probability (absorption, exhaustion, CVD divergence, bear trap, bid reloads at support)">
                        <div class="flex items-center justify-between text-[8.5px]">
                            <span class="text-emerald-400 font-bold">▲ BULL REV</span>
                            <span id="p2-bull-rev-pct" class="font-black text-emerald-300">0%</span>
                        </div>
                        <div class="w-full h-1.5 rounded bg-slate-900 overflow-hidden">
                            <div id="p2-bull-rev-bar" class="h-full bg-emerald-400 transition-all duration-300" style="width: 0%;"></div>
                        </div>
                    </div>
                    <div class="p-1 rounded bg-slate-950/90 border border-rose-900/40 space-y-0.5" title="Bearish Reversal Probability (absorption, exhaustion, CVD divergence, bull trap, ask reloads at resistance)">
                        <div class="flex items-center justify-between text-[8.5px]">
                            <span class="text-rose-400 font-bold">▼ BEAR REV</span>
                            <span id="p2-bear-rev-pct" class="font-black text-rose-300">0%</span>
                        </div>
                        <div class="w-full h-1.5 rounded bg-slate-900 overflow-hidden">
                            <div id="p2-bear-rev-bar" class="h-full bg-rose-400 transition-all duration-300" style="width: 0%;"></div>
                        </div>
                    </div>
                </div>

                {{-- Dynamic Liquidity S/R Zones (Top Support & Resistance) --}}
                <div class="grid grid-cols-2 gap-1.5 font-mono text-[8.5px]">
                    <div class="px-1.5 py-1 rounded bg-emerald-950/30 border border-emerald-900/40 flex items-center justify-between gap-1" title="Top Dynamic Support Zone (liquidity persistence + touches + reloads)">
                        <span class="text-emerald-400 font-sans font-bold uppercase text-[8px] shrink-0">Dyn Sup</span>
                        <span id="p2-dyn-sup" class="text-emerald-200 font-black truncate">--</span>
                    </div>
                    <div class="px-1.5 py-1 rounded bg-rose-950/30 border border-rose-900/40 flex items-center justify-between gap-1" title="Top Dynamic Resistance Zone (liquidity persistence + touches + reloads)">
                        <span class="text-rose-400 font-sans font-bold uppercase text-[8px] shrink-0">Dyn Res</span>
                        <span id="p2-dyn-res" class="text-rose-200 font-black truncate">--</span>
                    </div>
                </div>
            </div>
        </div>
                </div>
            </div>

            {{-- Full-Width Resting Liquidity Heatmap (Bookmap-Style with Zoom, Walls Filter, Dyn S/R & Crosshair) --}}
            <div class="bg-slate-900 border border-slate-800 rounded-xl p-2 shadow-xl space-y-1.5" id="phase3-heatmap-replay-section">
                <div class="flex items-center justify-between gap-2 flex-wrap">
                    <span class="font-black text-amber-300 uppercase tracking-wider text-[9.5px] flex items-center gap-1.5">
                        <span>🔥</span> Resting Liquidity Heatmap
                        <span class="text-[8px] font-mono font-normal text-slate-500 hidden sm:inline">(Bid: Green · Ask: Red · LTP: Gold · Dashed: Dyn S/R)</span>
                    </span>
                    <div class="flex items-center gap-1.5 flex-wrap">
                        {{-- Scroll / Fit Toggle (matches 5-Min Volume & Delta) --}}
                        <div class="inline-flex items-center bg-slate-950 p-0.5 rounded border border-slate-800 text-[8.5px] font-mono font-bold" id="p3-fit-group">
                            <button type="button" id="p3-mode-scroll-btn" onclick="window.phase3HeatmapReplayEngine.setViewMode('scroll')" class="px-1.5 py-0.2 rounded text-slate-400 hover:text-white cursor-pointer" title="Stretch horizontally and scroll through full 09:15–now history">↔ Scroll</button>
                            <button type="button" id="p3-mode-fit-btn" onclick="window.phase3HeatmapReplayEngine.setViewMode('fit')" class="px-1.5 py-0.2 rounded bg-emerald-500/25 text-emerald-300 border border-emerald-500/40 cursor-pointer" title="Fit all data cleanly into screen width">↕ Fit</button>
                        </div>
                        {{-- Zoom Window Selector --}}
                        <div class="inline-flex items-center bg-slate-950 p-0.5 rounded border border-slate-800 text-[8.5px] font-mono font-bold" id="p3-zoom-group">
                            <button type="button" data-zoom="15" onclick="window.phase3HeatmapReplayEngine.setZoom(15)" class="p3-zoom-btn px-1.5 py-0.2 rounded text-slate-400 hover:text-white cursor-pointer">15m</button>
                            <button type="button" data-zoom="30" onclick="window.phase3HeatmapReplayEngine.setZoom(30)" class="p3-zoom-btn px-1.5 py-0.2 rounded bg-amber-500/25 text-amber-300 border border-amber-500/40 cursor-pointer">30m</button>
                            <button type="button" data-zoom="60" onclick="window.phase3HeatmapReplayEngine.setZoom(60)" class="p3-zoom-btn px-1.5 py-0.2 rounded text-slate-400 hover:text-white cursor-pointer">60m</button>
                            <button type="button" data-zoom="0" onclick="window.phase3HeatmapReplayEngine.setZoom(0)" class="p3-zoom-btn px-1.5 py-0.2 rounded text-slate-400 hover:text-white cursor-pointer">Full</button>
                        </div>
                        {{-- Big Walls Only Toggle --}}
                        <button type="button" id="p3-walls-only-btn" onclick="window.phase3HeatmapReplayEngine.toggleWallsOnly()" class="px-1.5 py-0.5 rounded bg-cyan-500/15 hover:bg-cyan-500/25 text-cyan-300 border border-cyan-500/40 text-[8.5px] font-mono font-bold cursor-pointer" title="Toggle Big Walls Only contrast filter (hides tiny noise orders)">
                            🧱 Walls: ON
                        </button>
                        <span id="p3-heatmap-meta" class="text-[8.5px] font-mono text-slate-400">0 frames</span>
                        <button type="button" id="p3-replay-toggle-btn" onclick="window.phase3HeatmapReplayEngine.toggleReplayToolbar()" class="px-1.5 py-0.5 rounded bg-slate-950 hover:bg-slate-800 text-slate-300 border border-slate-700 text-[8.5px] font-mono font-bold cursor-pointer" title="Show / Hide Historical Replay Controls">
                            🎬 Replay
                        </button>
                        <button type="button" id="p3-heatmap-fullscreen-btn" onclick="window.phase3HeatmapReplayEngine.toggleFullscreen()" class="px-1.5 py-0.5 rounded bg-slate-950 hover:bg-slate-800 text-amber-300 border border-amber-500/40 text-[9px] font-mono font-bold cursor-pointer" title="Toggle Fullscreen Heatmap (Esc to close)">
                            ⛶
                        </button>
                    </div>
                </div>
                <div class="relative w-full h-40 rounded-lg bg-slate-950 border border-slate-800 overflow-hidden" id="p3-heatmap-wrap">
                    <div id="p3-heatmap-scroll-wrap" class="w-full h-full overflow-x-hidden overflow-y-hidden custom-scrollbar">
                        <canvas id="p3-liquidity-heatmap-canvas" class="h-full block cursor-crosshair" style="width: 100%;"></canvas>
                    </div>
                    <div id="p3-heatmap-tooltip" class="hidden absolute top-1.5 right-2 pointer-events-none px-2 py-1 rounded bg-slate-900/95 border border-slate-700 text-[9px] font-mono text-slate-200 shadow-xl z-10 whitespace-nowrap"></div>
                    <div id="p3-heatmap-empty" class="absolute inset-0 flex items-center justify-center text-[10px] text-slate-500 font-mono pointer-events-none">
                        Collecting depth frames for heatmap...
                    </div>
                </div>

                {{-- Compact Replay Playback Toolbar (Hidden by default in Live mode; click 🎬 Replay to show) --}}
                <div id="p3-replay-toolbar" class="{{ !empty($isHistorical) ? '' : 'hidden' }} p-1.5 rounded-lg bg-slate-950/90 border border-slate-800/90 flex flex-wrap items-center justify-between gap-2 font-mono">
                    <div class="flex items-center gap-1 shrink-0">
                        <button type="button" id="p3-replay-load-btn" onclick="window.phase3HeatmapReplayEngine.loadReplayFrames()" class="px-2 py-0.5 rounded bg-indigo-600/30 hover:bg-indigo-600/50 text-indigo-200 border border-indigo-500/40 text-[9px] font-bold cursor-pointer">
                            ⟲ Load
                        </button>
                        <button type="button" id="p3-replay-play-btn" onclick="window.phase3HeatmapReplayEngine.togglePlay()" class="px-2 py-0.5 rounded bg-emerald-600/30 hover:bg-emerald-600/50 text-emerald-200 border border-emerald-500/40 text-[9px] font-bold cursor-pointer">
                            ▶ Play
                        </button>
                        <button type="button" onclick="window.phase3HeatmapReplayEngine.step(-1)" class="px-1.5 py-0.5 rounded bg-slate-900 hover:bg-slate-800 text-slate-300 border border-slate-700 text-[9px] cursor-pointer" title="Previous frame">◀</button>
                        <button type="button" onclick="window.phase3HeatmapReplayEngine.step(1)" class="px-1.5 py-0.5 rounded bg-slate-900 hover:bg-slate-800 text-slate-300 border border-slate-700 text-[9px] cursor-pointer" title="Next frame">▶|</button>
                        <select id="p3-replay-speed" onchange="window.phase3HeatmapReplayEngine.setSpeed(this.value)" class="bg-slate-900 text-amber-300 border border-slate-700 rounded px-1 py-0.5 text-[9px] focus:outline-none cursor-pointer">
                            <option value="1">1×</option>
                            <option value="2">2×</option>
                            <option value="5">5×</option>
                            <option value="10">10×</option>
                        </select>
                    </div>
                    <input type="range" id="p3-replay-scrubber" min="0" max="0" value="0" oninput="window.phase3HeatmapReplayEngine.scrub(this.value)" class="flex-1 min-w-[120px] h-1 accent-cyan-400 cursor-pointer">
                    <div class="flex items-center gap-1.5 shrink-0">
                        <span id="p3-replay-clock" class="text-[9px] text-cyan-300 font-bold">--:--</span>
                        <button type="button" id="p3-replay-exit-btn" onclick="window.phase3HeatmapReplayEngine.exitReplay()" class="hidden px-1.5 py-0.5 rounded bg-rose-600/30 text-rose-200 border border-rose-500/40 text-[8.5px] font-bold cursor-pointer">
                            LIVE ↩
                        </button>
                    </div>
                </div>
            </div>

            {{-- Compact VP Shape Context & Reason-Only Alert Strip --}}
            <div id="depth-vp-shape-strip" class="bg-slate-900/90 border border-amber-500/30 rounded-xl px-2.5 py-1.5 flex flex-wrap items-center justify-between gap-2 text-[10.5px] font-mono">
                <div class="flex items-center gap-2 min-w-0">
                    <span id="depth-vp-shape-badge" class="px-1.5 py-0.5 rounded bg-amber-500/20 border border-amber-500/40 text-amber-300 font-black text-[10px] shrink-0">📐 --</span>
                    <span id="depth-wall-setup-badge" class="px-1.5 py-0.5 rounded bg-slate-950 border border-slate-700 text-slate-400 font-bold text-[10px] shrink-0" title="Strict Heatmap Wall Setup: Entry #4 (Pulled Wall + Big Sweep Retest) & Entry #2 (Iceberg + Quiet Pullback)">🧱 Wall: Monitoring</span>
                    <span id="depth-vp-shape-hint" class="text-slate-200 truncate">Loading developing Volume Profile shape...</span>
                </div>
                <div class="flex items-center gap-2 shrink-0 flex-wrap">
                    <span id="depth-vp-shape-alert" class="text-[10px] text-slate-400 truncate max-w-[380px]">No A+/A alert yet</span>
                    <div class="flex items-center gap-1.5 bg-slate-950 px-1.5 py-0.5 rounded border border-slate-800 text-[10px]">
                        <label class="flex items-center gap-1 text-emerald-300 font-bold cursor-pointer select-none"><input type="checkbox" id="depth-vp-g-aplus" class="accent-emerald-500" />A+</label>
                        <label class="flex items-center gap-1 text-cyan-300 font-bold cursor-pointer select-none"><input type="checkbox" id="depth-vp-g-a" class="accent-cyan-500" />A</label>
                        <label class="flex items-center gap-1 text-slate-400 cursor-pointer select-none"><input type="checkbox" id="depth-vp-g-b" class="accent-slate-500" />B</label>
                    </div>
                </div>
            </div>

            {{-- 2. 5-MIN AGGRESSIVE VOLUME & DELTA COCKPIT --}}
            <div id="flow-5m-cockpit-card" class="bg-gradient-to-br from-slate-900 via-slate-900 to-slate-950 border border-indigo-900/50 rounded-xl p-2 shadow-xl space-y-1.5 relative transition-all duration-200">
                {{-- Single-Row Header: Title + Live Pills + Modes + Legend & Settings Popovers --}}
                <div class="flex items-center justify-between flex-wrap gap-1.5 pb-1 border-b border-slate-800/80">
                    <div class="flex items-center gap-1.5 flex-wrap min-w-0">
                        <span class="text-sm text-cyan-400 shrink-0">⚡</span>
                        <h2 class="text-[11px] sm:text-xs font-black text-white leading-tight flex items-center gap-1.5 whitespace-nowrap">
                            <span>5-MIN VOLUME &amp; DELTA</span>
                            <span class="px-1 py-0.2 rounded text-[7.5px] font-mono font-bold bg-cyan-500/15 text-cyan-300 border border-cyan-500/30">LIVE</span>
                        </h2>
                        {{-- Live CVD Badge --}}
                        <div id="v5m-cvd-pill" class="flex items-center gap-1 px-1.5 py-0.5 rounded-md text-[9.5px] font-mono font-black bg-slate-950 border border-slate-800 text-slate-300" title="Cumulative Volume Delta (Total Market Buys minus Market Sells)">
                            <span class="text-slate-500 font-sans text-[8.5px] font-bold">CVD:</span>
                            <span id="v5m-cvd-val" class="text-emerald-400">+0.0k</span>
                        </div>
                        {{-- Live Resting Depth Ratio (TBQ vs TSQ) --}}
                        <div id="v5m-depth-pill" class="flex items-center gap-1 px-1.5 py-0.5 rounded-md text-[9.5px] font-mono font-black bg-slate-950 border border-slate-800 text-slate-300" title="Resting Limit Order Book Imbalance (30-Depth TBQ vs TSQ)">
                            <span class="text-slate-500 font-sans text-[8.5px] font-bold">30D:</span>
                            <span id="v5m-depth-val" class="text-sky-300">1.0x</span>
                        </div>
                    </div>

                    {{-- Right Controls: View Mode, Scroll/Fit, Legend Popover, Settings Dropdown, Refresh --}}
                    <div class="flex items-center gap-1.5 flex-wrap">
                        {{-- View Style Toggle: Dual Bars | Net Delta | Table --}}
                        <div class="flex items-center bg-slate-950 p-0.5 rounded-lg border border-slate-800 text-[9px] font-bold">
                            <button type="button" onclick="set5mViewMode('dual')" id="btn-v5m-view-dual" class="px-1.5 py-0.5 rounded bg-indigo-600 text-white transition cursor-pointer" title="Dual Green/Red Bars">📊 Bars</button>
                            <button type="button" onclick="set5mViewMode('delta')" id="btn-v5m-view-delta" class="px-1.5 py-0.5 rounded text-slate-400 hover:text-white transition cursor-pointer" title="Net Delta Bars">📈 Delta</button>
                            <button type="button" onclick="set5mViewMode('table')" id="btn-v5m-view-table" class="px-1.5 py-0.5 rounded text-slate-400 hover:text-white transition cursor-pointer" title="Data Table Focus">📋 Table</button>
                        </div>

                        {{-- Bar View Mode: Scroll vs Fit --}}
                        <div id="v5m-bar-viewmode-container" class="flex items-center bg-slate-950 p-0.5 rounded-lg border border-slate-800 text-[9px] font-bold">
                            <button type="button" id="btn-v5m-scroll" onclick="setV5mBarMode('scroll')" class="px-1.5 py-0.5 rounded transition cursor-pointer bg-sky-600 text-white shadow-xs" title="Horizontal Scroll Mode">↔ Scroll</button>
                            <button type="button" id="btn-v5m-fit" onclick="setV5mBarMode('fit')" class="px-1.5 py-0.5 rounded transition cursor-pointer text-slate-400 hover:text-white" title="Fit Mode">↕ Fit</button>
                        </div>

                        {{-- Toggle: Absorption Wall / Exhaustion / Big-Trade Bubbles Overlay --}}
                        <button type="button" id="btn-v5m-absexh-toggle" onclick="toggleV5mAbsExh()" class="px-2 py-0.5 rounded-lg bg-amber-500/20 border border-amber-500/40 text-amber-300 hover:bg-amber-500/30 text-[9px] font-black transition cursor-pointer" title="Toggle Big-Trade Bubbles, Absorption Wall & Exhaustion Overlay ON/OFF">
                            🧱 Abs/Exh: ON
                        </button>

                        {{-- Toggle: Continuous CVD Line Overlay --}}
                        <button type="button" id="btn-v5m-cvdline-toggle" onclick="toggleV5mCvdLine()" class="px-2 py-0.5 rounded-lg bg-sky-500/20 border border-sky-500/40 text-sky-300 hover:bg-sky-500/30 text-[9px] font-black transition cursor-pointer" title="Toggle Continuous Cumulative Volume Delta (CVD) Line Overlay ON/OFF">
                            📈 CVD Line: ON
                        </button>

                        {{-- Compact Color Legend Popover (Hover or Click) --}}
                        <div id="v5m-legend-popover-wrap" class="relative group">
                            <button type="button" onclick="toggleV5mPopover('legend', event)" class="flex items-center gap-1 px-2 py-0.5 rounded-lg bg-slate-950 hover:bg-slate-900 border border-slate-800 text-[9px] font-bold text-slate-300 hover:text-white transition cursor-pointer" title="Hover or click to view bar color legend">
                                <span class="flex items-center gap-0.5">
                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                    <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>
                                    <span class="w-1.5 h-1.5 rounded-full bg-cyan-400"></span>
                                    <span class="w-1.5 h-1.5 rounded-full bg-amber-400"></span>
                                    <span class="w-1.5 h-1.5 rounded-full bg-purple-400"></span>
                                </span>
                                <span>Legend ▾</span>
                            </button>
                            <div id="v5m-abs-legend" class="hidden group-hover:block absolute right-0 top-full mt-1 w-72 bg-slate-950/95 backdrop-blur-md border border-slate-700 rounded-xl p-2.5 shadow-2xl z-40 text-[10px] font-mono space-y-1.5">
                                <div class="flex items-center justify-between border-b border-slate-800 pb-1">
                                    <span class="font-black text-white uppercase text-[9.5px]">Bar Color Legend</span>
                                    <span id="v5m-abs-sat-label" class="text-cyan-400 font-bold text-[9px]">Saturation: ≥35k Δ</span>
                                </div>
                                <div class="flex items-center gap-2 text-emerald-300"><span class="w-2.5 h-2.5 rounded-xs bg-emerald-500 shrink-0"></span> <span>Normal Buy (Ask Hit)</span></div>
                                <div class="flex items-center gap-2 text-rose-300"><span class="w-2.5 h-2.5 rounded-xs bg-rose-500 shrink-0"></span> <span>Normal Sell (Bid Hit)</span></div>
                                <div class="flex items-center gap-2 text-cyan-300 font-bold"><span class="w-2.5 h-2.5 rounded-xs bg-cyan-400 shrink-0 shadow-[0_0_6px_#22d3ee]"></span> <span>🛡️ Bull Absorption (Sells Absorbed → Up)</span></div>
                                <div class="flex items-center gap-2 text-amber-300 font-bold"><span class="w-2.5 h-2.5 rounded-xs bg-amber-400 shrink-0 shadow-[0_0_6px_#fbbf24]"></span> <span>🧱 Bear Absorption (Buys Absorbed → Down)</span></div>
                                <div class="flex items-center gap-2 text-purple-300 font-bold"><span class="w-2.5 h-2.5 rounded-xs bg-purple-400 shrink-0 shadow-[0_0_6px_#c084fc]"></span> <span>⚡ Vol Coiling (Tight Range Breakout Prep)</span></div>
                            </div>
                        </div>

                        {{-- Compact Settings Dropdown Popover --}}
                        <div id="v5m-settings-popover-wrap" class="relative">
                            <button type="button" onclick="toggleV5mPopover('settings', event)" class="flex items-center gap-1 px-2 py-0.5 rounded-lg bg-slate-950 hover:bg-slate-900 border border-slate-700/80 text-[9px] font-bold text-amber-300 hover:text-white transition cursor-pointer" title="Chart Height, Alert Threshold, Absorption & Audio Settings">
                                <span>⚙️ Settings ▾</span>
                            </button>
                            <div id="v5m-settings-popover" class="hidden absolute right-0 top-full mt-1 w-64 bg-slate-950/95 backdrop-blur-md border border-slate-700 rounded-xl p-2.5 shadow-2xl z-40 space-y-2 text-[10px]">
                                <div class="font-black text-white uppercase text-[9.5px] border-b border-slate-800 pb-1">5-Min Chart Settings</div>
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-slate-400 font-bold">Chart Height:</span>
                                    <select id="v5m-height-select" onchange="setV5mChartHeight(this.value)" class="bg-slate-900 border border-slate-700 rounded px-1.5 py-0.5 text-amber-300 font-mono font-bold focus:outline-none cursor-pointer text-[9.5px]">
                                        <option value="180" class="bg-slate-900 text-white">180px</option>
                                        <option value="220" class="bg-slate-900 text-white">220px</option>
                                        <option value="260" selected class="bg-slate-900 text-amber-300">260px</option>
                                        <option value="300" class="bg-slate-900 text-white">300px</option>
                                        <option value="360" class="bg-slate-900 text-white">360px</option>
                                        <option value="420" class="bg-slate-900 text-white">420px</option>
                                    </select>
                                </div>
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-slate-400 font-bold">Alert Threshold:</span>
                                    <select id="sel-v5m-alert-thresh" onchange="on5mAlertThreshChange(this.value)" class="bg-slate-900 border border-slate-700 rounded px-1.5 py-0.5 text-amber-300 font-mono font-bold text-[9.5px] focus:outline-none cursor-pointer">
                                        <option value="50000" class="bg-slate-900 text-slate-200">&gt; 50k</option>
                                        <option value="100000" selected class="bg-slate-900 text-amber-300">&gt; 100k (Rec)</option>
                                        <option value="150000" class="bg-slate-900 text-slate-200">&gt; 150k</option>
                                        <option value="200000" class="bg-slate-900 text-slate-200">&gt; 200k (Strict)</option>
                                    </select>
                                </div>
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-slate-400 font-bold">Abs Highlight:</span>
                                    <button type="button" id="btn-v5m-abs-toggle" onclick="toggleV5mAbsHighlight()" class="px-2 py-0.5 rounded bg-cyan-600/30 text-cyan-300 border border-cyan-400/50 font-black cursor-pointer transition text-[9.5px]">
                                        🛡️ Abs: ON
                                    </button>
                                </div>
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-slate-400 font-bold">Abs Saturation:</span>
                                    <select id="sel-v5m-abs-sat" onchange="onV5mAbsSatChange(this.value)" class="bg-slate-900 border border-slate-700 rounded px-1.5 py-0.5 text-cyan-300 font-mono font-bold text-[9.5px] focus:outline-none cursor-pointer">
                                        <option value="15000" class="bg-slate-900 text-slate-200">Low (15k)</option>
                                        <option value="35000" selected class="bg-slate-900 text-cyan-300">Med (35k)</option>
                                        <option value="75000" class="bg-slate-900 text-amber-300">High (75k)</option>
                                        <option value="150000" class="bg-slate-900 text-rose-300">Max (1.5L)</option>
                                    </select>
                                </div>
                                <div class="flex items-center justify-between gap-2 pt-1 border-t border-slate-800">
                                    <span class="text-slate-400 font-bold">Volume Audio:</span>
                                    <button type="button" id="btn-v5m-sound-toggle" onclick="toggleV5mSound()" class="flex items-center gap-1 text-[9.5px] bg-slate-900 px-2 py-0.5 rounded border border-amber-500/50 text-amber-300 hover:text-white font-bold transition cursor-pointer">
                                        <span id="v5m-sound-icon">🔔</span>
                                        <span id="v5m-sound-label">Audio ON</span>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <button type="button" onclick="fetch5mVolumeFlow(true)" class="px-1.5 py-0.5 rounded-md bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white border border-slate-700 text-[10px] font-bold transition flex items-center gap-1 cursor-pointer" title="Refresh 5M Volume Flow">
                            🔄
                        </button>
                    </div>
                </div>

                {{-- Interactive Canvas Chart Wrapper with Pinned Rail & Scrollable Body --}}
                <div id="v5m-chart-container" class="relative w-full flex items-stretch overflow-hidden bg-[#0a0d14] rounded-lg border border-slate-800/90" style="height: 260px;">
                    <!-- Fixed Y-Axis Scale Rail on Left (Pinned, Never Scrolls Away in Scroll mode) -->
                    <div id="v5m-yaxis-rail" class="w-12 shrink-0 h-full relative select-none border-r border-slate-800/80 bg-[#0a0d14] z-10 block">
                        <canvas id="chart-5m-yaxis" class="w-full h-full block"></canvas>
                    </div>

                    <!-- Horizontally Scrollable Chart Area -->
                    <div id="v5m-chart-scroll-wrapper" class="flex-1 h-full overflow-x-auto overflow-y-hidden custom-scrollbar relative select-none">
                        <div id="v5m-canvas-inner-wrapper" class="h-full relative" style="min-width: 100%;">
                            <canvas id="chart-5m-volume-flow" class="h-full block cursor-crosshair"></canvas>
                            <div id="v5m-chart-tooltip" class="hidden absolute pointer-events-none bg-slate-950/95 border border-slate-700 rounded-lg p-2 text-[10px] font-mono text-slate-200 shadow-xl z-30 space-y-0.5"></div>
                        </div>
                    </div>
                </div>

                {{-- 5-Minute Flow & Events Data Table (User's Favorite Proof Table) --}}
                <div id="v5m-table-container" class="space-y-1">
                    <div class="flex items-center justify-between text-[9.5px] font-bold px-1 text-slate-400 flex-wrap gap-1.5">
                        <span class="uppercase tracking-wider text-slate-400 flex items-center gap-1.5">
                            <span>📋</span> SESSION 5-MIN TAPE FLOW WITH INSTITUTIONAL EVENTS
                            <span id="stealth-radar-badge" class="px-1.5 py-0.5 rounded text-[8px] font-mono font-black bg-emerald-950/60 text-emerald-300 border border-emerald-500/40" title="Hidden & Fake Liquidity Radar Status">RADAR: SCANNING</span>
                            <span id="v5m-sync-status-pill" class="px-1.5 py-0.5 rounded text-[8px] font-mono font-black bg-slate-950 text-slate-400 border border-slate-800" title="Live DB/Stream Sync Status for 5-Min Tape">⏳ SYNCING...</span>
                        </span>
                        <div class="flex items-center gap-1.5 flex-wrap">
                            {{-- Unified Hide Multi-Select Dropdown (Chop, Iceberg, Spoof, Stealth, History) --}}
                            <div id="v5m-hide-popover-wrap" class="relative">
                                <button type="button" id="btn-v5m-hide-menu" onclick="toggleV5mPopover('hide', event)" class="px-2 py-0.5 rounded border border-slate-800 bg-slate-950 text-slate-400 hover:text-white text-[8.5px] font-bold transition cursor-pointer flex items-center gap-1" title="Select event types to hide from the 5M table">
                                    <span>👁️ Hide ▾</span>
                                </button>
                                <div id="v5m-hide-popover" class="hidden absolute right-0 top-full mt-1 w-52 bg-slate-950/95 backdrop-blur-md border border-slate-700 rounded-xl p-2 shadow-2xl z-40 space-y-1.5 text-[10px]">
                                    <div class="font-black text-white uppercase text-[9px] border-b border-slate-800 pb-1">Hide in Table</div>
                                    <label class="flex items-center gap-2 cursor-pointer text-slate-300 hover:text-white">
                                        <input type="checkbox" id="chk-v5m-hide-chop" onchange="toggleV5mHideType('chop', this.checked)" class="accent-indigo-500 w-3.5 h-3.5 cursor-pointer">
                                        <span>🧹 Balanced Chop</span>
                                    </label>
                                    <label class="flex items-center gap-2 cursor-pointer text-cyan-300 hover:text-white">
                                        <input type="checkbox" id="chk-v5m-hide-iceberg" onchange="toggleV5mHideType('iceberg', this.checked)" class="accent-cyan-500 w-3.5 h-3.5 cursor-pointer">
                                        <span>🧊 Iceberg Reload</span>
                                    </label>
                                    <label class="flex items-center gap-2 cursor-pointer text-amber-300 hover:text-white">
                                        <input type="checkbox" id="chk-v5m-hide-spoof" onchange="toggleV5mHideType('spoof', this.checked)" class="accent-amber-500 w-3.5 h-3.5 cursor-pointer">
                                        <span>👻 Spoof Wall Pulled</span>
                                    </label>
                                    <label class="flex items-center gap-2 cursor-pointer text-indigo-300 hover:text-white">
                                        <input type="checkbox" id="chk-v5m-hide-stealth" onchange="toggleV5mHideType('stealth', this.checked)" class="accent-indigo-500 w-3.5 h-3.5 cursor-pointer">
                                        <span>🥷 Stealth Slicing</span>
                                    </label>
                                    <label class="flex items-center gap-2 cursor-pointer text-purple-300 hover:text-white">
                                        <input type="checkbox" id="chk-v5m-hide-history" onchange="toggleV5mHideType('history', this.checked)" class="accent-purple-500 w-3.5 h-3.5 cursor-pointer">
                                        <span>⚡ Vol Coiling / History</span>
                                    </label>
                                </div>
                            </div>
                            {{-- Mini Event & Liquidity Radar Filter --}}
                            <div class="flex items-center gap-1 bg-slate-950 px-1.5 py-0.5 rounded border border-slate-800 text-[8.5px]" title="Filter 5M Tape & Liquidity Radar Rows">
                                <span class="text-slate-500 font-bold uppercase text-[8px]">Filter:</span>
                                <select id="sel-v5m-table-filter" onchange="setV5mTableFilter(this.value)" class="bg-transparent text-cyan-300 font-mono font-bold text-[9px] focus:outline-none cursor-pointer">
                                    <option value="all" class="bg-slate-900 text-slate-200">All Candles</option>
                                    <option value="events_only" class="bg-slate-900 text-amber-300">⚡ Institutional Only</option>
                                    <option value="absorption_only" class="bg-slate-900 text-teal-300">🛡️ Absorptions Only</option>
                                    <option value="liquidity_any" class="bg-slate-900 text-cyan-300">🕵️ Any Liquidity Radar</option>
                                    <option value="spoof_only" class="bg-slate-900 text-amber-300">👻 Spoof Wall Pulled</option>
                                    <option value="iceberg_only" class="bg-slate-900 text-cyan-300">🧊 Iceberg Reload</option>
                                    <option value="stealth_only" class="bg-slate-900 text-indigo-300">🥷 Stealth Slicing</option>
                                    <option value="buy_only" class="bg-slate-900 text-emerald-400">🟢 Buy Dominant</option>
                                    <option value="sell_only" class="bg-slate-900 text-rose-400">🔴 Sell Dominant</option>
                                    <option value="top_only" class="bg-slate-900 text-yellow-300">🏆 Top 5 Ranked</option>
                                </select>
                            </div>
                            <button type="button" onclick="clearStealthRadarAlerts()" class="px-1.5 py-0.5 rounded text-[8px] font-bold bg-slate-950 hover:bg-slate-800 text-slate-400 hover:text-white border border-slate-800 transition cursor-pointer" title="Clear Liquidity Radar alerts">Clear Radar</button>
                            <button type="button" onclick="openAlertModal()" class="px-1.5 py-0.5 rounded text-[8.5px] bg-slate-950 hover:bg-slate-800 text-slate-300 border border-slate-800 transition cursor-pointer" title="Adjust Liquidity Radar Sensitivity">⚙️</button>
                            <span id="v5m-table-count" class="font-mono text-slate-500 font-bold">0 Candles</span>
                        </div>
                    </div>

                    <div class="overflow-x-auto overflow-y-auto max-h-[580px] custom-scrollbar rounded-lg border border-slate-800/80 bg-slate-950/90 select-none">
                        <table class="w-full text-left border-collapse text-sm font-mono">
                            <thead class="sticky top-0 bg-slate-950 text-slate-300 uppercase text-[11px] font-bold border-b border-slate-800 z-10">
                                <tr>
                                    <th class="py-1.5 px-2.5">Window</th>
                                    <th class="py-1.5 px-2.5 text-right text-emerald-400">Market Buy (Ask)</th>
                                    <th class="py-1.5 px-2.5 text-right text-rose-400">Market Sell (Bid)</th>
                                    <th class="py-1.5 px-2.5 text-right">Net Delta</th>
                                    <th class="py-1.5 px-2.5 text-center">Ratio</th>
                                    <th class="py-1.5 px-2.5 text-center text-amber-300">Price Move (OHLC)</th>
                                    <th class="py-1.5 px-2.5">Dominance &amp; Effort vs Result (Absorption)</th>
                                </tr>
                            </thead>
                            <tbody id="v5m-table-body" class="divide-y divide-slate-700/60">
                                <tr>
                                    <td colspan="7" class="py-4 text-center text-slate-500 italic">Syncing 5-minute trade prints...</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            {{-- Instant Sync: Restore Persistent 5M Cockpit Height & Settings with Zero Flicker --}}
            <script>
                (function() {
                    try {
                        const h = localStorage.getItem('order_flow_v5m_height');
                        if (h) {
                            const c = document.getElementById('v5m-chart-container');
                            if (c) c.style.height = h + 'px';
                            const sel = document.getElementById('v5m-height-select');
                            if (sel) sel.value = h;
                        }
                        const thresh = localStorage.getItem('order_flow_v5m_alert_thresh');
                        if (thresh) {
                            const tSel = document.getElementById('sel-v5m-alert-thresh');
                            if (tSel) tSel.value = thresh;
                        }
                        const filter = localStorage.getItem('order_flow_v5m_table_filter');
                        if (filter) {
                            const fSel = document.getElementById('sel-v5m-table-filter');
                            if (fSel) fSel.value = filter;
                        }
                        const sound = localStorage.getItem('order_flow_v5m_sound_enabled');
                        if (sound === 'false') {
                            const icon = document.getElementById('v5m-sound-icon');
                            const label = document.getElementById('v5m-sound-label');
                            const btn = document.getElementById('btn-v5m-sound-toggle');
                            if (icon) icon.textContent = '🔕';
                            if (label) label.textContent = 'Audio Muted';
                            if (btn) btn.className = 'flex items-center gap-1 text-[9px] bg-slate-950 px-2 py-0.5 rounded-lg border border-slate-800 text-slate-500 hover:text-slate-300 font-bold transition cursor-pointer';
                        }
                    } catch(e) {}
                })();
            </script>

            {{-- 3. Top 5 Accumulated Volume Clusters (Price Level Aggregation) --}}
            {{-- 1.6. Session Accumulated Volume Clusters (Top 5 Ask & Top 5 Bid Price Levels) --}}
            <div id="today-clusters-card" class="bg-gradient-to-br from-slate-900 via-slate-900 to-slate-950 border border-slate-800 rounded-xl p-3 shadow-xl space-y-2 relative transition-all duration-200">
                <div class="flex items-center justify-between flex-wrap gap-2 pb-1.5 border-b border-slate-800/80">
                    <div class="flex items-center gap-2">
                        <span class="text-base text-amber-400">🎯</span>
                        <div>
                            <span class="text-[9px] font-black uppercase text-slate-400 tracking-wider block">Price Level Aggregation</span>
                            <h2 class="text-xs sm:text-sm font-black text-white leading-tight flex items-center gap-1.5 flex-wrap">
                                <span>TOP 5 ACCUMULATED VOLUME</span>
                                <span class="px-1.5 py-0.2 rounded text-[9px] font-mono font-bold bg-indigo-500/15 text-indigo-300 border border-indigo-500/30">CLUSTERS</span>
                                <span class="px-1.5 py-0.2 rounded text-[8.5px] font-mono font-bold bg-amber-500/10 text-amber-300 border border-amber-500/30" title="Sum of all executed trades grouped by price level across the session">📊 VOLUME PROFILE</span>
                            </h2>
                        </div>
                    </div>

                    {{-- Controls: View Filter & Collapse Toggle --}}
                    <div class="flex items-center gap-1.5">
                        <div class="flex items-center bg-slate-950 p-0.5 rounded-lg border border-slate-800 text-[9.5px] font-bold">
                            <button type="button" onclick="switchTodayClustersView('both')" id="btn-cluster-view-both" class="px-2 py-0.5 rounded bg-indigo-600 text-white transition cursor-pointer" title="Side-by-Side Top 5 Ask & Bid Clusters">Both</button>
                            <button type="button" onclick="switchTodayClustersView('ask')" id="btn-cluster-view-ask" class="px-2 py-0.5 rounded text-emerald-400 hover:text-white transition cursor-pointer" title="Top 5 Accumulated Ask (Institutional Demand)">Ask (Buys)</button>
                            <button type="button" onclick="switchTodayClustersView('bid')" id="btn-cluster-view-bid" class="px-2 py-0.5 rounded text-rose-400 hover:text-white transition cursor-pointer" title="Top 5 Accumulated Bid (Institutional Supply)">Bid (Sells)</button>
                        </div>
                        <button type="button" onclick="toggleTodayClustersCard()" id="btn-toggle-today-clusters" class="px-1.5 py-0.5 rounded-md bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white border border-slate-700 text-[10px] font-bold transition flex items-center gap-1 cursor-pointer" title="Collapse / Expand Volume Clusters">
                            <span id="today-clusters-toggle-icon">▲</span>
                        </button>
                    </div>
                </div>

                {{-- Live Summary Bar --}}
                <div id="today-clusters-summary-bar" class="flex items-center justify-between text-[10px] font-mono px-2 py-1 rounded bg-slate-950 border border-slate-800/90 gap-2 flex-wrap">
                    <div class="flex items-center gap-1 truncate">
                        <span class="text-slate-500 font-sans text-[8.5px] uppercase font-bold">LTP:</span>
                        <span id="today-clusters-ltp-display" class="font-bold text-cyan-300">₹--</span>
                    </div>
                    <div class="flex items-center gap-1 truncate" title="Nearest Accumulated Volume Cluster vs Live Price">
                        <span class="text-slate-500 font-sans text-[8.5px] uppercase font-bold">Nearest Cluster:</span>
                        <span id="today-clusters-nearest-text" class="font-bold text-amber-300 truncate max-w-[170px]">Calculating...</span>
                    </div>
                    <div class="flex items-center gap-1 text-[9px]">
                        <span class="text-slate-500 font-sans font-bold">BIAS:</span>
                        <span id="today-clusters-bias-badge" class="px-1.5 py-0.2 rounded font-black text-[9px] bg-slate-900 text-slate-400 border border-slate-800">NEUTRAL</span>
                    </div>
                </div>

                {{-- Collapsible Container --}}
                <div id="today-clusters-collapsible" class="transition-all duration-200">
                    <div id="today-clusters-grid" class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-xs font-mono">
                        
                        {{-- Top 5 Accumulated ASK (Green / Buy Clusters) --}}
                        <div id="today-clusters-col-ask" class="bg-slate-950/90 rounded-lg p-2.5 border border-emerald-900/30 flex flex-col justify-between">
                            <div class="flex items-center justify-between pb-1.5 mb-1.5 border-b border-slate-800/80 text-[10px]">
                                <span class="font-extrabold text-emerald-400 flex items-center gap-1.5 tracking-wide truncate">
                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 shrink-0"></span>
                                    <span class="truncate">TOP 5 BUYS (DEMAND)</span>
                                </span>
                                <span class="text-[8.5px] text-slate-400 font-mono shrink-0">vs Live LTP</span>
                            </div>
                            <div class="space-y-1.5 custom-scrollbar max-h-[280px] overflow-y-auto" id="today-clusters-list-ask">
                                <div class="text-slate-500 text-[10px] py-2 text-center italic">Awaiting Ask volume accumulation...</div>
                            </div>
                        </div>

                        {{-- Top 5 Accumulated BID (Red / Sell Clusters) --}}
                        <div id="today-clusters-col-bid" class="bg-slate-950/90 rounded-lg p-2.5 border border-rose-900/30 flex flex-col justify-between">
                            <div class="flex items-center justify-between pb-1.5 mb-1.5 border-b border-slate-800/80 text-[10px]">
                                <span class="font-extrabold text-rose-400 flex items-center gap-1.5 tracking-wide truncate">
                                    <span class="w-1.5 h-1.5 rounded-full bg-rose-400 shrink-0"></span>
                                    <span class="truncate">TOP 5 SELLS (SUPPLY)</span>
                                </span>
                                <span class="text-[8.5px] text-slate-400 font-mono shrink-0">vs Live LTP</span>
                            </div>
                            <div class="space-y-1.5 custom-scrollbar max-h-[280px] overflow-y-auto" id="today-clusters-list-bid">
                                <div class="text-slate-500 text-[10px] py-2 text-center italic">Awaiting Bid volume accumulation...</div>
                            </div>
                        </div>

                    </div>

                    {{-- Real-Time Flow Intelligence Narrative & Strategy Strip below Top 5 --}}
                    <div id="clusters-intel-strip" class="mt-2 p-2 rounded-lg bg-slate-900/90 border border-slate-800 text-xs font-mono space-y-1">
                        <div class="flex items-center justify-between text-[10px] pb-1 border-b border-slate-800/80 flex-wrap gap-1">
                            <span class="font-extrabold text-amber-300 flex items-center gap-1">
                                <span>🧠</span> FLOW INTELLIGENCE SUMMARY
                            </span>
                            <span id="clusters-intel-ratio-tag" class="px-1.5 py-0.2 rounded text-[9px] font-bold bg-slate-800 text-slate-300">--</span>
                        </div>
                        <p id="clusters-intel-summary-text" class="text-[10.5px] text-slate-200 font-sans leading-relaxed">
                            Evaluating price level aggregation...
                        </p>
                    </div>
                </div>
            </div>

            {{-- 3. Highest Traded Qty (Session Volume Footprint) --}}
            {{-- 1.5. Highest Number of ASK & BID QTY Traded So Far (Top 10 Footprint with Time) --}}
            <div id="top-traded-volume-card" class="bg-gradient-to-br from-slate-900 via-slate-900 to-slate-950 border border-slate-800 rounded-xl p-3 shadow-xl space-y-2 relative transition-all duration-200">
                <div class="flex items-center justify-between flex-wrap gap-2 pb-1.5 border-b border-slate-800/80">
                    <div class="flex items-center gap-2">
                        <span class="text-base text-amber-400">🌊</span>
                        <div>
                            <span class="text-[9px] font-black uppercase text-slate-400 tracking-wider block">Session Volume Footprint</span>
                            <h2 class="text-xs sm:text-sm font-black text-white leading-tight flex items-center gap-1.5 flex-wrap">
                                <span>HIGHEST TRADED QTY</span>
                                <span class="px-1.5 py-0.2 rounded text-[9px] font-mono font-bold bg-amber-500/10 text-amber-300 border border-amber-500/30">TOP 10</span>
                                <span class="px-1.5 py-0.2 rounded text-[8.5px] font-mono font-bold bg-emerald-500/15 text-emerald-400 border border-emerald-500/40" title="Every trade print >= 500 Qty is automatically persisted to MySQL database for historical backtesting">💾 DB PERSISTED</span>
                            </h2>
                        </div>
                    </div>

                    {{-- View Switcher (Both / Ask Only / Bid Only), Skip Open Filter & Collapse Button --}}
                    <div class="flex items-center gap-1.5 flex-wrap">
                        {{-- Skip Open Time Filter --}}
                        <div class="flex items-center gap-1 text-[9px] bg-slate-950 px-1.5 py-0.5 rounded-lg border border-slate-800" title="Skip opening minutes (e.g. 09:30 means records start from 09:31)">
                            <span class="text-slate-400 font-bold uppercase text-[8.5px]">Skip Open:</span>
                            <select id="sel-top-traded-skip" onchange="onTopTradedSkipChange(this.value)" class="bg-transparent text-amber-300 font-mono font-bold text-[9.5px] focus:outline-none cursor-pointer">
                                <option value="09:15" class="bg-slate-900 text-slate-200">None (09:15+)</option>
                                <option value="09:20" class="bg-slate-900 text-slate-200">09:20 (Start 09:21)</option>
                                <option value="09:30" selected class="bg-slate-900 text-amber-300">09:30 (Start 09:31)</option>
                                <option value="09:45" class="bg-slate-900 text-slate-200">09:45 (Start 09:46)</option>
                                <option value="10:00" class="bg-slate-900 text-slate-200">10:00 (Start 10:01)</option>
                            </select>
                        </div>

                        <div class="flex items-center bg-slate-950 p-0.5 rounded-lg border border-slate-800 text-[9.5px] font-bold">
                            <button type="button" onclick="switchTopTradedView('both')" id="btn-top-traded-both" class="px-2 py-0.5 rounded bg-indigo-600 text-white transition cursor-pointer" title="Side-by-Side Top 10 Ask & Bid">Both</button>
                            <button type="button" onclick="switchTopTradedView('ask')" id="btn-top-traded-ask" class="px-2 py-0.5 rounded text-emerald-400 hover:text-white transition cursor-pointer" title="Top 10 Ask Traded Qty (Aggressive Buys)">Ask (Buys)</button>
                            <button type="button" onclick="switchTopTradedView('bid')" id="btn-top-traded-bid" class="px-2 py-0.5 rounded text-rose-400 hover:text-white transition cursor-pointer" title="Top 10 Bid Traded Qty (Aggressive Sells)">Bid (Sells)</button>
                        </div>
                        <button type="button" onclick="cleanCorruptedTrades(true)" id="btn-clean-outliers" class="px-1.5 py-0.5 rounded-md bg-slate-800 hover:bg-slate-700 text-slate-400 hover:text-amber-300 border border-slate-700 text-[10px] font-bold transition flex items-center gap-1 cursor-pointer" title="Clean / purge network disconnect volume outliers">
                            <span>🧹</span>
                        </button>
                        <button type="button" onclick="toggleTopTradedCard()" id="btn-toggle-top-traded" class="px-1.5 py-0.5 rounded-md bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white border border-slate-700 text-[10px] font-bold transition flex items-center gap-1 cursor-pointer" title="Collapse / Expand Top Traded Qty">
                            <span id="top-traded-toggle-icon">▲</span>
                        </button>
                    </div>
                </div>

                {{-- Summary Pill Bar --}}
                <div id="top-traded-summary-bar" class="flex items-center justify-between text-[10px] font-mono px-2 py-1 rounded bg-slate-950 border border-slate-800/90 gap-2">
                    <div class="flex items-center gap-1.5 truncate">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-400"></span>
                        <span class="text-slate-400 font-sans text-[9px] uppercase font-bold">Peak Ask:</span>
                        <span id="top-traded-peak-ask" class="text-emerald-300 font-bold">--</span>
                    </div>
                    <div class="flex items-center gap-1.5 truncate">
                        <span class="w-1.5 h-1.5 rounded-full bg-rose-400"></span>
                        <span class="text-slate-400 font-sans text-[9px] uppercase font-bold">Peak Bid:</span>
                        <span id="top-traded-peak-bid" class="text-rose-300 font-bold">--</span>
                    </div>
                    <div class="flex items-center gap-1 text-[9px]">
                        <span class="text-slate-500 font-sans font-bold">BIAS:</span>
                        <span id="top-traded-bias-pill" class="px-1 py-0.2 rounded font-black text-[9px] bg-slate-900 text-slate-400">NEUTRAL</span>
                    </div>
                </div>

                {{-- Collapsible Container --}}
                <div id="top-traded-collapsible" class="transition-all duration-200">
                    {{-- Grid for Top 10 Ask & Top 10 Bid --}}
                    <div id="top-traded-grid" class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-xs font-mono">
                        
                        {{-- Top 10 ASK QTY Traded (Green / Aggressive Buy) --}}
                        <div id="col-top-traded-ask" class="bg-slate-950/90 rounded-lg p-2 border border-emerald-900/30 flex flex-col justify-between">
                            <div class="flex items-center justify-between pb-1 mb-1 border-b border-slate-800/80 text-[10px]">
                                <span class="font-bold text-emerald-400 flex items-center gap-1">
                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-400"></span>
                                    <span>TOP 10 ASK (BUY TRADES)</span>
                                </span>
                                <span class="text-[9px] text-slate-500">Lifting Offer</span>
                            </div>
                            <div class="space-y-1 custom-scrollbar max-h-[220px] overflow-y-auto" id="list-top-traded-ask">
                                <div class="text-slate-500 text-[10px] py-3 text-center italic">Awaiting Ask volume prints...</div>
                            </div>
                        </div>

                        {{-- Top 10 BID QTY Traded (Red / Aggressive Sell) --}}
                        <div id="col-top-traded-bid" class="bg-slate-950/90 rounded-lg p-2 border border-rose-900/30 flex flex-col justify-between">
                            <div class="flex items-center justify-between pb-1 mb-1 border-b border-slate-800/80 text-[10px]">
                                <span class="font-bold text-rose-400 flex items-center gap-1">
                                    <span class="w-1.5 h-1.5 rounded-full bg-rose-400"></span>
                                    <span>TOP 10 BID (SELL TRADES)</span>
                                </span>
                                <span class="text-[9px] text-slate-500">Hitting Bid</span>
                            </div>
                            <div class="space-y-1 custom-scrollbar max-h-[220px] overflow-y-auto" id="list-top-traded-bid">
                                <div class="text-slate-500 text-[10px] py-3 text-center italic">Awaiting Bid volume prints...</div>
                            </div>
                        </div>

                    </div>
                </div>
            </div>

            {{-- Instant Sync: Restore Persistent Collapse State for Clusters & Top Traded --}}
            <script>
                (function() {
                    try {
                        if (localStorage.getItem('order_flow_today_clusters_collapsed') === 'true') {
                            const c = document.getElementById('today-clusters-collapsible');
                            if (c) c.classList.add('hidden');
                            const i = document.getElementById('today-clusters-toggle-icon');
                            if (i) i.textContent = '▼';
                        }
                        if (localStorage.getItem('order_flow_top_traded_collapsed') === 'true') {
                            const c = document.getElementById('top-traded-collapsible');
                            if (c) c.classList.add('hidden');
                            const i = document.getElementById('top-traded-toggle-icon');
                            if (i) i.textContent = '▼';
                        }
                    } catch(e) {}
                })();
            </script>

        </div>

        {{-- Hidden legacy placeholder for colSignals so no JS throws error --}}
        <div id="col-signals-container" class="hidden"></div>
    </div>

    {{-- ════════════════════════ LOWER SECTION: SECONDARY INTELLIGENCE & DIAGNOSTICS DRAWER ════════════════════════ --}}
    <div id="fullwidth-secondary-container" class="w-full space-y-2.5 mt-2.5">
        {{-- Single Collapsible Drawer for Secondary Sections --}}
        <div id="secondary-intel-drawer" class="bg-slate-900/60 border border-slate-800/80 rounded-xl p-2.5 shadow-lg space-y-2.5">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <span class="text-sm">🔍</span>
                        <span class="text-xs font-bold text-slate-300">SECONDARY INTELLIGENCE &amp; DIAGNOSTICS</span>
                        <span class="text-[9px] text-slate-500 font-mono hidden sm:inline">(15-30M Forecast, Prev Day Anchors, Confluence Scanner, 6-Engine)</span>
                    </div>
                    <button type="button" onclick="toggleSecondaryIntelDrawer()" id="btn-toggle-secondary-intel" class="px-2.5 py-1 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white border border-slate-700 text-[10px] font-bold transition flex items-center gap-1.5 cursor-pointer shadow-xs">
                        <span id="secondary-intel-toggle-text">Show Sections</span>
                        <span id="secondary-intel-toggle-icon">▼</span>
                    </button>
                </div>

                <div id="secondary-intel-body" class="hidden space-y-2.5 pt-2 border-t border-slate-800/80">
                    {{-- 1. INSTITUTIONAL ORDER FLOW INTELLIGENCE & PREDICTIVE RADAR (TOP PRIORITY) --}}
            <div id="flow-intelligence-card" class="bg-gradient-to-br from-slate-900 via-slate-900 to-slate-950 border border-slate-800 rounded-xl p-3 shadow-xl space-y-2.5 relative overflow-hidden transition-all duration-200">
                
                {{-- Header with Bias Badge, Conviction Score, Noise Calibration Toggle & 0Click Desk --}}
                <div class="flex items-center justify-between border-b border-slate-800/80 pb-2 flex-wrap gap-2">
                    <div class="flex items-center gap-2">
                        <span class="text-base text-cyan-400">🧠</span>
                        <div>
                            <span class="text-[9px] font-black uppercase text-slate-400 tracking-wider block">Order Flow Brain · Predictive Radar</span>
                            <h2 class="text-xs sm:text-sm font-black text-white leading-tight flex items-center gap-1.5 flex-wrap">
                                <span>FLOW INTELLIGENCE &amp; 15-30M FORECAST</span>
                            </h2>
                        </div>
                    </div>
                    <div class="flex items-center gap-1.5 flex-wrap">
                        <span id="flow-intel-timestamp" class="px-1.5 py-0.5 rounded text-[9px] font-mono text-slate-400 bg-slate-950 border border-slate-800" title="Last State Update Timestamp">⏱️ LIVE</span>
                        <span id="flow-intel-conviction-pill" class="px-2 py-0.5 rounded-full text-[9.5px] font-black bg-emerald-500/20 text-emerald-300 border border-emerald-500/40">🟢 80% BULLISH SQUEEZE</span>
                        <span id="of-regime-pill" class="px-2 py-0.5 rounded-full text-[9.5px] font-black bg-slate-800 text-slate-300 border border-slate-700" title="3-Way Strategy Regime (Directional / Long Straddle / Short Vol)">REGIME: --</span>
                        <span id="of-gex-straddle-pill" class="px-2 py-0.5 rounded-full text-[9px] font-bold bg-slate-950 text-slate-300 border border-slate-800" title="Net GEX Sign + ATM Straddle vs 5-EMA">GEX: -- · Straddle: --</span>
                        <span id="of-top3-pill" class="px-2 py-0.5 rounded-full text-[9px] font-bold bg-slate-950 text-slate-300 border border-slate-800" title="Top-3 Heavyweights (HDFC, ICICI, Reliance)">Top-3: --</span>
                        <button type="button" onclick="toggleFlowCalibrationDrawer()" id="btn-flow-calibration-toggle" class="px-2 py-0.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 font-bold text-[10px] border border-slate-700 transition cursor-pointer flex items-center gap-1" title="Adjust Win Probability Threshold (70%, 80%, 90%), Whale Size, and Audio Alarm">
                            <span>⚙️</span>
                            <span id="flow-calib-btn-label">Alarm: 80%</span>
                        </button>
                        <a href="{{ route('nifty.option.trader') }}" target="_blank" class="px-2 py-0.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-[10px] flex items-center gap-1 transition shadow-xs" title="Open NIFTY Option Trader Execution Desk in a new tab">
                            <span>🎯 0Click Desk</span>
                        </a>
                    </div>
                </div>

                {{-- Interactive Calibration & Noise Filter Drawer (Collapsible) --}}
                <div id="flow-calibration-drawer" class="hidden p-2.5 rounded-xl bg-slate-950 border border-slate-800 space-y-2 text-xs transition-all duration-200">
                    <div class="flex items-center justify-between pb-1 border-b border-slate-800/80">
                        <span class="font-extrabold text-[10px] uppercase text-amber-300 tracking-wider flex items-center gap-1">
                            <span>⚙️</span> NOISE CALIBRATION &amp; PERSISTENT ALARM SETTINGS
                        </span>
                        <button type="button" onclick="toggleFlowCalibrationDrawer()" class="text-slate-400 hover:text-white text-xs cursor-pointer">✕ Close</button>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-[10px]">
                        {{-- 1. Win Probability Alarm Threshold (70%, 80%, 90%, Mute) --}}
                        <div class="space-y-1">
                            <span class="text-slate-400 font-bold block">1. Alarm Conviction Threshold (Nifty MTF 80% Rule):</span>
                            <div class="flex items-center gap-1">
                                <button type="button" onclick="setFlowAlarmThreshold(70)" id="btn-thresh-70" class="px-2 py-0.5 rounded bg-slate-800 text-slate-300 hover:text-white font-bold transition cursor-pointer">70%</button>
                                <button type="button" onclick="setFlowAlarmThreshold(80)" id="btn-thresh-80" class="px-2 py-0.5 rounded bg-emerald-600 text-white font-black transition cursor-pointer">⭐ 80% Rec</button>
                                <button type="button" onclick="setFlowAlarmThreshold(90)" id="btn-thresh-90" class="px-2 py-0.5 rounded bg-slate-800 text-slate-300 hover:text-white font-bold transition cursor-pointer">90% Strict</button>
                                <button type="button" onclick="setFlowAlarmThreshold(0)"  id="btn-thresh-0"  class="px-2 py-0.5 rounded bg-slate-800 text-slate-400 hover:text-white font-bold transition cursor-pointer">🔕 Mute</button>
                            </div>
                            <span class="text-[8.5px] text-slate-500 block leading-tight">Continuous ringing alarm triggers and stops only when acknowledged.</span>
                        </div>

                        {{-- 2. Dominance Ratio Threshold --}}
                        <div class="space-y-1">
                            <span class="text-slate-400 font-bold block">2. Buyer / Seller Dominance Threshold:</span>
                            <div class="flex items-center gap-1">
                                <button type="button" onclick="setFlowDominanceThreshold(2.0)" id="btn-dom-20" class="px-2 py-0.5 rounded bg-slate-800 text-slate-300 font-bold transition cursor-pointer">2.0x</button>
                                <button type="button" onclick="setFlowDominanceThreshold(2.5)" id="btn-dom-25" class="px-2 py-0.5 rounded bg-cyan-600 text-white font-black transition cursor-pointer">⭐ 2.5x (80%)</button>
                                <button type="button" onclick="setFlowDominanceThreshold(3.5)" id="btn-dom-35" class="px-2 py-0.5 rounded bg-slate-800 text-slate-300 font-bold transition cursor-pointer">3.5x Mega</button>
                            </div>
                            <span class="text-[8.5px] text-slate-500 block leading-tight">Requires institutional volume dominance before validating trend.</span>
                        </div>

                        {{-- 3. Whale Order Cutoff Qty --}}
                        <div class="space-y-1">
                            <span class="text-slate-400 font-bold block">3. Single Whale Block Cutoff:</span>
                            <div class="flex items-center gap-1">
                                <button type="button" onclick="setFlowWhaleThreshold(5000)"  id="btn-whale-5k"  class="px-2 py-0.5 rounded bg-slate-800 text-slate-300 font-bold transition cursor-pointer">5,000 Qty</button>
                                <button type="button" onclick="setFlowWhaleThreshold(8000)"  id="btn-whale-8k"  class="px-2 py-0.5 rounded bg-amber-600 text-white font-black transition cursor-pointer">⭐ 8,000 Qty</button>
                                <button type="button" onclick="setFlowWhaleThreshold(15000)" id="btn-whale-15k" class="px-2 py-0.5 rounded bg-slate-800 text-slate-300 font-bold transition cursor-pointer">15,000 Qty</button>
                            </div>
                            <span class="text-[8.5px] text-slate-500 block leading-tight">Filters retail noise; only alerts on bona fide institutional strikes.</span>
                        </div>

                        {{-- 4. Audio Sound Profile & Test Sound --}}
                        <div class="space-y-1">
                            <span class="text-slate-400 font-bold block">4. Synthesized Audio Tone:</span>
                            <div class="flex items-center gap-1">
                                <select id="flow-sound-profile-select" onchange="setFlowAlarmSound(this.value)" class="bg-slate-900 text-slate-200 text-[10px] rounded px-1.5 py-0.5 border border-slate-700 focus:outline-none">
                                    <option value="radar" selected>📡 Radar Sonar (Default)</option>
                                    <option value="crystal">🔔 Crystal Chime</option>
                                    <option value="laser">⚡ Cyber Laser</option>
                                    <option value="marimba">🎶 Warm Marimba</option>
                                </select>
                                <button type="button" onclick="testFlowAlarmSound()" class="px-2 py-0.5 rounded bg-slate-800 hover:bg-slate-700 text-amber-300 font-bold transition cursor-pointer" title="Test Alert Ringing Tone">
                                    ▶ Test Tone
                                </button>
                            </div>
                            <span class="text-[8.5px] text-slate-500 block leading-tight">Web Audio API synthesized tone. Zero external MP3 downloads.</span>
                        </div>
                    </div>
                </div>

                {{-- Section 1: 15–30M Predictive Target Trajectory & Trade State Guard (Hero Box) --}}
                <div class="p-2.5 rounded-xl bg-gradient-to-r from-slate-950 via-slate-900 to-slate-950 border border-slate-800 shadow-inner space-y-2">
                    <div class="flex items-center justify-between text-[9px] font-bold uppercase tracking-wider flex-wrap gap-1">
                        <span class="text-amber-300 flex items-center gap-1">
                            <span>🔮</span> 15–30M PREDICTIVE OUTLOOK &amp; TARGET TRAJECTORY
                        </span>
                        <div class="flex items-center gap-1.5">
                            <span id="flow-trade-state-guard" class="px-1.5 py-0.2 rounded text-[8.5px] font-black uppercase bg-emerald-500/20 text-emerald-300 border border-emerald-500/40">🟢 FRESH TRIGGER</span>
                            <span class="text-slate-400 font-mono text-[8.5px]">Horizon: 15–25 mins</span>
                        </div>
                    </div>

                    {{-- Visual Trajectory Pipeline: Current ➔ Target 1 ➔ Target 2 --}}
                    <div class="p-2 rounded-lg bg-slate-950 border border-slate-800/90 flex items-center justify-between gap-1 text-center font-mono">
                        <div class="flex-1">
                            <span class="text-[8px] uppercase font-bold text-slate-400 block font-sans">Current Spot</span>
                            <span id="flow-traj-current" class="text-xs sm:text-sm font-black text-white block mt-0.5">₹--</span>
                            <span id="flow-traj-current-sub" class="text-[8px] text-slate-500 font-sans block truncate">Waiting LTP</span>
                        </div>
                        <span class="text-slate-600 font-bold text-xs shrink-0">──►</span>
                        <div class="flex-1">
                            <span class="text-[8px] uppercase font-bold text-emerald-400 block font-sans">Target 1 (Magnet)</span>
                            <span id="flow-traj-t1" class="text-xs sm:text-sm font-black text-emerald-300 block mt-0.5">₹--</span>
                            <span id="flow-traj-t1-sub" class="text-[8px] text-emerald-400/80 font-sans block truncate">TD RES Wall</span>
                        </div>
                        <span class="text-slate-600 font-bold text-xs shrink-0">──►</span>
                        <div class="flex-1">
                            <span class="text-[8px] uppercase font-bold text-cyan-400 block font-sans">Target 2 (Squeeze)</span>
                            <span id="flow-traj-t2" class="text-xs sm:text-sm font-black text-cyan-300 block mt-0.5">₹--</span>
                            <span id="flow-traj-t2-sub" class="text-[8px] text-cyan-400/80 font-sans block truncate">Air Pocket Peak</span>
                        </div>
                    </div>

                    {{-- Concrete Stop Loss & Invalidation Bar --}}
                    <div class="flex items-center justify-between text-[9.5px] px-2 py-1 rounded-lg bg-slate-950/80 border border-slate-800 font-mono flex-wrap gap-1">
                        <div class="flex items-center gap-1.5">
                            <span class="text-rose-400 font-bold">🛑 Concrete Spot SL:</span>
                            <span id="flow-concrete-sl" class="font-black text-rose-300 font-mono">₹--</span>
                            <span id="flow-concrete-sl-desc" class="text-slate-500 font-sans text-[8.5px]">(Behind Institutional Floor)</span>
                        </div>
                        <div class="flex items-center gap-1 text-[8.5px] text-slate-400 font-sans">
                            <span>Thesis Invalidation:</span>
                            <span id="flow-invalidation-rule" class="text-rose-400 font-mono">5M Close Below SL</span>
                        </div>
                    </div>
                </div>

                {{-- Section 2: Institutional S/R Matrix (Today & Yesterday Volume Anchors) --}}
                <div class="p-2 rounded-xl bg-slate-950 border border-slate-800/90 space-y-1.5">
                    <div class="flex items-center justify-between text-[9px] font-bold uppercase tracking-wider text-slate-400">
                        <span class="flex items-center gap-1 text-amber-400"><span>⚓</span> Master Institutional Anchors (Today &amp; Yesterday Top #1 Clusters)</span>
                        <span id="flow-regime-badge" class="px-1.5 py-0.2 rounded text-[8.5px] font-black bg-emerald-500/15 text-emerald-300 border border-emerald-500/30">ABOVE TD SUP</span>
                    </div>

                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-1.5 text-center font-mono">
                        {{-- TD SUP --}}
                        <div class="p-1.5 rounded-lg bg-slate-900 border border-slate-800/90" title="Today's #1 Ask (Institutional Demand Support)">
                            <span class="text-[8px] uppercase font-bold text-emerald-400 block font-sans">🟢 TD SUP (Today)</span>
                            <span id="flow-matrix-td-sup" class="text-[11px] font-black text-emerald-300 block truncate mt-0.5">₹--</span>
                            <span id="flow-matrix-td-sup-stat" class="text-[8px] text-slate-400 block truncate">--</span>
                        </div>

                        {{-- TD RES --}}
                        <div class="p-1.5 rounded-lg bg-slate-900 border border-slate-800/90" title="Today's #1 Bid (Institutional Supply Resistance)">
                            <span class="text-[8px] uppercase font-bold text-rose-400 block font-sans">🔴 TD RES (Today)</span>
                            <span id="flow-matrix-td-res" class="text-[11px] font-black text-rose-300 block truncate mt-0.5">₹--</span>
                            <span id="flow-matrix-td-res-stat" class="text-[8px] text-slate-400 block truncate">--</span>
                        </div>

                        {{-- YD SUP --}}
                        <div class="p-1.5 rounded-lg bg-slate-900 border border-slate-800/90" title="Yesterday's Primary Demand Floor Anchor">
                            <span class="text-[8px] uppercase font-bold text-emerald-400/80 block font-sans">🟢 YD SUP (Yday)</span>
                            <span id="flow-matrix-yd-sup" class="text-[11px] font-black text-emerald-400 block truncate mt-0.5">₹--</span>
                            <span id="flow-matrix-yd-sup-stat" class="text-[8px] text-slate-400 block truncate">--</span>
                        </div>

                        {{-- YD RES --}}
                        <div class="p-1.5 rounded-lg bg-slate-900 border border-slate-800/90" title="Yesterday's Primary Supply Ceiling Anchor">
                            <span class="text-[8px] uppercase font-bold text-rose-400/80 block font-sans">🔴 YD RES (Yday)</span>
                            <span id="flow-matrix-yd-res" class="text-[11px] font-black text-rose-400 block truncate mt-0.5">₹--</span>
                            <span id="flow-matrix-yd-res-stat" class="text-[8px] text-slate-400 block truncate">--</span>
                        </div>
                    </div>
                </div>

                {{-- Section 3: Live Microstructure & Tape Dynamics (Whale Tracker & Herd / FOMO Radar) --}}
                <div class="p-2.5 rounded-xl bg-slate-950/90 border border-slate-800 space-y-2 text-xs">
                    <div class="flex items-center justify-between text-[9px] font-bold uppercase tracking-wider text-slate-400">
                        <span class="text-cyan-400 flex items-center gap-1"><span>🌊</span> Live Tape Dynamics: Whales &amp; Herd Velocity</span>
                        <div class="flex items-center gap-1 font-mono text-[8.5px]">
                            <span id="flow-net-aggressive-tag" class="px-1.5 py-0.2 rounded bg-slate-900 text-emerald-300 border border-slate-800">+0k Net</span>
                            <span id="flow-dominance-ratio-tag" class="px-1.5 py-0.2 rounded bg-slate-900 text-cyan-300 border border-slate-800">1.00x Dom</span>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-[10.5px]">
                        {{-- Whale Tracker: Taking the Ride vs Sunk in Ship --}}
                        <div class="p-2 rounded-lg bg-slate-900/90 border border-slate-800 space-y-1">
                            <div class="flex items-center justify-between">
                                <span class="font-extrabold text-[9.5px] uppercase text-amber-300 flex items-center gap-1">
                                    <span>🐋</span> Whale Tracker
                                </span>
                                <span id="flow-whale-time" class="text-[8.5px] text-slate-500 font-mono">--:--:--</span>
                            </div>
                            <div id="flow-whale-details" class="text-[10px] text-slate-300 font-sans leading-tight">
                                Scanning tape for &ge;8,000 qty single block orders...
                            </div>
                        </div>

                        {{-- Herd / FOMO Radar: FOMO Breakout vs Blow-off Exhaustion vs Panic Flush --}}
                        <div class="p-2 rounded-lg bg-slate-900/90 border border-slate-800 space-y-1">
                            <div class="flex items-center justify-between">
                                <span class="font-extrabold text-[9.5px] uppercase text-cyan-300 flex items-center gap-1">
                                    <span>🔥</span> FOMO &amp; Herd Radar
                                </span>
                                <span id="flow-fomo-time" class="text-[8.5px] text-slate-500 font-mono">--:--:--</span>
                            </div>
                            <div id="flow-fomo-details" class="text-[10px] text-slate-300 font-sans leading-tight">
                                Monitoring for rapid &ge;3 cluster prints in tight 2-pt window...
                            </div>
                        </div>
                    </div>

                    {{-- Microstructure Boosters: Iceberg Reloads & Frictionless Air Pocket Voids --}}
                    <div id="flow-micro-tags" class="flex items-center gap-1.5 flex-wrap text-[9px] font-mono">
                        <span id="flow-tag-iceberg" class="px-2 py-0.5 rounded bg-slate-900 text-slate-400 border border-slate-800">🧊 Iceberg: Monitoring</span>
                        <span id="flow-tag-airpocket" class="px-2 py-0.5 rounded bg-slate-900 text-slate-400 border border-slate-800">⚡ Air Pocket: Calibrated</span>
                        <span id="flow-tag-clock" class="px-2 py-0.5 rounded bg-slate-900 text-slate-400 border border-slate-800">🕒 Session Clock: Active</span>
                    </div>
                </div>

                {{-- Section 4: The 3-Timeline Story (Past ➔ Present ➔ Future Narrative) --}}
                <div class="p-2.5 rounded-xl bg-slate-950/80 border border-slate-800/90 space-y-1.5">
                    <span class="text-[9px] font-bold text-slate-400 uppercase tracking-wider block">
                        📖 The 3-Timeline Story (What Happened ➔ What Is Happening ➔ Next 15–30M Forecast)
                    </span>
                    <div class="space-y-1 text-[10.5px] font-sans leading-relaxed">
                        <p id="flow-story-past" class="text-slate-400">
                            <strong class="text-slate-300">⏳ Past (Last 30m):</strong> Aggregating session trade prints...
                        </p>
                        <p id="flow-story-present" class="text-slate-300">
                            <strong class="text-cyan-300">⚡ Present (Right Now):</strong> Synchronizing 30-depth order book...
                        </p>
                        <p id="flow-story-future" class="text-emerald-300">
                            <strong class="text-amber-300">🎯 Future (Next 15–30M):</strong> Synthesizing institutional trajectory...
                        </p>
                    </div>
                </div>

                {{-- Section 5: Actionable Trade Playbook (Option Selling 80% vs Momentum Buying) --}}
                <div class="p-2.5 rounded-xl bg-slate-950 border border-slate-800 space-y-1.5">
                    <div class="flex items-center justify-between text-[9.5px] font-bold uppercase tracking-wider">
                        <span class="text-amber-400 flex items-center gap-1"><span>🎯</span> Actionable Playbook (Options Trader Mode)</span>
                        <span class="text-slate-500 font-sans text-[8.5px]">Calibrated to 30-Depth &amp; S/R Anchors</span>
                    </div>

                    <div class="space-y-1 text-[10.5px] font-sans">
                        <div class="flex items-start gap-1.5 text-slate-300">
                            <span class="px-1.5 py-0.2 rounded text-[8px] font-extrabold uppercase bg-indigo-500/20 text-indigo-300 border border-indigo-500/40 shrink-0 mt-0.5">80% SELLING</span>
                            <span id="flow-intel-playbook-sell" class="leading-tight">Awaiting setup...</span>
                        </div>
                        <div class="flex items-start gap-1.5 text-slate-300">
                            <span class="px-1.5 py-0.2 rounded text-[8px] font-extrabold uppercase bg-fuchsia-500/20 text-fuchsia-300 border border-fuchsia-500/40 shrink-0 mt-0.5">MOMENTUM BUY</span>
                            <span id="flow-intel-playbook-buy" class="leading-tight">Awaiting setup...</span>
                        </div>
                    </div>
                </div>

                {{-- Section 6: Click-to-Inspect Institutional Event Journal (Historical Timeline & Backtesting) --}}
                <div class="p-2 rounded-xl bg-slate-950 border border-slate-800 space-y-1.5">
                    <div class="flex items-center justify-between text-[9px] font-bold uppercase tracking-wider">
                        <span class="text-slate-400 flex items-center gap-1">
                            <span>📜</span> Institutional Event Journal &amp; State History
                        </span>
                        <div class="flex items-center gap-1">
                            <span id="flow-journal-count" class="px-1.5 py-0.2 rounded text-[8.5px] font-mono bg-slate-900 text-slate-400 border border-slate-800">0 Events</span>
                            <button type="button" onclick="toggleFlowJournalTable()" id="btn-toggle-flow-journal" class="px-1.5 py-0.2 rounded bg-slate-800 hover:bg-slate-700 text-slate-300 text-[8.5px] font-bold transition cursor-pointer">
                                Show Journal ▼
                            </button>
                        </div>
                    </div>

                    {{-- Collapsible Event Journal Table --}}
                    <div id="flow-journal-container" class="hidden overflow-x-auto max-h-48 custom-scrollbar border-t border-slate-800/80 pt-1">
                        <table class="w-full text-left text-[9.5px] font-mono">
                            <thead class="text-slate-500 uppercase text-[8px] border-b border-slate-800 sticky top-0 bg-slate-950">
                                <tr>
                                    <th class="py-1 px-1.5">Time</th>
                                    <th class="py-1 px-1.5">Event</th>
                                    <th class="py-1 px-1.5">Price &amp; Qty</th>
                                    <th class="py-1 px-1.5">Score</th>
                                    <th class="py-1 px-1.5">Action</th>
                                    <th class="py-1 px-1.5 text-right">Inspect</th>
                                </tr>
                            </thead>
                            <tbody id="flow-journal-tbody" class="divide-y divide-slate-900">
                                <tr>
                                    <td colspan="6" class="py-3 text-center text-slate-500 italic font-sans text-[9px]">
                                        Listening for institutional whale strikes, FOMO cascades &amp; prediction triggers...
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

            </div>

                    {{-- 0B. Previous Day Institutional Anchors (Top 5 Ask & Bid Traded Volumes vs Live Stream Price) --}}
            <div class="bg-slate-900 border border-slate-800 rounded-xl p-3 shadow-xl space-y-2.5" id="pd-anchors-card">
                {{-- Card Header --}}
                <div class="flex items-center justify-between flex-wrap gap-1.5 pb-2 border-b border-slate-800/80">
                    <div class="flex items-center gap-1.5">
                        <span class="text-amber-400 text-sm">⚓</span>
                        <div>
                            <span class="text-[9px] font-black uppercase text-slate-400 tracking-wider block">Institutional Memory</span>
                            <h3 class="text-xs font-black text-white leading-tight flex items-center gap-1.5">
                                <span>PREV DAY TOP 5 ANCHORS</span>
                                <span class="px-1.5 py-0.2 rounded text-[8.5px] font-mono font-bold bg-indigo-500/15 text-indigo-300 border border-indigo-500/30" id="pd-anchors-date-badge" title="Reference Previous Trading Day">{{ \Carbon\Carbon::parse($prevTradingDate ?? now())->format('d-M') }}</span>
                            </h3>
                        </div>
                    </div>

                    {{-- Controls: View Filter & Collapse Toggle --}}
                    <div class="flex items-center gap-1">
                        <div class="flex items-center bg-slate-950 p-0.5 rounded-lg border border-slate-800 text-[9px] font-bold">
                            <button type="button" onclick="switchPdAnchorsView('both')" id="btn-pd-view-both" class="px-1.5 py-0.5 rounded bg-indigo-600 text-white transition cursor-pointer" title="Show Both Ask & Bid Anchors">Both</button>
                            <button type="button" onclick="switchPdAnchorsView('ask')" id="btn-pd-view-ask" class="px-1.5 py-0.5 rounded text-emerald-400 hover:text-white transition cursor-pointer" title="Top 5 Ask Anchors (Institutional Demand)">Ask</button>
                            <button type="button" onclick="switchPdAnchorsView('bid')" id="btn-pd-view-bid" class="px-1.5 py-0.5 rounded text-rose-400 hover:text-white transition cursor-pointer" title="Top 5 Bid Anchors (Institutional Supply)">Bid</button>
                        </div>
                        <button type="button" onclick="togglePdAnchorsCard()" id="btn-toggle-pd-anchors" class="px-1.5 py-0.5 rounded-md bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white border border-slate-700 text-[10px] font-bold transition flex items-center gap-1 cursor-pointer" title="Hide / Show Previous Day Anchors">
                            <span id="pd-anchors-toggle-icon">▲</span>
                        </button>
                    </div>
                </div>

                {{-- Collapsible Content Body --}}
                <div id="pd-anchors-body" class="space-y-2 transition-all duration-200">
                    {{-- Live Proximity Summary Bar --}}
                    <div class="flex items-center justify-between text-[9.5px] font-mono px-2 py-1 rounded-lg bg-slate-950 border border-slate-800/90 gap-1.5">
                        <div class="flex items-center gap-1 truncate">
                            <span class="text-slate-500 font-sans text-[8.5px] uppercase font-bold">LTP:</span>
                            <span id="pd-live-ltp-display" class="font-bold text-cyan-300">₹--</span>
                        </div>
                        <div class="flex items-center gap-1 truncate" title="Nearest Prev Day Institutional Volume Cluster">
                            <span class="text-slate-500 font-sans text-[8.5px] uppercase font-bold">Nearest:</span>
                            <span id="pd-nearest-anchor-text" class="font-bold text-amber-300 truncate max-w-[120px]">Calculating...</span>
                        </div>
                        <span id="pd-regime-status-badge" class="px-1.5 py-0.2 rounded font-black text-[8px] bg-slate-900 text-slate-400 border border-slate-800 shrink-0">SCANNING</span>
                    </div>

                    {{-- Two Sub-Panels: Top 5 Ask (Demand) & Top 5 Bid (Supply) --}}
                    <div id="pd-anchors-grid" class="space-y-2 text-xs font-mono">
                        
                        {{-- 1. Top 5 ASK Anchors (Institutional Buying / Demand Zones) --}}
                        <div id="pd-col-ask" class="bg-slate-950/90 rounded-lg p-2.5 border border-emerald-900/30 space-y-1.5">
                            <div class="flex items-center justify-between pb-1.5 mb-1.5 border-b border-slate-800/80 text-[10px]">
                                <span class="font-extrabold text-emerald-400 flex items-center gap-1.5 tracking-wide truncate">
                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 shrink-0"></span>
                                    <span class="truncate">TOP 5 PREV BUYS (DEMAND)</span>
                                </span>
                                <span class="text-[8.5px] text-slate-400 font-mono shrink-0">vs Live LTP</span>
                            </div>

                            {{-- Rows Container --}}
                            <div class="space-y-1.5 custom-scrollbar max-h-[280px] overflow-y-auto" id="pd-list-ask">
                                <div class="text-slate-500 text-[10px] py-2 text-center italic">Awaiting Prev Day Ask prints...</div>
                            </div>
                        </div>

                        {{-- 2. Top 5 BID Anchors (Institutional Selling / Supply Zones) --}}
                        <div id="pd-col-bid" class="bg-slate-950/90 rounded-lg p-2.5 border border-rose-900/30 space-y-1.5">
                            <div class="flex items-center justify-between pb-1.5 mb-1.5 border-b border-slate-800/80 text-[10px]">
                                <span class="font-extrabold text-rose-400 flex items-center gap-1.5 tracking-wide truncate">
                                    <span class="w-1.5 h-1.5 rounded-full bg-rose-400 shrink-0"></span>
                                    <span class="truncate">TOP 5 PREV SELLS (SUPPLY)</span>
                                </span>
                                <span class="text-[8.5px] text-slate-400 font-mono shrink-0">vs Live LTP</span>
                            </div>

                            {{-- Rows Container --}}
                            <div class="space-y-1.5 custom-scrollbar max-h-[280px] overflow-y-auto" id="pd-list-bid">
                                <div class="text-slate-500 text-[10px] py-2 text-center italic">Awaiting Prev Day Bid prints...</div>
                            </div>
                        </div>

                    </div>
                </div>
            </div>

                    {{-- 1. Real-Time High Probability Confluence Scanner (Moved Below Prev Day Anchors) --}}
            <div id="top-recommendation-card" class="bg-gradient-to-br from-slate-900 via-slate-900 to-slate-950 border border-slate-800 rounded-xl p-3 shadow-xl relative overflow-hidden transition-all duration-200">
                <div class="flex items-center justify-between mb-2 flex-wrap gap-2">
                    <div class="flex items-center gap-2">
                        <span id="signal-badge-icon" class="text-base sm:text-lg">🎯</span>
                        <div>
                            <span class="text-[9px] font-black uppercase text-slate-400 tracking-wider block">Confluence Engine</span>
                            <h2 id="signal-main-text" class="text-xs sm:text-sm font-black text-white leading-tight">
                                CONFLUENCE SCANNER
                            </h2>
                        </div>
                    </div>

                    {{-- 4 Pillar Real-Time Status Boxes: 50 Stock | Opt Flow | Trend OI | 30 D Book --}}
                    <div class="flex items-center gap-1 sm:gap-1.5 flex-wrap">
                        <div id="pillar-box-stock" class="px-2 py-0.5 rounded-md text-[10px] font-bold tracking-wide border transition-all duration-150 bg-slate-950/80 text-slate-500 border-slate-800 flex items-center gap-1" title="Pillar 1: Nifty 50 Stocks Breadth (≥80% Weight & Stocks)">
                            <span>50 Stock</span>
                        </div>
                        <div id="pillar-box-optflow" class="px-2 py-0.5 rounded-md text-[10px] font-bold tracking-wide border transition-all duration-150 bg-slate-950/80 text-slate-500 border-slate-800 flex items-center gap-1" title="Pillar 2: Options Flow Parity (≥70% Buy or Sell Flow)">
                            <span>Opt Flow</span>
                        </div>
                        <div id="pillar-box-trendoi" class="px-2 py-0.5 rounded-md text-[10px] font-bold tracking-wide border transition-all duration-150 bg-slate-950/80 text-slate-500 border-slate-800 flex items-center gap-1" title="Pillar 3: Trending OI & PCR Difference">
                            <span>Trend OI</span>
                        </div>
                        <div id="pillar-box-d30" class="px-2 py-0.5 rounded-md text-[10px] font-bold tracking-wide border transition-all duration-150 bg-slate-950/80 text-slate-500 border-slate-800 flex items-center gap-1" title="Pillar 4: 30-Level Order Book (OBI, Stack & Divergence)">
                            <span>30 D Book</span>
                        </div>
                        <button type="button" onclick="toggleRecDetails()" id="btn-toggle-rec-details" class="ml-1 px-1.5 py-0.5 rounded-md bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white border border-slate-700 text-[10px] font-bold transition flex items-center gap-1 cursor-pointer" title="Show/Hide Trade & Strike Details to enlarge Engine Inspector">
                            <span id="rec-toggle-label">Details</span>
                            <span id="rec-toggle-icon">▼</span>
                        </button>
                    </div>
                </div>

                {{-- Master Anchor Process Indicator (NIFTY 50 Stock Anchor & API Cap) --}}
                <div id="master-anchor-banner" class="mb-2 px-2.5 py-1 rounded-lg bg-slate-950 border border-slate-800/90 text-[10px] flex items-center justify-between flex-wrap gap-1">
                    <div class="flex items-center gap-1.5 font-mono">
                        <span class="text-amber-400">⚓</span>
                        <span class="text-slate-400 font-bold uppercase text-[9px]">Master Anchor:</span>
                        <span id="anchor-candle-pill" class="font-bold text-amber-300">NIFTY 50 Stocks (Awaiting Trigger)</span>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <span id="rec-tape-capsule" class="px-1.5 py-0.2 rounded text-[8.5px] font-black font-mono bg-slate-900 text-slate-400 border border-slate-800" title="Tape State">TAPE: BALANCED</span>
                        <span id="dom-driver-diagnosis-pill" class="px-1.5 py-0.2 rounded text-[8.5px] font-black font-mono bg-slate-900 text-slate-400 border border-slate-800 cursor-help" title="Institutional Driver Diagnosis: Detects and resolves divergences between Options Flow, Equities, and Futures Book">DRIVER: BALANCED</span>
                        <span id="anchor-status-pill" class="px-1.5 py-0.2 rounded text-[8.5px] font-bold bg-slate-800 text-slate-400">BIAS: NEUTRAL</span>
                        <span id="api-trade-cap-pill" class="hidden px-1.5 py-0.2 rounded text-[8.5px] font-bold font-mono bg-amber-500/20 text-amber-300 border border-amber-500/30">API: 0/3</span>
                    </div>
                </div>

                {{-- Collapsible Details Section: Trade Parameters & Option Strike Recommendation --}}
                <div id="rec-collapsible-section" class="space-y-2 transition-all duration-200">
                    {{-- Trade Parameters Grid --}}
                    <div class="grid grid-cols-2 gap-1.5 text-xs">
                        <div class="bg-slate-950 p-2 rounded-lg border border-slate-800">
                            <span class="text-[9px] uppercase font-bold text-slate-400 block">Instrument</span>
                            <p id="trade-instrument" class="text-xs font-black text-amber-300 truncate mt-0.5">NIFTY FUT</p>
                            <span id="trade-type" class="text-[9px] font-bold text-emerald-400">Momentum Scalp</span>
                        </div>

                        <div class="bg-slate-950 p-2 rounded-lg border border-slate-800">
                            <span class="text-[9px] uppercase font-bold text-slate-400 block">Entry Zone</span>
                            <p id="trade-entry-zone" class="text-xs font-black text-white font-mono mt-0.5">₹--</p>
                            <span class="text-[9px] text-slate-400">Limit Pullback</span>
                        </div>

                        <div class="bg-slate-950 p-2 rounded-lg border border-slate-800">
                            <span class="text-[9px] uppercase font-bold text-slate-400 block">Stop Loss (Wall)</span>
                            <p id="trade-sl" class="text-xs font-black text-rose-400 font-mono mt-0.5">₹--</p>
                            <span id="trade-sl-wall" class="text-[9px] text-slate-400 truncate block">Behind Bid Wall</span>
                        </div>

                        <div class="bg-slate-950 p-2 rounded-lg border border-slate-800">
                            <span class="text-[9px] uppercase font-bold text-slate-400 block">Target (Wall)</span>
                            <p id="trade-target" class="text-xs font-black text-emerald-400 font-mono mt-0.5">₹--</p>
                            <span id="trade-rr" class="text-[9px] font-bold text-emerald-300">1 : 2.2 R:R</span>
                        </div>
                    </div>

                    {{-- Rationale Snippet (Single line fixed height to prevent layout jerking) --}}
                    <div class="bg-slate-950/70 px-2.5 rounded-lg border border-slate-800/80 text-[10.5px] text-slate-300 flex items-center gap-1.5 overflow-hidden h-7">
                        <span class="text-amber-400 text-xs shrink-0">💡</span>
                        <p id="trade-rationale" class="truncate whitespace-nowrap text-slate-300 font-medium flex-1">
                            Awaiting 30-depth order book alignment with quant and heavyweight breadth.
                        </p>
                    </div>

                    {{-- ⚡ DIRECT OPTION STRIKE EXECUTION CARD (Options Trader Mode) --}}
                    <div class="p-2 rounded-xl bg-slate-950 border border-slate-800/90 space-y-1.5 shadow-inner">
                        <div class="flex items-center justify-between">
                            <div class="flex items-center gap-1.5">
                                <span class="text-xs">⚡</span>
                                <span class="text-[10px] font-black uppercase text-slate-300 tracking-wider">Option Strike Recommendation:</span>
                                <span id="opt-rec-badge" class="px-1.5 py-0.2 rounded text-[9px] font-bold bg-slate-800 text-slate-400">STAND ASIDE</span>
                            </div>
                            <button type="button" onclick="copyOrderDetails()" id="btn-copy-order" class="px-2 py-0.5 rounded bg-indigo-600 hover:bg-indigo-500 text-white font-bold text-[10px] flex items-center gap-1 transition shadow-xs active:scale-95 cursor-pointer">
                                <span>📋</span>
                                <span>Copy Order</span>
                            </button>
                        </div>

                        <div class="grid grid-cols-3 gap-1.5 text-center text-xs">
                            <div class="bg-slate-900/90 p-1.5 rounded-lg border border-slate-800">
                                <span class="text-[8.5px] uppercase font-bold text-slate-400 block">Suggested Strike</span>
                                <span id="opt-rec-strike" class="text-[11px] font-black text-amber-300 truncate mt-0.5 block font-mono">--</span>
                            </div>
                            <div class="bg-slate-900/90 p-1.5 rounded-lg border border-slate-800">
                                <span class="text-[8.5px] uppercase font-bold text-slate-400 block">Option Entry</span>
                                <span id="opt-rec-entry" class="text-[11px] font-bold text-white font-mono mt-0.5 block">--</span>
                            </div>
                            <div class="bg-slate-900/90 p-1.5 rounded-lg border border-slate-800">
                                <span class="text-[8.5px] uppercase font-bold text-slate-400 block">SL / Target</span>
                                <span id="opt-rec-sltgt" class="text-[10px] font-bold text-slate-300 font-mono mt-0.5 block">--</span>
                            </div>
                        </div>

                        <div class="flex items-center justify-between text-[9px] text-slate-400 pt-0.5 px-0.5">
                            <span id="opt-rec-note">Calculated for NIFTY Derivatives (Lot Size: 25)</span>
                            <span id="opt-copy-status" class="text-emerald-400 font-bold hidden animate-pulse">✓ Copied to clipboard!</span>
                        </div>
                    </div>
                </div>
            </div>

                    {{-- 2. Combined Collapsible Container: Microstructure & Order Book Diagnostics (Default Hidden) --}}
            <div class="bg-slate-900 border border-slate-800 rounded-xl p-3 shadow-xl space-y-2.5" id="order-book-diagnostics-card">
                {{-- Header with Show/Hide Toggle --}}
                <div class="flex items-center justify-between flex-wrap gap-2">
                    <div class="flex items-center gap-2">
                        <span class="text-base text-indigo-400">🔬</span>
                        <div>
                            <span class="text-[9px] font-black uppercase text-slate-400 tracking-wider block">Advanced Order Book Analytics</span>
                            <h3 class="text-xs font-black text-white leading-tight flex items-center gap-1.5">
                                <span>6-ENGINE MICROSTRUCTURE DIAGNOSTICS</span>
                            </h3>
                        </div>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <span id="diag-toggle-badge" class="px-1.5 py-0.2 rounded text-[8px] font-mono bg-slate-950 text-slate-400 border border-slate-800">COLLAPSED</span>
                        <button type="button" onclick="toggleOrderBookDiagnostics()" id="btn-toggle-diagnostics" class="px-2 py-1 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white border border-slate-700 text-[10px] font-bold transition flex items-center gap-1 cursor-pointer shadow-xs" title="Show or Hide Micro-Price, CVD, Confluence, OBI, Slope, and Liquidity Walls">
                            <span id="diag-toggle-text">Show Diagnostics</span>
                            <span id="diag-toggle-icon">▼</span>
                        </button>
                    </div>
                </div>

                {{-- Collapsible Diagnostics Body (Default Hidden) --}}
                <div id="order-book-diagnostics-body" class="hidden space-y-2.5 transition-all duration-200 pt-2 border-t border-slate-800/80">
                    
                    {{-- 1. Depth-Weighted Micro-Price & Lead Drift --}}
                    <div class="bg-slate-950/80 border border-slate-800 rounded-xl p-3 shadow-md space-y-2">
                        <div class="flex items-center justify-between">
                            <span class="text-[11px] font-black uppercase text-white tracking-wider">Micro-Price &amp; Lead Drift</span>
                            <span id="val-micro-divergence" class="text-[10px] font-bold text-cyan-300 font-mono">+0.00 pts</span>
                        </div>

                        <div class="grid grid-cols-3 gap-1.5 text-center text-xs">
                            <div class="bg-slate-900 p-1.5 rounded-lg border border-slate-800">
                                <span class="text-[9px] text-slate-400 block uppercase font-bold">Std Mid</span>
                                <span id="val-mid-price" class="font-bold text-white text-[11px] font-mono mt-0.5 block">--</span>
                            </div>

                            <div class="bg-slate-900 p-1.5 rounded-lg border border-cyan-800/60">
                                <span class="text-[9px] text-cyan-400 block uppercase font-black">Micro</span>
                                <span id="val-micro-price" class="font-black text-cyan-300 text-[11px] font-mono mt-0.5 block">--</span>
                            </div>

                            <div class="bg-slate-900 p-1.5 rounded-lg border border-slate-800">
                                <span class="text-[9px] text-slate-400 block uppercase font-bold">LTP</span>
                                <span id="val-side-ltp" class="font-bold text-amber-300 text-[11px] font-mono mt-0.5 block">--</span>
                            </div>
                        </div>

                        <p class="text-[10px] text-slate-400 leading-tight">
                            Micro-Price incorporates order volume into the spread to lead the next market tick.
                        </p>
                    </div>

                    {{-- 1B. Cumulative Volume Delta (CVD) Continuous Line & Divergence Radar --}}
                    <div class="bg-slate-950/80 border border-slate-800 rounded-xl p-3 shadow-md space-y-2">
                        <div class="flex items-center justify-between">
                            <div class="flex items-center gap-1.5">
                                <span class="text-xs">📈</span>
                                <span class="text-[11px] font-black uppercase text-white tracking-wider">Cumulative Volume Delta (CVD)</span>
                            </div>
                            <span id="cvd-current-val" class="text-xs font-black font-mono text-emerald-400">+0 Delta</span>
                        </div>

                        {{-- CVD Mini Canvas Chart --}}
                        <div class="relative w-full h-[68px] bg-slate-900 rounded-lg border border-slate-800 overflow-hidden p-1">
                            <canvas id="cvd-mini-canvas" class="w-full h-full block"></canvas>
                            <div class="absolute top-1 left-2 text-[8px] font-mono text-slate-500 pointer-events-none">
                                High: <span id="cvd-stat-high" class="text-slate-400">0</span> · Low: <span id="cvd-stat-low" class="text-slate-400">0</span>
                            </div>
                        </div>

                        {{-- Delta Divergence Alert Status & Execution State --}}
                        <div class="flex items-center justify-between pt-0.5 flex-wrap gap-1">
                            <span id="cvd-divergence-badge" class="px-2 py-0.5 rounded text-[9.5px] font-mono font-bold bg-slate-900 text-slate-400 border border-slate-800 flex items-center gap-1 truncate max-w-[200px]">
                                <span class="text-slate-500">●</span>
                                <span id="cvd-divergence-text" class="truncate">Normal Flow (In Sync)</span>
                            </span>
                            <span id="cvd-tape-capsule" class="px-1.5 py-0.2 rounded text-[9px] font-mono font-black bg-slate-900 text-slate-400 border border-slate-800 truncate" title="Tape Execution State">⚖️ BALANCED AUCTION</span>
                        </div>
                    </div>

                    {{-- 2. Confluence Alignment Scorecard --}}
                    <div class="bg-slate-950/80 border border-slate-800 rounded-xl p-3 shadow-md space-y-2">
                        <div class="flex items-center justify-between">
                            <span class="text-[11px] font-black uppercase text-white tracking-wider">Confluence Alignment Scorecard</span>
                            <span id="scorecard-driver-diagnosis-pill" class="px-1.5 py-0.2 rounded text-[8.5px] font-black font-mono bg-slate-900 text-slate-400 border border-slate-800 cursor-help" title="Market Driver Diagnosis">⚖️ DRIVER: BALANCED</span>
                        </div>

                        {{-- Alignment Bar --}}
                        <div>
                            <div class="flex justify-between items-baseline mb-0.5">
                                <span class="text-[10px] text-slate-400">Total System Alignment</span>
                                <span id="confluence-meter-text" class="text-base font-black text-rose-400 font-mono">0%</span>
                            </div>
                            <div class="w-full bg-slate-900 rounded-full h-2.5 p-0.5 overflow-hidden border border-slate-800">
                                <div id="confluence-meter-bar" class="bg-gradient-to-r from-rose-500 via-amber-500 to-emerald-400 h-full rounded-full transition-all duration-500" style="width: 50%;"></div>
                            </div>
                            <div class="flex justify-between text-[9px] text-slate-500 mt-0.5 font-bold">
                                <span>0% Bear</span>
                                <span>50% Neutral Chop</span>
                                <span>100% Bull</span>
                            </div>
                        </div>

                        {{-- 6-Engine Badges Grid --}}
                        <div class="grid grid-cols-2 gap-1.5 text-[10px]">
                            <div id="engine-card-depth" class="flex items-center justify-between p-1.5 rounded-lg bg-slate-900 border border-slate-800">
                                <span class="text-slate-400">30-Depth OBI</span>
                                <span class="font-bold text-amber-300 font-mono">0.0% (Bal)</span>
                            </div>

                            <div id="engine-card-micro" class="flex items-center justify-between p-1.5 rounded-lg bg-slate-900 border border-slate-800">
                                <span class="text-slate-400">Micro-Price Drift</span>
                                <span class="font-bold text-slate-300 font-mono">0.00 pts</span>
                            </div>

                            <div id="engine-card-wall" class="flex items-center justify-between p-1.5 rounded-lg bg-slate-900 border border-slate-800">
                                <span class="text-slate-400">Wall Absorption</span>
                                <span class="font-bold text-slate-300">Neutral</span>
                            </div>

                            <div id="engine-card-quant" class="flex items-center justify-between p-1.5 rounded-lg bg-slate-900 border border-slate-800">
                                <span class="text-slate-400">Quant POP</span>
                                <span class="font-bold text-emerald-400">{{ $strategySignals['factors']['quant_engine']['signal'] ?? 'SAFE' }}</span>
                            </div>

                            <div id="engine-card-oi" class="flex items-center justify-between p-1.5 rounded-lg bg-slate-900 border border-slate-800">
                                <span class="text-slate-400">OI Flow / PCR</span>
                                <span class="font-bold text-emerald-400">{{ $strategySignals['factors']['oi_buildup']['signal'] ?? 'NEUTRAL' }}</span>
                            </div>

                            <div id="engine-card-breadth" class="flex items-center justify-between p-1.5 rounded-lg bg-slate-900 border border-slate-800">
                                <span class="text-slate-400">Breadth</span>
                                <span class="font-bold text-slate-300">{{ $strategySignals['factors']['market_breadth']['signal'] ?? 'NEUTRAL' }}</span>
                            </div>
                        </div>
                    </div>

                    {{-- 3. Tiered Order Book Imbalance (OBI) --}}
                    <div class="bg-slate-950/80 border border-slate-800 rounded-xl p-3 shadow-md space-y-2">
                        <div class="flex items-center justify-between">
                            <span class="text-[11px] font-black uppercase text-white tracking-wider">Tiered Order Book Imbalance (OBI)</span>
                            <span class="text-[9px] text-slate-400">(B - A) / (B + A)</span>
                        </div>

                        {{-- Top 5 (Near Book) --}}
                        <div class="space-y-0.5">
                            <div class="flex justify-between text-[10px]">
                                <span class="text-slate-400">Near Book (Top 5 Levels - Retail)</span>
                                <span id="val-obi-5" class="font-bold text-slate-200 font-mono">0.0%</span>
                            </div>
                            <div class="w-full bg-slate-900 h-2 rounded-full overflow-hidden flex border border-slate-800">
                                <div id="bar-obi-5-bid" class="bg-emerald-500 h-full transition-all duration-300" style="width: 50%;"></div>
                                <div id="bar-obi-5-ask" class="bg-rose-500 h-full transition-all duration-300" style="width: 50%;"></div>
                            </div>
                        </div>

                        {{-- Top 10 (Mid Book) --}}
                        <div class="space-y-0.5">
                            <div class="flex justify-between text-[10px]">
                                <span class="text-slate-400">Mid Book (Top 10 Levels - Scalpers)</span>
                                <span id="val-obi-10" class="font-bold text-slate-200 font-mono">0.0%</span>
                            </div>
                            <div class="w-full bg-slate-900 h-2 rounded-full overflow-hidden flex border border-slate-800">
                                <div id="bar-obi-10-bid" class="bg-emerald-500 h-full transition-all duration-300" style="width: 50%;"></div>
                                <div id="bar-obi-10-ask" class="bg-rose-500 h-full transition-all duration-300" style="width: 50%;"></div>
                            </div>
                        </div>

                        {{-- Top 30 (Full Deep Book) --}}
                        <div class="space-y-0.5">
                            <div class="flex justify-between text-[10px]">
                                <span class="text-emerald-400 font-bold">Deep Book (All 30 Levels - Institutions)</span>
                                <span id="val-obi-30" class="font-black text-emerald-400 font-mono">0.0%</span>
                            </div>
                            <div class="w-full bg-slate-900 h-2 rounded-full overflow-hidden flex border border-slate-800">
                                <div id="bar-obi-30-bid" class="bg-emerald-500 h-full transition-all duration-300" style="width: 50%;"></div>
                                <div id="bar-obi-30-ask" class="bg-rose-500 h-full transition-all duration-300" style="width: 50%;"></div>
                            </div>
                        </div>
                    </div>

                    {{-- 3B. Order Book Slope & Curvature (Depth Buildup Asymmetry) --}}
                    <div class="bg-slate-950/80 border border-slate-800 rounded-xl p-3 shadow-md space-y-2">
                        <div class="flex items-center justify-between">
                            <div class="flex items-center gap-1.5">
                                <span class="text-xs">📐</span>
                                <span class="text-[11px] font-black uppercase text-white tracking-wider">Book Slope &amp; Curvature</span>
                            </div>
                            <span id="book-slope-asymmetry-badge" class="px-1.5 py-0.2 rounded text-[9.5px] font-mono font-bold bg-slate-900 text-slate-300 border border-slate-800">
                                1.00x Balanced
                            </span>
                        </div>

                        {{-- Slope Rates Comparison Grid --}}
                        <div class="grid grid-cols-2 gap-2 text-xs font-mono">
                            <div class="p-2 rounded-lg bg-slate-900 border border-slate-800 space-y-0.5">
                                <div class="flex justify-between items-center text-[9.5px] text-slate-400 font-sans font-bold">
                                    <span>Bid Slope (Support)</span>
                                    <span class="text-emerald-400 font-mono">▲</span>
                                </div>
                                <div id="val-bid-slope" class="text-sm font-black text-emerald-400 font-mono">0 qty/pt</div>
                                <div class="text-[8.5px] text-slate-500 font-sans">Accumulation rate per rupee drop</div>
                            </div>

                            <div class="p-2 rounded-lg bg-slate-900 border border-slate-800 space-y-0.5">
                                <div class="flex justify-between items-center text-[9.5px] text-slate-400 font-sans font-bold">
                                    <span>Ask Slope (Resistance)</span>
                                    <span class="text-rose-400 font-mono">▼</span>
                                </div>
                                <div id="val-ask-slope" class="text-sm font-black text-rose-400 font-mono">0 qty/pt</div>
                                <div class="text-[8.5px] text-slate-500 font-sans">Accumulation rate per rupee rise</div>
                            </div>
                        </div>

                        {{-- Curvature Steepness Visualizer Bar --}}
                        <div class="space-y-1">
                            <div class="flex justify-between text-[9px] text-slate-400">
                                <span id="lbl-slope-bid-ratio">Bids 50%</span>
                                <span class="text-slate-500 font-mono">Slope Curvature Asymmetry</span>
                                <span id="lbl-slope-ask-ratio">Asks 50%</span>
                            </div>
                            <div class="w-full bg-slate-900 h-2 rounded-full overflow-hidden flex border border-slate-800">
                                <div id="bar-slope-bid" class="bg-gradient-to-r from-emerald-600 to-emerald-400 h-full transition-all duration-300" style="width: 50%;"></div>
                                <div id="bar-slope-ask" class="bg-gradient-to-r from-rose-400 to-rose-600 h-full transition-all duration-300" style="width: 50%;"></div>
                            </div>
                        </div>

                        <p id="book-slope-desc" class="text-[9.5px] text-slate-400 leading-tight">
                            Measures how rapidly resting liquidity builds up away from LTP. Steeper Bid slope indicates institutional floor defense.
                        </p>
                    </div>

                    {{-- 4. Active Liquidity Walls (≥2.2x) & Absorption / Spoofing Tracker --}}
                    <div class="bg-slate-950/80 border border-slate-800 rounded-xl p-3 shadow-md space-y-2">
                        <div class="flex items-center justify-between">
                            <span class="text-[11px] font-black uppercase text-white tracking-wider">Liquidity Walls (≥2.2x)</span>
                            <span id="wall-spoof-score" class="text-[10px] font-bold text-emerald-400">Genuine Orders</span>
                        </div>

                        {{-- Active Walls Mini List --}}
                        <div id="liquidity-walls-list" class="space-y-1 text-xs">
                            <div class="p-2 rounded-lg bg-slate-900 border border-slate-800 text-slate-400 text-center text-[10px]">
                                Scanning 30-depth order book for walls...
                            </div>
                        </div>

                        {{-- Absorption Meter --}}
                        <div class="pt-1 border-t border-slate-800/80 space-y-1">
                            <div class="flex justify-between items-center text-[10px]">
                                <span class="text-slate-400">Wall Absorption Progress:</span>
                                <span id="val-absorption-pct" class="font-bold text-amber-300 font-mono">0%</span>
                            </div>
                            <div class="w-full bg-slate-900 h-1.5 rounded-full overflow-hidden border border-slate-800">
                                <div id="bar-absorption" class="bg-gradient-to-r from-amber-500 to-emerald-400 h-full transition-all duration-300" style="width: 0%;"></div>
                            </div>
                        </div>
                    </div>

                </div>
            </div>

                    {{-- 2. Interactive Mini-Tabs: Engine Inspector (Journal Default, Alert, Math, Vacuum, JSON) --}}
            <div id="engine-inspector-card" class="bg-slate-900 border border-slate-800 rounded-xl p-3 shadow-xl space-y-2.5">
                <div class="flex items-center justify-between border-b border-slate-800 pb-2 flex-wrap gap-1.5">
                    <span class="text-xs sm:text-sm font-black uppercase text-white tracking-wider flex items-center gap-1.5">
                        <span>⚡ Engine Inspector</span>
                    </span>
                    
                    {{-- Mini Tab Buttons (Journal as 1st Default, Alerts 2nd, Math 3rd, Vacuum 4th, JSON 5th) --}}
                    <div class="flex items-center gap-1 text-xs flex-wrap">
                        <button onclick="switchMiniTab('mini-journal')" id="btn-mini-journal" class="mini-tab-btn px-2.5 py-1 rounded-lg bg-indigo-600 text-white font-bold transition flex items-center gap-1 cursor-pointer">
                            <span>Journal 📖</span>
                        </button>
                        <button onclick="switchMiniTab('mini-alerts')" id="btn-mini-alerts" class="mini-tab-btn px-2.5 py-1 rounded-lg bg-slate-800 text-slate-300 font-bold hover:text-white transition flex items-center gap-1 cursor-pointer">
                            <span>Alerts ⚡</span>
                            <span id="badge-alert-count" class="px-1.5 py-0.2 rounded bg-amber-500/20 text-amber-300 text-[10px] font-mono">0</span>
                        </button>
                        <button onclick="switchMiniTab('mini-trace')" id="btn-mini-trace" class="mini-tab-btn px-2.5 py-1 rounded-lg bg-slate-800 text-slate-300 font-bold hover:text-white transition cursor-pointer">
                            <span>Math</span>
                        </button>
                        <button onclick="switchMiniTab('mini-vacuum')" id="btn-mini-vacuum" class="mini-tab-btn px-2.5 py-1 rounded-lg bg-slate-800 text-slate-300 font-bold hover:text-white transition cursor-pointer">
                            <span>Vacuum</span>
                        </button>
                        <button onclick="switchMiniTab('mini-json')" id="btn-mini-json" class="mini-tab-btn px-2.5 py-1 rounded-lg bg-slate-800 text-slate-300 font-bold hover:text-white transition cursor-pointer">
                            <span>JSON</span>
                        </button>
                    </div>
                </div>

                {{-- Mini Tab Pane 1: Today's Opportunity Journal & Outcome Audit (DEFAULT ACTIVE, 2X HEIGHT) --}}
                <div id="pane-mini-journal" class="mini-tab-pane space-y-2.5 text-xs">
                    {{-- Performance Scorecard Summary --}}
                    <div class="grid grid-cols-4 gap-2 text-center bg-slate-950 p-2.5 rounded-xl border border-slate-800 shadow-inner">
                        <div onclick="setJournalFilter('ALL')" class="cursor-pointer hover:bg-slate-900/80 p-1 rounded-lg transition" title="Show All Setups">
                            <span class="text-[10px] uppercase text-slate-400 font-bold block tracking-wider">Calls</span>
                            <span id="journal-total-count" class="font-black text-white text-sm sm:text-base">0</span>
                        </div>
                        <div>
                            <span class="text-[10px] uppercase text-slate-400 font-bold block tracking-wider">Win Rate</span>
                            <span id="journal-win-rate" class="font-black text-emerald-400 text-sm sm:text-base">0%</span>
                        </div>
                        <div class="p-1 rounded-lg bg-slate-900/40 border border-slate-800/80">
                            <span class="text-[10px] uppercase text-slate-400 font-bold block tracking-wider">Hit / Stop</span>
                            <div class="font-black text-sm sm:text-base font-mono flex items-center justify-center gap-1">
                                <button type="button" id="card-filter-hit" onclick="setJournalFilter('TARGET_HIT')" class="text-emerald-400 hover:scale-110 transition px-1.5 py-0.2 rounded hover:bg-emerald-500/20 cursor-pointer" title="Click to filter Target Hits">
                                    <span id="journal-target-count">0</span>
                                </button>
                                <span class="text-slate-500">/</span>
                                <button type="button" id="card-filter-stop" onclick="setJournalFilter('STOPPED_OUT')" class="text-rose-400 hover:scale-110 transition px-1.5 py-0.2 rounded hover:bg-rose-500/20 cursor-pointer" title="Click to filter Stopped Out">
                                    <span id="journal-stopped-count">0</span>
                                </button>
                            </div>
                        </div>
                        <div>
                            <span class="text-[10px] uppercase text-slate-400 font-bold block tracking-wider">Net Pts</span>
                            <span id="journal-net-pnl" class="font-black text-amber-300 text-sm sm:text-base font-mono">+0.0</span>
                        </div>
                    </div>

                    {{-- Filter Pill Bar --}}
                    <div class="flex items-center justify-between text-xs text-slate-300 border-b border-slate-800/80 pb-1.5 px-0.5 flex-wrap gap-1">
                        <div class="flex items-center gap-1 flex-wrap">
                            <span class="font-bold text-slate-200 text-xs mr-1">Filter:</span>
                            <button type="button" id="btn-jfilter-all" onclick="setJournalFilter('ALL')" class="px-2 py-0.5 rounded text-[10px] font-bold bg-indigo-600 text-white transition cursor-pointer">
                                All (<span id="count-jfilter-all">0</span>)
                            </button>
                            <button type="button" id="btn-jfilter-hit" onclick="setJournalFilter('TARGET_HIT')" class="px-2 py-0.5 rounded text-[10px] font-bold bg-slate-900 text-slate-400 hover:text-emerald-300 transition cursor-pointer">
                                🎯 Hits (<span id="count-jfilter-hit">0</span>)
                            </button>
                            <button type="button" id="btn-jfilter-stop" onclick="setJournalFilter('STOPPED_OUT')" class="px-2 py-0.5 rounded text-[10px] font-bold bg-slate-900 text-slate-400 hover:text-rose-300 transition cursor-pointer">
                                🛑 Stops (<span id="count-jfilter-stop">0</span>)
                            </button>
                            <button type="button" id="btn-jfilter-active" onclick="setJournalFilter('ACTIVE')" class="px-2 py-0.5 rounded text-[10px] font-bold bg-slate-900 text-slate-400 hover:text-amber-300 transition cursor-pointer">
                                ⏳ Active (<span id="count-jfilter-active">0</span>)
                            </button>
                        </div>
                        <div class="flex items-center gap-2">
                            <button type="button" id="btn-toggle-all-journal" onclick="toggleAllJournalCards()" class="px-2 py-0.5 rounded bg-slate-900 hover:bg-slate-800 text-slate-300 hover:text-white border border-slate-800 font-bold flex items-center gap-1 cursor-pointer text-[10.5px] transition" title="Toggle Show/Hide on all Journal rows">
                                <span id="label-toggle-all-journal">▼ Expand All</span>
                            </button>
                            <button type="button" onclick="refreshSignalLogs()" class="text-indigo-400 hover:text-indigo-300 font-bold flex items-center gap-1 cursor-pointer text-xs transition">
                                <span>🔄</span>
                                <span>Refresh</span>
                            </button>
                        </div>
                    </div>

                    {{-- Scrollable Signals List (Enlarged Height for Full Multi-Engine Card Viewing with Dark Scrollbar) --}}
                    <div id="journal-logs-container" class="space-y-2 max-h-[46rem] xl:max-h-[52rem] overflow-y-auto pr-1.5 font-sans custom-scrollbar">
                        <div class="text-center py-10 text-slate-500 text-xs">
                            No trade signals logged yet today. Waiting for setup triggers...
                        </div>
                    </div>
                </div>

                {{-- Mini Tab Pane 2: Live Session Alert Feed & Trigger Reason (2X HEIGHT) --}}
                <div id="pane-mini-alerts" class="mini-tab-pane hidden space-y-2 text-xs">
                    <div class="flex items-center justify-between text-xs pb-1.5 border-b border-slate-800 px-0.5">
                        <div class="flex items-center gap-2">
                            <span class="text-slate-300 font-bold uppercase tracking-wider text-xs">Live Alarm Trigger Feed:</span>
                            <span id="market-status-alert-pill" class="hidden text-[9.5px] px-1.5 py-0.5 rounded font-mono font-bold bg-amber-500/15 text-amber-300 border border-amber-500/30">⏸️ Market Closed · Alarms Paused</span>
                        </div>
                        <button type="button" onclick="clearLiveAlertHistory()" class="text-rose-400 hover:text-rose-300 text-[10.5px] font-bold cursor-pointer transition">
                            Clear Feed
                        </button>
                    </div>
                    <div id="live-alerts-history-container" class="space-y-1.5 overflow-y-auto max-h-[46rem] xl:max-h-[52rem] pr-1.5 custom-scrollbar">
                        <div class="text-center py-10 text-slate-500 text-xs">
                            No alarms triggered yet this session. When audio sounds, exact trigger reasons appear here in real-time.
                        </div>
                    </div>
                </div>

                {{-- Mini Tab Pane 3: Math Trace --}}
                <div id="pane-mini-trace" class="mini-tab-pane hidden space-y-2 font-mono text-xs">
                    <div class="flex justify-between p-2 rounded-lg bg-slate-950 border border-slate-800">
                        <span class="text-slate-400">Numerator (B - A):</span>
                        <span id="trace-obi-numerator" class="text-white font-bold text-xs sm:text-sm">0</span>
                    </div>
                    <div class="flex justify-between p-2 rounded-lg bg-slate-950 border border-slate-800">
                        <span class="text-slate-400">Denominator (B + A):</span>
                        <span id="trace-obi-denominator" class="text-white font-bold text-xs sm:text-sm">0</span>
                    </div>
                    <div class="flex justify-between p-2 rounded-lg bg-slate-950 border border-slate-800">
                        <span class="text-slate-400">Raw Ratio:</span>
                        <span id="trace-obi-raw" class="text-emerald-400 font-bold text-xs sm:text-sm">0.000</span>
                    </div>
                    <div class="flex justify-between p-2 rounded-lg bg-slate-950 border border-emerald-500/40">
                        <span class="text-emerald-300 font-bold">30-Depth OBI:</span>
                        <span id="trace-obi-final" class="text-emerald-300 font-black text-xs sm:text-sm">0.0%</span>
                    </div>
                </div>

                {{-- Mini Tab Pane 4: Vacuum & Air Pockets --}}
                <div id="pane-mini-vacuum" class="mini-tab-pane hidden space-y-2 text-xs">
                    <div class="flex items-center justify-between">
                        <span class="text-slate-400 text-xs">Air Pocket Status:</span>
                        <span id="vacuum-status-badge" class="px-2 py-0.5 rounded text-[10px] font-bold bg-slate-950 text-slate-300 border border-slate-800">NORMAL BOOK</span>
                    </div>
                    <div id="vacuum-alert-box" class="p-3 rounded-lg bg-slate-950 border border-slate-800 text-xs text-slate-300">
                        No continuous air pocket detected. 30-depth order flow is continuous.
                    </div>
                </div>

                {{-- Mini Tab Pane 5: Raw Strategy JSON (Enlarged) --}}
                <div id="pane-mini-json" class="mini-tab-pane hidden space-y-2">
                    <div class="flex items-center justify-between text-xs">
                        <span class="text-slate-300 font-bold">Live Strategy Signals:</span>
                        <button onclick="refreshStrategySignals()" class="text-indigo-400 hover:text-indigo-300 font-bold cursor-pointer text-xs">
                            🔄 Refresh
                        </button>
                    </div>
                    <pre id="raw-json-inspector" class="bg-slate-950 p-3 rounded-lg border border-slate-800 text-[10.5px] text-emerald-400 font-mono overflow-x-auto max-h-80 custom-scrollbar">{{ json_encode($strategySignals, JSON_PRETTY_PRINT) }}</pre>
                </div>
            </div>
                </div>
            </div>
    </div>

</div>

    {{-- ════════════════════════ 3. MODAL: LIQUIDITY & STRATEGY ALERT RULES (TABBED ENTERPRISE) ════════════════════════ --}}
    <div id="modal-alert-settings" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black/80 backdrop-blur-xs p-3">
        <div class="bg-slate-900 border border-slate-800 rounded-2xl max-w-xl w-full max-h-[92vh] flex flex-col shadow-2xl overflow-hidden">
            
            {{-- Header --}}
            <div class="flex items-center justify-between border-b border-slate-800 px-4 py-3 bg-slate-950/90">
                <div class="flex items-center gap-2">
                    <span class="text-xl">⚙️</span>
                    <div>
                        <h3 class="text-sm sm:text-base font-black text-white">Order Flow Rules &amp; Auto-Execution</h3>
                        <p class="text-[10px] text-slate-400">Configure microstructure detection, acoustic alarms, and automated 0Click trade execution</p>
                    </div>
                </div>
                <button onclick="toggleSettingsModal(false)" class="text-slate-400 hover:text-white p-1 rounded-lg bg-slate-900 hover:bg-slate-800 text-sm">
                    ✕
                </button>
            </div>

            {{-- Enterprise Tab Selector Bar --}}
            <div class="flex border-b border-slate-800 bg-slate-950 px-4 pt-2 gap-2 text-xs font-bold">
                <button type="button" id="tab-btn-alerts" onclick="switchAlertModalTab('alerts')" class="px-3.5 py-2 rounded-t-lg border-b-2 border-indigo-500 text-white bg-slate-900 flex items-center gap-1.5 transition cursor-pointer">
                    <span>🔔</span>
                    <span>Alert Rules &amp; Sound</span>
                </button>
                <button type="button" id="tab-btn-api" onclick="switchAlertModalTab('api')" class="px-3.5 py-2 rounded-t-lg border-b-2 border-transparent text-slate-400 hover:text-slate-200 hover:bg-slate-900/60 flex items-center gap-1.5 transition cursor-pointer">
                    <span>⚡</span>
                    <span>0Click Trade API &amp; Webhook</span>
                    <span id="tab-api-badge" class="ml-1 px-1.5 py-0.2 rounded text-[8px] font-mono bg-purple-500/20 text-purple-300 border border-purple-500/40">SIMULATION</span>
                </button>
            </div>

            {{-- ════════ TAB 1 PANE: ALERT RULES & ACOUSTIC CHIMES ════════ --}}
            <div id="tab-pane-alerts" class="space-y-3 p-4 text-xs overflow-y-auto flex-1 custom-scrollbar max-h-[68vh]">
                
                {{-- Category 1: Confluence Alignment Scorecard & Strategy Alerts --}}
                <div class="bg-slate-950 p-3 rounded-xl border border-slate-800 space-y-2.5">
                    <div class="flex items-center justify-between">
                        <label class="font-bold text-white uppercase text-[11px] flex items-center gap-1.5">
                            <span>🎯 Confluence Alignment Scorecard Alerts</span>
                        </label>
                        <label class="relative inline-flex items-center cursor-pointer">
                            <input type="checkbox" id="cfg-enable-confluence" class="sr-only peer" checked>
                            <div class="w-8 h-4 bg-slate-800 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-3 after:w-3 after:transition-all peer-checked:bg-indigo-500"></div>
                        </label>
                    </div>
                    <p class="text-[10px] text-slate-400 leading-relaxed">
                        Evaluates multi-engine confluence (Breadth, Quant Engine, OI Buildup, and 30-Depth) and triggers high-probability trade setups (≥68% Bull / ≤35% Bear).
                    </p>
                    
                    {{-- Sub-toggle: Absorption Wall Warnings --}}
                    <div class="pt-2 border-t border-slate-900 flex items-center justify-between">
                        <div>
                            <span class="text-[10.5px] font-bold text-slate-300 block">🛡️ Absorption Wall Divergence Warnings</span>
                            <span class="text-[9.5px] text-slate-500">Warns when resting walls in top 3 DOM levels absorb against macro trend</span>
                        </div>
                        <label class="relative inline-flex items-center cursor-pointer">
                            <input type="checkbox" id="cfg-enable-absorption" class="sr-only peer" checked>
                            <div class="w-8 h-4 bg-slate-800 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-3 after:w-3 after:transition-all peer-checked:bg-amber-500"></div>
                        </label>
                    </div>

                    {{-- Sub-section: Hidden & Fake Liquidity Radar (Iceberg, Spoof Pulls, Stealth Slicing) --}}
                    <div class="pt-2 border-t border-slate-900 space-y-2">
                        <div class="flex items-center justify-between">
                            <div>
                                <span class="text-[10.5px] font-bold text-cyan-300 block">🕵️ Hidden &amp; Fake Liquidity Radar</span>
                                <span class="text-[9.5px] text-slate-500">High-probability filter for Iceberg reloads, Spoof wall pulls &amp; Stealth slicing</span>
                            </div>
                            <label class="relative inline-flex items-center cursor-pointer">
                                <input type="checkbox" id="cfg-enable-stealth-radar" class="sr-only peer" checked>
                                <div class="w-8 h-4 bg-slate-800 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-3 after:w-3 after:transition-all peer-checked:bg-cyan-500"></div>
                            </label>
                        </div>
                        <div class="grid grid-cols-2 sm:grid-cols-5 gap-2 text-[9.5px]">
                            <div>
                                <label class="text-slate-400 font-bold block mb-0.5">Spoof Wall Min Qty</label>
                                <input type="number" id="cfg-spoof-min-qty" min="500" step="500" value="3000" class="w-full bg-slate-900 border border-slate-800 rounded px-2 py-1 text-white font-mono">
                            </div>
                            <div>
                                <label class="text-slate-400 font-bold block mb-0.5">Iceberg Min Traded</label>
                                <input type="number" id="cfg-iceberg-min-traded" min="500" step="500" value="2500" class="w-full bg-slate-900 border border-slate-800 rounded px-2 py-1 text-white font-mono">
                            </div>
                            <div>
                                <label class="text-slate-400 font-bold block mb-0.5">Iceberg Max Book</label>
                                <input type="number" id="cfg-iceberg-max-visible" min="65" step="65" value="325" class="w-full bg-slate-900 border border-slate-800 rounded px-2 py-1 text-white font-mono">
                            </div>
                            <div>
                                <label class="text-cyan-300 font-bold block mb-0.5" title="Show Radar alert when active Iceberg orders ≥ X">Iceberg Alert ≥ X</label>
                                <input type="number" id="cfg-iceberg-min-count" min="1" step="1" value="3" class="w-full bg-slate-900 border border-cyan-700/60 rounded px-2 py-1 text-cyan-200 font-mono">
                            </div>
                            <div>
                                <label class="text-slate-400 font-bold block mb-0.5">Stealth Min Trades</label>
                                <input type="number" id="cfg-stealth-min-trades" min="20" step="10" value="80" class="w-full bg-slate-900 border border-slate-800 rounded px-2 py-1 text-white font-mono">
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Category 1B: 🎯 4-Pillar High-Probability Strategy Customization & Strict Confluence --}}
                <div class="bg-slate-950 p-3 rounded-xl border border-indigo-900/60 space-y-2.5">
                    <div class="flex items-center justify-between border-b border-slate-900 pb-2">
                        <div class="flex items-center gap-1.5">
                            <span class="font-bold text-white uppercase text-[11px] flex items-center gap-1">
                                <span>🎯 4-Pillar Custom Fine-Tuning</span>
                                <span class="text-[9px] bg-indigo-950 text-indigo-300 border border-indigo-700/60 px-1.5 py-0.2 rounded font-mono">High Win Rate</span>
                            </span>
                        </div>
                        <label class="flex items-center gap-1.5 cursor-pointer text-[10.5px] font-black text-amber-300">
                            <input type="checkbox" id="cfg-strict-confluence" class="accent-indigo-500 w-3.5 h-3.5 cursor-pointer" onchange="updateStrictConfluenceLabel()">
                            <span id="lbl-strict-confluence">Strict 4/4 Full Confluence</span>
                        </label>
                    </div>

                    <p class="text-[10px] text-slate-400 leading-tight">
                        Customize exact quantitative parameters across all 4 Pillars to focus solely on high-conviction trades and suppress over-trading.
                    </p>

                    {{-- 1-Click Strategy Presets --}}
                    <div class="flex items-center gap-1.5 flex-wrap">
                        <span class="text-[9px] text-slate-500 font-bold uppercase">Presets:</span>
                        <button type="button" onclick="setPillarPreset('sniper')" class="px-2 py-0.5 rounded bg-indigo-950 hover:bg-indigo-900 text-indigo-300 text-[10px] font-bold border border-indigo-700/60 transition cursor-pointer">
                            🎯 Ultra Sniper (80% POP / 4/4)
                        </button>
                        <button type="button" onclick="setPillarPreset('standard')" class="px-2 py-0.5 rounded bg-slate-900 hover:bg-slate-800 text-emerald-300 text-[10px] font-bold border border-slate-800 transition cursor-pointer">
                            ⚡ High Probability (Default)
                        </button>
                        <button type="button" onclick="setPillarPreset('scalper')" class="px-2 py-0.5 rounded bg-slate-900 hover:bg-slate-800 text-amber-300 text-[10px] font-bold border border-slate-800 transition cursor-pointer">
                            🌊 Active Scalper (Dynamic)
                        </button>
                    </div>

                    {{-- 4 Pillars Thresholds Grid with Individual Enable/Disable --}}
                    <div class="grid grid-cols-2 gap-2 pt-1 border-t border-slate-900 text-[10px]">
                        {{-- Pillar 1: Nifty 50 Stocks Breadth (BOTH Weight & Stocks) --}}
                        <div class="p-2 rounded-lg bg-slate-900/90 border border-slate-800 space-y-1">
                            <div class="flex items-center justify-between gap-1">
                                <span class="font-bold text-slate-200 block text-[10.5px] truncate">🏢 Pillar 1: Nifty 50 Stocks</span>
                                <label class="relative inline-flex items-center cursor-pointer" title="Enable or disable Pillar 1">
                                    <input type="checkbox" id="cfg-pillar1-enabled" class="sr-only peer" checked onchange="updateStrictConfluenceLabel()">
                                    <div class="w-7 h-3.5 bg-slate-800 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[1px] after:left-[1px] after:bg-white after:rounded-full after:h-2.5 after:w-2.5 after:transition-all peer-checked:bg-emerald-500"></div>
                                </label>
                            </div>
                            <div class="flex items-center justify-between gap-1">
                                <span class="text-slate-400 text-[9.5px]">Min Weight %:</span>
                                <input type="number" id="cfg-pillar-breadth-weight" min="50" max="95" step="1" value="80" class="w-16 bg-slate-950 border border-slate-700 rounded px-1.5 py-0.5 text-right font-mono font-bold text-white text-[10.5px]">
                            </div>
                            <div class="flex items-center justify-between gap-1">
                                <span class="text-slate-400 text-[9.5px]">Min Stocks %:</span>
                                <input type="number" id="cfg-pillar-breadth-stocks" min="50" max="95" step="1" value="80" class="w-16 bg-slate-950 border border-slate-700 rounded px-1.5 py-0.5 text-right font-mono font-bold text-white text-[10.5px]" title="Min % of 50 stocks (80% = 40 stocks)">
                            </div>
                        </div>

                        {{-- Pillar 2: Nifty 50 Options Flow Parity --}}
                        <div class="p-2 rounded-lg bg-slate-900/90 border border-slate-800 space-y-1">
                            <div class="flex items-center justify-between gap-1">
                                <span class="font-bold text-slate-200 block text-[10.5px] truncate">📊 Pillar 2: Nifty Options Flow</span>
                                <label class="relative inline-flex items-center cursor-pointer" title="Enable or disable Pillar 2">
                                    <input type="checkbox" id="cfg-pillar2-enabled" class="sr-only peer" checked onchange="updateStrictConfluenceLabel()">
                                    <div class="w-7 h-3.5 bg-slate-800 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[1px] after:left-[1px] after:bg-white after:rounded-full after:h-2.5 after:w-2.5 after:transition-all peer-checked:bg-cyan-500"></div>
                                </label>
                            </div>
                            <div class="flex items-center justify-between gap-1">
                                <span class="text-slate-400 text-[9.5px]">Min Flow %:</span>
                                <input type="number" id="cfg-pillar-options-flow" min="50" max="95" step="1" value="70" class="w-16 bg-slate-950 border border-slate-700 rounded px-1.5 py-0.5 text-right font-mono font-bold text-cyan-300 text-[10.5px]" title="Requires Buy or Sell flow >= 70%">
                            </div>
                            <span class="text-[9px] text-slate-500 block leading-tight">Requires BUY or SELL flow ≥ 70%</span>
                        </div>

                        {{-- Pillar 3: Trending OI & PCR Sentiment --}}
                        <div class="p-2 rounded-lg bg-slate-900/90 border border-slate-800 space-y-1">
                            <div class="flex items-center justify-between gap-1">
                                <span class="font-bold text-slate-200 block text-[10.5px] truncate">📈 Pillar 3: Trending OI</span>
                                <label class="relative inline-flex items-center cursor-pointer" title="Enable or disable Pillar 3">
                                    <input type="checkbox" id="cfg-pillar3-enabled" class="sr-only peer" checked onchange="updateStrictConfluenceLabel()">
                                    <div class="w-7 h-3.5 bg-slate-800 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[1px] after:left-[1px] after:bg-white after:rounded-full after:h-2.5 after:w-2.5 after:transition-all peer-checked:bg-indigo-500"></div>
                                </label>
                            </div>
                            <div class="flex items-center justify-between gap-1">
                                <span class="text-slate-400 text-[9.5px]">Bull Min PCR:</span>
                                <input type="number" id="cfg-pillar-oi-bull-pcr" min="0.5" max="2.5" step="0.05" value="1.05" class="w-16 bg-slate-950 border border-slate-700 rounded px-1.5 py-0.5 text-right font-mono font-bold text-emerald-400 text-[10.5px]">
                            </div>
                            <div class="flex items-center justify-between gap-1">
                                <span class="text-slate-400 text-[9.5px]">Bear Max PCR:</span>
                                <input type="number" id="cfg-pillar-oi-bear-pcr" min="0.5" max="2.5" step="0.05" value="0.95" class="w-16 bg-slate-950 border border-slate-700 rounded px-1.5 py-0.5 text-right font-mono font-bold text-rose-400 text-[10.5px]">
                            </div>
                        </div>

                        {{-- Pillar 4: 30-Level Deep Order Book --}}
                        <div class="p-2 rounded-lg bg-slate-900/90 border border-slate-800 space-y-1">
                            <div class="flex items-center justify-between gap-1">
                                <span class="font-bold text-slate-200 block text-[10.5px] truncate">🌊 Pillar 4: 30-Depth Order Book</span>
                                <label class="relative inline-flex items-center cursor-pointer" title="Enable or disable Pillar 4">
                                    <input type="checkbox" id="cfg-pillar4-enabled" class="sr-only peer" checked onchange="updateStrictConfluenceLabel()">
                                    <div class="w-7 h-3.5 bg-slate-800 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[1px] after:left-[1px] after:bg-white after:rounded-full after:h-2.5 after:w-2.5 after:transition-all peer-checked:bg-amber-500"></div>
                                </label>
                            </div>
                            <div class="flex items-center justify-between gap-1">
                                <span class="text-slate-400 text-[9.5px]">Min OBI (%):</span>
                                <input type="number" id="cfg-pillar-obi-pct" min="5" max="80" step="1" value="20" class="w-16 bg-slate-950 border border-slate-700 rounded px-1.5 py-0.5 text-right font-mono font-bold text-amber-300 text-[10.5px]">
                            </div>
                            <div class="flex items-center justify-between gap-1">
                                <span class="text-slate-400 text-[9.5px]">Min Micro Drift:</span>
                                <input type="number" id="cfg-pillar-micro-drift" min="0.05" max="5.0" step="0.05" value="0.15" class="w-16 bg-slate-950 border border-slate-700 rounded px-1.5 py-0.5 text-right font-mono font-bold text-cyan-300 text-[10.5px]">
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Category 2: Single Level Heavy Block Alert --}}
                <div class="bg-slate-950 p-3 rounded-xl border border-slate-800 space-y-2">
                    <div class="flex items-center justify-between">
                        <label class="font-bold text-white uppercase text-[11px] flex items-center gap-1.5">
                            <span>⚡ Single Level Heavy Block</span>
                            <span class="text-[10px] text-amber-400 font-normal">(Qty ≥ X)</span>
                        </label>
                        <label class="relative inline-flex items-center cursor-pointer">
                            <input type="checkbox" id="cfg-enable-block" class="sr-only peer" checked>
                            <div class="w-8 h-4 bg-slate-800 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-3 after:w-3 after:transition-all peer-checked:bg-amber-500"></div>
                        </label>
                    </div>
                    <p class="text-[10px] text-slate-400">
                        Detects and highlights resting institutional blocks at any individual price level in the 30-depth ladder.
                    </p>
                    <div class="flex items-center gap-2">
                        <input type="number" id="cfg-single-qty" min="100" step="100" class="w-full bg-slate-900 border border-slate-700 rounded-lg px-2.5 py-1.5 text-xs text-amber-300 font-bold font-mono focus:outline-none focus:border-amber-400" value="2500" placeholder="e.g. 2500">
                        <span class="text-[11px] text-slate-400 font-bold">Qty</span>
                    </div>
                    <div class="flex items-center gap-1.5 flex-wrap pt-0.5">
                        <span class="text-[9px] text-slate-500 font-bold uppercase">Presets:</span>
                        <button type="button" onclick="setSinglePreset(1000)" class="px-2 py-0.5 rounded bg-slate-900 hover:bg-slate-800 text-slate-300 text-[10px] font-mono border border-slate-800">1,000</button>
                        <button type="button" onclick="setSinglePreset(2000)" class="px-2 py-0.5 rounded bg-slate-900 hover:bg-slate-800 text-slate-300 text-[10px] font-mono border border-slate-800">2,000</button>
                        <button type="button" onclick="setSinglePreset(3500)" class="px-2 py-0.5 rounded bg-slate-900 hover:bg-slate-800 text-slate-300 text-[10px] font-mono border border-slate-800">3,500</button>
                        <button type="button" onclick="setSinglePreset(5000)" class="px-2 py-0.5 rounded bg-slate-900 hover:bg-slate-800 text-slate-300 text-[10px] font-mono border border-slate-800">5,000</button>
                        <button type="button" onclick="setSinglePreset(10000)" class="px-2 py-0.5 rounded bg-slate-900 hover:bg-slate-800 text-slate-300 text-[10px] font-mono border border-slate-800">10,000</button>
                    </div>
                </div>

                {{-- Category 2B: Aggressive Market Order (Tape Sweep) Alert --}}
                <div class="bg-slate-950 p-3 rounded-xl border border-emerald-900/60 space-y-2">
                    <div class="flex items-center justify-between">
                        <label class="font-bold text-white uppercase text-[11px] flex items-center gap-1.5">
                            <span>💥 Aggressive Market Order (Tape Sweep)</span>
                            <span class="text-[10px] text-emerald-400 font-normal">(Trade Qty ≥ X)</span>
                        </label>
                        <label class="relative inline-flex items-center cursor-pointer">
                            <input type="checkbox" id="cfg-enable-market-order" class="sr-only peer" checked>
                            <div class="w-8 h-4 bg-slate-800 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-3 after:w-3 after:transition-all peer-checked:bg-emerald-500"></div>
                        </label>
                    </div>
                    <p class="text-[10px] text-slate-400">
                        Captures aggressive executed market orders (lifting the ask offer or hitting the bid) that equal or exceed your threshold.
                    </p>
                    <div class="flex items-center gap-2">
                        <input type="number" id="cfg-market-order-qty" min="100" step="100" class="w-full bg-slate-900 border border-slate-700 rounded-lg px-2.5 py-1.5 text-xs text-emerald-300 font-bold font-mono focus:outline-none focus:border-emerald-400" value="2000" placeholder="e.g. 2000">
                        <span class="text-[11px] text-slate-400 font-bold">Qty</span>
                    </div>
                    <div class="flex items-center gap-1.5 flex-wrap pt-0.5">
                        <span class="text-[9px] text-slate-500 font-bold uppercase">Presets:</span>
                        <button type="button" onclick="setMarketOrderPreset(500)" class="px-2 py-0.5 rounded bg-slate-900 hover:bg-slate-800 text-slate-300 text-[10px] font-mono border border-slate-800">500</button>
                        <button type="button" onclick="setMarketOrderPreset(1000)" class="px-2 py-0.5 rounded bg-slate-900 hover:bg-slate-800 text-slate-300 text-[10px] font-mono border border-slate-800">1,000</button>
                        <button type="button" onclick="setMarketOrderPreset(2000)" class="px-2 py-0.5 rounded bg-slate-900 hover:bg-slate-800 text-slate-300 text-[10px] font-mono border border-slate-800">2,000</button>
                        <button type="button" onclick="setMarketOrderPreset(3500)" class="px-2 py-0.5 rounded bg-slate-900 hover:bg-slate-800 text-slate-300 text-[10px] font-mono border border-slate-800">3,500</button>
                        <button type="button" onclick="setMarketOrderPreset(5000)" class="px-2 py-0.5 rounded bg-slate-900 hover:bg-slate-800 text-slate-300 text-[10px] font-mono border border-slate-800">5,000</button>
                    </div>
                </div>

                {{-- Category 3: Continuous / Consecutive Stack Alert (Directional Rush) --}}
                <div class="bg-slate-950 p-3 rounded-xl border border-slate-800 space-y-2">
                    <div class="flex items-center justify-between">
                        <label class="font-bold text-white uppercase text-[11px] flex items-center gap-1.5">
                            <span>🌊 Continuous / Consecutive Stack</span>
                        </label>
                        <label class="relative inline-flex items-center cursor-pointer">
                            <input type="checkbox" id="cfg-enable-stack" class="sr-only peer" checked>
                            <div class="w-8 h-4 bg-slate-800 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-3 after:w-3 after:transition-all peer-checked:bg-emerald-500"></div>
                        </label>
                    </div>
                    <p class="text-[10px] text-slate-400">
                        Flags when multiple continuous price levels are all stacked with heavy size, revealing institutional push in that direction.
                    </p>

                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <span class="text-[10px] text-slate-400 font-bold block mb-1">Consecutive Levels:</span>
                            <select id="cfg-stack-count" class="w-full bg-slate-900 border border-slate-700 rounded-lg px-2 py-1.5 text-xs text-white font-bold cursor-pointer focus:outline-none">
                                <option value="2">2 Levels in a row</option>
                                <option value="3" selected>3 Levels in a row (Recommended)</option>
                                <option value="4">4 Levels in a row</option>
                                <option value="5">5 Levels in a row</option>
                            </select>
                        </div>
                        <div>
                            <span class="text-[10px] text-slate-400 font-bold block mb-1">Min Qty Each Level:</span>
                            <div class="flex items-center gap-1">
                                <input type="number" id="cfg-stack-qty" min="100" step="100" class="w-full bg-slate-900 border border-slate-700 rounded-lg px-2 py-1.5 text-xs text-cyan-300 font-bold font-mono focus:outline-none focus:border-cyan-400" value="1500" placeholder="1500">
                                <span class="text-[10px] text-slate-400 font-bold">Qty</span>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Category 4: Audio Alarm Toggles & Selectable Sound Profiles --}}
                <div class="bg-slate-950 p-3 rounded-xl border border-slate-800 space-y-2.5">
                    <div class="flex items-center justify-between">
                        <div>
                            <span class="font-bold text-white text-[11px] block">🔊 Master Sound Alarms</span>
                            <span class="text-[10px] text-slate-400">Play directional acoustic chimes upon alerts</span>
                        </div>
                        <label class="relative inline-flex items-center cursor-pointer">
                            <input type="checkbox" id="cfg-sound-master" class="sr-only peer" checked>
                            <div class="w-8 h-4 bg-slate-800 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-3 after:w-3 after:transition-all peer-checked:bg-amber-500"></div>
                        </label>
                    </div>

                    {{-- Individual Audio Toggles by Category --}}
                    <div class="pt-2 border-t border-slate-900 grid grid-cols-1 sm:grid-cols-3 gap-2">
                        <label class="flex items-center gap-2 p-1.5 rounded-lg bg-slate-900/80 border border-slate-800 cursor-pointer">
                            <input type="checkbox" id="cfg-sound-stack" class="rounded bg-slate-800 border-slate-700 text-amber-500 focus:ring-0 cursor-pointer" checked>
                            <span class="text-[10px] font-bold text-slate-300">Blocks &amp; Stacks</span>
                        </label>
                        <label class="flex items-center gap-2 p-1.5 rounded-lg bg-slate-900/80 border border-slate-800 cursor-pointer">
                            <input type="checkbox" id="cfg-sound-market" class="rounded bg-slate-800 border-slate-700 text-emerald-500 focus:ring-0 cursor-pointer" checked>
                            <span class="text-[10px] font-bold text-slate-300">Market Orders</span>
                        </label>
                        <label class="flex items-center gap-2 p-1.5 rounded-lg bg-slate-900/80 border border-slate-800 cursor-pointer">
                            <input type="checkbox" id="cfg-sound-strategy" class="rounded bg-slate-800 border-slate-700 text-indigo-500 focus:ring-0 cursor-pointer" checked>
                            <span class="text-[10px] font-bold text-slate-300">Confluence Strategy</span>
                        </label>
                    </div>

                    {{-- 5 Sound Profile Selector & Live Test Buttons --}}
                    <div class="pt-2 border-t border-slate-800/80 space-y-2">
                        <div class="flex items-center justify-between">
                            <label class="text-[10px] text-slate-400 font-bold uppercase tracking-wider block">Sound Profile (5 Available):</label>
                            <span class="text-[9px] text-amber-400 font-bold">Synthesized Zero-Lag Web Audio</span>
                        </div>
                        <div class="space-y-2">
                            <select id="cfg-sound-profile" class="w-full bg-slate-900 border border-slate-700 rounded-lg px-2.5 py-2 text-xs text-white font-bold cursor-pointer focus:outline-none focus:border-amber-400">
                                <option value="crystal">🔔 1. Crystal Chime (Harmonic Bell)</option>
                                <option value="radar">📡 2. Radar Sonar Pulse (Submarine Ping)</option>
                                <option value="laser">⚡ 3. Cyber Laser Sweep (Sci-Fi Warp)</option>
                                <option value="marimba">🎶 4. Warm Marimba (3-Tone Arpeggio)</option>
                                <option value="tactical">🎯 5. Tactical Double-Pip (Dual Click)</option>
                            </select>
                            
                            {{-- Test Buttons: Bull & Bear full width 2-column grid --}}
                            <div class="grid grid-cols-2 gap-2">
                                <button type="button" onclick="testCurrentSound('BUY')" title="Test Bullish tone" class="w-full py-2 px-3 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white font-black text-xs flex items-center justify-center gap-1.5 transition shadow-md shadow-emerald-600/20 active:scale-95 cursor-pointer">
                                    <span>▶️ Test Bull Tone</span>
                                </button>
                                <button type="button" onclick="testCurrentSound('SELL')" title="Test Bearish tone" class="w-full py-2 px-3 rounded-lg bg-rose-600 hover:bg-rose-500 text-white font-black text-xs flex items-center justify-center gap-1.5 transition shadow-md shadow-rose-600/20 active:scale-95 cursor-pointer">
                                    <span>▶️ Test Bear Tone</span>
                                </button>
                            </div>
                        </div>
                        <p class="text-[9px] text-slate-500 leading-tight">
                            Sounds automatically modulate higher in pitch for Bullish signals and lower in pitch for Bearish signals.
                        </p>
                    </div>
                </div>

                {{-- Category 5: Auto-Log Opportunities to Journal --}}
                <div class="bg-slate-950 p-3 rounded-xl border border-slate-800 space-y-1.5">
                    <div class="flex items-center justify-between">
                        <div>
                            <span class="font-bold text-white text-[11px] block">📝 Auto-Log Opportunities to Journal</span>
                            <span class="text-[10px] text-slate-400">Record every high-confluence entry alert to database</span>
                        </div>
                        <label class="relative inline-flex items-center cursor-pointer">
                            <input type="checkbox" id="cfg-autolog-journal" class="sr-only peer" checked>
                            <div class="w-8 h-4 bg-slate-800 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-3 after:w-3 after:transition-all peer-checked:bg-indigo-600"></div>
                        </label>
                    </div>
                    <p class="text-[9px] text-slate-500 leading-tight">
                        Whenever an entry setup triggers (Confluence or Liquidity Stacks), saves entry, SL, target, and tracks live outcome for performance auditing.
                    </p>
                </div>

            </div>

            {{-- ════════ TAB 2 PANE: 0CLICK.IN TRADE WEBHOOK & API EXECUTION ════════ --}}
            <div id="tab-pane-api" class="space-y-3 p-4 text-xs overflow-y-auto flex-1 custom-scrollbar max-h-[68vh] hidden">
                
                {{-- Category 6: 0Click.in Trade Webhook & API Dispatch (Contract v1.0) --}}
                <div class="bg-slate-950 p-3 rounded-xl border border-sky-900/40 space-y-2.5">
                    <div class="flex items-center justify-between border-b border-slate-900 pb-2">
                        <div class="flex items-center gap-1.5">
                            <span class="font-bold text-white text-[11px]">⚡ 0Click.in Trade Webhook &amp; Logs</span>
                            <span class="text-[9px] bg-sky-950 text-sky-300 border border-sky-700/60 px-1.5 py-0.2 rounded font-mono">Contract v1.0</span>
                        </div>
                        <label class="flex items-center gap-1.5 cursor-pointer text-[10px] font-bold text-slate-300">
                            <input type="checkbox" id="zc-auto-log-toggle" checked class="accent-sky-500 w-3 h-3 cursor-pointer">
                            <span>Auto-Log Internally</span>
                        </label>
                    </div>

                    {{-- Dispatch Toggle Row --}}
                    <div class="flex items-center justify-between p-2 rounded-lg bg-slate-900/90 border border-slate-800">
                        <div>
                            <div class="text-[11px] font-bold text-white flex items-center gap-1.5">
                                <span>Dispatch to 0click.in Webhook</span>
                                <span id="zc-mode-badge" class="px-1.5 py-0.2 rounded text-[8.5px] font-mono bg-purple-500/20 text-purple-300 border border-purple-500/40">SIMULATION</span>
                            </div>
                            <div class="text-[9.5px] text-slate-400">Off = Save logs internally only; On = Auto-dispatch to 0click.in API</div>
                        </div>
                        <label class="relative inline-flex items-center cursor-pointer">
                            <input type="checkbox" id="zc-forward-toggle" class="sr-only peer">
                            <div class="w-8 h-4 bg-slate-800 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-3 after:w-3 after:transition-all peer-checked:bg-sky-500"></div>
                        </label>
                    </div>

                    {{-- Trade Strategy Style Selection (Option Selling vs Option Buying) --}}
                    <div class="p-2.5 rounded-xl bg-slate-900/90 border border-indigo-900/40 space-y-1.5">
                        <div class="flex items-center justify-between">
                            <label class="text-[11px] font-bold text-white flex items-center gap-1">
                                <span>👑 Preferred Execution Strategy:</span>
                            </label>
                            <span class="text-[9px] text-amber-300 font-bold font-mono">Statistical Edge</span>
                        </div>
                        <select id="zc-trade-style" class="w-full bg-slate-950 border border-slate-700 rounded-lg px-2.5 py-1.5 text-xs text-amber-300 font-bold focus:outline-none focus:border-amber-400 cursor-pointer">
                            <option value="OPTION_SELLING" selected>👑 Option Selling (Writing - Theta Decay Advantage) [Recommended]</option>
                            <option value="OPTION_BUYING">🚀 Option Buying (Directional Momentum Breakout)</option>
                        </select>
                        <p class="text-[9.5px] text-slate-400 leading-tight">
                            <span class="text-emerald-400 font-bold">Option Selling:</span> Bull trend sells ITM PE; Bear trend sells ITM CE to profit from time decay and high win-rate POP.<br>
                            <span class="text-sky-400 font-bold">Option Buying:</span> Buys ATM CE/PE for fast scalp momentum.
                        </p>
                    </div>

                    {{-- Webhook Connection Details --}}
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-[10px]">
                        <div>
                            <label class="text-slate-400 font-bold block mb-0.5">0Click Webhook URL</label>
                            <input type="text" id="zc-webhook-url" value="https://0click.in/api/webhook/tradingview" class="w-full bg-slate-900 border border-slate-700 rounded-lg px-2 py-1 text-xs text-white font-mono focus:outline-none focus:border-sky-400">
                        </div>
                        <div>
                            <label class="text-amber-300 font-bold block mb-0.5">🔑 Security Token ("X-Webhook-Token")</label>
                            <div class="relative flex items-center">
                                <input type="password" id="zc-webhook-token" placeholder="Paste your 0click token (tv_sec_...)" class="w-full bg-slate-900 border border-slate-700 rounded-lg px-2 py-1 pr-8 text-xs text-amber-200 font-mono focus:outline-none focus:border-amber-400">
                                <button type="button" id="btn-toggle-zc-token" onclick="toggleZcTokenVisibility()" title="Show / Hide Token" class="absolute right-2 text-slate-400 hover:text-white text-xs cursor-pointer">👁️</button>
                            </div>
                        </div>
                    </div>

                    {{-- Order Sizing & SL / Target Parameters --}}
                    <div class="space-y-2 pt-2 border-t border-slate-900">
                        <div class="flex items-center justify-between text-[10.5px] font-bold text-white">
                            <span class="flex items-center gap-1.5">
                                <span>🎯 Stop Loss (SL) &amp; Profit Target (TP) Restructure</span>
                            </span>
                            <span class="text-[9.5px] text-emerald-400 font-mono">Candle Extreme ± Buffer</span>
                        </div>

                        <div class="grid grid-cols-2 sm:grid-cols-5 gap-2 text-[10px]">
                            <div>
                                <label class="text-slate-400 block mb-0.5">Execution Mode</label>
                                <select id="zc-mode-select" onchange="updateZcModeBadge()" class="w-full bg-slate-900 border border-slate-700 rounded-lg px-1.5 py-1 text-xs text-white font-bold focus:outline-none focus:border-sky-400 cursor-pointer">
                                    <option value="SIMULATION" selected>SIMULATION</option>
                                    <option value="LIVE">LIVE</option>
                                </select>
                            </div>

                            <div>
                                <label class="text-slate-400 block mb-0.5">Lots</label>
                                <input type="number" id="zc-lots-input" value="1" min="1" max="100" class="w-full bg-slate-900 border border-slate-700 rounded-lg px-2 py-1 text-xs text-white font-mono focus:outline-none">
                            </div>

                            <div>
                                <label class="text-slate-400 block mb-0.5">SL & TP Reference Basis</label>
                                <select id="zc-protection-basis-select" onchange="updateZcBasisHint()" class="w-full bg-slate-900 border border-slate-700 rounded-lg px-1.5 py-1 text-xs text-sky-300 font-bold focus:outline-none focus:border-sky-400 cursor-pointer">
                                    <option value="STRIKE" selected>🎯 Strike / Option Premium (Pts)</option>
                                    <option value="NIFTY">📈 NIFTY 50 Spot (Index Pts)</option>
                                </select>
                            </div>

                            <div>
                                <label class="text-rose-400 font-bold block mb-0.5" id="lbl-zc-sl-pts">SL (Points)</label>
                                <input type="number" id="zc-sl-pts-input" oninput="updateZcBasisHint()" value="20" min="0" max="500" class="w-full bg-slate-900 border border-slate-700 rounded-lg px-2 py-1 text-xs text-rose-300 font-mono font-bold focus:outline-none">
                            </div>

                            <div>
                                <label class="text-emerald-400 font-bold block mb-0.5" id="lbl-zc-tp-pts">TP (Points)</label>
                                <input type="number" id="zc-tp-pts-input" oninput="updateZcBasisHint()" value="20" min="1" max="1000" class="w-full bg-slate-900 border border-slate-700 rounded-lg px-2 py-1 text-xs text-emerald-300 font-mono font-bold focus:outline-none">
                            </div>
                        </div>

                        {{-- Dynamic Protection Formula Hint --}}
                        <div id="zc-basis-hint-box" class="px-2.5 py-1.5 rounded-lg bg-sky-950/40 border border-sky-500/30 text-[10px] text-sky-200 flex items-center gap-2">
                            <span class="text-xs">💡</span>
                            <span id="zc-basis-hint-text"><b>Strike Basis:</b> If Option Entry is ₹135 with 20 SL & 20 TP &rarr; <b>SL: ₹155.00</b> (+20), <b>Target: ₹115.00</b> (-20) on option selling decay.</span>
                        </div>

                        {{-- Optional Portfolio MTM Amount Protection Row --}}
                        <div class="p-2 rounded-lg bg-slate-900/60 border border-slate-800 space-y-1.5">
                            <div class="text-[10.5px] font-bold text-slate-300 flex items-center gap-1.5">
                                <span>🛡️ Portfolio MTM Protection (₹ Amount)</span>
                                <span class="text-[9px] text-slate-500 font-normal">(Optional dual protection running simultaneously in 0Click)</span>
                            </div>
                            <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                                <div>
                                    <label class="text-emerald-400 font-bold text-[9.5px] block mb-0.5">Target Profit (₹)</label>
                                    <input type="number" id="zc-mtm-target-input" placeholder="e.g. 5000" class="w-full bg-slate-950 border border-slate-700 rounded-lg px-2 py-1 text-xs text-emerald-300 font-mono focus:outline-none">
                                </div>
                                <div>
                                    <label class="text-rose-400 font-bold text-[9.5px] block mb-0.5">Max Stop Loss (₹)</label>
                                    <input type="number" id="zc-mtm-loss-input" placeholder="e.g. 3000" class="w-full bg-slate-950 border border-slate-700 rounded-lg px-2 py-1 text-xs text-rose-300 font-mono focus:outline-none">
                                </div>
                                <div class="flex items-center gap-2 pt-3 sm:pt-4">
                                    <input type="checkbox" id="zc-mtm-auto-trail" class="accent-amber-400 h-3.5 w-3.5 cursor-pointer">
                                    <label for="zc-mtm-auto-trail" class="text-[10px] font-bold text-amber-300 cursor-pointer">Auto-Trail MTM</label>
                                </div>
                            </div>
                        </div>

                        {{-- Secondary Runner Target --}}
                        <div class="flex items-center justify-between p-2 rounded-lg bg-slate-900/60 border border-slate-800">
                            <div>
                                <div class="text-[10.5px] font-bold text-slate-300 flex items-center gap-1">
                                    <span>🚀 Secondary Runner Target (TP2):</span>
                                </div>
                                <div class="text-[9px] text-slate-500">Optional extended target for trend runners (default: 150 pts)</div>
                            </div>
                            <div class="flex items-center gap-1">
                                <input type="number" id="zc-tp2-pts-input" value="150" min="20" max="600" class="w-20 bg-slate-900 border border-slate-700 rounded px-2 py-0.5 text-xs text-cyan-300 font-mono focus:outline-none">
                                <span class="text-[10px] text-slate-400 font-bold">pts</span>
                            </div>
                        </div>

                        {{-- Daily Trade Frequency Restriction & Guard --}}
                        <div class="p-2.5 rounded-xl bg-slate-900/90 border border-amber-500/30 space-y-2">
                            <div class="flex items-center justify-between flex-wrap gap-2">
                                <div class="flex items-center gap-2">
                                    <label class="relative inline-flex items-center cursor-pointer">
                                        <input type="checkbox" id="zc-enable-daily-cap" onchange="toggleDailyCapInput(this.checked)" class="sr-only peer">
                                        <div class="w-8 h-4 bg-slate-800 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-3 after:w-3 after:transition-all peer-checked:bg-amber-500"></div>
                                    </label>
                                    <div>
                                        <div class="text-[11px] font-bold text-amber-300 flex items-center gap-1.5 flex-wrap">
                                            <span>Max API Executed Trades Per Day:</span>
                                            <span id="zc-daily-trades-badge" class="px-1.5 py-0.2 rounded text-[9px] font-mono font-bold bg-amber-500/20 text-amber-300 border border-amber-500/40">0 / 3 Dispatched Today</span>
                                        </div>
                                    </div>
                                </div>
                                <div id="zc-daily-cap-input-wrap" class="flex items-center gap-1.5 shrink-0 ml-auto transition-opacity">
                                    <input type="number" id="zc-max-daily-trades" value="3" min="0" max="100" placeholder="3" class="w-16 bg-slate-950 border border-amber-500/50 rounded-lg px-2 py-1 text-xs text-amber-300 font-mono font-black focus:outline-none focus:border-amber-400 text-center">
                                    <span class="text-[10px] text-slate-400 font-bold">trades</span>
                                </div>
                            </div>
                            <div class="text-[9.5px] text-slate-400 leading-tight">
                                Turn OFF or enter <strong>0</strong> for <strong>Unlimited</strong> API trades. When enabled (default 3), auto-dispatch to Broker/0Click locks after reaching this daily count, while confluence signals continue scanning and showing live on screen.
                            </div>
                        </div>

                        {{-- Earliest API Execution Time Restriction --}}
                        <div class="p-2.5 rounded-xl bg-slate-900/90 border border-indigo-500/30 space-y-2">
                            <div class="flex items-center justify-between flex-wrap gap-2">
                                <div class="flex items-center gap-2">
                                    <label class="relative inline-flex items-center cursor-pointer">
                                        <input type="checkbox" id="zc-enable-time-restriction" onchange="toggleTimeRestrictionInput(this.checked)" class="sr-only peer">
                                        <div class="w-8 h-4 bg-slate-800 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-3 after:w-3 after:transition-all peer-checked:bg-indigo-500"></div>
                                    </label>
                                    <div>
                                        <div class="text-[11px] font-bold text-indigo-300 flex items-center gap-1.5 flex-wrap">
                                            <span>Earliest API Execution Start Time:</span>
                                            <span id="zc-time-restriction-badge" class="px-1.5 py-0.2 rounded text-[9px] font-mono font-bold bg-indigo-500/20 text-indigo-300 border border-indigo-500/40">Active after 09:30 AM</span>
                                        </div>
                                    </div>
                                </div>
                                <div id="zc-time-restriction-input-wrap" class="flex items-center gap-1.5 shrink-0 ml-auto transition-opacity">
                                    <input type="time" id="zc-api-start-time" value="09:30" class="w-24 bg-slate-950 border border-indigo-500/50 rounded-lg px-2 py-1 text-xs text-indigo-300 font-mono font-black focus:outline-none focus:border-indigo-400 text-center">
                                    <span class="text-[10px] text-slate-400 font-bold">IST</span>
                                </div>
                            </div>
                            <div class="text-[9.5px] text-slate-400 leading-tight">
                                Confluence signals, sound chimes, and Journal tracking operate uninterrupted from market open (09:15). When enabled, automated broker/0Click API order execution is locked until this time (default <strong>09:30 AM</strong>) to avoid market open volatility.
                            </div>
                        </div>

                        {{-- Test Dispatch Buttons & Live Status Box --}}
                        <div class="pt-1.5 space-y-1.5">
                            <div class="flex items-center gap-2">
                                <button type="button" onclick="testZeroClickWebhook('BUY')" title="Send a simulated test Bullish Call to 0click.in" class="flex-1 py-1.5 px-2.5 rounded-lg bg-emerald-950 hover:bg-emerald-900 text-emerald-300 border border-emerald-700/60 text-[10.5px] font-bold transition flex items-center justify-center gap-1 cursor-pointer">
                                    <span>Preview Bull Call</span>
                                </button>
                                <button type="button" onclick="testZeroClickWebhook('SELL')" title="Send a simulated test Bearish Call to 0click.in" class="flex-1 py-1.5 px-2.5 rounded-lg bg-rose-950 hover:bg-rose-900 text-rose-300 border border-rose-700/60 text-[10.5px] font-bold transition flex items-center justify-center gap-1 cursor-pointer">
                                    <span>Preview Bear Call</span>
                                </button>
                            </div>
                            <div id="zc-test-status-box" class="hidden p-2 rounded-lg bg-slate-900 border text-[9.5px] font-mono whitespace-pre-wrap"></div>
                        </div>
                    </div>
                </div>

            </div>

            {{-- Actions --}}
            <div class="flex items-center justify-between px-4 py-3 border-t border-slate-800 bg-slate-950/90">
                <button type="button" onclick="resetAlertDefaults()" class="text-xs text-slate-400 hover:text-white font-semibold cursor-pointer">
                    Reset Defaults
                </button>
                <div class="flex items-center gap-2">
                    <button type="button" onclick="toggleSettingsModal(false)" class="px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-750 text-slate-300 text-xs font-bold transition cursor-pointer">
                        Cancel
                    </button>
                    <button type="button" onclick="saveAlertSettings()" class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-black shadow-md transition cursor-pointer">
                        Save &amp; Apply
                    </button>
                </div>
            </div>

        </div>
    </div>

    {{-- ════════════════════════ 3B. MODAL: 0CLICK DISPATCH CONFIRMATION SAFETY GUARD ════════════════════════ --}}
    <div id="modal-dispatch-confirm" onclick="if (event.target === this) closeDispatchConfirmModal()" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black/80 backdrop-blur-xs p-3">
        <div class="bg-slate-900 border border-slate-800 rounded-2xl max-w-md w-full flex flex-col shadow-2xl overflow-hidden ring-1 ring-purple-500/30">
            
            {{-- Header --}}
            <div class="flex items-center justify-between border-b border-slate-800 px-4 py-3 bg-gradient-to-r from-purple-950/60 to-slate-950">
                <div class="flex items-center gap-2">
                    <span class="text-xl">⚡</span>
                    <div>
                        <h3 class="text-sm font-black text-white">Confirm 0Click API Order Dispatch</h3>
                        <p class="text-[10px] text-purple-300/80">Safety Check: Verify order parameters before transmitting</p>
                    </div>
                </div>
                <button type="button" onclick="closeDispatchConfirmModal()" class="text-slate-400 hover:text-white p-1 rounded-lg bg-slate-900 hover:bg-slate-800 text-sm cursor-pointer">
                    ✕
                </button>
            </div>

            {{-- Body --}}
            <div class="p-4 space-y-3 text-xs">
                
                {{-- Order Summary Box --}}
                <div class="p-3 rounded-xl bg-slate-950 border border-slate-800 space-y-2">
                    <div class="flex items-center justify-between">
                        <span id="confirm-modal-action-badge" class="px-2 py-0.5 rounded font-black text-[10px] bg-emerald-500/20 text-emerald-300 border border-emerald-500/40">
                            ▲ CALL / LONG
                        </span>
                        <span id="confirm-modal-style-badge" class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-amber-500/15 text-amber-300 border border-amber-500/30">
                            👑 OPTION SELLING
                        </span>
                    </div>

                    <div class="flex items-center justify-between pt-1">
                        <div>
                            <div class="text-[10px] text-slate-400 uppercase font-bold">Suggested Contract</div>
                            <div id="confirm-modal-contract" class="text-sm sm:text-base font-black text-white font-mono">NIFTY 23450 PE</div>
                        </div>
                        <div class="text-right">
                            <div class="text-[10px] text-slate-400 uppercase font-bold">Execution Size</div>
                            <div id="confirm-modal-lots" class="text-sm font-black text-amber-300 font-mono">1 Lot (25 Qty)</div>
                        </div>
                    </div>

                    {{-- Entry / SL / Target row --}}
                    <div class="grid grid-cols-3 gap-1.5 pt-2 border-t border-slate-900 text-center font-mono">
                        <div class="p-1.5 rounded-lg bg-slate-900/80 border border-slate-800">
                            <span class="text-[9px] text-slate-400 block font-sans">Opt Entry</span>
                            <strong id="confirm-modal-entry" class="text-white text-xs">₹154</strong>
                        </div>
                        <div class="p-1.5 rounded-lg bg-slate-900/80 border border-slate-800">
                            <span class="text-[9px] text-slate-400 block font-sans">Stop Loss</span>
                            <strong id="confirm-modal-sl" class="text-rose-400 text-xs">₹182</strong>
                        </div>
                        <div class="p-1.5 rounded-lg bg-slate-900/80 border border-slate-800">
                            <span class="text-[9px] text-slate-400 block font-sans">Target</span>
                            <strong id="confirm-modal-target" class="text-emerald-400 text-xs">₹79</strong>
                        </div>
                    </div>
                </div>

                {{-- Mode & Destination Details --}}
                <div class="p-2.5 rounded-xl bg-slate-950/80 border border-slate-800/80 space-y-1 text-[10.5px]">
                    <div class="flex items-center justify-between">
                        <span class="text-slate-400">Target Mode:</span>
                        <span id="confirm-modal-mode" class="px-1.5 py-0.2 rounded font-mono font-bold text-[9.5px] bg-purple-500/20 text-purple-300 border border-purple-500/40">SIMULATION</span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-slate-400">Webhook URL:</span>
                        <span id="confirm-modal-url" class="font-mono text-slate-300 truncate max-w-[200px]" title="0click.in">0click.in</span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-slate-400">Trigger Setup:</span>
                        <span id="confirm-modal-reason" class="text-amber-300/90 truncate max-w-[200px]">Liquidity Event</span>
                    </div>
                </div>

                {{-- Opening Time Restriction Notice (visible if executing before configured start time) --}}
                <div id="confirm-modal-time-warn" class="hidden text-[10px] flex items-start gap-1.5 leading-tight p-2 rounded-lg bg-indigo-500/15 border border-indigo-500/30 text-indigo-300">
                    <span class="text-indigo-400 text-xs shrink-0">🕒</span>
                    <span id="confirm-modal-time-warn-text">Opening Time Alert: Current time is before configured 09:30 AM API execution time. Manual dispatch will override and execute immediately.</span>
                </div>

                {{-- Safety notice --}}
                <div class="text-[10px] text-slate-400 flex items-start gap-1.5 leading-tight p-1.5 rounded-lg bg-amber-500/10 border border-amber-500/20 text-amber-300/90">
                    <span class="text-amber-400 text-xs">⚠️</span>
                    <span>Confirming will immediately transmit this order instruction to your 0Click broker webhook.</span>
                </div>

            </div>

            {{-- Actions --}}
            <div class="flex items-center justify-end gap-2 px-4 py-3 border-t border-slate-800 bg-slate-950">
                <button type="button" onclick="closeDispatchConfirmModal()" class="px-3.5 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-750 text-slate-300 text-xs font-bold transition cursor-pointer">
                    Cancel
                </button>
                <button type="button" id="btn-execute-confirmed-dispatch" onclick="executeConfirmedDispatch()" class="px-4 py-1.5 rounded-lg bg-gradient-to-r from-purple-600 to-indigo-600 hover:from-purple-500 hover:to-indigo-500 text-white text-xs font-black shadow-lg shadow-purple-500/25 transition flex items-center gap-1.5 cursor-pointer active:scale-95">
                    <span class="text-amber-300 font-black">⚡</span>
                    <span>Yes, Dispatch Order</span>
                </button>
            </div>

        </div>
    </div>

    {{-- ════════════════════════ 3C. MODAL: ENTERPRISE CUMULATIVE EOD REPORT ════════════════════════ --}}
    <div id="modal-cumulative-report" onclick="if (event.target === this) closeCumulativeReportModal()" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black/85 backdrop-blur-xs p-2 sm:p-4">
        <div class="bg-slate-900 border border-slate-800 rounded-2xl max-w-4xl w-full max-h-[92vh] flex flex-col shadow-2xl overflow-hidden ring-1 ring-amber-500/30">
            
            {{-- Header --}}
            <div class="flex items-center justify-between border-b border-slate-800 px-4 py-3 bg-gradient-to-r from-slate-950 via-slate-900 to-indigo-950">
                <div class="flex items-center gap-2.5">
                    <span class="text-xl">🏛️</span>
                    <div>
                        <div class="flex items-center gap-2">
                            <h3 class="text-sm sm:text-base font-black text-white">Institutional EOD Cumulative Report</h3>
                            <span id="modal-report-badge" class="px-2 py-0.2 rounded text-[10px] font-black uppercase bg-amber-500/20 text-amber-300 border border-amber-500/40">
                                SYNTHESIS
                            </span>
                        </div>
                        <p class="text-[10px] text-slate-400">Order Flow Alerts, Journal Audit, Range Dominance &amp; Tomorrow S/R Playbook</p>
                    </div>
                </div>

                <div class="flex items-center gap-2">
                    <input type="date" id="modal-report-date-input" value="{{ $workingDate }}" onchange="fetchModalCumulativeReport(this.value)" class="bg-slate-950 text-amber-300 text-xs font-mono font-bold rounded-lg px-2 py-1 border border-slate-800 focus:outline-none cursor-pointer">
                    
                    <a id="btn-modal-report-fullscreen" href="{{ route('order-flow-depth.report') }}?date={{ $workingDate }}" target="_blank" class="px-2.5 py-1 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-bold transition flex items-center gap-1 shadow-sm" title="Open Full-Screen Dashboard">
                        <span>↗</span>
                        <span class="hidden sm:inline">Full Screen</span>
                    </a>

                    <button type="button" onclick="closeCumulativeReportModal()" class="text-slate-400 hover:text-white p-1 rounded-lg bg-slate-900 hover:bg-slate-800 text-sm cursor-pointer">
                        ✕
                    </button>
                </div>
            </div>

            {{-- Modal Body: Dynamic Report Content --}}
            <div id="modal-report-content" class="p-4 overflow-y-auto custom-scrollbar flex-1 space-y-4 text-xs">
                <div class="flex flex-col items-center justify-center py-12 text-slate-400 space-y-2">
                    <span class="text-2xl animate-spin">⚡</span>
                    <p class="text-xs font-mono">Synthesizing institutional microstructure data...</p>
                </div>
            </div>

            {{-- Footer --}}
            <div class="flex items-center justify-between px-4 py-2.5 border-t border-slate-800 bg-slate-950 text-xs">
                <span class="text-[10px] text-slate-400 font-mono">Enterprise Microstructure AI Engine</span>
                <div class="flex items-center gap-2">
                    <button type="button" onclick="copyModalDeskBrief()" class="px-3 py-1 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-200 text-xs font-bold transition flex items-center gap-1 cursor-pointer">
                        <span>📋</span>
                        <span>Copy Brief</span>
                    </button>
                    <button type="button" onclick="closeCumulativeReportModal()" class="px-3 py-1 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 text-xs font-bold transition cursor-pointer">
                        Close
                    </button>
                </div>
            </div>

        </div>
    </div>

    {{-- ════════════ HIGH-CONVICTION ORDER FLOW ALARM POPUP MODAL (PERSISTENT AUDIO RINGING) ════════════ --}}
    <div id="flow-alarm-popup-modal" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black/85 backdrop-blur-md p-3 sm:p-4">
        <div class="bg-gradient-to-br from-slate-900 via-slate-900 to-slate-950 border-2 border-emerald-500/80 rounded-2xl max-w-lg w-full p-4 sm:p-5 shadow-2xl relative space-y-3.5 ring-2 ring-emerald-500/30 animate-in fade-in duration-200">
            {{-- Header --}}
            <div class="flex items-center justify-between border-b border-slate-800 pb-2.5">
                <div class="flex items-center gap-2">
                    <span class="text-xl animate-bounce">🚨</span>
                    <div>
                        <span class="text-[9.5px] font-black uppercase text-amber-400 tracking-wider block">Institutional Order Flow Alert</span>
                        <h3 id="flow-popup-title" class="text-sm sm:text-base font-black text-white leading-tight">
                            HIGH-CONVICTION SQUEEZE DETECTED
                        </h3>
                    </div>
                </div>
                <button type="button" onclick="stopFlowAlarmRinging()" class="px-2 py-1 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white text-xs font-bold transition flex items-center gap-1 cursor-pointer" title="Stop Audio Alarm & Close (Esc)">
                    <span>✕ Dismiss (Esc)</span>
                </button>
            </div>

            {{-- Big Conviction Banner --}}
            <div id="flow-popup-conviction-box" class="p-3 rounded-xl bg-emerald-500/15 border border-emerald-500/40 text-center space-y-1">
                <div class="flex items-center justify-center gap-2">
                    <span id="flow-popup-score-badge" class="px-3 py-1 rounded-full text-xs font-black bg-emerald-500 text-slate-950 shadow-md">
                        🟢 88% BULLISH CONVICTION
                    </span>
                    <span id="flow-popup-time-badge" class="px-2 py-0.5 rounded font-mono text-[10px] bg-slate-900 text-emerald-300 border border-emerald-500/30">
                        14:24:05
                    </span>
                </div>
                <p id="flow-popup-core-msg" class="text-xs text-slate-200 font-medium">
                    Whale Ride active + 4.99x Buyer Dominance + Air Pocket ahead!
                </p>
            </div>

            {{-- Target Trajectory & Stop Loss --}}
            <div class="grid grid-cols-2 gap-2 text-xs font-mono">
                <div class="p-2 rounded-lg bg-slate-950 border border-slate-800">
                    <span class="text-[9px] uppercase font-bold text-slate-400 block font-sans">15–30M Target</span>
                    <span id="flow-popup-target" class="text-sm font-black text-emerald-300 block mt-0.5">₹25,500 (+28 pts)</span>
                    <span class="text-[8.5px] text-slate-500 font-sans">TD RES Magnet</span>
                </div>
                <div class="p-2 rounded-lg bg-slate-950 border border-slate-800">
                    <span class="text-[9px] uppercase font-bold text-slate-400 block font-sans">Concrete Spot SL</span>
                    <span id="flow-popup-sl" class="text-sm font-black text-rose-400 block mt-0.5">₹25,465</span>
                    <span class="text-[8.5px] text-slate-500 font-sans">Behind TD SUP (882k)</span>
                </div>
            </div>

            {{-- Strategy Suggestion --}}
            <div class="p-2.5 rounded-lg bg-slate-950 border border-slate-800 space-y-1">
                <span class="text-[9px] font-black uppercase text-amber-400 tracking-wider block">Recommended Strategy:</span>
                <p id="flow-popup-strategy" class="text-xs text-slate-200">
                    <strong class="text-indigo-300">80% Edge:</strong> Sell NIFTY 25,450 PE on minor dip. Or <strong class="text-fuchsia-300">Momentum:</strong> Buy 25,500 CE with strict 5 pt SL.
                </p>
            </div>

            {{-- Actions --}}
            <div class="flex items-center gap-2 pt-1">
                <a href="{{ route('nifty.option.trader') }}" target="_blank" onclick="stopFlowAlarmRinging()" class="flex-1 py-2 px-3 rounded-xl bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-500 hover:to-teal-500 text-white font-black text-xs text-center transition shadow-lg flex items-center justify-center gap-1.5 cursor-pointer">
                    <span>🎯 Open 0Click Execution Desk</span>
                    <span>↗</span>
                </a>
                <button type="button" onclick="stopFlowAlarmRinging()" class="py-2 px-4 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-300 font-bold text-xs transition cursor-pointer">
                    ✕ Stop Alarm
                </button>
            </div>
        </div>
    </div>

    {{-- ════════════ HISTORICAL STATE INSPECTOR MODAL (CLICK-TO-INSPECT LOG) ════════════ --}}
    <div id="flow-inspect-state-modal" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black/80 backdrop-blur-xs p-3 sm:p-4">
        <div class="bg-slate-900 border border-slate-800 rounded-2xl max-w-lg w-full p-4 shadow-2xl relative space-y-3">
            <div class="flex items-center justify-between border-b border-slate-800 pb-2">
                <div class="flex items-center gap-2 font-mono">
                    <span class="text-lg">🔍</span>
                    <div>
                        <span class="text-[9px] font-black uppercase text-slate-400 tracking-wider block">Snapshot Audit</span>
                        <h4 id="inspect-modal-title" class="text-xs font-black text-white">Event State at 14:14:05</h4>
                    </div>
                </div>
                <button type="button" onclick="closeFlowInspectModal()" class="text-slate-400 hover:text-white text-sm font-bold cursor-pointer">✕</button>
            </div>

            <pre id="inspect-modal-json" class="bg-slate-950 p-3 rounded-xl border border-slate-800 text-[10.5px] text-cyan-300 font-mono overflow-x-auto max-h-72 custom-scrollbar"></pre>

            <div class="flex justify-end pt-1">
                <button type="button" onclick="closeFlowInspectModal()" class="px-3 py-1 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 text-xs font-bold transition cursor-pointer">
                    Close
                </button>
            </div>
        </div>
    </div>

    {{-- Floating Notification Toast Portal for 5M Volume & High Confluence Alarms --}}
    <div id="v5m-toast-portal" class="fixed top-5 right-5 z-[9999] pointer-events-none flex flex-col gap-2 max-w-sm sm:max-w-md w-full"></div>

</div>

{{-- ════════════════════════ 4. SCRIPTS: PROTOBUF, WEBSOCKET & CONFLUENCE ENGINE ════════════════════════ --}}
<script src="https://cdn.jsdelivr.net/npm/protobufjs@7.2.5/dist/protobuf.min.js"></script>

<script>
(function() {
    'use strict';

    // ── 1. ALERT & WEBHOOK SETTINGS STATE & STORAGE ──
    const alertSettings = {
        enableBlock: true,           // Single level heavy block alert toggle
        singleThreshold: 2500,       // Single level Qty >= X
        enableStack: true,           // Consecutive stack detection
        stackMinConsecutive: 3,      // N continuous levels
        stackMinQty: 1500,           // Min qty on each level
        enableMarketOrder: true,     // Aggressive market order (tape sweep) alert toggle
        marketOrderThreshold: 2000,  // Executed trade Qty >= X
        enableConfluence: true,      // Confluence Alignment Scorecard alerts
        enableAbsorption: true,      // Absorption wall warnings
        enableStealthRadar: true,    // Hidden & Fake Liquidity Radar (Iceberg, Spoof Pulls, Stealth Slicing)
        spoofMinQty: 3000,           // Min wall qty to monitor for Spoof Pull
        icebergMinTraded: 2500,      // Min executed qty at a price to flag Iceberg
        icebergMaxVisible: 325,      // Max visible book qty to treat as disguised/iceberg
        icebergMinCount: 3,          // Min active Iceberg orders to trigger Radar alert
        stealthMinTrades: 80,        // Min trades in 5m candle for Stealth Slicing
        soundEnabled: true,          // Master sound toggle
        soundStack: true,            // Sound for blocks & stacks
        soundMarket: true,           // Sound for aggressive market orders
        soundStrategy: true,         // Sound for confluence strategy setups
        soundProfile: 'crystal',     // 'crystal', 'radar', 'laser', 'marimba', 'tactical'
        autoLog: true,               // Auto-log opportunities to Journal

        // 🎯 4-Pillar High-Probability Strategy Customization
        strictConfluence: true,      // Require simultaneous confluence across all active pillars
        enablePillar1: true,         // Pillar 1: Nifty 50 Stocks Breadth
        enablePillar2: true,         // Pillar 2: Nifty Options Flow Parity
        enablePillar3: true,         // Pillar 3: Trending OI & PCR
        enablePillar4: true,         // Pillar 4: 30-Depth Order Book
        pillarBreadthWeight: 80,     // Pillar 1: Min Weight % (Default: 80%)
        pillarBreadthStocks: 80,     // Pillar 1: Min Stocks % (Default: 80% = 40 stocks)
        pillarOptionsFlow: 70,       // Pillar 2: Min Options Flow % (Default: 70%)
        pillarOiBullPcr: 1.05,       // Pillar 3: Bull Min PCR (Default: 1.05)
        pillarOiBearPcr: 0.95,       // Pillar 3: Bear Max PCR (Default: 0.95)
        pillarObiPct: 20,            // Pillar 4: Min 30D OBI % (Default: 20%)
        pillarMicroDrift: 0.15       // Pillar 4: Min Lead Drift (Default: 0.15 pts)
    };

    const zeroClickSettings = {
        autoLog: true,
        forwardToZeroClick: false,
        webhookUrl: 'https://0click.in/api/webhook/tradingview',
        webhookToken: '',
        mode: 'SIMULATION',
        lots: 1,
        tradeStyle: 'OPTION_SELLING',
        protectionBasis: 'STRIKE', // 'STRIKE' (Strike/Option Premium Points) or 'NIFTY' (Index Spot Points)
        slPts: 20,
        tpPts: 20,
        mtmTarget: null,
        mtmLoss: null,
        mtmAutoTrail: false,
        slMode: 'candle_hl',
        slBufferPts: 15,
        targetTp1Pts: 100,
        targetTp2Pts: 150,
        enableDailyCap: true,
        maxDailyTrades: 3,
        enableTimeRestriction: true,
        apiStartTime: '09:30'
    };

    window.updateZcBasisHint = function() {
        const basis = document.getElementById('zc-protection-basis-select')?.value || zeroClickSettings.protectionBasis || 'STRIKE';
        const textEl = document.getElementById('zc-basis-hint-text');
        const slInput = document.getElementById('zc-sl-pts-input');
        const tpInput = document.getElementById('zc-tp-pts-input');
        const slVal = parseFloat(slInput?.value || 20);
        const tpVal = parseFloat(tpInput?.value || 20);

        if (!textEl) return;
        if (basis === 'STRIKE') {
            const sampleEntry = 135.0;
            const slPrice = (sampleEntry + slVal).toFixed(2);
            const tpPrice = Math.max(0.05, sampleEntry - tpVal).toFixed(2);
            textEl.innerHTML = `<b>🎯 Strike / Option Premium Basis:</b> If Option entry is ₹${sampleEntry} with ${slVal} SL & ${tpVal} TP &rarr; <b>SL: ₹${slPrice}</b> (+${slVal} pts), <b>Target: ₹${tpPrice}</b> (-${tpVal} pts) for Option Selling (decay).`;
        } else {
            const sampleSpot = 23670.0;
            const bullSl = (sampleSpot - slVal).toFixed(1);
            const bullTp = (sampleSpot + tpVal).toFixed(1);
            const bearSl = (sampleSpot + slVal).toFixed(1);
            const bearTp = (sampleSpot - tpVal).toFixed(1);
            textEl.innerHTML = `<b>📈 NIFTY 50 Spot Basis:</b> If Nifty Spot is 23,670 with ${slVal} SL & ${tpVal} TP &rarr; <b>Bull:</b> SL ${bullSl} (-${slVal}), TP ${bullTp} (+${tpVal}) | <b>Bear:</b> SL ${bearSl} (+${slVal}), TP ${bearTp} (-${tpVal}).`;
        }
    };

    function getApiDispatchedCount() {
        return (state.cachedJournalLogs || []).filter(l => {
            if (!l.notes) return false;
            if (typeof l.notes === 'string') {
                return l.notes.includes('0Click: SENT') || (l.notes.includes('webhook') && l.notes.includes('SENT'));
            }
            if (typeof l.notes === 'object' && l.notes.webhook) {
                return String(l.notes.webhook).includes('SENT');
            }
            return false;
        }).length;
    }

    window.getIstCurrentTimeStr = function() {
        try {
            const parts = new Intl.DateTimeFormat('en-GB', {
                timeZone: 'Asia/Kolkata',
                hour: '2-digit',
                minute: '2-digit',
                hour12: false
            }).formatToParts(new Date());
            const hour = parts.find(p => p.type === 'hour')?.value || '00';
            const minute = parts.find(p => p.type === 'minute')?.value || '00';
            return `${hour}:${minute}`;
        } catch(e) {
            const d = new Date();
            const pad = n => String(n).padStart(2, '0');
            return `${pad(d.getHours())}:${pad(d.getMinutes())}`;
        }
    };

    window.isApiTimePermitted = function() {
        if (zeroClickSettings.enableTimeRestriction === false) return true;
        const target = zeroClickSettings.apiStartTime || '09:30';
        const current = getIstCurrentTimeStr();
        return current >= target;
    };

    window.toggleTimeRestrictionInput = function(enabled) {
        const wrap = document.getElementById('zc-time-restriction-input-wrap');
        const badge = document.getElementById('zc-time-restriction-badge');
        const input = document.getElementById('zc-api-start-time');
        const timeVal = (input && input.value) ? input.value : '09:30';

        if (wrap) {
            wrap.style.opacity = enabled ? '1' : '0.4';
            wrap.style.pointerEvents = enabled ? 'auto' : 'none';
        }

        if (badge) {
            if (enabled) {
                badge.textContent = `Active after ${timeVal} IST`;
                badge.className = 'px-1.5 py-0.2 rounded text-[9px] font-mono font-bold bg-indigo-500/20 text-indigo-300 border border-indigo-500/40';
            } else {
                badge.textContent = 'Unlocked (No Time Restriction)';
                badge.className = 'px-1.5 py-0.2 rounded text-[9px] font-mono font-bold bg-emerald-500/20 text-emerald-300 border border-emerald-500/40';
            }
        }
    };

    window.toggleDailyCapInput = function(enabled) {
        const wrap = document.getElementById('zc-daily-cap-input-wrap');
        const badge = document.getElementById('zc-daily-trades-badge');
        const input = document.getElementById('zc-max-daily-trades');
        const count = getApiDispatchedCount();

        if (wrap) {
            wrap.style.opacity = enabled ? '1' : '0.4';
            wrap.style.pointerEvents = enabled ? 'auto' : 'none';
        }

        if (enabled) {
            if (input && (!input.value || parseInt(input.value, 10) <= 0)) {
                input.value = 3;
            }
            const capVal = parseInt(input ? input.value : 3, 10);
            if (badge) {
                badge.textContent = `${count} / ${capVal} Dispatched Today`;
                badge.className = (count >= capVal)
                    ? 'px-1.5 py-0.2 rounded text-[9px] font-mono font-bold bg-rose-500/20 text-rose-300 border border-rose-500/40'
                    : 'px-1.5 py-0.2 rounded text-[9px] font-mono font-bold bg-amber-500/20 text-amber-300 border border-amber-500/40';
            }
        } else {
            if (badge) {
                badge.textContent = `${count} Dispatched · Unlimited (Cap Disabled)`;
                badge.className = 'px-1.5 py-0.2 rounded text-[9px] font-mono font-bold bg-emerald-500/20 text-emerald-300 border border-emerald-500/40';
            }
        }
    };

    window.toggleRecDetails = function(forced) {
        const sec = document.getElementById('rec-collapsible-section');
        const icon = document.getElementById('rec-toggle-icon');
        const label = document.getElementById('rec-toggle-label');
        if (!sec) return;

        let willHide;
        if (typeof forced === 'boolean') {
            willHide = forced;
        } else {
            willHide = !sec.classList.contains('hidden');
        }

        if (willHide) {
            sec.classList.add('hidden');
            if (icon) icon.textContent = '▶';
            if (label) label.textContent = 'Details';
        } else {
            sec.classList.remove('hidden');
            if (icon) icon.textContent = '▼';
            if (label) label.textContent = 'Details';
        }

        try {
            localStorage.setItem('order_flow_rec_collapsed', willHide ? 'true' : 'false');
        } catch(e) {}
    };

    window.initRecCollapsibleState = function() {
        const saved = localStorage.getItem('order_flow_rec_collapsed');
        // Default to collapsed so Engine Inspector sits high up immediately
        const isCollapsed = (saved === null) ? true : (saved === 'true');
        toggleRecDetails(isCollapsed);
    };

    window.toggleOrderBookDiagnostics = function(forcedState = null) {
        const body = document.getElementById('order-book-diagnostics-body');
        const icon = document.getElementById('diag-toggle-icon');
        const text = document.getElementById('diag-toggle-text');
        const badge = document.getElementById('diag-toggle-badge');
        if (!body) return;

        let willHide;
        if (forcedState !== null) {
            willHide = forcedState;
            if (willHide) body.classList.add('hidden');
            else body.classList.remove('hidden');
        } else {
            willHide = body.classList.toggle('hidden');
        }

        if (icon) icon.textContent = willHide ? '▼' : '▲';
        if (text) text.textContent = willHide ? 'Show Diagnostics' : 'Hide Diagnostics';
        if (badge) {
            badge.textContent = willHide ? 'COLLAPSED' : 'EXPANDED';
            badge.className = willHide ? 'px-1.5 py-0.2 rounded text-[8px] font-mono bg-slate-950 text-slate-400 border border-slate-800' : 'px-1.5 py-0.2 rounded text-[8px] font-mono bg-indigo-500/20 text-indigo-300 border border-indigo-500/40';
        }

        try {
            localStorage.setItem('order_flow_diagnostics_collapsed', willHide ? 'true' : 'false');
        } catch(e) {}

        if (!willHide && typeof renderCvdUI === 'function') {
            setTimeout(renderCvdUI, 80);
        }
    };

    window.initOrderBookDiagnostics = function() {
        const saved = localStorage.getItem('order_flow_diagnostics_collapsed');
        // Default to TRUE (hidden) as explicitly requested by user
        const shouldHide = (saved === null) ? true : (saved === 'true');
        window.toggleOrderBookDiagnostics(shouldHide);
    };

    window.updatePillarStatusBoxes = function(isP1Bull, isP1Bear, isP2Bull, isP2Bear, isP3Bull, isP3Bear, isP4Bull, isP4Bear) {
        const boxStock = document.getElementById('pillar-box-stock');
        const boxOptFlow = document.getElementById('pillar-box-optflow');
        const boxTrendOi = document.getElementById('pillar-box-trendoi');
        const boxD30 = document.getElementById('pillar-box-d30');

        const p1Active = alertSettings.enablePillar1 !== false;
        const p2Active = alertSettings.enablePillar2 !== false;
        const p3Active = alertSettings.enablePillar3 !== false;
        const p4Active = alertSettings.enablePillar4 !== false;

        function renderBox(el, isBull, isBear, label, isActive) {
            if (!el) return;
            if (!isActive) {
                el.className = 'px-2 py-0.5 rounded-md text-[10px] font-bold tracking-wide border transition-all duration-150 bg-slate-950/40 text-slate-600 border-slate-900 flex items-center gap-1 opacity-50';
                el.innerHTML = `<span>${label} (OFF)</span>`;
                return;
            }
            if (isBull) {
                el.className = 'px-2 py-0.5 rounded-md text-[10px] font-black tracking-wide border transition-all duration-150 bg-emerald-500/25 text-emerald-300 border-emerald-500/50 shadow-xs flex items-center gap-1';
                el.innerHTML = `<span class="text-[9px]">▲</span><span>${label}</span>`;
            } else if (isBear) {
                el.className = 'px-2 py-0.5 rounded-md text-[10px] font-black tracking-wide border transition-all duration-150 bg-rose-500/25 text-rose-300 border-rose-500/50 shadow-xs flex items-center gap-1';
                el.innerHTML = `<span class="text-[9px]">▼</span><span>${label}</span>`;
            } else {
                el.className = 'px-2 py-0.5 rounded-md text-[10px] font-bold tracking-wide border transition-all duration-150 bg-slate-950/60 text-slate-500 border-slate-800 flex items-center gap-1';
                el.innerHTML = `<span>${label}</span>`;
            }
        }

        renderBox(boxStock, isP1Bull, isP1Bear, '50 Stock', p1Active);
        renderBox(boxOptFlow, isP2Bull, isP2Bear, 'Opt Flow', p2Active);
        renderBox(boxTrendOi, isP3Bull, isP3Bear, 'Trend OI', p3Active);
        renderBox(boxD30, isP4Bull, isP4Bear, '30 D Book', p4Active);
    };

    window.updateDomDriverDiagnosis = function(gw, rw, gcPct, rcPct, bullFlow, bearFlow, obi30) {
        const domPill = document.getElementById('dom-driver-diagnosis-pill');
        const scorePill = document.getElementById('scorecard-driver-diagnosis-pill');

        let shortLabel = 'DRIVER: BALANCED';
        let fullLabel = '⚖️ DRIVER: BALANCED AUCTION';
        let badgeClass = 'bg-slate-900 text-slate-400 border-slate-800';
        let tooltip = 'Two-way auction in equilibrium. No single institutional driver dominating.';

        // Scenario 1: Full Institutional Trend (Both Stocks & Options aligned)
        if (gw >= 75 && gcPct >= 70 && bullFlow >= 70) {
            shortLabel = 'DRIVER: FULL BULL TREND';
            fullLabel = '🚀 FULL INSTITUTIONAL TREND (BULL)';
            badgeClass = 'bg-emerald-950/90 text-emerald-300 border-emerald-500/60 shadow-[0_0_10px_rgba(16,185,129,0.25)]';
            tooltip = 'High Conviction: Equities (Stocks) & Options Flow are in unanimous Bullish alignment. Trend continuation expected.';
        } else if (rw >= 75 && rcPct >= 70 && bearFlow >= 70) {
            shortLabel = 'DRIVER: FULL BEAR TREND';
            fullLabel = '🩸 FULL INSTITUTIONAL TREND (BEAR)';
            badgeClass = 'bg-rose-950/90 text-rose-300 border-rose-500/60 shadow-[0_0_10px_rgba(244,63,94,0.25)]';
            tooltip = 'High Conviction: Heavy cash selling & Bearish Options flow aligned. Downside continuation expected.';
        }
        // Scenario 2: Options-Led Squeeze (Options strongly Bullish >=70%, but Stocks mixed <65%)
        else if (bullFlow >= 70 && gw < 65) {
            shortLabel = 'DRIVER: OPTIONS SQUEEZE';
            fullLabel = '⚡ OPTIONS-LED SQUEEZE (HEAVYWEIGHTS LAGGING)';
            badgeClass = 'bg-indigo-950/90 text-indigo-300 border-indigo-400/60 shadow-[0_0_10px_rgba(99,102,241,0.25)] animate-pulse';
            tooltip = 'Institutional Put Writing & Call buying driving index UP while core heavyweights rest. Futures Ask walls are hedging blocks, not real resistance.';
        }
        // Scenario 3: Options-Led Downside (Options strongly Bearish >=70%, but Stocks mixed <65%)
        else if (bearFlow >= 70 && rw < 65) {
            shortLabel = 'DRIVER: OPTIONS DOWNSIDE';
            fullLabel = '⚡ OPTIONS-LED DOWNSIDE (CALL WRITING)';
            badgeClass = 'bg-purple-950/90 text-purple-300 border-purple-400/60 shadow-[0_0_10px_rgba(168,85,247,0.25)] animate-pulse';
            tooltip = 'Heavy Call Writing overhead capping index while cash equities hold steady. Trade with Options flow.';
        }
        // Scenario 4: Cash Equities Heavyweights Driving (Stocks strong >=75%, Options slower <65%)
        else if (gw >= 75 && bullFlow < 65) {
            shortLabel = 'DRIVER: CASH RALLY';
            fullLabel = '🏛️ CASH HEAVYWEIGHT DRIVEN RALLY';
            badgeClass = 'bg-cyan-950/90 text-cyan-300 border-cyan-500/60 shadow-xs';
            tooltip = 'Institutions accumulating core heavyweight stocks (Reliance, HDFC Bank, etc.). Options delta will catch up soon.';
        } else if (rw >= 75 && bearFlow < 65) {
            shortLabel = 'DRIVER: CASH SELLOFF';
            fullLabel = '🏛️ CASH HEAVYWEIGHT SELLOFF';
            badgeClass = 'bg-amber-950/90 text-amber-300 border-amber-500/60 shadow-xs';
            tooltip = 'Heavyweight equities dragging index down. Options chain expected to price in downside risk.';
        }

        if (domPill) {
            domPill.textContent = shortLabel;
            domPill.className = `px-1.5 py-0.2 rounded text-[8.5px] font-black font-mono border transition-all duration-200 cursor-help ${badgeClass}`;
            domPill.title = `Market Driver Diagnosis: ${tooltip}`;
        }
        if (scorePill) {
            scorePill.textContent = fullLabel;
            scorePill.className = `px-1.5 py-0.2 rounded text-[8.5px] font-black font-mono border transition-all duration-200 cursor-help ${badgeClass}`;
            scorePill.title = `Market Driver Diagnosis: ${tooltip}`;
        }
    };

    window.toggleZcTokenVisibility = function() {
        const tokenInput = document.getElementById('zc-webhook-token');
        if (tokenInput) {
            tokenInput.type = tokenInput.type === 'password' ? 'text' : 'password';
        }
    };

    window.switchAlertModalTab = function(tabName) {
        const paneAlerts = document.getElementById('tab-pane-alerts');
        const paneApi = document.getElementById('tab-pane-api');
        const btnAlerts = document.getElementById('tab-btn-alerts');
        const btnApi = document.getElementById('tab-btn-api');

        if (tabName === 'api') {
            if (paneAlerts) paneAlerts.classList.add('hidden');
            if (paneApi) paneApi.classList.remove('hidden');
            if (btnAlerts) {
                btnAlerts.className = 'px-3.5 py-2 rounded-t-lg border-b-2 border-transparent text-slate-400 hover:text-slate-200 hover:bg-slate-900/60 flex items-center gap-1.5 transition cursor-pointer';
            }
            if (btnApi) {
                btnApi.className = 'px-3.5 py-2 rounded-t-lg border-b-2 border-sky-400 text-white bg-slate-900 flex items-center gap-1.5 transition cursor-pointer';
            }
        } else {
            if (paneApi) paneApi.classList.add('hidden');
            if (paneAlerts) paneAlerts.classList.remove('hidden');
            if (btnAlerts) {
                btnAlerts.className = 'px-3.5 py-2 rounded-t-lg border-b-2 border-indigo-500 text-white bg-slate-900 flex items-center gap-1.5 transition cursor-pointer';
            }
            if (btnApi) {
                btnApi.className = 'px-3.5 py-2 rounded-t-lg border-b-2 border-transparent text-slate-400 hover:text-slate-200 hover:bg-slate-900/60 flex items-center gap-1.5 transition cursor-pointer';
            }
        }
    };

    window.updateZcModeBadge = function() {
        const modeSelect = document.getElementById('zc-mode-select');
        const badge = document.getElementById('zc-mode-badge');
        const tabBadge = document.getElementById('tab-api-badge');
        if (modeSelect) {
            const val = modeSelect.value;
            if (badge) {
                badge.textContent = val;
                badge.className = val === 'LIVE'
                    ? 'px-1.5 py-0.2 rounded text-[8.5px] font-mono bg-rose-500/20 text-rose-300 border border-rose-500/40'
                    : 'px-1.5 py-0.2 rounded text-[8.5px] font-mono bg-purple-500/20 text-purple-300 border border-purple-500/40';
            }
            if (tabBadge) {
                tabBadge.textContent = val;
                tabBadge.className = val === 'LIVE'
                    ? 'ml-1 px-1.5 py-0.2 rounded text-[8px] font-mono bg-rose-500/20 text-rose-300 border border-rose-500/40'
                    : 'ml-1 px-1.5 py-0.2 rounded text-[8px] font-mono bg-purple-500/20 text-purple-300 border border-purple-500/40';
            }
        }
    };

    window.testZeroClickWebhook = async function(signal = 'BUY') {
        const statusBox = document.getElementById('zc-test-status-box');
        if (statusBox) {
            statusBox.className = 'p-2 rounded-lg bg-slate-900 border border-slate-700 text-[9.5px] font-mono text-amber-300 block';
            statusBox.textContent = `⏳ Sending ${signal} test dispatch to 0click.in...`;
        }

        const urlInput = document.getElementById('zc-webhook-url');
        const tokenInput = document.getElementById('zc-webhook-token');
        const modeSelect = document.getElementById('zc-mode-select');
        const lotsInput = document.getElementById('zc-lots-input');
        const basisSelect = document.getElementById('zc-protection-basis-select');
        const slPtsInput = document.getElementById('zc-sl-pts-input');
        const tpPtsInput = document.getElementById('zc-tp-pts-input');
        const tradeStyleSelect = document.getElementById('zc-trade-style');
        const mtmTargetInput = document.getElementById('zc-mtm-target-input');
        const mtmLossInput = document.getElementById('zc-mtm-loss-input');
        const mtmAutoTrail = document.getElementById('zc-mtm-auto-trail');

        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';

        const protectionBasis = basisSelect?.value || zeroClickSettings.protectionBasis || 'STRIKE';
        const slPts = parseFloat(slPtsInput?.value || zeroClickSettings.slPts || 20);
        const tpPts = parseFloat(tpPtsInput?.value || zeroClickSettings.tpPts || 20);
        const mtmTarget = parseFloat(mtmTargetInput?.value || zeroClickSettings.mtmTarget || 0);
        const mtmLoss = parseFloat(mtmLossInput?.value || zeroClickSettings.mtmLoss || (mtmAutoTrail?.checked && mtmTarget > 0 ? mtmTarget : 0));

        try {
            const resp = await fetch(`{{ route('api.order-flow.test-webhook') }}`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    signal: signal,
                    webhook_url: urlInput?.value.trim() || 'https://0click.in/api/webhook/tradingview',
                    webhook_token: tokenInput?.value.trim() || '',
                    mode: modeSelect?.value || 'SIMULATION',
                    trade_style: tradeStyleSelect?.value || zeroClickSettings.tradeStyle || 'OPTION_SELLING',
                    lots: parseInt(lotsInput?.value || 1, 10),
                    protection_basis: protectionBasis,
                    sl_pts: slPts,
                    tp_pts: tpPts,
                    price: state.depthData?.ltp || 23300.0,
                    opt_price: 135.0,
                    mtm_target: mtmTarget > 0 ? mtmTarget : null,
                    mtm_loss: mtmLoss > 0 ? mtmLoss : null,
                    auto_trailing_loss: !!mtmAutoTrail?.checked
                })
            });

            const res = await resp.json();
            if (statusBox) {
                if (res.success) {
                    statusBox.className = 'p-2 rounded-lg bg-emerald-950/80 border border-emerald-500/60 text-[9.5px] font-mono text-emerald-300 block';
                    statusBox.textContent = `✅ 0Click.in Dispatch SUCCESS (${res.status_code} in ${res.latency_ms}ms)!\nResponse: ${JSON.stringify(res.response, null, 2)}`;
                } else {
                    statusBox.className = 'p-2 rounded-lg bg-rose-950/80 border border-rose-500/60 text-[9.5px] font-mono text-rose-300 block';
                    statusBox.textContent = `❌ 0Click.in Dispatch FAILED (${res.status_code || 500} in ${res.latency_ms || 0}ms)\n${res.error || JSON.stringify(res.response, null, 2)}`;
                }
            }
        } catch (e) {
            if (statusBox) {
                statusBox.className = 'p-2 rounded-lg bg-rose-950/80 border border-rose-500/60 text-[9.5px] font-mono text-rose-300 block';
                statusBox.textContent = `❌ Connection Error: ${e.message}`;
            }
        }
    };

    function updateLegendLabels() {
        const blockTag = document.getElementById('legend-block-tag');
        const stackTag = document.getElementById('legend-stack-tag');
        if (blockTag) {
            const threshK = alertSettings.singleThreshold >= 1000 ? `${Math.round(alertSettings.singleThreshold / 1000)}k` : alertSettings.singleThreshold;
            blockTag.textContent = alertSettings.enableBlock 
                ? `⚡ Block (≥${threshK})`
                : `⚡ Block (OFF)`;
            blockTag.title = alertSettings.enableBlock
                ? `Heavy Resting Block Wall (≥${alertSettings.singleThreshold.toLocaleString()} Qty)`
                : `Block Alerts Disabled`;
            blockTag.className = alertSettings.enableBlock
                ? 'px-1.5 py-0.5 rounded bg-amber-500/20 text-amber-300 font-black border border-amber-500/40 whitespace-nowrap text-[9px]'
                : 'px-1.5 py-0.5 rounded bg-slate-900 text-slate-500 font-bold border border-slate-800 line-through whitespace-nowrap text-[9px]';
        }
        if (stackTag) {
            const stackQtyK = alertSettings.stackMinQty >= 1000 ? `${Math.round(alertSettings.stackMinQty / 1000)}k` : alertSettings.stackMinQty;
            stackTag.textContent = alertSettings.enableStack 
                ? `🌊 Stack (≥${alertSettings.stackMinConsecutive}L)`
                : `🌊 Stack (OFF)`;
            stackTag.title = alertSettings.enableStack
                ? `Consecutive Liquidity Order Stack (≥${alertSettings.stackMinConsecutive} Levels · ≥${alertSettings.stackMinQty.toLocaleString()} Qty)`
                : `Stack Alerts Disabled`;
            stackTag.className = alertSettings.enableStack
                ? 'px-1.5 py-0.5 rounded bg-cyan-500/20 text-cyan-300 font-black border border-cyan-500/40 whitespace-nowrap text-[9px]'
                : 'px-1.5 py-0.5 rounded bg-slate-900 text-slate-500 font-bold border border-slate-800 line-through whitespace-nowrap text-[9px]';
        }
        const marketTag = document.getElementById('legend-market-tag');
        if (marketTag) {
            const threshK = alertSettings.marketOrderThreshold >= 1000 ? `${Math.round(alertSettings.marketOrderThreshold / 1000)}k` : alertSettings.marketOrderThreshold;
            marketTag.textContent = alertSettings.enableMarketOrder 
                ? `💥 Trade (≥${threshK})`
                : `💥 Trade (OFF)`;
            marketTag.title = alertSettings.enableMarketOrder
                ? `Heavy Aggressive Market Order Alert (≥${alertSettings.marketOrderThreshold.toLocaleString()} Qty)`
                : `Market Order Alerts Disabled`;
            marketTag.className = alertSettings.enableMarketOrder
                ? 'px-1.5 py-0.5 rounded bg-emerald-500/20 text-emerald-300 font-black border border-emerald-500/40 whitespace-nowrap text-[9px]'
                : 'px-1.5 py-0.5 rounded bg-slate-900 text-slate-500 font-bold border border-slate-800 line-through whitespace-nowrap text-[9px]';
        }
    }

    function loadAlertSettings() {
        try {
            const saved = localStorage.getItem('d30_alert_rules');
            if (saved) {
                Object.assign(alertSettings, JSON.parse(saved));
            }
        } catch(e) {}

        // Load 0Click Webhook Settings (fallback to unified settings if already configured there)
        try {
            const savedZc = localStorage.getItem('order_flow_zeroclick_settings') || localStorage.getItem('nifty_zeroclick_settings');
            if (savedZc) {
                Object.assign(zeroClickSettings, JSON.parse(savedZc));
            }
        } catch(e) {}

        const enableBlock = document.getElementById('cfg-enable-block');
        const singleInput = document.getElementById('cfg-single-qty');
        const enableStack = document.getElementById('cfg-enable-stack');
        const stackCount = document.getElementById('cfg-stack-count');
        const stackQty = document.getElementById('cfg-stack-qty');
        const enableMarket = document.getElementById('cfg-enable-market-order');
        const marketInput = document.getElementById('cfg-market-order-qty');
        const enableConf = document.getElementById('cfg-enable-confluence');
        const enableAbs = document.getElementById('cfg-enable-absorption');
        const soundMaster = document.getElementById('cfg-sound-master');
        const soundStack = document.getElementById('cfg-sound-stack');
        const soundMarket = document.getElementById('cfg-sound-market');
        const soundStrategy = document.getElementById('cfg-sound-strategy');
        const soundProfile = document.getElementById('cfg-sound-profile');
        const autoLogInput = document.getElementById('cfg-autolog-journal');

        if (enableBlock) enableBlock.checked = alertSettings.enableBlock !== false;
        if (singleInput) singleInput.value = alertSettings.singleThreshold;
        if (enableStack) enableStack.checked = alertSettings.enableStack !== false;
        if (stackCount) stackCount.value = alertSettings.stackMinConsecutive;
        if (stackQty) stackQty.value = alertSettings.stackMinQty;
        if (enableMarket) enableMarket.checked = alertSettings.enableMarketOrder !== false;
        if (marketInput) marketInput.value = alertSettings.marketOrderThreshold ?? 2000;
        if (enableConf) enableConf.checked = alertSettings.enableConfluence !== false;
        if (enableAbs) enableAbs.checked = alertSettings.enableAbsorption !== false;
        const enableStealth = document.getElementById('cfg-enable-stealth-radar');
        const spoofMinInput = document.getElementById('cfg-spoof-min-qty');
        const iceTradedInput = document.getElementById('cfg-iceberg-min-traded');
        const iceVisibleInput = document.getElementById('cfg-iceberg-max-visible');
        const iceCountInput = document.getElementById('cfg-iceberg-min-count');
        const stealthTrdInput = document.getElementById('cfg-stealth-min-trades');
        if (enableStealth) enableStealth.checked = alertSettings.enableStealthRadar !== false;
        if (spoofMinInput) spoofMinInput.value = alertSettings.spoofMinQty ?? 3000;
        if (iceTradedInput) iceTradedInput.value = alertSettings.icebergMinTraded ?? 2500;
        if (iceVisibleInput) iceVisibleInput.value = alertSettings.icebergMaxVisible ?? 325;
        if (iceCountInput) iceCountInput.value = alertSettings.icebergMinCount ?? 3;
        if (stealthTrdInput) stealthTrdInput.value = alertSettings.stealthMinTrades ?? 80;
        if (soundMaster) soundMaster.checked = alertSettings.soundEnabled !== false;
        if (soundStack) soundStack.checked = alertSettings.soundStack !== false;
        if (soundMarket) soundMarket.checked = alertSettings.soundMarket !== false;
        if (soundStrategy) soundStrategy.checked = alertSettings.soundStrategy !== false;
        if (soundProfile) soundProfile.value = alertSettings.soundProfile || 'crystal';
        if (autoLogInput) autoLogInput.checked = alertSettings.autoLog !== false;

        // 4-Pillar High-Probability Inputs
        const strictConf = document.getElementById('cfg-strict-confluence');
        const p1Enabled = document.getElementById('cfg-pillar1-enabled');
        const p2Enabled = document.getElementById('cfg-pillar2-enabled');
        const p3Enabled = document.getElementById('cfg-pillar3-enabled');
        const p4Enabled = document.getElementById('cfg-pillar4-enabled');
        const bWeight = document.getElementById('cfg-pillar-breadth-weight');
        const bStocks = document.getElementById('cfg-pillar-breadth-stocks');
        const optFlow = document.getElementById('cfg-pillar-options-flow');
        const oiBull = document.getElementById('cfg-pillar-oi-bull-pcr');
        const oiBear = document.getElementById('cfg-pillar-oi-bear-pcr');
        const obiPct = document.getElementById('cfg-pillar-obi-pct');
        const microDrift = document.getElementById('cfg-pillar-micro-drift');

        if (strictConf) strictConf.checked = !!alertSettings.strictConfluence;
        if (p1Enabled) p1Enabled.checked = alertSettings.enablePillar1 !== false;
        if (p2Enabled) p2Enabled.checked = alertSettings.enablePillar2 !== false;
        if (p3Enabled) p3Enabled.checked = alertSettings.enablePillar3 !== false;
        if (p4Enabled) p4Enabled.checked = alertSettings.enablePillar4 !== false;
        if (bWeight) bWeight.value = alertSettings.pillarBreadthWeight ?? 80;
        if (bStocks) bStocks.value = alertSettings.pillarBreadthStocks ?? 80;
        if (optFlow) optFlow.value = alertSettings.pillarOptionsFlow ?? 70;
        if (oiBull) oiBull.value = alertSettings.pillarOiBullPcr ?? 1.05;
        if (oiBear) oiBear.value = alertSettings.pillarOiBearPcr ?? 0.95;
        if (obiPct) obiPct.value = alertSettings.pillarObiPct ?? 20;
        if (microDrift) microDrift.value = alertSettings.pillarMicroDrift ?? 0.15;
        updateStrictConfluenceLabel();

        // 0Click Inputs
        const zcAutoLog = document.getElementById('zc-auto-log-toggle');
        const zcForward = document.getElementById('zc-forward-toggle');
        const zcTradeStyle = document.getElementById('zc-trade-style');
        const zcUrl = document.getElementById('zc-webhook-url');
        const zcToken = document.getElementById('zc-webhook-token');
        const zcMode = document.getElementById('zc-mode-select');
        const zcLots = document.getElementById('zc-lots-input');
        const zcBasis = document.getElementById('zc-protection-basis-select');
        const zcSlPts = document.getElementById('zc-sl-pts-input');
        const zcTpPts = document.getElementById('zc-tp-pts-input');
        const zcTp2Pts = document.getElementById('zc-tp2-pts-input');
        const zcMtmTarget = document.getElementById('zc-mtm-target-input');
        const zcMtmLoss = document.getElementById('zc-mtm-loss-input');
        const zcMtmTrail = document.getElementById('zc-mtm-auto-trail');

        if (zcAutoLog) zcAutoLog.checked = zeroClickSettings.autoLog !== false;
        if (zcForward) zcForward.checked = !!zeroClickSettings.forwardToZeroClick;
        if (zcTradeStyle) zcTradeStyle.value = zeroClickSettings.tradeStyle || 'OPTION_SELLING';
        if (zcUrl) zcUrl.value = zeroClickSettings.webhookUrl || 'https://0click.in/api/webhook/tradingview';
        if (zcToken) zcToken.value = zeroClickSettings.webhookToken || '';
        if (zcMode) zcMode.value = zeroClickSettings.mode || 'SIMULATION';
        if (zcLots) zcLots.value = zeroClickSettings.lots || 1;
        if (zcBasis) zcBasis.value = zeroClickSettings.protectionBasis || 'STRIKE';
        if (zcSlPts) zcSlPts.value = zeroClickSettings.slPts ?? (zeroClickSettings.slBufferPts || 20);
        if (zcTpPts) zcTpPts.value = zeroClickSettings.tpPts ?? (zeroClickSettings.targetTp1Pts || 20);
        if (zcTp2Pts) zcTp2Pts.value = zeroClickSettings.targetTp2Pts || 150;
        if (zcMtmTarget) zcMtmTarget.value = zeroClickSettings.mtmTarget || '';
        if (zcMtmLoss) zcMtmLoss.value = zeroClickSettings.mtmLoss || '';
        if (zcMtmTrail) zcMtmTrail.checked = !!zeroClickSettings.mtmAutoTrail;
        if (typeof updateZcBasisHint === 'function') updateZcBasisHint();

        const zcEnableCap = document.getElementById('zc-enable-daily-cap');
        const zcMaxTrades = document.getElementById('zc-max-daily-trades');
        const zcDailyBadge = document.getElementById('zc-daily-trades-badge');
        const zcCapWrap = document.getElementById('zc-daily-cap-input-wrap');

        const isCapEnabled = zeroClickSettings.enableDailyCap !== false;
        if (zcEnableCap) zcEnableCap.checked = isCapEnabled;
        if (zcMaxTrades) zcMaxTrades.value = (zeroClickSettings.maxDailyTrades !== undefined) ? zeroClickSettings.maxDailyTrades : 3;
        if (zcCapWrap) {
            zcCapWrap.style.opacity = isCapEnabled ? '1' : '0.4';
            zcCapWrap.style.pointerEvents = isCapEnabled ? 'auto' : 'none';
        }
        if (zcDailyBadge) {
            const apiDispatched = getApiDispatchedCount();
            if (!isCapEnabled || parseInt(zeroClickSettings.maxDailyTrades, 10) === 0) {
                zcDailyBadge.textContent = `${apiDispatched} Dispatched · Unlimited (Cap Disabled)`;
                zcDailyBadge.className = 'px-1.5 py-0.2 rounded text-[9px] font-mono font-bold bg-emerald-500/20 text-emerald-300 border border-emerald-500/40';
            } else {
                const maxAllowed = parseInt(zeroClickSettings.maxDailyTrades || 3, 10);
                zcDailyBadge.textContent = `${apiDispatched} / ${maxAllowed} Dispatched Today`;
                zcDailyBadge.className = apiDispatched >= maxAllowed
                    ? 'px-1.5 py-0.2 rounded text-[9px] font-mono font-bold bg-rose-500/20 text-rose-300 border border-rose-500/40'
                    : 'px-1.5 py-0.2 rounded text-[9px] font-mono font-bold bg-amber-500/20 text-amber-300 border border-amber-500/40';
            }
        }

        // Time restriction controls
        const zcEnableTime = document.getElementById('zc-enable-time-restriction');
        const zcStartTime = document.getElementById('zc-api-start-time');
        const isTimeEnabled = zeroClickSettings.enableTimeRestriction !== false;
        if (zcEnableTime) zcEnableTime.checked = isTimeEnabled;
        if (zcStartTime) zcStartTime.value = zeroClickSettings.apiStartTime || '09:30';
        toggleTimeRestrictionInput(isTimeEnabled);

        updateZcModeBadge();
        updateLegendLabels();
    }

    window.toggleSettingsModal = function(show) {
        const modal = document.getElementById('modal-alert-settings');
        if (!modal) return;
        if (show) {
            loadAlertSettings();
            modal.classList.remove('hidden');
        } else {
            modal.classList.add('hidden');
        }
    };

    window.updateStrictConfluenceLabel = function() {
        const p1 = document.getElementById('cfg-pillar1-enabled')?.checked;
        const p2 = document.getElementById('cfg-pillar2-enabled')?.checked;
        const p3 = document.getElementById('cfg-pillar3-enabled')?.checked;
        const p4 = document.getElementById('cfg-pillar4-enabled')?.checked;
        const count = (p1 ? 1 : 0) + (p2 ? 1 : 0) + (p3 ? 1 : 0) + (p4 ? 1 : 0);
        const lbl = document.getElementById('lbl-strict-confluence');
        if (lbl) {
            lbl.textContent = `Strict ${count}/${count} Full Confluence`;
        }
    };

    window.setSinglePreset = function(qty) {
        const input = document.getElementById('cfg-single-qty');
        if (input) input.value = qty;
    };

    window.setMarketOrderPreset = function(qty) {
        const input = document.getElementById('cfg-market-order-qty');
        if (input) input.value = qty;
    };

    window.setPillarPreset = function(presetName) {
        const strictEl = document.getElementById('cfg-strict-confluence');
        const p1Enabled = document.getElementById('cfg-pillar1-enabled');
        const p2Enabled = document.getElementById('cfg-pillar2-enabled');
        const p3Enabled = document.getElementById('cfg-pillar3-enabled');
        const p4Enabled = document.getElementById('cfg-pillar4-enabled');
        const bWeight = document.getElementById('cfg-pillar-breadth-weight');
        const bStocks = document.getElementById('cfg-pillar-breadth-stocks');
        const optFlow = document.getElementById('cfg-pillar-options-flow');
        const oiBull = document.getElementById('cfg-pillar-oi-bull-pcr');
        const oiBear = document.getElementById('cfg-pillar-oi-bear-pcr');
        const obiPct = document.getElementById('cfg-pillar-obi-pct');
        const microDrift = document.getElementById('cfg-pillar-micro-drift');

        if (p1Enabled) p1Enabled.checked = true;
        if (p2Enabled) p2Enabled.checked = true;
        if (p3Enabled) p3Enabled.checked = true;
        if (p4Enabled) p4Enabled.checked = true;

        if (presetName === 'sniper') {
            if (strictEl) strictEl.checked = true;
            if (bWeight) bWeight.value = 85;
            if (bStocks) bStocks.value = 85;
            if (optFlow) optFlow.value = 75;
            if (oiBull) oiBull.value = 1.15;
            if (oiBear) oiBear.value = 0.85;
            if (obiPct) obiPct.value = 25;
            if (microDrift) microDrift.value = 0.20;
        } else if (presetName === 'standard') {
            if (strictEl) strictEl.checked = true;
            if (bWeight) bWeight.value = 80;
            if (bStocks) bStocks.value = 80;
            if (optFlow) optFlow.value = 70;
            if (oiBull) oiBull.value = 1.05;
            if (oiBear) oiBear.value = 0.95;
            if (obiPct) obiPct.value = 20;
            if (microDrift) microDrift.value = 0.15;
        } else if (presetName === 'scalper') {
            if (strictEl) strictEl.checked = false;
            if (bWeight) bWeight.value = 75;
            if (bStocks) bStocks.value = 75;
            if (optFlow) optFlow.value = 65;
            if (oiBull) oiBull.value = 1.02;
            if (oiBear) oiBear.value = 0.98;
            if (obiPct) obiPct.value = 15;
            if (microDrift) microDrift.value = 0.10;
        }
        updateStrictConfluenceLabel();
    };

    window.resetAlertDefaults = function() {
        alertSettings.enableBlock = true;
        alertSettings.singleThreshold = 2500;
        alertSettings.enableStack = true;
        alertSettings.stackMinConsecutive = 3;
        alertSettings.stackMinQty = 1500;
        alertSettings.enableMarketOrder = true;
        alertSettings.marketOrderThreshold = 2000;
        alertSettings.enableConfluence = true;
        alertSettings.enableAbsorption = true;
        alertSettings.soundEnabled = true;
        alertSettings.soundStack = true;
        alertSettings.soundMarket = true;
        alertSettings.soundStrategy = true;
        alertSettings.soundProfile = 'crystal';
        alertSettings.autoLog = true;

        alertSettings.strictConfluence = true;
        alertSettings.enablePillar1 = true;
        alertSettings.enablePillar2 = true;
        alertSettings.enablePillar3 = true;
        alertSettings.enablePillar4 = true;
        alertSettings.pillarBreadthWeight = 80;
        alertSettings.pillarBreadthStocks = 80;
        alertSettings.pillarOptionsFlow = 70;
        alertSettings.pillarOiBullPcr = 1.05;
        alertSettings.pillarOiBearPcr = 0.95;
        alertSettings.pillarObiPct = 20;
        alertSettings.pillarMicroDrift = 0.15;

        zeroClickSettings.autoLog = true;
        zeroClickSettings.forwardToZeroClick = false;
        zeroClickSettings.tradeStyle = 'OPTION_SELLING';
        zeroClickSettings.webhookUrl = 'https://0click.in/api/webhook/tradingview';
        zeroClickSettings.mode = 'SIMULATION';
        zeroClickSettings.lots = 1;
        zeroClickSettings.slMode = 'candle_hl';
        zeroClickSettings.slBufferPts = 15;
        zeroClickSettings.targetTp1Pts = 100;
        zeroClickSettings.targetTp2Pts = 150;
        zeroClickSettings.enableDailyCap = true;
        zeroClickSettings.maxDailyTrades = 3;
        zeroClickSettings.enableTimeRestriction = true;
        zeroClickSettings.apiStartTime = '09:30';

        loadAlertSettings();
    };

    window.saveAlertSettings = function() {
        const enableBlock = document.getElementById('cfg-enable-block');
        const singleInput = document.getElementById('cfg-single-qty');
        const enableStack = document.getElementById('cfg-enable-stack');
        const stackCount = document.getElementById('cfg-stack-count');
        const stackQty = document.getElementById('cfg-stack-qty');
        const enableMarket = document.getElementById('cfg-enable-market-order');
        const marketInput = document.getElementById('cfg-market-order-qty');
        const enableConf = document.getElementById('cfg-enable-confluence');
        const enableAbs = document.getElementById('cfg-enable-absorption');
        const soundMaster = document.getElementById('cfg-sound-master');
        const soundStack = document.getElementById('cfg-sound-stack');
        const soundMarket = document.getElementById('cfg-sound-market');
        const soundStrategy = document.getElementById('cfg-sound-strategy');
        const soundProfile = document.getElementById('cfg-sound-profile');
        const autoLogInput = document.getElementById('cfg-autolog-journal');

        alertSettings.enableBlock = !!(enableBlock?.checked);
        alertSettings.singleThreshold = Math.max(100, parseInt(singleInput?.value || 2500));
        alertSettings.enableStack = !!(enableStack?.checked);
        alertSettings.stackMinConsecutive = Math.max(2, parseInt(stackCount?.value || 3));
        alertSettings.stackMinQty = Math.max(100, parseInt(stackQty?.value || 1500));
        alertSettings.enableMarketOrder = !!(enableMarket?.checked);
        alertSettings.marketOrderThreshold = Math.max(100, parseInt(marketInput?.value || 2000));
        alertSettings.enableConfluence = !!(enableConf?.checked);
        alertSettings.enableAbsorption = !!(enableAbs?.checked);
        alertSettings.enableStealthRadar = !!(document.getElementById('cfg-enable-stealth-radar')?.checked ?? true);
        alertSettings.spoofMinQty = Math.max(500, parseInt(document.getElementById('cfg-spoof-min-qty')?.value || 3000));
        alertSettings.icebergMinTraded = Math.max(500, parseInt(document.getElementById('cfg-iceberg-min-traded')?.value || 2500));
        alertSettings.icebergMaxVisible = Math.max(65, parseInt(document.getElementById('cfg-iceberg-max-visible')?.value || 325));
        alertSettings.icebergMinCount = Math.max(1, parseInt(document.getElementById('cfg-iceberg-min-count')?.value || 3, 10));
        alertSettings.stealthMinTrades = Math.max(20, parseInt(document.getElementById('cfg-stealth-min-trades')?.value || 80));
        alertSettings.soundEnabled = !!(soundMaster?.checked);
        alertSettings.soundStack = !!(soundStack?.checked);
        alertSettings.soundMarket = !!(soundMarket?.checked);
        alertSettings.soundStrategy = !!(soundStrategy?.checked);
        alertSettings.soundProfile = soundProfile?.value || 'crystal';
        alertSettings.autoLog = !!(autoLogInput?.checked);

        // 4-Pillar High-Probability Settings
        const strictConf = document.getElementById('cfg-strict-confluence');
        const p1Enabled = document.getElementById('cfg-pillar1-enabled');
        const p2Enabled = document.getElementById('cfg-pillar2-enabled');
        const p3Enabled = document.getElementById('cfg-pillar3-enabled');
        const p4Enabled = document.getElementById('cfg-pillar4-enabled');
        const bWeight = document.getElementById('cfg-pillar-breadth-weight');
        const bStocks = document.getElementById('cfg-pillar-breadth-stocks');
        const optFlow = document.getElementById('cfg-pillar-options-flow');
        const oiBull = document.getElementById('cfg-pillar-oi-bull-pcr');
        const oiBear = document.getElementById('cfg-pillar-oi-bear-pcr');
        const obiPct = document.getElementById('cfg-pillar-obi-pct');
        const microDrift = document.getElementById('cfg-pillar-micro-drift');

        alertSettings.strictConfluence = !!(strictConf?.checked);
        alertSettings.enablePillar1 = !!(p1Enabled?.checked);
        alertSettings.enablePillar2 = !!(p2Enabled?.checked);
        alertSettings.enablePillar3 = !!(p3Enabled?.checked);
        alertSettings.enablePillar4 = !!(p4Enabled?.checked);
        alertSettings.pillarBreadthWeight = Math.max(50, Math.min(99, parseFloat(bWeight?.value || 80)));
        alertSettings.pillarBreadthStocks = Math.max(50, Math.min(99, parseFloat(bStocks?.value || 80)));
        alertSettings.pillarOptionsFlow = Math.max(50, Math.min(99, parseFloat(optFlow?.value || 70)));
        alertSettings.pillarOiBullPcr = Math.max(0.5, parseFloat(oiBull?.value || 1.05));
        alertSettings.pillarOiBearPcr = Math.max(0.2, parseFloat(oiBear?.value || 0.95));
        alertSettings.pillarObiPct = Math.max(5, Math.min(95, parseFloat(obiPct?.value || 20)));
        alertSettings.pillarMicroDrift = Math.max(0.01, parseFloat(microDrift?.value || 0.15));

        // Save 0Click Settings
        const zcAutoLog = document.getElementById('zc-auto-log-toggle');
        const zcForward = document.getElementById('zc-forward-toggle');
        const zcTradeStyle = document.getElementById('zc-trade-style');
        const zcUrl = document.getElementById('zc-webhook-url');
        const zcToken = document.getElementById('zc-webhook-token');
        const zcMode = document.getElementById('zc-mode-select');
        const zcLots = document.getElementById('zc-lots-input');
        const zcBasis = document.getElementById('zc-protection-basis-select');
        const zcSlPts = document.getElementById('zc-sl-pts-input');
        const zcTpPts = document.getElementById('zc-tp-pts-input');
        const zcTp2Pts = document.getElementById('zc-tp2-pts-input');
        const zcMtmTarget = document.getElementById('zc-mtm-target-input');
        const zcMtmLoss = document.getElementById('zc-mtm-loss-input');
        const zcMtmTrail = document.getElementById('zc-mtm-auto-trail');

        zeroClickSettings.autoLog = !!zcAutoLog?.checked;
        zeroClickSettings.forwardToZeroClick = !!zcForward?.checked;
        zeroClickSettings.tradeStyle = zcTradeStyle?.value || 'OPTION_SELLING';
        zeroClickSettings.webhookUrl = zcUrl?.value.trim() || 'https://0click.in/api/webhook/tradingview';
        zeroClickSettings.webhookToken = zcToken?.value.trim() || '';
        zeroClickSettings.mode = zcMode?.value || 'SIMULATION';
        zeroClickSettings.lots = parseInt(zcLots?.value || 1, 10);
        zeroClickSettings.protectionBasis = zcBasis?.value || 'STRIKE';
        zeroClickSettings.slPts = parseFloat(zcSlPts?.value || 20);
        zeroClickSettings.tpPts = parseFloat(zcTpPts?.value || 20);
        zeroClickSettings.slBufferPts = zeroClickSettings.slPts;
        zeroClickSettings.targetTp1Pts = zeroClickSettings.tpPts;
        zeroClickSettings.targetTp2Pts = parseInt(zcTp2Pts?.value || 150, 10);
        zeroClickSettings.mtmTarget = zcMtmTarget?.value ? parseFloat(zcMtmTarget.value) : null;
        zeroClickSettings.mtmLoss = zcMtmLoss?.value ? parseFloat(zcMtmLoss.value) : (zcMtmTrail?.checked && zeroClickSettings.mtmTarget ? zeroClickSettings.mtmTarget : null);
        zeroClickSettings.mtmAutoTrail = !!zcMtmTrail?.checked;

        const zcEnableCap = document.getElementById('zc-enable-daily-cap');
        const zcMaxTrades = document.getElementById('zc-max-daily-trades');
        zeroClickSettings.enableDailyCap = !!zcEnableCap?.checked;
        const parsedTrades = parseInt(zcMaxTrades?.value, 10);
        if (isNaN(parsedTrades) || parsedTrades < 0) {
            zeroClickSettings.maxDailyTrades = zeroClickSettings.enableDailyCap ? 3 : 0;
        } else {
            zeroClickSettings.maxDailyTrades = parsedTrades;
        }

        const zcEnableTime = document.getElementById('zc-enable-time-restriction');
        const zcStartTime = document.getElementById('zc-api-start-time');
        zeroClickSettings.enableTimeRestriction = !!zcEnableTime?.checked;
        zeroClickSettings.apiStartTime = (zcStartTime?.value && zcStartTime.value.trim()) ? zcStartTime.value.trim() : '09:30';

        try {
            localStorage.setItem('d30_alert_rules', JSON.stringify(alertSettings));
            localStorage.setItem('order_flow_zeroclick_settings', JSON.stringify(zeroClickSettings));
            localStorage.setItem('nifty_zeroclick_settings', JSON.stringify(zeroClickSettings));
        } catch(e) {}

        updateLegendLabels();
        toggleSettingsModal(false);

        // Re-render DOM with new rules immediately
        renderDOM();
        evaluateConfluenceRadar();
    };

    window.testCurrentSound = function(testSide = 'BUY') {
        const ctx = getAudioCtx();
        if (ctx && ctx.state === 'suspended') {
            ctx.resume();
        }
        const sel = document.getElementById('cfg-sound-profile');
        const profile = sel ? sel.value : (alertSettings.soundProfile || 'crystal');
        playSynthesizedAlert(profile, testSide);
    };

    window.dismissAlertBanner = function() {
        state.dismissedAlertKey = state.currentAlertKey;
        const banner = document.getElementById('liquidity-alert-banner');
        const chartView = document.getElementById('radar-chart-view');
        const alertView = document.getElementById('radar-alert-view');
        const badge = document.getElementById('radar-status-badge');
        const footerStatus = document.getElementById('radar-footer-status');

        if (banner) {
            banner.className = 'bg-gradient-to-br from-slate-900 via-slate-900 to-slate-950 border border-slate-800 rounded-xl p-2 shadow-xl transition-all duration-300 h-full flex flex-col justify-between relative overflow-hidden';
        }
        if (alertView) {
            alertView.classList.add('hidden');
            alertView.classList.remove('flex');
            alertView.innerHTML = '';
        }
        if (chartView) {
            chartView.classList.remove('hidden');
        }
        if (badge) {
            badge.textContent = 'MUTED';
            badge.className = 'text-[7.5px] bg-slate-950 text-slate-400 border border-slate-700 px-1.5 py-0.2 rounded font-mono shrink-0';
        }
        if (footerStatus) {
            footerStatus.textContent = 'Alert dismissed · Monitoring order flow';
        }
        if (typeof window.renderRadarBuySellChart === 'function') {
            requestAnimationFrame(() => window.renderRadarBuySellChart());
        }
    };

    window.copyOrderDetails = function() {
        const trade = state.currentOptionTrade;
        if (!trade || trade.action === 'WAIT') {
            alert('No active directional signal. Stand aside during neutral chop to preserve capital.');
            return;
        }

        const textToCopy = `ACTION: ${trade.action}\nINSTRUMENT: ${trade.symbol}\nENTRY ZONE: ${trade.entry}\nSTOP LOSS: ${trade.sl}\nTARGET: ${trade.target}\nLOT SIZE: ${trade.lotSize}\nCONFLUENCE: ${trade.confluence}%\nMICRO-DRIFT: ${trade.drift}`;

        navigator.clipboard.writeText(textToCopy).then(() => {
            const copyStatus = document.getElementById('opt-copy-status');
            if (copyStatus) {
                copyStatus.classList.remove('hidden');
                setTimeout(() => copyStatus.classList.add('hidden'), 2500);
            }
        }).catch(err => {
            console.error('Failed to copy order:', err);
        });
    };

    // ── 2. GLOBAL APP STATE ──
    const state = {
        symbol: "NIFTY",
        workingDate: "{{ $workingDate }}",
        isHistorical: {{ !empty($isHistorical) ? 'true' : 'false' }},
        expiry: "{{ $selectedExpiry }}",
        indexKey: "{{ $indexKey }}",
        contracts: @json($contracts),
        strategySignals: @json($strategySignals),
        activeInstrumentKey: null,
        activeInstrumentType: 'FUT',
        activeStrike: 0,
        feedMode: 'live',
        depthMode: 'full_d30',
        _staleDepthTicks: 0,
        _autoSwitchedTo5D: false,
        ws: null,
        wsUrl: null,
        protobufRoot: null,
        soundEnabled: true,
        currentAlertKey: '',
        dismissedAlertKey: '',
        lastAlertTime: 0,
        lastStackAlertTime: 0,
        lastSignalLogTime: 0,
        activeMarketOrderAlert: null,
        lastLoggedMarketAlertKey: '',
        isReconnecting: false,
        lastTickMs: 0,
        activeLoggedSignals: [],
        currentOptionTrade: null,
        wallPersistence: {},
        
        // 30 Depth Data Store
        depthData: {
            bids: [],
            asks: [],
            ltp: 0,
            atp: 0,
            vtt: 0,
            tbq: 0,
            tsq: 0,
            spread: 0.05,
            microPrice: 0,
            midPrice: 0,
            obi5: 0,
            obi10: 0,
            obi20: 0,
            obi30: 0,
            liquidityWalls: [],
            pulledSpoofCount: 0,
            absorptionPct: 0,
            bidStack: null,
            askStack: null,
            cvd: 0,
            bookSlopeRatio: 1.0,
            vpoc: {
                price: 0,
                volume: 0,
                isSupport: true,
                ordersEstimate: 0
            }
        },
        
        // Continuous Cumulative Volume Delta (CVD) & Divergence State
        cvd: {
            current: 0,
            sessionHigh: 0,
            sessionLow: 0,
            history: [],
            divergence: 'NONE', // 'NONE', 'BULLISH', 'BEARISH'
            divergenceText: 'Normal Flow (In Sync)',
            lastDivergenceTime: 0
        },

        // Book Slope & Curvature State
        bookSlope: {
            bidSlopeNear: 0,
            askSlopeNear: 0,
            bidSlopeDeep: 0,
            askSlopeDeep: 0,
            ratio: 1.0,
            asymmetry: 'NEUTRAL',
            asymmetryText: 'Balanced Book (1.00x)'
        },

        // Real-Time Tape Mechanics & Order Flow Execution State ("Lifting the Offer" vs "Hitting the Bid" vs "Absorption")
        tapeMechanics: {
            state: 'BALANCED',
            label: 'BALANCED AUCTION',
            subtext: 'Spread Equilibrium',
            color: 'slate',
            recentAskVolume: 0,
            recentBidVolume: 0,
            askHits: 0,
            bidHits: 0,
            lastTickTime: 0
        },

        // Master Strategic Anchor State (NIFTY 50 Breadth Anchor)
        masterAnchor: null,

        // Engine Inspector Journal State
        journalFilter: 'ALL',
        cachedJournalLogs: [],

        volumeProfile: {},
        lastVtt: 0,
        simInterval: null,

        // Highest Traded ASK and BID Quantities (Master Session Storage from 09:15 onwards)
        topTradedVolume: {
            sessionAnchorAsk: @json($sessionAlertsAsk ?? []),
            sessionAnchorBid: @json($sessionAlertsBid ?? []),
            allAsk: @json($sessionAlertsAsk ?? []),
            allBid: @json($sessionAlertsBid ?? []),
            skipTime: localStorage.getItem('order_flow_skip_open_time') || 'none',
            activeView: localStorage.getItem('order_flow_top_traded_view') || 'both',
            isCollapsed: localStorage.getItem('order_flow_top_traded_collapsed') === 'true',
        },

        // Today's Top 5 Accumulated Volume Clusters (Grouped by Executed Price Level)
        todayClusters: {
            activeView: localStorage.getItem('order_flow_today_clusters_view') || 'both',
            isCollapsed: localStorage.getItem('order_flow_today_clusters_collapsed') === 'true',
            topAsk: [],
            topBid: [],
        },

        // Previous Day Institutional Anchors (Top 5 Ask & Bid Traded Volumes vs Live Stream Price)
        pdAnchors: {
            prevDate: "{{ $prevTradingDate }}",
            topAsk: @json($prevTopAsk ?? []),
            topBid: @json($prevTopBid ?? []),
            activeView: 'both', // 'both', 'ask', 'bid'
            isCollapsed: localStorage.getItem('order_flow_pd_anchors_collapsed') === 'true',
        }
    };

    // ── HIGHEST TRADED ASK & BID VOLUME FOOTPRINT (FROM 09:15 WITH SKIP FILTER) ──
    function cleanCorruptedTrades(showFeedback = false) {
        const workingDate = "{{ $workingDate }}";
        const maxLimit = 35000;
        const spotRef = {{ (float) ($spotPrice ?? 0) }};
        const isPlausible = (x) => {
            if (!x || x.qty < 500 || x.qty > maxLimit) return false;
            if (spotRef > 1000 && Math.abs(x.price - spotRef) > 600) return false;
            return true;
        };
        state.topTradedVolume.allAsk = (state.topTradedVolume.allAsk || []).filter(isPlausible);
        state.topTradedVolume.allBid = (state.topTradedVolume.allBid || []).filter(isPlausible);
        state.topTradedVolume.sessionAnchorAsk = (state.topTradedVolume.sessionAnchorAsk || []).filter(isPlausible);
        state.topTradedVolume.sessionAnchorBid = (state.topTradedVolume.sessionAnchorBid || []).filter(isPlausible);
        try {
            localStorage.setItem(`order_flow_all_ask_${workingDate}`, JSON.stringify(state.topTradedVolume.allAsk));
            localStorage.setItem(`order_flow_all_bid_${workingDate}`, JSON.stringify(state.topTradedVolume.allBid));
        } catch (e) {}
        renderTopTradedVolumeUI();
        if (showFeedback) {
            console.log('🧹 Cleaned disconnect outlier volume prints from browser storage.');
            const btn = document.getElementById('btn-clean-outliers');
            if (btn) {
                const oldText = btn.innerHTML;
                btn.innerHTML = '<span>✅ Cleaned</span>';
                btn.className = 'px-1.5 py-0.5 rounded-md bg-emerald-800 text-emerald-200 border border-emerald-600 text-[10px] font-bold transition flex items-center gap-1';
                setTimeout(() => {
                    btn.innerHTML = oldText;
                    btn.className = 'px-1.5 py-0.5 rounded-md bg-slate-800 hover:bg-slate-700 text-slate-400 hover:text-amber-300 border border-slate-700 text-[10px] font-bold transition flex items-center gap-1 cursor-pointer';
                }, 2000);
            }
        }
    }
    window.cleanCorruptedTrades = cleanCorruptedTrades;

    // ── SESSION CUMULATIVE VOLUME & DOMINANCE RADAR (70% COLUMN) ──
    window.sessionDominanceState = {
        buyQty: {{ (int) ($sessionTotals['buy_qty'] ?? 0) }},
        sellQty: {{ (int) ($sessionTotals['sell_qty'] ?? 0) }},
        buyTrades: {{ (int) ($sessionTotals['buy_trades'] ?? 0) }},
        sellTrades: {{ (int) ($sessionTotals['sell_trades'] ?? 0) }},
    };

    function updateSessionCumulativeRadar(data = null) {
        if (data) {
            if (data.total_buy_qty !== undefined) sessionDominanceState.buyQty = parseInt(data.total_buy_qty) || 0;
            if (data.total_sell_qty !== undefined) sessionDominanceState.sellQty = parseInt(data.total_sell_qty) || 0;
            if (data.total_buy_trades !== undefined) sessionDominanceState.buyTrades = parseInt(data.total_buy_trades) || 0;
            if (data.total_sell_trades !== undefined) sessionDominanceState.sellTrades = parseInt(data.total_sell_trades) || 0;
        }

        const bQty = sessionDominanceState.buyQty || 0;
        const sQty = sessionDominanceState.sellQty || 0;
        const bTrades = sessionDominanceState.buyTrades || 0;
        const sTrades = sessionDominanceState.sellTrades || 0;

        const totalVol = bQty + sQty;
        const totalTrades = bTrades + sTrades;
        const netDelta = bQty - sQty;

        const buyPct = totalVol > 0 ? (bQty / totalVol * 100) : 50;
        const sellPct = totalVol > 0 ? (sQty / totalVol * 100) : 50;

        const ratio = sQty > 0 ? (bQty / sQty) : (bQty > 0 ? 99.0 : 1.0);
        const sellRatio = bQty > 0 ? (sQty / bQty) : (sQty > 0 ? 99.0 : 1.0);

        // Helper for quantity formatting
        const fmtQty = (q) => {
            const absQ = Math.abs(q);
            if (absQ >= 10000000) return (q / 10000000).toFixed(2) + 'Cr';
            if (absQ >= 100000) return (q / 100000).toFixed(1) + 'L';
            if (absQ >= 1000) return (q / 1000).toFixed(1) + 'k';
            return q.toLocaleString();
        };

        // Update Buy Stats
        const buyVolEl = document.getElementById('session-buy-vol');
        const buyPctEl = document.getElementById('session-buy-pct');
        const buyTradesEl = document.getElementById('session-buy-trades');
        const buyBarEl = document.getElementById('session-buy-bar');

        if (buyVolEl) buyVolEl.textContent = fmtQty(bQty);
        if (buyPctEl) buyPctEl.textContent = `${buyPct.toFixed(1)}%`;
        if (buyTradesEl) buyTradesEl.textContent = bTrades.toLocaleString();
        if (buyBarEl) buyBarEl.style.width = `${Math.min(100, Math.max(2, buyPct))}%`;

        // Update Sell Stats
        const sellVolEl = document.getElementById('session-sell-vol');
        const sellPctEl = document.getElementById('session-sell-pct');
        const sellTradesEl = document.getElementById('session-sell-trades');
        const sellBarEl = document.getElementById('session-sell-bar');

        if (sellVolEl) sellVolEl.textContent = fmtQty(sQty);
        if (sellPctEl) sellPctEl.textContent = `${sellPct.toFixed(1)}%`;
        if (sellTradesEl) sellTradesEl.textContent = sTrades.toLocaleString();
        if (sellBarEl) sellBarEl.style.width = `${Math.min(100, Math.max(2, sellPct))}%`;

        // Update Summary Strip & 25% Hero Panel (Net CVD, Ratio & Actionable Bias)
        const totVolEl = document.getElementById('session-total-vol');
        const totTradesEl = document.getElementById('session-total-trades');
        const netDeltaEl = document.getElementById('session-net-delta');
        const ratioValEl = document.getElementById('session-ratio-val');
        const ratioSideEl = document.getElementById('session-ratio-side');
        const heroPanelEl = document.getElementById('session-hero-panel');
        const biasBadgeEl = document.getElementById('session-bias-badge');

        const isBuyDom = bQty > sQty * 1.15;
        const isSellDom = sQty > bQty * 1.15;
        const domRatio = bQty >= sQty ? ratio : sellRatio;
        const domSide = bQty >= sQty ? 'BUY' : 'SELL';

        if (totVolEl) totVolEl.textContent = fmtQty(totalVol);
        if (totTradesEl) totTradesEl.textContent = totalTrades.toLocaleString();
        if (netDeltaEl) {
            netDeltaEl.textContent = `${netDelta >= 0 ? '+' : ''}${fmtQty(netDelta)}`;
            netDeltaEl.className = `text-xl sm:text-2xl font-black font-mono leading-none tracking-tight ${netDelta >= 0 ? 'text-emerald-300' : 'text-rose-300'}`;
        }
        if (ratioValEl) {
            ratioValEl.textContent = `${domRatio.toFixed(2)}x`;
            ratioValEl.className = `text-xl sm:text-2xl font-black font-mono tracking-tight ${bQty >= sQty ? 'text-emerald-300' : 'text-rose-300'}`;
        }
        if (ratioSideEl) {
            ratioSideEl.textContent = domSide;
            ratioSideEl.className = `text-[9px] font-black font-mono ${bQty >= sQty ? 'text-emerald-400' : 'text-rose-400'}`;
        }
        if (heroPanelEl) {
            const heroTone = isBuyDom
                ? 'bg-emerald-950/35 border-emerald-500/40 shadow-inner shadow-emerald-500/10'
                : (isSellDom
                    ? 'bg-rose-950/35 border-rose-500/40 shadow-inner shadow-rose-500/10'
                    : 'bg-slate-950/70 border-slate-800');
            heroPanelEl.className = `grid grid-cols-2 divide-x divide-slate-800/80 items-center rounded-lg border px-2 py-2.5 text-center transition-all duration-300 ${heroTone}`;
        }
        if (biasBadgeEl) {
            let biasText = 'BALANCED';
            let biasTone = 'bg-slate-900 text-slate-400 border-slate-700/60';
            if (isBuyDom && ratio >= 2.0) {
                biasText = 'BUY ON DIP';
                biasTone = 'bg-emerald-500/20 text-emerald-300 border-emerald-500/40';
            } else if (isBuyDom) {
                biasText = 'BULLISH EDGE';
                biasTone = 'bg-emerald-500/10 text-emerald-400 border-emerald-500/30';
            } else if (isSellDom && sellRatio >= 2.0) {
                biasText = 'SELL ON RALLY';
                biasTone = 'bg-rose-500/20 text-rose-300 border-rose-500/40';
            } else if (isSellDom) {
                biasText = 'BEARISH EDGE';
                biasTone = 'bg-rose-500/10 text-rose-400 border-rose-500/30';
            }
            biasBadgeEl.textContent = biasText;
            biasBadgeEl.className = `mt-1 px-1.5 py-0.5 rounded text-[7.5px] font-black uppercase tracking-wider border leading-none ${biasTone}`;
        }

        // Update Dominance Verdict Pill
        const pillEl = document.getElementById('session-dominance-pill');
        if (pillEl) {
            if (isBuyDom) {
                pillEl.className = 'px-2 py-0.5 rounded text-[8.5px] sm:text-[9px] font-black font-mono border transition-all duration-300 flex items-center gap-1 bg-emerald-500/20 text-emerald-300 border-emerald-500/40 shadow-xs shadow-emerald-500/20';
                pillEl.innerHTML = `<span>🟢 BUYERS DOMINANT</span>`;
            } else if (isSellDom) {
                pillEl.className = 'px-2 py-0.5 rounded text-[8.5px] sm:text-[9px] font-black font-mono border transition-all duration-300 flex items-center gap-1 bg-rose-500/20 text-rose-300 border-rose-500/40 shadow-xs shadow-rose-500/20';
                pillEl.innerHTML = `<span>🔴 SELLERS DOMINANT</span>`;
            } else {
                pillEl.className = 'px-2 py-0.5 rounded text-[8.5px] sm:text-[9px] font-black font-mono border transition-all duration-300 flex items-center gap-1 bg-slate-950 text-slate-300 border-slate-800';
                pillEl.innerHTML = `<span>⚖️ BALANCED TAPE</span>`;
            }
        }

        // Sync Radar Buy/Sell Line Chart Legend & Insight
        const radarBuyEl = document.getElementById('radar-legend-buy');
        const radarSellEl = document.getElementById('radar-legend-sell');
        const radarGapEl = document.getElementById('radar-legend-gap');
        const radarInsightEl = document.getElementById('radar-footer-insight');
        if (radarBuyEl) radarBuyEl.textContent = fmtQty(bQty);
        if (radarSellEl) radarSellEl.textContent = fmtQty(sQty);
        if (radarGapEl) {
            radarGapEl.textContent = `${netDelta >= 0 ? '+' : ''}${fmtQty(netDelta)}`;
            radarGapEl.className = `px-1.5 py-0.2 rounded text-[8px] font-black border ${netDelta >= 0 ? 'bg-emerald-500/15 text-emerald-300 border-emerald-500/35' : 'bg-rose-500/15 text-rose-300 border-rose-500/35'}`;
        }
        if (radarInsightEl) {
            radarInsightEl.textContent = bQty >= sQty
                ? `Buyers +${fmtQty(netDelta)} (${ratio.toFixed(2)}x)`
                : `Sellers +${fmtQty(Math.abs(netDelta))} (${sellRatio.toFixed(2)}x)`;
            radarInsightEl.className = `font-bold shrink-0 ${netDelta >= 0 ? 'text-emerald-400' : 'text-rose-400'}`;
        }
        if (typeof window.renderRadarBuySellChart === 'function') {
            window.renderRadarBuySellChart();
        }
    }
    window.updateSessionCumulativeRadar = updateSessionCumulativeRadar;

    // ── RADAR CUMULATIVE BUY vs SELL LINE CHART (ENTERPRISE VIEW) ──
    const radarChartState = {
        points: [],
        hoverIdx: -1,
        resizeBound: false,
        mouseBound: false,
    };

    function fmtRadarCompact(q) {
        const absQ = Math.abs(q);
        const sign = q < 0 ? '-' : '';
        if (absQ >= 10000000) return sign + (absQ / 10000000).toFixed(2) + 'Cr';
        if (absQ >= 100000) return sign + (absQ / 100000).toFixed(1) + 'L';
        if (absQ >= 1000) return sign + (absQ / 1000).toFixed(1) + 'k';
        return sign + Math.round(absQ).toLocaleString();
    }

    function renderRadarBuySellChart() {
        const chartView = document.getElementById('radar-chart-view');
        const wrapper = document.getElementById('radar-chart-wrapper');
        const canvas = document.getElementById('radar-buysell-line-chart');
        const emptyEl = document.getElementById('radar-chart-empty');
        if (!chartView || !wrapper || !canvas || chartView.classList.contains('hidden')) return;

        const w = wrapper.clientWidth;
        const h = wrapper.clientHeight;
        if (w <= 0 || h <= 0) return;

        const rawBuckets = (typeof v5mState !== 'undefined' && v5mState.data && Array.isArray(v5mState.data.buckets))
            ? v5mState.data.buckets
            : [];

        const points = [];
        let cumBuy = 0;
        let cumSell = 0;
        for (let i = 0; i < rawBuckets.length; i++) {
            const b = rawBuckets[i];
            const bBuy = Number(b.buy_qty) || 0;
            const bSell = Number(b.sell_qty) || 0;
            cumBuy += bBuy;
            cumSell += bSell;
            points.push({
                time: b.time || '--:--',
                cumBuy,
                cumSell,
                barBuy: bBuy,
                barSell: bSell,
            });
        }

        if (points.length === 0 && (sessionDominanceState.buyQty > 0 || sessionDominanceState.sellQty > 0)) {
            points.push({ time: '09:15', cumBuy: 0, cumSell: 0, barBuy: 0, barSell: 0 });
            points.push({
                time: 'NOW',
                cumBuy: sessionDominanceState.buyQty,
                cumSell: sessionDominanceState.sellQty,
                barBuy: sessionDominanceState.buyQty,
                barSell: sessionDominanceState.sellQty,
            });
        } else if (points.length === 1) {
            points.unshift({ time: 'OPEN', cumBuy: 0, cumSell: 0, barBuy: 0, barSell: 0 });
        }

        radarChartState.points = points;

        if (points.length === 0) {
            if (emptyEl) emptyEl.classList.remove('hidden');
            const ctx = canvas.getContext('2d');
            if (ctx) ctx.clearRect(0, 0, canvas.width, canvas.height);
            return;
        }
        if (emptyEl) emptyEl.classList.add('hidden');

        const dpr = window.devicePixelRatio || 1;
        canvas.width = Math.round(w * dpr);
        canvas.height = Math.round(h * dpr);
        const ctx = canvas.getContext('2d');
        if (!ctx) return;

        ctx.resetTransform();
        ctx.scale(dpr, dpr);
        ctx.clearRect(0, 0, w, h);

        const padLeft = 8;
        const padRight = 58;
        const padTop = 10;
        const padBottom = 16;
        const plotW = Math.max(20, w - padLeft - padRight);
        const plotH = Math.max(20, h - padTop - padBottom);

        let maxVal = 1000;
        let maxBarVal = 100;
        for (let i = 0; i < points.length; i++) {
            if (points[i].cumBuy > maxVal) maxVal = points[i].cumBuy;
            if (points[i].cumSell > maxVal) maxVal = points[i].cumSell;
            if (points[i].barBuy > maxBarVal) maxBarVal = points[i].barBuy;
            if (points[i].barSell > maxBarVal) maxBarVal = points[i].barSell;
        }
        maxVal = maxVal * 1.12; // 12% headroom

        const getX = (idx) => {
            if (points.length <= 1) return padLeft + plotW / 2;
            return padLeft + (idx / (points.length - 1)) * plotW;
        };
        const getY = (val) => padTop + plotH - (val / maxVal) * plotH;

        // 5 Horizontal gridlines & Right-side Y-axis scale labels
        ctx.font = 'bold 8.5px monospace';
        ctx.textAlign = 'left';
        ctx.textBaseline = 'middle';
        const gridSteps = [0, 0.25, 0.5, 0.75, 1];
        gridSteps.forEach((step) => {
            const val = maxVal * step;
            const y = getY(val);
            ctx.beginPath();
            ctx.setLineDash(step === 0 ? [] : [3, 3]);
            ctx.strokeStyle = step === 0 ? 'rgba(148, 163, 184, 0.28)' : 'rgba(148, 163, 184, 0.12)';
            ctx.lineWidth = 1;
            ctx.moveTo(padLeft, y);
            ctx.lineTo(w - padRight, y);
            ctx.stroke();
            ctx.setLineDash([]);

            ctx.fillStyle = '#64748b';
            ctx.fillText(step === 0 ? '0' : fmtRadarCompact(val), w - padRight + 5, y);
        });

        // Vertical time gridlines & Bottom X-axis time ticks (up to 5 ticks)
        const tickCount = Math.min(5, points.length);
        const tickIndices = [];
        for (let t = 0; t < tickCount; t++) {
            const idx = tickCount <= 1 ? 0 : Math.round((t / (tickCount - 1)) * (points.length - 1));
            if (!tickIndices.includes(idx)) tickIndices.push(idx);
        }

        ctx.font = 'bold 8.5px monospace';
        ctx.textBaseline = 'bottom';
        tickIndices.forEach((tIdx, pos) => {
            const tx = getX(tIdx);
            ctx.beginPath();
            ctx.setLineDash([2, 4]);
            ctx.strokeStyle = 'rgba(148, 163, 184, 0.10)';
            ctx.lineWidth = 1;
            ctx.moveTo(tx, padTop);
            ctx.lineTo(tx, padTop + plotH);
            ctx.stroke();
            ctx.setLineDash([]);

            ctx.fillStyle = '#64748b';
            ctx.textAlign = pos === 0 ? 'left' : (pos === tickIndices.length - 1 ? 'right' : 'center');
            ctx.fillText(points[tIdx].time, tx, h - 2);
        });

        // Right-axis separator line
        ctx.beginPath();
        ctx.strokeStyle = 'rgba(148, 163, 184, 0.16)';
        ctx.lineWidth = 1;
        ctx.moveTo(w - padRight, padTop);
        ctx.lineTo(w - padRight, padTop + plotH);
        ctx.stroke();

        // Subtle Per-5m Activity Bars at the bottom (shows increasing vs decreasing momentum)
        const slotW = points.length > 1 ? Math.max(3, Math.min(12, (plotW / points.length) * 0.65)) : 8;
        const singleBarW = Math.max(1.5, slotW / 2 - 0.5);
        const maxBarPx = plotH * 0.28;
        points.forEach((p, idx) => {
            const cx = getX(idx);
            const buyH = (p.barBuy / maxBarVal) * maxBarPx;
            const sellH = (p.barSell / maxBarVal) * maxBarPx;
            if (buyH > 0.5) {
                ctx.fillStyle = 'rgba(16, 185, 129, 0.26)';
                ctx.fillRect(cx - singleBarW - 0.5, padTop + plotH - buyH, singleBarW, buyH);
            }
            if (sellH > 0.5) {
                ctx.fillStyle = 'rgba(244, 63, 94, 0.26)';
                ctx.fillRect(cx + 0.5, padTop + plotH - sellH, singleBarW, sellH);
            }
        });

        // Helper to draw area + line
        function drawSeries(key, lineColor, gradTop, gradBottom) {
            const grad = ctx.createLinearGradient(0, padTop, 0, padTop + plotH);
            grad.addColorStop(0, gradTop);
            grad.addColorStop(1, gradBottom);

            ctx.beginPath();
            points.forEach((p, idx) => {
                const x = getX(idx);
                const y = getY(p[key]);
                if (idx === 0) ctx.moveTo(x, y);
                else ctx.lineTo(x, y);
            });
            ctx.lineTo(getX(points.length - 1), padTop + plotH);
            ctx.lineTo(getX(0), padTop + plotH);
            ctx.closePath();
            ctx.fillStyle = grad;
            ctx.fill();

            ctx.beginPath();
            points.forEach((p, idx) => {
                const x = getX(idx);
                const y = getY(p[key]);
                if (idx === 0) ctx.moveTo(x, y);
                else ctx.lineTo(x, y);
            });
            ctx.strokeStyle = lineColor;
            ctx.lineWidth = 2;
            ctx.lineJoin = 'round';
            ctx.lineCap = 'round';
            ctx.stroke();
        }

        // Draw Sell first, then Buy
        drawSeries('cumSell', '#f43f5e', 'rgba(244, 63, 94, 0.16)', 'rgba(244, 63, 94, 0.01)');
        drawSeries('cumBuy', '#10b981', 'rgba(16, 185, 129, 0.16)', 'rgba(16, 185, 129, 0.01)');

        // Latest endpoint glowing dots + Right-side Live Value Pills with Momentum Arrow
        const lastIdx = points.length - 1;
        const lastPt = points[lastIdx];
        const prevPt = lastIdx > 0 ? points[lastIdx - 1] : null;
        const lastX = getX(lastIdx);
        const lastBuyY = getY(lastPt.cumBuy);
        const lastSellY = getY(lastPt.cumSell);

        const buyTrend = prevPt ? (lastPt.barBuy > prevPt.barBuy * 1.05 ? '▲' : (lastPt.barBuy < prevPt.barBuy * 0.95 ? '▼' : '▬')) : '';
        const sellTrend = prevPt ? (lastPt.barSell > prevPt.barSell * 1.05 ? '▲' : (lastPt.barSell < prevPt.barSell * 0.95 ? '▼' : '▬')) : '';

        const pills = [
            { y: lastBuyY, label: `${fmtRadarCompact(lastPt.cumBuy)} ${buyTrend}`.trim(), bg: '#064e3b', border: '#10b981', text: '#6ee7b7', dot: '#34d399', glow: 'rgba(16, 185, 129, 0.45)' },
            { y: lastSellY, label: `${fmtRadarCompact(lastPt.cumSell)} ${sellTrend}`.trim(), bg: '#4c0519', border: '#f43f5e', text: '#fda4af', dot: '#fb7185', glow: 'rgba(244, 63, 94, 0.45)' },
        ];

        // Sort top-to-bottom and prevent pill overlap
        pills.sort((a, b) => a.y - b.y);
        const pillH = 14;
        const minGap = 16;
        pills[0].pillY = Math.max(padTop + pillH / 2, Math.min(padTop + plotH - pillH / 2, pills[0].y));
        pills[1].pillY = Math.max(padTop + pillH / 2, Math.min(padTop + plotH - pillH / 2, pills[1].y));
        if (pills[1].pillY - pills[0].pillY < minGap) {
            const mid = (pills[0].pillY + pills[1].pillY) / 2;
            pills[0].pillY = Math.max(padTop + pillH / 2, mid - minGap / 2);
            pills[1].pillY = Math.min(padTop + plotH - pillH / 2, pills[0].pillY + minGap);
        }

        pills.forEach((p) => {
            // Endpoint glow & dot
            ctx.beginPath();
            ctx.arc(lastX, p.y, 4.5, 0, Math.PI * 2);
            ctx.fillStyle = p.glow;
            ctx.fill();

            ctx.beginPath();
            ctx.arc(lastX, p.y, 2.5, 0, Math.PI * 2);
            ctx.fillStyle = p.dot;
            ctx.fill();

            // Right-side pill badge
            const rx = w - padRight + 3;
            const rw = padRight - 5;
            const ry = p.pillY - pillH / 2;
            ctx.fillStyle = p.bg;
            ctx.strokeStyle = p.border;
            ctx.lineWidth = 1;
            ctx.beginPath();
            ctx.roundRect(rx, ry, rw, pillH, 3);
            ctx.fill();
            ctx.stroke();

            ctx.font = 'bold 8.5px monospace';
            ctx.fillStyle = p.text;
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            ctx.fillText(p.label, rx + rw / 2, p.pillY + 0.5);
        });

        // Hover crosshair
        if (radarChartState.hoverIdx >= 0 && radarChartState.hoverIdx < points.length) {
            const hIdx = radarChartState.hoverIdx;
            const hp = points[hIdx];
            const hx = getX(hIdx);

            ctx.beginPath();
            ctx.setLineDash([2, 2]);
            ctx.strokeStyle = 'rgba(148, 163, 184, 0.55)';
            ctx.lineWidth = 1;
            ctx.moveTo(hx, padTop);
            ctx.lineTo(hx, padTop + plotH);
            ctx.stroke();
            ctx.setLineDash([]);

            [
                { y: getY(hp.cumBuy), color: '#10b981' },
                { y: getY(hp.cumSell), color: '#f43f5e' },
            ].forEach((d) => {
                ctx.beginPath();
                ctx.arc(hx, d.y, 3.5, 0, Math.PI * 2);
                ctx.fillStyle = '#0f172a';
                ctx.fill();
                ctx.lineWidth = 2;
                ctx.strokeStyle = d.color;
                ctx.stroke();
            });
        }

        // Bind mouse & resize listeners once
        if (!radarChartState.mouseBound) {
            radarChartState.mouseBound = true;
            canvas.addEventListener('mousemove', (e) => {
                const pts = radarChartState.points;
                if (!pts || pts.length === 0) return;
                const rect = canvas.getBoundingClientRect();
                const mx = e.clientX - rect.left;
                const pW = Math.max(20, rect.width - padLeft - padRight);
                const ratioX = Math.max(0, Math.min(1, (mx - padLeft) / pW));
                const idx = pts.length <= 1 ? 0 : Math.round(ratioX * (pts.length - 1));

                if (radarChartState.hoverIdx !== idx) {
                    radarChartState.hoverIdx = idx;
                    renderRadarBuySellChart();
                }

                const pt = pts[idx];
                const tooltip = document.getElementById('radar-chart-tooltip');
                if (tooltip && pt) {
                    const net = pt.cumBuy - pt.cumSell;
                    const ratioVal = pt.cumBuy >= pt.cumSell
                        ? (pt.cumSell > 0 ? (pt.cumBuy / pt.cumSell).toFixed(2) + 'x BUY' : 'BUY')
                        : (pt.cumBuy > 0 ? (pt.cumSell / pt.cumBuy).toFixed(2) + 'x SELL' : 'SELL');

                    tooltip.innerHTML = `
                        <div class="font-black text-white border-b border-slate-800 pb-0.5 mb-0.5 flex items-center justify-between gap-3">
                            <span>⏱ ${pt.time}</span>
                            <span class="${net >= 0 ? 'text-emerald-400' : 'text-rose-400'}">${ratioVal}</span>
                        </div>
                        <div class="flex items-center justify-between gap-3 text-emerald-300">
                            <span>● Cum Buy:</span>
                            <span class="font-bold">${fmtRadarCompact(pt.cumBuy)} <span class="text-slate-400 text-[8px]">(+${fmtRadarCompact(pt.barBuy)})</span></span>
                        </div>
                        <div class="flex items-center justify-between gap-3 text-rose-300">
                            <span>● Cum Sell:</span>
                            <span class="font-bold">${fmtRadarCompact(pt.cumSell)} <span class="text-slate-400 text-[8px]">(+${fmtRadarCompact(pt.barSell)})</span></span>
                        </div>
                        <div class="flex items-center justify-between gap-3 pt-0.5 border-t border-slate-800/80">
                            <span class="text-slate-400">Net CVD:</span>
                            <span class="font-black ${net >= 0 ? 'text-emerald-300' : 'text-rose-300'}">${net >= 0 ? '+' : ''}${fmtRadarCompact(net)}</span>
                        </div>
                    `;
                    tooltip.classList.remove('hidden');

                    const ttW = tooltip.offsetWidth || 155;
                    const ttH = tooltip.offsetHeight || 72;
                    let left = mx + 10;
                    if (left + ttW > rect.width - 4) left = Math.max(4, mx - ttW - 10);
                    let top = Math.max(4, Math.min(rect.height - ttH - 4, (e.clientY - rect.top) - ttH / 2));
                    tooltip.style.left = `${left}px`;
                    tooltip.style.top = `${top}px`;
                }
            });

            canvas.addEventListener('mouseleave', () => {
                radarChartState.hoverIdx = -1;
                const tooltip = document.getElementById('radar-chart-tooltip');
                if (tooltip) tooltip.classList.add('hidden');
                renderRadarBuySellChart();
            });
        }

        if (!radarChartState.resizeBound) {
            radarChartState.resizeBound = true;
            window.addEventListener('resize', () => {
                renderRadarBuySellChart();
            });
        }
    }
    window.renderRadarBuySellChart = renderRadarBuySellChart;

    function initTopTradedVolume() {
        const workingDate = "{{ $workingDate }}";
        const savedSkip = localStorage.getItem('order_flow_skip_open_time');
        if (savedSkip) {
            state.topTradedVolume.skipTime = savedSkip;
            const sel = document.getElementById('sel-top-traded-skip');
            if (sel) sel.value = savedSkip;
        }

        try {
            const savedAsk = localStorage.getItem(`order_flow_all_ask_${workingDate}`);
            const savedBid = localStorage.getItem(`order_flow_all_bid_${workingDate}`);
            if (savedAsk) {
                const pAsk = JSON.parse(savedAsk);
                if (Array.isArray(pAsk) && pAsk.length > 0) {
                    const sanitizedAsk = pAsk.filter(x => x && x.qty >= 500 && x.qty <= 35000);
                    state.topTradedVolume.allAsk = mergeSessionTrades(state.topTradedVolume.allAsk, sanitizedAsk);
                }
            }
            if (savedBid) {
                const pBid = JSON.parse(savedBid);
                if (Array.isArray(pBid) && pBid.length > 0) {
                    const sanitizedBid = pBid.filter(x => x && x.qty >= 500 && x.qty <= 35000);
                    state.topTradedVolume.allBid = mergeSessionTrades(state.topTradedVolume.allBid, sanitizedBid);
                }
            }
        } catch (e) {
            console.warn('Error reading saved session trades:', e);
        }

        // Always re-merge master sessionAnchor trades (from 09:15 start) to ensure morning peak trades are never lost
        if (state.topTradedVolume.sessionAnchorAsk && state.topTradedVolume.sessionAnchorAsk.length > 0) {
            const sanitizedAnchorAsk = state.topTradedVolume.sessionAnchorAsk.filter(x => x && x.qty >= 500 && x.qty <= 35000);
            state.topTradedVolume.allAsk = mergeSessionTrades(state.topTradedVolume.allAsk, sanitizedAnchorAsk);
        }
        if (state.topTradedVolume.sessionAnchorBid && state.topTradedVolume.sessionAnchorBid.length > 0) {
            const sanitizedAnchorBid = state.topTradedVolume.sessionAnchorBid.filter(x => x && x.qty >= 500 && x.qty <= 35000);
            state.topTradedVolume.allBid = mergeSessionTrades(state.topTradedVolume.allBid, sanitizedAnchorBid);
        }

        // Auto-scrub any outlier artifacts from localStorage
        cleanCorruptedTrades(false);

        // Flush any initial localStorage cached trades into database to ensure complete sync
        if (state.topTradedVolume.allAsk.length > 0 || state.topTradedVolume.allBid.length > 0) {
            setTimeout(() => {
                syncBatchTradedVolumesToDb([...state.topTradedVolume.allAsk, ...state.topTradedVolume.allBid]);
            }, 2500);
        }

        applyTopTradedCollapseUI();
        applyTopTradedViewUI();
        renderTopTradedVolumeUI();
    }

    function mergeSessionTrades(existing, incoming) {
        const map = new Map();
        [...(existing || []), ...(incoming || [])].forEach(item => {
            if (!item || !item.qty || item.qty <= 0) return;
            const priceNum = parseFloat(item.price);
            const qtyNum = parseInt(item.qty);
            const timeStr = String(item.time || '').trim();
            const sideStr = String(item.side || 'ASK').toUpperCase();
            if (!timeStr || isNaN(priceNum) || isNaN(qtyNum)) return;
            // Purge network disconnect volume spikes (> 35,000 qty)
            if (qtyNum > 35000) return;

            const key = `${timeStr}_${priceNum.toFixed(2)}_${sideStr}`;
            if (!map.has(key) || map.get(key).qty < qtyNum) {
                map.set(key, {
                    time: timeStr,
                    price: priceNum,
                    qty: qtyNum,
                    side: sideStr
                });
            }
        });
        const arr = Array.from(map.values());
        arr.sort((a, b) => a.time.localeCompare(b.time));
        return arr;
    }

    function pruneTradesKeepHighest(list, maxKeep = 300, anchorList = []) {
        if (!Array.isArray(list) || list.length <= maxKeep) return list;

        // Collect anchor items so they are permanently protected from eviction
        const anchorKeys = new Set((anchorList || []).map(x => `${x.time}_${Number(x.price).toFixed(2)}_${x.side}`));

        // Sort copy by quantity descending to identify the highest session prints
        const sortedByQty = [...list].sort((a, b) => b.qty - a.qty);
        // Protect top 100 highest prints of all time across the entire day
        const topPrints = sortedByQty.slice(0, 100);
        const protectedKeys = new Set([
            ...anchorKeys,
            ...topPrints.map(x => `${x.time}_${Number(x.price).toFixed(2)}_${x.side}`)
        ]);

        const kept = [];
        const seen = new Set();

        // 1. Keep all protected items (anchors from trade start + top 100 highest volume prints)
        list.forEach(item => {
            const k = `${item.time}_${Number(item.price).toFixed(2)}_${item.side}`;
            if (protectedKeys.has(k) && !seen.has(k)) {
                kept.push(item);
                seen.add(k);
            }
        });

        // 2. Fill remaining capacity up to maxKeep with recent prints
        for (let i = list.length - 1; i >= 0 && kept.length < maxKeep; i--) {
            const item = list[i];
            const k = `${item.time}_${Number(item.price).toFixed(2)}_${item.side}`;
            if (!seen.has(k)) {
                kept.push(item);
                seen.add(k);
            }
        }

        kept.sort((a, b) => a.time.localeCompare(b.time));
        return kept;
    }

    function onTopTradedSkipChange(newVal) {
        state.topTradedVolume.skipTime = newVal;
        try {
            localStorage.setItem('order_flow_skip_open_time', newVal);
        } catch (e) {}
        renderTopTradedVolumeUI();
    }
    window.onTopTradedSkipChange = onTopTradedSkipChange;

    function getFilteredTopTraded(rawList, skipTime) {
        if (!Array.isArray(rawList)) return [];
        const spotRef = state.depthData.ltp || {{ (float) ($spotPrice ?? 0) }};
        // Sanitize any corrupt outlier records from previous disconnects or cross-feed simulator artifacts
        let filtered = rawList.filter(item => {
            if (!item || item.qty < 500 || item.qty > 35000) return false;
            if (spotRef > 1000 && Math.abs(item.price - spotRef) > 600) return false;
            return true;
        });
        if (skipTime && skipTime !== 'none' && skipTime !== '09:15') {
            // E.g. skipTime = '09:30'. Cutoff is 09:30:59, so values start from 09:31:00 onwards
            const cutoff = skipTime.length === 5 ? (skipTime + ':59') : skipTime;
            filtered = filtered.filter(item => item.time > cutoff);
        }
        // Deduplicate very close prints (same minute & price) to show distinct institutional levels
        const map = new Map();
        filtered.forEach(item => {
            const key = `${item.time.substring(0, 5)}_${Number(item.price).toFixed(2)}_${item.side}`;
            if (!map.has(key) || item.qty > map.get(key).qty) {
                map.set(key, item);
            }
        });
        const arr = Array.from(map.values());
        arr.sort((a, b) => b.qty - a.qty);
        return arr.slice(0, 10);
    }

    function recordTradedVolumePrint(side, price, qty, timeStr = null) {
        if (state.isHistorical) return; // Prevent live ticks from overwriting historical day sessions
        const parsedQty = parseInt(qty);
        const parsedPrice = parseFloat(price);
        // Ignore retail noise ticks (< 500 qty) and network disconnect volume spikes (> 35,000 qty)
        if (!parsedQty || parsedQty < 500 || parsedQty > 35000 || !parsedPrice || parsedPrice <= 0) return;

        const time = timeStr || new Date().toLocaleTimeString('en-IN', { hour12: false, hour: '2-digit', minute: '2-digit', second: '2-digit' });
        const isAsk = side === 'ASK' || side === 'BUY';
        const normSide = isAsk ? 'ASK' : 'BID';

        if (typeof window.__dom1mRecordTrade === 'function') {
            window.__dom1mRecordTrade(normSide, parsedPrice, parsedQty);
        }

        const newItem = {
            time: time,
            price: parsedPrice,
            qty: parsedQty,
            side: normSide
        };

        const workingDate = "{{ $workingDate }}";
        if (isAsk) {
            state.topTradedVolume.allAsk = mergeSessionTrades(state.topTradedVolume.allAsk, [newItem]);
            if (state.topTradedVolume.allAsk.length > 500) {
                state.topTradedVolume.allAsk = pruneTradesKeepHighest(state.topTradedVolume.allAsk, 300, state.topTradedVolume.sessionAnchorAsk);
            }
            try {
                localStorage.setItem(`order_flow_all_ask_${workingDate}`, JSON.stringify(state.topTradedVolume.allAsk));
            } catch (e) {}
        } else {
            state.topTradedVolume.allBid = mergeSessionTrades(state.topTradedVolume.allBid, [newItem]);
            if (state.topTradedVolume.allBid.length > 500) {
                state.topTradedVolume.allBid = pruneTradesKeepHighest(state.topTradedVolume.allBid, 300, state.topTradedVolume.sessionAnchorBid);
            }
            try {
                localStorage.setItem(`order_flow_all_bid_${workingDate}`, JSON.stringify(state.topTradedVolume.allBid));
            } catch (e) {}
        }

        // 💾 Persist Trade Print to MySQL Database for Historical Backtesting
        queueTradedVolumeForDbSync(newItem);

        // Update Live Session Dominance Radar (70% column)
        if (normSide === 'ASK') {
            sessionDominanceState.buyQty = (sessionDominanceState.buyQty || 0) + parsedQty;
            sessionDominanceState.buyTrades = (sessionDominanceState.buyTrades || 0) + 1;
        } else {
            sessionDominanceState.sellQty = (sessionDominanceState.sellQty || 0) + parsedQty;
            sessionDominanceState.sellTrades = (sessionDominanceState.sellTrades || 0) + 1;
        }
        updateSessionCumulativeRadar();

        renderTopTradedVolumeUI();
    }
    window.recordTradedVolumePrint = recordTradedVolumePrint;

    // ── DATABASE PERSISTENCE FOR HIGHEST TRADED VOLUME FOOTPRINT ──
    let pendingTradedVolumeSync = [];
    let tradedVolumeSyncTimer = null;
    let isTradedVolumeSyncing = false;

    function queueTradedVolumeForDbSync(item) {
        if (!item || item.qty < 500) return;
        pendingTradedVolumeSync.push(item);

        if (pendingTradedVolumeSync.length >= 10) {
            flushTradedVolumeSync();
        } else if (!tradedVolumeSyncTimer) {
            tradedVolumeSyncTimer = setTimeout(flushTradedVolumeSync, 4000);
        }
    }

    async function flushTradedVolumeSync() {
        if (tradedVolumeSyncTimer) {
            clearTimeout(tradedVolumeSyncTimer);
            tradedVolumeSyncTimer = null;
        }

        if (pendingTradedVolumeSync.length === 0 || isTradedVolumeSyncing) return;

        const batch = [...pendingTradedVolumeSync];
        pendingTradedVolumeSync = [];
        await syncBatchTradedVolumesToDb(batch);
    }

    async function syncBatchTradedVolumesToDb(trades) {
        if (!Array.isArray(trades) || trades.length === 0) return;
        // Headless daemon is the single source of truth for DB raw ticks & DOM 30 snapshots.
        // Keeping browser DB writes disabled prevents duplicate volume and mixed-contract rows.
        if (window.ENABLE_BROWSER_ORDER_FLOW_DB_WRITES !== true) {
            return;
        }
        isTradedVolumeSyncing = true;

        try {
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';
            const payload = {
                trade_date: "{{ $workingDate }}",
                symbol: state.symbol || 'NIFTY',
                instrument: state.depthData?.symbol || state.activeContract?.trading_symbol || (state.symbol ? `${state.symbol} FUT` : 'NIFTY FUT'),
                source: state.feedMode === 'sim' ? 'SIMULATOR' : 'BROWSER_FAILOVER',
                trades: trades.slice(0, 100)
            };

            const resp = await fetch('{{ route('api.order-flow.save-traded-volume') }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json'
                },
                body: JSON.stringify(payload)
            });

            if (!resp.ok) {
                console.warn('Backend responded with error saving traded volume batch:', resp.status);
            }
        } catch (e) {
            console.warn('Error syncing traded volume prints to DB:', e);
        } finally {
            isTradedVolumeSyncing = false;
        }
    }

    // Flush any pending prints before page unload
    window.addEventListener('beforeunload', () => {
        if (window.ENABLE_BROWSER_ORDER_FLOW_DB_WRITES !== true) {
            return;
        }
        if (pendingTradedVolumeSync.length > 0) {
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';
            const payload = JSON.stringify({
                trade_date: "{{ $workingDate }}",
                symbol: state.symbol || 'NIFTY',
                instrument: state.depthData?.symbol || state.activeContract?.trading_symbol || (state.symbol ? `${state.symbol} FUT` : 'NIFTY FUT'),
                source: state.feedMode === 'sim' ? 'SIMULATOR' : 'BROWSER_FAILOVER',
                trades: pendingTradedVolumeSync
            });
            try {
                navigator.sendBeacon('{{ route('api.order-flow.save-traded-volume') }}', new Blob([payload], { type: 'application/json' }));
            } catch (e) {}
        }
    });

    function renderTopTradedVolumeUI() {
        const skipTime = state.topTradedVolume.skipTime || '09:30';
        const askList = getFilteredTopTraded(state.topTradedVolume.allAsk, skipTime);
        const bidList = getFilteredTopTraded(state.topTradedVolume.allBid, skipTime);

        const maxAsk = askList.length > 0 ? askList[0].qty : 0;
        const maxBid = bidList.length > 0 ? bidList[0].qty : 0;
        const sessionMax = Math.max(maxAsk, maxBid, 1);

        // Peak badges in summary strip
        const peakAskEl = document.getElementById('top-traded-peak-ask');
        const peakBidEl = document.getElementById('top-traded-peak-bid');
        const biasPillEl = document.getElementById('top-traded-bias-pill');

        if (peakAskEl) {
            if (askList.length > 0) {
                peakAskEl.innerHTML = `${askList[0].qty.toLocaleString()} <span class="text-slate-400 font-sans text-[8.5px]">@ ₹${askList[0].price.toFixed(2)} (${askList[0].time})</span>`;
            } else {
                peakAskEl.textContent = '--';
            }
        }
        if (peakBidEl) {
            if (bidList.length > 0) {
                peakBidEl.innerHTML = `${bidList[0].qty.toLocaleString()} <span class="text-slate-400 font-sans text-[8.5px]">@ ₹${bidList[0].price.toFixed(2)} (${bidList[0].time})</span>`;
            } else {
                peakBidEl.textContent = '--';
            }
        }

        if (biasPillEl) {
            const totalAsk = askList.reduce((sum, x) => sum + x.qty, 0);
            const totalBid = bidList.reduce((sum, x) => sum + x.qty, 0);
            if (totalAsk > totalBid * 1.25) {
                biasPillEl.className = 'px-1.5 py-0.2 rounded font-black text-[9px] bg-emerald-500/20 text-emerald-300 border border-emerald-500/40';
                biasPillEl.textContent = '🟢 BUYERS DOMINANT';
            } else if (totalBid > totalAsk * 1.25) {
                biasPillEl.className = 'px-1.5 py-0.2 rounded font-black text-[9px] bg-rose-500/20 text-rose-300 border border-rose-500/40';
                biasPillEl.textContent = '🔴 SELLERS DOMINANT';
            } else {
                biasPillEl.className = 'px-1.5 py-0.2 rounded font-black text-[9px] bg-slate-900 text-slate-400 border border-slate-800';
                biasPillEl.textContent = '⚖️ BALANCED TAPE';
            }
        }

        // Render Ask list
        const askContainer = document.getElementById('list-top-traded-ask');
        if (askContainer) {
            if (askList.length === 0) {
                askContainer.innerHTML = `<div class="text-slate-500 text-[10px] py-3 text-center italic">No Ask prints after ${skipTime}...</div>`;
            } else {
                askContainer.innerHTML = askList.map((item, idx) => {
                    const pct = Math.min(100, Math.max(12, Math.round((item.qty / sessionMax) * 100)));
                    return `
                        <div class="flex items-center justify-between text-[10px] px-2 py-1 rounded bg-slate-900/80 border border-slate-800/60 hover:bg-slate-800/80 transition relative overflow-hidden group">
                            <div class="absolute inset-y-0 left-0 bg-emerald-500/15 pointer-events-none transition-all duration-300" style="width: ${pct}%;"></div>
                            <div class="flex items-center gap-1.5 z-10 shrink-0">
                                <span class="text-[9px] font-bold ${idx < 3 ? 'text-amber-400' : 'text-slate-400'} w-4">#${idx + 1}</span>
                                <span class="text-slate-300 font-mono text-[9.5px]">${item.time}</span>
                            </div>
                            <div class="flex items-center gap-2 z-10 shrink-0">
                                <span class="text-slate-400 font-mono text-[9.5px]">₹${item.price.toFixed(2)}</span>
                                <span class="font-black text-emerald-300 font-mono text-[10.5px] text-right min-w-[55px]">${item.qty.toLocaleString()}</span>
                            </div>
                        </div>
                    `;
                }).join('');
            }
        }

        // Render Bid list
        const bidContainer = document.getElementById('list-top-traded-bid');
        if (bidContainer) {
            if (bidList.length === 0) {
                bidContainer.innerHTML = `<div class="text-slate-500 text-[10px] py-3 text-center italic">No Bid prints after ${skipTime}...</div>`;
            } else {
                bidContainer.innerHTML = bidList.map((item, idx) => {
                    const pct = Math.min(100, Math.max(12, Math.round((item.qty / sessionMax) * 100)));
                    return `
                        <div class="flex items-center justify-between text-[10px] px-2 py-1 rounded bg-slate-900/80 border border-slate-800/60 hover:bg-slate-800/80 transition relative overflow-hidden group">
                            <div class="absolute inset-y-0 left-0 bg-rose-500/15 pointer-events-none transition-all duration-300" style="width: ${pct}%;"></div>
                            <div class="flex items-center gap-1.5 z-10 shrink-0">
                                <span class="text-[9px] font-bold ${idx < 3 ? 'text-amber-400' : 'text-slate-400'} w-4">#${idx + 1}</span>
                                <span class="text-slate-300 font-mono text-[9.5px]">${item.time}</span>
                            </div>
                            <div class="flex items-center gap-2 z-10 shrink-0">
                                <span class="text-slate-400 font-mono text-[9.5px]">₹${item.price.toFixed(2)}</span>
                                <span class="font-black text-rose-300 font-mono text-[10.5px] text-right min-w-[55px]">${item.qty.toLocaleString()}</span>
                            </div>
                        </div>
                    `;
                }).join('');
            }
        }

        // Also update Today's Top 5 Accumulated Volume Clusters
        if (typeof renderTodayClustersUI === 'function') {
            renderTodayClustersUI();
        }
    }

    function switchTopTradedView(view) {
        state.topTradedVolume.activeView = view;
        try {
            localStorage.setItem('order_flow_top_traded_view', view);
        } catch (e) {}
        applyTopTradedViewUI();
    }
    window.switchTopTradedView = switchTopTradedView;

    function applyTopTradedViewUI() {
        const view = state.topTradedVolume.activeView || 'both';
        const btnBoth = document.getElementById('btn-top-traded-both');
        const btnAsk = document.getElementById('btn-top-traded-ask');
        const btnBid = document.getElementById('btn-top-traded-bid');
        const colAsk = document.getElementById('col-top-traded-ask');
        const colBid = document.getElementById('col-top-traded-bid');
        const grid = document.getElementById('top-traded-grid');

        if (btnBoth) btnBoth.className = view === 'both' ? 'px-2 py-0.5 rounded bg-indigo-600 text-white transition cursor-pointer' : 'px-2 py-0.5 rounded text-slate-400 hover:text-white transition cursor-pointer';
        if (btnAsk) btnAsk.className = view === 'ask' ? 'px-2 py-0.5 rounded bg-emerald-600 text-white transition cursor-pointer' : 'px-2 py-0.5 rounded text-emerald-400 hover:text-white transition cursor-pointer';
        if (btnBid) btnBid.className = view === 'bid' ? 'px-2 py-0.5 rounded bg-rose-600 text-white transition cursor-pointer' : 'px-2 py-0.5 rounded text-rose-400 hover:text-white transition cursor-pointer';

        if (view === 'both') {
            if (colAsk) colAsk.classList.remove('hidden', 'sm:col-span-2');
            if (colBid) colBid.classList.remove('hidden', 'sm:col-span-2');
            if (grid) grid.className = 'grid grid-cols-1 sm:grid-cols-2 gap-2 text-xs font-mono';
        } else if (view === 'ask') {
            if (colAsk) {
                colAsk.classList.remove('hidden');
                colAsk.classList.add('sm:col-span-2');
            }
            if (colBid) colBid.classList.add('hidden');
            if (grid) grid.className = 'grid grid-cols-1 gap-2 text-xs font-mono';
        } else if (view === 'bid') {
            if (colAsk) colAsk.classList.add('hidden');
            if (colBid) {
                colBid.classList.remove('hidden');
                colBid.classList.add('sm:col-span-2');
            }
            if (grid) grid.className = 'grid grid-cols-1 gap-2 text-xs font-mono';
        }
    }
    window.applyTopTradedViewUI = applyTopTradedViewUI;

    function toggleTopTradedCard() {
        state.topTradedVolume.isCollapsed = !state.topTradedVolume.isCollapsed;
        try {
            localStorage.setItem('order_flow_top_traded_collapsed', state.topTradedVolume.isCollapsed ? 'true' : 'false');
        } catch (e) {}
        applyTopTradedCollapseUI();
    }
    window.toggleTopTradedCard = toggleTopTradedCard;

    function applyTopTradedCollapseUI() {
        const coll = document.getElementById('top-traded-collapsible');
        const icon = document.getElementById('top-traded-toggle-icon');
        if (!coll) return;
        if (state.topTradedVolume.isCollapsed) {
            coll.classList.add('hidden');
            if (icon) icon.textContent = '▼';
        } else {
            coll.classList.remove('hidden');
            if (icon) icon.textContent = '▲';
        }
    }
    window.applyTopTradedCollapseUI = applyTopTradedCollapseUI;

    // ── 1.6. TODAY'S TOP 5 ACCUMULATED VOLUME CLUSTERS (GROUPED BY PRICE LEVEL) ──
    function computeAccumulatedClusters(rawList, skipTime = null) {
        if (!Array.isArray(rawList)) return [];
        const spotRef = state.depthData.ltp || {{ (float) ($spotPrice ?? 0) }};
        let filtered = rawList.filter(item => {
            if (!item || item.qty < 500 || item.qty > 35000) return false;
            if (spotRef > 1000 && Math.abs(item.price - spotRef) > 600) return false;
            return true;
        });
        if (skipTime && skipTime !== 'none' && skipTime !== '09:15') {
            const cutoff = skipTime.length === 5 ? (skipTime + ':59') : skipTime;
            filtered = filtered.filter(item => item.time > cutoff);
        }

        const map = new Map();
        filtered.forEach(item => {
            const p = parseFloat(item.price);
            if (isNaN(p) || p <= 0) return;
            const key = p.toFixed(2);
            const q = parseInt(item.qty) || 0;
            if (!map.has(key)) {
                map.set(key, {
                    price: p,
                    priceKey: key,
                    totalQty: 0,
                    printsCount: 0,
                    maxSingleQty: 0,
                    firstTime: item.time,
                    lastTime: item.time,
                    side: item.side || 'ASK'
                });
            }
            const row = map.get(key);
            row.totalQty += q;
            row.printsCount += 1;
            if (q > row.maxSingleQty) {
                row.maxSingleQty = q;
            }
            if (item.time > row.lastTime) {
                row.lastTime = item.time;
            }
        });

        const arr = Array.from(map.values());
        arr.sort((a, b) => b.totalQty - a.totalQty);
        return arr.slice(0, 5);
    }

    function initTodayClusters() {
        applyTodayClustersCollapseUI();
        applyTodayClustersViewUI();
        const initialLtp = state.depthData.ltp || {{ (float) ($spotPrice ?? 0) }};
        renderTodayClustersUI(initialLtp);
    }
    window.initTodayClusters = initTodayClusters;

    function toggleTodayClustersCard() {
        state.todayClusters.isCollapsed = !state.todayClusters.isCollapsed;
        try {
            localStorage.setItem('order_flow_today_clusters_collapsed', state.todayClusters.isCollapsed ? 'true' : 'false');
        } catch(e) {}
        applyTodayClustersCollapseUI();
    }
    window.toggleTodayClustersCard = toggleTodayClustersCard;

    function applyTodayClustersCollapseUI() {
        const body = document.getElementById('today-clusters-collapsible');
        const icon = document.getElementById('today-clusters-toggle-icon');
        if (!body) return;
        if (state.todayClusters.isCollapsed) {
            body.classList.add('hidden');
            if (icon) icon.textContent = '▼';
        } else {
            body.classList.remove('hidden');
            if (icon) icon.textContent = '▲';
        }
    }

    function switchTodayClustersView(view) {
        state.todayClusters.activeView = view;
        try {
            localStorage.setItem('order_flow_today_clusters_view', view);
        } catch(e) {}
        applyTodayClustersViewUI();
    }
    window.switchTodayClustersView = switchTodayClustersView;

    function applyTodayClustersViewUI() {
        const view = state.todayClusters.activeView || 'both';
        const btnBoth = document.getElementById('btn-cluster-view-both');
        const btnAsk = document.getElementById('btn-cluster-view-ask');
        const btnBid = document.getElementById('btn-cluster-view-bid');
        const colAsk = document.getElementById('today-clusters-col-ask');
        const colBid = document.getElementById('today-clusters-col-bid');
        const grid = document.getElementById('today-clusters-grid');

        if (!colAsk || !colBid || !grid) return;

        if (view === 'ask') {
            colAsk.classList.remove('hidden');
            colAsk.classList.add('sm:col-span-2');
            colBid.classList.add('hidden');
            colBid.classList.remove('sm:col-span-2');
            grid.className = 'grid grid-cols-1 gap-2 text-xs font-mono';
        } else if (view === 'bid') {
            colAsk.classList.add('hidden');
            colAsk.classList.remove('sm:col-span-2');
            colBid.classList.remove('hidden');
            colBid.classList.add('sm:col-span-2');
            grid.className = 'grid grid-cols-1 gap-2 text-xs font-mono';
        } else {
            colAsk.classList.remove('hidden', 'sm:col-span-2');
            colBid.classList.remove('hidden', 'sm:col-span-2');
            grid.className = 'grid grid-cols-1 sm:grid-cols-2 gap-2 text-xs font-mono';
        }

        const activeClass = 'px-2 py-0.5 rounded bg-indigo-600 text-white transition cursor-pointer';
        const inactiveAskClass = 'px-2 py-0.5 rounded text-emerald-400 hover:text-white transition cursor-pointer';
        const inactiveBidClass = 'px-2 py-0.5 rounded text-rose-400 hover:text-white transition cursor-pointer';
        const inactiveBothClass = 'px-2 py-0.5 rounded text-slate-400 hover:text-white transition cursor-pointer';

        if (btnBoth) btnBoth.className = view === 'both' ? activeClass : inactiveBothClass;
        if (btnAsk) btnAsk.className = view === 'ask' ? 'px-2 py-0.5 rounded bg-emerald-600 text-white transition cursor-pointer' : inactiveAskClass;
        if (btnBid) btnBid.className = view === 'bid' ? 'px-2 py-0.5 rounded bg-rose-600 text-white transition cursor-pointer' : inactiveBidClass;
    }

    function safeNum(val) {
        if (val === null || val === undefined || val === '') return null;
        const n = parseFloat(val);
        return isNaN(n) ? null : n;
    }

    function safePrice(val, decimals = 1, fallback = '--') {
        const n = safeNum(val);
        return n !== null ? n.toFixed(decimals) : fallback;
    }

    function renderTodayClustersUI(forcedLtp = null) {
        const ltp = forcedLtp !== null ? forcedLtp : (state.depthData.ltp || 0);
        const ltpEl = document.getElementById('today-clusters-ltp-display');
        if (ltpEl) {
            ltpEl.textContent = ltp > 0 ? `₹${ltp.toFixed(2)}` : '₹--';
        }

        const skipTime = state.topTradedVolume.skipTime || '09:30';
        const askClusters = computeAccumulatedClusters(state.topTradedVolume.allAsk, skipTime);
        const bidClusters = computeAccumulatedClusters(state.topTradedVolume.allBid, skipTime);

        state.todayClusters.topAsk = askClusters;
        state.todayClusters.topBid = bidClusters;

        const allClusterQtys = [...askClusters.map(x => x.totalQty), ...bidClusters.map(x => x.totalQty)];
        const maxClusterQty = Math.max(...allClusterQtys, 1);

        let nearestCluster = null;
        let minAbsDiff = Infinity;
        let askAboveCount = 0;
        let bidAboveCount = 0;

        // 1. Render Top 5 Ask (Demand Clusters)
        const askContainer = document.getElementById('today-clusters-list-ask');
        if (askContainer) {
            if (askClusters.length === 0) {
                askContainer.innerHTML = `<div class="text-slate-500 text-[10px] py-2 text-center italic">No Ask volume accumulation recorded</div>`;
            } else {
                askContainer.innerHTML = askClusters.map((item, idx) => {
                    const diff = ltp > 0 ? (ltp - item.price) : 0;
                    const absDiff = Math.abs(diff);

                    if (absDiff < minAbsDiff && ltp > 0) {
                        minAbsDiff = absDiff;
                        nearestCluster = { side: 'Ask', rank: idx + 1, price: item.price, diff: diff, totalQty: item.totalQty };
                    }
                    if (diff > 0) askAboveCount++;

                    const fillPct = Math.min(100, Math.max(12, Math.round((item.totalQty / maxClusterQty) * 100)));

                    let diffBadgeHtml = '';
                    if (ltp <= 0) {
                        diffBadgeHtml = `<span class="px-1.5 py-0.2 rounded font-mono font-bold text-[8.5px] bg-slate-800 text-slate-400">Waiting LTP</span>`;
                    } else if (absDiff <= 3.5) {
                        diffBadgeHtml = `<span class="px-1.5 py-0.2 rounded font-mono font-black text-[8.5px] bg-amber-500/25 text-amber-300 border border-amber-400/60 animate-pulse" title="Testing Level Right Now (±${absDiff.toFixed(1)} pts)">🎯 AT LEVEL (${diff >= 0 ? '+' : ''}${diff.toFixed(1)})</span>`;
                    } else if (diff > 0) {
                        diffBadgeHtml = `<span class="px-1.5 py-0.2 rounded font-mono font-black text-[8.5px] bg-emerald-500/20 text-emerald-300 border border-emerald-500/40" title="Holding Above Demand (+${diff.toFixed(2)} pts)">+${diff.toFixed(1)} pts</span>`;
                    } else {
                        diffBadgeHtml = `<span class="px-1.5 py-0.2 rounded font-mono font-black text-[8.5px] bg-rose-500/20 text-rose-300 border border-rose-500/40" title="Below Demand (${diff.toFixed(2)} pts)">${diff.toFixed(1)} pts</span>`;
                    }

                    return `
                        <div class="p-1.5 rounded-lg bg-slate-900/95 border border-slate-800/90 hover:bg-slate-800/80 transition relative overflow-hidden group space-y-1">
                            <div class="absolute inset-y-0 left-0 bg-emerald-500/12 pointer-events-none transition-all duration-300" style="width: ${fillPct}%;"></div>
                            
                            {{-- Line 1: Rank, Price, and Distance Badge --}}
                            <div class="flex items-center justify-between gap-1 z-10 relative">
                                <div class="flex items-center gap-1.5 shrink-0 min-w-0">
                                    <span class="text-[9px] font-black px-1.5 py-0.2 rounded ${idx === 0 ? 'bg-amber-500/25 text-amber-300 border border-amber-500/40 shadow-xs' : idx === 1 ? 'bg-slate-800 text-slate-200 border border-slate-700' : 'bg-slate-950 text-slate-400 border border-slate-800'} font-mono shrink-0">#${idx + 1}</span>
                                    <span class="text-[12px] font-black text-white font-mono tracking-tight shrink-0">₹${item.price.toFixed(2)}</span>
                                </div>
                                <div class="shrink-0 text-right">
                                    ${diffBadgeHtml}
                                </div>
                            </div>

                            {{-- Line 2: Volume Quantity, Prints Count, and Time --}}
                            <div class="flex items-center justify-between text-[9px] text-slate-400 font-mono z-10 relative pt-0.5 border-t border-slate-800/40">
                                <div class="flex items-center gap-1.5">
                                    <span class="font-bold text-emerald-300 text-[9.5px]">📊 ${item.totalQty.toLocaleString()} Qty</span>
                                    <span class="px-1 py-0.2 rounded text-[7.5px] bg-slate-950/80 text-slate-400 border border-slate-800 font-sans" title="${item.printsCount} trade prints accumulated · Peak: ${item.maxSingleQty.toLocaleString()} Qty">${item.printsCount}p</span>
                                </div>
                                <div class="flex items-center gap-1 text-[8.5px] text-slate-400 shrink-0" title="Latest trade print at ${item.lastTime}">
                                    <span>⏱️</span>
                                    <span>${item.lastTime}</span>
                                </div>
                            </div>
                        </div>
                    `;
                }).join('');
            }
        }

        // 2. Render Top 5 Bid (Supply Clusters)
        const bidContainer = document.getElementById('today-clusters-list-bid');
        if (bidContainer) {
            if (bidClusters.length === 0) {
                bidContainer.innerHTML = `<div class="text-slate-500 text-[10px] py-2 text-center italic">No Bid volume accumulation recorded</div>`;
            } else {
                bidContainer.innerHTML = bidClusters.map((item, idx) => {
                    const diff = ltp > 0 ? (ltp - item.price) : 0;
                    const absDiff = Math.abs(diff);

                    if (absDiff < minAbsDiff && ltp > 0) {
                        minAbsDiff = absDiff;
                        nearestCluster = { side: 'Bid', rank: idx + 1, price: item.price, diff: diff, totalQty: item.totalQty };
                    }
                    if (diff > 0) bidAboveCount++;

                    const fillPct = Math.min(100, Math.max(12, Math.round((item.totalQty / maxClusterQty) * 100)));

                    let diffBadgeHtml = '';
                    if (ltp <= 0) {
                        diffBadgeHtml = `<span class="px-1.5 py-0.2 rounded font-mono font-bold text-[8.5px] bg-slate-800 text-slate-400">Waiting LTP</span>`;
                    } else if (absDiff <= 3.5) {
                        diffBadgeHtml = `<span class="px-1.5 py-0.2 rounded font-mono font-black text-[8.5px] bg-amber-500/25 text-amber-300 border border-amber-400/60 animate-pulse" title="Testing Level Right Now (±${absDiff.toFixed(1)} pts)">🎯 AT LEVEL (${diff >= 0 ? '+' : ''}${diff.toFixed(1)})</span>`;
                    } else if (diff > 0) {
                        diffBadgeHtml = `<span class="px-1.5 py-0.2 rounded font-mono font-black text-[8.5px] bg-emerald-500/20 text-emerald-300 border border-emerald-500/40" title="Reclaimed Supply (+${diff.toFixed(2)} pts)">+${diff.toFixed(1)} pts</span>`;
                    } else {
                        diffBadgeHtml = `<span class="px-1.5 py-0.2 rounded font-mono font-black text-[8.5px] bg-rose-500/20 text-rose-300 border border-rose-500/40" title="Below Supply (${diff.toFixed(2)} pts)">${diff.toFixed(1)} pts</span>`;
                    }

                    return `
                        <div class="p-1.5 rounded-lg bg-slate-900/95 border border-slate-800/90 hover:bg-slate-800/80 transition relative overflow-hidden group space-y-1">
                            <div class="absolute inset-y-0 left-0 bg-rose-500/12 pointer-events-none transition-all duration-300" style="width: ${fillPct}%;"></div>
                            
                            {{-- Line 1: Rank, Price, and Distance Badge --}}
                            <div class="flex items-center justify-between gap-1 z-10 relative">
                                <div class="flex items-center gap-1.5 shrink-0 min-w-0">
                                    <span class="text-[9px] font-black px-1.5 py-0.2 rounded ${idx === 0 ? 'bg-amber-500/25 text-amber-300 border border-amber-500/40 shadow-xs' : idx === 1 ? 'bg-slate-800 text-slate-200 border border-slate-700' : 'bg-slate-950 text-slate-400 border border-slate-800'} font-mono shrink-0">#${idx + 1}</span>
                                    <span class="text-[12px] font-black text-white font-mono tracking-tight shrink-0">₹${item.price.toFixed(2)}</span>
                                </div>
                                <div class="shrink-0 text-right">
                                    ${diffBadgeHtml}
                                </div>
                            </div>

                            {{-- Line 2: Volume Quantity, Prints Count, and Time --}}
                            <div class="flex items-center justify-between text-[9px] text-slate-400 font-mono z-10 relative pt-0.5 border-t border-slate-800/40">
                                <div class="flex items-center gap-1.5">
                                    <span class="font-bold text-rose-300 text-[9.5px]">📊 ${item.totalQty.toLocaleString()} Qty</span>
                                    <span class="px-1 py-0.2 rounded text-[7.5px] bg-slate-950/80 text-slate-400 border border-slate-800 font-sans" title="${item.printsCount} trade prints accumulated · Peak: ${item.maxSingleQty.toLocaleString()} Qty">${item.printsCount}p</span>
                                </div>
                                <div class="flex items-center gap-1 text-[8.5px] text-slate-400 shrink-0" title="Latest trade print at ${item.lastTime}">
                                    <span>⏱️</span>
                                    <span>${item.lastTime}</span>
                                </div>
                            </div>
                        </div>
                    `;
                }).join('');
            }
        }

        // 3. Nearest Cluster in Summary Bar
        const nearestEl = document.getElementById('today-clusters-nearest-text');
        if (nearestEl) {
            if (nearestCluster && safeNum(nearestCluster.price) !== null && safeNum(nearestCluster.diff) !== null) {
                const numP = safeNum(nearestCluster.price);
                const numD = safeNum(nearestCluster.diff);
                const sign = numD >= 0 ? '+' : '';
                nearestEl.innerHTML = `<span class="${nearestCluster.side === 'Ask' ? 'text-emerald-300' : 'text-rose-300'}">#${nearestCluster.rank} ${nearestCluster.side}</span> <span class="text-slate-400 font-sans text-[8px]">(₹${numP.toFixed(0)})</span> <span class="${numD >= 0 ? 'text-emerald-400' : 'text-rose-400'}">${sign}${numD.toFixed(1)} pts</span>`;
            } else {
                nearestEl.textContent = '--';
            }
        }

        // 4. Bias Pill in Summary Bar
        const biasEl = document.getElementById('today-clusters-bias-badge');
        if (biasEl) {
            const totalAskVol = askClusters.reduce((sum, x) => sum + x.totalQty, 0);
            const totalBidVol = bidClusters.reduce((sum, x) => sum + x.totalQty, 0);
            if (totalAskVol > totalBidVol * 1.25) {
                biasEl.className = 'px-1.5 py-0.2 rounded font-black text-[8px] bg-emerald-500/20 text-emerald-300 border border-emerald-500/40 shrink-0';
                biasEl.textContent = '🟢 BUY ACCUMULATION';
            } else if (totalBidVol > totalAskVol * 1.25) {
                biasEl.className = 'px-1.5 py-0.2 rounded font-black text-[8px] bg-rose-500/20 text-rose-300 border border-rose-500/40 shrink-0';
                biasEl.textContent = '🔴 SELL ACCUMULATION';
            } else {
                biasEl.className = 'px-1.5 py-0.2 rounded font-black text-[8px] bg-slate-900 text-slate-400 border border-slate-800 shrink-0';
                biasEl.textContent = '⚖️ BALANCED ACCUMULATION';
            }
        }

        // 5. Update Flow Intelligence & Predictive Radar (Options A, B, C, S/R Matrix, Whales, FOMO & Trajectory)
        if (typeof updateFlowIntelligenceUI === 'function') {
            updateFlowIntelligenceUI(askClusters, bidClusters, ltp, nearestCluster);
        }
    }
    window.renderTodayClustersUI = renderTodayClustersUI;

    // ── 1.7. INSTITUTIONAL ORDER FLOW INTELLIGENCE & 15-30M PREDICTIVE ENGINE ──
    let flowAlarmSettings = {
        threshold: 80,         // Alarm trigger cutoff: 70 | 80 | 90 | 0 (0 = Mute)
        dominanceRatio: 2.5,   // Dominance filter: 2.0 | 2.5 | 3.5
        minWhaleQty: 8000,     // Single Whale Cutoff: 5000 | 8000 | 15000
        sound: 'radar'         // Sound profile: radar | crystal | laser | marimba
    };

    // Load persisted alarm settings
    try {
        const savedSettings = localStorage.getItem('order_flow_alarm_settings_v3');
        if (savedSettings) {
            flowAlarmSettings = Object.assign(flowAlarmSettings, JSON.parse(savedSettings));
        }
    } catch(e) {}

    let flowAlarmLoopInterval = null;
    let isFlowAlarmRinging = false;
    let lastFlowAlarmTimestamp = 0;
    const cachedJournalEvents = [];
    const recentTapeTradesBuffer = []; // For FOMO cascade detection

    function saveFlowAlarmSettings() {
        try {
            localStorage.setItem('order_flow_alarm_settings_v3', JSON.stringify(flowAlarmSettings));
        } catch(e) {}
        syncFlowCalibrationUI();
    }

    function toggleFlowCalibrationDrawer() {
        const drawer = document.getElementById('flow-calibration-drawer');
        if (!drawer) return;
        drawer.classList.toggle('hidden');
    }
    window.toggleFlowCalibrationDrawer = toggleFlowCalibrationDrawer;

    function setFlowAlarmThreshold(val) {
        flowAlarmSettings.threshold = parseInt(val);
        saveFlowAlarmSettings();
    }
    window.setFlowAlarmThreshold = setFlowAlarmThreshold;

    function setFlowDominanceThreshold(val) {
        flowAlarmSettings.dominanceRatio = parseFloat(val);
        saveFlowAlarmSettings();
    }
    window.setFlowDominanceThreshold = setFlowDominanceThreshold;

    function setFlowWhaleThreshold(val) {
        flowAlarmSettings.minWhaleQty = parseInt(val);
        saveFlowAlarmSettings();
    }
    window.setFlowWhaleThreshold = setFlowWhaleThreshold;

    function setFlowAlarmSound(val) {
        flowAlarmSettings.sound = val;
        saveFlowAlarmSettings();
    }
    window.setFlowAlarmSound = setFlowAlarmSound;

    function testFlowAlarmSound() {
        if (typeof playSynthesizedAlert === 'function') {
            playSynthesizedAlert(flowAlarmSettings.sound, 'BUY');
        }
    }
    window.testFlowAlarmSound = testFlowAlarmSound;

    function syncFlowCalibrationUI() {
        const activeBtnClass = 'px-2 py-0.5 rounded bg-emerald-600 text-white font-black transition cursor-pointer shadow-xs';
        const activeCyanClass = 'px-2 py-0.5 rounded bg-cyan-600 text-white font-black transition cursor-pointer shadow-xs';
        const activeAmberClass = 'px-2 py-0.5 rounded bg-amber-600 text-white font-black transition cursor-pointer shadow-xs';
        const inactiveBtnClass = 'px-2 py-0.5 rounded bg-slate-800 text-slate-300 hover:text-white font-bold transition cursor-pointer';

        // 1. Threshold
        [70, 80, 90, 0].forEach(t => {
            const btn = document.getElementById(`btn-thresh-${t}`);
            if (btn) btn.className = (flowAlarmSettings.threshold === t) ? activeBtnClass : inactiveBtnClass;
        });

        // 2. Dominance
        const b20 = document.getElementById('btn-dom-20');
        const b25 = document.getElementById('btn-dom-25');
        const b35 = document.getElementById('btn-dom-35');
        if (b20) b20.className = (flowAlarmSettings.dominanceRatio === 2.0) ? activeCyanClass : inactiveBtnClass;
        if (b25) b25.className = (flowAlarmSettings.dominanceRatio === 2.5) ? activeCyanClass : inactiveBtnClass;
        if (b35) b35.className = (flowAlarmSettings.dominanceRatio === 3.5) ? activeCyanClass : inactiveBtnClass;

        // 3. Whale Qty
        const w5k = document.getElementById('btn-whale-5k');
        const w8k = document.getElementById('btn-whale-8k');
        const w15k = document.getElementById('btn-whale-15k');
        if (w5k) w5k.className = (flowAlarmSettings.minWhaleQty === 5000) ? activeAmberClass : inactiveBtnClass;
        if (w8k) w8k.className = (flowAlarmSettings.minWhaleQty === 8000) ? activeAmberClass : inactiveBtnClass;
        if (w15k) w15k.className = (flowAlarmSettings.minWhaleQty === 15000) ? activeAmberClass : inactiveBtnClass;

        // 4. Sound select
        const soundSel = document.getElementById('flow-sound-profile-select');
        if (soundSel) soundSel.value = flowAlarmSettings.sound;

        // Label on header button
        const lbl = document.getElementById('flow-calib-btn-label');
        if (lbl) {
            lbl.textContent = flowAlarmSettings.threshold > 0 ? `Alarm: ${flowAlarmSettings.threshold}%` : 'Alarm: Muted';
        }
    }
    window.syncFlowCalibrationUI = syncFlowCalibrationUI;

    // ── AUDIO ALARM RINGING & POPUP MODAL LOGIC ──
    function startFlowAlarmRinging(side, profile = 'radar') {
        if (isFlowAlarmRinging) return;
        isFlowAlarmRinging = true;

        if (typeof playSynthesizedAlert === 'function') {
            playSynthesizedAlert(profile, side);
        }

        if (flowAlarmLoopInterval) clearInterval(flowAlarmLoopInterval);
        flowAlarmLoopInterval = setInterval(() => {
            if (typeof playSynthesizedAlert === 'function') {
                playSynthesizedAlert(profile, side);
            }
        }, 1600);
    }

    function stopFlowAlarmRinging() {
        isFlowAlarmRinging = false;
        if (flowAlarmLoopInterval) {
            clearInterval(flowAlarmLoopInterval);
            flowAlarmLoopInterval = null;
        }
        const modal = document.getElementById('flow-alarm-popup-modal');
        if (modal) modal.classList.add('hidden');
    }
    window.stopFlowAlarmRinging = stopFlowAlarmRinging;

    // ESC key listener to dismiss alarm modal
    window.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' || e.keyCode === 27) {
            stopFlowAlarmRinging();
            closeFlowInspectModal();
        }
    });

    // Toggle and State Inspect modals
    function toggleFlowJournalTable() {
        const container = document.getElementById('flow-journal-container');
        const btn = document.getElementById('btn-toggle-flow-journal');
        if (!container) return;
        const isHidden = container.classList.contains('hidden');
        if (isHidden) {
            container.classList.remove('hidden');
            if (btn) btn.textContent = 'Hide Journal ▲';
        } else {
            container.classList.add('hidden');
            if (btn) btn.textContent = 'Show Journal ▼';
        }
    }
    window.toggleFlowJournalTable = toggleFlowJournalTable;

    function openFlowInspectModal(idx) {
        const eventItem = cachedJournalEvents[idx];
        if (!eventItem) return;
        const modal = document.getElementById('flow-inspect-state-modal');
        const titleEl = document.getElementById('inspect-modal-title');
        const jsonEl = document.getElementById('inspect-modal-json');
        if (titleEl) titleEl.textContent = `${eventItem.type} at ${eventItem.time} (₹${eventItem.price})`;
        if (jsonEl) jsonEl.textContent = JSON.stringify(eventItem, null, 2);
        if (modal) modal.classList.remove('hidden');
    }
    window.openFlowInspectModal = openFlowInspectModal;

    function closeFlowInspectModal() {
        const modal = document.getElementById('flow-inspect-state-modal');
        if (modal) modal.classList.add('hidden');
    }
    window.closeFlowInspectModal = closeFlowInspectModal;

    function formatQtyAbbr(num) {
        if (!num || isNaN(num)) return '0';
        const abs = Math.abs(num);
        if (abs >= 1000000) return (num / 1000000).toFixed(2) + 'M';
        if (abs >= 1000) return (num / 1000).toFixed(1) + 'k';
        return num.toLocaleString();
    }

    // ── MAIN PREDICTIVE RADAR AND ORDER FLOW BRAIN UPDATE ──
    const flowEngineState = {
        lastBias: null,
        lastWhale: null,
        lastFomo: null,
        lastTriggerPrice: null,
        tradeStatus: 'FRESH' // 'FRESH' | 'IN_FLIGHT' | 'TARGET_HIT' | 'INVALIDATED'
    };

    function updateFlowIntelligenceUI(askClusters, bidClusters, ltp, nearestCluster) {
        const currentTimeStr = new Date().toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit', second: '2-digit' });

        // Update timestamp banner
        const tsEl = document.getElementById('flow-intel-timestamp');
        if (tsEl) tsEl.textContent = `⏱️ ${currentTimeStr}`;

        const totalAskVol = (askClusters || []).reduce((sum, x) => sum + (x.totalQty || 0), 0);
        const totalBidVol = (bidClusters || []).reduce((sum, x) => sum + (x.totalQty || 0), 0);
        const netVol = totalAskVol - totalBidVol;

        // 1. Dominance Calculation & Bias
        let ratioVal = 1.0;
        let isBullish = (totalAskVol >= totalBidVol);
        if (isBullish) {
            ratioVal = totalBidVol > 0 ? (totalAskVol / totalBidVol) : (totalAskVol > 0 ? 99.0 : 1.0);
        } else {
            ratioVal = totalAskVol > 0 ? (totalBidVol / totalAskVol) : (totalBidVol > 0 ? 99.0 : 1.0);
        }

        const isDirectional = ratioVal >= (flowAlarmSettings.dominanceRatio || 2.5);
        const currentBias = isDirectional ? (isBullish ? 'BUY' : 'SELL') : 'BALANCED';

        // 2. Institutional Master S/R Levels (Today & Yesterday Top #1 Clusters)
        const tdSup = (askClusters && askClusters.length > 0) ? askClusters[0] : null; // Today #1 Demand
        const tdRes = (bidClusters && bidClusters.length > 0) ? bidClusters[0] : null; // Today #1 Supply

        const ydSup = (state.pdAnchors && state.pdAnchors.topAsk && state.pdAnchors.topAsk.length > 0) ? state.pdAnchors.topAsk[0] : null;
        const ydRes = (state.pdAnchors && state.pdAnchors.topBid && state.pdAnchors.topBid.length > 0) ? state.pdAnchors.topBid[0] : null;

        const pTdSup = tdSup ? safeNum(tdSup.price) : null;
        const pTdRes = tdRes ? safeNum(tdRes.price) : null;
        const pYdSup = ydSup ? safeNum(ydSup.price) : null;
        const pYdRes = ydRes ? safeNum(ydRes.price) : null;
        const numLtp = safeNum(ltp);
        const hasLtp = numLtp !== null && numLtp > 0;

        // Update S/R Matrix DOM
        const mTdSup = document.getElementById('flow-matrix-td-sup');
        const mTdSupStat = document.getElementById('flow-matrix-td-sup-stat');
        if (mTdSup) {
            if (pTdSup !== null) {
                mTdSup.textContent = `₹${pTdSup.toFixed(1)} (${formatQtyAbbr(tdSup.totalQty || tdSup.qty)})`;
                if (hasLtp) {
                    const diff = numLtp - pTdSup;
                    if (mTdSupStat) {
                        mTdSupStat.textContent = diff >= 0 ? `Holding +${diff.toFixed(1)} pts` : `Breached ${diff.toFixed(1)} pts`;
                        mTdSupStat.className = diff >= 0 ? 'text-[8px] text-emerald-400 font-bold block truncate' : 'text-[8px] text-rose-400 font-bold block truncate';
                    }
                }
            } else {
                mTdSup.textContent = '₹--';
                if (mTdSupStat) mTdSupStat.textContent = 'Listening...';
            }
        }

        const mTdRes = document.getElementById('flow-matrix-td-res');
        const mTdResStat = document.getElementById('flow-matrix-td-res-stat');
        if (mTdRes) {
            if (pTdRes !== null) {
                mTdRes.textContent = `₹${pTdRes.toFixed(1)} (${formatQtyAbbr(tdRes.totalQty || tdRes.qty)})`;
                if (hasLtp) {
                    const diff = pTdRes - numLtp;
                    if (mTdResStat) {
                        mTdResStat.textContent = diff > 0 ? `Overhead -${diff.toFixed(1)} pts` : `Cleared +${Math.abs(diff).toFixed(1)} pts`;
                        mTdResStat.className = diff > 0 ? 'text-[8px] text-amber-300 font-bold block truncate' : 'text-[8px] text-emerald-400 font-bold block truncate';
                    }
                }
            } else {
                mTdRes.textContent = '₹--';
                if (mTdResStat) mTdResStat.textContent = 'Listening...';
            }
        }

        const mYdSup = document.getElementById('flow-matrix-yd-sup');
        const mYdSupStat = document.getElementById('flow-matrix-yd-sup-stat');
        if (mYdSup) {
            if (pYdSup !== null) {
                mYdSup.textContent = `₹${pYdSup.toFixed(1)} (${formatQtyAbbr(ydSup.totalQty || ydSup.qty)})`;
                if (hasLtp) {
                    const diff = numLtp - pYdSup;
                    if (mYdSupStat) {
                        mYdSupStat.textContent = diff >= 0 ? `Reclaimed +${diff.toFixed(1)} pts` : `Below -${Math.abs(diff).toFixed(1)} pts`;
                        mYdSupStat.className = diff >= 0 ? 'text-[8px] text-emerald-400 font-bold block truncate' : 'text-[8px] text-rose-400 font-bold block truncate';
                    }
                }
            } else {
                mYdSup.textContent = '₹--';
                if (mYdSupStat) mYdSupStat.textContent = 'No PD Anchor';
            }
        }

        const mYdRes = document.getElementById('flow-matrix-yd-res');
        const mYdResStat = document.getElementById('flow-matrix-yd-res-stat');
        if (mYdRes) {
            if (pYdRes !== null) {
                mYdRes.textContent = `₹${pYdRes.toFixed(1)} (${formatQtyAbbr(ydRes.totalQty || ydRes.qty)})`;
                if (hasLtp) {
                    const diff = numLtp - pYdRes;
                    if (mYdResStat) {
                        mYdResStat.textContent = diff >= 0 ? `Cleared +${diff.toFixed(1)} pts` : `Capping -${Math.abs(diff).toFixed(1)} pts`;
                        mYdResStat.className = diff >= 0 ? 'text-[8px] text-emerald-400 font-bold block truncate' : 'text-[8px] text-rose-400 font-bold block truncate';
                    }
                }
            } else {
                mYdRes.textContent = '₹--';
                if (mYdResStat) mYdResStat.textContent = 'No PD Anchor';
            }
        }

        // Regime Badge
        const regimeBadge = document.getElementById('flow-regime-badge');
        if (regimeBadge) {
            if (hasLtp) {
                if (pTdSup !== null && numLtp >= pTdSup && pYdRes !== null && numLtp >= pYdRes) {
                    regimeBadge.className = 'px-1.5 py-0.2 rounded text-[8.5px] font-black bg-emerald-500/15 text-emerald-300 border border-emerald-500/30';
                    regimeBadge.textContent = '🟢 EXPANSION: ABOVE TD SUP & YD RES';
                } else if (pTdRes !== null && numLtp <= pTdRes && pTdSup !== null && numLtp >= pTdSup) {
                    regimeBadge.className = 'px-1.5 py-0.2 rounded text-[8.5px] font-black bg-cyan-500/15 text-cyan-300 border border-cyan-500/30';
                    regimeBadge.textContent = '⚖️ CONSOLIDATION (INSIDE TD RANGE)';
                } else if (pTdSup !== null && numLtp < pTdSup) {
                    regimeBadge.className = 'px-1.5 py-0.2 rounded text-[8.5px] font-black bg-rose-500/15 text-rose-300 border border-rose-500/30';
                    regimeBadge.textContent = '🔴 VULNERABLE: BELOW TD SUP';
                } else {
                    regimeBadge.className = 'px-1.5 py-0.2 rounded text-[8.5px] font-black bg-slate-800 text-slate-300 border border-slate-700';
                    regimeBadge.textContent = '⚖️ ORDER BOOK BALANCED';
                }
            } else {
                regimeBadge.className = 'px-1.5 py-0.2 rounded text-[8.5px] font-black bg-slate-800 text-slate-400 border border-slate-700';
                regimeBadge.textContent = '⏳ WAITING FOR TICKS';
            }
        }

        // 3. WHALE ORDER TRACKER & DISPLACEMENT ("Taking the Ride" vs "Sunk in the Ship")
        const allRecentTrades = [...(state.topTradedVolume.allAsk || []), ...(state.topTradedVolume.allBid || [])];
        const minWhale = flowAlarmSettings.minWhaleQty || 8000;
        const latestWhale = allRecentTrades
            .filter(t => t && safeNum(t.price) !== null && parseInt(t.qty || 0) >= minWhale)
            .sort((a,b) => (b.time > a.time ? 1 : -1))[0] || null;

        const whaleTimeEl = document.getElementById('flow-whale-time');
        const whaleDetailsEl = document.getElementById('flow-whale-details');

        let whaleBonusScore = 0;
        let whaleStatusTag = '';

        if (latestWhale && safeNum(latestWhale.price) !== null && hasLtp) {
            const whaleP = safeNum(latestWhale.price);
            if (whaleTimeEl) whaleTimeEl.textContent = latestWhale.time || currentTimeStr;
            const diffFromWhale = numLtp - whaleP;
            const isWhaleBuy = (latestWhale.side === 'ASK' || latestWhale.side === 'BUY');

            if (isWhaleBuy) {
                if (diffFromWhale >= 2.5) {
                    whaleStatusTag = 'RIDE_BUY';
                    whaleBonusScore = +18;
                    if (whaleDetailsEl) whaleDetailsEl.innerHTML = `<span class="text-emerald-300 font-bold">🚀 TAKING THE RIDE:</span> ${formatQtyAbbr(latestWhale.qty)} Buy at ₹${whaleP.toFixed(1)} pushed price up to ₹${numLtp.toFixed(1)} (+${diffFromWhale.toFixed(1)} pts). Momentum expanding.`;
                } else if (diffFromWhale <= -1.5) {
                    whaleStatusTag = 'SUNK_BUY_TRAP';
                    whaleBonusScore = -15; // Bull Trap
                    if (whaleDetailsEl) whaleDetailsEl.innerHTML = `<span class="text-rose-400 font-bold">🪤 SUNK IN SHIP (BULL TRAP):</span> ${formatQtyAbbr(latestWhale.qty)} Buy at ₹${whaleP.toFixed(1)} absorbed; price slipped to ₹${numLtp.toFixed(1)}. Buyers trapped!`;
                } else {
                    if (whaleDetailsEl) whaleDetailsEl.innerHTML = `<span class="text-amber-300 font-bold">⏳ IN PROGRESS:</span> ${formatQtyAbbr(latestWhale.qty)} Buy at ₹${whaleP.toFixed(1)} currently testing at ₹${numLtp.toFixed(1)} (${diffFromWhale >= 0 ? '+' : ''}${diffFromWhale.toFixed(1)} pts).`;
                }
            } else { // Whale Sell
                if (diffFromWhale <= -2.5) {
                    whaleStatusTag = 'RIDE_SELL';
                    whaleBonusScore = +18;
                    if (whaleDetailsEl) whaleDetailsEl.innerHTML = `<span class="text-rose-400 font-bold">🌊 WATERFALL SELLING:</span> ${formatQtyAbbr(latestWhale.qty)} Sell at ₹${whaleP.toFixed(1)} collapsed price to ₹${numLtp.toFixed(1)} (${diffFromWhale.toFixed(1)} pts). Downside running.`;
                } else if (diffFromWhale >= 1.5) {
                    whaleStatusTag = 'SUNK_SELL_TRAP';
                    whaleBonusScore = +22; // Bear Trap = Massive upside fuel!
                    if (whaleDetailsEl) whaleDetailsEl.innerHTML = `<span class="text-emerald-400 font-bold">🛡️ SUNK IN SHIP (BEAR TRAP):</span> ${formatQtyAbbr(latestWhale.qty)} Sell at ₹${whaleP.toFixed(1)} absorbed by hidden bids! Nifty holding ₹${numLtp.toFixed(1)}. Short squeeze primed!`;
                } else {
                    if (whaleDetailsEl) whaleDetailsEl.innerHTML = `<span class="text-amber-300 font-bold">⏳ IN PROGRESS:</span> ${formatQtyAbbr(latestWhale.qty)} Sell at ₹${whaleP.toFixed(1)} testing at ₹${numLtp.toFixed(1)} (${diffFromWhale >= 0 ? '+' : ''}${diffFromWhale.toFixed(1)} pts).`;
                }
            }
        }

        // 4. HERD & FOMO RADAR (Multiple >=1.8k prints across 1-2 points)
        const fomoTimeEl = document.getElementById('flow-fomo-time');
        const fomoDetailsEl = document.getElementById('flow-fomo-details');
        let fomoBonusScore = 0;

        const recentClusteredTrades = allRecentTrades.filter(t => t && safeNum(t.price) !== null && (t.qty || 0) >= 1800).slice(0, 15);
        let fomoBuyClusterCount = 0;
        let fomoSellClusterCount = 0;
        if (hasLtp && recentClusteredTrades.length >= 3) {
            recentClusteredTrades.forEach(t => {
                const tp = safeNum(t.price);
                if (tp !== null && Math.abs(tp - numLtp) <= 2.8) {
                    if (t.side === 'ASK' || t.side === 'BUY') fomoBuyClusterCount++;
                    else fomoSellClusterCount++;
                }
            });
        }

        if (fomoTimeEl) fomoTimeEl.textContent = currentTimeStr;
        if (fomoBuyClusterCount >= 3) {
            if (currentBias === 'BUY') {
                fomoBonusScore = +15;
                if (fomoDetailsEl) fomoDetailsEl.innerHTML = `<span class="text-emerald-300 font-bold">🏃 FOMO BUY CASCADE:</span> ${fomoBuyClusterCount} rapid block buys hitting Ask within 2.5 pts. Trapped shorts covering stop-losses simultaneously!`;
            } else {
                if (fomoDetailsEl) fomoDetailsEl.innerHTML = `<span class="text-amber-400 font-bold">🪤 BLOW-OFF EXHAUSTION:</span> Rapid FOMO buying into supply ceiling. High risk of buyer trap.`;
            }
        } else if (fomoSellClusterCount >= 3) {
            if (currentBias === 'SELL') {
                fomoBonusScore = +15;
                if (fomoDetailsEl) fomoDetailsEl.innerHTML = `<span class="text-rose-400 font-bold">💥 PANIC CAPITULATION:</span> ${fomoSellClusterCount} rapid block sells slamming Bid. Retailers dumping at market.`;
            } else {
                fomoBonusScore = +12; // Bottom flush
                if (fomoDetailsEl) fomoDetailsEl.innerHTML = `<span class="text-cyan-300 font-bold">🛡️ BOTTOM FLUSH ABSORPTION:</span> Panic selling into institutional floor. Rebound setup active.`;
            }
        } else {
            if (fomoDetailsEl) fomoDetailsEl.innerHTML = `<span class="text-slate-400">Order execution pace orderly. No panic herd cascades detected in current 2-point zone.</span>`;
        }

        // 5. SESSION CLOCK PENALTY / BOOST
        let clockScoreMod = 0;
        const now = new Date();
        const currentHourMin = now.getHours() * 100 + now.getMinutes();
        const clockTagEl = document.getElementById('flow-tag-clock');
        if (currentHourMin >= 1145 && currentHourMin <= 1245) {
            clockScoreMod = -12; // Midday lunch chop penalty
            if (clockTagEl) {
                clockTagEl.textContent = '🕒 Lunch Chop (False Breakouts Common)';
                clockTagEl.className = 'px-2 py-0.5 rounded bg-amber-500/15 text-amber-300 border border-amber-500/30';
            }
        } else if (currentHourMin >= 1315 && currentHourMin <= 1515) {
            clockScoreMod = +8; // Afternoon European squeeze boost
            if (clockTagEl) {
                clockTagEl.textContent = '🕒 Afternoon Squeeze Window (High Conviction)';
                clockTagEl.className = 'px-2 py-0.5 rounded bg-emerald-500/15 text-emerald-300 border border-emerald-500/30';
            }
        } else {
            if (clockTagEl) {
                clockTagEl.textContent = '🕒 Institutional Trading Window Active';
                clockTagEl.className = 'px-2 py-0.5 rounded bg-slate-900 text-slate-300 border border-slate-800';
            }
        }

        // 6. TOTAL CONVICTION SCORE (0 to 100%)
        let baseScore = 40;
        if (ratioVal >= 3.5) baseScore += 28;
        else if (ratioVal >= 2.5) baseScore += 22;
        else if (ratioVal >= 1.8) baseScore += 14;
        else if (ratioVal >= 1.3) baseScore += 8;

        if (Math.abs(netVol) >= 1000000) baseScore += 18;
        else if (Math.abs(netVol) >= 500000) baseScore += 12;
        else if (Math.abs(netVol) >= 200000) baseScore += 8;

        let totalConvictionScore = Math.min(96, Math.max(35, Math.round(baseScore + whaleBonusScore + fomoBonusScore + clockScoreMod)));

        // Conviction Pill in Header
        const convPill = document.getElementById('flow-intel-conviction-pill');
        if (convPill) {
            if (currentBias === 'BUY' && totalConvictionScore >= 75) {
                convPill.className = 'px-2 py-0.5 rounded-full text-[9.5px] font-black bg-emerald-500/20 text-emerald-300 border border-emerald-500/40 animate-pulse';
                convPill.textContent = `🟢 ${totalConvictionScore}% BULLISH SQUEEZE`;
            } else if (currentBias === 'SELL' && totalConvictionScore >= 75) {
                convPill.className = 'px-2 py-0.5 rounded-full text-[9.5px] font-black bg-rose-500/20 text-rose-300 border border-rose-500/40 animate-pulse';
                convPill.textContent = `🔴 ${totalConvictionScore}% BEARISH EXPANSION`;
            } else {
                convPill.className = 'px-2 py-0.5 rounded-full text-[9.5px] font-black bg-slate-900 text-slate-400 border border-slate-800';
                convPill.textContent = `⚖️ ${totalConvictionScore}% EQUILIBRIUM CHOP`;
            }
        }

        // Tags for Net Aggressive & Dominance
        const netTag = document.getElementById('flow-net-aggressive-tag');
        if (netTag) {
            netTag.textContent = `${netVol >= 0 ? '+' : ''}${formatQtyAbbr(netVol)} Net`;
            netTag.className = `px-1.5 py-0.2 rounded font-mono ${netVol >= 0 ? 'bg-emerald-500/15 text-emerald-300 border border-emerald-500/30' : 'bg-rose-500/15 text-rose-300 border border-rose-500/30'}`;
        }
        const domTag = document.getElementById('flow-dominance-ratio-tag');
        if (domTag) {
            domTag.textContent = `${ratioVal.toFixed(2)}x ${currentBias}`;
            domTag.className = `px-1.5 py-0.2 rounded font-mono ${currentBias === 'BUY' ? 'bg-cyan-500/15 text-cyan-300 border border-cyan-500/30' : (currentBias === 'SELL' ? 'bg-rose-500/15 text-rose-300 border border-rose-500/30' : 'bg-slate-900 text-slate-400 border border-slate-800')}`;
        }

        // 7. TARGET TRAJECTORY PIPELINE & CONCRETE STOP LOSS
        let target1 = null;
        let target2 = null;
        let concreteSl = null;
        let slDesc = '';

        if (hasLtp) {
            if (currentBias === 'BUY') {
                target1 = (pTdRes !== null && pTdRes > numLtp) ? pTdRes : (numLtp + 25);
                target2 = (target1 + 22);
                concreteSl = (pTdSup !== null && pTdSup <= numLtp) ? (pTdSup - 5.5) : (numLtp - 14.0);
                slDesc = pTdSup !== null ? `Behind TD SUP (${formatQtyAbbr(tdSup.totalQty || tdSup.qty)})` : 'Trailing 14 pts';
            } else if (currentBias === 'SELL') {
                target1 = (pTdSup !== null && pTdSup < numLtp) ? pTdSup : (numLtp - 25);
                target2 = (target1 - 22);
                concreteSl = (pTdRes !== null && pTdRes >= numLtp) ? (pTdRes + 5.5) : (numLtp + 14.0);
                slDesc = pTdRes !== null ? `Behind TD RES (${formatQtyAbbr(tdRes.totalQty || tdRes.qty)})` : 'Trailing 14 pts';
            }
        }

        // Update Trajectory DOM
        const curEl = document.getElementById('flow-traj-current');
        const curSub = document.getElementById('flow-traj-current-sub');
        if (curEl) {
            curEl.textContent = safePrice(numLtp, 1, '₹--');
            if (curSub) curSub.textContent = hasLtp ? 'Live Spot' : 'Waiting for ticks';
        }

        const t1El = document.getElementById('flow-traj-t1');
        const t1Sub = document.getElementById('flow-traj-t1-sub');
        if (t1El) {
            if (safeNum(target1) !== null && hasLtp) {
                const pts = (target1 - numLtp).toFixed(1);
                t1El.textContent = `₹${target1.toFixed(1)} (${pts >= 0 ? '+' : ''}${pts})`;
                if (t1Sub) t1Sub.textContent = currentBias === 'BUY' ? 'TD RES Magnet' : 'TD SUP Floor';
            } else {
                t1El.textContent = '₹--';
                if (t1Sub) t1Sub.textContent = 'Target 1';
            }
        }

        const t2El = document.getElementById('flow-traj-t2');
        const t2Sub = document.getElementById('flow-traj-t2-sub');
        if (t2El) {
            if (safeNum(target2) !== null && hasLtp) {
                const pts = (target2 - numLtp).toFixed(1);
                t2El.textContent = `₹${target2.toFixed(1)} (${pts >= 0 ? '+' : ''}${pts})`;
                if (t2Sub) t2Sub.textContent = 'Air Pocket Peak';
            } else {
                t2El.textContent = '₹--';
                if (t2Sub) t2Sub.textContent = 'Target 2';
            }
        }

        // Concrete SL
        const slEl = document.getElementById('flow-concrete-sl');
        const slDescEl = document.getElementById('flow-concrete-sl-desc');
        if (slEl) {
            if (safeNum(concreteSl) !== null) {
                slEl.textContent = `₹${concreteSl.toFixed(1)}`;
                if (slDescEl) slDescEl.textContent = `(${slDesc})`;
            } else {
                slEl.textContent = '₹--';
                if (slDescEl) slDescEl.textContent = 'Calculating...';
            }
        }

        // 8. TRADE STATE GUARD (Fresh Trigger vs In Flight vs Target Hit vs Invalidated)
        const guardEl = document.getElementById('flow-trade-state-guard');
        if (guardEl && hasLtp && safeNum(concreteSl) !== null && safeNum(target1) !== null) {
            if ((currentBias === 'BUY' && numLtp < concreteSl) || (currentBias === 'SELL' && numLtp > concreteSl)) {
                flowEngineState.tradeStatus = 'INVALIDATED';
                guardEl.className = 'px-1.5 py-0.2 rounded text-[8.5px] font-black uppercase bg-rose-500/20 text-rose-300 border border-rose-500/40';
                guardEl.textContent = '🛑 INVALIDATED (EXIT)';
            } else if ((currentBias === 'BUY' && numLtp >= target1) || (currentBias === 'SELL' && numLtp <= target1)) {
                flowEngineState.tradeStatus = 'TARGET_HIT';
                guardEl.className = 'px-1.5 py-0.2 rounded text-[8.5px] font-black uppercase bg-emerald-500/20 text-emerald-300 border border-emerald-500/40';
                guardEl.textContent = '🎯 TARGET 1 HIT (TRAIL SL)';
            } else if (flowEngineState.lastTriggerPrice && Math.abs(numLtp - flowEngineState.lastTriggerPrice) >= 7.0) {
                flowEngineState.tradeStatus = 'IN_FLIGHT';
                guardEl.className = 'px-1.5 py-0.2 rounded text-[8.5px] font-black uppercase bg-amber-500/20 text-amber-300 border border-amber-500/40';
                guardEl.textContent = '⏳ IN FLIGHT (DO NOT CHASE)';
            } else {
                flowEngineState.tradeStatus = 'FRESH';
                guardEl.className = 'px-1.5 py-0.2 rounded text-[8.5px] font-black uppercase bg-emerald-500/20 text-emerald-300 border border-emerald-500/40';
                guardEl.textContent = '🟢 FRESH TRIGGER (ENTER NOW)';
            }
        }

        // 9. THE 3-TIMELINE STORY NARRATIVE
        const storyPast = document.getElementById('flow-story-past');
        const storyPresent = document.getElementById('flow-story-present');
        const storyFuture = document.getElementById('flow-story-future');

        if (storyPast && storyPresent && storyFuture) {
            const tdSupStr = pTdSup !== null ? pTdSup.toFixed(0) : '--';
            const tdResStr = pTdRes !== null ? pTdRes.toFixed(0) : '--';
            const t1Str = safePrice(target1, 0, '--');
            const t1DiffStr = (safeNum(target1) !== null && hasLtp) ? (target1 - numLtp).toFixed(0) : '--';

            if (currentBias === 'BUY') {
                storyPast.innerHTML = `<strong class="text-slate-300">⏳ Past (Last 30m):</strong> Big buyers absorbed <strong>${formatQtyAbbr(totalAskVol)}</strong> contracts at the ₹${tdSupStr} base floor. Sellers tried pushing down twice and failed.`;
                storyPresent.innerHTML = `<strong class="text-cyan-300">⚡ Present (Right Now):</strong> Dominance is <strong>${ratioVal.toFixed(2)}x</strong> favoring buyers. ${whaleStatusTag === 'SUNK_SELL_TRAP' ? 'Bear trap active — trapped sellers fuel upside thrust.' : 'Order book bids stacking beneath price.'}`;
                storyFuture.innerHTML = `<strong class="text-amber-300">🎯 Future (Next 15–30M):</strong> High probability (<strong>${totalConvictionScore}%</strong>) of an explosive squeeze toward the <strong>₹${t1Str}</strong> liquidity magnet (+${t1DiffStr} pts).`;
            } else if (currentBias === 'SELL') {
                storyPast.innerHTML = `<strong class="text-slate-300">⏳ Past (Last 30m):</strong> Institutional sellers dumped <strong>${formatQtyAbbr(totalBidVol)}</strong> contracts capping price below ₹${tdResStr}.`;
                storyPresent.innerHTML = `<strong class="text-rose-300">⚡ Present (Right Now):</strong> Seller dominance is <strong>${ratioVal.toFixed(2)}x</strong>. Bids are thinning out into a vacuum.`;
                storyFuture.innerHTML = `<strong class="text-amber-300">🎯 Future (Next 15–30M):</strong> High probability (<strong>${totalConvictionScore}%</strong>) of downside cascade targeting <strong>₹${t1Str}</strong> floor.`;
            } else {
                storyPast.innerHTML = `<strong class="text-slate-300">⏳ Past (Last 30m):</strong> Order flow has been balanced between ₹${tdSupStr} support and ₹${tdResStr} resistance.`;
                storyPresent.innerHTML = `<strong class="text-cyan-300">⚡ Present (Right Now):</strong> Neither side holds &ge;${(flowAlarmSettings.dominanceRatio || 2.5)}x dominance. Coiling in range.`;
                storyFuture.innerHTML = `<strong class="text-slate-400">🎯 Future (Next 15–30M):</strong> Wait for high-probability breakout above ₹${tdResStr} or below ₹${tdSupStr}.`;
            }
        }

        // 10. ACTIONABLE PLAYBOOK
        const pbSell = document.getElementById('flow-intel-playbook-sell');
        const pbBuy = document.getElementById('flow-intel-playbook-buy');
        if (pbSell && pbBuy) {
            const slStr = safePrice(concreteSl, 1, '--');
            const t1Str = safePrice(target1, 0, '--');
            const tdSupStr = pTdSup !== null ? pTdSup.toFixed(0) : '--';
            const tdResStr = pTdRes !== null ? pTdRes.toFixed(0) : '--';

            if (currentBias === 'BUY' && hasLtp) {
                const peStrike = Math.round((numLtp - 25) / 50) * 50;
                pbSell.innerHTML = `<strong>Sell NIFTY ${peStrike} PE</strong> on minor dip toward ₹${pTdSup !== null ? tdSupStr : (numLtp - 3).toFixed(0)}. Stop Loss: Spot <span class="font-mono text-rose-300 font-bold">₹${slStr}</span>. 80% Win-Rate edge favoring theta decay.`;
                const ceStrike = Math.round((numLtp + 25) / 50) * 50;
                pbBuy.innerHTML = `<strong>Buy NIFTY ${ceStrike} CE</strong> ONLY on 5M candle breakout above ₹${numLtp.toFixed(0)}. Scalp 15–25 pts toward ₹${t1Str}. Strict 5 pt Spot SL.`;
            } else if (currentBias === 'SELL' && hasLtp) {
                const ceStrike = Math.round((numLtp + 25) / 50) * 50;
                pbSell.innerHTML = `<strong>Sell NIFTY ${ceStrike} CE</strong> on minor bounce toward ₹${pTdRes !== null ? tdResStr : (numLtp + 3).toFixed(0)}. Stop Loss: Spot <span class="font-mono text-rose-300 font-bold">₹${slStr}</span>. Premium decay strongly favors CE sellers.`;
                const peStrike = Math.round((numLtp - 25) / 50) * 50;
                pbBuy.innerHTML = `<strong>Buy NIFTY ${peStrike} PE</strong> on breakdown below ₹${numLtp.toFixed(0)}. Target ₹${t1Str}. Strict 5 pt Spot SL.`;
            } else {
                pbSell.innerHTML = `<strong>Non-Directional Short Strangle / Iron Fly</strong> centered at ATM ₹${hasLtp ? (Math.round(numLtp/50)*50) : '--'} to collect range theta decay.`;
                pbBuy.innerHTML = `<strong>Stand aside from option buying</strong> in balanced chop to protect capital from rapid time erosion.`;
            }
        }

        // 11. CHECK ALARM TRIGGER (CONTINUOUS RINGING & POPUP IF SCORE >= THRESHOLD)
        const nowMs = Date.now();
        if (hasLtp && flowAlarmSettings.threshold > 0 && totalConvictionScore >= flowAlarmSettings.threshold && currentBias !== 'BALANCED') {
            // Deduplication: Only pop modal if last alert was > 60 seconds ago OR price moved > 10 pts
            if ((nowMs - lastFlowAlarmTimestamp > 60000) && (!isFlowAlarmRinging)) {
                lastFlowAlarmTimestamp = nowMs;
                flowEngineState.lastTriggerPrice = numLtp;

                // Update popup contents
                const popTitle = document.getElementById('flow-popup-title');
                const popScore = document.getElementById('flow-popup-score-badge');
                const popTime = document.getElementById('flow-popup-time-badge');
                const popCore = document.getElementById('flow-popup-core-msg');
                const popTgt = document.getElementById('flow-popup-target');
                const popSl = document.getElementById('flow-popup-sl');
                const popStrat = document.getElementById('flow-popup-strategy');

                if (popTitle) popTitle.textContent = currentBias === 'BUY' ? `${totalConvictionScore}% BULLISH SQUEEZE DETECTED` : `${totalConvictionScore}% BEARISH CASCADE DETECTED`;
                if (popScore) {
                    popScore.textContent = currentBias === 'BUY' ? `🟢 ${totalConvictionScore}% BULLISH CONVICTION` : `🔴 ${totalConvictionScore}% BEARISH CONVICTION`;
                    popScore.className = `px-3 py-1 rounded-full text-xs font-black shadow-md ${currentBias === 'BUY' ? 'bg-emerald-500 text-slate-950' : 'bg-rose-500 text-white'}`;
                }
                if (popTime) popTime.textContent = currentTimeStr;
                if (popCore) {
                    popCore.textContent = `${ratioVal.toFixed(2)}x ${currentBias} Dominance | Net Vol: ${netVol >= 0 ? '+' : ''}${formatQtyAbbr(netVol)} | Trajectory Target: ₹${safePrice(target1, 0)}`;
                }
                if (popTgt) popTgt.textContent = safeNum(target1) !== null ? `₹${target1.toFixed(1)} (+${(target1 - numLtp).toFixed(1)} pts)` : '₹--';
                if (popSl) popSl.textContent = safeNum(concreteSl) !== null ? `₹${concreteSl.toFixed(1)}` : '₹--';
                if (popStrat) {
                    const recStrike = Math.round(numLtp / 50) * 50;
                    const slDisplay = safePrice(concreteSl, 1);
                    popStrat.innerHTML = currentBias === 'BUY'
                        ? `<strong class="text-indigo-300">80% Edge:</strong> Sell NIFTY ${recStrike - 50} PE. Or <strong class="text-fuchsia-300">Momentum:</strong> Buy ${recStrike + 50} CE. Spot SL ₹${slDisplay}.`
                        : `<strong class="text-indigo-300">80% Edge:</strong> Sell NIFTY ${recStrike + 50} CE. Or <strong class="text-fuchsia-300">Momentum:</strong> Buy ${recStrike - 50} PE. Spot SL ₹${slDisplay}.`;
                }

                // Show modal & start persistent ringing audio loop!
                const modal = document.getElementById('flow-alarm-popup-modal');
                if (modal) modal.classList.remove('hidden');
                startFlowAlarmRinging(currentBias, flowAlarmSettings.sound);

                // Add to Event Journal
                const eventRecord = {
                    time: currentTimeStr,
                    type: currentBias === 'BUY' ? 'BULLISH SQUEEZE' : 'BEARISH BREAKDOWN',
                    price: numLtp,
                    qty: Math.abs(netVol),
                    score: totalConvictionScore,
                    ratio: ratioVal.toFixed(2),
                    target: target1,
                    sl: concreteSl,
                    whale: latestWhale,
                    fomo: fomoBuyClusterCount >= 3 ? 'FOMO_BUY' : (fomoSellClusterCount >= 3 ? 'PANIC_SELL' : 'NORMAL')
                };
                cachedJournalEvents.unshift(eventRecord);
                if (cachedJournalEvents.length > 50) cachedJournalEvents.pop();
                renderFlowJournalTable();

                // Persist to MySQL database table order_flow_alert_logs
                try {
                    fetch('/api/order-flow/log-alert', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
                        },
                        body: JSON.stringify({
                            mode: state.feedMode || 'live',
                            symbol: 'NIFTY',
                            price: numLtp,
                            side: currentBias,
                            alert_type: currentBias === 'BUY' ? 'PREDICTIVE_SQUEEZE' : 'PREDICTIVE_BREAKDOWN',
                            title: `${totalConvictionScore}% ${currentBias} Conviction: Target ₹${safePrice(target1, 0)}`,
                            details: `Buyer Dominance: ${ratioVal.toFixed(2)}x, Net Vol: ${netVol}, SL: ${safePrice(concreteSl, 1)}`,
                            guidance: currentBias === 'BUY' ? `Sell NIFTY PE on dip toward ₹${pTdSup !== null ? pTdSup.toFixed(0) : '--'}` : `Sell NIFTY CE on bounce`,
                            confluence_score: totalConvictionScore,
                            meta: eventRecord
                        })
                    }).catch(e => console.warn('Alert DB persist silently skipped:', e));
                } catch(e) {}
            }
        }

        // 12. UPDATE CLUSTERS INTEL STRIP (BELOW TOP 5 TABLE)
        const stripRatioTag = document.getElementById('clusters-intel-ratio-tag');
        const stripSummaryText = document.getElementById('clusters-intel-summary-text');
        if (stripRatioTag) {
            stripRatioTag.className = `px-1.5 py-0.2 rounded text-[9px] font-bold ${currentBias === 'BUY' ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/40' : (currentBias === 'SELL' ? 'bg-rose-500/20 text-rose-300 border border-rose-500/40' : 'bg-slate-800 text-slate-300')}`;
            stripRatioTag.textContent = `${ratioVal.toFixed(2)}x ${currentBias} (${totalConvictionScore}%)`;
        }
        if (stripSummaryText) {
            stripSummaryText.innerHTML = `Institutions controlling order book with <strong class="${currentBias === 'BUY' ? 'text-emerald-300' : 'text-rose-300'}">${netVol >= 0 ? '+' : ''}${formatQtyAbbr(netVol)}</strong> net contracts. 15–30M trajectory targeting <span class="font-mono text-amber-300 font-bold">₹${safePrice(target1, 0)}</span> with Spot SL at <span class="font-mono text-rose-300 font-bold">₹${safePrice(concreteSl, 1)}</span>.`;
        }
    }
    window.updateFlowIntelligenceUI = updateFlowIntelligenceUI;

    function renderFlowJournalTable() {
        const tbody = document.getElementById('flow-journal-tbody');
        const countEl = document.getElementById('flow-journal-count');
        if (countEl) countEl.textContent = `${cachedJournalEvents.length} Events`;
        if (!tbody) return;

        if (cachedJournalEvents.length === 0) {
            tbody.innerHTML = `<tr><td colspan="6" class="py-3 text-center text-slate-500 italic font-sans text-[9px]">Listening for institutional whale strikes, FOMO cascades &amp; prediction triggers...</td></tr>`;
            return;
        }

        tbody.innerHTML = cachedJournalEvents.map((evt, idx) => {
            const isBuy = evt.type.includes('BUY') || evt.type.includes('SQUEEZE');
            const scoreClass = evt.score >= 80 ? 'text-emerald-300 font-black' : 'text-cyan-300 font-bold';
            return `
                <tr class="hover:bg-slate-900/80 transition group">
                    <td class="py-1 px-1.5 text-slate-400">${evt.time}</td>
                    <td class="py-1 px-1.5 ${isBuy ? 'text-emerald-400 font-bold' : 'text-rose-400 font-bold'}">${evt.type}</td>
                    <td class="py-1 px-1.5 text-slate-200">₹${safePrice(evt.price, 1)} <span class="text-slate-500">(${formatQtyAbbr(evt.qty)})</span></td>
                    <td class="py-1 px-1.5 ${scoreClass}">${evt.score}%</td>
                    <td class="py-1 px-1.5 text-slate-300">${isBuy ? 'SELL PE / BUY CE' : 'SELL CE / BUY PE'}</td>
                    <td class="py-1 px-1.5 text-right">
                        <button type="button" onclick="openFlowInspectModal(${idx})" class="px-1.5 py-0.2 rounded bg-indigo-600/30 text-indigo-300 hover:bg-indigo-600 hover:text-white transition font-mono text-[8.5px] cursor-pointer">
                            Inspect 🔍
                        </button>
                    </td>
                </tr>
            `;
        }).join('');
    }
    window.renderFlowJournalTable = renderFlowJournalTable;

    // ── 2B. PREVIOUS DAY INSTITUTIONAL ANCHORS (TOP 5 ASK & BID VS LIVE STREAM PRICE) ──
    function initPdAnchors() {
        applyPdAnchorsCollapseUI();
        applyPdAnchorsViewUI();
        const initialLtp = state.depthData.ltp || {{ (float) ($spotPrice ?? 0) }};
        renderPdAnchorsUI(initialLtp);
    }
    window.initPdAnchors = initPdAnchors;

    function togglePdAnchorsCard() {
        state.pdAnchors.isCollapsed = !state.pdAnchors.isCollapsed;
        try {
            localStorage.setItem('order_flow_pd_anchors_collapsed', state.pdAnchors.isCollapsed ? 'true' : 'false');
        } catch(e) {}
        applyPdAnchorsCollapseUI();
    }
    window.togglePdAnchorsCard = togglePdAnchorsCard;

    function applyPdAnchorsCollapseUI() {
        const body = document.getElementById('pd-anchors-body');
        const icon = document.getElementById('pd-anchors-toggle-icon');
        if (!body) return;
        if (state.pdAnchors.isCollapsed) {
            body.classList.add('hidden');
            if (icon) icon.textContent = '▼';
        } else {
            body.classList.remove('hidden');
            if (icon) icon.textContent = '▲';
        }
    }

    function switchPdAnchorsView(view) {
        state.pdAnchors.activeView = view;
        applyPdAnchorsViewUI();
    }
    window.switchPdAnchorsView = switchPdAnchorsView;

    function applyPdAnchorsViewUI() {
        const view = state.pdAnchors.activeView || 'both';
        const colAsk = document.getElementById('pd-col-ask');
        const colBid = document.getElementById('pd-col-bid');
        const btnBoth = document.getElementById('btn-pd-view-both');
        const btnAsk = document.getElementById('btn-pd-view-ask');
        const btnBid = document.getElementById('btn-pd-view-bid');

        if (colAsk && colBid) {
            if (view === 'ask') {
                colAsk.classList.remove('hidden');
                colBid.classList.add('hidden');
            } else if (view === 'bid') {
                colAsk.classList.add('hidden');
                colBid.classList.remove('hidden');
            } else {
                colAsk.classList.remove('hidden');
                colBid.classList.remove('hidden');
            }
        }

        const activeClass = 'px-1.5 py-0.5 rounded bg-indigo-600 text-white transition cursor-pointer';
        const inactiveAskClass = 'px-1.5 py-0.5 rounded text-emerald-400 hover:text-white transition cursor-pointer';
        const inactiveBidClass = 'px-1.5 py-0.5 rounded text-rose-400 hover:text-white transition cursor-pointer';
        const inactiveBothClass = 'px-1.5 py-0.5 rounded text-slate-400 hover:text-white transition cursor-pointer';

        if (btnBoth) btnBoth.className = view === 'both' ? activeClass : inactiveBothClass;
        if (btnAsk) btnAsk.className = view === 'ask' ? activeClass : inactiveAskClass;
        if (btnBid) btnBid.className = view === 'bid' ? activeClass : inactiveBidClass;
    }

    function renderPdAnchorsUI(forcedLtp = null) {
        const ltp = forcedLtp !== null ? forcedLtp : (state.depthData.ltp || 0);
        const ltpEl = document.getElementById('pd-live-ltp-display');
        if (ltpEl) {
            ltpEl.textContent = ltp > 0 ? `₹${ltp.toFixed(2)}` : '₹--';
        }

        const askList = state.pdAnchors.topAsk || [];
        const bidList = state.pdAnchors.topBid || [];

        const allQtys = [...askList.map(x => x.qty), ...bidList.map(x => x.qty)];
        const maxSessionQty = Math.max(...allQtys, 1);

        let nearestItem = null;
        let minAbsDiff = Infinity;
        let askAboveCount = 0;
        let bidAboveCount = 0;

        // 1. Render Top 5 Ask (Demand Anchors)
        const askContainer = document.getElementById('pd-list-ask');
        if (askContainer) {
            if (askList.length === 0) {
                askContainer.innerHTML = `<div class="text-slate-500 text-[9.5px] py-2 text-center italic">No Prev Day Ask volume recorded</div>`;
            } else {
                askContainer.innerHTML = askList.map((item, idx) => {
                    const price = parseFloat(item.price);
                    const qty = parseInt(item.qty);
                    const diff = ltp > 0 ? (ltp - price) : 0;
                    const absDiff = Math.abs(diff);

                    if (absDiff < minAbsDiff && ltp > 0) {
                        minAbsDiff = absDiff;
                        nearestItem = { side: 'Ask', rank: idx + 1, price: price, diff: diff };
                    }
                    if (diff > 0) askAboveCount++;

                    const fillPct = Math.min(100, Math.max(15, Math.round((qty / maxSessionQty) * 100)));

                    let diffBadgeHtml = '';
                    if (ltp <= 0) {
                        diffBadgeHtml = `<span class="px-1.5 py-0.2 rounded font-mono font-bold text-[8.5px] bg-slate-800 text-slate-400">Waiting LTP</span>`;
                    } else if (absDiff <= 3.5) {
                        diffBadgeHtml = `<span class="px-1.5 py-0.2 rounded font-mono font-black text-[8.5px] bg-amber-500/25 text-amber-300 border border-amber-400/60 animate-pulse" title="Testing Level Right Now (±${absDiff.toFixed(1)} pts)">🎯 AT LEVEL (${diff >= 0 ? '+' : ''}${diff.toFixed(1)})</span>`;
                    } else if (diff > 0) {
                        diffBadgeHtml = `<span class="px-1.5 py-0.2 rounded font-mono font-black text-[8.5px] bg-emerald-500/20 text-emerald-300 border border-emerald-500/40" title="Holding Above Demand (+${diff.toFixed(2)} pts)">+${diff.toFixed(1)} pts</span>`;
                    } else {
                        diffBadgeHtml = `<span class="px-1.5 py-0.2 rounded font-mono font-black text-[8.5px] bg-rose-500/20 text-rose-300 border border-rose-500/40" title="Below Demand (${diff.toFixed(2)} pts)">${diff.toFixed(1)} pts</span>`;
                    }

                    return `
                        <div class="p-1.5 rounded-lg bg-slate-900/95 border border-slate-800/90 hover:bg-slate-800/80 transition relative overflow-hidden group space-y-1">
                            <div class="absolute inset-y-0 left-0 bg-emerald-500/12 pointer-events-none transition-all duration-300" style="width: ${fillPct}%;"></div>
                            
                            {{-- Line 1: Rank, Price, and Distance Badge --}}
                            <div class="flex items-center justify-between gap-1 z-10 relative">
                                <div class="flex items-center gap-1.5 shrink-0 min-w-0">
                                    <span class="text-[9px] font-black px-1.5 py-0.2 rounded ${idx === 0 ? 'bg-amber-500/25 text-amber-300 border border-amber-500/40 shadow-xs' : idx === 1 ? 'bg-slate-800 text-slate-200 border border-slate-700' : 'bg-slate-950 text-slate-400 border border-slate-800'} font-mono shrink-0">#${idx + 1}</span>
                                    <span class="text-[12px] font-black text-white font-mono tracking-tight shrink-0">₹${price.toFixed(2)}</span>
                                </div>
                                <div class="shrink-0 text-right">
                                    ${diffBadgeHtml}
                                </div>
                            </div>

                            {{-- Line 2: Prev Day Volume Quantity and Execution Time --}}
                            <div class="flex items-center justify-between text-[9px] text-slate-400 font-mono z-10 relative pt-0.5 border-t border-slate-800/40">
                                <div class="flex items-center gap-1.5">
                                    <span class="font-bold text-emerald-300 text-[9.5px]">📊 ${qty.toLocaleString()} Qty</span>
                                </div>
                                <div class="flex items-center gap-1 text-[8.5px] text-slate-400 shrink-0" title="Prev day trade execution at ${item.time}">
                                    <span>⏱️</span>
                                    <span>${item.time}</span>
                                </div>
                            </div>
                        </div>
                    `;
                }).join('');
            }
        }

        // 2. Render Top 5 Bid (Supply Anchors)
        const bidContainer = document.getElementById('pd-list-bid');
        if (bidContainer) {
            if (bidList.length === 0) {
                bidContainer.innerHTML = `<div class="text-slate-500 text-[9.5px] py-2 text-center italic">No Prev Day Bid volume recorded</div>`;
            } else {
                bidContainer.innerHTML = bidList.map((item, idx) => {
                    const price = parseFloat(item.price);
                    const qty = parseInt(item.qty);
                    const diff = ltp > 0 ? (ltp - price) : 0;
                    const absDiff = Math.abs(diff);

                    if (absDiff < minAbsDiff && ltp > 0) {
                        minAbsDiff = absDiff;
                        nearestItem = { side: 'Bid', rank: idx + 1, price: price, diff: diff };
                    }
                    if (diff > 0) bidAboveCount++;

                    const fillPct = Math.min(100, Math.max(15, Math.round((qty / maxSessionQty) * 100)));

                    let diffBadgeHtml = '';
                    if (ltp <= 0) {
                        diffBadgeHtml = `<span class="px-1.5 py-0.2 rounded font-mono font-bold text-[8.5px] bg-slate-800 text-slate-400">Waiting LTP</span>`;
                    } else if (absDiff <= 3.5) {
                        diffBadgeHtml = `<span class="px-1.5 py-0.2 rounded font-mono font-black text-[8.5px] bg-amber-500/25 text-amber-300 border border-amber-400/60 animate-pulse" title="Testing Level Right Now (±${absDiff.toFixed(1)} pts)">🎯 AT LEVEL (${diff >= 0 ? '+' : ''}${diff.toFixed(1)})</span>`;
                    } else if (diff > 0) {
                        diffBadgeHtml = `<span class="px-1.5 py-0.2 rounded font-mono font-black text-[8.5px] bg-emerald-500/20 text-emerald-300 border border-emerald-500/40" title="Reclaimed Supply (+${diff.toFixed(2)} pts)">+${diff.toFixed(1)} pts</span>`;
                    } else {
                        diffBadgeHtml = `<span class="px-1.5 py-0.2 rounded font-mono font-black text-[8.5px] bg-rose-500/20 text-rose-300 border border-rose-500/40" title="Below Supply (${diff.toFixed(2)} pts)">${diff.toFixed(1)} pts</span>`;
                    }

                    return `
                        <div class="p-1.5 rounded-lg bg-slate-900/95 border border-slate-800/90 hover:bg-slate-800/80 transition relative overflow-hidden group space-y-1">
                            <div class="absolute inset-y-0 left-0 bg-rose-500/12 pointer-events-none transition-all duration-300" style="width: ${fillPct}%;"></div>
                            
                            {{-- Line 1: Rank, Price, and Distance Badge --}}
                            <div class="flex items-center justify-between gap-1 z-10 relative">
                                <div class="flex items-center gap-1.5 shrink-0 min-w-0">
                                    <span class="text-[9px] font-black px-1.5 py-0.2 rounded ${idx === 0 ? 'bg-amber-500/25 text-amber-300 border border-amber-500/40 shadow-xs' : idx === 1 ? 'bg-slate-800 text-slate-200 border border-slate-700' : 'bg-slate-950 text-slate-400 border border-slate-800'} font-mono shrink-0">#${idx + 1}</span>
                                    <span class="text-[12px] font-black text-white font-mono tracking-tight shrink-0">₹${price.toFixed(2)}</span>
                                </div>
                                <div class="shrink-0 text-right">
                                    ${diffBadgeHtml}
                                </div>
                            </div>

                            {{-- Line 2: Prev Day Volume Quantity and Execution Time --}}
                            <div class="flex items-center justify-between text-[9px] text-slate-400 font-mono z-10 relative pt-0.5 border-t border-slate-800/40">
                                <div class="flex items-center gap-1.5">
                                    <span class="font-bold text-rose-300 text-[9.5px]">📊 ${qty.toLocaleString()} Qty</span>
                                </div>
                                <div class="flex items-center gap-1 text-[8.5px] text-slate-400 shrink-0" title="Prev day trade execution at ${item.time}">
                                    <span>⏱️</span>
                                    <span>${item.time}</span>
                                </div>
                            </div>
                        </div>
                    `;
                }).join('');
            }
        }

        // 3. Update Nearest Anchor in Header Summary
        const nearestEl = document.getElementById('pd-nearest-anchor-text');
        if (nearestEl) {
            if (nearestItem) {
                const sign = nearestItem.diff >= 0 ? '+' : '';
                nearestEl.innerHTML = `<span class="${nearestItem.side === 'Ask' ? 'text-emerald-300' : 'text-rose-300'}">#${nearestItem.rank} ${nearestItem.side}</span> <span class="text-slate-400 font-sans text-[8px]">(₹${nearestItem.price.toFixed(0)})</span> <span class="${nearestItem.diff >= 0 ? 'text-emerald-400' : 'text-rose-400'}">${sign}${nearestItem.diff.toFixed(1)} pts</span>`;
            } else {
                nearestEl.textContent = '--';
            }
        }

        // 4. Update Regime Status Badge
        const regimeEl = document.getElementById('pd-regime-status-badge');
        if (regimeEl && ltp > 0) {
            const totalAnchors = askList.length + bidList.length;
            const totalAbove = askAboveCount + bidAboveCount;
            if (totalAnchors > 0 && totalAbove === totalAnchors) {
                regimeEl.className = 'px-1.5 py-0.2 rounded font-black text-[8px] bg-emerald-500/20 text-emerald-300 border border-emerald-500/40 shrink-0';
                regimeEl.textContent = '🚀 ABOVE ALL ANCHORS';
            } else if (totalAnchors > 0 && totalAbove === 0) {
                regimeEl.className = 'px-1.5 py-0.2 rounded font-black text-[8px] bg-rose-500/20 text-rose-300 border border-rose-500/40 shrink-0';
                regimeEl.textContent = '📉 BELOW ALL ANCHORS';
            } else {
                regimeEl.className = 'px-1.5 py-0.2 rounded font-black text-[8px] bg-indigo-500/20 text-indigo-300 border border-indigo-500/40 shrink-0';
                regimeEl.textContent = `🎯 VALUE CORRIDOR (${totalAbove}/${totalAnchors} HELD)`;
            }
        }
    }
    window.renderPdAnchorsUI = renderPdAnchorsUI;

    // ── 3. MINI-TAB SWITCHER ──
    window.switchMiniTab = function(tabName) {
        document.querySelectorAll('.mini-tab-pane').forEach(el => el.classList.add('hidden'));
        const target = document.getElementById('pane-' + tabName);
        if (target) target.classList.remove('hidden');

        document.querySelectorAll('.mini-tab-btn').forEach(btn => {
            btn.classList.remove('bg-indigo-600', 'text-white');
            btn.classList.add('bg-slate-800', 'text-slate-300');
        });

        const activeBtn = document.getElementById('btn-' + tabName);
        if (activeBtn) {
            activeBtn.classList.remove('bg-slate-800', 'text-slate-300');
            activeBtn.classList.add('bg-indigo-600', 'text-white');
        }
    };

    // ── 4. INITIALIZE PROTOBUF ──
    async function initProtobuf() {
        try {
            state.protobufRoot = await protobuf.load('/MarketDataFeed_v3.proto');
            console.log('✅ MarketDataFeed_v3.proto loaded successfully for 30-depth stream.');
        } catch (e) {
            console.warn('⚠️ Could not load MarketDataFeed_v3.proto, running in simulator mode:', e);
            window.switchMode('sim');
        }
    }

    function isMarketHours() {
        const now = new Date();
        const istOffset = 5.5 * 60 * 60 * 1000;
        const istDate = new Date(now.getTime() + (now.getTimezoneOffset() * 60 * 1000) + istOffset);
        const day = istDate.getDay();
        const isWeekday = (day >= 1 && day <= 5);
        const hr = istDate.getHours();
        const min = istDate.getMinutes();
        const timeVal = hr * 60 + min;
        return isWeekday && (timeVal >= (9 * 60 + 15) && timeVal <= (15 * 60 + 30));
    }

    // ── 5. UPSTOX WEBSOCKET CONNECTION ──
    async function connectWebSocket() {
        const statusDot = document.getElementById('feed-status-dot');
        const statusText = document.getElementById('feed-status-text');

        if (state.isHistorical) {
            console.log('📜 Historical session loaded ({{ $workingDate }}). Skipping live WebSocket feed.');
            if (statusDot) statusDot.className = 'h-1.5 w-1.5 rounded-full bg-cyan-400';
            if (statusText) statusText.textContent = 'Historical Session ({{ $workingDate }})';
            return;
        }

        if (state.feedMode !== 'live') return;

        if (statusDot) statusDot.className = 'h-1.5 w-1.5 rounded-full bg-amber-400 animate-pulse';
        if (statusText) statusText.textContent = 'Authorizing...';

        try {
            const resp = await fetch('{{ route("api.order-flow.ws-url") }}');
            const json = await resp.json();

            const uri = json.authorizedRedirectUri || json.data?.data?.authorizedRedirectUri || json.data?.authorizedRedirectUri;

            if (!uri) {
                console.warn('Upstox WebSocket auth not available, falling back to Micro-Simulator:', json);
                if (statusDot) statusDot.className = 'h-1.5 w-1.5 rounded-full bg-rose-500';
                if (statusText) statusText.textContent = 'Token Expired';
                window.switchMode('sim');
                return;
            }

            state.wsUrl = uri;
            if (state.ws) {
                state.ws.close();
            }

            state.ws = new WebSocket(state.wsUrl);
            state.ws.binaryType = 'arraybuffer';

            state.ws.onopen = () => {
                console.log('🔌 Upstox WebSocket connected.');
                state.isReconnecting = true; // Clean baseline resync without ghost trade volume spikes
                if (statusDot) statusDot.className = 'h-1.5 w-1.5 rounded-full bg-emerald-400';
                const open = isMarketHours();
                if (statusText) statusText.textContent = open ? 'Live Feed Active' : 'Live Connected (Market Closed)';
                subscribeActiveTarget();
            };

            state.ws.onmessage = (event) => {
                decodeProtobufFeed(event.data);
            };

            state.ws.onclose = () => {
                state.isReconnecting = true;
                if (state.feedMode === 'live') {
                    if (statusDot) statusDot.className = 'h-1.5 w-1.5 rounded-full bg-rose-500';
                    if (statusText) statusText.textContent = 'Disconnected, retrying in 5s...';
                    setTimeout(connectWebSocket, 5000);
                }
            };

            state.ws.onerror = (err) => {
                state.isReconnecting = true;
                console.error('WebSocket error:', err);
                if (statusDot) statusDot.className = 'h-1.5 w-1.5 rounded-full bg-rose-500';
                if (statusText) statusText.textContent = 'Feed Error';
            };

        } catch (e) {
            console.error('Exception establishing Upstox feed:', e);
            window.switchMode('sim');
        }
    }

    // ── 6. SUBSCRIBE IN "full_d30" OR "full" (5D) MODE ──
    function updateDepthModeToggleUI(isAuto = false) {
        const btn30 = document.getElementById('btn-depth-30d');
        const btn5 = document.getElementById('btn-depth-5d');
        const titleEl = document.getElementById('dom-depth-title');
        const is30 = (state.depthMode === 'full_d30');

        if (btn30) {
            btn30.className = is30
                ? 'px-1.5 py-0.2 rounded bg-cyan-500/25 text-cyan-300 border border-cyan-500/50 transition'
                : 'px-1.5 py-0.2 rounded text-slate-400 hover:text-white transition';
        }
        if (btn5) {
            btn5.className = !is30
                ? 'px-1.5 py-0.2 rounded bg-amber-500/25 text-amber-300 border border-amber-500/50 transition'
                : 'px-1.5 py-0.2 rounded text-slate-400 hover:text-white transition';
        }
        if (titleEl) {
            titleEl.textContent = is30 ? '🌊 30-Level' : (isAuto ? '🌊 5-Level (Auto)' : '🌊 5-Level');
        }
    }

    window.setDepthStreamMode = function(mode, isAuto = false) {
        if (mode !== 'full_d30' && mode !== 'full') return;
        state.depthMode = mode;
        state._staleDepthTicks = 0;
        if (!isAuto) {
            state._autoSwitchedTo5D = false;
        }
        // Clear any stale depth levels from the previous mode
        state.depthData.bids = [];
        state.depthData.asks = [];
        updateDepthModeToggleUI(isAuto);

        if (state.ws && state.ws.readyState === WebSocket.OPEN && state.activeInstrumentKey) {
            const changeMsg = {
                guid: "mode_" + Date.now(),
                method: "change_mode",
                data: {
                    mode: state.depthMode,
                    instrumentKeys: [state.activeInstrumentKey]
                }
            };
            state.ws.send(new TextEncoder().encode(JSON.stringify(changeMsg)));
            console.log(`🔄 Switched depth stream for ${state.activeInstrumentKey} to ${state.depthMode}${isAuto ? ' (auto-fallback from stale full_d30)' : ''}`);
        }
    };

    function subscribeActiveTarget() {
        if (!state.ws || state.ws.readyState !== WebSocket.OPEN) return;
        if (!state.activeInstrumentKey) return;

        state._staleDepthTicks = 0;
        const subMsg = {
            guid: "d30_sub_" + Date.now(),
            method: "sub",
            data: {
                mode: state.depthMode,
                instrumentKeys: [state.activeInstrumentKey]
            }
        };
        state.ws.send(new TextEncoder().encode(JSON.stringify(subMsg)));

        if (state.indexKey && state.indexKey !== state.activeInstrumentKey) {
            const idxMsg = {
                guid: "idx_ltpc_" + Date.now(),
                method: "sub",
                data: {
                    mode: "ltpc",
                    instrumentKeys: [state.indexKey]
                }
            };
            state.ws.send(new TextEncoder().encode(JSON.stringify(idxMsg)));
        }
        console.log(`📡 Subscribed to depth stream for ${state.activeInstrumentKey} (mode: ${state.depthMode})`);
    }

    // ── 7. PROTOBUF DECODER ──
    function decodeProtobufFeed(buffer) {
        if (!state.protobufRoot) return;

        try {
            const arr = new Uint8Array(buffer);
            if (arr.length > 0 && arr[0] === 123) return;

            const FeedResponse = state.protobufRoot.lookupType("com.upstox.marketdatafeederv3udapi.rpc.proto.FeedResponse");
            const message = FeedResponse.decode(arr);
            const obj = FeedResponse.toObject(message, { enums: String, bytes: String });

            if (obj && obj.feeds) {
                if (obj.feeds[state.indexKey]) {
                    const idxFeed = obj.feeds[state.indexKey];
                    let idxLtp = idxFeed.fullFeed?.indexFF?.ltpc?.ltp ?? idxFeed.ltpc?.ltp;
                    if (idxLtp) {
                        updateSpotUI(parseFloat(idxLtp));
                    }
                }

                if (obj.feeds[state.activeInstrumentKey]) {
                    const targetFeed = obj.feeds[state.activeInstrumentKey];
                    const rawQuotes = targetFeed.fullFeed?.marketFF?.marketLevel?.bidAskQuote || [];
                    const ltpVal = parseFloat(targetFeed.fullFeed?.marketFF?.ltpc?.ltp ?? targetFeed.ltpc?.ltp ?? 0);
                    const topBidP = parseFloat(rawQuotes[0]?.bidP ?? 0);

                    // Auto-fallback to 5D ("full") if Upstox full_d30 sends a frozen book >50 pts away from LTP
                    if (state.depthMode === 'full_d30' && ltpVal > 0 && topBidP > 0) {
                        if (Math.abs(topBidP - ltpVal) > 50) {
                            state._staleDepthTicks++;
                            if (state._staleDepthTicks >= 3 && !state._autoSwitchedTo5D) {
                                state._autoSwitchedTo5D = true;
                                console.warn(`⚠️ Upstox full_d30 book (${topBidP}) is >50 pts from LTP (${ltpVal}). Auto-switching to 5D (full) mode.`);
                                window.setDepthStreamMode('full', true);
                            }
                        } else {
                            state._staleDepthTicks = 0;
                        }
                    }

                    parseMarketFeed(targetFeed);
                }
            }
        } catch (e) {
            console.error('Protobuf decode error:', e);
        }
    }

    // ── 8. PARSE 30-DEPTH ORDERS FROM FEED ──
    function parseMarketFeed(feed) {
        const mff = feed.fullFeed?.marketFF;
        if (!mff) return;

        const ltp = mff.ltpc?.ltp ? parseFloat(mff.ltpc.ltp) : state.depthData.ltp;
        const atp = mff.atp ? parseFloat(mff.atp) : state.depthData.atp;
        const vtt = mff.vtt ? parseInt(mff.vtt) : state.depthData.vtt;
        const tbq = mff.tbq ? parseFloat(mff.tbq) : state.depthData.tbq;
        const tsq = mff.tsq ? parseFloat(mff.tsq) : state.depthData.tsq;

        const quotes = mff.marketLevel?.bidAskQuote;
        let bids = state.depthData.bids || [];
        let asks = state.depthData.asks || [];

        if (Array.isArray(quotes) && quotes.length > 0) {
            const nextBids = [];
            const nextAsks = [];

            quotes.forEach(q => {
                if (q.bidP && q.bidP > 0) {
                    nextBids.push({ price: parseFloat(q.bidP), qty: parseInt(q.bidQ || 0), orders: 1 });
                }
                if (q.askP && q.askP > 0) {
                    nextAsks.push({ price: parseFloat(q.askP), qty: parseInt(q.askQ || 0), orders: 1 });
                }
            });

            if (nextBids.length > 0) {
                nextBids.sort((a, b) => b.price - a.price);
                if (state.depthMode === 'full_d30' && nextBids.length < 15 && bids.length > nextBids.length) {
                    const minNewBid = nextBids[nextBids.length - 1].price;
                    const bestAskPrice = nextAsks.length > 0
                        ? Math.min(...nextAsks.map(a => a.price))
                        : (asks[0]?.price || Infinity);
                    const deeperBids = bids.filter(b => b.price < minNewBid - 0.001 && b.price < bestAskPrice && (!ltp || Math.abs(b.price - ltp) <= 50));
                    bids = [...nextBids, ...deeperBids].slice(0, 30);
                } else {
                    bids = nextBids.slice(0, 30);
                }
            }
            if (nextAsks.length > 0) {
                nextAsks.sort((a, b) => a.price - b.price);
                if (state.depthMode === 'full_d30' && nextAsks.length < 15 && asks.length > nextAsks.length) {
                    const maxNewAsk = nextAsks[nextAsks.length - 1].price;
                    const bestBidPrice = bids[0]?.price || 0;
                    const deeperAsks = asks.filter(a => a.price > maxNewAsk + 0.001 && a.price > bestBidPrice && (!ltp || Math.abs(a.price - ltp) <= 50));
                    asks = [...nextAsks, ...deeperAsks].slice(0, 30);
                } else {
                    asks = nextAsks.slice(0, 30);
                }
            }
        }

        applyNewDepthState(bids, asks, ltp, atp, vtt, tbq, tsq);
    }

    // ── 9. MICROSTRUCTURE & CONSECUTIVE STACK CALCULATIONS ──
    function applyNewDepthState(bids, asks, ltp, atp, vtt, tbq, tsq) {
        state.depthData.bids = bids;
        state.depthData.asks = asks;
        state.depthData.ltp = ltp;
        state.depthData.atp = atp;
        state.depthData.vtt = vtt;
        state.depthData.tbq = tbq;
        state.depthData.tsq = tsq;

        const bestBid = bids.length > 0 ? bids[0].price : ltp - 0.05;
        const bestAsk = asks.length > 0 ? asks[0].price : ltp + 0.05;
        const bestBidQ = bids.length > 0 ? bids[0].qty : 100;
        const bestAskQ = asks.length > 0 ? asks[0].qty : 100;

        state.depthData.spread = Math.max(0.05, parseFloat((bestAsk - bestBid).toFixed(2)));
        state.depthData.midPrice = parseFloat(((bestBid + bestAsk) / 2).toFixed(2));

        const totalTopQ = bestBidQ + bestAskQ;
        if (totalTopQ > 0) {
            state.depthData.microPrice = parseFloat(((bestAsk * bestBidQ + bestBid * bestAskQ) / totalTopQ).toFixed(2));
        } else {
            state.depthData.microPrice = state.depthData.midPrice;
        }

        state.depthData.obi5  = calculateTierObi(bids, asks, 5);
        state.depthData.obi10 = calculateTierObi(bids, asks, 10);
        state.depthData.obi20 = calculateTierObi(bids, asks, 20);
        state.depthData.obi30 = calculateTierObi(bids, asks, 30);

        if (typeof window.__dom1mRecordTick === 'function') {
            window.__dom1mRecordTick(ltp);
        }
        if (window.phase1MicroEngine && typeof window.phase1MicroEngine.onDepthUpdate === 'function') {
            window.phase1MicroEngine.onDepthUpdate(bids, asks, ltp);
        }
        if (window.phase3HeatmapReplayEngine && typeof window.phase3HeatmapReplayEngine.pushLiveFrame === 'function') {
            window.phase3HeatmapReplayEngine.pushLiveFrame(bids, asks, ltp);
        }

        // Scan standard walls
        scanLiquidityWalls(bids, asks);

        // Continuous Stack Detection (User Setting: Continuous X Qty in Bid or Ask)
        const stacks = detectLiquidityStacks(bids, asks);
        state.depthData.bidStack = stacks.bidStack;
        state.depthData.askStack = stacks.askStack;

        // Single Level Heavy Block Detection (User Setting: Single Level Qty >= Threshold)
        let heavyBidBlock = null;
        let heavyAskBlock = null;
        const sThresh = parseInt(alertSettings.singleThreshold || 2500);

        for (let i = 0; i < Math.min(bids.length, 30); i++) {
            if (bids[i] && bids[i].qty >= sThresh) {
                if (!heavyBidBlock || bids[i].qty > heavyBidBlock.qty) {
                    heavyBidBlock = {
                        side: 'BID',
                        level: i + 1,
                        price: bids[i].price,
                        qty: bids[i].qty
                    };
                }
            }
        }

        for (let i = 0; i < Math.min(asks.length, 30); i++) {
            if (asks[i] && asks[i].qty >= sThresh) {
                if (!heavyAskBlock || asks[i].qty > heavyAskBlock.qty) {
                    heavyAskBlock = {
                        side: 'ASK',
                        level: i + 1,
                        price: asks[i].price,
                        qty: asks[i].qty
                    };
                }
            }
        }

        state.depthData.heavyBidBlock = heavyBidBlock;
        state.depthData.heavyAskBlock = heavyAskBlock;

        // ── 1. COMPUTE TICK DELTA VOLUME WITH DISCONNECT PROTECTION ──
        let deltaV = 0;
        const nowMs = Date.now();
        const timeSinceLastTick = state.lastTickMs > 0 ? (nowMs - state.lastTickMs) : 0;
        state.lastTickMs = nowMs;

        if (ltp > 0) {
            const pKey = ltp.toFixed(2);
            if (vtt > 0) {
                // Network disconnect guard: If reconnecting, first tick, or elapsed tick gap > 4.5s, establish clean baseline!
                if (state.isReconnecting || state.lastVtt === 0 || timeSinceLastTick > 4500) {
                    state.lastVtt = vtt;
                    state.isReconnecting = false;
                    deltaV = 0; // Discard accumulated outage volume from being misclassified as a single trade!
                } else if (vtt >= state.lastVtt) {
                    deltaV = vtt - state.lastVtt;
                }
                state.lastVtt = vtt;
            } else {
                deltaV = 0;
            }

            // Plausibility safety ceiling: NSE freeze limit is 1,800 qty; a single tick cannot exceed 35,000 qty
            if (deltaV > 35000) {
                console.warn(`⚠️ Filtered out disconnect volume outlier of ${deltaV.toLocaleString()} qty.`);
                deltaV = 0;
            }

            if (deltaV > 0) {
                state.volumeProfile[pKey] = (state.volumeProfile[pKey] || 0) + deltaV;
            }

            // Find price with highest cumulative executed volume
            let maxVol = 0;
            let maxPrice = 0;
            for (const [k, v] of Object.entries(state.volumeProfile)) {
                if (v > maxVol) {
                    maxVol = v;
                    maxPrice = parseFloat(k);
                }
            }

            if (maxPrice > 0) {
                state.depthData.vpoc = {
                    price: maxPrice,
                    volume: maxVol,
                    isSupport: ltp >= maxPrice,
                    ordersEstimate: Math.max(1, Math.round(maxVol / 125))
                };
            }
        }

        // ── 2. CUMULATIVE VOLUME DELTA (CVD) & DELTA DIVERGENCE RADAR ──
        updateCvdAndDivergence(deltaV, ltp, bestBid, bestAsk);

        // ── 3. ORDER BOOK SLOPE & DEPTH CURVATURE ASYMMETRY ──
        calculateBookSlope(bids, asks, ltp);

        // Render UI, DOM & Alert Banner
        renderDOM();
        updateMicrostructureUI();
        evaluateConfluenceRadar();
        renderAlertBanner(stacks.bidStack, stacks.askStack, heavyBidBlock, heavyAskBlock);

        // Check active trade signals against live price for Target / Stop Loss hits
        checkActiveSignalsOutcome(ltp);
    }

    function calculateTierObi(bids, asks, tier) {
        let sumB = 0;
        let sumA = 0;
        for (let i = 0; i < tier; i++) {
            if (bids[i]) sumB += bids[i].qty;
            if (asks[i]) sumA += asks[i].qty;
        }
        if (sumB + sumA === 0) return 0;
        return parseFloat((((sumB - sumA) / (sumB + sumA)) * 100).toFixed(1));
    }

    function scanLiquidityWalls(bids, asks) {
        const walls = [];
        let avgBidQ = bids.length > 0 ? (bids.reduce((acc, b) => acc + b.qty, 0) / bids.length) : 500;
        let avgAskQ = asks.length > 0 ? (asks.reduce((acc, a) => acc + a.qty, 0) / asks.length) : 500;
        const currentSeenKeys = new Set();
        const now = Date.now();

        bids.forEach((b, idx) => {
            if (b.qty >= avgBidQ * 2.2 && b.qty > 500) {
                const key = `BID_${b.price.toFixed(2)}`;
                currentSeenKeys.add(key);

                if (!state.wallPersistence[key]) {
                    state.wallPersistence[key] = {
                        firstSeen: now,
                        lastSeen: now,
                        ticks: 1,
                        initialQty: b.qty,
                        maxQty: b.qty,
                        status: 'DETECTING'
                    };
                } else {
                    const wp = state.wallPersistence[key];
                    wp.lastSeen = now;
                    wp.ticks++;
                    wp.maxQty = Math.max(wp.maxQty, b.qty);
                    wp.status = wp.ticks >= 3 ? 'GENUINE' : 'DETECTING';
                }

                walls.push({
                    side: 'BID',
                    price: b.price,
                    qty: b.qty,
                    level: idx + 1,
                    multiple: (b.qty / avgBidQ).toFixed(1),
                    status: state.wallPersistence[key]?.status || 'GENUINE',
                    ticks: state.wallPersistence[key]?.ticks || 1
                });
            }
        });

        asks.forEach((a, idx) => {
            if (a.qty >= avgAskQ * 2.2 && a.qty > 500) {
                const key = `ASK_${a.price.toFixed(2)}`;
                currentSeenKeys.add(key);

                if (!state.wallPersistence[key]) {
                    state.wallPersistence[key] = {
                        firstSeen: now,
                        lastSeen: now,
                        ticks: 1,
                        initialQty: a.qty,
                        maxQty: a.qty,
                        status: 'DETECTING'
                    };
                } else {
                    const wp = state.wallPersistence[key];
                    wp.lastSeen = now;
                    wp.ticks++;
                    wp.maxQty = Math.max(wp.maxQty, a.qty);
                    wp.status = wp.ticks >= 3 ? 'GENUINE' : 'DETECTING';
                }

                walls.push({
                    side: 'ASK',
                    price: a.price,
                    qty: a.qty,
                    level: idx + 1,
                    multiple: (a.qty / avgAskQ).toFixed(1),
                    status: state.wallPersistence[key]?.status || 'GENUINE',
                    ticks: state.wallPersistence[key]?.ticks || 1
                });
            }
        });

        // Scan for pulled/spoofed walls (large orders deleted without price reaching them)
        let pulledSpoofCount = 0;
        for (const [key, wp] of Object.entries(state.wallPersistence)) {
            if (!currentSeenKeys.has(key)) {
                if (wp.maxQty >= 1500 && (now - wp.lastSeen < 15000) && wp.ticks < 8) {
                    pulledSpoofCount++;
                }
                if (now - wp.lastSeen > 25000) {
                    delete state.wallPersistence[key];
                }
            }
        }

        state.depthData.liquidityWalls = walls;
        state.depthData.pulledSpoofCount = pulledSpoofCount;
    }

    // ── 10. CONSECUTIVE / CONTINUOUS STACK DETECTION ──
    function detectLiquidityStacks(bids, asks) {
        if (!alertSettings.enableStack) return { bidStack: null, askStack: null };

        let bidStack = null;
        let currentBidRun = [];
        for (let i = 0; i < Math.min(bids.length, 30); i++) {
            if (bids[i] && bids[i].qty >= alertSettings.stackMinQty) {
                currentBidRun.push({ index: i, level: i + 1, price: bids[i].price, qty: bids[i].qty });
            } else {
                if (currentBidRun.length >= alertSettings.stackMinConsecutive) {
                    if (!bidStack || currentBidRun.length > bidStack.levels.length) {
                        bidStack = {
                            side: 'BID',
                            levels: [...currentBidRun],
                            count: currentBidRun.length,
                            totalQty: currentBidRun.reduce((sum, x) => sum + x.qty, 0),
                            highP: Math.max(...currentBidRun.map(x => x.price)),
                            lowP: Math.min(...currentBidRun.map(x => x.price))
                        };
                    }
                }
                currentBidRun = [];
            }
        }
        if (currentBidRun.length >= alertSettings.stackMinConsecutive) {
            if (!bidStack || currentBidRun.length > bidStack.levels.length) {
                bidStack = {
                    side: 'BID',
                    levels: [...currentBidRun],
                    count: currentBidRun.length,
                    totalQty: currentBidRun.reduce((sum, x) => sum + x.qty, 0),
                    highP: Math.max(...currentBidRun.map(x => x.price)),
                    lowP: Math.min(...currentBidRun.map(x => x.price))
                };
            }
        }

        let askStack = null;
        let currentAskRun = [];
        for (let i = 0; i < Math.min(asks.length, 30); i++) {
            if (asks[i] && asks[i].qty >= alertSettings.stackMinQty) {
                currentAskRun.push({ index: i, level: i + 1, price: asks[i].price, qty: asks[i].qty });
            } else {
                if (currentAskRun.length >= alertSettings.stackMinConsecutive) {
                    if (!askStack || currentAskRun.length > askStack.levels.length) {
                        askStack = {
                            side: 'ASK',
                            levels: [...currentAskRun],
                            count: currentAskRun.length,
                            totalQty: currentAskRun.reduce((sum, x) => sum + x.qty, 0),
                            highP: Math.max(...currentAskRun.map(x => x.price)),
                            lowP: Math.min(...currentAskRun.map(x => x.price))
                        };
                    }
                }
                currentAskRun = [];
            }
        }
        if (currentAskRun.length >= alertSettings.stackMinConsecutive) {
            if (!askStack || currentAskRun.length > askStack.levels.length) {
                askStack = {
                    side: 'ASK',
                    levels: [...currentAskRun],
                    count: currentAskRun.length,
                    totalQty: currentAskRun.reduce((sum, x) => sum + x.qty, 0),
                    highP: Math.max(...currentAskRun.map(x => x.price)),
                    lowP: Math.min(...currentAskRun.map(x => x.price))
                };
            }
        }

        return { bidStack, askStack };
    }

    // ── 11. DIRECTIONAL ALERT BANNER (PRIORITY OVERLAY OVER RADAR BUY/SELL LINE CHART) ──
    function renderAlertBanner(bidStack, askStack, heavyBidBlock = null, heavyAskBlock = null) {
        const banner = document.getElementById('liquidity-alert-banner');
        const chartView = document.getElementById('radar-chart-view');
        const alertView = document.getElementById('radar-alert-view');
        if (!banner || !chartView || !alertView) return;

        function renderAlertPlaceholder(msg = 'Tape Monitor · No active alerts', status = 'CLEAN') {
            const wasShowingAlert = !alertView.classList.contains('hidden');
            banner.className = 'bg-gradient-to-br from-slate-900 via-slate-900 to-slate-950 border border-slate-800 rounded-xl p-2 shadow-xl transition-all duration-300 h-full flex flex-col justify-between relative overflow-hidden';
            alertView.classList.add('hidden');
            alertView.classList.remove('flex');
            if (alertView.innerHTML !== '') alertView.innerHTML = '';
            chartView.classList.remove('hidden');

            const badge = document.getElementById('radar-status-badge');
            const footerStatus = document.getElementById('radar-footer-status');
            if (badge) {
                if (status === 'MUTED') {
                    badge.textContent = 'MUTED';
                    badge.className = 'text-[7.5px] bg-slate-950 text-slate-400 border border-slate-700 px-1.5 py-0.2 rounded font-mono shrink-0';
                } else {
                    badge.textContent = 'CLEAN';
                    badge.className = 'text-[7.5px] bg-emerald-950/80 text-emerald-400 border border-emerald-700/60 px-1.5 py-0.2 rounded font-mono shrink-0';
                }
            }
            if (footerStatus) {
                footerStatus.textContent = status === 'MUTED' ? msg : 'Tape Monitor · No active alerts';
            }
            if (wasShowingAlert && typeof window.renderRadarBuySellChart === 'function') {
                requestAnimationFrame(() => window.renderRadarBuySellChart());
            }
        }

        function showRadarAlertView(bannerClass, html) {
            banner.className = bannerClass;
            chartView.classList.add('hidden');
            alertView.classList.remove('hidden');
            alertView.classList.add('flex');
            alertView.innerHTML = html;
        }

        let alertType = null;
        let alertKey = '';

        const allowedBidStack = alertSettings.enableStack ? bidStack : null;
        const allowedAskStack = alertSettings.enableStack ? askStack : null;
        const allowedBidBlock = alertSettings.enableBlock ? heavyBidBlock : null;
        const allowedAskBlock = alertSettings.enableBlock ? heavyAskBlock : null;
        const activeMarketOrder = (alertSettings.enableMarketOrder && state.activeMarketOrderAlert && state.activeMarketOrderAlert.expiresAt > Date.now()) 
            ? state.activeMarketOrderAlert 
            : null;
        const iceMinCount = Math.max(1, parseInt(alertSettings.icebergMinCount ?? 3, 10) || 3);
        if (typeof pruneActiveIcebergs === 'function') pruneActiveIcebergs();
        const activeIcebergKeys = (alertSettings.enableStealthRadar !== false && window.stealthRadarState?.activeIcebergs)
            ? Array.from(window.stealthRadarState.activeIcebergs)
            : [];
        const iceBidKeys = activeIcebergKeys.filter(k => k.startsWith('BID_'));
        const iceAskKeys = activeIcebergKeys.filter(k => k.startsWith('ASK_'));
        const totalIcebergs = activeIcebergKeys.length;

        // Priority 1: Multi-level continuous stacks
        if (allowedBidStack && (!allowedAskStack || allowedBidStack.totalQty >= allowedAskStack.totalQty)) {
            alertType = 'STACK_BUY';
            alertKey = `STACK_BUY_${allowedBidStack.lowP}_${allowedBidStack.highP}_${allowedBidStack.totalQty}`;
        } else if (allowedAskStack) {
            alertType = 'STACK_SELL';
            alertKey = `STACK_SELL_${allowedAskStack.lowP}_${allowedAskStack.highP}_${allowedAskStack.totalQty}`;
        } else if (activeMarketOrder) {
            // Priority 2: Immediate Aggressive Market Order Sweep (Tape Print)
            alertType = activeMarketOrder.type;
            alertKey = `MARKET_${activeMarketOrder.side}_${activeMarketOrder.price}_${activeMarketOrder.qty}_${activeMarketOrder.time}`;
        } else if (allowedBidBlock && (!allowedAskBlock || allowedBidBlock.qty >= allowedAskBlock.qty)) {
            // Priority 3: Single level heavy institutional block (Qty >= alertSettings.singleThreshold)
            alertType = 'BLOCK_BUY';
            alertKey = `BLOCK_BUY_${allowedBidBlock.price}_${allowedBidBlock.qty}`;
        } else if (allowedAskBlock) {
            alertType = 'BLOCK_SELL';
            alertKey = `BLOCK_SELL_${allowedAskBlock.price}_${allowedAskBlock.qty}`;
        } else if (totalIcebergs >= iceMinCount) {
            // Priority 4: Active Iceberg Orders >= X (Hidden Liquidity Cluster)
            alertType = 'ICEBERG_CLUSTER';
            alertKey = `ICEBERG_CLUSTER_${totalIcebergs}_${iceBidKeys.length}_${iceAskKeys.length}`;
        }

        if (!alertType) {
            renderAlertPlaceholder();
            state.currentAlertKey = '';
            state.lastLoggedBannerAlertKey = '';
            return;
        }

        const isNewBannerAlert = (state.lastLoggedBannerAlertKey !== alertKey);
        state.lastLoggedBannerAlertKey = alertKey;
        state.currentAlertKey = alertKey;

        // Respect manual dismissal of this specific alert until a new event occurs
        if (state.dismissedAlertKey === alertKey) {
            renderAlertPlaceholder('Alert dismissed. Resuming background order book scan.', 'MUTED');
            return;
        }

        const soundProfileLabel = getSoundProfileLabel(alertSettings.soundProfile || 'crystal');

        if (alertType === 'STACK_BUY') {
            showRadarAlertView(
                'bg-gradient-to-br from-emerald-950 via-slate-900 to-slate-950 border-2 border-emerald-500/80 rounded-xl p-2 shadow-xl shadow-emerald-500/15 text-white transition-all duration-300 h-full flex flex-col justify-between relative overflow-hidden',
                `
                <div class="flex items-center justify-between gap-1">
                    <div class="flex items-center gap-1.5 min-w-0">
                        <span class="text-sm shrink-0">🚀</span>
                        <span class="px-1.5 py-0.2 rounded bg-emerald-500 text-slate-950 font-black text-[9px] uppercase tracking-wider truncate">
                            BULL STACK (${bidStack.count}L)
                        </span>
                    </div>
                    <button onclick="dismissAlertBanner()" class="text-slate-400 hover:text-white px-1.5 py-0.2 rounded text-[10px] bg-slate-950 border border-slate-800 cursor-pointer shrink-0" title="Dismiss Alert">✕</button>
                </div>
                <div class="my-auto py-0.5">
                    <p class="font-black text-emerald-300 text-sm font-mono leading-tight truncate">
                        ${bidStack.count} Levels · ${bidStack.totalQty.toLocaleString()} Qty
                    </p>
                    <span class="text-[10px] text-slate-300 font-mono block truncate mt-0.5">₹${bidStack.lowP.toFixed(2)} - ₹${bidStack.highP.toFixed(2)}</span>
                </div>
                <div class="flex items-center justify-between gap-1 pt-1 border-t border-slate-800/80 text-[8.5px]">
                    <span class="text-emerald-300 font-bold bg-slate-950 px-1.5 py-0.2 rounded border border-emerald-500/40 truncate">
                        ⚡ DIRECTION: GO LONG
                    </span>
                    <span class="text-amber-300/90 font-mono text-[8px] shrink-0">🔊 ${soundProfileLabel}</span>
                </div>
            `);

            if (isNewBannerAlert && (state.feedMode !== 'live' || isMarketHours())) {
                triggerStackAlertAudio('BUY');

                recordAlertEvent({
                    type: 'STACK_BUY',
                    side: 'BUY',
                    price: bidStack.lowP,
                    quantity: bidStack.totalQty,
                    title: `Bullish Stack (${bidStack.count} Levels)`,
                    details: `${bidStack.totalQty.toLocaleString()} Qty at ₹${bidStack.lowP.toFixed(2)} - ₹${bidStack.highP.toFixed(2)}`,
                    guidance: '⚡ Direction: GO LONG / BUY CALL'
                });

                const confBullMet = alertSettings.strictConfluence 
                    ? !!(state.confluenceState?.meetsStrictBull) 
                    : (!alertSettings.enableConfluence || ((state.confluenceState?.bullPillarsCount || 0) >= Math.min(2, state.confluenceState?.activePillarsCount || 4)));

                if (confBullMet && (alertSettings.autoLog || zeroClickSettings.autoLog || zeroClickSettings.forwardToZeroClick)) {
                    logOpportunityCall({
                        signalType: 'BUY_STACK',
                        action: 'BUY (LIQUIDITY STACK)',
                        symbol: state.symbol,
                        entryPrice: state.depthData.ltp,
                        slPrice: (bidStack.lowP - 0.20).toFixed(2),
                        targetPrice: (state.depthData.ltp + 45.0).toFixed(2),
                        optEstEntry: 140,
                        optEstSl: 118,
                        optEstTgt: 185,
                        confluence: state.confluenceState?.totalConfluence || 75,
                        alignedPillars: state.confluenceState?.bullPillarsCount || 1,
                        rationale: `🌊 Bullish Stack: ${bidStack.count} Consecutive Levels (${bidStack.totalQty.toLocaleString()} Qty)`
                    });
                }
            }

        } else if (alertType === 'STACK_SELL') {
            showRadarAlertView(
                'bg-gradient-to-br from-rose-950 via-slate-900 to-slate-950 border-2 border-rose-500/80 rounded-xl p-2 shadow-xl shadow-rose-500/15 text-white transition-all duration-300 h-full flex flex-col justify-between relative overflow-hidden',
                `
                <div class="flex items-center justify-between gap-1">
                    <div class="flex items-center gap-1.5 min-w-0">
                        <span class="text-sm shrink-0">🩸</span>
                        <span class="px-1.5 py-0.2 rounded bg-rose-500 text-white font-black text-[9px] uppercase tracking-wider truncate">
                            BEAR STACK (${askStack.count}L)
                        </span>
                    </div>
                    <button onclick="dismissAlertBanner()" class="text-slate-400 hover:text-white px-1.5 py-0.2 rounded text-[10px] bg-slate-950 border border-slate-800 cursor-pointer shrink-0" title="Dismiss Alert">✕</button>
                </div>
                <div class="my-auto py-0.5">
                    <p class="font-black text-rose-300 text-sm font-mono leading-tight truncate">
                        ${askStack.count} Levels · ${askStack.totalQty.toLocaleString()} Qty
                    </p>
                    <span class="text-[10px] text-slate-300 font-mono block truncate mt-0.5">₹${askStack.lowP.toFixed(2)} - ₹${askStack.highP.toFixed(2)}</span>
                </div>
                <div class="flex items-center justify-between gap-1 pt-1 border-t border-slate-800/80 text-[8.5px]">
                    <span class="text-rose-300 font-bold bg-slate-950 px-1.5 py-0.2 rounded border border-rose-500/40 truncate">
                        ⚡ DIRECTION: GO SHORT
                    </span>
                    <span class="text-amber-300/90 font-mono text-[8px] shrink-0">🔊 ${soundProfileLabel}</span>
                </div>
            `);

            if (isNewBannerAlert && (state.feedMode !== 'live' || isMarketHours())) {
                triggerStackAlertAudio('SELL');

                recordAlertEvent({
                    type: 'STACK_SELL',
                    side: 'SELL',
                    price: askStack.highP,
                    quantity: askStack.totalQty,
                    title: `Bearish Stack (${askStack.count} Levels)`,
                    details: `${askStack.totalQty.toLocaleString()} Qty at ₹${askStack.lowP.toFixed(2)} - ₹${askStack.highP.toFixed(2)}`,
                    guidance: '⚡ Direction: GO SHORT / BUY PUT'
                });

                const confBearMet = alertSettings.strictConfluence 
                    ? !!(state.confluenceState?.meetsStrictBear) 
                    : (!alertSettings.enableConfluence || ((state.confluenceState?.bearPillarsCount || 0) >= Math.min(2, state.confluenceState?.activePillarsCount || 4)));

                if (confBearMet && (alertSettings.autoLog || zeroClickSettings.autoLog || zeroClickSettings.forwardToZeroClick)) {
                    logOpportunityCall({
                        signalType: 'SELL_STACK',
                        action: 'SELL (LIQUIDITY STACK)',
                        symbol: state.symbol,
                        entryPrice: state.depthData.ltp,
                        slPrice: (askStack.highP + 0.20).toFixed(2),
                        targetPrice: (state.depthData.ltp - 45.0).toFixed(2),
                        optEstEntry: 140,
                        optEstSl: 118,
                        optEstTgt: 185,
                        confluence: state.confluenceState?.totalConfluence || 25,
                        alignedPillars: state.confluenceState?.bearPillarsCount || 1,
                        rationale: `🌊 Bearish Stack: ${askStack.count} Consecutive Levels (${askStack.totalQty.toLocaleString()} Qty)`
                    });
                }
            }

        } else if (alertType === 'BLOCK_BUY') {
            showRadarAlertView(
                'bg-gradient-to-br from-amber-950/90 via-slate-900 to-slate-950 border-2 border-amber-400/90 rounded-xl p-2 shadow-xl shadow-amber-400/20 text-white transition-all duration-300 h-full flex flex-col justify-between relative overflow-hidden',
                `
                <div class="flex items-center justify-between gap-1">
                    <div class="flex items-center gap-1.5 min-w-0">
                        <span class="text-sm shrink-0">⚡</span>
                        <span class="px-1.5 py-0.2 rounded bg-amber-400 text-slate-950 font-black text-[9px] uppercase tracking-wider truncate">
                            BID BLOCK (LVL ${heavyBidBlock.level})
                        </span>
                    </div>
                    <button onclick="dismissAlertBanner()" class="text-slate-400 hover:text-white px-1.5 py-0.2 rounded text-[10px] bg-slate-950 border border-slate-800 cursor-pointer shrink-0" title="Dismiss Alert">✕</button>
                </div>
                <div class="my-auto py-0.5">
                    <p class="font-black text-amber-300 text-sm font-mono leading-tight truncate">
                        ${heavyBidBlock.qty.toLocaleString()} Qty @ ₹${heavyBidBlock.price.toFixed(2)}
                    </p>
                    <span class="text-[10px] text-slate-300 font-mono block truncate mt-0.5">Resting Buy Wall (≥${parseInt(alertSettings.singleThreshold).toLocaleString()})</span>
                </div>
                <div class="flex items-center justify-between gap-1 pt-1 border-t border-slate-800/80 text-[8.5px]">
                    <span class="text-emerald-300 font-bold bg-slate-950 px-1.5 py-0.2 rounded border border-emerald-500/40 truncate">
                        🛡️ SUPPORT WALL
                    </span>
                    <span class="text-amber-300/90 font-mono text-[8px] shrink-0">🔊 ${soundProfileLabel}</span>
                </div>
            `);

            if (isNewBannerAlert && (state.feedMode !== 'live' || isMarketHours())) {
                triggerStackAlertAudio('BUY');

                recordAlertEvent({
                    type: 'BLOCK_BUY',
                    side: 'BUY',
                    price: heavyBidBlock.price,
                    quantity: heavyBidBlock.qty,
                    level: heavyBidBlock.level,
                    title: `Heavy Bid Block: ${heavyBidBlock.qty.toLocaleString()} Qty`,
                    details: `₹${heavyBidBlock.price.toFixed(2)} (Level ${heavyBidBlock.level})`,
                    guidance: '🛡️ Strong Support Wall / Accumulation'
                });

                const confBullMet = alertSettings.strictConfluence 
                    ? !!(state.confluenceState?.meetsStrictBull) 
                    : (!alertSettings.enableConfluence || ((state.confluenceState?.bullPillarsCount || 0) >= Math.min(2, state.confluenceState?.activePillarsCount || 4)));

                if (confBullMet && (alertSettings.autoLog || zeroClickSettings.autoLog || zeroClickSettings.forwardToZeroClick)) {
                    logOpportunityCall({
                        signalType: 'BUY_BLOCK',
                        action: 'BUY (SUPPORT WALL)',
                        symbol: state.symbol,
                        entryPrice: heavyBidBlock.price,
                        slPrice: (heavyBidBlock.price - 0.20).toFixed(2),
                        targetPrice: (state.depthData.ltp + 35.0).toFixed(2),
                        optEstEntry: 135,
                        optEstSl: 115,
                        optEstTgt: 175,
                        confluence: state.confluenceState?.totalConfluence || 70,
                        alignedPillars: state.confluenceState?.bullPillarsCount || 1,
                        rationale: `⚡ Institutional Bid Block: ${heavyBidBlock.qty.toLocaleString()} Qty at ₹${heavyBidBlock.price.toFixed(2)} (Level ${heavyBidBlock.level})`
                    });
                }
            }

        } else if (alertType === 'BLOCK_SELL') {
            showRadarAlertView(
                'bg-gradient-to-br from-orange-950/90 via-slate-900 to-slate-950 border-2 border-orange-400/90 rounded-xl p-2 shadow-xl shadow-orange-400/20 text-white transition-all duration-300 h-full flex flex-col justify-between relative overflow-hidden',
                `
                <div class="flex items-center justify-between gap-1">
                    <div class="flex items-center gap-1.5 min-w-0">
                        <span class="text-sm shrink-0">🚧</span>
                        <span class="px-1.5 py-0.2 rounded bg-orange-400 text-slate-950 font-black text-[9px] uppercase tracking-wider truncate">
                            ASK BLOCK (LVL ${heavyAskBlock.level})
                        </span>
                    </div>
                    <button onclick="dismissAlertBanner()" class="text-slate-400 hover:text-white px-1.5 py-0.2 rounded text-[10px] bg-slate-950 border border-slate-800 cursor-pointer shrink-0" title="Dismiss Alert">✕</button>
                </div>
                <div class="my-auto py-0.5">
                    <p class="font-black text-orange-300 text-sm font-mono leading-tight truncate">
                        ${heavyAskBlock.qty.toLocaleString()} Qty @ ₹${heavyAskBlock.price.toFixed(2)}
                    </p>
                    <span class="text-[10px] text-slate-300 font-mono block truncate mt-0.5">Resting Supply Wall (≥${parseInt(alertSettings.singleThreshold).toLocaleString()})</span>
                </div>
                <div class="flex items-center justify-between gap-1 pt-1 border-t border-slate-800/80 text-[8.5px]">
                    <span class="text-rose-300 font-bold bg-slate-950 px-1.5 py-0.2 rounded border border-rose-500/40 truncate">
                        🚧 SUPPLY WALL
                    </span>
                    <span class="text-amber-300/90 font-mono text-[8px] shrink-0">🔊 ${soundProfileLabel}</span>
                </div>
            `);

            if (isNewBannerAlert && (state.feedMode !== 'live' || isMarketHours())) {
                triggerStackAlertAudio('SELL');

                recordAlertEvent({
                    type: 'BLOCK_SELL',
                    side: 'SELL',
                    price: heavyAskBlock.price,
                    quantity: heavyAskBlock.qty,
                    level: heavyAskBlock.level,
                    title: `Heavy Ask Block: ${heavyAskBlock.qty.toLocaleString()} Qty`,
                    details: `₹${heavyAskBlock.price.toFixed(2)} (Level ${heavyAskBlock.level})`,
                    guidance: '🚧 Strong Resistance Wall / Supply'
                });

                const confBearMet = alertSettings.strictConfluence 
                    ? !!(state.confluenceState?.meetsStrictBear) 
                    : (!alertSettings.enableConfluence || ((state.confluenceState?.bearPillarsCount || 0) >= Math.min(2, state.confluenceState?.activePillarsCount || 4)));

                if (confBearMet && (alertSettings.autoLog || zeroClickSettings.autoLog || zeroClickSettings.forwardToZeroClick)) {
                    logOpportunityCall({
                        signalType: 'SELL_BLOCK',
                        action: 'SELL (RESISTANCE WALL)',
                        symbol: state.symbol,
                        entryPrice: heavyAskBlock.price,
                        slPrice: (heavyAskBlock.price + 0.20).toFixed(2),
                        targetPrice: (state.depthData.ltp - 35.0).toFixed(2),
                        optEstEntry: 135,
                        optEstSl: 115,
                        optEstTgt: 175,
                        confluence: state.confluenceState?.totalConfluence || 30,
                        alignedPillars: state.confluenceState?.bearPillarsCount || 1,
                        rationale: `⚡ Institutional Ask Block: ${heavyAskBlock.qty.toLocaleString()} Qty at ₹${heavyAskBlock.price.toFixed(2)} (Level ${heavyAskBlock.level})`
                    });
                }
            }
        } else if (alertType === 'ICEBERG_CLUSTER') {
            const bidPrices = iceBidKeys.map(k => k.replace('BID_', '')).slice(0, 4);
            const askPrices = iceAskKeys.map(k => k.replace('ASK_', '')).slice(0, 4);
            const isBidDom = iceBidKeys.length > iceAskKeys.length;
            const isAskDom = iceAskKeys.length > iceBidKeys.length;
            const sideSide = isBidDom ? 'BUY' : (isAskDom ? 'SELL' : 'NEUTRAL');
            const guidanceText = isBidDom
                ? '🛡️ HIDDEN BUY ABSORPTION'
                : (isAskDom ? '🚧 HIDDEN SELL ABSORPTION' : '⚖️ BALANCED ICEBERG ZONE');
            const priceParts = [];
            if (bidPrices.length > 0) priceParts.push(`BID: ₹${bidPrices.join(', ₹')}`);
            if (askPrices.length > 0) priceParts.push(`ASK: ₹${askPrices.join(', ₹')}`);
            const priceSummary = priceParts.join(' · ') || 'Active hidden reloads detected';

            showRadarAlertView(
                'bg-gradient-to-br from-cyan-950/90 via-slate-900 to-slate-950 border-2 border-cyan-400/90 rounded-xl p-2 shadow-xl shadow-cyan-500/20 text-white transition-all duration-300 h-full flex flex-col justify-between relative overflow-hidden',
                `
                <div class="flex items-center justify-between gap-1">
                    <div class="flex items-center gap-1.5 min-w-0">
                        <span class="text-sm shrink-0">🧊</span>
                        <span class="px-1.5 py-0.2 rounded bg-cyan-400 text-slate-950 font-black text-[9px] uppercase tracking-wider truncate">
                            ICEBERG CLUSTER (${totalIcebergs} ACTIVE)
                        </span>
                    </div>
                    <button onclick="dismissAlertBanner()" class="text-slate-400 hover:text-white px-1.5 py-0.2 rounded text-[10px] bg-slate-950 border border-slate-800 cursor-pointer shrink-0" title="Dismiss Alert">✕</button>
                </div>
                <div class="my-auto py-0.5">
                    <p class="font-black text-cyan-200 text-sm font-mono leading-tight truncate">
                        ${iceBidKeys.length} BID · ${iceAskKeys.length} ASK (≥ ${iceMinCount})
                    </p>
                    <span class="text-[10px] text-slate-300 font-mono block truncate mt-0.5">${priceSummary}</span>
                </div>
                <div class="flex items-center justify-between gap-1 pt-1 border-t border-slate-800/80 text-[8.5px]">
                    <span class="text-cyan-200 font-bold bg-slate-950 px-1.5 py-0.2 rounded border border-cyan-500/40 truncate">
                        ${guidanceText}
                    </span>
                    <span class="text-amber-300/90 font-mono text-[8px] shrink-0">🔊 ${soundProfileLabel}</span>
                </div>
            `);

            if (isNewBannerAlert && (state.feedMode !== 'live' || isMarketHours())) {
                if (typeof triggerStackAlertAudio === 'function' && sideSide !== 'NEUTRAL') {
                    triggerStackAlertAudio(sideSide);
                }
                recordAlertEvent({
                    type: 'ICEBERG_CLUSTER',
                    side: sideSide,
                    price: parseFloat((bidPrices[0] || askPrices[0] || state.depthData.ltp || 0)),
                    quantity: totalIcebergs,
                    title: `Iceberg Cluster: ${totalIcebergs} Active (≥ ${iceMinCount})`,
                    details: `${iceBidKeys.length} BID · ${iceAskKeys.length} ASK · ${priceSummary}`,
                    guidance: guidanceText
                });
            }
        } else if (alertType === 'MARKET_BUY') {
            const mo = activeMarketOrder || state.activeMarketOrderAlert;
            showRadarAlertView(
                'bg-gradient-to-br from-emerald-950 via-teal-950 to-slate-950 border-2 border-emerald-400/90 rounded-xl p-2 shadow-xl shadow-emerald-500/20 text-white transition-all duration-300 h-full flex flex-col justify-between relative overflow-hidden',
                `
                <div class="flex items-center justify-between gap-1">
                    <div class="flex items-center gap-1.5 min-w-0">
                        <span class="text-sm shrink-0">💥</span>
                        <span class="px-1.5 py-0.2 rounded bg-emerald-400 text-slate-950 font-black text-[9px] uppercase tracking-wider truncate">
                            MARKET BUY SWEEP
                        </span>
                    </div>
                    <button onclick="dismissAlertBanner()" class="text-slate-400 hover:text-white px-1.5 py-0.2 rounded text-[10px] bg-slate-950 border border-slate-800 cursor-pointer shrink-0" title="Dismiss Alert">✕</button>
                </div>
                <div class="my-auto py-0.5">
                    <p class="font-black text-emerald-300 text-sm font-mono leading-tight truncate">
                        ${mo ? mo.qty.toLocaleString() : 'Trade'} Qty @ ₹${mo ? mo.price.toFixed(2) : '--'}
                    </p>
                    <span class="text-[10px] text-slate-300 font-mono block truncate mt-0.5">Lifting Offer (≥${parseInt(alertSettings.marketOrderThreshold).toLocaleString()})</span>
                </div>
                <div class="flex items-center justify-between gap-1 pt-1 border-t border-slate-800/80 text-[8.5px]">
                    <span class="text-emerald-300 font-bold bg-slate-950 px-1.5 py-0.2 rounded border border-emerald-500/40 truncate">
                        ⚡ BULLISH MOMENTUM
                    </span>
                    <span class="text-amber-300/90 font-mono text-[8px] shrink-0">🔊 ${soundProfileLabel}</span>
                </div>
            `);
        } else if (alertType === 'MARKET_SELL') {
            const mo = activeMarketOrder || state.activeMarketOrderAlert;
            showRadarAlertView(
                'bg-gradient-to-br from-rose-950 via-pink-950 to-slate-950 border-2 border-rose-400/90 rounded-xl p-2 shadow-xl shadow-rose-500/20 text-white transition-all duration-300 h-full flex flex-col justify-between relative overflow-hidden',
                `
                <div class="flex items-center justify-between gap-1">
                    <div class="flex items-center gap-1.5 min-w-0">
                        <span class="text-sm shrink-0">🩸</span>
                        <span class="px-1.5 py-0.2 rounded bg-rose-500 text-white font-black text-[9px] uppercase tracking-wider truncate">
                            MARKET SELL DUMP
                        </span>
                    </div>
                    <button onclick="dismissAlertBanner()" class="text-slate-400 hover:text-white px-1.5 py-0.2 rounded text-[10px] bg-slate-950 border border-slate-800 cursor-pointer shrink-0" title="Dismiss Alert">✕</button>
                </div>
                <div class="my-auto py-0.5">
                    <p class="font-black text-rose-300 text-sm font-mono leading-tight truncate">
                        ${mo ? mo.qty.toLocaleString() : 'Trade'} Qty @ ₹${mo ? mo.price.toFixed(2) : '--'}
                    </p>
                    <span class="text-[10px] text-slate-300 font-mono block truncate mt-0.5">Hitting Bid (≥${parseInt(alertSettings.marketOrderThreshold).toLocaleString()})</span>
                </div>
                <div class="flex items-center justify-between gap-1 pt-1 border-t border-slate-800/80 text-[8.5px]">
                    <span class="text-rose-300 font-bold bg-slate-950 px-1.5 py-0.2 rounded border border-rose-500/40 truncate">
                        ⚡ BEARISH MOMENTUM
                    </span>
                    <span class="text-amber-300/90 font-mono text-[8px] shrink-0">🔊 ${soundProfileLabel}</span>
                </div>
            `);
        } else {
            renderAlertPlaceholder();
        }
    }

    // ── 12. SOUND SYNTHESIS ENGINE (5 WEB AUDIO PROFILES) ──
    let _sharedAudioCtx = null;
    function getAudioCtx() {
        try {
            if (!_sharedAudioCtx) {
                const AudioCtx = window.AudioContext || window.webkitAudioContext;
                if (AudioCtx) _sharedAudioCtx = new AudioCtx();
            }
            if (_sharedAudioCtx && _sharedAudioCtx.state === 'suspended') {
                _sharedAudioCtx.resume().catch(() => {});
            }
        } catch(e) {}
        return _sharedAudioCtx;
    }

    // Auto-unlock audio context on user interaction
    ['click', 'touchstart', 'keydown'].forEach(evt => {
        document.addEventListener(evt, () => {
            if (!_sharedAudioCtx) {
                getAudioCtx();
            } else if (_sharedAudioCtx.state === 'suspended') {
                _sharedAudioCtx.resume().catch(() => {});
            }
        }, { passive: true });
    });

    function playSynthesizedAlert(profile = 'crystal', side = 'BUY') {
        try {
            const ctx = getAudioCtx();
            if (!ctx) return;
            if (ctx.state === 'suspended') {
                ctx.resume().then(() => {
                    executeSynthesizedSound(ctx, profile, side);
                }).catch(() => {});
                return;
            }
            executeSynthesizedSound(ctx, profile, side);
        } catch(e) {
            console.warn('Audio alert error:', e);
        }
    }

    function executeSynthesizedSound(ctx, profile = 'crystal', side = 'BUY') {
        try {
            if (!ctx || ctx.state !== 'running') return;
            const now = ctx.currentTime;
            const isBuy = (side === 'BUY');

            switch (profile) {
                case 'crystal': {
                    // 🔔 1. Crystal Chime: High resonant dual sine bells with sparkling decay
                    const rootFreq = isBuy ? 880 : 587.33; // A5 (Bull) vs D5 (Bear)
                    const secondFreq = isBuy ? 1318.5 : 440; // E6 vs A4

                    [rootFreq, secondFreq].forEach((f, idx) => {
                        const osc = ctx.createOscillator();
                        const gain = ctx.createGain();
                        osc.type = 'sine';
                        osc.frequency.setValueAtTime(f, now + idx * 0.08);

                        gain.gain.setValueAtTime(0, now + idx * 0.08);
                        gain.gain.linearRampToValueAtTime(0.24, now + idx * 0.08 + 0.02);
                        gain.gain.exponentialRampToValueAtTime(0.0001, now + idx * 0.08 + 0.55);

                        osc.connect(gain);
                        gain.connect(ctx.destination);
                        osc.start(now + idx * 0.08);
                        osc.stop(now + idx * 0.08 + 0.56);
                    });
                    break;
                }

                case 'radar': {
                    // 📡 2. Radar Sonar Pulse: Deep ping with frequency envelope and lingering echo
                    const osc = ctx.createOscillator();
                    const gain = ctx.createGain();
                    osc.type = 'sine';
                    const startFreq = isBuy ? 1400 : 720;
                    const endFreq = isBuy ? 1680 : 480;

                    osc.frequency.setValueAtTime(startFreq, now);
                    osc.frequency.exponentialRampToValueAtTime(endFreq, now + 0.15);

                    gain.gain.setValueAtTime(0.32, now);
                    gain.gain.exponentialRampToValueAtTime(0.0001, now + 0.55);

                    osc.connect(gain);
                    gain.connect(ctx.destination);
                    osc.start(now);
                    osc.stop(now + 0.56);
                    break;
                }

                case 'laser': {
                    // ⚡ 3. Cyber Laser Sweep: Sci-fi rapid frequency plunge or surge
                    const osc = ctx.createOscillator();
                    const gain = ctx.createGain();
                    osc.type = 'sawtooth';

                    if (isBuy) {
                        osc.frequency.setValueAtTime(400, now);
                        osc.frequency.exponentialRampToValueAtTime(1600, now + 0.18);
                    } else {
                        osc.frequency.setValueAtTime(1400, now);
                        osc.frequency.exponentialRampToValueAtTime(300, now + 0.18);
                    }

                    gain.gain.setValueAtTime(0.18, now);
                    gain.gain.exponentialRampToValueAtTime(0.001, now + 0.25);

                    osc.connect(gain);
                    gain.connect(ctx.destination);
                    osc.start(now);
                    osc.stop(now + 0.26);
                    break;
                }

                case 'marimba': {
                    // 🎶 4. Warm Marimba: 3-note warm acoustic arpeggio
                    const notes = isBuy ? [523.25, 659.25, 783.99] : [783.99, 659.25, 523.25]; // C5-E5-G5 or G5-E5-C5
                    notes.forEach((freq, idx) => {
                        const osc = ctx.createOscillator();
                        const gain = ctx.createGain();
                        osc.type = 'triangle';
                        osc.frequency.setValueAtTime(freq, now + idx * 0.08);

                        gain.gain.setValueAtTime(0, now + idx * 0.08);
                        gain.gain.linearRampToValueAtTime(0.25, now + idx * 0.08 + 0.015);
                        gain.gain.exponentialRampToValueAtTime(0.001, now + idx * 0.08 + 0.35);

                        osc.connect(gain);
                        gain.connect(ctx.destination);
                        osc.start(now + idx * 0.08);
                        osc.stop(now + idx * 0.08 + 0.36);
                    });
                    break;
                }

                case 'tactical': {
                    // 🎯 5. Tactical Double-Pip: Crisp dual military pip clicks
                    [0, 0.09].forEach((delay, idx) => {
                        const osc = ctx.createOscillator();
                        const gain = ctx.createGain();
                        osc.type = 'square';
                        const freq = isBuy ? (idx === 0 ? 987 : 1318) : (idx === 0 ? 659 : 493);
                        osc.frequency.setValueAtTime(freq, now + delay);

                        gain.gain.setValueAtTime(0.14, now + delay);
                        gain.gain.exponentialRampToValueAtTime(0.001, now + delay + 0.06);

                        osc.connect(gain);
                        gain.connect(ctx.destination);
                        osc.start(now + delay);
                        osc.stop(now + delay + 0.065);
                    });
                    break;
                }
            }
        } catch(e) {
            console.warn('Audio playback error:', e);
        }
    }

    function getSoundProfileLabel(profile) {
        const labels = {
            crystal: '🔔 Crystal Chime',
            radar: '📡 Radar Sonar',
            laser: '⚡ Cyber Laser',
            marimba: '🎶 Warm Marimba',
            tactical: '🎯 Tactical Pip'
        };
        return labels[profile] || '🔔 Chime';
    }

    function recordAlertEvent(event) {
        // Guard: In Live Feed mode, pause recording alerts when the market is closed
        if (state.feedMode === 'live' && !isMarketHours()) {
            return;
        }

        state.recentAlertEvents = state.recentAlertEvents || [];

        // Deduplication: Avoid re-recording identical alert within 60s
        const isDuplicate = state.recentAlertEvents.some(prev => 
            prev.type === event.type && 
            prev.title === event.title && 
            prev.details === event.details && 
            (Date.now() - prev.timestamp) < 60000
        );
        if (isDuplicate) return;

        if (state.recentAlertEvents.length > 0) {
            const last = state.recentAlertEvents[0];
            if (last.type === event.type && (Date.now() - last.timestamp) < 10000) {
                return;
            }
        }

        const alertItem = {
            id: Date.now(),
            timestamp: Date.now(),
            time: new Date().toLocaleTimeString('en-IN', { hour12: false }),
            type: event.type,
            side: event.side || 'BUY',
            title: event.title,
            details: event.details,
            sound: getSoundProfileLabel(alertSettings.soundProfile || 'crystal'),
            guidance: event.guidance || '',
            price: event.price || (state.depthData ? state.depthData.ltp : {{ $spotPrice }}),
            quantity: event.quantity || 0,
            level: event.level || null,
            confluence: event.confluence || null,
            instrument: event.instrument || (state.selectedTargetContract ? state.selectedTargetContract.name : 'NIFTY')
        };

        state.recentAlertEvents.unshift(alertItem);
        if (state.recentAlertEvents.length > 100) {
            state.recentAlertEvents.pop();
        }

        renderAlertFeedUI();

        // Feed into Session Volume Footprint (Top Traded Qty)
        let alertQty = parseInt(event.quantity) || 0;
        if (alertQty <= 0 && event.title) {
            const m = String(event.title).match(/(\d+[\d,]*)\s*Qty/i);
            if (m) alertQty = parseInt(m[1].replace(/,/g, ''));
        }
        if (alertQty <= 0 && event.details) {
            const m = String(event.details).match(/(\d+[\d,]*)\s*Qty/i);
            if (m) alertQty = parseInt(m[1].replace(/,/g, ''));
        }
        if (alertQty >= 500 && alertItem.price > 0) {
            const isAsk = ['SELL', 'ASK'].includes(String(alertItem.side || '').toUpperCase())
                || String(alertItem.type || '').includes('SELL')
                || String(alertItem.type || '').includes('ASK')
                || String(alertItem.title || '').toUpperCase().includes('ASK');
            recordTradedVolumePrint(isAsk ? 'ASK' : 'BID', alertItem.price, alertQty, alertItem.time);
        }

        // 💾 Persist Alert Event to Backend Database
        persistAlertToBackend(alertItem);
    }

    async function persistAlertToBackend(item) {
        try {
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';
            const payload = {
                mode: state.feedMode || 'live',
                symbol: state.symbol || 'NIFTY',
                instrument: item.instrument || 'NIFTY',
                alert_type: item.type,
                side: item.side,
                price: item.price,
                quantity: item.quantity || null,
                level: item.level || null,
                confluence_score: item.confluence || null,
                title: item.title,
                details: item.details,
                guidance: item.guidance,
                sound: item.sound
            };

            const resp = await fetch('{{ route('api.order-flow.log-alert') }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json'
                },
                body: JSON.stringify(payload)
            });
            if (resp.ok) {
                const res = await resp.json();
                if (res.data && res.data.id) {
                    item.id = res.data.id;
                }
            }
        } catch(e) {
            console.warn('Failed to persist alert event to database:', e);
        }
    }

    window.loadPersistedAlerts = async function() {
        try {
            const resp = await fetch(`{{ route('api.order-flow.alert-logs') }}?date={{ $workingDate }}&mode=${state.feedMode}`);
            if (!resp.ok) return;
            const res = await resp.json();
            if (res.success && Array.isArray(res.alerts) && res.alerts.length > 0) {
                const mapped = res.alerts.map(a => ({
                    id: a.id,
                    timestamp: new Date(a.created_at || (a.trade_date + 'T' + a.alert_time)).getTime(),
                    time: a.alert_time,
                    type: a.alert_type,
                    side: a.side,
                    price: parseFloat(a.price) || 0,
                    quantity: parseInt(a.quantity) || 0,
                    level: a.level,
                    title: a.title,
                    details: a.details,
                    sound: a.sound || getSoundProfileLabel(alertSettings.soundProfile || 'crystal'),
                    guidance: a.guidance || ''
                }));

                const mapIds = new Set(mapped.map(m => m.id));
                const fresh = (state.recentAlertEvents || []).filter(item => !mapIds.has(item.id));
                state.recentAlertEvents = [...fresh, ...mapped].slice(0, 100);
                renderAlertFeedUI();

                // Sync session trades from backend database into topTradedVolume
                const incomingAsk = [];
                const incomingBid = [];
                res.alerts.forEach(a => {
                    let qty = parseInt(a.quantity) || 0;
                    if (qty <= 0 && a.title) {
                        const m = String(a.title).match(/(\d+[\d,]*)\s*Qty/i);
                        if (m) qty = parseInt(m[1].replace(/,/g, ''));
                    }
                    if (qty <= 0 && a.details) {
                        const m = String(a.details).match(/(\d+[\d,]*)\s*Qty/i);
                        if (m) qty = parseInt(m[1].replace(/,/g, ''));
                    }
                    if (qty <= 0) return;
                    const price = parseFloat(a.price) || 0;
                    if (price <= 0) return;

                    const isAsk = ['SELL', 'ASK'].includes(String(a.side || '').toUpperCase())
                        || String(a.alert_type || '').includes('SELL')
                        || String(a.alert_type || '').includes('ASK')
                        || String(a.title || '').toUpperCase().includes('ASK');

                    const item = {
                        time: a.alert_time,
                        price: price,
                        qty: qty,
                        side: isAsk ? 'ASK' : 'BID'
                    };
                    if (isAsk) incomingAsk.push(item);
                    else incomingBid.push(item);
                });

                if (incomingAsk.length > 0 || incomingBid.length > 0) {
                    if (incomingAsk.length > 0) {
                        state.topTradedVolume.sessionAnchorAsk = mergeSessionTrades(state.topTradedVolume.sessionAnchorAsk || [], incomingAsk);
                        state.topTradedVolume.allAsk = mergeSessionTrades(state.topTradedVolume.allAsk, incomingAsk);
                    }
                    if (incomingBid.length > 0) {
                        state.topTradedVolume.sessionAnchorBid = mergeSessionTrades(state.topTradedVolume.sessionAnchorBid || [], incomingBid);
                        state.topTradedVolume.allBid = mergeSessionTrades(state.topTradedVolume.allBid, incomingBid);
                    }
                    renderTopTradedVolumeUI();
                }
            }
        } catch(e) {
            console.warn('Failed loading persisted alerts:', e);
        }
    };

    function renderAlertFeedUI() {
        const countBadge = document.getElementById('badge-alert-count');
        const container = document.getElementById('live-alerts-history-container');
        const marketClosedPill = document.getElementById('market-status-alert-pill');

        if (marketClosedPill) {
            if (state.feedMode === 'live' && !isMarketHours()) {
                marketClosedPill.classList.remove('hidden');
            } else {
                marketClosedPill.classList.add('hidden');
            }
        }

        if (countBadge) countBadge.textContent = (state.recentAlertEvents || []).length;
        if (window.phaseAlertEngine && typeof window.phaseAlertEngine.renderLogDrawer === 'function') {
            try { window.phaseAlertEngine.renderLogDrawer(); } catch (_) {}
        }

        if (!container) return;
        if (!state.recentAlertEvents || state.recentAlertEvents.length === 0) {
            const emptyNotice = (state.feedMode === 'live' && !isMarketHours())
                ? 'Market is closed (Session: 09:15 - 15:30 IST). Live alarms are paused until next trading session.'
                : 'No alarms triggered yet this session. When audio sounds, exact trigger reasons appear here in real-time.';
            container.innerHTML = `<div class="text-center py-6 text-slate-500 text-[10px]">${emptyNotice}</div>`;
            return;
        }

        let html = '';
        state.expandedAlertIds = state.expandedAlertIds || new Set();

        state.recentAlertEvents.forEach((a, idx) => {
            const isBuy = (a.side === 'BUY');
            const isBlock = a.type.includes('BLOCK');
            const isStack = a.type.includes('STACK');
            const badgeBg = isBlock ? 'bg-amber-500/20 text-amber-300 border border-amber-500/40' : (isBuy ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/40' : 'bg-rose-500/20 text-rose-300 border border-rose-500/40');
            const badgeIcon = isBlock ? '⚡ BLOCK' : (isStack ? '🌊 STACK' : (isBuy ? '🚀 BUY' : '🩸 SELL'));
            const alertKey = a.id ? `alert-${a.id}` : `alert-idx-${idx}`;
            const isExpanded = state.expandedAlertIds.has(alertKey);

            html += `
            <div class="rounded-lg bg-slate-950 border ${isBuy ? 'border-emerald-800/40' : 'border-rose-800/40'} text-[10px] overflow-hidden transition">
                <div onclick="toggleAlertFeedItem('${alertKey}')" class="flex items-center justify-between p-1.5 cursor-pointer hover:bg-slate-900/60 transition gap-1.5">
                    <div class="flex items-center gap-1.5 font-mono flex-wrap">
                        <span class="text-slate-400 text-[9px] font-bold">${a.time}</span>
                        <span class="px-1 py-0.2 rounded font-black text-[8px] uppercase ${badgeBg}">
                            ${badgeIcon}
                        </span>
                        <span class="font-bold text-white text-[10px] truncate max-w-[140px] sm:max-w-[200px]">${a.title}</span>
                    </div>
                    <div class="flex items-center gap-1.5 shrink-0 ml-auto">
                        <span class="font-bold text-[9px] ${isBuy ? 'text-emerald-400' : 'text-rose-400'} hidden sm:inline-block">${a.guidance}</span>
                        <span class="text-[8px] text-amber-400 font-mono bg-slate-900 px-1 py-0.2 rounded border border-slate-800">${a.sound}</span>
                        <span id="chevron-${alertKey}" class="text-slate-400 text-[8px]">${isExpanded ? '▲' : '▼'}</span>
                    </div>
                </div>
                <div id="body-${alertKey}" class="${isExpanded ? '' : 'hidden '}px-2 py-1 bg-slate-900/50 border-t border-slate-900 text-[9px] text-slate-300 flex items-center justify-between gap-1">
                    <span class="text-slate-400 font-mono">${a.details}</span>
                    <span class="font-bold ${isBuy ? 'text-emerald-400' : 'text-rose-400'} sm:hidden">${a.guidance}</span>
                </div>
            </div>
            `;
        });
        container.innerHTML = html;
    }

    window.toggleAlertFeedItem = function(key) {
        const body = document.getElementById(`body-${key}`);
        const chevron = document.getElementById(`chevron-${key}`);
        if (!body) return;
        state.expandedAlertIds = state.expandedAlertIds || new Set();
        if (body.classList.contains('hidden')) {
            body.classList.remove('hidden');
            if (chevron) chevron.textContent = '▲';
            state.expandedAlertIds.add(key);
        } else {
            body.classList.add('hidden');
            if (chevron) chevron.textContent = '▼';
            state.expandedAlertIds.delete(key);
        }
    };

    window.clearLiveAlertHistory = function() {
        state.recentAlertEvents = [];
        renderAlertFeedUI();
    };

    function triggerStackAlertAudio(side) {
        if (!state.soundEnabled || !alertSettings.soundEnabled || !alertSettings.soundStack) return;
        const now = Date.now();
        if (now - state.lastStackAlertTime < 8000) return; // 8s throttle
        state.lastStackAlertTime = now;

        playSynthesizedAlert(alertSettings.soundProfile || 'crystal', side);
    }

    // ── 13. RENDER 30-DEPTH DOM VISUAL LADDER WITH CUSTOM HIGHLIGHTS & HEATMAP ──
    function renderDOM() {
        const container = document.getElementById('dom-rows-container');
        if (!container) return;

        const bids = state.depthData.bids;
        const asks = state.depthData.asks;
        const ltp = state.depthData.ltp;
        const bidStack = state.depthData.bidStack;
        const askStack = state.depthData.askStack;
        const spread = state.depthData.spread;
        const microPrice = state.depthData.microPrice;
        const drift = parseFloat((microPrice - ltp).toFixed(2));

        // 1. Sticky LTP banner, Spread Traffic Light & Directional Pull Vector
        const bannerLtp = document.getElementById('banner-ltp-val');
        const bannerSpread = document.getElementById('banner-spread-val');
        const bannerVwap = document.getElementById('banner-vwap-pill');
        const bannerVpoc = document.getElementById('banner-vpoc-pill');
        const bannerSpreadGuard = document.getElementById('banner-spread-guard');
        const bannerMicroVector = document.getElementById('banner-micro-vector');

        if (bannerLtp) bannerLtp.textContent = `₹${ltp.toFixed(2)}`;
        if (bannerSpread) bannerSpread.textContent = `${spread.toFixed(2)} pts`;
        if (bannerVwap) bannerVwap.textContent = `VWAP: ₹${state.depthData.atp > 0 ? state.depthData.atp.toFixed(2) : ltp.toFixed(2)}`;

        // Session Executed VPOC (Volume Point of Control - Max Orders Level)
        if (bannerVpoc) {
            const vp = state.depthData.vpoc;
            if (vp && vp.price > 0) {
                const volK = vp.volume >= 1000 ? `${(vp.volume / 1000).toFixed(1)}k` : vp.volume;
                const roleLabel = vp.isSupport ? 'Supp' : 'Trap';
                const roleColor = vp.isSupport ? 'text-emerald-300' : 'text-rose-300';
                bannerVpoc.innerHTML = `🎯 VPOC: ₹${vp.price.toFixed(2)} <span class="font-bold ${roleColor}">(${volK} · ${roleLabel})</span>`;
            } else {
                bannerVpoc.innerHTML = `🎯 VPOC: ₹--`;
            }
        }

        // Spread Traffic Light Safety Guard
        if (bannerSpreadGuard) {
            if (spread <= 0.35) {
                bannerSpreadGuard.className = 'px-1.5 py-0.2 rounded font-black text-[9px] bg-emerald-500/20 text-emerald-300 border border-emerald-500/50';
                bannerSpreadGuard.textContent = '🟢 TIGHT (SAFE)';
            } else if (spread <= 1.00) {
                bannerSpreadGuard.className = 'px-1.5 py-0.2 rounded font-black text-[9px] bg-amber-500/20 text-amber-300 border border-amber-500/50';
                bannerSpreadGuard.textContent = '🟡 MODERATE (LIMIT ONLY)';
            } else {
                bannerSpreadGuard.className = 'px-1.5 py-0.2 rounded font-black text-[9px] bg-rose-500/25 text-rose-300 border border-rose-500/60 animate-pulse';
                bannerSpreadGuard.textContent = `🔴 WIDE SPREAD (${spread.toFixed(1)} pts)`;
            }
        }

        // Micro-Price Directional Vector Pull Arrow (avoid animate-pulse so rapid ticks don't strobe)
        if (bannerMicroVector) {
            const nextVectorHtml = drift > 0.10
                ? `<span class="inline-flex items-center gap-1 text-[10px] font-black text-emerald-300"><span>▲ PULLING UP</span> <span class="font-mono">(+${drift.toFixed(2)} pts)</span></span>`
                : (drift < -0.10
                    ? `<span class="inline-flex items-center gap-1 text-[10px] font-black text-rose-300"><span>▼ PULLING DOWN</span> <span class="font-mono">(${drift.toFixed(2)} pts)</span></span>`
                    : `<span class="text-[10px] font-bold text-slate-400">➔ BALANCED (±0.00)</span>`);
            if (bannerMicroVector._lastHtml !== nextVectorHtml) {
                bannerMicroVector.innerHTML = nextVectorHtml;
                bannerMicroVector._lastHtml = nextVectorHtml;
            }
        }

        // 2. Identify Point of Control (POC Anchor - Heaviest resting volume level)
        let pocSide = null;
        let pocIndex = -1;
        let maxBookQty = 0;

        bids.forEach((b, idx) => {
            if (b && b.qty > maxBookQty) {
                maxBookQty = b.qty;
                pocSide = 'BID';
                pocIndex = idx;
            }
        });

        asks.forEach((a, idx) => {
            if (a && a.qty > maxBookQty) {
                maxBookQty = a.qty;
                pocSide = 'ASK';
                pocIndex = idx;
            }
        });

        // 1.b Update Dynamic Single-Line Header VPOC & POC Badges (Prefix B/A with Green/Red)
        const domHeaderVpoc = document.getElementById('dom-header-vpoc');
        if (domHeaderVpoc) {
            const vp = state.depthData.vpoc;
            if (vp && vp.price > 0) {
                const volK = vp.volume >= 1000 ? `${(vp.volume / 1000).toFixed(1)}k` : vp.volume;
                const isBuyer = vp.isSupport || vp.price <= ltp;
                const pfx = isBuyer ? 'B' : 'A';
                const pfxClass = isBuyer ? 'text-emerald-400 font-black' : 'text-rose-400 font-black';
                const pillBorder = isBuyer ? 'border-emerald-500/50 bg-emerald-950/40 text-emerald-300' : 'border-rose-500/50 bg-rose-950/40 text-rose-300';
                domHeaderVpoc.className = `px-1.5 py-0.5 rounded font-mono font-black text-[9.5px] border ${pillBorder} whitespace-nowrap shadow-xs`;
                domHeaderVpoc.innerHTML = `🎯 VPOC: <span class="${pfxClass}">${pfx}</span> ₹${vp.price.toFixed(2)} <span class="text-slate-400 text-[8.5px]">(${volK})</span>`;
                domHeaderVpoc.title = `Volume POC: ${isBuyer ? 'Buyer Dominated Support (B)' : 'Seller Trap Resistance (A)'} at ₹${vp.price.toFixed(2)} (${vp.volume.toLocaleString()} executed volume)`;
            } else {
                domHeaderVpoc.className = 'px-1.5 py-0.5 rounded bg-slate-950 border border-slate-800 text-slate-500 font-mono text-[9.5px] whitespace-nowrap';
                domHeaderVpoc.innerHTML = `🎯 VPOC: --`;
            }
        }

        const domHeaderPoc = document.getElementById('dom-header-poc');
        if (domHeaderPoc) {
            if (pocSide && pocIndex >= 0) {
                const pocPrice = pocSide === 'BID' ? bids[pocIndex]?.price : asks[pocIndex]?.price;
                const pocQtyK = maxBookQty >= 1000 ? `${(maxBookQty / 1000).toFixed(1)}k` : maxBookQty;
                const isBid = pocSide === 'BID';
                const pfx = isBid ? 'B' : 'A';
                const pfxClass = isBid ? 'text-emerald-400 font-black' : 'text-rose-400 font-black';
                const pillBorder = isBid ? 'border-emerald-500/50 bg-emerald-950/40 text-emerald-300' : 'border-rose-500/50 bg-rose-950/40 text-rose-300';
                domHeaderPoc.className = `px-1.5 py-0.5 rounded font-mono font-black text-[9.5px] border ${pillBorder} whitespace-nowrap shadow-xs`;
                domHeaderPoc.innerHTML = `👑 POC: <span class="${pfxClass}">${pfx}</span> ₹${pocPrice ? pocPrice.toFixed(2) : '--'} <span class="text-slate-400 text-[8.5px]">(${pocQtyK})</span>`;
                domHeaderPoc.title = `Order Book POC: Heaviest Limit Order Wall on ${isBid ? 'Bid Side (B)' : 'Ask Side (A)'} at ₹${pocPrice ? pocPrice.toFixed(2) : '--'} (${maxBookQty.toLocaleString()} resting orders)`;
            } else {
                domHeaderPoc.className = 'px-1.5 py-0.5 rounded bg-slate-950 border border-slate-800 text-slate-500 font-mono text-[9.5px] whitespace-nowrap';
                domHeaderPoc.innerHTML = `👑 POC: --`;
            }
        }

        const maxQty = Math.max(
            ...bids.map(b => b.qty),
            ...asks.map(a => a.qty),
            1000
        );

        const levels = Math.max(bids.length, asks.length, 30);

        // Build persistent DOM row & LTP divider nodes once to eliminate innerHTML teardown flicker
        if (!container._domRows || container._domLevelCount !== levels) {
            const frag = document.createDocumentFragment();
            const rows = [];

            for (let idx = 0; idx < levels; idx++) {
                const rowEl = document.createElement('div');
                rowEl.className = 'grid grid-cols-12 gap-1 items-center py-0.5 px-1.5 rounded text-[11px] relative min-h-[24px] whitespace-nowrap';

                const orderBidEl = document.createElement('div');
                orderBidEl.className = 'col-span-2 text-left text-[11px] overflow-hidden whitespace-nowrap';

                const bidQtyWrapEl = document.createElement('div');
                bidQtyWrapEl.className = 'col-span-2 text-right relative pr-1.5 text-xs overflow-hidden whitespace-nowrap';
                const bidFillEl = document.createElement('div');
                bidFillEl.className = 'absolute right-0 top-0 bottom-0 bg-emerald-500/20 rounded-l';
                const bidQtyEl = document.createElement('span');
                bidQtyEl.className = 'relative z-10';
                bidQtyWrapEl.appendChild(bidFillEl);
                bidQtyWrapEl.appendChild(bidQtyEl);

                const bidPriceEl = document.createElement('div');
                bidPriceEl.className = 'col-span-2 text-right font-mono font-black text-emerald-400 text-sm sm:text-[15px] leading-tight whitespace-nowrap';

                const askPriceEl = document.createElement('div');
                askPriceEl.className = 'col-span-2 text-left font-mono font-black text-rose-400 text-sm sm:text-[15px] leading-tight pl-1.5 whitespace-nowrap';

                const askQtyWrapEl = document.createElement('div');
                askQtyWrapEl.className = 'col-span-2 text-left relative pl-1.5 text-xs overflow-hidden whitespace-nowrap';
                const askFillEl = document.createElement('div');
                askFillEl.className = 'absolute left-0 top-0 bottom-0 bg-rose-500/20 rounded-r';
                const askQtyEl = document.createElement('span');
                askQtyEl.className = 'relative z-10';
                askQtyWrapEl.appendChild(askFillEl);
                askQtyWrapEl.appendChild(askQtyEl);

                const orderAskEl = document.createElement('div');
                orderAskEl.className = 'col-span-2 text-right text-[11px] overflow-hidden whitespace-nowrap';

                rowEl.appendChild(orderBidEl);
                rowEl.appendChild(bidQtyWrapEl);
                rowEl.appendChild(bidPriceEl);
                rowEl.appendChild(askPriceEl);
                rowEl.appendChild(askQtyWrapEl);
                rowEl.appendChild(orderAskEl);
                frag.appendChild(rowEl);

                rows.push({
                    el: rowEl,
                    orderBidEl,
                    bidQtyWrapEl,
                    bidFillEl,
                    bidQtyEl,
                    bidPriceEl,
                    askPriceEl,
                    askQtyWrapEl,
                    askFillEl,
                    askQtyEl,
                    orderAskEl,
                    cache: {}
                });

                if (idx === 0) {
                    const divEl = document.createElement('div');
                    divEl.className = 'my-0.5 py-1.5 px-2.5 rounded bg-amber-500/15 border-y border-amber-400/60 flex items-center justify-between gap-2 text-[11px] font-black text-amber-300 shadow-sm whitespace-nowrap overflow-hidden hidden';
                    divEl.innerHTML = `
                        <div class="flex items-center gap-1.5 min-w-0">
                            <span class="h-1.5 w-1.5 rounded-full bg-amber-400 animate-ping shrink-0"></span>
                            <span class="text-[10px] sm:text-[11px] tracking-wide truncate">◄ CURRENT LTP:</span>
                            <span data-dom-ltp class="text-white bg-slate-900 px-2 py-0.5 rounded font-mono text-sm sm:text-base font-black border border-amber-400/50 shrink-0">₹--</span>
                        </div>
                        <div class="flex items-center gap-2.5 text-[10px] sm:text-[11px] text-slate-300 font-mono shrink-0">
                            <span class="flex items-baseline gap-1">
                                <span class="text-slate-400 font-sans text-[10px] font-bold">Spread:</span>
                                <strong data-dom-spread class="text-white text-xs sm:text-sm font-black">0.00</strong>
                                <span class="text-[9px] text-slate-400">pts</span>
                            </span>
                            <span class="text-slate-600">|</span>
                            <span data-dom-pull-wrap class="flex items-baseline gap-1 text-slate-400 font-bold">
                                <span class="font-sans text-[10px] opacity-85">Pull:</span>
                                <strong data-dom-pull-val class="text-xs sm:text-sm font-black">0.00</strong>
                                <span class="text-[9px] opacity-80">pts</span>
                                <span data-dom-pull-icon class="text-xs font-black">⏸️</span>
                            </span>
                        </div>
                    `;
                    frag.appendChild(divEl);
                    container._ltpDivider = {
                        el: divEl,
                        ltpEl: divEl.querySelector('[data-dom-ltp]'),
                        spreadEl: divEl.querySelector('[data-dom-spread]'),
                        pullWrapEl: divEl.querySelector('[data-dom-pull-wrap]'),
                        pullValEl: divEl.querySelector('[data-dom-pull-val]'),
                        pullIconEl: divEl.querySelector('[data-dom-pull-icon]'),
                        cache: {}
                    };
                }
            }

            container.textContent = '';
            container.appendChild(frag);
            container._domRows = rows;
            container._domLevelCount = levels;
        }

        let totalBidSum = 0;
        let totalAskSum = 0;

        for (let i = 0; i < levels; i++) {
            const b = bids[i] || null;
            const a = asks[i] || null;

            if (b) totalBidSum += b.qty;
            if (a) totalAskSum += a.qty;

            const bidPct = b ? Math.min(100, (b.qty / maxQty) * 100) : 0;
            const askPct = a ? Math.min(100, (a.qty / maxQty) * 100) : 0;

            // 1. Single Level Block Check (User threshold)
            const isBidBlock = alertSettings.enableBlock && b && (b.qty >= alertSettings.singleThreshold);
            const isAskBlock = alertSettings.enableBlock && a && (a.qty >= alertSettings.singleThreshold);

            // 2. Consecutive Stack Check (User setting)
            const isBidInStack = alertSettings.enableStack && bidStack && bidStack.levels.some(x => x.index === i);
            const isAskInStack = alertSettings.enableStack && askStack && askStack.levels.some(x => x.index === i);

            // 3. Point of Control (POC Anchor) Check
            const isBidPoc = (pocSide === 'BID' && pocIndex === i && maxBookQty >= 1200);
            const isAskPoc = (pocSide === 'ASK' && pocIndex === i && maxBookQty >= 1200);

            // 3B. Session Executed Volume Point of Control (VPOC - Max Executed Trade Level)
            const vpPrice = state.depthData.vpoc?.price || 0;
            const isBidVpoc = b && vpPrice > 0 && Math.abs(b.price - vpPrice) < 0.03;
            const isAskVpoc = a && vpPrice > 0 && Math.abs(a.price - vpPrice) < 0.03;
            const isVpocRow = isBidVpoc || isAskVpoc;

            // 3C. Active Iceberg (with Phase-1 Probability Score 0-100%) & Single-Order Wall Checks
            const bidIceScore = (b && window.phase1MicroEngine) ? window.phase1MicroEngine.getIcebergScore('BID', b.price) : 0;
            const askIceScore = (a && window.phase1MicroEngine) ? window.phase1MicroEngine.getIcebergScore('ASK', a.price) : 0;
            const isBidIceberg = !!(alertSettings.enableStealthRadar !== false && b && (window.stealthRadarState?.activeIcebergs?.has(`BID_${b.price.toFixed(2)}`) || bidIceScore >= 60));
            const isAskIceberg = !!(alertSettings.enableStealthRadar !== false && a && (window.stealthRadarState?.activeIcebergs?.has(`ASK_${a.price.toFixed(2)}`) || askIceScore >= 60));
            const bidIceLabel = bidIceScore >= 35 ? `🧊 ${bidIceScore}%` : '🧊 ICE';
            const askIceLabel = askIceScore >= 35 ? `🧊 ${askIceScore}%` : '🧊 ICE';
            const spoofMin = alertSettings.spoofMinQty || 3000;
            const isBidSingleWall = !!(alertSettings.enableStealthRadar !== false && b && (b.orders || 1) === 1 && b.qty >= spoofMin);
            const isAskSingleWall = !!(alertSettings.enableStealthRadar !== false && a && (a.orders || 1) === 1 && a.qty >= spoofMin);

            // 4. LTP Row Check
            const isNearLtp = (b && Math.abs(b.price - ltp) < 0.05) || (a && Math.abs(a.price - ltp) < 0.05);

            // Dynamic Row Classes (no CSS transition to prevent mid-fade flicker on live ticks)
            let rowClasses = "grid grid-cols-12 gap-1 items-center py-0.5 px-1.5 rounded text-[11px] relative min-h-[24px] whitespace-nowrap ";
            if (isNearLtp) {
                rowClasses += "bg-amber-500/20 ring-1 ring-amber-400 font-bold ";
            } else if (isVpocRow) {
                rowClasses += "bg-gradient-to-r from-amber-500/15 via-yellow-500/25 to-amber-500/15 ring-1 ring-amber-400/90 shadow-[0_0_10px_rgba(245,158,11,0.25)] ";
            } else if (isBidInStack) {
                rowClasses += "bg-emerald-950/60 border-l-4 border-emerald-400 shadow-[inset_0_0_10px_rgba(16,185,129,0.25)] ";
            } else if (isAskInStack) {
                rowClasses += "bg-rose-950/60 border-r-4 border-rose-400 shadow-[inset_0_0_10px_rgba(244,63,94,0.25)] ";
            } else if (isBidPoc || isAskPoc) {
                rowClasses += "bg-fuchsia-950/30 ring-1 ring-fuchsia-500/50 ";
            } else if (i % 2 === 0) {
                rowClasses += "bg-slate-950/40 hover:bg-slate-800/60 ";
            } else {
                rowClasses += "hover:bg-slate-800/60 ";
            }

            // Heatmap Bar Styling
            let bidFillClass = 'bg-emerald-500/20';
            if (b && b.qty >= 3000) {
                bidFillClass = 'bg-gradient-to-r from-emerald-500/60 via-emerald-400/40 to-emerald-300/30 shadow-[0_0_8px_rgba(16,185,129,0.35)]';
            } else if (b && b.qty >= 1500) {
                bidFillClass = 'bg-gradient-to-r from-emerald-500/35 to-emerald-400/25';
            }

            let askFillClass = 'bg-rose-500/20';
            if (a && a.qty >= 3000) {
                askFillClass = 'bg-gradient-to-r from-rose-500/60 via-rose-400/40 to-rose-300/30 shadow-[0_0_8px_rgba(244,63,94,0.35)]';
            } else if (a && a.qty >= 1500) {
                askFillClass = 'bg-gradient-to-r from-rose-500/35 to-rose-400/25';
            }

            // High-Impact Quantity Content & Badges (no animate-pulse to avoid strobe on rapid ticks)
            let bidQtyHtml = '';
            if (b) {
                if (isBidBlock && isBidInStack) {
                    bidQtyHtml = `<span class="inline-flex items-center gap-0.5 px-1.5 py-0.2 rounded bg-gradient-to-r from-amber-500/30 to-emerald-500/30 border border-amber-400 text-amber-200 font-black font-mono text-[10.5px] shadow-[0_0_10px_rgba(251,191,36,0.6)]"><span>⚡🌊</span><span>${b.qty.toLocaleString()}</span></span>`;
                } else if (isBidInStack) {
                    bidQtyHtml = `<span class="inline-flex items-center gap-0.5 px-1.5 py-0.2 rounded bg-emerald-500/25 border border-emerald-400 text-emerald-200 font-black font-mono text-[10.5px] shadow-[0_0_8px_rgba(52,211,153,0.5)]"><span>🌊</span><span>${b.qty.toLocaleString()}</span></span>`;
                } else if (isBidBlock) {
                    bidQtyHtml = `<span class="inline-flex items-center gap-0.5 px-1.5 py-0.2 rounded bg-amber-500/25 border border-amber-400 text-amber-300 font-black font-mono text-[10.5px] shadow-[0_0_8px_rgba(251,191,36,0.5)]"><span>⚡</span><span>${b.qty.toLocaleString()}</span></span>`;
                } else {
                    bidQtyHtml = `<span class="font-mono font-bold text-slate-100">${b.qty.toLocaleString()}</span>`;
                }
            } else {
                bidQtyHtml = `<span class="text-slate-600">-</span>`;
            }

            let askQtyHtml = '';
            if (a) {
                if (isAskBlock && isAskInStack) {
                    askQtyHtml = `<span class="inline-flex items-center gap-0.5 px-1.5 py-0.2 rounded bg-gradient-to-r from-rose-500/30 to-amber-500/30 border border-amber-400 text-amber-200 font-black font-mono text-[10.5px] shadow-[0_0_10px_rgba(251,191,36,0.6)]"><span>⚡🌊</span><span>${a.qty.toLocaleString()}</span></span>`;
                } else if (isAskInStack) {
                    askQtyHtml = `<span class="inline-flex items-center gap-0.5 px-1.5 py-0.2 rounded bg-rose-500/25 border border-rose-400 text-rose-200 font-black font-mono text-[10.5px] shadow-[0_0_8px_rgba(244,63,94,0.5)]"><span>🌊</span><span>${a.qty.toLocaleString()}</span></span>`;
                } else if (isAskBlock) {
                    askQtyHtml = `<span class="inline-flex items-center gap-0.5 px-1.5 py-0.2 rounded bg-amber-500/25 border border-amber-400 text-amber-300 font-black font-mono text-[10.5px] shadow-[0_0_8px_rgba(251,191,36,0.5)]"><span>⚡</span><span>${a.qty.toLocaleString()}</span></span>`;
                } else {
                    askQtyHtml = `<span class="font-mono font-bold text-slate-100">${a.qty.toLocaleString()}</span>`;
                }
            } else {
                askQtyHtml = `<span class="text-slate-600">-</span>`;
            }

            // Orders Column Content with Stack Pills, POC Anchor, VPOC & Iceberg Probability/Single-Order Badges
            let bidOrderHtml = b ? `<div class="flex items-center gap-1 whitespace-nowrap">${isBidIceberg ? `<span class="px-1 py-0.2 rounded text-[7px] font-black bg-cyan-500/25 text-cyan-300 border border-cyan-400/60 uppercase tracking-tighter" title="Iceberg Reload Probability: ${bidIceScore}%">${bidIceLabel}</span>` : ''}${isBidVpoc ? `<span class="px-1 py-0.2 rounded text-[7px] font-black bg-gradient-to-r from-amber-400 to-yellow-400 text-slate-950 uppercase tracking-tighter shadow-xs" title="Session Executed VPOC (${state.depthData.vpoc.volume.toLocaleString()} Vol · ${state.depthData.vpoc.isSupport ? 'Absorption Support' : 'Overhead Trap'})">🎯 VPOC</span>` : ''}${isBidPoc ? '<span class="px-1 py-0.2 rounded text-[7px] font-black bg-fuchsia-500 text-white uppercase tracking-tighter shadow-xs" title="Point of Control (Resting Anchor)">👑 POC</span>' : ''}${isBidInStack ? '<span class="px-1 py-0.2 rounded text-[7.5px] font-black bg-emerald-500 text-slate-950 uppercase tracking-tighter shadow-xs">STACK</span>' : ''}<span class="${isBidSingleWall ? 'text-amber-300 font-black underline decoration-dotted' : (isBidInStack ? 'text-emerald-300 font-bold' : (isBidVpoc ? 'text-amber-300 font-black' : 'text-slate-400'))}" title="${isBidSingleWall ? 'Single-Order Heavy Wall (Watch for Spoof Pull)' : ''}">${b.orders || 1}</span></div>` : '-';

            let askOrderHtml = a ? `<div class="flex items-center justify-end gap-1 whitespace-nowrap"><span class="${isAskSingleWall ? 'text-amber-300 font-black underline decoration-dotted' : (isAskInStack ? 'text-rose-300 font-bold' : (isAskVpoc ? 'text-amber-300 font-black' : 'text-slate-400'))}" title="${isAskSingleWall ? 'Single-Order Heavy Wall (Watch for Spoof Pull)' : ''}">${a.orders || 1}</span>${isAskInStack ? '<span class="px-1 py-0.2 rounded text-[7.5px] font-black bg-rose-500 text-white uppercase tracking-tighter shadow-xs">STACK</span>' : ''}${isAskPoc ? '<span class="px-1 py-0.2 rounded text-[7px] font-black bg-fuchsia-500 text-white uppercase tracking-tighter shadow-xs" title="Point of Control (Resting Anchor)">👑 POC</span>' : ''}${isAskVpoc ? `<span class="px-1 py-0.2 rounded text-[7px] font-black bg-gradient-to-r from-amber-400 to-yellow-400 text-slate-950 uppercase tracking-tighter shadow-xs" title="Session Executed VPOC (${state.depthData.vpoc.volume.toLocaleString()} Vol · ${state.depthData.vpoc.isSupport ? 'Absorption Support' : 'Overhead Trap'})">🎯 VPOC</span>` : ''}${isAskIceberg ? `<span class="px-1 py-0.2 rounded text-[7px] font-black bg-cyan-500/25 text-cyan-300 border border-cyan-400/60 uppercase tracking-tighter" title="Iceberg Reload Probability: ${askIceScore}%">${askIceLabel}</span>` : ''}</div>` : '-';

            const r = container._domRows[i];
            const c = r.cache;

            if (c.rowClasses !== rowClasses) {
                r.el.className = rowClasses;
                c.rowClasses = rowClasses;
            }
            if (c.bidOrderHtml !== bidOrderHtml) {
                r.orderBidEl.innerHTML = bidOrderHtml;
                c.bidOrderHtml = bidOrderHtml;
            }

            const bidWrapClass = `col-span-2 text-right relative pr-1.5 text-xs overflow-hidden whitespace-nowrap ${isBidBlock && !isBidInStack ? 'ring-1 ring-amber-400/60 bg-amber-500/10 rounded' : ''}`;
            if (c.bidWrapClass !== bidWrapClass) {
                r.bidQtyWrapEl.className = bidWrapClass;
                c.bidWrapClass = bidWrapClass;
            }

            const bidFillFullClass = `absolute right-0 top-0 bottom-0 ${bidFillClass} rounded-l ${isBidBlock ? 'border-r-2 border-amber-400' : ''}`;
            if (c.bidFillFullClass !== bidFillFullClass) {
                r.bidFillEl.className = bidFillFullClass;
                c.bidFillFullClass = bidFillFullClass;
            }

            const bidWidth = `${bidPct.toFixed(1)}%`;
            if (c.bidWidth !== bidWidth) {
                r.bidFillEl.style.width = bidWidth;
                c.bidWidth = bidWidth;
            }

            if (c.bidQtyHtml !== bidQtyHtml) {
                r.bidQtyEl.innerHTML = bidQtyHtml;
                c.bidQtyHtml = bidQtyHtml;
            }

            const bidPriceText = b ? b.price.toFixed(2) : '-';
            if (c.bidPriceText !== bidPriceText) {
                r.bidPriceEl.textContent = bidPriceText;
                c.bidPriceText = bidPriceText;
            }

            const askPriceText = a ? a.price.toFixed(2) : '-';
            if (c.askPriceText !== askPriceText) {
                r.askPriceEl.textContent = askPriceText;
                c.askPriceText = askPriceText;
            }

            const askWrapClass = `col-span-2 text-left relative pl-1.5 text-xs overflow-hidden whitespace-nowrap ${isAskBlock && !isAskInStack ? 'ring-1 ring-amber-400/60 bg-amber-500/10 rounded' : ''}`;
            if (c.askWrapClass !== askWrapClass) {
                r.askQtyWrapEl.className = askWrapClass;
                c.askWrapClass = askWrapClass;
            }

            const askFillFullClass = `absolute left-0 top-0 bottom-0 ${askFillClass} rounded-r ${isAskBlock ? 'border-l-2 border-amber-400' : ''}`;
            if (c.askFillFullClass !== askFillFullClass) {
                r.askFillEl.className = askFillFullClass;
                c.askFillFullClass = askFillFullClass;
            }

            const askWidth = `${askPct.toFixed(1)}%`;
            if (c.askWidth !== askWidth) {
                r.askFillEl.style.width = askWidth;
                c.askWidth = askWidth;
            }

            if (c.askQtyHtml !== askQtyHtml) {
                r.askQtyEl.innerHTML = askQtyHtml;
                c.askQtyHtml = askQtyHtml;
            }

            if (c.askOrderHtml !== askOrderHtml) {
                r.orderAskEl.innerHTML = askOrderHtml;
                c.askOrderHtml = askOrderHtml;
            }
        }

        // Update persistent LTP divider after Level 1 without recreating animate-ping dot
        const ltpDiv = container._ltpDivider;
        if (ltpDiv) {
            const showDiv = ltp > 0;
            if (ltpDiv.cache.showDiv !== showDiv) {
                ltpDiv.el.classList.toggle('hidden', !showDiv);
                ltpDiv.cache.showDiv = showDiv;
            }
            if (showDiv) {
                const ltpStr = `₹${ltp.toFixed(2)}`;
                if (ltpDiv.cache.ltpStr !== ltpStr) {
                    ltpDiv.ltpEl.textContent = ltpStr;
                    ltpDiv.cache.ltpStr = ltpStr;
                }
                const spreadStr = spread.toFixed(2);
                if (ltpDiv.cache.spreadStr !== spreadStr) {
                    ltpDiv.spreadEl.textContent = spreadStr;
                    ltpDiv.cache.spreadStr = spreadStr;
                }
                const pullClass = `flex items-baseline gap-1 ${drift > 0.1 ? 'text-emerald-400' : (drift < -0.1 ? 'text-rose-400' : 'text-slate-400')} font-bold`;
                if (ltpDiv.cache.pullClass !== pullClass) {
                    ltpDiv.pullWrapEl.className = pullClass;
                    ltpDiv.cache.pullClass = pullClass;
                }
                const pullValStr = `${drift > 0 ? '+' : ''}${drift.toFixed(2)}`;
                if (ltpDiv.cache.pullValStr !== pullValStr) {
                    ltpDiv.pullValEl.textContent = pullValStr;
                    ltpDiv.cache.pullValStr = pullValStr;
                }
                const pullIcon = drift > 0.1 ? '▲' : (drift < -0.1 ? '▼' : '⏸️');
                if (ltpDiv.cache.pullIcon !== pullIcon) {
                    ltpDiv.pullIconEl.textContent = pullIcon;
                    ltpDiv.cache.pullIcon = pullIcon;
                }
            }
        }

        const bidTotEl = document.getElementById('val-total-bid-depth');
        const askTotEl = document.getElementById('val-total-ask-depth');
        if (bidTotEl) bidTotEl.textContent = totalBidSum.toLocaleString();
        if (askTotEl) askTotEl.textContent = totalAskSum.toLocaleString();

        if (typeof evaluateStealthWalls === 'function') {
            evaluateStealthWalls(bids, asks, ltp);
        }
    }

    // ── 13. UPDATE MICROSTRUCTURE UI & FORMULA TRACES ──
    function updateMicrostructureUI() {
        const d = state.depthData;

        const targetLtpEl = document.getElementById('val-target-ltp');
        const spreadEl = document.getElementById('val-spread');
        const atpEl = document.getElementById('val-atp');
        const ratioEl = document.getElementById('val-ratio-tbq-tsq');

        if (targetLtpEl) targetLtpEl.textContent = `₹${d.ltp.toFixed(2)}`;
        if (spreadEl) spreadEl.textContent = d.spread.toFixed(2);
        if (atpEl) atpEl.textContent = d.atp > 0 ? `₹${d.atp.toFixed(2)}` : `₹${d.midPrice.toFixed(2)}`;
        
        if (ratioEl) {
            const ratio = d.tsq > 0 ? (d.tbq / d.tsq).toFixed(2) : '1.00';
            ratioEl.textContent = `${ratio}x`;
            ratioEl.className = ratio >= 1.2 ? 'font-black text-emerald-400 text-xs' : (ratio <= 0.8 ? 'font-black text-rose-400 text-xs' : 'font-black text-slate-300 text-xs');
        }

        updateObiBar('5', d.obi5);
        updateObiBar('10', d.obi10);
        updateObiBar('30', d.obi30);

        const midPriceEl = document.getElementById('val-mid-price');
        const microPriceEl = document.getElementById('val-micro-price');
        const sideLtpEl = document.getElementById('val-side-ltp');
        const microDivEl = document.getElementById('val-micro-divergence');

        if (midPriceEl) midPriceEl.textContent = `₹${d.midPrice.toFixed(2)}`;
        if (microPriceEl) microPriceEl.textContent = `₹${d.microPrice.toFixed(2)}`;
        if (sideLtpEl) sideLtpEl.textContent = `₹${d.ltp.toFixed(2)}`;

        const div = parseFloat((d.microPrice - d.ltp).toFixed(2));
        if (microDivEl) {
            microDivEl.textContent = `${div >= 0 ? '+' : ''}${div.toFixed(2)} pts`;
            microDivEl.className = div > 0.1 ? 'text-[10px] font-bold text-emerald-400 font-mono' : (div < -0.1 ? 'text-[10px] font-bold text-rose-400 font-mono' : 'text-[10px] font-bold text-slate-400 font-mono');
        }

        const traceNum = document.getElementById('trace-obi-numerator');
        const traceDen = document.getElementById('trace-obi-denominator');
        const traceRaw = document.getElementById('trace-obi-raw');
        const traceFin = document.getElementById('trace-obi-final');

        let sumB30 = d.bids.slice(0, 30).reduce((a, b) => a + b.qty, 0);
        let sumA30 = d.asks.slice(0, 30).reduce((a, b) => a + b.qty, 0);

        if (traceNum) traceNum.textContent = (sumB30 - sumA30).toLocaleString();
        if (traceDen) traceDen.textContent = (sumB30 + sumA30).toLocaleString();
        if (traceRaw) traceRaw.textContent = (sumB30 + sumA30 > 0 ? (sumB30 - sumA30) / (sumB30 + sumA30) : 0).toFixed(3);
        if (traceFin) traceFin.textContent = `${d.obi30}%`;

        renderLiquidityWallsUI();
        renderCvdUI();
        renderBookSlopeUI();
        renderTapeMechanicsCapsule();
        if (typeof renderPdAnchorsUI === 'function') {
            renderPdAnchorsUI(d.ltp);
        }
        if (typeof renderTodayClustersUI === 'function') {
            renderTodayClustersUI(d.ltp);
        }
    }

    // ── HIDDEN & FAKE LIQUIDITY RADAR ENGINE (ICEBERG, SPOOF PULLS, STEALTH SLICING) ──
    const STEALTH_RADAR_STORAGE_KEY = 'of_stealth_radar_alerts_{{ $workingDate }}';
    let savedStealthAlerts = [];
    try {
        const rawSaved = localStorage.getItem(STEALTH_RADAR_STORAGE_KEY);
        if (rawSaved) {
            const parsed = JSON.parse(rawSaved);
            if (Array.isArray(parsed)) savedStealthAlerts = parsed;
        }
    } catch (e) {}

    window.stealthRadarState = {
        alerts: savedStealthAlerts,
        cooldowns: {},
        priceVol: {},
        watchedWalls: {},
        activeIcebergs: new Set(),
        spoofCount: 0,
        lastSlicingCandle: null
    };

    function saveStealthAlertsToStorage() {
        try {
            localStorage.setItem(STEALTH_RADAR_STORAGE_KEY, JSON.stringify((window.stealthRadarState?.alerts || []).slice(0, 200)));
        } catch (e) {}
    }

    async function loadStealthAlertsFromDb() {
        try {
            const res = await fetch(`/api/order-flow/liquidity-alerts?date={{ $workingDate }}`, {
                headers: { 'Accept': 'application/json' }
            });
            if (!res.ok) return;
            const data = await res.json();
            if (data && data.success && Array.isArray(data.alerts)) {
                window.stealthRadarState.alerts = data.alerts;
                saveStealthAlertsToStorage();
                renderStealthRadarPanel();
            }
        } catch (e) {
            console.warn('Failed to load DB liquidity alerts:', e);
        }
    }

    function persistStealthAlertToDb(alertObj) {
        try {
            const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
            fetch('/api/order-flow/liquidity-alerts', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrf
                },
                body: JSON.stringify({
                    date: '{{ $workingDate }}',
                    ...alertObj
                })
            }).catch(() => {});
        } catch (e) {}
    }

    function pushStealthAlert(type, side, title, detail, price = null) {
        if (alertSettings.enableStealthRadar === false) return;
        const st = window.stealthRadarState;
        const cdKey = `${type}_${side}_${price !== null ? price : title}`;
        const now = Date.now();
        if (st.cooldowns[cdKey] && (now - st.cooldowns[cdKey]) < 45000) return;
        st.cooldowns[cdKey] = now;

        const nowDt = new Date();
        const timeStr = nowDt.toLocaleTimeString('en-IN', { hour12: false, hour: '2-digit', minute: '2-digit', second: '2-digit' });
        const bucketTime = `${String(nowDt.getHours()).padStart(2, '0')}:${String(Math.floor(nowDt.getMinutes() / 5) * 5).padStart(2, '0')}`;
        const alertObj = { type, side, price, title, detail, time: timeStr, bucketTime };
        st.alerts.unshift(alertObj);
        if (st.alerts.length > 200) st.alerts.pop();
        saveStealthAlertsToStorage();
        persistStealthAlertToDb(alertObj);
        renderStealthRadarPanel();
    }

    function clearStealthRadarAlerts() {
        const st = window.stealthRadarState;
        st.alerts = [];
        st.spoofCount = 0;
        st.activeIcebergs.clear();
        saveStealthAlertsToStorage();
        try {
            const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
            fetch(`/api/order-flow/liquidity-alerts?date={{ $workingDate }}`, {
                method: 'DELETE',
                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf }
            }).catch(() => {});
        } catch (e) {}
        renderStealthRadarPanel();
    }
    window.clearStealthRadarAlerts = clearStealthRadarAlerts;
    loadStealthAlertsFromDb();

    function getStealthAlertsForBucket(bucketTime) {
        const alerts = window.stealthRadarState?.alerts || [];
        return alerts.filter(a => a.bucketTime === bucketTime || String(a.time || '').slice(0, 5) === bucketTime);
    }

    function renderStealthRadarPanel() {
        const badgeEl = document.getElementById('stealth-radar-badge');
        const st = window.stealthRadarState;

        if (badgeEl) {
            if (alertSettings.enableStealthRadar === false) {
                badgeEl.textContent = 'RADAR: OFF';
                badgeEl.className = 'px-1.5 py-0.5 rounded text-[8px] font-mono font-black bg-slate-950 text-slate-500 border border-slate-800';
            } else if (st.alerts.length > 0) {
                badgeEl.textContent = `RADAR: ${st.alerts.length} ALERT${st.alerts.length > 1 ? 'S' : ''}`;
                badgeEl.className = 'px-1.5 py-0.5 rounded text-[8px] font-mono font-black bg-amber-500/20 text-amber-300 border border-amber-500/40 animate-pulse';
            } else {
                badgeEl.textContent = 'RADAR: SCANNING';
                badgeEl.className = 'px-1.5 py-0.5 rounded text-[8px] font-mono font-black bg-emerald-950/60 text-emerald-300 border border-emerald-500/40';
            }
        }

        if (typeof render5mEventsTable === 'function' && typeof v5mState !== 'undefined' && v5mState?.data?.buckets) {
            render5mEventsTable();
        }
    }

    function trackStealthTrade(side, price, qty) {
        if (alertSettings.enableStealthRadar === false || !price || qty <= 0) return;
        const st = window.stealthRadarState;
        const pKey = Number(price).toFixed(2);
        const now = Date.now();
        if (!st.priceVol[pKey] || (now - st.priceVol[pKey].lastTs) > 120000) {
            st.priceVol[pKey] = { buyVol: 0, sellVol: 0, lastTs: now };
        }
        const pv = st.priceVol[pKey];
        pv.lastTs = now;
        if (side === 'ASK') pv.buyVol += qty;
        else pv.sellVol += qty;

        const minTraded = alertSettings.icebergMinTraded || 2500;
        const maxBook = alertSettings.icebergMaxVisible || 325;
        const levels = side === 'ASK' ? (state.depthData?.asks || []) : (state.depthData?.bids || []);
        const match = levels.find(lv => Math.abs(lv.price - price) < 0.03);
        const tradedAtSide = side === 'ASK' ? pv.buyVol : pv.sellVol;

        if (match && match.qty > 0 && match.qty <= maxBook && tradedAtSide >= minTraded && tradedAtSide >= match.qty * 6) {
            st.activeIcebergs.add(`${side}_${pKey}`);
            const ratio = (tradedAtSide / match.qty).toFixed(1);
            pushStealthAlert(
                'ICEBERG',
                side,
                '🧊 ICEBERG RELOAD',
                `₹${pKey} · ${tradedAtSide.toLocaleString()} traded vs ${match.qty.toLocaleString()} visible (${ratio}x hidden)`,
                pKey
            );
        }
    }

    function pruneActiveIcebergs() {
        const st = window.stealthRadarState;
        if (!st || !st.activeIcebergs || st.activeIcebergs.size === 0) return;
        if (alertSettings.enableStealthRadar === false) {
            st.activeIcebergs.clear();
            return;
        }
        const now = Date.now();
        const minTraded = alertSettings.icebergMinTraded || 2500;
        const maxBook = alertSettings.icebergMaxVisible || 325;
        const bids = state.depthData?.bids || [];
        const asks = state.depthData?.asks || [];

        for (const key of Array.from(st.activeIcebergs)) {
            const sepIdx = key.indexOf('_');
            if (sepIdx === -1) {
                st.activeIcebergs.delete(key);
                continue;
            }
            const side = key.slice(0, sepIdx);
            const pKey = key.slice(sepIdx + 1);
            const price = parseFloat(pKey);
            const levels = side === 'ASK' ? asks : bids;
            const match = !isNaN(price) ? levels.find(lv => Math.abs(lv.price - price) < 0.03) : null;
            const pv = st.priceVol[pKey];
            const freshVol = !!(pv && (now - pv.lastTs) <= 120000);
            const tradedAtSide = freshVol ? (side === 'ASK' ? pv.buyVol : pv.sellVol) : 0;

            const stillValid = !!(
                match &&
                match.qty > 0 &&
                match.qty <= maxBook &&
                freshVol &&
                tradedAtSide >= minTraded &&
                tradedAtSide >= match.qty * 6
            );
            if (!stillValid) {
                st.activeIcebergs.delete(key);
            }
        }
    }

    function evaluateStealthWalls(bids, asks, ltp) {
        if (alertSettings.enableStealthRadar === false || !ltp) {
            if (window.stealthRadarState?.activeIcebergs) window.stealthRadarState.activeIcebergs.clear();
            return;
        }
        pruneActiveIcebergs();
        const st = window.stealthRadarState;
        const minWall = alertSettings.spoofMinQty || 3000;
        const now = Date.now();
        const currentMap = {};

        const scanSide = (arr, side) => {
            (arr || []).slice(0, 12).forEach(lv => {
                if (!lv || !lv.price) return;
                const key = `${side}_${lv.price.toFixed(2)}`;
                currentMap[key] = lv;
                if (lv.qty >= minWall && !st.watchedWalls[key]) {
                    const pv = st.priceVol[lv.price.toFixed(2)];
                    const tradedSnap = pv ? (side === 'ASK' ? pv.buyVol : pv.sellVol) : 0;
                    st.watchedWalls[key] = {
                        side,
                        price: lv.price,
                        qty: lv.qty,
                        orders: lv.orders || 1,
                        seenAt: now,
                        tradedAtSpawn: tradedSnap
                    };
                } else if (st.watchedWalls[key] && lv.qty > st.watchedWalls[key].qty) {
                    st.watchedWalls[key].qty = lv.qty;
                }
            });
        };
        scanSide(bids, 'BID');
        scanSide(asks, 'ASK');

        Object.keys(st.watchedWalls).forEach(key => {
            const w = st.watchedWalls[key];
            const cur = currentMap[key];
            const dropped = !cur || cur.qty < (w.qty * 0.2);
            if (!dropped) return;

            const ageMs = now - w.seenAt;
            const nearLtp = Math.abs(w.price - ltp) <= 6.0;
            const pv = st.priceVol[w.price.toFixed(2)];
            const curTraded = pv ? (w.side === 'ASK' ? pv.buyVol : pv.sellVol) : 0;
            const tradedDelta = Math.max(0, curTraded - (w.tradedAtSpawn || 0));

            if (ageMs >= 1500 && nearLtp && tradedDelta < (w.qty * 0.25)) {
                st.spoofCount += 1;
                pushStealthAlert(
                    'SPOOF',
                    w.side,
                    '👻 SPOOF WALL PULLED',
                    `₹${w.price.toFixed(2)} · ${w.qty.toLocaleString()} qty (${w.orders} ord) pulled · only ${tradedDelta.toLocaleString()} traded`,
                    w.price.toFixed(2)
                );
                const spoofScore = document.getElementById('wall-spoof-score');
                if (spoofScore) {
                    spoofScore.textContent = `${st.spoofCount} Spoof${st.spoofCount > 1 ? 's' : ''} Pulled`;
                    spoofScore.className = 'text-[10px] font-bold text-amber-400';
                }
            }
            delete st.watchedWalls[key];
        });
    }

    function evaluateStealthSlicing(buckets) {
        if (alertSettings.enableStealthRadar === false || !Array.isArray(buckets) || buckets.length === 0) return;
        const minTrades = alertSettings.stealthMinTrades || 80;
        const latest = buckets[buckets.length - 1];
        const totTrades = (latest.buy_trades || 0) + (latest.sell_trades || 0);
        const avgQty = totTrades > 0 ? Math.round((latest.total_qty || 0) / totTrades) : 0;
        const domRatio = Number(latest.dominance_ratio || 1);

        if (totTrades >= minTrades && avgQty > 0 && avgQty <= 130 && domRatio >= 2.0) {
            if (window.stealthRadarState.lastSlicingCandle !== latest.time) {
                window.stealthRadarState.lastSlicingCandle = latest.time;
                pushStealthAlert(
                    'SLICING',
                    latest.dominant_side || 'BUY',
                    '🥷 STEALTH ALGO SLICING',
                    `${latest.time} Candle · ${totTrades} trades @ ${avgQty} avg qty · ${domRatio.toFixed(2)}x ${latest.dominant_side}`,
                    latest.time
                );
            }
        }
    }

    // ── CUMULATIVE VOLUME DELTA (CVD) & DIVERGENCE DETECTION ──
    function updateCvdAndDivergence(deltaV, ltp, bestBid, bestAsk) {
        let tickDelta = 0;
        let isAskHit = false;
        let isBidHit = false;
        const tm = state.tapeMechanics;
        const timeStr = new Date().toLocaleTimeString('en-IN', { hour12: false, hour: '2-digit', minute: '2-digit', second: '2-digit' });

        if (deltaV > 0) {
            if (ltp >= bestAsk) {
                tickDelta = deltaV; // Aggressive Buyer hitting Ask (Lifting the Offer)
                isAskHit = true;
                tm.askHits = (tm.askHits || 0) + 1;
                tm.bidHits = Math.max(0, (tm.bidHits || 0) - 1);
                tm.recentAskVolume = (tm.recentAskVolume || 0) * 0.82 + deltaV;
                tm.recentBidVolume = (tm.recentBidVolume || 0) * 0.82;
                if (deltaV >= 500) recordTradedVolumePrint('ASK', ltp, deltaV, timeStr);
                trackStealthTrade('ASK', ltp, deltaV);
                if (window.phase1MicroEngine) window.phase1MicroEngine.onTrade('ASK', ltp, deltaV);
            } else if (ltp <= bestBid) {
                tickDelta = -deltaV; // Aggressive Seller hitting Bid (Hitting the Bid)
                isBidHit = true;
                tm.bidHits = (tm.bidHits || 0) + 1;
                tm.askHits = Math.max(0, (tm.askHits || 0) - 1);
                tm.recentBidVolume = (tm.recentBidVolume || 0) * 0.82 + deltaV;
                tm.recentAskVolume = (tm.recentAskVolume || 0) * 0.82;
                if (deltaV >= 500) recordTradedVolumePrint('BID', ltp, deltaV, timeStr);
                trackStealthTrade('BID', ltp, deltaV);
                if (window.phase1MicroEngine) window.phase1MicroEngine.onTrade('BID', ltp, deltaV);
            } else {
                const drift = state.depthData.microPrice - state.depthData.midPrice;
                if (drift > 0.02) {
                    tickDelta = Math.round(deltaV * 0.7);
                    tm.recentAskVolume = (tm.recentAskVolume || 0) * 0.85 + (deltaV * 0.7);
                    if (tickDelta >= 500) recordTradedVolumePrint('ASK', ltp, tickDelta, timeStr);
                } else if (drift < -0.02) {
                    tickDelta = -Math.round(deltaV * 0.7);
                    isBidHit = true;
                    tm.recentBidVolume = (tm.recentBidVolume || 0) * 0.85 + (deltaV * 0.7);
                    if (Math.abs(tickDelta) >= 500) recordTradedVolumePrint('BID', ltp, Math.abs(tickDelta), timeStr);
                } else {
                    tickDelta = Math.round((Math.random() - 0.5) * deltaV * 0.25);
                }
            }

            // ── CHECK HEAVY AGGRESSIVE MARKET ORDER ALERT (TAPE SWEEP) ──
            const mThresh = parseInt(alertSettings.marketOrderThreshold || 2000);
            if (alertSettings.enableMarketOrder && deltaV >= mThresh && deltaV < 2500000) {
                const moSide = (isAskHit || tickDelta > 0) ? 'BUY' : 'SELL';
                const moType = moSide === 'BUY' ? 'MARKET_BUY' : 'MARKET_SELL';
                const moKey = `MARKET_${moSide}_${ltp.toFixed(2)}_${deltaV}_${timeStr}`;

                if (state.lastLoggedMarketAlertKey !== moKey) {
                    state.lastLoggedMarketAlertKey = moKey;

                    state.activeMarketOrderAlert = {
                        type: moType,
                        side: moSide,
                        price: ltp,
                        qty: deltaV,
                        time: timeStr,
                        expiresAt: Date.now() + 8000
                    };

                    if (state.soundEnabled && alertSettings.soundEnabled && alertSettings.soundMarket !== false) {
                        playSynthesizedAlert(alertSettings.soundProfile || 'crystal', moSide);
                    }

                    recordAlertEvent({
                        type: moType,
                        side: moSide,
                        price: ltp,
                        quantity: deltaV,
                        title: moSide === 'BUY'
                            ? `💥 Heavy Market Buy: ${deltaV.toLocaleString()} Qty`
                            : `💥 Heavy Market Sell: ${deltaV.toLocaleString()} Qty`,
                        details: moSide === 'BUY'
                            ? `₹${ltp.toFixed(2)} (Aggressive Buyer Lifting Offer)`
                            : `₹${ltp.toFixed(2)} (Aggressive Seller Hitting Bid)`,
                        guidance: moSide === 'BUY'
                            ? '⚡ Direction: BULLISH TAPE SWEEP'
                            : '🩸 Direction: BEARISH TAPE SWEEP'
                    });
                }
            }
        }

        state.cvd.current += tickDelta;
        state.depthData.cvd = state.cvd.current;
        state.cvd.sessionHigh = Math.max(state.cvd.sessionHigh, state.cvd.current);
        state.cvd.sessionLow = Math.min(state.cvd.sessionLow, state.cvd.current);

        const nowTs = Date.now();

        state.cvd.history.push({
            time: timeStr,
            ts: nowTs,
            ltp: ltp,
            cvd: state.cvd.current,
            delta: tickDelta
        });

        if (state.cvd.history.length > 60) {
            state.cvd.history.shift();
        }

        // Automatic Delta Divergence Detector across swing window
        if (state.cvd.history.length >= 10) {
            const h = state.cvd.history;
            const recent = h[h.length - 1];
            const prevWindow = h.slice(0, h.length - 3);

            let prevMaxPrice = -Infinity, prevMaxCvd = -Infinity;
            let prevMinPrice = Infinity, prevMinCvd = Infinity;

            prevWindow.forEach(pt => {
                if (pt.ltp > prevMaxPrice) { prevMaxPrice = pt.ltp; prevMaxCvd = pt.cvd; }
                if (pt.ltp < prevMinPrice) { prevMinPrice = pt.ltp; prevMinCvd = pt.cvd; }
            });

            // 1. Bearish Divergence (Absorption at Highs: Price breaks higher but CVD fails)
            if (recent.ltp >= prevMaxPrice && recent.cvd < (prevMaxCvd - 300)) {
                state.cvd.divergence = 'BEARISH';
                state.cvd.divergenceText = '⚠️ BEARISH DIVERGENCE (Aggressive Buying Absorbed)';
                state.cvd.lastDivergenceTime = nowTs;
            }
            // 2. Bullish Divergence (Absorption at Lows: Price breaks lower but CVD holds)
            else if (recent.ltp <= prevMinPrice && recent.cvd > (prevMinCvd + 300)) {
                state.cvd.divergence = 'BULLISH';
                state.cvd.divergenceText = '🎯 BULLISH DIVERGENCE (Aggressive Selling Absorbed)';
                state.cvd.lastDivergenceTime = nowTs;
            }
            else if (nowTs - state.cvd.lastDivergenceTime < 12000) {
                // Keep active recent divergence for 12 seconds so trader can act
            } else {
                state.cvd.divergence = 'NONE';
                state.cvd.divergenceText = state.cvd.current >= 0 
                    ? '▲ Buyer Volume Dominating (In Sync)' 
                    : '▼ Seller Volume Dominating (In Sync)';
            }
        }

        // ── DYNAMIC TAPE MECHANICS DETERMINATION ──
        const askVol = tm.recentAskVolume || 0;
        const bidVol = tm.recentBidVolume || 0;
        const isBearDiv = (state.cvd.divergence === 'BEARISH');
        const isBullDiv = (state.cvd.divergence === 'BULLISH');
        const heavyAsk = state.depthData?.heavyAskBlock;
        const heavyBid = state.depthData?.heavyBidBlock;

        if (isBearDiv || (heavyAsk && askVol > bidVol * 1.4 && heavyAsk.level <= 3)) {
            tm.state = 'ASK_ABSORPTION';
            tm.label = '⚡ ASK ABSORPTION';
            tm.subtext = 'Aggressive Buys Absorbed by Passive Sellers';
            tm.color = 'amber';
        } else if (isBullDiv || (heavyBid && bidVol > askVol * 1.4 && heavyBid.level <= 3)) {
            tm.state = 'BID_ABSORPTION';
            tm.label = '🛡️ BID ABSORPTION';
            tm.subtext = 'Aggressive Sells Absorbed by Passive Buyers';
            tm.color = 'cyan';
        } else if (isAskHit || askVol > Math.max(300, bidVol * 1.25) || tm.askHits >= 2) {
            tm.state = 'LIFTING_OFFER';
            tm.label = '🟢 LIFTING THE OFFER';
            tm.subtext = 'Aggressive Market Buying @ Ask (+Delta)';
            tm.color = 'emerald';
        } else if (isBidHit || bidVol > Math.max(300, askVol * 1.25) || tm.bidHits >= 2) {
            tm.state = 'HITTING_BID';
            tm.label = '🔴 HITTING THE BID';
            tm.subtext = 'Aggressive Market Selling @ Bid (-Delta)';
            tm.color = 'rose';
        } else {
            tm.state = 'BALANCED';
            tm.label = '⚖️ BALANCED AUCTION';
            tm.subtext = 'Equilibrium at Mid-Price';
            tm.color = 'slate';
        }
    }

    // ── ORDER BOOK SLOPE & CURVATURE ASYMMETRY CALCULATION ──
    function calculateBookSlope(bids, asks, ltp) {
        if (!bids.length || !asks.length || !ltp) return;

        // Near Book Slope (Top 5 levels)
        let cumBid5 = 0;
        const nBid5 = Math.min(5, bids.length);
        for (let i = 0; i < nBid5; i++) cumBid5 += bids[i].qty;
        const distBid5 = Math.max(0.10, ltp - bids[nBid5 - 1].price);
        const bidSlopeNear = Math.round(cumBid5 / distBid5);

        let cumAsk5 = 0;
        const nAsk5 = Math.min(5, asks.length);
        for (let i = 0; i < nAsk5; i++) cumAsk5 += asks[i].qty;
        const distAsk5 = Math.max(0.10, asks[nAsk5 - 1].price - ltp);
        const askSlopeNear = Math.round(cumAsk5 / distAsk5);

        // Deep Book Slope (All 30 levels)
        let cumBid30 = 0;
        const nBid30 = Math.min(30, bids.length);
        for (let i = 0; i < nBid30; i++) cumBid30 += bids[i].qty;
        const distBid30 = Math.max(0.50, ltp - bids[nBid30 - 1].price);
        const bidSlopeDeep = Math.round(cumBid30 / distBid30);

        let cumAsk30 = 0;
        const nAsk30 = Math.min(30, asks.length);
        for (let i = 0; i < nAsk30; i++) cumAsk30 += asks[i].qty;
        const distAsk30 = Math.max(0.50, asks[nAsk30 - 1].price - ltp);
        const askSlopeDeep = Math.round(cumAsk30 / distAsk30);

        const ratio = parseFloat((bidSlopeNear / Math.max(1, askSlopeNear)).toFixed(2));
        state.depthData.bookSlopeRatio = ratio;

        let asymmetry = 'NEUTRAL';
        let asymmetryText = `${ratio}x Balanced`;
        if (ratio >= 1.30) {
            asymmetry = 'BULLISH';
            asymmetryText = `${ratio}x Bull Slope`;
        } else if (ratio <= 0.70) {
            asymmetry = 'BEARISH';
            asymmetryText = `${ratio}x Bear Slope`;
        }

        state.bookSlope = {
            bidSlopeNear,
            askSlopeNear,
            bidSlopeDeep,
            askSlopeDeep,
            ratio,
            asymmetry,
            asymmetryText
        };
    }

    // ── RENDER CVD MINI-CHART & DIVERGENCE UI ──
    function renderCvdUI() {
        const valEl = document.getElementById('cvd-current-val');
        const badgeEl = document.getElementById('cvd-divergence-badge');
        const textEl = document.getElementById('cvd-divergence-text');
        const highEl = document.getElementById('cvd-stat-high');
        const lowEl = document.getElementById('cvd-stat-low');
        const canvas = document.getElementById('cvd-mini-canvas');

        const cvdVal = state.cvd.current;
        if (valEl) {
            valEl.textContent = `${cvdVal >= 0 ? '+' : ''}${cvdVal.toLocaleString()} Delta`;
            valEl.className = cvdVal > 0 ? 'text-xs font-black font-mono text-emerald-400' : (cvdVal < 0 ? 'text-xs font-black font-mono text-rose-400' : 'text-xs font-black font-mono text-slate-300');
        }

        if (highEl) highEl.textContent = `${state.cvd.sessionHigh >= 0 ? '+' : ''}${state.cvd.sessionHigh.toLocaleString()}`;
        if (lowEl) lowEl.textContent = `${state.cvd.sessionLow.toLocaleString()}`;

        if (badgeEl && textEl) {
            textEl.textContent = state.cvd.divergenceText;
            if (state.cvd.divergence === 'BULLISH') {
                badgeEl.className = 'px-2 py-0.5 rounded text-[9.5px] font-mono font-black bg-emerald-500/25 text-emerald-300 border border-emerald-400 shadow-[0_0_8px_rgba(16,185,129,0.3)] animate-pulse flex items-center gap-1 truncate max-w-[210px]';
            } else if (state.cvd.divergence === 'BEARISH') {
                badgeEl.className = 'px-2 py-0.5 rounded text-[9.5px] font-mono font-black bg-rose-500/25 text-rose-300 border border-rose-400 shadow-[0_0_8px_rgba(244,63,94,0.3)] animate-pulse flex items-center gap-1 truncate max-w-[210px]';
            } else {
                badgeEl.className = 'px-2 py-0.5 rounded text-[9.5px] font-mono font-bold bg-slate-950 text-slate-400 border border-slate-800 flex items-center gap-1 truncate max-w-[210px]';
            }
        }

        // Draw Canvas Mini Chart (Zero dependency, high FPS)
        if (!canvas) return;
        const ctx = canvas.getContext('2d');
        if (!ctx) return;

        const dpr = window.devicePixelRatio || 1;
        const rect = canvas.getBoundingClientRect();
        if (rect.width > 0 && rect.height > 0) {
            if (canvas.width !== Math.floor(rect.width * dpr) || canvas.height !== Math.floor(rect.height * dpr)) {
                canvas.width = Math.floor(rect.width * dpr);
                canvas.height = Math.floor(rect.height * dpr);
            }
        }

        ctx.save();
        ctx.scale(dpr, dpr);
        const w = rect.width || 240;
        const h = rect.height || 68;

        ctx.clearRect(0, 0, w, h);

        const history = state.cvd.history;
        if (history.length < 2) {
            ctx.restore();
            return;
        }

        let minCvd = Math.min(0, ...history.map(p => p.cvd));
        let maxCvd = Math.max(0, ...history.map(p => p.cvd));
        let range = maxCvd - minCvd;
        if (range === 0) range = 100;
        const pad = range * 0.12;
        minCvd -= pad;
        maxCvd += pad;
        range = maxCvd - minCvd;

        const getY = (val) => h - ((val - minCvd) / range) * (h - 8) - 4;
        const getX = (idx) => (idx / (history.length - 1)) * (w - 10) + 5;

        // Draw Zero Baseline (Dashed)
        const zeroY = Math.max(2, Math.min(h - 2, getY(0)));
        ctx.beginPath();
        ctx.setLineDash([3, 3]);
        ctx.strokeStyle = '#334155'; // slate-700
        ctx.lineWidth = 1;
        ctx.moveTo(0, zeroY);
        ctx.lineTo(w, zeroY);
        ctx.stroke();
        ctx.setLineDash([]);

        // Area Fill under curve
        ctx.beginPath();
        ctx.moveTo(getX(0), zeroY);
        for (let i = 0; i < history.length; i++) {
            ctx.lineTo(getX(i), getY(history[i].cvd));
        }
        ctx.lineTo(getX(history.length - 1), zeroY);
        ctx.closePath();

        const grad = ctx.createLinearGradient(0, 0, 0, h);
        if (cvdVal >= 0) {
            grad.addColorStop(0, 'rgba(16, 185, 129, 0.28)');
            grad.addColorStop(1, 'rgba(16, 185, 129, 0.0)');
        } else {
            grad.addColorStop(0, 'rgba(244, 63, 94, 0.0)');
            grad.addColorStop(1, 'rgba(244, 63, 94, 0.28)');
        }
        ctx.fillStyle = grad;
        ctx.fill();

        // Stroke Line
        ctx.beginPath();
        for (let i = 0; i < history.length; i++) {
            const x = getX(i);
            const y = getY(history[i].cvd);
            if (i === 0) ctx.moveTo(x, y);
            else ctx.lineTo(x, y);
        }
        ctx.strokeStyle = cvdVal >= 0 ? '#10b981' : '#f43f5e';
        ctx.lineWidth = 2;
        ctx.stroke();

        // Latest Point Dot
        const lastX = getX(history.length - 1);
        const lastY = getY(cvdVal);
        ctx.beginPath();
        ctx.arc(lastX, lastY, 3, 0, Math.PI * 2);
        ctx.fillStyle = cvdVal >= 0 ? '#34d399' : '#fb7185';
        ctx.fill();

        // Radiating halo on Delta Divergence
        if (state.cvd.divergence !== 'NONE') {
            ctx.beginPath();
            ctx.arc(lastX, lastY, 6, 0, Math.PI * 2);
            ctx.strokeStyle = state.cvd.divergence === 'BULLISH' ? '#10b981' : '#f43f5e';
            ctx.lineWidth = 1.5;
            ctx.stroke();
        }

        ctx.restore();
    }

    // ── RENDER BOOK SLOPE & CURVATURE UI ──
    function renderBookSlopeUI() {
        const s = state.bookSlope;
        const bidVal = document.getElementById('val-bid-slope');
        const askVal = document.getElementById('val-ask-slope');
        const badge = document.getElementById('book-slope-asymmetry-badge');
        const bidBar = document.getElementById('bar-slope-bid');
        const askBar = document.getElementById('bar-slope-ask');
        const bidRatioLbl = document.getElementById('lbl-slope-bid-ratio');
        const askRatioLbl = document.getElementById('lbl-slope-ask-ratio');
        const descEl = document.getElementById('book-slope-desc');

        if (bidVal) bidVal.textContent = `${s.bidSlopeNear.toLocaleString()} qty/pt`;
        if (askVal) askVal.textContent = `${s.askSlopeNear.toLocaleString()} qty/pt`;

        const totalSlope = s.bidSlopeNear + s.askSlopeNear;
        const bidPct = totalSlope > 0 ? Math.round((s.bidSlopeNear / totalSlope) * 100) : 50;
        const askPct = 100 - bidPct;

        if (bidBar) bidBar.style.width = `${bidPct}%`;
        if (askBar) askBar.style.width = `${askPct}%`;

        if (bidRatioLbl) bidRatioLbl.textContent = `Bids ${bidPct}% (${s.bidSlopeNear.toLocaleString()}/pt)`;
        if (askRatioLbl) askRatioLbl.textContent = `Asks ${askPct}% (${s.askSlopeNear.toLocaleString()}/pt)`;

        if (badge) {
            badge.textContent = s.asymmetryText;
            if (s.asymmetry === 'BULLISH') {
                badge.className = 'px-1.5 py-0.2 rounded text-[9.5px] font-mono font-black bg-emerald-500/20 text-emerald-300 border border-emerald-500/40 shadow-xs';
            } else if (s.asymmetry === 'BEARISH') {
                badge.className = 'px-1.5 py-0.2 rounded text-[9.5px] font-mono font-black bg-rose-500/20 text-rose-300 border border-rose-500/40 shadow-xs';
            } else {
                badge.className = 'px-1.5 py-0.2 rounded text-[9.5px] font-mono font-bold bg-slate-950 text-slate-300 border border-slate-800';
            }
        }

        if (descEl) {
            if (s.asymmetry === 'BULLISH') {
                descEl.innerHTML = `<span class="text-emerald-300 font-bold">▲ Strong Bid Slope:</span> Resting buy orders accumulate <strong class="text-white">${s.ratio}x faster</strong> per point drop than asks. Support is thick and active near LTP.`;
            } else if (s.asymmetry === 'BEARISH') {
                descEl.innerHTML = `<span class="text-rose-300 font-bold">▼ Aggressive Ask Slope:</span> Resting sell orders accumulate <strong class="text-white">${(1 / Math.max(0.01, s.ratio)).toFixed(2)}x faster</strong> per point rise than bids. Overhead ceiling is heavy.`;
            } else {
                descEl.innerHTML = `Order book slope is balanced across 30 levels. Resting liquidity builds symmetrically on both sides of LTP.`;
            }
        }
    }

    // ── RENDER DYNAMIC ORDER FLOW TAPE EXECUTION CAPSULE ──
    function renderTapeMechanicsCapsule() {
        const tm = state.tapeMechanics;
        if (!tm) return;

        const bannerCapsule = document.getElementById('banner-tape-capsule');
        const iconEl = document.getElementById('tape-capsule-icon');
        const textEl = document.getElementById('tape-capsule-text');
        const recTapeEl = document.getElementById('rec-tape-capsule');
        const cvdCapsule = document.getElementById('cvd-tape-capsule');

        let bgClass, borderClass, textClass, iconChar, shortLabel;

        switch (tm.state) {
            case 'LIFTING_OFFER':
                bgClass = 'bg-emerald-500/20';
                borderClass = 'border-emerald-500/50';
                textClass = 'text-emerald-300';
                iconChar = '🟢';
                shortLabel = 'LIFTING OFFER';
                break;
            case 'HITTING_BID':
                bgClass = 'bg-rose-500/20';
                borderClass = 'border-rose-500/50';
                textClass = 'text-rose-300';
                iconChar = '🔴';
                shortLabel = 'HITTING BID';
                break;
            case 'ASK_ABSORPTION':
                bgClass = 'bg-amber-500/20';
                borderClass = 'border-amber-500/50';
                textClass = 'text-amber-300';
                iconChar = '⚡';
                shortLabel = 'ASK ABSORPTION';
                break;
            case 'BID_ABSORPTION':
                bgClass = 'bg-cyan-500/20';
                borderClass = 'border-cyan-500/50';
                textClass = 'text-cyan-300';
                iconChar = '🛡️';
                shortLabel = 'BID ABSORPTION';
                break;
            default:
                bgClass = 'bg-slate-950';
                borderClass = 'border-slate-800';
                textClass = 'text-slate-400';
                iconChar = '⚖️';
                shortLabel = 'BALANCED AUCTION';
        }

        if (bannerCapsule) {
            bannerCapsule.className = `px-2 py-0.5 rounded text-[9.5px] font-black font-mono tracking-wider flex items-center gap-1.5 ${bgClass} ${textClass} border ${borderClass} shrink-0 shadow-xs transition-all duration-150 cursor-help`;
            bannerCapsule.title = `${tm.label}: ${tm.subtext}`;
            if (iconEl) iconEl.textContent = iconChar;
            if (textEl) textEl.textContent = shortLabel;
        }

        if (recTapeEl) {
            recTapeEl.className = `px-1.5 py-0.2 rounded text-[8.5px] font-black font-mono ${bgClass} ${textClass} border ${borderClass}`;
            recTapeEl.textContent = `TAPE: ${shortLabel}`;
            recTapeEl.title = tm.subtext;
        }

        if (cvdCapsule) {
            cvdCapsule.className = `px-1.5 py-0.2 rounded text-[9px] font-mono font-black ${bgClass} ${textClass} border ${borderClass} truncate`;
            cvdCapsule.textContent = `${iconChar} ${shortLabel}`;
            cvdCapsule.title = tm.subtext;
        }
    }

    function updateObiBar(tier, val) {
        const valEl = document.getElementById(`val-obi-${tier}`);
        const bidBar = document.getElementById(`bar-obi-${tier}-bid`);
        const askBar = document.getElementById(`bar-obi-${tier}-ask`);

        if (valEl) {
            valEl.textContent = `${val >= 0 ? '+' : ''}${val}%`;
            valEl.className = val >= 25 ? 'font-bold text-emerald-400 font-mono' : (val <= -25 ? 'font-bold text-rose-400 font-mono' : 'font-bold text-slate-300 font-mono');
        }

        const bidPct = Math.max(5, Math.min(95, 50 + (val / 2)));
        const askPct = 100 - bidPct;

        if (bidBar) bidBar.style.width = `${bidPct}%`;
        if (askBar) askBar.style.width = `${askPct}%`;
    }

    function renderLiquidityWallsUI() {
        const list = document.getElementById('liquidity-walls-list');
        const spoofScore = document.getElementById('wall-spoof-score');
        const absVal = document.getElementById('val-absorption-pct');
        const absBar = document.getElementById('bar-absorption');
        if (!list) return;

        const walls = state.depthData.liquidityWalls;
        const spoofCount = state.depthData.pulledSpoofCount || 0;

        if (spoofScore) {
            if (spoofCount > 0) {
                spoofScore.innerHTML = `<span class="text-amber-400 font-bold">⚠️ ${spoofCount} Spoofs Pulled</span>`;
            } else if (walls.some(w => w.status === 'GENUINE')) {
                spoofScore.innerHTML = `<span class="text-emerald-400 font-bold">🟢 Genuine Book (High Trust)</span>`;
            } else {
                spoofScore.innerHTML = `<span class="text-slate-400 font-bold">Scanning Depth...</span>`;
            }
        }

        if (walls.length === 0) {
            list.innerHTML = `<div class="p-1.5 rounded-lg bg-slate-950 border border-slate-800 text-slate-400 text-center text-[10px]">No institutional walls detected.</div>`;
            if (absVal) absVal.textContent = '0%';
            if (absBar) absBar.style.width = '0%';
            return;
        }

        let html = '';
        let totalWallQty = 0;
        let persistentQty = 0;

        walls.slice(0, 3).forEach(w => {
            const isBid = w.side === 'BID';
            const isGenuine = w.status === 'GENUINE';
            totalWallQty += w.qty;
            if (isGenuine) persistentQty += w.qty;

            html += `
            <div class="flex items-center justify-between p-1.5 rounded-lg bg-slate-950 border ${isBid ? 'border-emerald-800/50' : 'border-rose-800/50'} text-[11px]">
                <div class="flex items-center gap-1">
                    <span class="px-1 py-0.2 rounded text-[9px] font-black ${isBid ? 'bg-emerald-500/20 text-emerald-300' : 'bg-rose-500/20 text-rose-300'}">
                        ${w.side} (L${w.level})
                    </span>
                    <span class="font-bold text-white font-mono">₹${w.price.toFixed(2)}</span>
                    <span class="px-1 py-0.2 rounded text-[8px] font-bold ${isGenuine ? 'bg-emerald-500/20 text-emerald-400 border border-emerald-500/30' : 'bg-amber-500/20 text-amber-300 border border-amber-500/30'}">
                        ${isGenuine ? '✓ HELD' : 'NEW'}
                    </span>
                </div>
                <div class="flex items-center gap-1 font-mono">
                    <span class="font-black ${isBid ? 'text-emerald-400' : 'text-rose-400'}">${w.qty.toLocaleString()}</span>
                    <span class="text-[9px] text-amber-400 font-bold">(${w.multiple}x)</span>
                </div>
            </div>
            `;
        });

        list.innerHTML = html;

        // Calculate Wall Absorption %
        const absPct = totalWallQty > 0 ? Math.min(100, Math.round((persistentQty / totalWallQty) * 100)) : 0;
        if (absVal) absVal.textContent = `${absPct}% (${persistentQty.toLocaleString()} Qty)`;
        if (absBar) absBar.style.width = `${absPct}%`;
    }

    // ── 14. MULTI-STRATEGY CONFLUENCE & TRADE SUGGESTION ENGINE ──
    function evaluateConfluenceRadar() {
        const d = state.depthData;
        const signals = state.strategySignals?.factors || {};
        const unified = signals.unified_macro;

        let quantScore = signals.quant_engine ? signals.quant_engine.score : 50;
        let oiScore = signals.oi_buildup ? signals.oi_buildup.score : 50;
        let breadthScore = signals.market_breadth ? signals.market_breadth.score : 50;

        let depthScore = 50 + (d.obi30 * 0.45);
        if (d.microPrice > d.ltp + 0.1) depthScore += 8;
        if (d.microPrice < d.ltp - 0.1) depthScore -= 8;

        // Boost score if institutional stack detected
        if (d.bidStack) depthScore += 12;
        if (d.askStack) depthScore -= 12;

        // Boost score if single heavy block detected
        if (d.heavyBidBlock) depthScore += 8;
        if (d.heavyAskBlock) depthScore -= 8;

        // Boost score on Delta Divergence (Absorption at extremes)
        if (state.cvd?.divergence === 'BULLISH') depthScore += 10;
        if (state.cvd?.divergence === 'BEARISH') depthScore -= 10;

        // Boost score on Book Slope Asymmetry
        if (state.bookSlope?.asymmetry === 'BULLISH') depthScore += 6;
        if (state.bookSlope?.asymmetry === 'BEARISH') depthScore -= 6;

        depthScore = Math.max(5, Math.min(95, Math.round(depthScore)));

        const totalConfluence = Math.round(
            (quantScore * 0.25) +
            (oiScore * 0.25) +
            (breadthScore * 0.20) +
            (depthScore * 0.30)
        );

        // Update Confluence scorecard badges dynamically
        const badgeQuant = document.querySelector('#engine-card-quant span:last-child');
        const badgeOi = document.querySelector('#engine-card-oi span:last-child');
        const badgeBreadth = document.querySelector('#engine-card-breadth span:last-child');
        if (badgeQuant && signals.quant_engine) {
            badgeQuant.textContent = signals.quant_engine.signal;
            badgeQuant.className = signals.quant_engine.signal === 'BULLISH' ? 'font-bold text-emerald-400' : (signals.quant_engine.signal === 'BEARISH' ? 'font-bold text-rose-400' : 'font-bold text-slate-300');
        }
        if (badgeOi && signals.oi_buildup) {
            badgeOi.textContent = signals.oi_buildup.signal;
            badgeOi.className = signals.oi_buildup.signal === 'BULLISH' ? 'font-bold text-emerald-400' : (signals.oi_buildup.signal === 'BEARISH' ? 'font-bold text-rose-400' : 'font-bold text-slate-300');
        }
        if (badgeBreadth && signals.market_breadth) {
            badgeBreadth.textContent = signals.market_breadth.signal;
            badgeBreadth.className = signals.market_breadth.signal === 'BULLISH' ? 'font-bold text-emerald-400' : (signals.market_breadth.signal === 'BEARISH' ? 'font-bold text-rose-400' : 'font-bold text-slate-300');
        }

        const meterText = document.getElementById('confluence-meter-text');
        const meterBar = document.getElementById('confluence-meter-bar');
        const heroConf = document.getElementById('val-hero-confluence');
        const heroBadge = document.getElementById('val-hero-badge');

        if (meterText) meterText.textContent = `${totalConfluence}%`;
        if (heroConf) heroConf.textContent = `${totalConfluence}%`;
        if (meterBar) meterBar.style.width = `${totalConfluence}%`;

        const sigText = document.getElementById('signal-main-text');
        const sigPill = document.getElementById('signal-confidence-pill');
        const sigIcon = document.getElementById('signal-badge-icon');
        const tradeInst = document.getElementById('trade-instrument');
        const tradeEntry = document.getElementById('trade-entry-zone');
        const tradeSl = document.getElementById('trade-sl');
        const tradeTarget = document.getElementById('trade-target');
        const tradeRationale = document.getElementById('trade-rationale');

        const activeOption = document.querySelector('#sel-target-contract option:checked');
        const targetName = activeOption ? activeOption.textContent.trim() : 'Contract';

        // ── 4-PILLAR RIGOROUS CONFLUENCE EVALUATION ──
        // 1. Pillar 1: NIFTY 50 Stocks Breadth (MUST be >= 80% in BOTH Weight AND Stocks)
        const reqBreadthWeight = parseFloat(alertSettings.pillarBreadthWeight || 80);
        const reqBreadthStocks = parseFloat(alertSettings.pillarBreadthStocks || 80); // 80% of 50 stocks = 40 stocks

        const mb = signals.market_breadth || {};
        const gw = parseFloat(mb.green_weight ?? (mb.advances ? ((mb.advances / (mb.advances + mb.declines)) * 100) : 50));
        const rw = parseFloat(mb.red_weight ?? (mb.declines ? ((mb.declines / (mb.advances + mb.declines)) * 100) : 50));
        const gcPct = parseFloat(mb.green_count_pct ?? (mb.advances ? ((mb.advances / 50) * 100) : 50));
        const rcPct = parseFloat(mb.red_count_pct ?? (mb.declines ? ((mb.declines / 50) * 100) : 50));

        // Master Strategic Anchor: NIFTY 50 Stock Breadth Engine
        // When Nifty 50 stocks trigger a signal (>= 80% in BOTH Weight and Stocks),
        // it locks our macro direction until an opposite Nifty 50 80%+ call triggers.
        if (signals.anchor_trigger) {
            state.masterAnchor = signals.anchor_trigger;
        } else if (unified && unified.has_call) {
            const uWeight = parseFloat(unified.breadth_weight || 0);
            const uCount = parseInt(unified.breadth_count || 0);
            const uCountPct = (uCount / 50) * 100;
            // Strictly require >= 80% in BOTH Weight and Stocks to establish master anchor!
            if (uWeight >= reqBreadthWeight && uCountPct >= reqBreadthStocks) {
                const uDir = unified.signal === 'BUY' ? 'BULLISH' : (unified.signal === 'SELL' ? 'BEARISH' : 'NEUTRAL');
                if (uDir !== 'NEUTRAL') {
                    state.masterAnchor = {
                        direction: uDir,
                        candleTime: unified.candle_time || '10:55',
                        strike: unified.strike || 23450,
                        weight: uWeight,
                        count: uCount,
                        count_pct: uCountPct,
                        netPoints: parseFloat(unified.net_points || 0),
                        timestamp: Date.now()
                    };
                }
            }
        }

        const rawAnchor = signals.anchor_trigger || state.masterAnchor;
        const isAnchorValid = rawAnchor && (rawAnchor.weight >= reqBreadthWeight) && ((rawAnchor.count_pct || rawAnchor.countPct || (rawAnchor.count * 2)) >= reqBreadthStocks);
        const activeAnchor = isAnchorValid ? rawAnchor : null;

        const isP1Bull = (gw >= reqBreadthWeight && gcPct >= reqBreadthStocks) ||
                         (activeAnchor && activeAnchor.direction === 'BULLISH');
        const isP1Bear = (rw >= reqBreadthWeight && rcPct >= reqBreadthStocks) ||
                         (activeAnchor && activeAnchor.direction === 'BEARISH');

        // 2. Pillar 2: NIFTY 50 Options Flow Parity (MUST be >= 70% in either BUY or SELL flow)
        const reqOptFlow = parseFloat(alertSettings.pillarOptionsFlow || 70);
        const of = signals.options_flow || {};
        const bullFlow = parseFloat(of.bull_flow_pct ?? 0);
        const bearFlow = parseFloat(of.bear_flow_pct ?? 0);

        const isP2Bull = (bullFlow >= reqOptFlow);
        const isP2Bear = (bearFlow >= reqOptFlow);

        // 3. Pillar 3: Trending OI & PCR Sentiment (Difference of CE and PE MUST match the flow)
        // Bullish: Put OI > Call OI (PE - CE > 0, PCR >= 1.05)
        // Bearish: Call OI > Put OI (CE - PE > 0, PCR <= 0.95)
        const toi = signals.trending_oi || {};
        const toiPcr = parseFloat(toi.pcr || signals.oi_buildup?.pcr || 1.0);
        const toiDiff = parseFloat(toi.diff_oi ?? 0);
        const reqBullPcr = parseFloat(alertSettings.pillarOiBullPcr || 1.05);
        const reqBearPcr = parseFloat(alertSettings.pillarOiBearPcr || 0.95);

        const isP3Bull = (toiPcr >= reqBullPcr && toiDiff >= 0);
        const isP3Bear = (toiPcr <= reqBearPcr && toiDiff <= 0);

        // 4. Pillar 4: 30-Level Deep Order Book & Microstructure
        const reqObi = parseFloat(alertSettings.pillarObiPct || 20);
        const isP4Bull = (d.obi30 >= reqObi || d.bidStack != null || (d.vpoc?.price > 0 && d.ltp >= d.vpoc.price && d.obi30 > 5) || state.cvd?.divergence === 'BULLISH' || (state.bookSlope?.asymmetry === 'BULLISH' && state.bookSlope?.ratio >= 1.35));
        const isP4Bear = (d.obi30 <= -reqObi || d.askStack != null || (d.vpoc?.price > 0 && d.ltp <= d.vpoc.price && d.obi30 < -5) || state.cvd?.divergence === 'BEARISH' || (state.bookSlope?.asymmetry === 'BEARISH' && state.bookSlope?.ratio <= 0.74));

        // Active pillars filtering based on user toggles
        const p1Active = alertSettings.enablePillar1 !== false;
        const p2Active = alertSettings.enablePillar2 !== false;
        const p3Active = alertSettings.enablePillar3 !== false;
        const p4Active = alertSettings.enablePillar4 !== false;
        const activePillarsCount = (p1Active ? 1 : 0) + (p2Active ? 1 : 0) + (p3Active ? 1 : 0) + (p4Active ? 1 : 0);

        const bullPillarsCount = (p1Active && isP1Bull ? 1 : 0) + 
                                 (p2Active && isP2Bull ? 1 : 0) + 
                                 (p3Active && isP3Bull ? 1 : 0) + 
                                 (p4Active && isP4Bull ? 1 : 0);

        const bearPillarsCount = (p1Active && isP1Bear ? 1 : 0) + 
                                 (p2Active && isP2Bear ? 1 : 0) + 
                                 (p3Active && isP3Bear ? 1 : 0) + 
                                 (p4Active && isP4Bear ? 1 : 0);

        // Update 4-Pillar Real-Time UI Boxes (50 Stock | Opt Flow | Trend OI | 30 D Book)
        updatePillarStatusBoxes(isP1Bull, isP1Bear, isP2Bull, isP2Bear, isP3Bull, isP3Bear, isP4Bull, isP4Bear);

        // Update Institutional Market Driver Diagnosis & Conflict Resolver
        updateDomDriverDiagnosis(gw, rw, gcPct, rcPct, bullFlow, bearFlow, d.obi30);

        // Check for Counter-Trend Liquidity Absorption Wall
        const isUnifiedSell = unified?.has_call && unified.signal === 'SELL';
        const isUnifiedBuy = unified?.has_call && unified.signal === 'BUY';

        const anchorPill = document.getElementById('anchor-candle-pill');
        const anchorBadge = document.getElementById('anchor-status-pill');
        const apiCapPill = document.getElementById('api-trade-cap-pill');

        if (activeAnchor) {
            const isBearAnchor = (activeAnchor.direction === 'BEARISH');
            if (anchorPill) {
                const cTime = activeAnchor.candleTime || activeAnchor.candle_time || 'Anchor';
                anchorPill.textContent = `${cTime} Candle · ${activeAnchor.weight}% ${isBearAnchor ? 'Red' : 'Green'} (${activeAnchor.count} Stocks)`;
            }
            if (anchorBadge) {
                anchorBadge.textContent = isBearAnchor ? '▼ DOWNSIDE BIAS' : '▲ UPSIDE BIAS';
                anchorBadge.className = isBearAnchor
                    ? 'px-1.5 py-0.2 rounded text-[8.5px] font-black bg-rose-500 text-white uppercase shadow-xs'
                    : 'px-1.5 py-0.2 rounded text-[8.5px] font-black bg-emerald-500 text-slate-950 uppercase shadow-xs';
            }
        } else {
            if (anchorPill) {
                anchorPill.textContent = 'Awaiting 80%+ Breadth Trigger';
            }
            if (anchorBadge) {
                anchorBadge.textContent = 'STAND ASIDE';
                anchorBadge.className = 'px-1.5 py-0.2 rounded text-[8.5px] font-bold bg-slate-800 text-slate-400 uppercase';
            }
        }

        // Daily trade execution limit check (strictly tracking broker/0click dispatched orders)
        const totalDispatched = getApiDispatchedCount();
        const isCapActive = zeroClickSettings.enableDailyCap !== false && parseInt(zeroClickSettings.maxDailyTrades, 10) > 0;
        const maxTradesAllowed = isCapActive ? parseInt(zeroClickSettings.maxDailyTrades, 10) : 0;
        const isTradeCapReached = isCapActive && (totalDispatched >= maxTradesAllowed);
        const isTimeAllowed = isApiTimePermitted();

        if (apiCapPill) {
            apiCapPill.classList.remove('hidden');
            if (!isTimeAllowed) {
                const startTimeStr = zeroClickSettings.apiStartTime || '09:30';
                apiCapPill.textContent = `🔒 API Locked (Starts ${startTimeStr})`;
                apiCapPill.className = 'px-1.5 py-0.2 rounded text-[8.5px] font-bold font-mono bg-indigo-500/20 text-indigo-300 border border-indigo-500/40';
                apiCapPill.title = `API order execution is locked until ${startTimeStr} IST (Opening Volatility Filter). Confluence signals, sound alarms, and Journal continue running 100%!`;
            } else if (!isCapActive) {
                apiCapPill.textContent = 'API: Unlimited';
                apiCapPill.className = 'px-1.5 py-0.2 rounded text-[8.5px] font-bold font-mono bg-emerald-500/20 text-emerald-300 border border-emerald-500/30';
                apiCapPill.title = 'Daily trade restriction disabled: unlimited API orders permitted';
            } else if (isTradeCapReached) {
                apiCapPill.textContent = `🔒 Daily API Cap: ${totalDispatched}/${maxTradesAllowed}`;
                apiCapPill.className = 'px-1.5 py-0.2 rounded text-[8.5px] font-bold font-mono bg-rose-500/20 text-rose-300 border border-rose-500/40';
                apiCapPill.title = 'Daily API trade limit reached: auto-dispatch is locked to protect capital';
            } else {
                apiCapPill.textContent = `API Cap: ${totalDispatched}/${maxTradesAllowed}`;
                apiCapPill.className = 'px-1.5 py-0.2 rounded text-[8.5px] font-bold font-mono bg-amber-500/20 text-amber-300 border border-amber-500/30';
                apiCapPill.title = `API trades executed today: ${totalDispatched} out of ${maxTradesAllowed}`;
            }
        }

        // Strict Filter Check (Requires 100% of currently enabled active pillars)
        const strictMode = !!alertSettings.strictConfluence;
        const meetsStrictBull = (activePillarsCount > 0 && bullPillarsCount === activePillarsCount);
        const meetsStrictBear = (activePillarsCount > 0 && bearPillarsCount === activePillarsCount);
        const reqMinPillars = Math.max(1, Math.min(3, activePillarsCount));

        // Nifty 50 Anchor Directional Lock:
        let isBuyQualified = false;
        let isSellQualified = false;

        if (p1Active && activeAnchor && activeAnchor.direction === 'BEARISH') {
            isSellQualified = alertSettings.enableConfluence && (strictMode ? meetsStrictBear : (bearPillarsCount >= reqMinPillars && isP1Bear));
            isBuyQualified = false;
        } else if (p1Active && activeAnchor && activeAnchor.direction === 'BULLISH') {
            isBuyQualified = alertSettings.enableConfluence && (strictMode ? meetsStrictBull : (bullPillarsCount >= reqMinPillars && isP1Bull));
            isSellQualified = false;
        } else if (p1Active && isP1Bull) {
            isBuyQualified = alertSettings.enableConfluence && (strictMode ? meetsStrictBull : (bullPillarsCount >= reqMinPillars));
            isSellQualified = false;
        } else if (p1Active && isP1Bear) {
            isSellQualified = alertSettings.enableConfluence && (strictMode ? meetsStrictBear : (bearPillarsCount >= reqMinPillars));
            isBuyQualified = false;
        } else if (!p1Active && activePillarsCount > 0) {
            isBuyQualified = alertSettings.enableConfluence && (strictMode ? meetsStrictBull : (bullPillarsCount >= reqMinPillars));
            isSellQualified = alertSettings.enableConfluence && (strictMode ? meetsStrictBear : (bearPillarsCount >= reqMinPillars));
        } else {
            // Stand aside when neither anchor nor active requirements met
            isBuyQualified = false;
            isSellQualified = false;
        }

        // Cache live confluence status globally
        state.confluenceState = {
            isBuyQualified,
            isSellQualified,
            meetsStrictBull,
            meetsStrictBear,
            bullPillarsCount,
            bearPillarsCount,
            activePillarsCount,
            totalConfluence,
            p1Active,
            p2Active,
            p3Active,
            p4Active
        };

        if (alertSettings.enableAbsorption && isUnifiedSell && d.heavyBidBlock && d.heavyBidBlock.level <= 3) {
            // Unified is Bearish, but resting buy wall is holding the line
            if (sigText) sigText.textContent = '🛡️ BID WALL ABSORPTION (WAIT FOR BREAK)';
            if (sigPill) {
                sigPill.textContent = 'ABSORPTION WALL';
                sigPill.className = 'px-2 py-0.5 rounded-full text-[10px] font-black bg-amber-500 text-slate-950';
            }
            if (sigIcon) sigIcon.textContent = '⚡';
            if (heroBadge) {
                heroBadge.textContent = 'SUPPORT WALL';
                heroBadge.className = 'px-1 py-0.2 rounded text-[9px] font-bold bg-amber-500/20 text-amber-300 border border-amber-500/40';
            }
            if (tradeInst) tradeInst.textContent = `NIFTY ${unified.strike} CE (Sell) / PE (Buy)`;
            if (tradeEntry) tradeEntry.textContent = `₹${(d.heavyBidBlock.price - 0.10).toFixed(2)} (Post-Break)`;
            if (tradeSl) tradeSl.textContent = `₹${(d.heavyBidBlock.price + 5.0).toFixed(2)}`;
            if (tradeTarget) tradeTarget.textContent = `₹${unified.tp_price ? unified.tp_price.toFixed(2) : (d.ltp - 40).toFixed(2)}`;
            if (tradeRationale) {
                tradeRationale.textContent = `Unified ${unified?.candle_time || ''} SELL · Level ${d.heavyBidBlock.level} Bid Wall (${d.heavyBidBlock.qty.toLocaleString()} Qty) absorbing downside`;
            }
        } else if (alertSettings.enableAbsorption && isUnifiedBuy && d.heavyAskBlock && d.heavyAskBlock.level <= 3) {
            // Unified is Bullish, but resting sell wall is capping the move
            if (sigText) sigText.textContent = '🚧 ASK WALL RESISTANCE (WAIT FOR BREAK)';
            if (sigPill) {
                sigPill.textContent = 'RESISTANCE WALL';
                sigPill.className = 'px-2 py-0.5 rounded-full text-[10px] font-black bg-amber-500 text-slate-950';
            }
            if (sigIcon) sigIcon.textContent = '⚡';
            if (heroBadge) {
                heroBadge.textContent = 'RESISTANCE WALL';
                heroBadge.className = 'px-1 py-0.2 rounded text-[9px] font-bold bg-amber-500/20 text-amber-300 border border-amber-500/40';
            }
            if (tradeInst) tradeInst.textContent = `NIFTY ${unified.strike} PE (Sell) / CE (Buy)`;
            if (tradeEntry) tradeEntry.textContent = `₹${(d.heavyAskBlock.price + 0.10).toFixed(2)} (Post-Break)`;
            if (tradeSl) tradeSl.textContent = `₹${(d.heavyAskBlock.price - 5.0).toFixed(2)}`;
            if (tradeTarget) tradeTarget.textContent = `₹${unified.tp_price ? unified.tp_price.toFixed(2) : (d.ltp + 40).toFixed(2)}`;
            if (tradeRationale) {
                tradeRationale.textContent = `Unified ${unified?.candle_time || ''} BUY · Level ${d.heavyAskBlock.level} Ask Wall (${d.heavyAskBlock.qty.toLocaleString()} Qty) capping upside`;
            }
        } else if (isBuyQualified) {
            if (sigText) sigText.textContent = '🚀 HIGH CONFIDENCE BUY / LONG';
            if (sigPill) {
                sigPill.textContent = strictMode ? `🎯 ${activePillarsCount}/${activePillarsCount} FULL CONFLUENCE` : 'STRONG BUY';
                sigPill.className = 'px-2 py-0.5 rounded-full text-[10px] font-black bg-gradient-to-r from-emerald-500 to-teal-400 text-slate-950';
            }
            if (sigIcon) sigIcon.textContent = '🔥';
            if (heroBadge) {
                heroBadge.textContent = strictMode ? `🎯 ${activePillarsCount}/${activePillarsCount} CONFLUENCE` : 'STRONG BUY';
                heroBadge.className = 'px-1 py-0.2 rounded text-[9px] font-bold bg-emerald-500/20 text-emerald-300 border border-emerald-500/40';
            }

            const bidWall = d.liquidityWalls.find(w => w.side === 'BID');
            const askWall = d.liquidityWalls.find(w => w.side === 'ASK');

            const slPrice = unified?.sl_price ? unified.sl_price.toFixed(2) : (bidWall ? (bidWall.price - 0.20).toFixed(2) : (d.ltp * 0.96).toFixed(2));
            const targetPrice = unified?.tp_price ? unified.tp_price.toFixed(2) : (askWall ? (askWall.price).toFixed(2) : (d.ltp * 1.08).toFixed(2));

            const instLabel = unified?.has_call ? `NIFTY ${unified.strike} PE (Sell ITM) / CE (Buy)` : targetName;
            if (tradeInst) tradeInst.textContent = instLabel;
            if (tradeEntry) tradeEntry.textContent = `₹${(d.ltp - 0.15).toFixed(2)} - ₹${d.ltp.toFixed(2)}`;
            if (tradeSl) tradeSl.textContent = `₹${slPrice}`;
            if (tradeTarget) tradeTarget.textContent = `₹${targetPrice}`;
            if (tradeRationale) {
                const confTag = strictMode ? `🎯 ${activePillarsCount}/${activePillarsCount} Confirmed · ` : '';
                const anchorDesc = activeAnchor ? `⚓ NIFTY 50 ${activeAnchor.candleTime} Upside (${activeAnchor.weight}% Green) · ` : (unified?.has_call ? `Unified ${unified.candle_time} BUY (${unified.breadth_weight}% Green) · ` : '');
                const domDesc = d.bidStack ? `${d.bidStack.count}L Stack` : (d.heavyBidBlock ? `${d.heavyBidBlock.qty.toLocaleString()} Wall` : `OBI +${d.obi30}%`);
                tradeRationale.textContent = `${confTag}${anchorDesc}${domDesc} · Upside active`;
            }

            const currentBuySignalKey = `BUY_${unified?.candle_time || 'live'}_${unified?.strike || ''}_${instLabel}`;
            const isNewBuySignal = (state.lastConfluenceSignalKey !== currentBuySignalKey);
            state.lastConfluenceSignalKey = currentBuySignalKey;

            if (isNewBuySignal && (state.feedMode !== 'live' || isMarketHours())) {
                triggerAlertAudio('BUY');

                recordAlertEvent({
                    type: 'STRATEGY_BUY',
                    side: 'BUY',
                    title: strictMode ? `🎯 ${activePillarsCount}/${activePillarsCount} Full Confluence BUY Setup` : 'High-Confidence BUY Setup',
                    details: `${totalConfluence}% Confluence (${instLabel})`,
                    guidance: '⚡ Direction: GO LONG / BUY CALL'
                });
            }

        } else if (isSellQualified) {
            if (sigText) sigText.textContent = '🩸 HIGH CONFIDENCE SELL / SHORT';
            if (sigPill) {
                sigPill.textContent = strictMode ? `🎯 ${activePillarsCount}/${activePillarsCount} FULL CONFLUENCE` : 'STRONG SELL';
                sigPill.className = 'px-2 py-0.5 rounded-full text-[10px] font-black bg-gradient-to-r from-rose-500 to-amber-500 text-white';
            }
            if (sigIcon) sigIcon.textContent = '🩸';
            if (heroBadge) {
                heroBadge.textContent = strictMode ? `🎯 ${activePillarsCount}/${activePillarsCount} CONFLUENCE` : 'STRONG SELL';
                heroBadge.className = 'px-1 py-0.2 rounded text-[9px] font-bold bg-rose-500/20 text-rose-300 border border-rose-500/40';
            }

            const askWall = d.liquidityWalls.find(w => w.side === 'ASK');
            const bidWall = d.liquidityWalls.find(w => w.side === 'BID');

            const slPrice = unified?.sl_price ? unified.sl_price.toFixed(2) : (askWall ? (askWall.price + 0.20).toFixed(2) : (d.ltp * 1.04).toFixed(2));
            const targetPrice = unified?.tp_price ? unified.tp_price.toFixed(2) : (bidWall ? (bidWall.price).toFixed(2) : (d.ltp * 0.92).toFixed(2));

            const instLabel = unified?.has_call ? `NIFTY ${unified.strike} CE (Sell ITM) / PE (Buy)` : targetName;
            if (tradeInst) tradeInst.textContent = instLabel;
            if (tradeEntry) tradeEntry.textContent = `₹${d.ltp.toFixed(2)} - ₹${(d.ltp + 0.15).toFixed(2)}`;
            if (tradeSl) tradeSl.textContent = `₹${slPrice}`;
            if (tradeTarget) tradeTarget.textContent = `₹${targetPrice}`;
            if (tradeRationale) {
                const confTag = strictMode ? `🎯 ${activePillarsCount}/${activePillarsCount} Confirmed · ` : '';
                const anchorDesc = activeAnchor ? `⚓ NIFTY 50 ${activeAnchor.candleTime} Downside (${activeAnchor.weight}% Red) · ` : (unified?.has_call ? `Unified ${unified.candle_time} SELL (${unified.breadth_weight}% Red) · ` : '');
                const domDesc = d.askStack ? `${d.askStack.count}L Stack` : (d.heavyAskBlock ? `${d.heavyAskBlock.qty.toLocaleString()} Wall` : `OBI ${d.obi30}%`);
                tradeRationale.textContent = `${confTag}${anchorDesc}${domDesc} · Downside active`;
            }

            const currentSellSignalKey = `SELL_${unified?.candle_time || 'live'}_${unified?.strike || ''}_${instLabel}`;
            const isNewSellSignal = (state.lastConfluenceSignalKey !== currentSellSignalKey);
            state.lastConfluenceSignalKey = currentSellSignalKey;

            if (isNewSellSignal && (state.feedMode !== 'live' || isMarketHours())) {
                triggerAlertAudio('SELL');

                recordAlertEvent({
                    type: 'STRATEGY_SELL',
                    side: 'SELL',
                    title: strictMode ? `🎯 ${activePillarsCount}/${activePillarsCount} Full Confluence SELL Setup` : 'High-Confidence SELL Setup',
                    details: `${totalConfluence}% Confluence (${instLabel})`,
                    guidance: '⚡ Direction: GO SHORT / BUY PUT'
                });
            }

        } else {
            state.lastConfluenceSignalKey = 'NEUTRAL';
            if (sigText) {
                if (!alertSettings.enableConfluence) {
                    sigText.textContent = 'CONFLUENCE ALERTS MUTED';
                } else {
                    sigText.textContent = 'CONFLUENCE SCANNER';
                }
            }
            if (sigPill) {
                sigPill.textContent = 'SCANNING';
                sigPill.className = 'px-2 py-0.5 rounded-full text-[10px] font-black bg-slate-800 text-slate-400 border border-slate-700';
            }
            if (sigIcon) sigIcon.textContent = strictMode ? '🎯' : '⚖️';
            if (heroBadge) {
                heroBadge.textContent = strictMode ? `STRICT (${Math.max(bullPillarsCount, bearPillarsCount)}/${activePillarsCount})` : (!alertSettings.enableConfluence ? 'ALERTS OFF' : 'NEUTRAL CHOP');
                heroBadge.className = 'px-1 py-0.2 rounded text-[9px] font-bold bg-slate-800 text-slate-400';
            }

            if (tradeInst) tradeInst.textContent = targetName;
            if (tradeEntry) tradeEntry.textContent = `₹${d.ltp.toFixed(2)}`;
            if (tradeSl) tradeSl.textContent = `Wait for Breakout`;
            if (tradeTarget) tradeTarget.textContent = `Range Bound`;
            if (tradeRationale) {
                if (!alertSettings.enableConfluence) {
                    tradeRationale.textContent = 'Confluence alerts paused in settings';
                } else if (strictMode) {
                    const missing = [];
                    if (p1Active && !isP1Bull && !isP1Bear) missing.push('Breadth');
                    if (p2Active && !isP2Bull && !isP2Bear) missing.push('Options Flow');
                    if (p3Active && !isP3Bull && !isP3Bear) missing.push('Trending OI');
                    if (p4Active && !isP4Bull && !isP4Bear) missing.push('30D Book');
                    tradeRationale.textContent = `Strict ${activePillarsCount}/${activePillarsCount} filter active · Pending alignment: ${missing.join(', ') || 'Mixed divergence'} · Stand aside`;
                } else {
                    tradeRationale.textContent = `Order book balanced (OBI: ${d.obi30}%) · Stand aside`;
                }
            }
        }

        // ── CALCULATE INSTANT OPTION STRIKE SETUP (Options Trader Mode) ──
        const elOptBadge  = document.getElementById('opt-rec-badge');
        const elOptStrike = document.getElementById('opt-rec-strike');
        const elOptEntry  = document.getElementById('opt-rec-entry');
        const elOptSlTgt  = document.getElementById('opt-rec-sltgt');

        const atmRounded = Math.round(d.ltp / 50) * 50;
        let recommendedStrike = atmRounded;
        let estPremium = 125;
        let optSymbol = `NIFTY ${atmRounded} CE`;
        let optAction = 'WAIT';
        let optEntryStr = '--';
        let optSlStr = '--';
        let optTgtStr = '--';

        const isOptionSelling = (zeroClickSettings.tradeStyle !== 'OPTION_BUYING'); // Default to Option Selling as requested by user

        if (isBuyQualified) {
            recommendedStrike = isOptionSelling ? (atmRounded + 50) : atmRounded;
            const optType = isOptionSelling ? 'PE' : 'CE';
            optAction = isOptionSelling ? 'SELL PUT (PE ITM)' : 'BUY CALL (CE)';

            if (state.contracts?.strikes?.[recommendedStrike]?.[optType]?.trading_symbol) {
                optSymbol = state.contracts.strikes[recommendedStrike][optType].trading_symbol;
            } else if (optType === 'CE' && state.contracts?.atm_ce?.trading_symbol) {
                optSymbol = state.contracts.atm_ce.trading_symbol;
            } else if (optType === 'PE' && state.contracts?.atm_pe?.trading_symbol) {
                optSymbol = state.contracts.atm_pe.trading_symbol;
            } else {
                optSymbol = `NIFTY ${recommendedStrike} ${optType}`;
            }

            estPremium = isOptionSelling ? Math.max(90, Math.round(135 + ((recommendedStrike - d.ltp) * 0.55))) : Math.max(75, Math.round(115 + (d.ltp - recommendedStrike) * 0.65));
            optEntryStr = isOptionSelling ? `Collect ₹${estPremium}` : `₹${estPremium - 3} - ₹${estPremium + 2}`;
            optSlStr = isOptionSelling ? `₹${estPremium + 28}` : `₹${Math.max(10, estPremium - 18)}`;
            optTgtStr = isOptionSelling ? `₹${Math.max(15, estPremium - 75)}` : `₹${estPremium + 42}`;

            if (elOptBadge) {
                elOptBadge.textContent = isOptionSelling ? '👑 SELL PUT (ITM)' : 'BUY CALL (CE)';
                elOptBadge.className = 'px-1.5 py-0.2 rounded text-[9px] font-black bg-emerald-500 text-slate-950 uppercase';
            }
            if (elOptStrike) elOptStrike.textContent = optSymbol;
            if (elOptEntry) elOptEntry.textContent = optEntryStr;
            if (elOptSlTgt) elOptSlTgt.textContent = `SL: ${optSlStr} | TGT: ${optTgtStr}`;

        } else if (isSellQualified) {
            recommendedStrike = isOptionSelling ? (atmRounded - 50) : atmRounded;
            const optType = isOptionSelling ? 'CE' : 'PE';
            optAction = isOptionSelling ? 'SELL CALL (CE ITM)' : 'BUY PUT (PE)';

            if (state.contracts?.strikes?.[recommendedStrike]?.[optType]?.trading_symbol) {
                optSymbol = state.contracts.strikes[recommendedStrike][optType].trading_symbol;
            } else if (optType === 'PE' && state.contracts?.atm_pe?.trading_symbol) {
                optSymbol = state.contracts.atm_pe.trading_symbol;
            } else if (optType === 'CE' && state.contracts?.atm_ce?.trading_symbol) {
                optSymbol = state.contracts.atm_ce.trading_symbol;
            } else {
                optSymbol = `NIFTY ${recommendedStrike} ${optType}`;
            }

            estPremium = isOptionSelling ? Math.max(90, Math.round(135 + ((d.ltp - recommendedStrike) * 0.55))) : Math.max(75, Math.round(115 + (recommendedStrike - d.ltp) * 0.65));
            optEntryStr = isOptionSelling ? `Collect ₹${estPremium}` : `₹${estPremium - 3} - ₹${estPremium + 2}`;
            optSlStr = isOptionSelling ? `₹${estPremium + 28}` : `₹${Math.max(10, estPremium - 18)}`;
            optTgtStr = isOptionSelling ? `₹${Math.max(15, estPremium - 75)}` : `₹${estPremium + 42}`;

            if (elOptBadge) {
                elOptBadge.textContent = isOptionSelling ? '👑 SELL CALL (ITM)' : 'BUY PUT (PE)';
                elOptBadge.className = 'px-1.5 py-0.2 rounded text-[9px] font-black bg-rose-500 text-white uppercase';
            }
            if (elOptStrike) elOptStrike.textContent = optSymbol;
            if (elOptEntry) elOptEntry.textContent = optEntryStr;
            if (elOptSlTgt) elOptSlTgt.textContent = `SL: ${optSlStr} | TGT: ${optTgtStr}`;

        } else {
            optAction = 'WAIT';
            optSymbol = `NIFTY ${atmRounded} (WAIT)`;
            optEntryStr = 'Stand Aside';
            optSlStr = 'No Position';
            optTgtStr = 'Range Bound';

            if (elOptBadge) {
                elOptBadge.textContent = 'STAND ASIDE';
                elOptBadge.className = 'px-1.5 py-0.2 rounded text-[9px] font-bold bg-slate-800 text-slate-400';
            }
            if (elOptStrike) elOptStrike.textContent = optSymbol;
            if (elOptEntry) elOptEntry.textContent = optEntryStr;
            if (elOptSlTgt) elOptSlTgt.textContent = 'SL: -- | TGT: --';
        }

        // Cache setup for 1-click clipboard copy
        state.currentOptionTrade = {
            action: optAction,
            symbol: optSymbol,
            entry: optEntryStr,
            sl: optSlStr,
            target: optTgtStr,
            lotSize: 25,
            confluence: totalConfluence,
            drift: `${parseFloat((d.microPrice - d.ltp).toFixed(2))} pts`
        };

        // Auto-Log High Probability Opportunity into Journal
        if (alertSettings.enableConfluence && optAction !== 'WAIT' && (alertSettings.autoLog || zeroClickSettings.autoLog || zeroClickSettings.forwardToZeroClick)) {
            if (state.feedMode !== 'live' || isMarketHours()) {
                const journalSignalKey = `${optAction}_${recommendedStrike}_${unified?.candle_time || 'live'}`;
                if (state.lastLoggedJournalSignalKey !== journalSignalKey) {
                    state.lastLoggedJournalSignalKey = journalSignalKey;
                    const isBuy = isBuyQualified;
                    const alignedCount = isBuy ? bullPillarsCount : bearPillarsCount;
                    logOpportunityCall({
                        action: optAction,
                        symbol: optSymbol,
                        strike: recommendedStrike,
                        optType: isOptionSelling ? (isBuy ? 'PE' : 'CE') : (isBuy ? 'CE' : 'PE'),
                        slPrice: isBuy ? (d.ltp - 18) : (d.ltp + 18),
                        targetPrice: isBuy ? (d.ltp + 42) : (d.ltp - 42),
                        optEstEntry: estPremium,
                        optEstSl: isOptionSelling ? estPremium + 28 : Math.max(10, estPremium - 18),
                        optEstTgt: isOptionSelling ? Math.max(15, estPremium - 75) : estPremium + 42,
                        confluence: totalConfluence,
                        alignedPillars: alignedCount,
                        rationale: tradeRationale ? tradeRationale.textContent.trim() : 'Confluence signal'
                    });
                }
            }
        }
    }

    function triggerAlertAudio(type) {
        if (!state.soundEnabled || !alertSettings.soundEnabled || !alertSettings.soundStrategy) return;
        const now = Date.now();
        if (now - state.lastAlertTime < 30000) return;
        state.lastAlertTime = now;

        playSynthesizedAlert(alertSettings.soundProfile || 'crystal', type);
    }

    // ── 15. JOURNAL LOGGING & OUTCOME VERIFICATION ENGINE ──
    async function logOpportunityCall(tradeSetup) {
        if (!alertSettings.autoLog && !zeroClickSettings.autoLog && !zeroClickSettings.forwardToZeroClick) return;
        if (state.feedMode === 'live' && !isMarketHours()) return;

        // Strict Confluence Guard: If strict confluence is active, reject any signal not 100% aligned with active pillars!
        if (alertSettings.strictConfluence) {
            const isBuyCheck = tradeSetup.action.includes('CALL') || tradeSetup.action.includes('BUY') || (tradeSetup.signalType && tradeSetup.signalType.includes('BUY')) || (tradeSetup.action.includes('SELL PUT'));
            const isQual = isBuyCheck ? state.confluenceState?.meetsStrictBull : state.confluenceState?.meetsStrictBear;
            if (isQual === false) {
                console.log('⛔ [Strict Confluence Filter] Rejected trade setup not meeting full active confluence:', tradeSetup.action);
                return;
            }
        }

        const now = Date.now();
        if (now - state.lastSignalLogTime < 15000) return; // 15s debounce between calls
        state.lastSignalLogTime = now;

        try {
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';
            
            const entryPrice = parseFloat(tradeSetup.entryPrice || state.depthData.ltp);
            const isBuy = tradeSetup.action.includes('CALL') || tradeSetup.action.includes('BUY') || (tradeSetup.signalType && tradeSetup.signalType.includes('BUY')) || (tradeSetup.action.includes('SELL PUT'));

            let slPrice = parseFloat(tradeSetup.slPrice);
            let targetPrice = parseFloat(tradeSetup.targetPrice);

            // Dynamically restructure SL and Target if custom 0Click settings are active
            if (zeroClickSettings.forwardToZeroClick) {
                const buf = parseFloat(zeroClickSettings.slBufferPts) || 15;
                const tp1 = parseFloat(zeroClickSettings.targetTp1Pts) || 100;

                if (zeroClickSettings.slMode === 'fixed_pts') {
                    slPrice = isBuy ? (entryPrice - buf) : (entryPrice + buf);
                } else if (tradeSetup.slPrice) {
                    slPrice = isBuy ? Math.min(entryPrice - 5, parseFloat(tradeSetup.slPrice) - buf) : Math.max(entryPrice + 5, parseFloat(tradeSetup.slPrice) + buf);
                } else {
                    slPrice = isBuy ? (entryPrice - buf) : (entryPrice + buf);
                }

                if (tp1 > 0) {
                    targetPrice = isBuy ? (entryPrice + tp1) : (entryPrice - tp1);
                }
            }

            // Capture complete 4-5 multi-engine factors snapshot
            const sigs = state.strategySignals?.factors || {};
            const d = state.depthData;
            const factorsSnapshot = tradeSetup.factors || {
                breadth: {
                    name: 'NIFTY 50 Stocks Breadth',
                    signal: sigs.market_breadth?.signal || (isBuy ? 'BULLISH' : 'BEARISH'),
                    score: sigs.market_breadth?.score || (isBuy ? 80 : 20),
                    green_weight: sigs.market_breadth?.green_weight,
                    red_weight: sigs.market_breadth?.red_weight,
                    green_count: sigs.market_breadth?.green_count,
                    red_count: sigs.market_breadth?.red_count,
                    green_count_pct: sigs.market_breadth?.green_count_pct,
                    red_count_pct: sigs.market_breadth?.red_count_pct,
                    advances: sigs.market_breadth?.advances ?? (isBuy ? 40 : 10),
                    declines: sigs.market_breadth?.declines ?? (isBuy ? 10 : 40),
                    details: sigs.market_breadth?.details || 'NIFTY 50 stock breadth'
                },
                options_flow: {
                    name: 'NIFTY Options Flow Parity',
                    signal: sigs.options_flow?.signal || (isBuy ? 'BULLISH' : 'BEARISH'),
                    score: isBuy ? (sigs.options_flow?.bull_flow_pct || 75) : (sigs.options_flow?.bear_flow_pct || 75),
                    bull_flow_pct: sigs.options_flow?.bull_flow_pct,
                    bear_flow_pct: sigs.options_flow?.bear_flow_pct,
                    details: sigs.options_flow?.details || 'Options Flow'
                },
                oi_flow: {
                    name: 'Options Flow Parity',
                    signal: sigs.options_flow?.signal || (isBuy ? 'BULLISH' : 'BEARISH'),
                    score: isBuy ? (sigs.options_flow?.bull_flow_pct || 75) : (sigs.options_flow?.bear_flow_pct || 75),
                    pcr: sigs.trending_oi?.pcr || sigs.oi_buildup?.pcr || 1.0,
                    details: sigs.options_flow?.details || 'Options Flow'
                },
                trending_oi: {
                    name: 'Trending OI & Sentiment',
                    signal: sigs.trending_oi?.signal || (isBuy ? 'BULLISH' : 'BEARISH'),
                    pcr: sigs.trending_oi?.pcr || sigs.oi_buildup?.pcr || 1.0,
                    diff_oi: sigs.trending_oi?.diff_oi || 0,
                    score: sigs.trending_oi?.score || 50,
                    details: sigs.trending_oi?.details || 'Trending OI'
                },
                dom_depth: {
                    name: '30-Level Order Book (DOM)',
                    signal: d.obi30 > 12 ? 'BULLISH' : (d.obi30 < -12 ? 'BEARISH' : 'NEUTRAL'),
                    score: Math.round(50 + (d.obi30 * 0.45)),
                    obi: d.obi30,
                    near_obi: d.obi5,
                    mid_obi: d.obi10,
                    drift: parseFloat((d.microPrice - d.ltp).toFixed(2)),
                    stack: d.bidStack ? `${d.bidStack.count}L Bull Stack` : (d.askStack ? `${d.askStack.count}L Bear Stack` : null),
                    wall: d.heavyBidBlock ? `Bid Wall (${d.heavyBidBlock.qty.toLocaleString()})` : (d.heavyAskBlock ? `Ask Wall (${d.heavyAskBlock.qty.toLocaleString()})` : null),
                    vpoc_price: d.vpoc?.price || null,
                    vpoc_volume: d.vpoc?.volume || 0,
                    vpoc_role: d.vpoc?.isSupport ? 'Absorption Support' : 'Trap Resistance',
                    cvd: state.cvd?.current || 0,
                    cvd_divergence: state.cvd?.divergence || null,
                    book_slope_ratio: state.bookSlope?.ratio || 1.0,
                    bid_slope: state.bookSlope?.bidSlopeNear || 0,
                    ask_slope: state.bookSlope?.askSlopeNear || 0
                },
                meta: {
                    strict_mode: !!alertSettings.strictConfluence,
                    aligned_pillars: tradeSetup.alignedPillars || 4
                }
            };

            // Enforce Daily Trade Cap for Broker / 0Click API Execution
            const totalDispatched = getApiDispatchedCount();
            const isCapActive = zeroClickSettings.enableDailyCap !== false && parseInt(zeroClickSettings.maxDailyTrades, 10) > 0;
            const maxTradesAllowed = isCapActive ? parseInt(zeroClickSettings.maxDailyTrades, 10) : 0;
            const isTradeCapReached = isCapActive && (totalDispatched >= maxTradesAllowed);

            const isTimeAllowed = isApiTimePermitted();
            let finalTriggerReason = tradeSetup.rationale || 'Liquidity event';
            if (!isTimeAllowed) {
                const startTimeStr = zeroClickSettings.apiStartTime || '09:30';
                finalTriggerReason += ` · 🔒 [Pre-${startTimeStr} Filter: Signal Logged Only, API Locked]`;
            } else if (isTradeCapReached) {
                finalTriggerReason += ` · 🔒 [Daily API Cap Reached: ${totalDispatched}/${maxTradesAllowed} - Signal Logged Only]`;
            }

            const payload = {
                mode: state.feedMode,
                symbol: state.symbol || 'NIFTY',
                signal_type: tradeSetup.signalType || (isBuy ? 'BUY_CE' : 'SELL_PE'),
                action: tradeSetup.action,
                instrument: tradeSetup.symbol || state.activeInstrumentKey || 'NIFTY FUT',
                spot_price: state.depthData.ltp,
                future_price: state.depthData.ltp,
                entry_price: entryPrice,
                stop_loss: parseFloat(slPrice.toFixed(2)),
                target_price: parseFloat(targetPrice.toFixed(2)),
                opt_strike: tradeSetup.strike || Math.round(state.depthData.ltp / 50) * 50,
                opt_type: tradeSetup.optType || (tradeSetup.action.includes('PE') ? 'PE' : 'CE'),
                opt_entry: tradeSetup.optEstEntry || 135,
                opt_sl: tradeSetup.optEstSl || 115,
                opt_target: tradeSetup.optEstTgt || 175,
                confluence_score: tradeSetup.confluence || 50,
                obi_pct: state.depthData.obi30,
                micro_drift: parseFloat((state.depthData.microPrice - state.depthData.ltp).toFixed(2)),
                trigger_reason: finalTriggerReason,

                // Multi-engine snapshot
                factors: factorsSnapshot,

                // 0Click.in Trade Webhook Integration fields (Restricted by time window and user daily cap)
                dispatch_webhook: !!zeroClickSettings.forwardToZeroClick && !isTradeCapReached && isTimeAllowed,
                api_start_time: zeroClickSettings.apiStartTime || '09:30',
                enable_time_restriction: zeroClickSettings.enableTimeRestriction !== false,
                max_daily_trades: maxTradesAllowed,
                webhook_url: zeroClickSettings.webhookUrl || 'https://0click.in/api/webhook/tradingview',
                webhook_token: zeroClickSettings.webhookToken || '',
                execution_mode: zeroClickSettings.mode || 'SIMULATION',
                lots: parseInt(zeroClickSettings.lots || 1, 10),
                trade_style: zeroClickSettings.tradeStyle || 'OPTION_SELLING',
                protection_basis: zeroClickSettings.protectionBasis || 'STRIKE',
                sl_pts: zeroClickSettings.slPts || 20,
                tp_pts: zeroClickSettings.tpPts || 20,
                mtm_target: zeroClickSettings.mtmTarget || null,
                mtm_loss: zeroClickSettings.mtmLoss || null,
                auto_trailing_loss: !!zeroClickSettings.mtmAutoTrail
            };

            const resp = await fetch(`{{ route('api.order-flow.log-signal') }}`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json'
                },
                body: JSON.stringify(payload)
            });

            const res = await resp.json();
            if (res.success && res.data && res.data.id) {
                state.activeLoggedSignals.push(res.data);
                refreshSignalLogs();

                if (res.webhook_result) {
                    console.log('⚡ 0Click Webhook Dispatched:', res.webhook_result);
                }
            }
        } catch (e) {
            console.error('Failed logging opportunity call:', e);
        }
    }

    let isCheckingSignalsOutcome = false;
    async function checkActiveSignalsOutcome(currentLtp) {
        if (!currentLtp || isNaN(currentLtp) || currentLtp <= 0) return;
        if (!state.activeLoggedSignals || !Array.isArray(state.activeLoggedSignals) || state.activeLoggedSignals.length === 0) return;
        if (isCheckingSignalsOutcome) return;

        isCheckingSignalsOutcome = true;
        try {
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';

            for (let i = state.activeLoggedSignals.length - 1; i >= 0; i--) {
                const sig = state.activeLoggedSignals[i];
                if (!sig) continue;

                const sigTypeStr = (sig.signal_type || '').toUpperCase();
                const actionStr = (sig.action || '').toUpperCase();
                const isBuy = (sigTypeStr === 'BUY_CE' || sigTypeStr === 'BUY' || actionStr.includes('CALL') || actionStr.includes('BUY') || actionStr.includes('SELL PUT'));

                const entryP = parseFloat(sig.entry_price || 0);
                const targetP = parseFloat(sig.target_price || 0);
                const slP = parseFloat(sig.stop_loss || 0);

                if (!entryP) continue;

                const pnlPts = isBuy ? (currentLtp - entryP) : (entryP - currentLtp);

                sig.max_favorable_pts = Math.max(sig.max_favorable_pts || 0, pnlPts);
                sig.max_adverse_pts = Math.min(sig.max_adverse_pts || 0, pnlPts);

                let newStatus = null;
                if (isBuy) {
                    if (targetP > 0 && currentLtp >= targetP) newStatus = 'TARGET_HIT';
                    else if (slP > 0 && currentLtp <= slP) newStatus = 'STOPPED_OUT';
                } else {
                    if (targetP > 0 && currentLtp <= targetP) newStatus = 'TARGET_HIT';
                    else if (slP > 0 && currentLtp >= slP) newStatus = 'STOPPED_OUT';
                }

                if (newStatus) {
                    state.activeLoggedSignals.splice(i, 1);
                    try {
                        await fetch(`{{ route('api.order-flow.update-outcome') }}`, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': csrfToken,
                                'Accept': 'application/json'
                            },
                            body: JSON.stringify({
                                id: sig.id,
                                status: newStatus,
                                exit_price: currentLtp,
                                pnl_points: parseFloat(pnlPts.toFixed(2)),
                                max_favorable_pts: parseFloat((sig.max_favorable_pts || 0).toFixed(2)),
                                max_adverse_pts: parseFloat((sig.max_adverse_pts || 0).toFixed(2))
                            })
                        });
                        refreshSignalLogs();
                    } catch(e) {}
                }
            }
        } finally {
            isCheckingSignalsOutcome = false;
        }
    }

    window.setJournalFilter = function(filter) {
        state.journalFilter = filter || 'ALL';
        updateJournalFilterUI();
        renderJournalLogsUI();
    };

    function updateJournalFilterUI() {
        const f = state.journalFilter || 'ALL';
        const btnAll = document.getElementById('btn-jfilter-all');
        const btnHit = document.getElementById('btn-jfilter-hit');
        const btnStop = document.getElementById('btn-jfilter-stop');
        const btnActive = document.getElementById('btn-jfilter-active');
        const cardHit = document.getElementById('card-filter-hit');
        const cardStop = document.getElementById('card-filter-stop');

        if (btnAll) btnAll.className = 'px-2 py-0.5 rounded text-[10px] font-bold transition cursor-pointer ' + (f === 'ALL' ? 'bg-indigo-600 text-white shadow-xs ring-1 ring-indigo-400/50' : 'bg-slate-900 text-slate-400 hover:text-white');
        if (btnHit) btnHit.className = 'px-2 py-0.5 rounded text-[10px] font-bold transition cursor-pointer ' + (f === 'TARGET_HIT' ? 'bg-emerald-600 text-white font-black shadow-xs ring-1 ring-emerald-400/50' : 'bg-slate-900 text-slate-400 hover:text-emerald-300');
        if (btnStop) btnStop.className = 'px-2 py-0.5 rounded text-[10px] font-bold transition cursor-pointer ' + (f === 'STOPPED_OUT' ? 'bg-rose-600 text-white font-black shadow-xs ring-1 ring-rose-400/50' : 'bg-slate-900 text-slate-400 hover:text-rose-300');
        if (btnActive) btnActive.className = 'px-2 py-0.5 rounded text-[10px] font-bold transition cursor-pointer ' + (f === 'ACTIVE' ? 'bg-amber-600 text-white font-black shadow-xs ring-1 ring-amber-400/50' : 'bg-slate-900 text-slate-400 hover:text-amber-300');

        if (cardHit) {
            if (f === 'TARGET_HIT') {
                cardHit.classList.add('bg-emerald-500/30', 'ring-1', 'ring-emerald-400');
            } else {
                cardHit.classList.remove('bg-emerald-500/30', 'ring-1', 'ring-emerald-400');
            }
        }
        if (cardStop) {
            if (f === 'STOPPED_OUT') {
                cardStop.classList.add('bg-rose-500/30', 'ring-1', 'ring-rose-400');
            } else {
                cardStop.classList.remove('bg-rose-500/30', 'ring-1', 'ring-rose-400');
            }
        }
    }

    function renderJournalLogsUI() {
        const container = document.getElementById('journal-logs-container');
        if (!container) return;

        const allLogs = state.cachedJournalLogs || [];
        const allCount = allLogs.length;
        const hitCount = allLogs.filter(l => l.status === 'TARGET_HIT').length;
        const stopCount = allLogs.filter(l => l.status === 'STOPPED_OUT').length;
        const activeCount = allLogs.filter(l => l.status === 'ACTIVE').length;

        const cAll = document.getElementById('count-jfilter-all');
        const cHit = document.getElementById('count-jfilter-hit');
        const cStop = document.getElementById('count-jfilter-stop');
        const cActive = document.getElementById('count-jfilter-active');
        if (cAll) cAll.textContent = allCount;
        if (cHit) cHit.textContent = hitCount;
        if (cStop) cStop.textContent = stopCount;
        if (cActive) cActive.textContent = activeCount;

        const f = state.journalFilter || 'ALL';
        let filtered = allLogs;
        if (f === 'TARGET_HIT') filtered = allLogs.filter(l => l.status === 'TARGET_HIT');
        else if (f === 'STOPPED_OUT') filtered = allLogs.filter(l => l.status === 'STOPPED_OUT');
        else if (f === 'ACTIVE') filtered = allLogs.filter(l => l.status === 'ACTIVE');

        if (filtered.length === 0) {
            let emptyMsg = 'No trade signals logged yet today. Waiting for setup triggers...';
            if (f === 'TARGET_HIT') emptyMsg = 'No Target Hits recorded yet today.';
            else if (f === 'STOPPED_OUT') emptyMsg = 'No Stopped Out trades recorded yet today.';
            else if (f === 'ACTIVE') emptyMsg = 'No Active setups running right now.';
            container.innerHTML = `<div class="text-center py-6 text-slate-500 text-[10px]">${emptyMsg}</div>`;
            return;
        }

        let html = '';
        filtered.forEach(l => {
            if (!l) return;
            const actionStr = (l.action || '').toUpperCase();
            const sigTypeStr = (l.signal_type || '').toUpperCase();
            const isBuy = actionStr.includes('CALL') || actionStr.includes('BUY') || sigTypeStr.includes('BUY') || actionStr.includes('SELL PUT');
            
            let statusBadge = '';
            if (l.status === 'TARGET_HIT') {
                statusBadge = `<span class="px-2 py-0.5 rounded text-[9.5px] font-black bg-emerald-500 text-slate-950 uppercase shadow-xs">TARGET HIT (+${l.pnl_points} pts)</span>`;
            } else if (l.status === 'STOPPED_OUT') {
                statusBadge = `<span class="px-2 py-0.5 rounded text-[9.5px] font-black bg-rose-500 text-white uppercase shadow-xs">STOPPED (${l.pnl_points} pts)</span>`;
            } else {
                statusBadge = `<span class="px-2 py-0.5 rounded text-[9.5px] font-bold bg-amber-500/20 text-amber-300 border border-amber-500/40 animate-pulse">ACTIVE (${l.max_favorable_pts > 0 ? '+' + l.max_favorable_pts : '0'} MFE)</span>`;
            }

            // Parse Notes (supports JSON format and legacy strings)
            let parsedNotes = {};
            try {
                parsedNotes = typeof l.notes === 'string' ? JSON.parse(l.notes) : (l.notes || {});
            } catch(e) {
                parsedNotes = { webhook: l.notes };
            }

            const webhookStatus = parsedNotes.webhook || (typeof l.notes === 'string' && l.notes.includes('0Click:') ? l.notes : null);
            const tradeStyle = parsedNotes.trade_style || (l.action.includes('SELL') ? 'OPTION_SELLING' : 'OPTION_BUYING');
            const factors = parsedNotes.factors || null;

            const isSentTo0Click = (webhookStatus && webhookStatus.includes('SENT')) || (typeof l.notes === 'string' && l.notes.includes('0Click: SENT'));
            const isError0Click = (webhookStatus && webhookStatus.includes('ERR')) || (typeof l.notes === 'string' && l.notes.includes('0Click: FAILED'));

            let webhookBadge = '';
            if (isSentTo0Click) {
                webhookBadge = `<span class="px-2 py-0.5 rounded text-[9.5px] font-mono font-black bg-purple-500 text-white shadow-xs flex items-center gap-1 shadow-purple-900/40" title="${webhookStatus || 'Sent to 0Click'}"><span class="animate-pulse">⚡</span> 0CLICK: SENT</span>`;
            } else if (isError0Click) {
                webhookBadge = `<span class="px-1.5 py-0.5 rounded text-[9px] font-mono font-bold bg-rose-500/20 text-rose-300 border border-rose-500/40" title="${webhookStatus}">⚡ 0CLICK: ERR</span>`;
            }

            // Distinct visual highlight for Journal entries that have been dispatched to 0Click API
            const cardHighlightClass = isSentTo0Click
                ? 'border-purple-500/80 ring-1 ring-purple-500/50 bg-gradient-to-r from-purple-950/25 via-slate-950 to-slate-950 shadow-lg shadow-purple-950/30 border-l-4 border-l-purple-400'
                : (isBuy ? 'border-emerald-800/50 shadow-emerald-950/20' : 'border-rose-800/50 shadow-rose-950/20');

            const dispatchedPill = isSentTo0Click
                ? `<span class="px-1.5 py-0.2 rounded text-[8.5px] font-mono font-bold text-purple-300 bg-purple-950/90 border border-purple-500/50 flex items-center gap-1"><span>✓</span> API DISPATCHED</span>`
                : '';

            const actionBadgeText = l.action.includes('WALL') 
                ? (isBuy ? '🛡️ BUY WALL' : '🚧 SELL WALL') 
                : (l.action.includes('STACK') 
                    ? (isBuy ? '🌊 BUY STACK' : '🌊 SELL STACK') 
                    : (isBuy ? '▲ CALL / LONG' : '▼ PUT / SHORT'));

            const styleBadge = tradeStyle === 'OPTION_SELLING'
                ? `<span class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-amber-500/15 text-amber-300 border border-amber-500/30">👑 SELL (DECAY)</span>`
                : `<span class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-sky-500/15 text-sky-300 border border-sky-500/30">🚀 BUY (MOMENTUM)</span>`;

            // Evaluate multi-engine alignment count and format 4-pillar scorecard
            let factorGridHtml = '';
            let alignmentBadge = '';
            
            const targetDir = isBuy ? 'BULLISH' : 'BEARISH';
            const bSig = factors?.breadth?.signal || 'NEUTRAL';
            const oSig = factors?.options_flow?.signal || factors?.oi_flow?.signal || 'NEUTRAL';
            const qSig = factors?.trending_oi?.signal || 'NEUTRAL';
            const dSig = factors?.dom_depth?.signal || (l.obi_pct > 10 ? 'BULLISH' : (l.obi_pct < -10 ? 'BEARISH' : 'NEUTRAL'));

            const engines = [
                { label: '🏢 Stocks', sig: bSig, active: alertSettings.enablePillar1 !== false },
                { label: '📊 Options', sig: oSig, active: alertSettings.enablePillar2 !== false },
                { label: '📈 Trending OI', sig: qSig, active: alertSettings.enablePillar3 !== false },
                { label: '🌊 30-Depth Book', sig: dSig, active: alertSettings.enablePillar4 !== false }
            ];

            const activeCount = engines.filter(e => e.active).length || 4;
            let alignedCount = 0;
            engines.forEach(e => {
                if (e.active && e.sig === targetDir) alignedCount++;
            });

            if (alignedCount === activeCount && activeCount > 0) {
                alignmentBadge = `<span class="px-2 py-0.5 rounded text-[9.5px] font-black bg-emerald-500/30 text-emerald-300 border border-emerald-400 shadow-[0_0_8px_rgba(16,185,129,0.3)] animate-pulse">🎯 ${activeCount}/${activeCount} FULL CONFLUENCE</span>`;
            } else if (alignedCount >= Math.max(1, activeCount - 1)) {
                alignmentBadge = `<span class="px-2 py-0.5 rounded text-[9.5px] font-bold bg-indigo-500/20 text-indigo-300 border border-indigo-500/40">⚡ ${alignedCount}/${activeCount} ALIGNMENT</span>`;
            } else {
                alignmentBadge = `<span class="px-2 py-0.5 rounded text-[9.5px] font-mono text-slate-400 bg-slate-900 border border-slate-800">${alignedCount}/${activeCount} Align</span>`;
            }

            // Extract exact values for the 4 pillars
            let bVal = '--';
            if (factors?.breadth?.green_weight !== undefined && factors?.breadth?.red_weight !== undefined) {
                bVal = isBuy 
                    ? `${factors.breadth.green_weight}%W · ${factors.breadth.green_count}S`
                    : `${factors.breadth.red_weight}%W · ${factors.breadth.red_count}S`;
            } else if (factors?.breadth?.advances !== undefined && factors?.breadth?.declines !== undefined) {
                bVal = `${factors.breadth.advances}A / ${factors.breadth.declines}D`;
            } else {
                bVal = factors?.breadth?.score ? `${factors.breadth.score}% Score` : (isBuy ? '80%W · 40S' : '80%W · 40S');
            }

            let oVal = '--';
            if (factors?.options_flow?.bull_flow_pct !== undefined && factors?.options_flow?.bear_flow_pct !== undefined) {
                oVal = isBuy 
                    ? `${factors.options_flow.bull_flow_pct}% Bull`
                    : `${factors.options_flow.bear_flow_pct}% Bear`;
            } else if (factors?.oi_flow?.score !== undefined) {
                oVal = `${factors.oi_flow.score}% Flow`;
            } else if (factors?.oi_flow?.pcr) {
                oVal = `${Number(factors.oi_flow.pcr).toFixed(2)} PCR`;
            } else {
                oVal = isBuy ? '75% Bull' : '75% Bear';
            }

            let qVal = '--';
            if (factors?.trending_oi?.pcr !== undefined) {
                const diffStr = factors.trending_oi.diff_oi ? ` (${factors.trending_oi.diff_oi > 0 ? '+' : ''}${Math.round(factors.trending_oi.diff_oi/100000)}L)` : '';
                qVal = `${Number(factors.trending_oi.pcr).toFixed(2)} PCR${diffStr}`;
            } else if (factors?.trending_oi?.pop_pct !== undefined) {
                qVal = `${factors.trending_oi.pop_pct}% POP`;
            } else {
                qVal = `${factors?.trending_oi?.score || 50}% Score`;
            }

            const dVal = factors?.dom_depth?.obi !== undefined 
                ? `${factors.dom_depth.obi > 0 ? '+' : ''}${factors.dom_depth.obi}% OBI`
                : (l.obi_pct !== undefined && l.obi_pct !== null ? `${l.obi_pct > 0 ? '+' : ''}${l.obi_pct}% OBI` : (isBuy ? '+14.6% OBI' : '-16.2% OBI'));

            const getPillarSigBadge = (sig, isActive) => {
                if (!isActive) return '<span class="text-slate-600 font-bold text-[9px]">OFF</span>';
                if (sig === 'BULLISH') return '<span class="text-emerald-400 font-black text-[9.5px]">▲ BULL</span>';
                if (sig === 'BEARISH') return '<span class="text-rose-400 font-black text-[9.5px]">▼ BEAR</span>';
                return '<span class="text-slate-400 font-bold text-[9.5px]">— NEUT</span>';
            };

            const p1On = alertSettings.enablePillar1 !== false;
            const p2On = alertSettings.enablePillar2 !== false;
            const p3On = alertSettings.enablePillar3 !== false;
            const p4On = alertSettings.enablePillar4 !== false;

            factorGridHtml = `
            <div class="grid grid-cols-4 gap-1.5 pt-1.5 border-t border-slate-900/90 text-xs font-mono">
                <div class="p-1.5 rounded-lg bg-slate-900/90 border border-slate-800 text-center space-y-0.5 ${p1On ? '' : 'opacity-40'}">
                    <span class="text-slate-400 block text-[9px] font-bold font-sans truncate">🏢 NIFTY 50</span>
                    <div class="font-mono font-black text-amber-200 text-[10px] truncate leading-tight">${bVal}</div>
                    <div>${getPillarSigBadge(bSig, p1On)}</div>
                </div>
                <div class="p-1.5 rounded-lg bg-slate-900/90 border border-slate-800 text-center space-y-0.5 ${p2On ? '' : 'opacity-40'}">
                    <span class="text-slate-400 block text-[9px] font-bold font-sans truncate">📊 Opt Flow</span>
                    <div class="font-mono font-black text-cyan-300 text-[10px] truncate leading-tight">${oVal}</div>
                    <div>${getPillarSigBadge(oSig, p2On)}</div>
                </div>
                <div class="p-1.5 rounded-lg bg-slate-900/90 border border-slate-800 text-center space-y-0.5 ${p3On ? '' : 'opacity-40'}">
                    <span class="text-slate-400 block text-[9px] font-bold font-sans truncate">📈 Trend OI</span>
                    <div class="font-mono font-black text-indigo-300 text-[10px] truncate leading-tight">${qVal}</div>
                    <div>${getPillarSigBadge(qSig, p3On)}</div>
                </div>
                <div class="p-1.5 rounded-lg bg-slate-900/90 border border-slate-800 text-center space-y-0.5 ${p4On ? '' : 'opacity-40'}">
                    <span class="text-slate-400 block text-[9px] font-bold font-sans truncate">🌊 30D Book</span>
                    <div class="font-mono font-black text-amber-300 text-[10px] truncate leading-tight">${dVal}</div>
                    <div>${getPillarSigBadge(dSig, p4On)}</div>
                </div>
            </div>
            `;

            // Recommended Option Strike badge
            let optContractSnippet = '';
            if (l.opt_strike) {
                optContractSnippet = `
                <div class="flex items-center justify-between text-[10px] font-mono px-2 py-1 rounded-lg bg-slate-900/80 border border-slate-800/90 text-slate-300 flex-wrap gap-1">
                    <span class="text-amber-300 font-black truncate">⚡ Option: NIFTY ${l.opt_strike} ${l.opt_type}</span>
                    <span class="text-slate-300 text-[9.5px]">Entry: <strong class="text-white">₹${l.opt_entry || '--'}</strong> | SL: <strong class="text-rose-400">₹${l.opt_sl || '--'}</strong> | TGT: <strong class="text-emerald-400">₹${l.opt_target || '--'}</strong></span>
                </div>
                `;
            }

            const isCardExpanded = state.expandedJournalCardIds && state.expandedJournalCardIds.has(l.id);

            html += `
            <div id="journal-card-${l.id}" class="rounded-xl bg-slate-950 border ${cardHighlightClass} text-xs shadow-lg transition duration-200 overflow-hidden">
                {{-- Single Row Header: Default Always Visible (1 Compact Row) --}}
                <div onclick="toggleJournalCard(${l.id})" class="flex items-center justify-between gap-1.5 p-2 px-2.5 cursor-pointer hover:bg-slate-900/60 transition select-none flex-wrap sm:flex-nowrap">
                    <div class="flex items-center gap-1.5 font-mono flex-wrap">
                        <span class="text-slate-400 text-[10px] font-bold shrink-0">${l.signal_time}</span>
                        <span class="px-1.5 py-0.2 rounded font-black text-[9px] ${isBuy ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/40' : 'bg-rose-500/20 text-rose-300 border border-rose-500/40'}">
                            ${actionBadgeText}
                        </span>
                        ${styleBadge}
                        ${dispatchedPill}
                        <span class="font-black text-white text-xs truncate max-w-[130px] sm:max-w-[170px]">${l.instrument}</span>
                        ${l.opt_strike ? `<span class="text-amber-300 font-mono font-bold text-[9.5px] hidden sm:inline-block">⚡ ${l.opt_strike} ${l.opt_type}</span>` : ''}
                    </div>
                    <div class="flex items-center gap-1.5 shrink-0 ml-auto">
                        ${alignmentBadge}
                        ${webhookBadge}
                        ${statusBadge}
                        <button type="button" class="w-5 h-5 flex items-center justify-center rounded text-slate-400 hover:text-white hover:bg-slate-800 transition text-[9px]" title="Toggle Details">
                            <span id="journal-chevron-${l.id}">${isCardExpanded ? '▲' : '▼'}</span>
                        </button>
                    </div>
                </div>

                {{-- Collapsible Details Body (DEFAULT TO HIDE) --}}
                <div id="journal-body-${l.id}" class="${isCardExpanded ? '' : 'hidden '}p-2.5 pt-0 space-y-2 border-t border-slate-900/90 text-xs">
                    ${optContractSnippet}

                    <div class="text-[10.5px] text-amber-300/95 font-sans leading-tight pt-1">${l.trigger_reason || l.action}</div>
                    
                    <div class="flex items-center justify-between text-[10.5px] text-slate-300 font-mono pt-1.5 border-t border-slate-900 flex-wrap gap-1.5">
                        <div class="flex items-center gap-2 flex-wrap">
                            <span>Entry: <strong class="text-white">₹${l.entry_price}</strong></span>
                            <span class="text-rose-400 font-semibold">SL: ₹${l.stop_loss}</span>
                            <span class="text-emerald-400 font-semibold">TGT: ₹${l.target_price}</span>
                            <span class="text-amber-300 font-bold bg-slate-900 px-1.5 py-0.2 rounded border border-slate-800">${l.confluence_score}% Conf</span>
                        </div>
                        <div>
                            ${isSentTo0Click 
                                ? `<button type="button" onclick="event.stopPropagation(); confirmAndDispatchJournalItem(${l.id}, this)" class="px-2 py-0.5 rounded-lg bg-purple-950 hover:bg-purple-900 border border-purple-500/60 text-purple-200 text-[9.5px] font-bold transition flex items-center gap-1 cursor-pointer active:scale-95 shadow-xs" title="Already sent to 0Click API. Click to re-dispatch this trade to broker">
                                     <span>⚡ Re-send API</span>
                                   </button>`
                                : `<button type="button" onclick="event.stopPropagation(); confirmAndDispatchJournalItem(${l.id}, this)" class="px-2.5 py-0.5 rounded-lg bg-gradient-to-r from-purple-600 to-indigo-600 hover:from-purple-500 hover:to-indigo-500 text-white text-[9.5px] font-bold shadow-md hover:shadow-purple-500/30 transition flex items-center gap-1 cursor-pointer active:scale-95" title="Click to review and safely send this trade to Broker / 0Click API">
                                     <span class="text-amber-300 font-black">⚡</span>
                                     <span>Send to 0Click</span>
                                   </button>`
                            }
                        </div>
                    </div>

                    ${factorGridHtml}
                </div>
            </div>
            `;
        });

        container.innerHTML = html;
    }

    state.expandedJournalCardIds = state.expandedJournalCardIds || new Set();

    window.toggleJournalCard = function(id) {
        const body = document.getElementById(`journal-body-${id}`);
        const chevron = document.getElementById(`journal-chevron-${id}`);
        if (!body) return;
        state.expandedJournalCardIds = state.expandedJournalCardIds || new Set();
        if (body.classList.contains('hidden')) {
            body.classList.remove('hidden');
            if (chevron) chevron.textContent = '▲';
            state.expandedJournalCardIds.add(id);
        } else {
            body.classList.add('hidden');
            if (chevron) chevron.textContent = '▼';
            state.expandedJournalCardIds.delete(id);
        }
    };

    window.toggleAllJournalCards = function() {
        const bodies = document.querySelectorAll('[id^="journal-body-"]');
        if (!bodies.length) return;
        const anyHidden = Array.from(bodies).some(b => b.classList.contains('hidden'));
        state.expandedJournalCardIds = state.expandedJournalCardIds || new Set();
        bodies.forEach(b => {
            const idStr = b.id.replace('journal-body-', '');
            const id = parseInt(idStr, 10);
            const chevron = document.getElementById(`journal-chevron-${id}`);
            if (anyHidden) {
                b.classList.remove('hidden');
                if (chevron) chevron.textContent = '▲';
                state.expandedJournalCardIds.add(id);
            } else {
                b.classList.add('hidden');
                if (chevron) chevron.textContent = '▼';
                state.expandedJournalCardIds.delete(id);
            }
        });
        const label = document.getElementById('label-toggle-all-journal');
        if (label) {
            label.textContent = anyHidden ? '▲ Collapse All' : '▼ Expand All';
        }
    };

    window.confirmAndDispatchJournalItem = function(logId, btnEl) {
        if (!logId) return;
        const log = (state.cachedJournalLogs || []).find(l => l.id == logId);
        if (!log) {
            dispatchJournalItemManually(logId, btnEl);
            return;
        }

        const modal = document.getElementById('modal-dispatch-confirm');
        if (!modal) {
            if (confirm(`Confirm Order Dispatch:\n\nInstrument: ${log.instrument}\nAction: ${log.action}\nEntry: ₹${log.entry_price}\n\nSend this order to 0Click API now?`)) {
                dispatchJournalItemManually(logId, btnEl);
            }
            return;
        }

        state.pendingDispatchLogId = logId;
        state.pendingDispatchBtnEl = btnEl;

        const actionStr = (log.action || '').toUpperCase();
        const sigTypeStr = (log.signal_type || '').toUpperCase();
        const isBuy = actionStr.includes('CALL') || actionStr.includes('BUY') || sigTypeStr.includes('BUY') || actionStr.includes('SELL PUT');
        const actionBadge = document.getElementById('confirm-modal-action-badge');
        const styleBadge = document.getElementById('confirm-modal-style-badge');
        const contractEl = document.getElementById('confirm-modal-contract');
        const lotsEl = document.getElementById('confirm-modal-lots');
        const entryEl = document.getElementById('confirm-modal-entry');
        const slEl = document.getElementById('confirm-modal-sl');
        const tgtEl = document.getElementById('confirm-modal-target');
        const modeEl = document.getElementById('confirm-modal-mode');
        const urlEl = document.getElementById('confirm-modal-url');
        const reasonEl = document.getElementById('confirm-modal-reason');
        const submitBtn = document.getElementById('btn-execute-confirmed-dispatch');

        if (actionBadge) {
            actionBadge.textContent = isBuy ? '▲ CALL / LONG' : '▼ PUT / SHORT';
            actionBadge.className = isBuy 
                ? 'px-2 py-0.5 rounded font-black text-[10px] bg-emerald-500/20 text-emerald-300 border border-emerald-500/40' 
                : 'px-2 py-0.5 rounded font-black text-[10px] bg-rose-500/20 text-rose-300 border border-rose-500/40';
        }
        if (styleBadge) {
            const style = zeroClickSettings.tradeStyle || 'OPTION_SELLING';
            styleBadge.textContent = style === 'OPTION_BUYING' ? '🚀 OPTION BUYING' : '👑 OPTION SELLING';
            styleBadge.className = style === 'OPTION_BUYING'
                ? 'px-1.5 py-0.5 rounded text-[9px] font-bold bg-sky-500/15 text-sky-300 border border-sky-500/30'
                : 'px-1.5 py-0.5 rounded text-[9px] font-bold bg-amber-500/15 text-amber-300 border border-amber-500/30';
        }
        if (contractEl) {
            contractEl.textContent = log.opt_strike ? `NIFTY ${log.opt_strike} ${log.opt_type || ''}` : log.instrument;
        }
        if (lotsEl) {
            const lots = parseInt(zeroClickSettings.lots || 1, 10);
            lotsEl.textContent = `${lots} Lot${lots > 1 ? 's' : ''} (${lots * 25} Qty)`;
        }
        if (entryEl) entryEl.textContent = `₹${log.opt_entry || log.entry_price || '--'}`;
        if (slEl) slEl.textContent = `₹${log.opt_sl || log.stop_loss || '--'}`;
        if (tgtEl) tgtEl.textContent = `₹${log.opt_target || log.target_price || '--'}`;
        if (modeEl) {
            const mode = zeroClickSettings.mode || 'SIMULATION';
            modeEl.textContent = mode;
            modeEl.className = mode === 'LIVE'
                ? 'px-1.5 py-0.2 rounded font-mono font-bold text-[9.5px] bg-emerald-500/20 text-emerald-300 border border-emerald-500/40'
                : 'px-1.5 py-0.2 rounded font-mono font-bold text-[9.5px] bg-purple-500/20 text-purple-300 border border-purple-500/40';
        }
        if (urlEl) {
            urlEl.textContent = (zeroClickSettings.webhookUrl || 'https://0click.in').replace(/^https?:\/\//, '');
        }
        if (reasonEl) {
            reasonEl.textContent = log.trigger_reason || log.action || 'High Confluence Setup';
        }

        const timeWarnEl = document.getElementById('confirm-modal-time-warn');
        const timeWarnTextEl = document.getElementById('confirm-modal-time-warn-text');
        if (timeWarnEl) {
            const isTimeAllowed = isApiTimePermitted();
            if (!isTimeAllowed) {
                const startTimeStr = zeroClickSettings.apiStartTime || '09:30';
                timeWarnEl.classList.remove('hidden');
                if (timeWarnTextEl) {
                    timeWarnTextEl.textContent = `Opening Time Alert: Current time is before configured ${startTimeStr} AM API execution time. Confirming will override the restriction and manually dispatch this order.`;
                }
            } else {
                timeWarnEl.classList.add('hidden');
            }
        }

        if (submitBtn) {
            submitBtn.disabled = false;
            submitBtn.innerHTML = `<span class="text-amber-300 font-black">⚡</span><span>Yes, Dispatch Order</span>`;
        }

        modal.classList.remove('hidden');
    };

    window.closeDispatchConfirmModal = function() {
        const modal = document.getElementById('modal-dispatch-confirm');
        if (modal) modal.classList.add('hidden');
        state.pendingDispatchLogId = null;
        state.pendingDispatchBtnEl = null;
    };

    window.executeConfirmedDispatch = async function() {
        const submitBtn = document.getElementById('btn-execute-confirmed-dispatch');
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.innerHTML = `<svg class="animate-spin -ml-0.5 mr-1.5 h-3.5 w-3.5 text-white inline" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg> Dispatched...`;
        }
        if (state.pendingDispatchLogId) {
            await dispatchJournalItemManually(state.pendingDispatchLogId, state.pendingDispatchBtnEl);
        }
        closeDispatchConfirmModal();
    };

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            closeDispatchConfirmModal();
        }
    });

    window.dispatchJournalItemManually = async function(logId, btnEl) {
        if (!logId) return;

        const originalHtml = btnEl ? btnEl.innerHTML : '';
        const originalClass = btnEl ? btnEl.className : '';
        if (btnEl) {
            btnEl.disabled = true;
            btnEl.innerHTML = `<svg class="animate-spin -ml-0.5 mr-1 h-3 w-3 text-white inline" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg> Sending...`;
        }

        try {
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';
            const payload = {
                webhook_url: zeroClickSettings.webhookUrl || 'https://0click.in/api/webhook/tradingview',
                webhook_token: zeroClickSettings.webhookToken || '',
                execution_mode: zeroClickSettings.mode || 'SIMULATION',
                lots: parseInt(zeroClickSettings.lots || 1, 10),
                trade_style: zeroClickSettings.tradeStyle || 'OPTION_SELLING',
                protection_basis: zeroClickSettings.protectionBasis || 'STRIKE',
                sl_pts: zeroClickSettings.slPts || 20,
                tp_pts: zeroClickSettings.tpPts || 20,
                mtm_target: zeroClickSettings.mtmTarget || null,
                mtm_loss: zeroClickSettings.mtmLoss || null,
                auto_trailing_loss: !!zeroClickSettings.mtmAutoTrail
            };

            const resp = await fetch(`/api/order-flow/dispatch-log/${logId}`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json'
                },
                body: JSON.stringify(payload)
            });

            const res = await resp.json();
            if (res.success) {
                if (btnEl) {
                    btnEl.className = 'px-2 py-0.5 rounded-lg bg-emerald-950 border border-emerald-500/60 text-emerald-300 text-[9.5px] font-bold flex items-center gap-1';
                    btnEl.innerHTML = `✓ Dispatched (${res.status_code || 200})`;
                }
                
                try {
                    playSynthesizedAlert('crystal', 'BUY');
                } catch(e) {}

                setTimeout(() => {
                    refreshSignalLogs();
                }, 600);
            } else {
                alert(`0Click API Dispatch Failed: ${res.message || res.error || 'Server error'}`);
                if (btnEl) {
                    btnEl.disabled = false;
                    btnEl.innerHTML = originalHtml;
                    btnEl.className = originalClass;
                }
            }
        } catch (e) {
            console.error('Error dispatching to 0Click:', e);
            alert('Network error while dispatching to 0Click API.');
            if (btnEl) {
                btnEl.disabled = false;
                btnEl.innerHTML = originalHtml;
                btnEl.className = originalClass;
            }
        }
    };

    window.refreshSignalLogs = async function() {
        try {
            const resp = await fetch(`{{ route('api.order-flow.signal-logs') }}?mode=${state.feedMode}`);
            const res = await resp.json();
            if (res.success && res.summary) {
                const s = res.summary;
                const totalEl = document.getElementById('journal-total-count');
                const winRateEl = document.getElementById('journal-win-rate');
                const tgtEl = document.getElementById('journal-target-count');
                const stpEl = document.getElementById('journal-stopped-count');
                const pnlEl = document.getElementById('journal-net-pnl');

                if (totalEl) totalEl.textContent = s.total_signals;
                if (winRateEl) {
                    winRateEl.textContent = `${s.win_rate}%`;
                    winRateEl.className = s.win_rate >= 60 ? 'font-black text-emerald-400 text-sm sm:text-base' : (s.win_rate <= 40 ? 'font-black text-rose-400 text-sm sm:text-base' : 'font-black text-amber-300 text-sm sm:text-base');
                }
                if (tgtEl) tgtEl.textContent = s.target_hit;
                if (stpEl) stpEl.textContent = s.stopped_out;
                if (pnlEl) {
                    pnlEl.textContent = `${s.net_pnl_pts >= 0 ? '+' : ''}${s.net_pnl_pts} pts`;
                    pnlEl.className = s.net_pnl_pts > 0 ? 'font-black text-emerald-400 text-sm sm:text-base font-mono' : (s.net_pnl_pts < 0 ? 'font-black text-rose-400 text-sm sm:text-base font-mono' : 'font-black text-slate-300 text-sm sm:text-base font-mono');
                }

                state.cachedJournalLogs = (res.logs || []).filter(Boolean);
                state.activeLoggedSignals = (res.logs || []).filter(l => l && l.status === 'ACTIVE');

                updateJournalFilterUI();
                renderJournalLogsUI();
            }
        } catch(e) {
            console.error('Failed refreshing signal logs:', e);
        }
    };

    // ── 15. HIGH-FIDELITY MICRO-SIMULATOR (WITH STACK & BLOCK INJECTIONS) ──
    function startSimulator() {
        if (state.simInterval) clearInterval(state.simInterval);

        let basePrice = state.depthData.ltp || {{ (float) ($spotPrice ?? 25250) }};
        let trendBias = 1;
        let tickCount = 0;
        let simVtt = 125000;

        state.simInterval = setInterval(() => {
            tickCount++;
            if (tickCount % 12 === 0) {
                simVtt += Math.max(2200, (alertSettings.marketOrderThreshold || 2000) + 250);
            } else {
                simVtt += Math.floor(60 + Math.random() * 240);
            }
            basePrice += (Math.random() - 0.48) * 0.4 * trendBias;
            basePrice = Math.max(10, parseFloat(basePrice.toFixed(2)));

            if (Math.random() < 0.05) trendBias *= -1;

            const bids = [];
            const asks = [];

            // Generate Bids
            let runningBidP = basePrice - 0.05;
            for (let i = 0; i < 30; i++) {
                runningBidP = parseFloat((runningBidP - (0.05 + Math.random() * 0.05)).toFixed(2));
                let qty = Math.floor(150 + Math.random() * 800);
                
                // Simulate consecutive stack on levels 3, 4, 5 every few ticks
                if (trendBias > 0 && (i >= 2 && i <= 4)) {
                    qty = 2800 + Math.floor(Math.random() * 800);
                } else if (i === 8) {
                    qty = Math.max(5200, (alertSettings.singleThreshold || 2500) + 250); // Single heavy block
                }

                bids.push({ price: runningBidP, qty: qty, orders: Math.floor(qty / 120) + 1 });
            }

            // Generate Asks
            let runningAskP = basePrice + 0.05;
            for (let i = 0; i < 30; i++) {
                runningAskP = parseFloat((runningAskP + (0.05 + Math.random() * 0.05)).toFixed(2));
                let qty = Math.floor(150 + Math.random() * 800);

                if (trendBias < 0 && (i >= 2 && i <= 4)) {
                    qty = 3100 + Math.floor(Math.random() * 900);
                } else if (i === 7) {
                    qty = Math.max(5200, (alertSettings.singleThreshold || 2500) + 250); // Single heavy block
                }

                asks.push({ price: runningAskP, qty: qty, orders: Math.floor(qty / 120) + 1 });
            }

            const ltp = basePrice;
            const atp = parseFloat((basePrice - 0.35).toFixed(2));
            const tbq = bids.reduce((acc, b) => acc + b.qty, 0) * 1.5;
            const tsq = asks.reduce((acc, a) => acc + a.qty, 0) * 1.5;

            applyNewDepthState(bids, asks, ltp, atp, simVtt, tbq, tsq);

        }, 1200);

        console.log('🧪 Interactive 30-Depth Micro-Simulator running.');
    }

    window.switchMode = function(mode) {
        state.feedMode = mode;
        const btnLive = document.getElementById('btn-mode-live');
        const btnSim = document.getElementById('btn-mode-sim');
        const statusDot = document.getElementById('feed-status-dot');
        const statusText = document.getElementById('feed-status-text');

        if (mode === 'sim') {
            if (btnLive) {
                btnLive.className = 'px-2 py-0.5 rounded font-bold text-[11px] text-slate-400 hover:text-white transition';
            }
            if (btnSim) {
                btnSim.className = 'px-2 py-0.5 rounded font-bold text-[11px] bg-amber-600 text-white transition shadow-sm';
            }
            if (statusDot) statusDot.className = 'h-1.5 w-1.5 rounded-full bg-amber-400 animate-pulse';
            if (statusText) statusText.textContent = 'Simulator';

            if (state.ws) state.ws.close();
            startSimulator();
        } else {
            if (btnLive) {
                btnLive.className = 'px-2 py-0.5 rounded font-bold text-[11px] bg-emerald-600 text-white transition shadow-sm';
            }
            if (btnSim) {
                btnSim.className = 'px-2 py-0.5 rounded font-bold text-[11px] text-slate-400 hover:text-white transition';
            }
            if (state.simInterval) clearInterval(state.simInterval);
            connectWebSocket();
        }
        refreshSignalLogs();
        if (typeof window.loadPersistedAlerts === 'function') {
            window.loadPersistedAlerts();
        }
    };

    const spotBasePrice = {{ (float) ($openPrice ?? $spotPrice ?? 0) }};
    function updateSpotUI(spot) {
        const spotEl = document.getElementById('val-spot-price');
        const changeEl = document.getElementById('val-spot-change');
        if (spotEl) spotEl.textContent = `₹${spot.toFixed(2)}`;
        if (changeEl && spotBasePrice > 0) {
            const chg = ((spot - spotBasePrice) / spotBasePrice) * 100;
            const sign = chg >= 0 ? '+' : '';
            changeEl.textContent = `${sign}${chg.toFixed(2)}%`;
            changeEl.className = chg >= 0 ? 'text-[8.5px] font-bold text-emerald-400 font-mono tracking-tight shrink-0' : 'text-[8.5px] font-bold text-rose-400 font-mono tracking-tight shrink-0';
        }
    }

    // ── BOOTSTRAP FLOW INTELLIGENCE FROM PERSISTED DATABASE SNAPSHOT ──
    async function bootstrapFlowIntelligenceFromDb() {
        try {
            const workingDate = "{{ $workingDate }}";
            const sym = state.symbol || 'NIFTY';
            const resp = await fetch(`/api/order-flow/intelligence/latest?date=${workingDate}&symbol=${sym}`);
            if (!resp.ok) return;
            const data = await resp.json();
            const snap = data.snapshot;
            if (!snap) return;

            // Update timestamp banner
            const tsEl = document.getElementById('flow-intel-timestamp');
            if (tsEl && snap.snapshot_time) {
                tsEl.textContent = `⏱️ ${snap.snapshot_time} (Headless Synced)`;
            }

            // Conviction Pill
            const convPill = document.getElementById('flow-intel-conviction-pill');
            if (convPill) {
                const score = snap.conviction_score || 50;
                if (snap.bias === 'BUY' && score >= 75) {
                    convPill.className = 'px-2 py-0.5 rounded-full text-[9.5px] font-black bg-emerald-500/20 text-emerald-300 border border-emerald-500/40 animate-pulse';
                    convPill.textContent = `🟢 ${score}% BULLISH SQUEEZE`;
                } else if (snap.bias === 'SELL' && score >= 75) {
                    convPill.className = 'px-2 py-0.5 rounded-full text-[9.5px] font-black bg-rose-500/20 text-rose-300 border border-rose-500/40 animate-pulse';
                    convPill.textContent = `🔴 ${score}% BEARISH EXPANSION`;
                } else {
                    convPill.className = 'px-2 py-0.5 rounded-full text-[9.5px] font-black bg-slate-900 text-slate-400 border border-slate-800';
                    convPill.textContent = `⚖️ ${score}% EQUILIBRIUM CHOP`;
                }
            }

            // Tags for Net Aggressive & Dominance
            const netTag = document.getElementById('flow-net-aggressive-tag');
            if (netTag && snap.net_volume !== undefined) {
                const netVol = Number(snap.net_volume);
                netTag.textContent = `${netVol >= 0 ? '+' : ''}${formatQtyAbbr(netVol)} Net`;
                netTag.className = `px-1.5 py-0.2 rounded font-mono ${netVol >= 0 ? 'bg-emerald-500/15 text-emerald-300 border border-emerald-500/30' : 'bg-rose-500/15 text-rose-300 border border-rose-500/30'}`;
            }
            const domTag = document.getElementById('flow-dominance-ratio-tag');
            if (domTag && snap.dominance_ratio !== undefined) {
                domTag.textContent = `${Number(snap.dominance_ratio).toFixed(2)}x ${snap.bias || 'BALANCED'}`;
                domTag.className = `px-1.5 py-0.2 rounded font-mono ${snap.bias === 'BUY' ? 'bg-cyan-500/15 text-cyan-300 border border-cyan-500/30' : (snap.bias === 'SELL' ? 'bg-rose-500/15 text-rose-300 border border-rose-500/30' : 'bg-slate-900 text-slate-400 border border-slate-800')}`;
            }

            // Trajectory
            const curEl = document.getElementById('flow-traj-current');
            if (curEl && snap.ltp) curEl.textContent = `₹${Number(snap.ltp).toFixed(1)}`;
            const t1El = document.getElementById('flow-traj-t1');
            if (t1El && snap.target1) t1El.textContent = `₹${Number(snap.target1).toFixed(1)}`;
            const t2El = document.getElementById('flow-traj-t2');
            if (t2El && snap.target2) t2El.textContent = `₹${Number(snap.target2).toFixed(1)}`;
            const slEl = document.getElementById('flow-concrete-sl');
            if (slEl && snap.concrete_sl) slEl.textContent = `₹${Number(snap.concrete_sl).toFixed(1)}`;

            // S/R Anchors
            const mTdSup = document.getElementById('flow-matrix-td-sup');
            if (mTdSup && snap.td_sup) mTdSup.textContent = `₹${Number(snap.td_sup).toFixed(1)} (${formatQtyAbbr(snap.td_sup_qty)})`;
            const mTdRes = document.getElementById('flow-matrix-td-res');
            if (mTdRes && snap.td_res) mTdRes.textContent = `₹${Number(snap.td_res).toFixed(1)} (${formatQtyAbbr(snap.td_res_qty)})`;

            // Whale & FOMO
            const whaleDetailsEl = document.getElementById('flow-whale-details');
            if (whaleDetailsEl && snap.whale_status) whaleDetailsEl.innerHTML = `<span class="text-slate-300">${snap.whale_status}</span>`;
            const fomoDetailsEl = document.getElementById('flow-fomo-details');
            if (fomoDetailsEl && snap.fomo_status) fomoDetailsEl.innerHTML = `<span class="text-slate-300">${snap.fomo_status}</span>`;

            // 3-Timeline Story
            const storyPast = document.getElementById('flow-story-past');
            if (storyPast && snap.past_story) storyPast.innerHTML = `<strong class="text-slate-300">⏳ Past:</strong> ${snap.past_story}`;
            const storyPresent = document.getElementById('flow-story-present');
            if (storyPresent && snap.present_story) storyPresent.innerHTML = `<strong class="text-cyan-300">⚡ Present:</strong> ${snap.present_story}`;
            const storyFuture = document.getElementById('flow-story-future');
            if (storyFuture && snap.future_story) storyFuture.innerHTML = `<strong class="text-amber-300">🎯 Future:</strong> ${snap.future_story}`;

            // Playbook
            if (snap.playbook_suggestion) {
                const pbSell = document.getElementById('flow-intel-playbook-sell');
                if (pbSell) pbSell.innerHTML = `<strong>Playbook Strategy:</strong> ${snap.playbook_suggestion}`;
            }

            // Trade Guard
            const guardEl = document.getElementById('flow-trade-state-guard');
            if (guardEl && snap.trade_status) {
                guardEl.textContent = snap.trade_status;
            }
        } catch (e) {
            console.warn('Could not bootstrap intelligence snapshot:', e);
        }
    }

    // ── 15.5. DYNAMIC RESPONSIVE LAYOUT SWITCHER (LANDSCAPE 🖥️ vs PORTRAIT 📱) ──
    function switchOrderFlowLayout(mode) {
        if (mode !== 'portrait' && mode !== 'landscape') mode = 'landscape';
        try {
            localStorage.setItem('order_flow_layout_mode', mode);
        } catch (e) {}

        const btnLandscape = document.getElementById('btn-layout-landscape');
        const btnPortrait = document.getElementById('btn-layout-portrait');
        const grid = document.getElementById('order-flow-dashboard-grid');
        const colDom = document.getElementById('col-dom-wrapper');
        const colIntel = document.getElementById('col-intel-container');
        const colSignals = document.getElementById('col-signals-container');
        const domRows = document.getElementById('dom-rows-container');

        // Update button visual styles
        if (btnLandscape && btnPortrait) {
            if (mode === 'portrait') {
                btnPortrait.className = 'px-2 py-0.5 rounded transition cursor-pointer flex items-center gap-1 bg-indigo-600 text-white font-bold shadow-xs';
                btnLandscape.className = 'px-2 py-0.5 rounded transition cursor-pointer flex items-center gap-1 text-slate-400 hover:text-white';
            } else {
                btnLandscape.className = 'px-2 py-0.5 rounded transition cursor-pointer flex items-center gap-1 bg-indigo-600 text-white font-bold shadow-xs';
                btnPortrait.className = 'px-2 py-0.5 rounded transition cursor-pointer flex items-center gap-1 text-slate-400 hover:text-white';
            }
        }

        if (mode === 'portrait') {
            // ── PORTRAIT MODE: 2 SPACIOUS 50% COLUMNS FOR VERTICAL / ROTATED SCREENS ──
            if (grid) {
                grid.className = 'grid grid-cols-1 md:grid-cols-2 lg:grid-cols-2 gap-3 items-start';
            }
            if (colDom) {
                colDom.className = 'col-span-1 space-y-2.5';
            }
            if (colIntel) {
                colIntel.className = 'col-span-1 space-y-2.5';
            }
            if (colSignals) {
                colSignals.classList.add('hidden');
            }

            // Height calibration: Let DOM utilize the generous vertical height of portrait screens
            if (domRows) {
                domRows.style.maxHeight = '720px';
                domRows.style.minHeight = '560px';
            }
        } else {
            // ── LANDSCAPE MODE: BALANCED COLUMNS (DOM + WIDE HERO COCKPIT) FOR WIDE SCREENS ──
            if (grid) {
                grid.className = 'grid grid-cols-1 lg:grid-cols-12 gap-2.5 items-start';
            }
            if (colDom) {
                colDom.className = 'lg:col-span-5 xl:col-span-4 space-y-2.5';
            }
            if (colIntel) {
                colIntel.className = 'lg:col-span-7 xl:col-span-8 space-y-2.5';
            }
            if (colSignals) {
                colSignals.classList.add('hidden');
            }

            if (domRows) {
                domRows.style.maxHeight = '';
                domRows.style.minHeight = '';
            }
        }

        if (typeof render5mVolumeChart === 'function') {
            setTimeout(render5mVolumeChart, 80);
        }
    }
    window.switchOrderFlowLayout = switchOrderFlowLayout;

    function initOrderFlowLayout() {
        try {
            const saved = localStorage.getItem('order_flow_layout_mode');
            if (saved === 'portrait' || saved === 'landscape') {
                switchOrderFlowLayout(saved);
            } else {
                // Auto-detect portrait display if viewport height exceeds width
                const isPortrait = (window.innerHeight > window.innerWidth);
                switchOrderFlowLayout(isPortrait ? 'portrait' : 'landscape');
            }
        } catch (e) {
            switchOrderFlowLayout('landscape');
        }
    }

    // ── 15.6. 5-MINUTE AGGRESSIVE VOLUME & DELTA COCKPIT MODULE ──
    let v5mState = {
        data: null,
        viewMode: localStorage.getItem('order_flow_v5m_view') || 'dual', // 'dual', 'delta', 'table'
        barMode: localStorage.getItem('order_flow_v5m_barmode') || 'scroll', // 'scroll', 'fit'
        height: parseInt(localStorage.getItem('order_flow_v5m_height') || '260', 10),
        alertThresh: parseInt(localStorage.getItem('order_flow_v5m_alert_thresh') || '100000', 10),
        tableFilter: localStorage.getItem('order_flow_v5m_table_filter') || 'all',
        hideChop: localStorage.getItem('order_flow_v5m_hide_chop') === 'true',
        expandedAlertGroups: {},
        lastTotalVolSig: null,
        lastVolChangeAt: Date.now(),
        hideTypes: (() => {
            try {
                return JSON.parse(localStorage.getItem('order_flow_v5m_hide_types') || '{}') || {};
            } catch (e) { return {}; }
        })(),
        soundEnabled: localStorage.getItem('order_flow_v5m_sound_enabled') !== 'false',
        absHighlight: localStorage.getItem('order_flow_v5m_abs_highlight') !== 'false',
        absSatThresh: parseInt(localStorage.getItem('order_flow_v5m_abs_sat') || '35000', 10),
        alertedCandles: null,
        dynamicsHistory: {},
        dynamicsHistoryKey: null,
        refreshInterval: null,
        userHasScrolled: false
    };

    const V5M_DYN_META = {
        VOL_COMPRESSION:        { short: 'Vol Coiling', icon: '⚡', dotColor: '#c084fc', badgeClass: 'text-purple-300 bg-purple-950/70 border-purple-500/50' },
        BEAR_ABSORPTION:        { short: 'Bear Abs',    icon: '🧱', dotColor: '#fbbf24', badgeClass: 'text-amber-300 bg-amber-950/70 border-amber-500/50' },
        BULL_ABSORPTION:        { short: 'Bull Abs',    icon: '🛡️', dotColor: '#22d3ee', badgeClass: 'text-cyan-300 bg-cyan-950/70 border-cyan-500/50' },
        FAILED_BULL_ABSORPTION: { short: 'Fail Bull',   icon: '🔥', dotColor: '#fb7185', badgeClass: 'text-rose-200 bg-rose-950/80 border-rose-500/60' },
        FAILED_BEAR_ABSORPTION: { short: 'Fail Bear',   icon: '🔥', dotColor: '#34d399', badgeClass: 'text-emerald-200 bg-emerald-950/80 border-emerald-500/60' },
        BULL_EXPANSION:         { short: 'Bull Exp',    icon: '🚀', dotColor: '#2dd4bf', badgeClass: 'text-teal-300 bg-teal-950/70 border-teal-500/50' },
        BEAR_EXPANSION:         { short: 'Bear Exp',    icon: '💥', dotColor: '#fb923c', badgeClass: 'text-orange-300 bg-orange-950/70 border-orange-500/50' },
    };

    function recordV5mDynamicsHistory(buckets, dateStr, sym) {
        if (!Array.isArray(buckets)) return;
        const storageKey = `order_flow_v5m_dyn_hist_${dateStr}_${sym}`;
        if (v5mState.dynamicsHistoryKey !== storageKey) {
            v5mState.dynamicsHistoryKey = storageKey;
            try {
                v5mState.dynamicsHistory = JSON.parse(localStorage.getItem(storageKey) || '{}') || {};
            } catch (e) {
                v5mState.dynamicsHistory = {};
            }
        }

        const hist = v5mState.dynamicsHistory;
        const nowStr = new Date().toLocaleTimeString('en-IN', { hour12: false, hour: '2-digit', minute: '2-digit', second: '2-digit' });

        buckets.forEach(b => {
            const dyn = b.dynamics || 'NORMAL';
            if (!hist[b.time]) hist[b.time] = { events: {}, lastDyn: 'NORMAL' };
            const entry = hist[b.time];
            if (!entry.events) entry.events = {};

            // Merge DB-backed intra_bar_history if local entry lacks it
            if (b.intra_bar_history && b.intra_bar_history.events) {
                Object.entries(b.intra_bar_history.events).forEach(([k, dbEv]) => {
                    const localEv = entry.events[k];
                    if (!localEv || (dbEv.count || 0) > (localEv.count || 0)) {
                        entry.events[k] = { ...dbEv };
                    }
                });
            }

            if (dyn !== 'NORMAL') {
                const ev = entry.events[dyn] || { count: 0, lastSeen: nowStr, peakVol: 0, peakDelta: 0, priceRange: 0, priceChange: 0 };
                if (entry.lastDyn !== dyn) {
                    ev.count = (ev.count || 0) + 1;
                    ev.lastSeen = nowStr;
                }
                const totQty = Number(b.total_qty || 0);
                const netD = Number(b.net_delta || 0);
                ev.peakVol = Math.max(ev.peakVol || 0, totQty);
                if (Math.abs(netD) >= Math.abs(ev.peakDelta || 0)) ev.peakDelta = netD;
                ev.priceRange = Number(b.price_range || 0);
                ev.priceChange = Number(b.price_change || 0);
                entry.events[dyn] = ev;
            }
            entry.lastDyn = dyn;
        });

        try {
            localStorage.setItem(storageKey, JSON.stringify(hist));
        } catch (e) {}
    }

    function getV5mHistoryEntries(timeKey, activeDyn) {
        const entry = v5mState.dynamicsHistory?.[timeKey];
        if (!entry || !entry.events) return [];
        return Object.entries(entry.events)
            .filter(([k, ev]) => V5M_DYN_META[k] && (k !== (activeDyn || 'NORMAL') || (ev.count || 0) > 1))
            .map(([k, ev]) => ({ key: k, meta: V5M_DYN_META[k], ...ev }));
    }

    function drawV5mHistoryDots(ctx, b, centerX, anchorY, isScroll) {
        const items = getV5mHistoryEntries(b.time, b.dynamics);
        if (!items.length) return;

        const r = isScroll ? 3.5 : 2.8;
        const stepX = isScroll ? 11 : 7;
        const startX = centerX - ((items.length - 1) * stepX) / 2;

        ctx.save();
        items.forEach((item, i) => {
            const dx = startX + i * stepX;
            ctx.beginPath();
            ctx.arc(dx, anchorY, r, 0, Math.PI * 2);
            ctx.fillStyle = item.meta.dotColor;
            ctx.shadowColor = item.meta.dotColor;
            ctx.shadowBlur = 6;
            ctx.fill();
            ctx.shadowBlur = 0;
            ctx.lineWidth = 1.5;
            ctx.strokeStyle = '#050811';
            ctx.stroke();

            if (isScroll && item.count > 1) {
                ctx.font = 'bold 8.5px monospace';
                ctx.textAlign = 'left';
                ctx.textBaseline = 'middle';
                ctx.strokeStyle = '#050811';
                ctx.lineWidth = 2.5;
                ctx.strokeText(`${item.count}x`, dx + r + 1.5, anchorY);
                ctx.fillStyle = item.meta.dotColor;
                ctx.fillText(`${item.count}x`, dx + r + 1.5, anchorY);
            }
        });
        ctx.restore();
    }

    function toggleV5mAbsHighlight() {
        v5mState.absHighlight = !v5mState.absHighlight;
        try { localStorage.setItem('order_flow_v5m_abs_highlight', String(v5mState.absHighlight)); } catch (e) {}
        updateV5mAbsUI();
        render5mVolumeChart();
    }
    window.toggleV5mAbsHighlight = toggleV5mAbsHighlight;

    function onV5mAbsSatChange(val) {
        const num = parseInt(val, 10) || 35000;
        v5mState.absSatThresh = num;
        try { localStorage.setItem('order_flow_v5m_abs_sat', String(num)); } catch (e) {}
        updateV5mAbsUI();
        render5mVolumeChart();
    }
    window.onV5mAbsSatChange = onV5mAbsSatChange;

    function toggleV5mPopover(which, ev) {
        if (ev) ev.stopPropagation();
        const legendEl = document.getElementById('v5m-abs-legend');
        const settingsEl = document.getElementById('v5m-settings-popover');
        const hideEl = document.getElementById('v5m-hide-popover');
        if (which !== 'legend' && legendEl) legendEl.classList.add('hidden');
        if (which !== 'settings' && settingsEl) settingsEl.classList.add('hidden');
        if (which !== 'hide' && hideEl) hideEl.classList.add('hidden');

        if (which === 'legend' && legendEl) legendEl.classList.toggle('hidden');
        else if (which === 'settings' && settingsEl) settingsEl.classList.toggle('hidden');
        else if (which === 'hide' && hideEl) hideEl.classList.toggle('hidden');
    }
    window.toggleV5mPopover = toggleV5mPopover;

    document.addEventListener('click', (e) => {
        const legWrap = document.getElementById('v5m-legend-popover-wrap');
        const setWrap = document.getElementById('v5m-settings-popover-wrap');
        const hideWrap = document.getElementById('v5m-hide-popover-wrap');
        if (legWrap && !legWrap.contains(e.target)) {
            document.getElementById('v5m-abs-legend')?.classList.add('hidden');
        }
        if (setWrap && !setWrap.contains(e.target)) {
            document.getElementById('v5m-settings-popover')?.classList.add('hidden');
        }
        if (hideWrap && !hideWrap.contains(e.target)) {
            document.getElementById('v5m-hide-popover')?.classList.add('hidden');
        }
    });

    function updateV5mAbsUI() {
        const btn = document.getElementById('btn-v5m-abs-toggle');
        const sel = document.getElementById('sel-v5m-abs-sat');
        const satLbl = document.getElementById('v5m-abs-sat-label');
        if (btn) {
            btn.textContent = v5mState.absHighlight ? '🛡️ Abs: ON' : '🛡️ Abs: OFF';
            btn.className = v5mState.absHighlight
                ? 'px-2 py-0.5 rounded bg-cyan-600/30 text-cyan-300 border border-cyan-400/50 font-black cursor-pointer transition text-[9.5px]'
                : 'px-2 py-0.5 rounded bg-slate-900 text-slate-400 border border-slate-700 font-bold cursor-pointer transition text-[9.5px]';
        }
        if (sel && sel.value !== String(v5mState.absSatThresh)) {
            sel.value = String(v5mState.absSatThresh);
        }
        if (satLbl) {
            satLbl.textContent = `Saturation: ≥${formatV5mQty(v5mState.absSatThresh)} Δ`;
        }
    }

    function toggleV5mSound(forcedState) {
        if (typeof forcedState === 'boolean') {
            v5mState.soundEnabled = forcedState;
        } else {
            v5mState.soundEnabled = !v5mState.soundEnabled;
        }
        try {
            localStorage.setItem('order_flow_v5m_sound_enabled', String(v5mState.soundEnabled));
        } catch (e) {}

        updateV5mSoundUI();
        updateV5mAbsUI();
        updateV5mHideChopUI();

        // If toggled ON, immediately test play audio to unlock AudioContext & confirm to user
        if (v5mState.soundEnabled) {
            playSynthesizedAlert(alertSettings.soundProfile || 'crystal', 'BUY');
            show5mVolumeAlertToast({
                time: 'TEST',
                dominant_side: 'BUY',
                buy_qty: 150000,
                sell_qty: 30000,
                net_delta: 120000,
                dominance_ratio: '5.0',
                badge_color: 'bg-emerald-500/20 text-emerald-300 border-emerald-500/40',
                event: '🔊 AUDIO ALERT TEST VERIFIED'
            }, v5mState.alertThresh, true);
        }
    }
    window.toggleV5mSound = toggleV5mSound;

    function updateV5mSoundUI() {
        const btn = document.getElementById('btn-v5m-sound-toggle');
        const icon = document.getElementById('v5m-sound-icon');
        const label = document.getElementById('v5m-sound-label');
        if (!btn) return;
        if (v5mState.soundEnabled) {
            btn.className = 'flex items-center gap-1 text-[9px] bg-slate-950 px-2 py-0.5 rounded-lg border border-amber-500/50 text-amber-300 hover:text-white font-bold transition cursor-pointer shadow-xs';
            if (icon) icon.textContent = '🔔';
            if (label) label.textContent = 'Audio ON';
            btn.title = '5M Volume Alert Audio is ACTIVE (Click to test sound or toggle OFF)';
        } else {
            btn.className = 'flex items-center gap-1 text-[9px] bg-slate-950 px-2 py-0.5 rounded-lg border border-slate-800 text-slate-500 hover:text-slate-300 font-bold transition cursor-pointer';
            if (icon) icon.textContent = '🔕';
            if (label) label.textContent = 'Audio Muted';
            btn.title = '5M Volume Alert Audio is MUTED (Click to activate)';
        }
    }
    window.updateV5mSoundUI = updateV5mSoundUI;

    function setV5mTableFilter(val) {
        v5mState.tableFilter = val || 'all';
        try { localStorage.setItem('order_flow_v5m_table_filter', v5mState.tableFilter); } catch (e) {}
        const sel = document.getElementById('sel-v5m-table-filter');
        if (sel && sel.value !== v5mState.tableFilter) sel.value = v5mState.tableFilter;
        render5mEventsTable();
    }
    window.setV5mTableFilter = setV5mTableFilter;

    function updateV5mHideChopUI() {
        const btn = document.getElementById('btn-v5m-hide-menu');
        const ht = v5mState.hideTypes || {};
        const chkChop = document.getElementById('chk-v5m-hide-chop');
        const chkIce = document.getElementById('chk-v5m-hide-iceberg');
        const chkSpoof = document.getElementById('chk-v5m-hide-spoof');
        const chkStealth = document.getElementById('chk-v5m-hide-stealth');
        const chkHist = document.getElementById('chk-v5m-hide-history');

        if (chkChop) chkChop.checked = !!v5mState.hideChop;
        if (chkIce) chkIce.checked = !!ht.iceberg;
        if (chkSpoof) chkSpoof.checked = !!ht.spoof;
        if (chkStealth) chkStealth.checked = !!ht.stealth;
        if (chkHist) chkHist.checked = !!ht.history;

        const activeCount = (v5mState.hideChop ? 1 : 0) + (ht.iceberg ? 1 : 0) + (ht.spoof ? 1 : 0) + (ht.stealth ? 1 : 0) + (ht.history ? 1 : 0);
        if (btn) {
            if (activeCount > 0) {
                btn.textContent = `👁️ Hidden (${activeCount}) ▾`;
                btn.className = 'px-2 py-0.5 rounded border border-indigo-400/60 bg-indigo-600/30 text-indigo-200 text-[8.5px] font-black transition cursor-pointer shadow-xs flex items-center gap-1';
            } else {
                btn.textContent = '👁️ Hide ▾';
                btn.className = 'px-2 py-0.5 rounded border border-slate-800 bg-slate-950 text-slate-400 hover:text-white text-[8.5px] font-bold transition cursor-pointer flex items-center gap-1';
            }
        }
    }

    function toggleV5mHideType(key, checked) {
        if (key === 'chop') {
            v5mState.hideChop = !!checked;
            try { localStorage.setItem('order_flow_v5m_hide_chop', String(v5mState.hideChop)); } catch (e) {}
        } else {
            if (!v5mState.hideTypes) v5mState.hideTypes = {};
            v5mState.hideTypes[key] = !!checked;
            try { localStorage.setItem('order_flow_v5m_hide_types', JSON.stringify(v5mState.hideTypes)); } catch (e) {}
        }
        updateV5mHideChopUI();
        render5mEventsTable();
    }
    window.toggleV5mHideType = toggleV5mHideType;

    function toggleV5mHideChop() {
        toggleV5mHideType('chop', !v5mState.hideChop);
    }
    window.toggleV5mHideChop = toggleV5mHideChop;

    function toggleV5mAlertGroup(groupKey, currentOpen) {
        if (!v5mState.expandedAlertGroups) v5mState.expandedAlertGroups = {};
        v5mState.expandedAlertGroups[groupKey] = !currentOpen;
        render5mEventsTable();
    }
    window.toggleV5mAlertGroup = toggleV5mAlertGroup;

    function setV5mBarMode(mode) {
        if (mode !== 'scroll' && mode !== 'fit') mode = 'scroll';
        v5mState.barMode = mode;
        try { localStorage.setItem('order_flow_v5m_barmode', mode); } catch (e) {}

        const btnScroll = document.getElementById('btn-v5m-scroll');
        const btnFit = document.getElementById('btn-v5m-fit');
        if (btnScroll && btnFit) {
            if (mode === 'scroll') {
                btnScroll.className = 'px-2 py-0.5 rounded transition cursor-pointer bg-sky-600 text-white shadow-xs';
                btnFit.className = 'px-2 py-0.5 rounded transition cursor-pointer text-slate-400 hover:text-white';
            } else {
                btnScroll.className = 'px-2 py-0.5 rounded transition cursor-pointer text-slate-400 hover:text-white';
                btnFit.className = 'px-2 py-0.5 rounded transition cursor-pointer bg-sky-600 text-white shadow-xs';
            }
        }
        render5mVolumeChart();
    }
    window.setV5mBarMode = setV5mBarMode;

    function setV5mChartHeight(val) {
        const h = parseInt(val, 10);
        if (!h || isNaN(h)) return;
        v5mState.height = h;
        try { localStorage.setItem('order_flow_v5m_height', String(h)); } catch (e) {}

        const container = document.getElementById('v5m-chart-container');
        if (container) container.style.height = `${h}px`;

        const sel = document.getElementById('v5m-height-select');
        if (sel && sel.value !== String(h)) sel.value = String(h);

        render5mVolumeChart();
    }
    window.setV5mChartHeight = setV5mChartHeight;

    function switchSessionDate(date) {
        if (!date) return;
        const url = new URL(window.location.href);
        url.searchParams.set('date', date);
        window.location.href = url.toString();
    }
    window.switchSessionDate = switchSessionDate;

    function initSecondaryIntelDrawer() {
        try {
            const saved = localStorage.getItem('order_flow_secondary_collapsed');
            const shouldCollapse = (saved !== 'false');
            toggleSecondaryIntelDrawer(!shouldCollapse);
        } catch (e) {
            toggleSecondaryIntelDrawer(false);
        }
    }
    window.initSecondaryIntelDrawer = initSecondaryIntelDrawer;

    function toggleSecondaryIntelDrawer(forceOpen) {
        const body = document.getElementById('secondary-intel-body');
        const text = document.getElementById('secondary-intel-toggle-text');
        const icon = document.getElementById('secondary-intel-toggle-icon');
        if (!body) return;

        let open = (typeof forceOpen === 'boolean') ? forceOpen : body.classList.contains('hidden');

        if (open) {
            body.classList.remove('hidden');
            if (text) text.textContent = 'Hide Sections';
            if (icon) icon.textContent = '▲';
            try { localStorage.setItem('order_flow_secondary_collapsed', 'false'); } catch (e) {}
        } else {
            body.classList.add('hidden');
            if (text) text.textContent = 'Show Sections';
            if (icon) icon.textContent = '▼';
            try { localStorage.setItem('order_flow_secondary_collapsed', 'true'); } catch (e) {}
        }
    }
    window.toggleSecondaryIntelDrawer = toggleSecondaryIntelDrawer;

    function set5mViewMode(mode) {
        if (mode !== 'dual' && mode !== 'delta' && mode !== 'table') mode = 'dual';
        v5mState.viewMode = mode;
        try { localStorage.setItem('order_flow_v5m_view', mode); } catch (e) {}

        const btnDual = document.getElementById('btn-v5m-view-dual');
        const btnDelta = document.getElementById('btn-v5m-view-delta');
        const btnTable = document.getElementById('btn-v5m-view-table');
        const chartWrapper = document.getElementById('v5m-chart-container');
        const tableWrapper = document.getElementById('v5m-table-container');

        const activeClass = 'px-2 py-0.5 rounded bg-indigo-600 text-white font-bold transition cursor-pointer shadow-xs';
        const inactiveClass = 'px-2 py-0.5 rounded text-slate-400 hover:text-white font-bold transition cursor-pointer';

        if (btnDual) btnDual.className = (mode === 'dual') ? activeClass : inactiveClass;
        if (btnDelta) btnDelta.className = (mode === 'delta') ? activeClass : inactiveClass;
        if (btnTable) btnTable.className = (mode === 'table') ? activeClass : inactiveClass;

        if (chartWrapper && tableWrapper) {
            if (mode === 'table') {
                chartWrapper.classList.add('hidden');
                tableWrapper.classList.remove('hidden');
            } else {
                chartWrapper.classList.remove('hidden');
                tableWrapper.classList.remove('hidden');
                render5mVolumeChart();
            }
        }
    }
    window.set5mViewMode = set5mViewMode;

    function on5mAlertThreshChange(val) {
        const num = parseInt(val, 10) || 100000;
        v5mState.alertThresh = num;
        try { localStorage.setItem('order_flow_v5m_alert_thresh', String(num)); } catch (e) {}
        v5mState.alertedCandles = null;
        fetch5mVolumeFlow(true);
    }
    window.on5mAlertThreshChange = on5mAlertThreshChange;

    async function fetch5mVolumeFlow(force = false) {
        try {
            const dateStr = "{{ $workingDate }}";
            const sym = state.symbol || 'NIFTY';
            const thresh = v5mState.alertThresh || 100000;

            const resp = await fetch(`/api/order-flow/5m-volume-flow?date=${dateStr}&symbol=${sym}&alert_threshold=${thresh}`);
            if (!resp.ok) {
                updateV5mSyncStatusPill(false, dateStr);
                return;
            }
            const data = await resp.json();
            if (!data || !data.success) {
                updateV5mSyncStatusPill(false, dateStr);
                return;
            }

            const volSig = `${data.total_volume || 0}_${data.total_trades || 0}`;
            if (v5mState.lastTotalVolSig !== volSig) {
                v5mState.lastTotalVolSig = volSig;
                v5mState.lastVolChangeAt = Date.now();
            }
            updateV5mSyncStatusPill(true, dateStr);

            v5mState.data = data;
            recordV5mDynamicsHistory(data.buckets, dateStr, sym);

            // Update CVD Pill
            const cvdEl = document.getElementById('v5m-cvd-val');
            if (cvdEl && data.session_cvd !== undefined) {
                const cvd = data.session_cvd;
                cvdEl.textContent = `${cvd >= 0 ? '+' : ''}${formatV5mQty(cvd)}`;
                cvdEl.className = cvd >= 0 ? 'text-emerald-400 font-bold' : 'text-rose-400 font-bold';
            }

            // Update Live Resting 30-Depth Ratio
            update5mDepthRatioUI();

            // Check and trigger audio & pop-up toast alerts for surging 5M candles
            check5mVolumeAlerts(data.buckets, thresh);
            evaluateStealthSlicing(data.buckets);

            // Render Chart & Table
            render5mVolumeChart();
            render5mEventsTable();

            // Update Session Cumulative Flow & Dominance Radar (70% column)
            updateSessionCumulativeRadar(data);

            // Persist computed 5m candles, intra-bar history & session summary to Hot/Cold DB tables (every 20s)
            syncOrderFlowAnalyticsToDb();

        } catch (e) {
            console.warn('Error fetching 5m volume flow:', e);
            updateV5mSyncStatusPill(false, "{{ $workingDate }}");
        }
    }
    window.fetch5mVolumeFlow = fetch5mVolumeFlow;

    function updateV5mSyncStatusPill(isOk, dateStr) {
        const pill = document.getElementById('v5m-sync-status-pill');
        if (!pill) return;
        const now = new Date();
        const timeTxt = now.toLocaleTimeString('en-IN', { hour12: false, hour: '2-digit', minute: '2-digit', second: '2-digit' });
        const todayStr = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
        const hhmm = `${String(now.getHours()).padStart(2, '0')}:${String(now.getMinutes()).padStart(2, '0')}`;
        const isMarketLive = (dateStr === todayStr) && hhmm >= '09:15' && hhmm <= '15:30';

        if (!isOk) {
            pill.textContent = `🔴 SYNC ERR · ${timeTxt}`;
            pill.className = 'px-1.5 py-0.5 rounded text-[8px] font-mono font-black bg-rose-950/70 text-rose-300 border border-rose-500/50';
            return;
        }
        const staleSec = Math.floor((Date.now() - (v5mState.lastVolChangeAt || Date.now())) / 1000);
        if (isMarketLive && staleSec >= 45) {
            pill.textContent = `🟡 NO NEW PRINTS (${staleSec}s) · ${timeTxt}`;
            pill.className = 'px-1.5 py-0.5 rounded text-[8px] font-mono font-black bg-amber-950/70 text-amber-300 border border-amber-500/50';
        } else {
            pill.textContent = `🟢 LIVE SYNC · ${timeTxt}`;
            pill.className = 'px-1.5 py-0.5 rounded text-[8px] font-mono font-black bg-emerald-950/60 text-emerald-300 border border-emerald-500/40';
        }
    }

    let lastAnalyticsSyncAt = 0;
    async function syncOrderFlowAnalyticsToDb(force = false) {
        const nowMs = Date.now();
        if (!force && (nowMs - lastAnalyticsSyncAt) < 20000) return;
        if (!v5mState.data || !Array.isArray(v5mState.data.buckets) || v5mState.data.buckets.length === 0) return;
        lastAnalyticsSyncAt = nowMs;

        try {
            const dateStr = "{{ $workingDate }}";
            const sym = state.symbol || 'NIFTY';
            const data = v5mState.data;
            const bQty = Number(sessionDominanceState.buyQty || data.total_buy_qty || 0);
            const sQty = Number(sessionDominanceState.sellQty || data.total_sell_qty || 0);
            const bTrd = Number(sessionDominanceState.buyTrades || data.total_buy_trades || 0);
            const sTrd = Number(sessionDominanceState.sellTrades || data.total_sell_trades || 0);
            const netCvd = bQty - sQty;
            const ratio = sQty > 0 ? (bQty / sQty) : (bQty > 0 ? 99.0 : 1.0);
            const sellRatio = bQty > 0 ? (sQty / bQty) : (sQty > 0 ? 99.0 : 1.0);
            const isBuyDom = bQty > sQty * 1.15;
            const isSellDom = sQty > bQty * 1.15;
            let biasLabel = 'BALANCED';
            if (isBuyDom && ratio >= 2.0) biasLabel = 'BUY ON DIP';
            else if (isBuyDom) biasLabel = 'BULLISH EDGE';
            else if (isSellDom && sellRatio >= 2.0) biasLabel = 'SELL ON RALLY';
            else if (isSellDom) biasLabel = 'BEARISH EDGE';

            const bids = state.depthData?.bids || [];
            const asks = state.depthData?.asks || [];
            const total30Bid = bids.reduce((acc, lv) => acc + (lv.qty || 0), 0);
            const total30Ask = asks.reduce((acc, lv) => acc + (lv.qty || 0), 0);
            let pocPrice = null, pocQty = 0;
            [...bids, ...asks].forEach(lv => {
                if ((lv.qty || 0) > pocQty) { pocQty = lv.qty; pocPrice = lv.price; }
            });

            const candlesPayload = data.buckets.map(b => {
                const histEntry = v5mState.dynamicsHistory?.[b.time] || null;
                const ev = histEntry?.events || {};
                const radarAlerts = typeof getStealthAlertsForBucket === 'function' ? getStealthAlertsForBucket(b.time) : [];
                const totTrd = (b.buy_trades || 0) + (b.sell_trades || 0);
                const avgQ = totTrd > 0 ? Math.round((b.total_qty || 0) / totTrd) : 0;
                const isStealth = totTrd >= (alertSettings.stealthMinTrades || 80) && avgQ > 0 && avgQ <= 130 && Number(b.dominance_ratio || 1) >= 2.0;

                return {
                    window_time: b.time,
                    buy_qty: b.buy_qty || 0,
                    sell_qty: b.sell_qty || 0,
                    total_qty: b.total_qty || 0,
                    net_delta: b.net_delta || 0,
                    cvd: b.cvd || 0,
                    buy_trades: b.buy_trades || 0,
                    sell_trades: b.sell_trades || 0,
                    dominance_ratio: b.dominance_ratio || 1,
                    dominant_side: b.dominant_side || 'BUY',
                    open_price: b.open_price || 0,
                    high_price: b.high_price || 0,
                    low_price: b.low_price || 0,
                    close_price: b.close_price || 0,
                    price_change: b.price_change || 0,
                    price_range: b.price_range || 0,
                    event_short: b.event_short || 'CHOP',
                    event_tag: b.event || null,
                    final_dynamics: b.dynamics || 'NORMAL',
                    is_alert: !!b.is_alert,
                    is_stealth_slicing: isStealth,
                    vol_coil_count: Number(ev.VOL_COMPRESSION?.count || 0),
                    bear_abs_count: Number(ev.BEAR_ABSORPTION?.count || 0),
                    bull_abs_count: Number(ev.BULL_ABSORPTION?.count || 0),
                    iceberg_count: radarAlerts.filter(a => a.type === 'ICEBERG').length,
                    spoof_count: radarAlerts.filter(a => a.type === 'SPOOF').length,
                    intra_bar_history: histEntry
                };
            });

            const payload = {
                trade_date: dateStr,
                symbol: sym,
                candles: candlesPayload,
                session_summary: {
                    total_buy_qty: bQty,
                    total_sell_qty: sQty,
                    total_vol: bQty + sQty,
                    total_buy_trades: bTrd,
                    total_sell_trades: sTrd,
                    total_trades: bTrd + sTrd,
                    net_cvd: netCvd,
                    session_ratio: Number((bQty >= sQty ? ratio : sellRatio).toFixed(2)),
                    dominant_side: bQty >= sQty ? 'BUY' : 'SELL',
                    bias_label: biasLabel,
                    total_30_bid: total30Bid,
                    total_30_ask: total30Ask,
                    vpoc_price: state.depthData?.vpoc?.price || null,
                    vpoc_qty: state.depthData?.vpoc?.volume || 0,
                    poc_price: pocPrice,
                    poc_qty: pocQty,
                    top5_buys: (state.todayClusters?.topAsk || []).slice(0, 5),
                    top5_sells: (state.todayClusters?.topBid || []).slice(0, 5),
                    highest_traded_ask: (state.topTradedVolume?.allAsk || []).slice(0, 10),
                    highest_traded_bid: (state.topTradedVolume?.allBid || []).slice(0, 10),
                }
            };

            const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            await fetch('/api/order-flow/sync-analytics', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    ...(csrf ? { 'X-CSRF-TOKEN': csrf } : {})
                },
                body: JSON.stringify(payload)
            });
        } catch (e) {
            console.warn('OrderFlow analytics sync error:', e);
        }
    }

    (async function backfillLocalStorageDynamicsHistory() {
        try {
            if (localStorage.getItem('order_flow_v5m_dyn_backfilled_v1') === '1') return;
            const prefix = 'order_flow_v5m_dyn_hist_';
            const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            for (let i = 0; i < localStorage.length; i++) {
                const k = localStorage.key(i);
                if (!k || !k.startsWith(prefix)) continue;
                const rest = k.slice(prefix.length); // YYYY-MM-DD_SYMBOL
                const parts = rest.split('_');
                if (parts.length < 2) continue;
                const dDate = parts[0];
                const dSym = parts.slice(1).join('_');
                const parsed = JSON.parse(localStorage.getItem(k) || '{}');
                if (parsed && Object.keys(parsed).length > 0) {
                    await fetch('/api/order-flow/sync-analytics', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            ...(csrf ? { 'X-CSRF-TOKEN': csrf } : {})
                        },
                        body: JSON.stringify({
                            trade_date: dDate,
                            symbol: dSym,
                            dynamics_history_only: parsed
                        })
                    });
                }
            }
            localStorage.setItem('order_flow_v5m_dyn_backfilled_v1', '1');
        } catch (e) {}
    })();

    function check5mVolumeAlerts(buckets, thresh) {
        if (!buckets || buckets.length === 0) return;

        // Initialize set on first run and record historical past candles so we don't spam audio on page load
        if (!v5mState.alertedCandles) {
            v5mState.alertedCandles = new Set();
            buckets.forEach(b => {
                const isAlert = b.is_alert || (b.total_qty >= thresh) || (b.buy_qty >= thresh) || (b.sell_qty >= thresh);
                if (isAlert) {
                    v5mState.alertedCandles.add(`${b.time}_${thresh}`);
                }
            });
            v5mState.initialLoadDone = true;
            return;
        }

        // Check active / recent 2 candles (current live candle + recently closed)
        const checkCount = Math.min(2, buckets.length);
        for (let i = buckets.length - checkCount; i < buckets.length; i++) {
            const b = buckets[i];
            const isAlert = b.is_alert || (b.total_qty >= thresh) || (b.buy_qty >= thresh) || (b.sell_qty >= thresh);
            if (!isAlert) continue;

            const alertKey = `${b.time}_${thresh}`;
            if (!v5mState.alertedCandles.has(alertKey)) {
                v5mState.alertedCandles.add(alertKey);
                trigger5mVolumeAlert(b, thresh);
            }
        }
    }

    function trigger5mVolumeAlert(b, thresh) {
        const isBuy = (b.dominant_side === 'BUY');
        const domSide = isBuy ? 'BUY' : 'SELL';

        // 1. Audio Alarm (respects 5M audio toggle, master toggle, and alertSettings)
        const isSoundOn = (v5mState.soundEnabled !== false && state.soundEnabled !== false && alertSettings.soundEnabled !== false);
        if (isSoundOn) {
            playSynthesizedAlert(alertSettings.soundProfile || 'crystal', domSide);
        }

        // 2. High-Visibility Pop-up Toast Alert
        show5mVolumeAlertToast(b, thresh, false);

        // 3. Record in Alert Feed History Stream
        if (typeof recordAlertEvent === 'function') {
            recordAlertEvent({
                type: '5M_VOLUME_SURGE',
                side: domSide,
                title: `⚡ 5M Surge: ${formatV5mQty(Math.max(b.buy_qty, b.sell_qty))} ${domSide}`,
                details: `Time ${b.time} · Buy: ${formatV5mQty(b.buy_qty)} | Sell: ${formatV5mQty(b.sell_qty)} | Net: ${b.net_delta >= 0 ? '+' : ''}${formatV5mQty(b.net_delta)} | ${b.event}`,
                guidance: `⚡ ${b.dominance_ratio}x ${domSide} Dominance`,
                sound: alertSettings.soundProfile || 'crystal'
            });
        }
    }

    function show5mVolumeAlertToast(candle, thresh, isTest = false) {
        const portal = document.getElementById('v5m-toast-portal');
        if (!portal) return;

        const isBuy = (candle.dominant_side === 'BUY');
        const sideColor = isBuy ? 'text-emerald-400' : 'text-rose-400';
        const sideBorder = isBuy ? 'border-emerald-500/80 shadow-emerald-950/40' : 'border-rose-500/80 shadow-rose-950/40';
        const beaconBg = isBuy ? 'bg-emerald-400' : 'bg-rose-500';

        const toast = document.createElement('div');
        toast.className = `pointer-events-auto rounded-xl p-3 border-2 ${sideBorder} bg-slate-950/95 shadow-2xl backdrop-blur-md transition-all duration-300 transform -translate-y-2 opacity-0 flex flex-col gap-2 ring-1 ring-amber-400/40`;
        
        toast.innerHTML = `
            <div class="flex items-center justify-between gap-2 border-b border-slate-800 pb-1.5">
                <div class="flex items-center gap-2">
                    <span class="flex h-2.5 w-2.5 relative">
                        <span class="animate-ping absolute inline-flex h-full w-full rounded-full ${beaconBg} opacity-75"></span>
                        <span class="relative inline-flex rounded-full h-2.5 w-2.5 ${beaconBg}"></span>
                    </span>
                    <span class="text-xs font-black tracking-wide text-amber-300">
                        ${isTest ? '🔊 5-MIN AUDIO TEST' : '⚡ 5-MIN VOLUME EXPLOSION'}
                    </span>
                    <span class="font-mono text-[10px] font-bold text-slate-300 bg-slate-900 px-1.5 py-0.2 rounded border border-slate-800">
                        ${candle.time}
                    </span>
                </div>
                <button type="button" class="text-slate-400 hover:text-white text-sm px-1 font-bold cursor-pointer transition" title="Dismiss Alert">&times;</button>
            </div>
            <div class="grid grid-cols-2 gap-2 text-[10.5px] font-mono">
                <div>
                    <span class="text-slate-500 text-[9px] uppercase font-sans block font-bold">Market Buys</span>
                    <span class="font-bold text-emerald-400 text-sm">${formatV5mQty(candle.buy_qty)}</span>
                    <span class="text-[8px] text-slate-500 font-sans block">${candle.buy_trades || ''} trades</span>
                </div>
                <div>
                    <span class="text-slate-500 text-[9px] uppercase font-sans block font-bold">Market Sells</span>
                    <span class="font-bold text-rose-400 text-sm">${formatV5mQty(candle.sell_qty)}</span>
                    <span class="text-[8px] text-slate-500 font-sans block">${candle.sell_trades || ''} trades</span>
                </div>
            </div>
            <div class="flex items-center justify-between text-[10px] font-mono border-t border-slate-800/80 pt-1.5 gap-1 flex-wrap">
                <div class="flex items-center gap-1.5">
                    <span class="font-bold ${sideColor}">${candle.dominance_ratio}x ${candle.dominant_side}</span>
                    <span class="text-slate-600">|</span>
                    <span class="font-bold ${candle.net_delta >= 0 ? 'text-emerald-300' : 'text-rose-300'}">
                        ${candle.net_delta >= 0 ? '+' : ''}${formatV5mQty(candle.net_delta)} Net
                    </span>
                </div>
                <span class="px-1.5 py-0.2 rounded text-[8.5px] font-bold border ${candle.badge_color || 'bg-slate-900 text-slate-300 border-slate-800'}">
                    ${candle.event}
                </span>
            </div>
        `;

        const closeBtn = toast.querySelector('button');
        const dismissToast = () => {
            toast.style.transform = 'translateY(-10px) scale(0.95)';
            toast.style.opacity = '0';
            setTimeout(() => {
                if (toast.parentNode) toast.parentNode.removeChild(toast);
            }, 300);
        };
        if (closeBtn) closeBtn.onclick = (e) => {
            e.stopPropagation();
            dismissToast();
        };

        toast.onclick = () => {
            const cockpit = document.getElementById('flow-5m-cockpit-card');
            if (cockpit) cockpit.scrollIntoView({ behavior: 'smooth', block: 'center' });
        };

        portal.appendChild(toast);

        requestAnimationFrame(() => {
            toast.style.transform = 'translateY(0) scale(1)';
            toast.style.opacity = '1';
        });

        setTimeout(dismissToast, isTest ? 5000 : 8500);
    }

    function update5mDepthRatioUI() {
        const depthEl = document.getElementById('v5m-depth-val');
        if (!depthEl) return;
        const tbq = state.depthData?.tbq || state.tbq || 0;
        const tsq = state.depthData?.tsq || state.tsq || 0;
        if (tbq > 0 && tsq > 0) {
            const ratio = (tbq >= tsq) ? (tbq / tsq) : (tsq / tbq);
            const side = (tbq >= tsq) ? 'Bids' : 'Asks';
            depthEl.textContent = `${ratio.toFixed(1)}x ${side}`;
            depthEl.className = (tbq >= tsq) ? 'text-emerald-300 font-bold' : 'text-rose-300 font-bold';
        } else {
            depthEl.textContent = '1.0x';
            depthEl.className = 'text-sky-300 font-bold';
        }
    }

    function formatV5mQty(qty) {
        const absQ = Math.abs(qty);
        if (absQ >= 100000) return (qty / 100000).toFixed(1) + 'L';
        if (absQ >= 1000) return (qty / 1000).toFixed(1) + 'k';
        return String(qty);
    }

    function computeV5mSessionRanks(buckets) {
        const ranks = {
            buy: new Map(),
            sell: new Map(),
            delta: new Map(),
            ratio: new Map()
        };
        if (!buckets || buckets.length === 0) return ranks;

        // Top 5 Buy Volumes
        [...buckets]
            .filter(b => b.buy_qty > 0)
            .sort((a, b) => b.buy_qty - a.buy_qty)
            .slice(0, 5)
            .forEach((b, idx) => ranks.buy.set(b.time, idx + 1));

        // Top 5 Sell Volumes
        [...buckets]
            .filter(b => b.sell_qty > 0)
            .sort((a, b) => b.sell_qty - a.sell_qty)
            .slice(0, 5)
            .forEach((b, idx) => ranks.sell.set(b.time, idx + 1));

        // Top 5 Net Delta (by magnitude)
        [...buckets]
            .filter(b => Math.abs(b.net_delta) > 0)
            .sort((a, b) => Math.abs(b.net_delta) - Math.abs(a.net_delta))
            .slice(0, 5)
            .forEach((b, idx) => ranks.delta.set(b.time, idx + 1));

        // Top 5 Dominance Ratios (for meaningful candles)
        [...buckets]
            .filter(b => (b.buy_qty + b.sell_qty) >= 10000)
            .sort((a, b) => b.dominance_ratio - a.dominance_ratio)
            .slice(0, 5)
            .forEach((b, idx) => ranks.ratio.set(b.time, idx + 1));

        return ranks;
    }

    function getV5mRankBadge(rank, side = 'neutral') {
        if (!rank || rank > 5) return '';
        if (rank === 1) {
            return `<span class="px-1 py-0.2 rounded text-[7.5px] font-black bg-amber-500/30 text-amber-300 border border-amber-400/60 shadow-xs leading-none shrink-0" title="Session #1 Rank">#1</span>`;
        }
        if (rank === 2) {
            return `<span class="px-1 py-0.2 rounded text-[7.5px] font-black bg-cyan-500/25 text-cyan-300 border border-cyan-400/50 shadow-xs leading-none shrink-0" title="Session #2 Rank">#2</span>`;
        }
        if (rank === 3) {
            const col = (side === 'sell') ? 'bg-rose-500/25 text-rose-300 border-rose-400/50' : 'bg-emerald-500/25 text-emerald-300 border-emerald-400/50';
            return `<span class="px-1 py-0.2 rounded text-[7.5px] font-black ${col} shadow-xs leading-none shrink-0" title="Session #3 Rank">#3</span>`;
        }
        return `<span class="px-1 py-0.2 rounded text-[7.5px] font-bold bg-slate-800 text-slate-300 border border-slate-700 leading-none shrink-0" title="Session Top 5 Rank">#${rank}</span>`;
    }

    function render5mEventsTable() {
        const tbody = document.getElementById('v5m-table-body');
        const countEl = document.getElementById('v5m-table-count');
        if (!tbody || !v5mState.data || !v5mState.data.buckets) return;

        const buckets = v5mState.data.buckets;
        if (buckets.length === 0) {
            if (countEl) countEl.textContent = '0 Candles';
            tbody.innerHTML = `<tr><td colspan="7" class="py-4 text-center text-slate-500 italic">No trade prints recorded yet today.</td></tr>`;
            return;
        }

        const ranks = computeV5mSessionRanks(buckets);

        // Compute current 5-min live bucket for today so current time is highlighted & auto-unhighlighted once passed
        const nowDt = new Date();
        const todayStr = `${nowDt.getFullYear()}-${String(nowDt.getMonth() + 1).padStart(2, '0')}-${String(nowDt.getDate()).padStart(2, '0')}`;
        const isToday = ("{{ $workingDate }}" === todayStr);
        const hhmmNow = `${String(nowDt.getHours()).padStart(2, '0')}:${String(nowDt.getMinutes()).padStart(2, '0')}`;
        const curBucketTime = `${String(nowDt.getHours()).padStart(2, '0')}:${String(Math.floor(nowDt.getMinutes() / 5) * 5).padStart(2, '0')}`;

        // Show newest first (reverse chronological)
        const reversed = [...buckets].reverse();
        if (isToday && hhmmNow >= '09:15' && hhmmNow <= '15:30' && !reversed.some(b => b.time === curBucketTime)) {
            reversed.unshift({
                time: curBucketTime,
                buy_qty: 0,
                sell_qty: 0,
                total_qty: 0,
                net_delta: 0,
                buy_trades: 0,
                sell_trades: 0,
                dominance_ratio: '1.00',
                dominant_side: 'BUY',
                price_change: 0,
                open_price: 0,
                close_price: 0,
                price_range: 0,
                event: '⏳ AWAITING PRINTS',
                badge_color: 'text-slate-400 bg-slate-900 border-slate-700',
                dynamics: 'NORMAL',
                dynamics_tag: '',
                is_alert: false
            });
        }
        const filter = v5mState.tableFilter || 'all';

        const isBucketStealth = (b) => {
            const totTrd = (b.buy_trades || 0) + (b.sell_trades || 0);
            const avgQ = totTrd > 0 ? Math.round((b.total_qty || 0) / totTrd) : 0;
            return alertSettings.enableStealthRadar !== false && totTrd >= (alertSettings.stealthMinTrades || 80) && avgQ > 0 && avgQ <= 130 && Number(b.dominance_ratio || 1) >= 2.0;
        };

        let filtered = reversed;
        if (filter === 'events_only') {
            filtered = reversed.filter(b => b.is_alert || (b.event && !b.event.includes('BALANCED CHOP')));
        } else if (filter === 'absorption_only') {
            filtered = reversed.filter(b => (b.dynamics && b.dynamics !== 'NORMAL') || getV5mHistoryEntries(b.time, b.dynamics).length > 0);
        } else if (filter === 'liquidity_any') {
            filtered = reversed.filter(b => getStealthAlertsForBucket(b.time).length > 0 || isBucketStealth(b));
        } else if (filter === 'spoof_only') {
            filtered = reversed.filter(b => getStealthAlertsForBucket(b.time).some(a => a.type === 'SPOOF'));
        } else if (filter === 'iceberg_only') {
            filtered = reversed.filter(b => getStealthAlertsForBucket(b.time).some(a => a.type === 'ICEBERG'));
        } else if (filter === 'stealth_only') {
            filtered = reversed.filter(b => getStealthAlertsForBucket(b.time).some(a => a.type === 'STEALTH') || isBucketStealth(b));
        } else if (filter === 'buy_only') {
            filtered = reversed.filter(b => b.dominant_side === 'BUY');
        } else if (filter === 'sell_only') {
            filtered = reversed.filter(b => b.dominant_side === 'SELL');
        } else if (filter === 'top_only') {
            filtered = reversed.filter(b => ranks.buy.has(b.time) || ranks.sell.has(b.time) || ranks.delta.has(b.time) || ranks.ratio.has(b.time));
        }

        const ht = v5mState.hideTypes || {};
        const getVisibleRadarAlerts = (timeKey) => {
            return getStealthAlertsForBucket(timeKey).filter(a => {
                if (a.type === 'ICEBERG' && ht.iceberg) return false;
                if (a.type === 'SPOOF' && ht.spoof) return false;
                if (a.type === 'STEALTH' && ht.stealth) return false;
                return true;
            });
        };

        if (v5mState.hideChop) {
            filtered = filtered.filter(b => {
                const isLive = isToday && b.time === curBucketTime;
                const isAlert = b.is_alert || (b.total_qty >= v5mState.alertThresh);
                const hasHist = !ht.history && getV5mHistoryEntries(b.time, b.dynamics).length > 0;
                const hasDyn = (b.dynamics && b.dynamics !== 'NORMAL') || hasHist;
                const hasRadar = getVisibleRadarAlerts(b.time).length > 0 || (!ht.stealth && isBucketStealth(b));
                const isChopOnly = b.event && b.event.includes('BALANCED CHOP');
                return isLive || isAlert || hasDyn || hasRadar || !isChopOnly;
            });
        }

        if (countEl) {
            countEl.textContent = (filter === 'all' && !v5mState.hideChop) ? `${buckets.length} Candles` : `${filtered.length} / ${buckets.length} Candles`;
        }

        if (filtered.length === 0) {
            tbody.innerHTML = `<tr><td colspan="7" class="py-4 text-center text-slate-500 italic">No 5-min candles match current filter (${filter}${v5mState.hideChop ? ' + Hide Chop' : ''}).</td></tr>`;
            return;
        }

        let rowsHtml = '';
        filtered.forEach((b, rowIdx) => {
            const isLiveRow = isToday && b.time === curBucketTime;
            const isAlert = b.is_alert || (b.total_qty >= v5mState.alertThresh);
            const hasTopRank = ranks.buy.has(b.time) || ranks.sell.has(b.time) || ranks.delta.has(b.time);
            const hasAbsorption = (b.dynamics && b.dynamics !== 'NORMAL');
            const isEvenRow = (rowIdx % 2 === 0);
            const zebraBase = isEvenRow ? 'bg-slate-900/80 hover:bg-slate-800/70' : 'bg-[#070b14] hover:bg-slate-800/60';
            const rowBg = isLiveRow
                ? 'bg-sky-950/45 ring-1 ring-inset ring-sky-400/60 hover:bg-sky-950/55'
                : (hasAbsorption
                    ? (isEvenRow ? 'bg-teal-950/35 hover:bg-teal-950/45' : 'bg-teal-950/20 hover:bg-teal-950/35')
                    : (hasTopRank
                        ? (isEvenRow ? 'bg-amber-950/25 hover:bg-amber-950/35' : 'bg-amber-950/15 hover:bg-amber-950/25')
                        : (isAlert ? (isEvenRow ? 'bg-indigo-950/35 hover:bg-indigo-950/45' : 'bg-indigo-950/20 hover:bg-indigo-950/35') : zebraBase)));
            const alertGlow = isLiveRow
                ? 'border-l-2 border-l-sky-400 pl-2'
                : (hasAbsorption
                    ? 'border-l-2 border-l-teal-400 pl-2'
                    : (isAlert ? 'border-l-2 border-l-amber-400 pl-2' : (hasTopRank ? 'border-l-2 border-l-cyan-400 pl-2' : 'pl-2.5')));

            const netSign = b.net_delta >= 0 ? '+' : '';
            const netColor = b.net_delta >= 0 ? 'text-emerald-400' : 'text-rose-400';
            const ratioSide = b.dominant_side;
            const ratioBadge = (ratioSide === 'BUY') 
                ? 'bg-emerald-950 text-emerald-300 border-emerald-800' 
                : 'bg-rose-950 text-rose-300 border-rose-800';

            const buyRank = ranks.buy.get(b.time);
            const sellRank = ranks.sell.get(b.time);
            const deltaRank = ranks.delta.get(b.time);
            const ratioRank = ranks.ratio.get(b.time);

            // Price Movement OHLC format
            const pDiff = (b.price_change !== undefined && b.price_change !== null) ? Number(b.price_change) : 0;
            const pSign = pDiff > 0 ? '+' : '';
            const pColor = pDiff > 0 ? 'text-emerald-400' : (pDiff < 0 ? 'text-rose-400' : 'text-slate-400');
            const oPrice = (b.open_price !== undefined && b.open_price > 0) ? `₹${Number(b.open_price).toFixed(1)}` : '--';
            const cPrice = (b.close_price !== undefined && b.close_price > 0) ? `₹${Number(b.close_price).toFixed(1)}` : '--';
            const pRange = (b.price_range !== undefined && b.price_range > 0) ? `${Number(b.price_range).toFixed(1)}p` : '0p';

            rowsHtml += `
                <tr class="transition-colors ${rowBg}">
                    <td class="py-1.5 ${alertGlow} font-black text-sm sm:text-base ${isLiveRow ? 'text-sky-300' : 'text-slate-200'} whitespace-nowrap">
                        ${b.time}
                        ${isLiveRow ? '<span class="ml-1 px-1.5 py-0.2 rounded text-[9px] font-black bg-sky-500/25 text-sky-300 border border-sky-400/60 animate-pulse">LIVE</span>' : ''}
                        ${isAlert ? '<span class="text-amber-400 ml-0.5" title="Institutional High Volume Wave">⚡</span>' : ''}
                    </td>
                    <td class="py-1.5 px-2.5 text-right whitespace-nowrap">
                        <div class="flex items-center justify-end gap-1">
                            ${getV5mRankBadge(buyRank, 'buy')}
                            <span class="font-extrabold text-sm sm:text-base text-emerald-400">${formatV5mQty(b.buy_qty)}</span>
                        </div>
                        <span class="text-[10.5px] text-slate-400 font-sans block leading-tight text-right font-medium">${b.buy_trades} trd</span>
                    </td>
                    <td class="py-1.5 px-2.5 text-right whitespace-nowrap">
                        <div class="flex items-center justify-end gap-1">
                            ${getV5mRankBadge(sellRank, 'sell')}
                            <span class="font-extrabold text-sm sm:text-base text-rose-400">${formatV5mQty(b.sell_qty)}</span>
                        </div>
                        <span class="text-[10.5px] text-slate-400 font-sans block leading-tight text-right font-medium">${b.sell_trades} trd</span>
                    </td>
                    <td class="py-1.5 px-2.5 text-right whitespace-nowrap">
                        <div class="flex items-center justify-end gap-1">
                            ${getV5mRankBadge(deltaRank, b.net_delta >= 0 ? 'buy' : 'sell')}
                            <span class="font-extrabold text-sm sm:text-base ${netColor}">${netSign}${formatV5mQty(b.net_delta)}</span>
                        </div>
                    </td>
                    <td class="py-1.5 px-2.5 text-center whitespace-nowrap">
                        <div class="inline-flex items-center gap-1">
                            <span class="px-2 py-0.5 rounded text-xs sm:text-[13px] font-mono font-black border ${ratioBadge}">
                                ${b.dominance_ratio}x ${ratioSide}
                            </span>
                            ${getV5mRankBadge(ratioRank)}
                        </div>
                    </td>
                    <td class="py-1.5 px-2.5 text-center whitespace-nowrap">
                        <div class="flex flex-col items-center justify-center">
                            <span class="font-black text-sm sm:text-base ${pColor}">${pSign}${pDiff.toFixed(2)} pts</span>
                            <span class="text-[10.5px] text-slate-400 font-mono tracking-tight block">O: ${oPrice} · C: ${cPrice} <span class="text-slate-500">(${pRange})</span></span>
                        </div>
                    </td>
                    <td class="py-1.5 px-2.5">
                        <div class="flex flex-col gap-1 items-start">
                            <div class="flex items-center gap-1.5 flex-wrap">
                                <span class="px-2 py-0.5 rounded text-[11px] sm:text-xs font-bold border ${b.badge_color}">
                                    ${b.event}
                                </span>
                                ${b.dynamics_tag ? `
                                    <span class="px-2 py-0.5 rounded text-[11px] sm:text-xs font-black border ${b.dynamics_color} animate-in fade-in">
                                        ${b.dynamics_tag}
                                    </span>
                                ` : ''}
                            </div>
                            ${(() => {
                                if (ht.stealth) return '';
                                const totTrd = (b.buy_trades || 0) + (b.sell_trades || 0);
                                const avgQ = totTrd > 0 ? Math.round((b.total_qty || 0) / totTrd) : 0;
                                const isStealth = alertSettings.enableStealthRadar !== false && totTrd >= (alertSettings.stealthMinTrades || 80) && avgQ > 0 && avgQ <= 130 && Number(b.dominance_ratio || 1) >= 2.0;
                                return isStealth ? `<span class="px-2 py-0.5 rounded text-[10.5px] sm:text-[11px] font-mono font-black border text-indigo-300 bg-indigo-950/70 border-indigo-500/50">🥷 Stealth Slicing (${totTrd} trd @ ${avgQ} avg)</span>` : '';
                            })()}
                            ${(() => {
                                const visibleAlerts = getVisibleRadarAlerts(b.time);
                                if (!visibleAlerts.length) return '';
                                const groups = {};
                                visibleAlerts.forEach(a => {
                                    if (!groups[a.type]) groups[a.type] = [];
                                    groups[a.type].push(a);
                                });
                                const groupMeta = {
                                    ICEBERG: { title: '🧊 ICEBERG RELOAD', tone: 'bg-cyan-950/50 border-cyan-500/45 text-cyan-300', hdr: 'text-cyan-200' },
                                    SPOOF:   { title: '👻 SPOOF WALL PULLED', tone: 'bg-amber-950/50 border-amber-500/45 text-amber-300', hdr: 'text-amber-200' },
                                    STEALTH: { title: '🥷 STEALTH ALGO SLICING', tone: 'bg-indigo-950/50 border-indigo-500/45 text-indigo-300', hdr: 'text-indigo-200' },
                                };
                                return Object.entries(groups).map(([type, items]) => {
                                    const gm = groupMeta[type] || groupMeta.STEALTH;
                                    const groupKey = `${b.time}_${type}`;
                                    const userPref = v5mState.expandedAlertGroups?.[groupKey];
                                    const isOpen = (userPref !== undefined) ? !!userPref : isLiveRow;
                                    const linesHtml = isOpen ? items.map(a => {
                                        const sideColor = (a.side === 'BID' || a.side === 'BUY') ? 'text-emerald-300' : 'text-rose-300';
                                        return `
                                            <div class="flex items-center justify-between gap-2 text-[10.5px] sm:text-[11px] font-mono leading-snug border-t border-white/10 pt-0.5 mt-0.5">
                                                <span class="text-slate-200"><strong class="${sideColor}">(${a.side})</strong> ${a.detail}</span>
                                                <span class="text-slate-400 text-[10px] shrink-0">${a.time}</span>
                                            </div>
                                        `;
                                    }).join('') : '';
                                    return `
                                        <div class="w-full px-2 py-1 rounded-lg border ${gm.tone}">
                                            <button type="button" onclick="toggleV5mAlertGroup('${groupKey}', ${isOpen})" class="w-full flex items-center justify-between gap-2 text-[10.5px] sm:text-[11px] font-black ${gm.hdr} hover:bg-white/5 rounded px-1 -mx-1 py-0.2 transition cursor-pointer text-left">
                                                <span>${gm.title}</span>
                                                <span class="flex items-center gap-1.5 shrink-0">
                                                    <span class="px-1.5 py-0.2 rounded bg-black/35 text-[9.5px] font-mono">×${items.length}</span>
                                                    <span class="text-[10px] opacity-80">${isOpen ? '▾' : '▸'}</span>
                                                </span>
                                            </button>
                                            ${linesHtml}
                                        </div>
                                    `;
                                }).join('');
                            })()}
                            ${ht.history ? '' : getV5mHistoryEntries(b.time, b.dynamics).map(h => {
                                const hCount = h.count > 1 ? `×${h.count}` : '×1';
                                const hDeltaSign = h.peakDelta >= 0 ? '+' : '';
                                const hTag = h.key !== (b.dynamics || 'NORMAL') ? 'Prev' : 'Re-trig';
                                return `
                                    <span class="px-2 py-0.5 rounded text-[10.5px] sm:text-[11px] font-mono font-bold border ${h.meta.badgeClass} flex items-center gap-1 flex-wrap" title="Recorded at ${h.lastSeen} | Peak Vol: ${formatV5mQty(h.peakVol)} | Peak Δ: ${hDeltaSign}${formatV5mQty(h.peakDelta)} | Range: ${Number(h.priceRange || 0).toFixed(1)}p">
                                        <span class="w-1.5 h-1.5 rounded-full shrink-0" style="background:${h.meta.dotColor}"></span>
                                        <span>${h.meta.icon} ${h.meta.short} (${hCount})</span>
                                        <span class="opacity-80 font-normal">· ${hTag} @ ${h.lastSeen} · Vol ${formatV5mQty(h.peakVol)} · R ${Number(h.priceRange || 0).toFixed(1)}p</span>
                                    </span>
                                `;
                            }).join('')}
                        </div>
                    </td>
                </tr>
            `;
        });

        tbody.innerHTML = rowsHtml;
    }

    function render5mVolumeChart() {
        const container = document.getElementById('v5m-chart-container');
        const containerH = v5mState.height || 300;
        if (container) {
            container.style.height = `${containerH}px`;
        }

        const isScroll = (v5mState.barMode !== 'fit');
        const scrollWrapper = document.getElementById('v5m-chart-scroll-wrapper');
        const innerWrapper = document.getElementById('v5m-canvas-inner-wrapper');
        const yAxisRail = document.getElementById('v5m-yaxis-rail');
        const yAxisCanvas = document.getElementById('chart-5m-yaxis');
        const canvas = document.getElementById('chart-5m-volume-flow');
        if (!canvas || !v5mState.data || !v5mState.data.buckets) return;

        const buckets = v5mState.data.buckets;
        if (buckets.length === 0) return;

        const mode = v5mState.viewMode;
        const thresh = v5mState.alertThresh || 100000;
        const ranks = computeV5mSessionRanks(buckets);

        const dpr = window.devicePixelRatio || 1;
        const availWidth = scrollWrapper ? (scrollWrapper.clientWidth || 700) : 700;

        // Dynamic Sizing for Horizontal Scroll vs Fit View
        let width = availWidth;
        if (isScroll) {
            if (yAxisRail) {
                yAxisRail.classList.remove('hidden');
                yAxisRail.style.display = 'block';
            }
            // Generous spacing: 68px per candle slot gives Buy/Sell bars 22px each with comfortable 20px gap between candle pairs
            const candleSlotW = (mode === 'delta') ? 56 : 68;
            const requiredWidth = Math.max(availWidth, buckets.length * candleSlotW + 40);
            width = requiredWidth;

            if (innerWrapper) {
                innerWrapper.style.width = `${requiredWidth}px`;
                innerWrapper.style.minWidth = `${requiredWidth}px`;
            }
            canvas.style.width = `${requiredWidth}px`;
            canvas.style.minWidth = `${requiredWidth}px`;
            canvas.style.height = '100%';

            if (scrollWrapper) {
                scrollWrapper.style.overflowX = 'auto';
                scrollWrapper.style.overflowY = 'hidden';
                if (!scrollWrapper._wheelBound) {
                    scrollWrapper._wheelBound = true;
                    scrollWrapper.addEventListener('wheel', (evt) => {
                        if (evt.deltaY !== 0 && !evt.shiftKey) {
                            evt.preventDefault();
                            scrollWrapper.scrollLeft += evt.deltaY;
                            v5mState.userHasScrolled = (scrollWrapper.scrollLeft + scrollWrapper.clientWidth < scrollWrapper.scrollWidth - 30);
                        }
                    }, { passive: false });
                    scrollWrapper.addEventListener('scroll', () => {
                        v5mState.userHasScrolled = (scrollWrapper.scrollLeft + scrollWrapper.clientWidth < scrollWrapper.scrollWidth - 30);
                    });
                }
            }
        } else {
            if (yAxisRail) {
                yAxisRail.classList.add('hidden');
                yAxisRail.style.display = 'none';
            }
            width = availWidth;
            if (innerWrapper) {
                innerWrapper.style.width = '100%';
                innerWrapper.style.minWidth = '100%';
            }
            canvas.style.width = '100%';
            canvas.style.minWidth = '100%';
            canvas.style.height = '100%';

            if (scrollWrapper) {
                scrollWrapper.style.overflowX = 'hidden';
                scrollWrapper.scrollLeft = 0;
            }
        }

        const height = containerH;
        canvas.width = Math.round(width * dpr);
        canvas.height = Math.round(height * dpr);

        const ctx = canvas.getContext('2d');
        ctx.resetTransform();
        ctx.scale(dpr, dpr);
        ctx.clearRect(0, 0, width, height);

        const padLeft = isScroll ? 10 : 42;
        const padRight = 14;
        const padTop = 32;
        const padBottom = 36;
        const plotW = width - padLeft - padRight;
        const plotH = height - padTop - padBottom;
        const n = buckets.length;
        const slotW = plotW / Math.max(n, 12);

        // ── COMPUTE SPACIOUS TIME LABELS (15-MIN / 30-MIN INTERVALS WITH NO COLLISION) ──
        const minLabelSpacing = isScroll ? 110 : 85;
        let lastLabelX = -999;
        const timeLabelsToDraw = [];

        buckets.forEach((b, idx) => {
            const centerX = padLeft + (idx * slotW) + (slotW / 2);
            const isFirst = (idx === 0);

            // In Scroll mode: target standard 15m intervals (:00, :15, :30, :45)
            // In Fit mode: target standard 30m intervals (:00, :30) or 15m if spacious
            const isQuarterHour = b.time.endsWith(':00') || b.time.endsWith(':15') || b.time.endsWith(':30') || b.time.endsWith(':45');
            const isHalfHour = b.time.endsWith(':00') || b.time.endsWith(':30');
            const isCandidate = isScroll ? isQuarterHour : (plotW > 1100 ? isQuarterHour : isHalfHour);

            if (isFirst || isCandidate) {
                if (centerX - lastLabelX >= minLabelSpacing) {
                    timeLabelsToDraw.push({ idx, time: b.time, x: centerX, isLive: false, isMajor: b.time.endsWith(':00') });
                    lastLabelX = centerX;
                }
            }
        });

        // Always ensure latest (live) candle has its clear timestamp
        if (n > 0) {
            const lastCandle = buckets[n - 1];
            const lastX = padLeft + ((n - 1) * slotW) + (slotW / 2);
            if (timeLabelsToDraw.length > 0) {
                const prevLabel = timeLabelsToDraw[timeLabelsToDraw.length - 1];
                if (lastX - prevLabel.x < (isScroll ? 75 : 55)) {
                    // Prevent crowding: if previous is not a major hour mark, remove it in favor of live candle
                    if (!prevLabel.isMajor) {
                        timeLabelsToDraw.pop();
                    }
                }
            }
            if (timeLabelsToDraw.length === 0 || timeLabelsToDraw[timeLabelsToDraw.length - 1].idx !== n - 1) {
                timeLabelsToDraw.push({ idx: n - 1, time: lastCandle.time, x: lastX, isLive: true, isMajor: false });
            }
        }

        // Draw vertical time grid lines behind bars
        ctx.save();
        timeLabelsToDraw.forEach(item => {
            ctx.strokeStyle = item.isMajor ? 'rgba(56, 189, 248, 0.16)' : 'rgba(51, 65, 85, 0.35)';
            ctx.lineWidth = item.isMajor ? 1.2 : 0.8;
            ctx.setLineDash(item.isMajor ? [4, 4] : [2, 4]);
            ctx.beginPath();
            ctx.moveTo(item.x, padTop);
            ctx.lineTo(item.x, padTop + plotH);
            ctx.stroke();
        });
        ctx.restore();

        if (mode === 'delta') {
            // ── NET DELTA BARS MODE ──
            let maxDelta = 10000;
            buckets.forEach(b => {
                const a = Math.abs(b.net_delta);
                if (a > maxDelta) maxDelta = a;
            });
            maxDelta = Math.ceil(maxDelta / 20000) * 20000;
            const zeroY = padTop + (plotH / 2);

            // Render Pinned Left Rail in Scroll Mode
            if (isScroll && yAxisCanvas) {
                const railRect = yAxisCanvas.getBoundingClientRect();
                if (railRect.width > 0 && railRect.height > 0) {
                    yAxisCanvas.width = Math.round(railRect.width * dpr);
                    yAxisCanvas.height = Math.round(railRect.height * dpr);
                    const yCtx = yAxisCanvas.getContext('2d');
                    yCtx.resetTransform();
                    yCtx.scale(dpr, dpr);
                    yCtx.clearRect(0, 0, railRect.width, railRect.height);

                    const rW = railRect.width;
                    yCtx.textAlign = 'right';
                    yCtx.textBaseline = 'middle';

                    yCtx.fillStyle = '#34d399';
                    yCtx.font = 'bold 10px monospace';
                    yCtx.fillText(`+${formatV5mQty(maxDelta)}`, rW - 4, padTop + 4);

                    yCtx.fillStyle = '#94a3b8';
                    yCtx.font = 'bold 10px monospace';
                    yCtx.fillText('0', rW - 4, zeroY);

                    yCtx.fillStyle = '#fb7185';
                    yCtx.font = 'bold 10px monospace';
                    yCtx.fillText(`-${formatV5mQty(maxDelta)}`, rW - 4, padTop + plotH - 4);
                }
            } else if (!isScroll) {
                // Main canvas Y-axis labels
                ctx.fillStyle = '#64748b';
                ctx.font = 'bold 10px monospace';
                ctx.textAlign = 'right';
                ctx.textBaseline = 'middle';
                ctx.fillText(`+${formatV5mQty(maxDelta)}`, padLeft - 4, padTop + 4);
                ctx.fillText('0', padLeft - 4, zeroY);
                ctx.fillText(`-${formatV5mQty(maxDelta)}`, padLeft - 4, padTop + plotH - 4);
            }

            // Grid lines
            ctx.strokeStyle = 'rgba(51, 65, 85, 0.35)';
            ctx.lineWidth = 1;
            ctx.setLineDash([3, 4]);
            [padTop, padTop + (plotH * 0.25), padTop + (plotH * 0.75), padTop + plotH].forEach(yPos => {
                ctx.beginPath();
                ctx.moveTo(padLeft, yPos);
                ctx.lineTo(width - padRight, yPos);
                ctx.stroke();
            });

            // Solid Zero line
            ctx.setLineDash([]);
            ctx.strokeStyle = '#475569';
            ctx.lineWidth = 1.2;
            ctx.beginPath();
            ctx.moveTo(padLeft, zeroY);
            ctx.lineTo(width - padRight, zeroY);
            ctx.stroke();

            const barW = isScroll ? Math.max(16, slotW * 0.65) : Math.max(4, slotW * 0.7);

            buckets.forEach((b, idx) => {
                const x = padLeft + (idx * slotW) + (slotW / 2);
                const delta = b.net_delta;
                const barH = (Math.abs(delta) / maxDelta) * (plotH / 2);

                const isBull = delta >= 0;
                const isAlert = Math.abs(delta) >= (thresh / 2);
                const dRank = ranks.delta.get(b.time);

                const absSat = v5mState.absSatThresh || 35000;
                const isAbsHighlight = v5mState.absHighlight !== false;
                const dyn = b.dynamics || 'NORMAL';
                const isBullAbs = isAbsHighlight && dyn === 'BULL_ABSORPTION' && Math.abs(delta) >= absSat;
                const isBearAbs = isAbsHighlight && dyn === 'BEAR_ABSORPTION' && Math.abs(delta) >= absSat;
                const isFailedBullAbs = isAbsHighlight && dyn === 'FAILED_BULL_ABSORPTION';
                const isFailedBearAbs = isAbsHighlight && dyn === 'FAILED_BEAR_ABSORPTION';
                const isVolCoil = isAbsHighlight && dyn === 'VOL_COMPRESSION';
                const satIntensity = Math.min(1.0, Math.max(0.45, Math.abs(delta) / (absSat * 2.5)));

                if (isFailedBullAbs) {
                    ctx.fillStyle = '#fb7185';
                    ctx.shadowColor = '#f43f5e';
                    ctx.shadowBlur = 12;
                } else if (isFailedBearAbs) {
                    ctx.fillStyle = '#34d399';
                    ctx.shadowColor = '#10b981';
                    ctx.shadowBlur = 12;
                } else if (isBullAbs) {
                    ctx.fillStyle = satIntensity >= 0.75 ? '#22d3ee' : '#06b6d4';
                    ctx.shadowColor = '#22d3ee';
                    ctx.shadowBlur = Math.round(6 + satIntensity * 10);
                } else if (isBearAbs) {
                    ctx.fillStyle = satIntensity >= 0.75 ? '#fbbf24' : '#f59e0b';
                    ctx.shadowColor = '#f59e0b';
                    ctx.shadowBlur = Math.round(6 + satIntensity * 10);
                } else if (isVolCoil) {
                    ctx.fillStyle = '#a855f7';
                    ctx.shadowColor = '#a855f7';
                    ctx.shadowBlur = 8;
                } else {
                    ctx.fillStyle = isBull ? (isAlert ? '#10b981' : '#059669') : (isAlert ? '#f43f5e' : '#e11d48');
                    if (isAlert) {
                        ctx.shadowColor = isBull ? '#10b981' : '#f43f5e';
                        ctx.shadowBlur = 8;
                    } else {
                        ctx.shadowBlur = 0;
                    }
                }

                if (isBull) {
                    ctx.fillRect(x - barW / 2, zeroY - barH, barW, barH);
                } else {
                    ctx.fillRect(x - barW / 2, zeroY, barW, barH);
                }
                ctx.shadowBlur = 0;

                // Small dot(s) on delta bar if Vol Coiling / Absorption occurred earlier or multiple times
                const deltaDotY = isBull ? Math.max(padTop + 5, zeroY - barH + 6) : Math.min(padTop + plotH - 5, zeroY + barH - 6);
                drawV5mHistoryDots(ctx, b, x, deltaDotY, isScroll);

                // Price Move & Dynamics Icon
                const pDiff = (b.price_change !== undefined && b.price_change !== null) ? Number(b.price_change) : 0;
                const pSign = pDiff > 0 ? '+' : '';
                let dynIcon = '';
                if (b.dynamics === 'BULL_ABSORPTION') dynIcon = '🛡️';
                else if (b.dynamics === 'BEAR_ABSORPTION') dynIcon = '🧱';
                else if (b.dynamics === 'FAILED_BULL_ABSORPTION' || b.dynamics === 'FAILED_BEAR_ABSORPTION') dynIcon = '🔥';
                else if (b.dynamics === 'VOL_COMPRESSION') dynIcon = '⚡';
                else if (b.dynamics === 'BULL_EXPANSION') dynIcon = '🚀';
                else if (b.dynamics === 'BEAR_EXPANSION') dynIcon = '💥';

                // Delta Numbers: smart selective rendering to avoid overlap
                const shouldShowDelta = isScroll 
                    ? (Math.abs(delta) >= 20000 || isAlert || (dRank && dRank <= 3))
                    : (isAlert || (dRank && dRank <= 2));

                if (shouldShowDelta) {
                    ctx.save();
                    ctx.font = 'bold 11.5px monospace';
                    ctx.textAlign = 'center';
                    ctx.strokeStyle = '#050811';
                    ctx.lineWidth = 3;
                    ctx.lineJoin = 'round';

                    const rankTxt = (dRank === 1) ? '👑 ' : (dRank && dRank <= 3 ? `#${dRank} ` : '');
                    if (isBull) {
                        const textY = Math.max(padTop - 2, zeroY - barH - 4);
                        const txt = `${rankTxt}+${formatV5mQty(delta)} ${dynIcon}`;
                        ctx.strokeText(txt, x, textY);
                        ctx.fillStyle = (dRank === 1) ? '#fbbf24' : (isAlert ? '#34d399' : '#10b981');
                        ctx.fillText(txt, x, textY);

                        // Price move subtext
                        if (isScroll) {
                            ctx.font = 'bold 10px monospace';
                            const pTxt = `${pSign}${pDiff.toFixed(1)}p`;
                            ctx.strokeText(pTxt, x, textY - 12);
                            ctx.fillStyle = pDiff >= 0 ? '#34d399' : '#fb7185';
                            ctx.fillText(pTxt, x, textY - 12);
                        }
                    } else {
                        const textY = Math.min(height - padBottom + 2, zeroY + barH + 12);
                        const txt = `${rankTxt}-${formatV5mQty(Math.abs(delta))} ${dynIcon}`;
                        ctx.strokeText(txt, x, textY);
                        ctx.fillStyle = (dRank === 1) ? '#fbbf24' : (isAlert ? '#fb7185' : '#f43f5e');
                        ctx.fillText(txt, x, textY);

                        // Price move subtext
                        if (isScroll) {
                            ctx.font = 'bold 10px monospace';
                            const pTxt = `${pSign}${pDiff.toFixed(1)}p`;
                            ctx.strokeText(pTxt, x, textY + 11);
                            ctx.fillStyle = pDiff >= 0 ? '#34d399' : '#fb7185';
                            ctx.fillText(pTxt, x, textY + 11);
                        }
                    }
                    ctx.restore();
                }
            });

        } else {
            // ── DUAL GREEN (BUY) & RED (SELL) BARS MODE (DEFAULT) ──
            let maxVol = 50000;
            buckets.forEach(b => {
                if (b.buy_qty > maxVol) maxVol = b.buy_qty;
                if (b.sell_qty > maxVol) maxVol = b.sell_qty;
            });
            maxVol = Math.ceil(maxVol / 50000) * 50000;

            // Render Pinned Left Rail in Scroll Mode
            if (isScroll && yAxisCanvas) {
                const railRect = yAxisCanvas.getBoundingClientRect();
                if (railRect.width > 0 && railRect.height > 0) {
                    yAxisCanvas.width = Math.round(railRect.width * dpr);
                    yAxisCanvas.height = Math.round(railRect.height * dpr);
                    const yCtx = yAxisCanvas.getContext('2d');
                    yCtx.resetTransform();
                    yCtx.scale(dpr, dpr);
                    yCtx.clearRect(0, 0, railRect.width, railRect.height);

                    const rW = railRect.width;
                    yCtx.textAlign = 'right';
                    yCtx.textBaseline = 'middle';

                    yCtx.fillStyle = '#38bdf8';
                    yCtx.font = 'bold 10px monospace';
                    yCtx.fillText(formatV5mQty(maxVol), rW - 4, padTop + 4);

                    yCtx.fillStyle = '#64748b';
                    yCtx.font = 'bold 9px monospace';
                    yCtx.fillText(formatV5mQty(Math.round(maxVol * 0.75)), rW - 4, padTop + (plotH * 0.25));
                    yCtx.fillText(formatV5mQty(Math.round(maxVol * 0.5)), rW - 4, padTop + (plotH * 0.5));
                    yCtx.fillText(formatV5mQty(Math.round(maxVol * 0.25)), rW - 4, padTop + (plotH * 0.75));

                    yCtx.fillStyle = '#94a3b8';
                    yCtx.font = 'bold 10px monospace';
                    yCtx.fillText('0', rW - 4, padTop + plotH);

                    // Alert threshold indicator on rail
                    if (thresh < maxVol) {
                        const threshY = padTop + plotH - ((thresh / maxVol) * plotH);
                        yCtx.fillStyle = '#f59e0b';
                        yCtx.font = 'bold 9px monospace';
                        yCtx.fillText(`⚡${formatV5mQty(thresh)}`, rW - 4, threshY);
                    }
                }
            } else if (!isScroll) {
                // Main canvas Y-axis labels in fit mode
                ctx.fillStyle = '#64748b';
                ctx.font = 'bold 10px monospace';
                ctx.textAlign = 'right';
                ctx.textBaseline = 'middle';
                ctx.fillText(formatV5mQty(maxVol), padLeft - 4, padTop + 4);
                ctx.fillText(formatV5mQty(Math.round(maxVol / 2)), padLeft - 4, padTop + (plotH / 2));
                ctx.fillText('0', padLeft - 4, padTop + plotH);
            }

            // Grid lines
            ctx.strokeStyle = 'rgba(51, 65, 85, 0.35)';
            ctx.lineWidth = 1;
            ctx.setLineDash([3, 4]);
            [padTop, padTop + (plotH * 0.25), padTop + (plotH * 0.5), padTop + (plotH * 0.75)].forEach(yPos => {
                ctx.beginPath();
                ctx.moveTo(padLeft, yPos);
                ctx.lineTo(width - padRight, yPos);
                ctx.stroke();
            });
            ctx.setLineDash([]);

            // Baseline at 0
            ctx.strokeStyle = '#334155';
            ctx.lineWidth = 1.2;
            ctx.beginPath();
            ctx.moveTo(padLeft, padTop + plotH);
            ctx.lineTo(width - padRight, padTop + plotH);
            ctx.stroke();

            // Threshold reference guide line
            if (thresh < maxVol) {
                const threshY = padTop + plotH - ((thresh / maxVol) * plotH);
                ctx.strokeStyle = 'rgba(245, 158, 11, 0.45)';
                ctx.lineWidth = 1;
                ctx.setLineDash([4, 4]);
                ctx.beginPath();
                ctx.moveTo(padLeft, threshY);
                ctx.lineTo(width - padRight, threshY);
                ctx.stroke();
                ctx.setLineDash([]);

                ctx.fillStyle = '#f59e0b';
                ctx.font = 'bold 9.5px monospace';
                ctx.textAlign = 'right';
                ctx.fillText(`Alert ${formatV5mQty(thresh)}`, width - padRight - 4, threshY - 3);
            }

            const singleBarW = isScroll ? Math.max(16, Math.min(22, slotW * 0.38)) : Math.max(2.5, slotW * 0.42);
            const gap = isScroll ? 4 : 1;

            buckets.forEach((b, idx) => {
                const centerX = padLeft + (idx * slotW) + (slotW / 2);
                const buyH = (b.buy_qty / maxVol) * plotH;
                const sellH = (b.sell_qty / maxVol) * plotH;

                const isMegaBuy = b.buy_qty >= thresh;
                const isMegaSell = b.sell_qty >= thresh;

                const buyRank = ranks.buy.get(b.time);
                const sellRank = ranks.sell.get(b.time);

                const buyX = centerX - singleBarW - (gap / 2);
                const buyY = padTop + plotH - buyH;
                const sellX = centerX + (gap / 2);
                const sellY = padTop + plotH - sellH;

                const absSat = v5mState.absSatThresh || 35000;
                const isAbsHighlight = v5mState.absHighlight !== false;
                const dyn = b.dynamics || 'NORMAL';
                const absDelta = Math.abs(Number(b.net_delta || 0));
                const isBullAbs = isAbsHighlight && dyn === 'BULL_ABSORPTION' && absDelta >= absSat;
                const isBearAbs = isAbsHighlight && dyn === 'BEAR_ABSORPTION' && absDelta >= absSat;
                const isFailedBullAbs = isAbsHighlight && dyn === 'FAILED_BULL_ABSORPTION';
                const isFailedBearAbs = isAbsHighlight && dyn === 'FAILED_BEAR_ABSORPTION';
                const isVolCoil = isAbsHighlight && dyn === 'VOL_COMPRESSION';
                const satIntensity = Math.min(1.0, Math.max(0.45, absDelta / (absSat * 2.5)));

                // 1. Buy Bar (Green, or Amber/Orange if Bear Absorption, Violet if Vol Compression)
                if (isBearAbs) {
                    ctx.fillStyle = satIntensity >= 0.75 ? '#fbbf24' : '#f59e0b';
                    ctx.shadowColor = '#f59e0b';
                    ctx.shadowBlur = Math.round(6 + satIntensity * 10);
                } else if (isVolCoil) {
                    ctx.fillStyle = '#a855f7';
                    ctx.shadowColor = '#a855f7';
                    ctx.shadowBlur = 8;
                } else {
                    ctx.fillStyle = isMegaBuy ? '#10b981' : '#059669';
                    if (isMegaBuy) {
                        ctx.shadowColor = '#10b981';
                        ctx.shadowBlur = 8;
                    } else {
                        ctx.shadowBlur = 0;
                    }
                }
                ctx.fillRect(buyX, buyY, singleBarW, buyH);
                ctx.shadowBlur = 0;

                // 2. Sell Bar (Red, or Electric Cyan if Bull Absorption, Violet if Vol Compression)
                if (isBullAbs) {
                    ctx.fillStyle = satIntensity >= 0.75 ? '#22d3ee' : '#06b6d4';
                    ctx.shadowColor = '#22d3ee';
                    ctx.shadowBlur = Math.round(6 + satIntensity * 10);
                } else if (isVolCoil) {
                    ctx.fillStyle = '#a855f7';
                    ctx.shadowColor = '#a855f7';
                    ctx.shadowBlur = 8;
                } else {
                    ctx.fillStyle = isMegaSell ? '#f43f5e' : '#e11d48';
                    if (isMegaSell) {
                        ctx.shadowColor = '#f43f5e';
                        ctx.shadowBlur = 8;
                    } else {
                        ctx.shadowBlur = 0;
                    }
                }
                ctx.fillRect(sellX, sellY, singleBarW, sellH);
                ctx.shadowBlur = 0;

                // Small dot(s) on bar pair if Vol Coiling / Absorption occurred earlier or multiple times
                const barDotY = Math.max(padTop + 5, Math.min(buyY, sellY) + 6);
                drawV5mHistoryDots(ctx, b, centerX, barDotY, isScroll);

                // Price Move & Effort vs Result (Absorption / Expansion)
                const pDiff = (b.price_change !== undefined && b.price_change !== null) ? Number(b.price_change) : 0;
                const pSign = pDiff > 0 ? '+' : '';
                let dynIcon = '';
                if (b.dynamics === 'BULL_ABSORPTION') dynIcon = '🛡️';
                else if (b.dynamics === 'BEAR_ABSORPTION') dynIcon = '🧱';
                else if (b.dynamics === 'FAILED_BULL_ABSORPTION' || b.dynamics === 'FAILED_BEAR_ABSORPTION') dynIcon = '🔥';
                else if (b.dynamics === 'VOL_COMPRESSION') dynIcon = '⚡';
                else if (b.dynamics === 'BULL_EXPANSION') dynIcon = '🚀';
                else if (b.dynamics === 'BEAR_EXPANSION') dynIcon = '💥';

                // Volume Labels on Top of Bars:
                if (isScroll) {
                    // In Scroll Mode: 68px slot width allows bold, large, high-contrast labels
                    ctx.save();
                    ctx.font = 'bold 11.5px monospace';
                    ctx.textAlign = 'center';
                    ctx.strokeStyle = '#050811';
                    ctx.lineWidth = 3;
                    ctx.lineJoin = 'round';

                    const showBuyLabel = (b.buy_qty >= 30000 || isMegaBuy || (buyRank && buyRank <= 5));
                    const showSellLabel = (b.sell_qty >= 30000 || isMegaSell || (sellRank && sellRank <= 5));

                    let bTopY = (buyY < padTop + 20) ? (buyY + 14) : (buyY - 3);
                    let sTopY = (sellY < padTop + 20) ? (sellY + 14) : (sellY - 3);

                    // Stagger labels if both are shown and heights are close to prevent overlap
                    if (showBuyLabel && showSellLabel && Math.abs(bTopY - sTopY) < 14) {
                        if (b.buy_qty >= b.sell_qty) {
                            sTopY += 13;
                        } else {
                            bTopY += 13;
                        }
                    }

                    // Buy bar label
                    if (showBuyLabel) {
                        const bPrefix = (buyRank === 1) ? '👑 ' : (buyRank && buyRank <= 3 ? `#${buyRank} ` : '');
                        const bTxt = `${bPrefix}${formatV5mQty(b.buy_qty)}`;
                        ctx.textBaseline = 'bottom';
                        ctx.strokeText(bTxt, buyX + singleBarW / 2, bTopY);
                        ctx.fillStyle = (buyRank === 1) ? '#fbbf24' : ((buyY < padTop + 20) ? '#ffffff' : (isMegaBuy ? '#34d399' : '#10b981'));
                        ctx.fillText(bTxt, buyX + singleBarW / 2, bTopY);
                    }

                    // Sell bar label
                    if (showSellLabel) {
                        const sPrefix = (sellRank === 1) ? '👑 ' : (sellRank && sellRank <= 3 ? `#${sellRank} ` : '');
                        const sTxt = `${sPrefix}${formatV5mQty(b.sell_qty)}`;
                        ctx.textBaseline = 'bottom';
                        ctx.strokeText(sTxt, sellX + singleBarW / 2, sTopY);
                        ctx.fillStyle = (sellRank === 1) ? '#fbbf24' : ((sellY < padTop + 20) ? '#ffffff' : (isMegaSell ? '#fb7185' : '#f43f5e'));
                        ctx.fillText(sTxt, sellX + singleBarW / 2, sTopY);
                    }

                    // Price Movement Header above candle pair:
                    const minBarY = Math.min(buyY, sellY);
                    const pTxt = `${dynIcon ? dynIcon + ' ' : ''}${pSign}${pDiff.toFixed(1)}p`;
                    const pY = (minBarY < padTop + 30) ? (padTop - 2) : (minBarY - 16);
                    ctx.font = 'bold 10.5px monospace';
                    ctx.textBaseline = 'bottom';
                    ctx.strokeText(pTxt, centerX, pY);
                    ctx.fillStyle = (b.dynamics && b.dynamics.includes('ABSORPTION')) 
                        ? '#38bdf8' 
                        : (pDiff > 0 ? '#34d399' : (pDiff < 0 ? '#fb7185' : '#94a3b8'));
                    ctx.fillText(pTxt, centerX, pY);

                    ctx.restore();
                } else {
                    // In Fit Mode: ONLY show label on Landmark / Mega bars (> thresh or top 2 in session) to prevent messy collisions!
                    const isLandmark = isMegaBuy || isMegaSell || (buyRank && buyRank <= 2) || (sellRank && sellRank <= 2);
                    if (isLandmark) {
                        ctx.save();
                        const isBuyDom = b.buy_qty >= b.sell_qty;
                        const topY = Math.min(buyY, sellY);
                        const topQty = Math.max(b.buy_qty, b.sell_qty);
                        const rankVal = isBuyDom ? buyRank : sellRank;
                        const rankPrefix = (rankVal === 1) ? '👑 ' : (rankVal && rankVal <= 2 ? `#${rankVal} ` : '');
                        
                        ctx.font = 'bold 11.5px monospace';
                        ctx.textAlign = 'center';
                        ctx.textBaseline = 'bottom';
                        ctx.strokeStyle = '#050811';
                        ctx.lineWidth = 3;
                        ctx.lineJoin = 'round';
                        const txt = `${rankPrefix}${formatV5mQty(topQty)} (${pSign}${pDiff.toFixed(1)}p ${dynIcon})`;
                        const labelY = Math.max(padTop - 2, topY - 3);
                        ctx.strokeText(txt, centerX, labelY);
                        ctx.fillStyle = (rankVal === 1) ? '#fbbf24' : (isBuyDom ? '#34d399' : '#fb7185');
                        ctx.fillText(txt, centerX, labelY);
                        ctx.restore();
                    }
                }
            });
        }

        // ── DRAW IMPORTANT EVENT BADGES NEAR TIMESTAMP (NO OVERLAP WITH BAR LABELS) ──
        let lastEventBadgeX = -999;
        const absSatBottom = v5mState.absSatThresh || 35000;
        const isAbsHighlightBottom = v5mState.absHighlight !== false;
        if (isAbsHighlightBottom) {
            buckets.forEach((b, idx) => {
                const dyn = b.dynamics || 'NORMAL';
                const absDelta = Math.abs(Number(b.net_delta || 0));
                const isBullAbs = dyn === 'BULL_ABSORPTION' && absDelta >= absSatBottom;
                const isBearAbs = dyn === 'BEAR_ABSORPTION' && absDelta >= absSatBottom;
                const isFailedBullAbs = dyn === 'FAILED_BULL_ABSORPTION';
                const isFailedBearAbs = dyn === 'FAILED_BEAR_ABSORPTION';
                const isVolCoil = dyn === 'VOL_COMPRESSION';

                if (!(isBullAbs || isBearAbs || isFailedBullAbs || isFailedBearAbs || isVolCoil)) return;

                const cx = padLeft + (idx * slotW) + (slotW / 2);
                if (cx - lastEventBadgeX < 52) return;
                lastEventBadgeX = cx;

                const coilDir = (b.buy_qty > b.sell_qty && Number(b.buy_ratio || 1) >= 1.5) ? ' ↑' : ((b.sell_qty > b.buy_qty && Number(b.sell_ratio || 1) >= 1.5) ? ' ↓' : '');
                const badgeTxt = isFailedBullAbs ? '🔥FAIL B' : (isFailedBearAbs ? '🔥FAIL S' : (isBullAbs ? '🛡️BULL' : (isBearAbs ? '🧱BEAR' : `⚡COIL${coilDir}`)));
                const badgeFg = isFailedBullAbs ? '#fb7185' : (isFailedBearAbs ? '#34d399' : (isBullAbs ? '#22d3ee' : (isBearAbs ? '#fbbf24' : '#c084fc')));
                const badgeBg = isFailedBullAbs ? 'rgba(136,19,55,0.55)' : (isFailedBearAbs ? 'rgba(6,78,59,0.55)' : (isBullAbs ? 'rgba(8,51,68,0.6)' : (isBearAbs ? 'rgba(120,53,15,0.6)' : 'rgba(88,28,135,0.6)')));

                ctx.save();
                ctx.font = 'bold 9px monospace';
                const tw = ctx.measureText(badgeTxt).width;
                const pw = tw + 8;
                const ph = 13;
                const py = padTop + plotH + 2;
                ctx.fillStyle = badgeBg;
                ctx.fillRect(cx - pw / 2, py, pw, ph);
                ctx.strokeStyle = badgeFg;
                ctx.lineWidth = 0.8;
                ctx.strokeRect(cx - pw / 2, py, pw, ph);
                ctx.fillStyle = badgeFg;
                ctx.textAlign = 'center';
                ctx.textBaseline = 'middle';
                ctx.fillText(badgeTxt, cx, py + ph / 2 + 0.5);
                ctx.restore();
            });
        }

        // ── DRAW TIME LABELS & BASELINE TICKS AT BOTTOM OF CHART ──
        const timeY = padTop + plotH + 18;
        timeLabelsToDraw.forEach(item => {
            ctx.save();
            ctx.setLineDash([]);
            ctx.strokeStyle = item.isLive ? '#38bdf8' : (item.isMajor ? '#60a5fa' : '#475569');
            ctx.lineWidth = 1.2;
            ctx.beginPath();
            ctx.moveTo(item.x, padTop + plotH);
            ctx.lineTo(item.x, padTop + plotH + 3);
            ctx.stroke();

            ctx.textAlign = 'center';
            ctx.textBaseline = 'top';
            if (item.isLive) {
                ctx.font = 'bold 10.5px monospace';
                const textWidth = ctx.measureText(item.time).width;
                ctx.fillStyle = 'rgba(14, 165, 233, 0.22)';
                ctx.fillRect(item.x - textWidth / 2 - 4, timeY - 1, textWidth + 8, 14);
                ctx.strokeStyle = 'rgba(56, 189, 248, 0.5)';
                ctx.lineWidth = 1;
                ctx.strokeRect(item.x - textWidth / 2 - 4, timeY - 1, textWidth + 8, 14);
                ctx.fillStyle = '#38bdf8';
                ctx.fillText(item.time, item.x, timeY);
            } else if (item.isMajor) {
                ctx.fillStyle = '#cbd5e1';
                ctx.font = 'bold 10px monospace';
                ctx.fillText(item.time, item.x, timeY);
            } else {
                ctx.fillStyle = '#94a3b8';
                ctx.font = 'bold 9.5px monospace';
                ctx.fillText(item.time, item.x, timeY);
            }
            ctx.restore();
        });

        // ── DRAW BIG-TRADE BUBBLES, ABSORPTION WALLS & EXHAUSTION OVERLAY (TOGGLEABLE) ──
        if (window.v5mAbsExhEnabled !== false) {
            drawV5mAbsExhOverlay(ctx, buckets, slotW, padLeft, padTop, plotH);
        }

        // ── DRAW CONTINUOUS CVD LINE OVERLAY (TOGGLEABLE) ──
        if (window.v5mCvdLineEnabled !== false) {
            drawV5mCvdLineOverlay(ctx, buckets, slotW, padLeft, padTop, plotH);
        }

        // Auto-scroll to latest live candle on initial render
        if (isScroll && scrollWrapper && !v5mState.userHasScrolled) {
            setTimeout(() => {
                scrollWrapper.scrollLeft = scrollWrapper.scrollWidth - scrollWrapper.clientWidth;
            }, 30);
        }
    }

    // ── ABSORPTION WALL, EXHAUSTION & BIG-TRADE BUBBLE OVERLAY ──
    const V5M_ABSEXH_KEY = 'v5m_abs_exh_enabled_v1';
    window.v5mAbsExhEnabled = localStorage.getItem(V5M_ABSEXH_KEY) !== '0';

    function syncV5mAbsExhBtn() {
        const btn = document.getElementById('btn-v5m-absexh-toggle');
        if (!btn) return;
        const on = window.v5mAbsExhEnabled !== false;
        btn.textContent = on ? '🧱 Abs/Exh: ON' : '🧱 Abs/Exh: OFF';
        btn.className = on
            ? 'px-2 py-0.5 rounded-lg bg-amber-500/20 border border-amber-500/40 text-amber-300 hover:bg-amber-500/30 text-[9px] font-black transition cursor-pointer'
            : 'px-2 py-0.5 rounded-lg bg-slate-950 border border-slate-800 text-slate-500 hover:text-slate-300 text-[9px] font-bold transition cursor-pointer';
    }

    window.toggleV5mAbsExh = function() {
        window.v5mAbsExhEnabled = !(window.v5mAbsExhEnabled !== false);
        localStorage.setItem(V5M_ABSEXH_KEY, window.v5mAbsExhEnabled ? '1' : '0');
        syncV5mAbsExhBtn();
        render5mVolumeChart();
    };
    syncV5mAbsExhBtn();

    // ── CONTINUOUS CVD LINE OVERLAY (SESSION SCOREBOARD) ──
    const V5M_CVDLINE_KEY = 'v5m_cvd_line_enabled_v1';
    window.v5mCvdLineEnabled = localStorage.getItem(V5M_CVDLINE_KEY) !== '0';

    function syncV5mCvdLineBtn() {
        const btn = document.getElementById('btn-v5m-cvdline-toggle');
        if (!btn) return;
        const on = window.v5mCvdLineEnabled !== false;
        btn.textContent = on ? '📈 CVD Line: ON' : '📈 CVD Line: OFF';
        btn.className = on
            ? 'px-2 py-0.5 rounded-lg bg-sky-500/20 border border-sky-500/40 text-sky-300 hover:bg-sky-500/30 text-[9px] font-black transition cursor-pointer'
            : 'px-2 py-0.5 rounded-lg bg-slate-950 border border-slate-800 text-slate-500 hover:text-slate-300 text-[9px] font-bold transition cursor-pointer';
    }

    window.toggleV5mCvdLine = function() {
        window.v5mCvdLineEnabled = !(window.v5mCvdLineEnabled !== false);
        localStorage.setItem(V5M_CVDLINE_KEY, window.v5mCvdLineEnabled ? '1' : '0');
        syncV5mCvdLineBtn();
        render5mVolumeChart();
    };
    syncV5mCvdLineBtn();

    function drawV5mCvdLineOverlay(ctx, buckets, slotW, padLeft, padTop, plotH) {
        if (!buckets || buckets.length < 2) return;
        let cum = 0;
        const pts = buckets.map((b, idx) => {
            cum += ((b.buy_qty || 0) - (b.sell_qty || 0));
            return { x: padLeft + (idx * slotW) + (slotW / 2), val: cum };
        });

        let minV = Math.min(0, ...pts.map(p => p.val));
        let maxV = Math.max(0, ...pts.map(p => p.val));
        const span = Math.max(1000, maxV - minV);
        const topY = padTop + 18;
        const botY = padTop + plotH - 10;
        const hSpan = Math.max(20, botY - topY);

        const toY = (v) => botY - (((v - minV) / span) * hSpan);
        const last = pts[pts.length - 1];
        const prev = pts[Math.max(0, pts.length - 3)];
        const isRising = last.val >= prev.val;
        const lineColor = isRising ? '#38bdf8' : '#fb7185';

        ctx.save();
        ctx.strokeStyle = lineColor;
        ctx.lineWidth = 2.2;
        ctx.shadowColor = lineColor;
        ctx.shadowBlur = 6;
        ctx.beginPath();
        pts.forEach((p, i) => {
            const y = toY(p.val);
            if (i === 0) ctx.moveTo(p.x, y);
            else ctx.lineTo(p.x, y);
        });
        ctx.stroke();
        ctx.shadowBlur = 0;

        // End dot & label
        const endY = toY(last.val);
        ctx.fillStyle = lineColor;
        ctx.beginPath();
        ctx.arc(last.x, endY, 3.5, 0, Math.PI * 2);
        ctx.fill();

        const lbl = `CVD ${last.val >= 0 ? '+' : ''}${formatV5mQty(last.val)}`;
        ctx.font = 'bold 9px monospace';
        ctx.textAlign = 'right';
        ctx.fillStyle = lineColor;
        ctx.fillText(lbl, last.x - 6, Math.max(padTop + 12, endY - 6));
        ctx.restore();
    }

    function drawV5mAbsExhOverlay(ctx, buckets, slotW, padLeft, padTop, plotH) {
        if (!buckets || !buckets.length) return;
        const avgVol = Math.max(1000, buckets.reduce((s, b) => s + (b.buy_qty || 0) + (b.sell_qty || 0), 0) / buckets.length);

        buckets.forEach((b, idx) => {
            const cx = padLeft + (idx * slotW) + (slotW / 2);
            const buy = b.buy_qty || 0;
            const sell = b.sell_qty || 0;
            const tot = buy + sell;
            const open = parseFloat(b.open || 0);
            const high = parseFloat(b.high || 0);
            const low = parseFloat(b.low || 0);
            const close = parseFloat(b.close || 0);

            // 1. Proportional Big-Trade Bubble at top of slot
            if (tot >= avgVol * 1.25) {
                const ratio = Math.min(3.0, tot / avgVol);
                const r = Math.max(4, Math.min(11, 3 + ratio * 2.6));
                const isBuyDom = buy >= sell;
                const by = padTop + 13;
                ctx.save();
                ctx.beginPath();
                ctx.arc(cx, by, r, 0, Math.PI * 2);
                ctx.fillStyle = isBuyDom ? 'rgba(16, 185, 129, 0.28)' : 'rgba(244, 63, 94, 0.28)';
                ctx.fill();
                ctx.lineWidth = 1.3;
                ctx.strokeStyle = isBuyDom ? '#34d399' : '#fb7185';
                ctx.stroke();
                ctx.restore();
            }

            // 2. Absorption Wall + Trap Break (Heavy buy stalled at high, or heavy sell absorbed at low)
            const upperWick = high - Math.max(open, close);
            const lowerWick = Math.min(open, close) - low;
            const isTopAbsorb = (buy >= avgVol * 0.85 && (close <= open || upperWick >= 5));
            const isBotAbsorb = (sell >= avgVol * 0.85 && (close >= open || lowerWick >= 5));

            if (isTopAbsorb || isBotAbsorb) {
                const wallY = isTopAbsorb ? (padTop + 27) : (padTop + plotH - 18);
                const wallColor = isTopAbsorb ? '#fbbf24' : '#22d3ee';
                const nextBar = buckets[idx + 1];
                const slipped = nextBar && (isTopAbsorb ? parseFloat(nextBar.close || 0) < open : parseFloat(nextBar.close || 0) > open);

                ctx.save();
                ctx.strokeStyle = wallColor;
                ctx.lineWidth = 2;
                ctx.beginPath();
                ctx.moveTo(cx - slotW * 0.35, wallY);
                ctx.lineTo(cx + slotW * (slipped ? 1.35 : 0.7), wallY);
                ctx.stroke();

                ctx.fillStyle = wallColor;
                ctx.font = 'bold 8.5px monospace';
                ctx.textAlign = 'center';
                ctx.fillText(slipped ? (isTopAbsorb ? '▼ TRAP' : '▲ TRAP') : '🧱 WALL', cx + (slipped ? slotW * 0.5 : 0), wallY - 5);
                ctx.restore();
            }

            // 3. Exhaustion (Equal/higher high with shrinking buy volume, or equal/lower low with shrinking sell volume)
            if (idx >= 1) {
                const prev = buckets[idx - 1];
                const pHigh = parseFloat(prev.high || 0);
                const pLow = parseFloat(prev.low || 0);
                const bullExhaust = (high >= pHigh - 3 && close > open && (prev.buy_qty || 0) > avgVol * 0.6 && buy < (prev.buy_qty || 0) * 0.65);
                const bearExhaust = (low <= pLow + 3 && close < open && (prev.sell_qty || 0) > avgVol * 0.6 && sell < (prev.sell_qty || 0) * 0.65);

                if (bullExhaust || bearExhaust) {
                    const exY = bullExhaust ? (padTop + 40) : (padTop + plotH - 30);
                    ctx.save();
                    ctx.strokeStyle = '#fb923c';
                    ctx.lineWidth = 1.2;
                    ctx.setLineDash([3, 3]);
                    ctx.beginPath();
                    ctx.moveTo(cx - slotW, exY);
                    ctx.lineTo(cx + slotW * 0.3, exY);
                    ctx.stroke();
                    ctx.setLineDash([]);
                    ctx.fillStyle = '#fdba74';
                    ctx.font = 'bold 8px monospace';
                    ctx.textAlign = 'center';
                    ctx.fillText('⛽ EXHAUST', cx - slotW * 0.35, exY - 4);
                    ctx.restore();
                }
            }
        });
    }

    function setup5mChartInteractions() {
        const canvas = document.getElementById('chart-5m-volume-flow');
        const tooltip = document.getElementById('v5m-chart-tooltip');
        if (!canvas || !tooltip) return;

        canvas.addEventListener('mousemove', (e) => {
            if (!v5mState.data || !v5mState.data.buckets || v5mState.data.buckets.length === 0) return;
            const buckets = v5mState.data.buckets;
            const rect = canvas.getBoundingClientRect();
            const mouseX = e.clientX - rect.left;

            const isScroll = (v5mState.barMode !== 'fit');
            const padLeft = isScroll ? 10 : 42;
            const padRight = 14;
            const plotW = rect.width - padLeft - padRight;
            const slotW = plotW / Math.max(buckets.length, 12);

            const relX = mouseX - padLeft;
            const idx = Math.floor(relX / slotW);

            if (idx >= 0 && idx < buckets.length) {
                const b = buckets[idx];
                tooltip.classList.remove('hidden');
                tooltip.style.left = `${Math.min(rect.width - 220, Math.max(10, mouseX + 12))}px`;
                tooltip.style.top = `${Math.min(rect.height - 110, Math.max(10, e.clientY - rect.top - 20))}px`;

                const netSign = b.net_delta >= 0 ? '+' : '';
                const netColor = b.net_delta >= 0 ? 'text-emerald-400' : 'text-rose-400';

                const pDiff = (b.price_change !== undefined && b.price_change !== null) ? Number(b.price_change) : 0;
                const pSign = pDiff > 0 ? '+' : '';
                const pColor = pDiff > 0 ? 'text-emerald-400' : (pDiff < 0 ? 'text-rose-400' : 'text-slate-400');
                const oPrice = (b.open_price !== undefined && b.open_price > 0) ? `₹${Number(b.open_price).toFixed(2)}` : '--';
                const cPrice = (b.close_price !== undefined && b.close_price > 0) ? `₹${Number(b.close_price).toFixed(2)}` : '--';
                const hPrice = (b.high_price !== undefined && b.high_price > 0) ? `₹${Number(b.high_price).toFixed(2)}` : '--';
                const lPrice = (b.low_price !== undefined && b.low_price > 0) ? `₹${Number(b.low_price).toFixed(2)}` : '--';

                tooltip.innerHTML = `
                    <div class="flex items-center justify-between gap-2 border-b border-slate-800 pb-1 font-bold">
                        <span class="text-white text-xs">${b.time}</span>
                        <span class="text-[9.5px] text-amber-300 font-mono">${b.dominance_ratio}x ${b.dominant_side}</span>
                    </div>
                    <div class="flex items-center justify-between text-emerald-400 text-xs">
                        <span>Buy Qty:</span> <strong class="font-mono">${formatV5mQty(b.buy_qty)}</strong>
                    </div>
                    <div class="flex items-center justify-between text-rose-400 text-xs">
                        <span>Sell Qty:</span> <strong class="font-mono">${formatV5mQty(b.sell_qty)}</strong>
                    </div>
                    <div class="flex items-center justify-between ${netColor} text-xs pt-0.5 border-t border-slate-800/80">
                        <span>Net Delta:</span> <strong class="font-mono">${netSign}${formatV5mQty(b.net_delta)}</strong>
                    </div>
                    <div class="flex items-center justify-between text-xs pt-1 border-t border-slate-800">
                        <span class="text-slate-400">Price Move:</span>
                        <strong class="${pColor} font-mono">${pSign}${pDiff.toFixed(2)} pts</strong>
                    </div>
                    <div class="text-[9.5px] text-slate-400 font-mono tracking-tight pt-0.5">
                        O: ${oPrice} · C: ${cPrice}<br>
                        H: ${hPrice} · L: ${lPrice} (R: ${b.price_range || 0}p)
                    </div>
                    ${b.dynamics_tag ? `
                        <div class="mt-1 pt-1 border-t border-slate-800">
                            <span class="px-1.5 py-0.5 rounded text-[9px] font-black border ${b.dynamics_color} block text-center">
                                ${b.dynamics_tag}
                            </span>
                        </div>
                    ` : ''}
                    ${(() => {
                        const histItems = getV5mHistoryEntries(b.time, b.dynamics);
                        if (!histItems.length) return '';
                        return `
                            <div class="mt-1 pt-1 border-t border-slate-800 space-y-0.5">
                                <span class="text-[8.5px] uppercase tracking-wider text-slate-400 font-bold block">Intra-Bar History</span>
                                ${histItems.map(h => `
                                    <div class="flex items-center justify-between gap-2 text-[9px] font-mono">
                                        <span class="flex items-center gap-1 font-bold" style="color:${h.meta.dotColor}">
                                            <span class="w-1.5 h-1.5 rounded-full inline-block" style="background:${h.meta.dotColor}"></span>
                                            ${h.meta.icon} ${h.meta.short} (×${h.count})
                                        </span>
                                        <span class="text-slate-400">${h.lastSeen} · ${formatV5mQty(h.peakVol)} · R:${Number(h.priceRange || 0).toFixed(1)}p</span>
                                    </div>
                                `).join('')}
                            </div>
                        `;
                    })()}
                `;
            } else {
                tooltip.classList.add('hidden');
            }
        });

        canvas.addEventListener('mouseleave', () => {
            tooltip.classList.add('hidden');
        });
    }

    function init5mVolumeFlow() {
        const threshSel = document.getElementById('sel-v5m-alert-thresh');
        if (threshSel) threshSel.value = String(v5mState.alertThresh);

        const heightSel = document.getElementById('v5m-height-select');
        if (heightSel) heightSel.value = String(v5mState.height);

        const filterSel = document.getElementById('sel-v5m-table-filter');
        if (filterSel) filterSel.value = String(v5mState.tableFilter);

        updateV5mSoundUI();
        updateV5mAbsUI();
        updateV5mHideChopUI();
        setV5mChartHeight(v5mState.height);
        setV5mBarMode(v5mState.barMode);
        set5mViewMode(v5mState.viewMode);
        setup5mChartInteractions();

        fetch5mVolumeFlow(true);

        if (v5mState.refreshInterval) clearInterval(v5mState.refreshInterval);
        v5mState.refreshInterval = setInterval(() => {
            fetch5mVolumeFlow(false);
        }, 8000);

        window.addEventListener('resize', () => {
            if (typeof render5mVolumeChart === 'function') {
                render5mVolumeChart();
            }
        });
    }
    window.init5mVolumeFlow = init5mVolumeFlow;

    // ── 16. EVENT LISTENERS & SETUP ──
    document.addEventListener('DOMContentLoaded', async () => {
        loadAlertSettings();
        refreshSignalLogs();
        if (typeof window.loadPersistedAlerts === 'function') {
            window.loadPersistedAlerts();
        }
        if (typeof initRecCollapsibleState === 'function') {
            initRecCollapsibleState();
        }
        if (typeof initTopTradedVolume === 'function') {
            initTopTradedVolume();
        }
        if (typeof initTodayClusters === 'function') {
            initTodayClusters();
        }
        if (typeof initPdAnchors === 'function') {
            initPdAnchors();
        }
        if (typeof syncFlowCalibrationUI === 'function') {
            syncFlowCalibrationUI();
        }
        if (typeof initOrderBookDiagnostics === 'function') {
            initOrderBookDiagnostics();
        }
        if (typeof bootstrapFlowIntelligenceFromDb === 'function') {
            bootstrapFlowIntelligenceFromDb();
        }
        if (typeof initSecondaryIntelDrawer === 'function') {
            initSecondaryIntelDrawer();
        }
        if (typeof init5mVolumeFlow === 'function') {
            init5mVolumeFlow();
        }
        if (typeof updateSessionCumulativeRadar === 'function') {
            updateSessionCumulativeRadar();
        }
        if (typeof initOrderFlowLayout === 'function') {
            initOrderFlowLayout();
        }

        const btnLive = document.getElementById('btn-mode-live');
        const btnSim = document.getElementById('btn-mode-sim');
        if (btnLive) btnLive.addEventListener('click', () => window.switchMode('live'));
        if (btnSim) btnSim.addEventListener('click', () => window.switchMode('sim'));

        const soundBtn = document.getElementById('btn-sound-toggle');
        const soundIcon = document.getElementById('sound-icon');
        if (soundBtn) {
            const masterSound = localStorage.getItem('order_flow_sound_enabled');
            if (masterSound !== null) {
                state.soundEnabled = (masterSound !== 'false');
            }
            if (soundIcon) soundIcon.textContent = state.soundEnabled ? '🔔' : '🔕';

            soundBtn.addEventListener('click', () => {
                state.soundEnabled = !state.soundEnabled;
                try {
                    localStorage.setItem('order_flow_sound_enabled', String(state.soundEnabled));
                } catch(e) {}
                if (soundIcon) soundIcon.textContent = state.soundEnabled ? '🔔' : '🔕';
            });
        }

        const contractSel = document.getElementById('sel-target-contract');
        const domContractLabel = document.getElementById('dom-contract-name');

        function onTargetContractChanged() {
            if (!contractSel) return;
            const opt = contractSel.options[contractSel.selectedIndex];
            if (opt) {
                state.activeInstrumentKey = opt.value;
                state.activeInstrumentType = opt.dataset.type || 'FUT';
                state.activeStrike = parseInt(opt.dataset.strike || 0);

                // Reset Volume Profile & VPOC for newly selected instrument
                state.volumeProfile = {};
                state.lastVtt = 0;
                state.depthData.vpoc = { price: 0, volume: 0, isSupport: true, ordersEstimate: 0 };

                if (domContractLabel) domContractLabel.textContent = opt.textContent.trim();
                subscribeActiveTarget();
            }
        }

        if (contractSel) {
            contractSel.addEventListener('change', onTargetContractChanged);
            onTargetContractChanged();
        }

        const selExpiry = document.getElementById('sel-expiry');
        if (selExpiry) {
            selExpiry.addEventListener('change', () => {
                window.location.href = `?expiry=${selExpiry.value}`;
            });
        }

        await initProtobuf();
        connectWebSocket();

        // Auto-sync Unified Monitor strategy signals every 15s
        window.refreshStrategySignals();
        setInterval(window.refreshStrategySignals, 15000);

        // Auto-sync logged alerts & session trades from database every 20s
        setInterval(() => {
            if (typeof window.loadPersistedAlerts === 'function') {
                window.loadPersistedAlerts();
            }
        }, 20000);
    });

    window.refreshStrategySignals = async function() {
        try {
            const resp = await fetch(`{{ route('api.order-flow.strategy-signals') }}?symbol=NIFTY&expiry=${state.expiry}`);
            const res = await resp.json();
            if (res.success && res.data) {
                state.strategySignals = res.data;
                const inspector = document.getElementById('raw-json-inspector');
                if (inspector) inspector.textContent = JSON.stringify(res.data, null, 2);
                evaluateConfluenceRadar();
                if (res.market_regime && typeof window.renderOrderFlowRegimePills === 'function') {
                    window.renderOrderFlowRegimePills(res.market_regime);
                }
            }
        } catch (e) {
            console.error('Failed refreshing signals:', e);
        }
    };

    window.renderOrderFlowRegimePills = function(mr) {
        if (!mr) return;
        const regEl = document.getElementById('of-regime-pill');
        if (regEl && mr.regime) {
            const toneMap = {
                purple: 'bg-purple-500/20 text-purple-200 border-purple-500/50',
                emerald: 'bg-emerald-500/20 text-emerald-200 border-emerald-500/50',
                rose: 'bg-rose-500/20 text-rose-200 border-rose-500/50',
                amber: 'bg-amber-500/20 text-amber-200 border-amber-500/50',
                slate: 'bg-slate-800 text-slate-300 border-slate-700',
            };
            regEl.textContent = mr.regime.label || 'WAIT';
            regEl.title = mr.regime.hint || '3-Way Strategy Regime';
            regEl.className = 'px-2 py-0.5 rounded-full text-[9.5px] font-black border ' + (toneMap[mr.regime.tone] || toneMap.slate);
        }
        const gexEl = document.getElementById('of-gex-straddle-pill');
        if (gexEl && mr.gex && mr.straddle) {
            const gexSign = mr.gex.sign === 'NEGATIVE' ? '-VE GEX' : (mr.gex.sign === 'POSITIVE' ? '+VE GEX' : 'FLAT GEX');
            const atmTxt = mr.straddle.atm ? `${mr.straddle.atm} ` : '';
            const strState = mr.straddle.state === 'EXPANDING' ? '>VWAP' : (mr.straddle.state === 'DECAYING' ? '<VWAP' : 'FLAT');
            const vixTxt = mr.vix && mr.vix.value !== null ? ` · VIX ${mr.vix.value}` : '';
            gexEl.textContent = `${gexSign} · ${atmTxt}Strad ${strState}${vixTxt}`;
            gexEl.title = `${atmTxt}ATM Straddle: ${mr.straddle.price ?? '--'} vs VWAP: ${mr.straddle.vwap ?? '--'}`;
        }
        const top3El = document.getElementById('of-top3-pill');
        if (top3El && mr.top3) {
            const c = mr.top3.consensus;
            top3El.textContent = `Top-3: ${mr.top3.label || '--'}`;
            top3El.className = 'px-2 py-0.5 rounded-full text-[9px] font-bold border ' + (
                c === 'BULL' ? 'bg-emerald-500/15 text-emerald-300 border-emerald-500/40' :
                c === 'BEAR' ? 'bg-rose-500/15 text-rose-300 border-rose-500/40' :
                'bg-amber-500/15 text-amber-300 border-amber-500/40'
            );
        }
    };

    // ── 17. CUMULATIVE EOD REPORT MODAL CONTROLLERS ──
    let _modalReportCache = null;

    window.openCumulativeReportModal = function(targetDate) {
        const modal = document.getElementById('modal-cumulative-report');
        if (!modal) return;
        modal.classList.remove('hidden');

        const dateInput = document.getElementById('modal-report-date-input');
        const selectedDate = targetDate || (dateInput ? dateInput.value : '{{ $workingDate }}');
        if (dateInput) dateInput.value = selectedDate;

        const fullBtn = document.getElementById('btn-modal-report-fullscreen');
        if (fullBtn) fullBtn.href = `{{ route('order-flow-depth.report') }}?date=${selectedDate}`;

        fetchModalCumulativeReport(selectedDate);
    };

    window.closeCumulativeReportModal = function() {
        const modal = document.getElementById('modal-cumulative-report');
        if (modal) modal.classList.add('hidden');
    };

    window.fetchModalCumulativeReport = async function(date) {
        const container = document.getElementById('modal-report-content');
        if (!container) return;

        container.innerHTML = `
            <div class="flex flex-col items-center justify-center py-12 text-slate-400 space-y-2">
                <span class="text-3xl animate-spin">⚡</span>
                <p class="text-xs font-mono font-bold text-amber-300">Computing EOD institutional synthesis for ${date}...</p>
                <p class="text-[10px] text-slate-500">Synthesizing Depth Alerts, Journal Setups, Value Area &amp; S/R Pivots</p>
            </div>
        `;

        const fullBtn = document.getElementById('btn-modal-report-fullscreen');
        if (fullBtn) fullBtn.href = `{{ route('order-flow-depth.report') }}?date=${date}`;

        try {
            const resp = await fetch(`{{ route('api.order-flow.cumulative-report') }}?date=${date}&mode=${state.feedMode}&symbol=NIFTY`);
            if (!resp.ok) throw new Error('HTTP ' + resp.status);
            const res = await resp.json();
            if (res.success && res.report) {
                _modalReportCache = res.report;
                renderModalReportUI(res.report);
            } else {
                container.innerHTML = `<div class="p-6 text-center text-rose-400 text-xs font-bold">Failed to generate report for ${date}.</div>`;
            }
        } catch(e) {
            container.innerHTML = `<div class="p-6 text-center text-rose-400 text-xs font-bold">Error loading cumulative report: ${e.message}</div>`;
        }
    };

    function renderModalReportUI(r) {
        const container = document.getElementById('modal-report-content');
        if (!container) return;

        const dom = r.dominance_matrix;
        const j = r.journal_summary;
        const a = r.alerts_summary;
        const rng = r.range_summary;
        const tb = r.tomorrow_playbook;

        const bullPct = dom.bull_score_pct;
        const bearPct = dom.bear_score_pct;

        let levelsHtml = '';
        tb.levels.forEach(lvl => {
            const isRes = (lvl.type === 'RESISTANCE');
            const isSup = (lvl.type === 'SUPPORT');
            const bgClass = isRes ? 'bg-rose-950/20 border-rose-500/30 text-rose-200' : (isSup ? 'bg-emerald-950/20 border-emerald-500/30 text-emerald-200' : 'bg-amber-950/30 border-amber-500/50 text-amber-200');
            const badgeClass = isRes ? 'bg-rose-500 text-white' : (isSup ? 'bg-emerald-500 text-white' : 'bg-amber-400 text-slate-950');

            levelsHtml += `
                <div class="p-2 rounded-lg border flex items-center justify-between text-xs ${bgClass}">
                    <div class="flex items-center gap-2">
                        <span class="px-1.5 py-0.2 rounded font-mono font-black text-[10px] ${badgeClass}">${lvl.code}</span>
                        <div>
                            <span class="font-bold text-white text-[11px] block leading-tight">${lvl.level_name}</span>
                            <span class="text-[9.5px] text-slate-400 block leading-tight">${lvl.description}</span>
                        </div>
                    </div>
                    <div class="text-right">
                        <span class="font-mono text-xs font-black text-white">₹${parseFloat(lvl.price).toFixed(2)}</span>
                        <span class="text-[8.5px] uppercase font-bold text-amber-400 block">${lvl.strength}</span>
                    </div>
                </div>
            `;
        });

        container.innerHTML = `
            <div class="grid grid-cols-1 sm:grid-cols-4 gap-2.5">
                <div class="bg-slate-950 p-3 rounded-xl border border-slate-800 space-y-1">
                    <div class="flex items-center justify-between">
                        <span class="text-[9.5px] uppercase font-black tracking-wider text-slate-400">WHO DOMINATED</span>
                        <span class="px-1.5 py-0.2 rounded text-[9px] font-black uppercase ${dom.dominant_side === 'BULLS' ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/40' : 'bg-rose-500/20 text-rose-300 border border-rose-500/40'}">
                            ${dom.archetype_tag}
                        </span>
                    </div>
                    <p class="text-xs font-black text-white leading-tight">${dom.who.verdict}</p>
                    <div class="w-full bg-slate-800 h-1.5 rounded-full overflow-hidden flex mt-1.5">
                        <div class="bg-emerald-500 h-full" style="width: ${bullPct}%"></div>
                        <div class="bg-rose-500 h-full" style="width: ${bearPct}%"></div>
                    </div>
                    <div class="flex justify-between text-[9px] font-mono text-slate-400 pt-0.5">
                        <span class="text-emerald-400 font-bold">${bullPct}% Bull</span>
                        <span class="text-rose-400 font-bold">${bearPct}% Bear</span>
                    </div>
                </div>

                <div class="bg-slate-950 p-3 rounded-xl border border-slate-800 space-y-1">
                    <span class="text-[9.5px] uppercase font-black tracking-wider text-slate-400">VALUE AREA POC</span>
                    <div class="flex items-baseline gap-1">
                        <span class="text-lg font-black text-amber-300 font-mono">${dom.range.poc}</span>
                    </div>
                    <p class="text-[10px] text-slate-400">Shelf: <b class="text-white font-mono">${rng.dominant_shelf}</b></p>
                    <p class="text-[9.5px] text-slate-400">Range: <b class="text-amber-300 font-mono">${rng.day_range_pts} pts</b></p>
                </div>

                <div class="bg-slate-950 p-3 rounded-xl border border-slate-800 space-y-1">
                    <span class="text-[9.5px] uppercase font-black tracking-wider text-slate-400">JOURNAL SCORECARD</span>
                    <div class="flex items-baseline gap-1">
                        <span class="text-lg font-black ${j.net_pnl_pts >= 0 ? 'text-emerald-400' : 'text-rose-400'} font-mono">${j.net_pnl_pts >= 0 ? '+' : ''}${j.net_pnl_pts} pts</span>
                    </div>
                    <p class="text-[10px] text-emerald-400 font-bold">${j.win_rate_pct}% Win Rate (${j.target_hit} Hit / ${j.stopped_out} Stopped)</p>
                    <p class="text-[9.5px] text-slate-400">${j.total_signals} total trade setups</p>
                </div>

                <div class="bg-slate-950 p-3 rounded-xl border border-amber-500/40 space-y-1">
                    <span class="text-[9.5px] uppercase font-black tracking-wider text-amber-300">TOMORROW ANCHOR</span>
                    <div class="flex items-baseline gap-1">
                        <span class="text-lg font-black text-amber-300 font-mono">₹${Math.round(tb.central_pivot).toLocaleString()}</span>
                    </div>
                    <p class="text-[10px] text-slate-300 font-bold">Central Balance Pivot</p>
                    <p class="text-[9.5px] text-slate-400">Bullish above · Bearish below</p>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs">
                
                <div class="space-y-3">
                    <div class="bg-slate-950 p-3 rounded-xl border border-slate-800 space-y-2">
                        <span class="text-[10px] uppercase font-bold text-indigo-300">🏛️ MICROSTRUCTURE SYNTHESIS</span>
                        <p class="text-[11px] text-slate-300 leading-snug">${dom.who.description}</p>
                        <div class="pt-1.5 border-t border-slate-800 text-[10.5px] space-y-1">
                            <p><b class="text-slate-400">When:</b> Peak at ${dom.when.peak_window} · Opening: <span class="font-bold text-white">${dom.when.opening_verdict}</span></p>
                            <p><b class="text-slate-400">Which:</b> Magnet: <span class="text-indigo-300 font-bold">${dom.which.magnet_strike}</span></p>
                            <p><b class="text-slate-400">Ceiling:</b> <span class="text-rose-300 font-bold">${dom.which.resistance_strike}</span> · Floor: <span class="text-emerald-300 font-bold">${dom.which.support_strike}</span></p>
                        </div>
                    </div>

                    <div class="bg-slate-950 p-3 rounded-xl border border-slate-800 space-y-2">
                        <span class="text-[10px] uppercase font-bold text-amber-300">🎯 TOMORROW'S TRADE BLUEPRINT</span>
                        
                        <div class="p-2 rounded-lg bg-emerald-950/20 border border-emerald-500/30 text-[11px] space-y-1">
                            <span class="font-black text-emerald-400 block">${tb.trade_plans.bull_plan.title}</span>
                            <p class="text-slate-300"><b class="text-slate-400">Trigger:</b> ${tb.trade_plans.bull_plan.trigger}</p>
                            <p class="text-emerald-300 font-mono"><b class="text-slate-400 font-sans">Targets:</b> ${tb.trade_plans.bull_plan.target_1} · ${tb.trade_plans.bull_plan.target_2}</p>
                        </div>

                        <div class="p-2 rounded-lg bg-rose-950/20 border border-rose-500/30 text-[11px] space-y-1">
                            <span class="font-black text-rose-400 block">${tb.trade_plans.bear_plan.title}</span>
                            <p class="text-slate-300"><b class="text-slate-400">Trigger:</b> ${tb.trade_plans.bear_plan.trigger}</p>
                            <p class="text-rose-300 font-mono"><b class="text-slate-400 font-sans">Targets:</b> ${tb.trade_plans.bear_plan.target_1} · ${tb.trade_plans.bear_plan.target_2}</p>
                        </div>
                    </div>
                </div>

                <div class="bg-slate-950 p-3 rounded-xl border border-slate-800 space-y-2">
                    <div class="flex items-center justify-between">
                        <span class="text-[10px] uppercase font-bold text-amber-300">📐 TOMORROW QUANT S/R MATRIX</span>
                        <span class="text-[9px] font-mono text-emerald-400 font-bold bg-emerald-950/60 px-1.5 py-0.5 rounded border border-emerald-800/40">NIFTY SPOT</span>
                    </div>
                    <div class="space-y-1.5">
                        ${levelsHtml}
                    </div>
                </div>

            </div>

            {{-- MODAL SECTION: TOP 20 HEAVY BLOCKS --}}
            <div class="bg-slate-950 p-3 rounded-xl border border-slate-800 space-y-2 mt-3">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b border-slate-800 pb-2">
                    <div>
                        <div class="flex items-center gap-1.5">
                            <span class="text-[9.5px] uppercase font-black text-amber-300">🏛️ TOP 20 HEAVY ORDER FLOW BLOCKS</span>
                            <span class="text-[9px] font-mono text-slate-400">(${r.heavy_blocks ? r.heavy_blocks.total_count : 0} detected)</span>
                        </div>
                        <p class="text-[10px] text-slate-400">Institutional order book walls, absorption, and high-volume tape prints.</p>
                    </div>
                    <div class="flex items-center gap-1 flex-wrap">
                        <button type="button" onclick="setModalBlockFilter('core', this)" class="modal-block-time-btn px-2 py-0.5 rounded text-[10px] font-bold bg-indigo-600 text-white border border-indigo-400/30">
                            ⭐ Core Hours (09:30-15:15)
                        </button>
                        <button type="button" onclick="setModalBlockFilter('all', this)" class="modal-block-time-btn px-2 py-0.5 rounded text-[10px] font-bold bg-slate-900 text-slate-400 hover:text-white border border-slate-800">
                            All Hours
                        </button>
                        <button type="button" onclick="setModalBlockFilter('opening', this)" class="modal-block-time-btn px-2 py-0.5 rounded text-[10px] font-bold bg-slate-900 text-slate-400 hover:text-white border border-slate-800">
                            Opening (09:15-09:30)
                        </button>
                        <button type="button" onclick="setModalBlockFilter('closing', this)" class="modal-block-time-btn px-2 py-0.5 rounded text-[10px] font-bold bg-slate-900 text-slate-400 hover:text-white border border-slate-800">
                            Closing (15:15-15:30)
                        </button>
                    </div>
                </div>

                <div class="overflow-x-auto rounded border border-slate-800/80 custom-scrollbar max-h-64">
                    <table class="w-full text-left text-[11px] whitespace-nowrap">
                        <thead class="bg-slate-900/90 text-slate-400 uppercase font-black text-[9px] tracking-wider sticky top-0 border-b border-slate-800">
                            <tr>
                                <th class="py-1.5 px-2 text-center">#</th>
                                <th class="py-1.5 px-2">Time</th>
                                <th class="py-1.5 px-2">Strike</th>
                                <th class="py-1.5 px-2 text-center">Side</th>
                                <th class="py-1.5 px-2 text-right">Wall / Block Qty</th>
                                <th class="py-1.5 px-2 text-right">Spot Ref</th>
                                <th class="py-1.5 px-2 text-right">VPOC / CVD</th>
                                <th class="py-1.5 px-2">OI / Details</th>
                                <th class="py-1.5 px-2 text-center">Outcome</th>
                            </tr>
                        </thead>
                        <tbody id="modal-heavy-blocks-tbody" class="divide-y divide-slate-800/50 bg-slate-950 font-mono text-[10.5px]">
                            <!-- Dynamically populated -->
                        </tbody>
                    </table>
                </div>
            </div>
        `;

        renderModalBlocksTable();
    }

    window._activeModalBlockFilter = 'core';

    window.setModalBlockFilter = function(filterType, btnEl) {
        window._activeModalBlockFilter = filterType;
        document.querySelectorAll('.modal-block-time-btn').forEach(b => {
            b.className = 'modal-block-time-btn px-2 py-0.5 rounded text-[10px] font-bold bg-slate-900 text-slate-400 hover:text-white border border-slate-800';
        });
        if (btnEl) {
            btnEl.className = 'modal-block-time-btn px-2 py-0.5 rounded text-[10px] font-bold bg-indigo-600 text-white border border-indigo-400/30';
        }
        renderModalBlocksTable();
    };

    window.renderModalBlocksTable = function() {
        if (!_modalReportCache || !_modalReportCache.heavy_blocks) return;
        const allBlocks = _modalReportCache.heavy_blocks.all || [];
        const tbody = document.getElementById('modal-heavy-blocks-tbody');
        if (!tbody) return;

        let filtered = allBlocks.slice();
        if (window._activeModalBlockFilter === 'core') {
            filtered = filtered.filter(b => b.is_core_hours);
        } else if (window._activeModalBlockFilter === 'opening') {
            filtered = filtered.filter(b => b.is_opening);
        } else if (window._activeModalBlockFilter === 'closing') {
            filtered = filtered.filter(b => b.is_closing);
        }

        filtered.sort((a, b) => b.wall_qty - a.wall_qty);
        const top20 = filtered.slice(0, 20);

        if (top20.length === 0) {
            tbody.innerHTML = `<tr><td colspan="9" class="py-4 text-center text-slate-500 font-sans text-xs">No blocks found for this window.</td></tr>`;
            return;
        }

        let html = '';
        top20.forEach((b, idx) => {
            const isBid = (b.side === 'BID');
            const sideBadge = isBid 
                ? '<span class="px-1.5 py-0.2 rounded text-[9px] font-black bg-emerald-500/20 text-emerald-300">🟢 BID</span>'
                : '<span class="px-1.5 py-0.2 rounded text-[9px] font-black bg-rose-500/20 text-rose-300">🔴 ASK</span>';

            let outcomeBadge = '<span class="px-1.5 py-0.2 rounded text-[9px] font-bold bg-slate-800 text-slate-300">Active</span>';
            if (b.outcome === 'DEFENDED') {
                outcomeBadge = '<span class="px-1.5 py-0.2 rounded text-[9px] font-black bg-emerald-500/20 text-emerald-300">🎯 Defended</span>';
            } else if (b.outcome === 'SWEPT') {
                outcomeBadge = '<span class="px-1.5 py-0.2 rounded text-[9px] font-black bg-amber-500/20 text-amber-300">💥 Swept</span>';
            }

            html += `
                <tr class="hover:bg-slate-900/60 transition">
                    <td class="py-1.5 px-2 text-center text-slate-400 font-bold">${idx + 1}</td>
                    <td class="py-1.5 px-2 text-white font-bold whitespace-nowrap">${b.time}</td>
                    <td class="py-1.5 px-2 text-amber-300 font-bold">${b.strike}</td>
                    <td class="py-1.5 px-2 text-center">${sideBadge}</td>
                    <td class="py-1.5 px-2 text-right font-black text-amber-300">${b.wall_qty.toLocaleString()} <span class="text-[8.5px] text-slate-400 font-normal">qty</span></td>
                    <td class="py-1.5 px-2 text-right text-slate-200">₹${parseFloat(b.spot_price).toFixed(1)}</td>
                    <td class="py-1.5 px-2 text-right">
                        <span class="text-slate-300 block">${b.vpoc_volume ? (Math.round(b.vpoc_volume/1000) + 'k vol') : '—'}</span>
                        <span class="text-[9px] ${b.cvd > 0 ? 'text-emerald-400' : (b.cvd < 0 ? 'text-rose-400' : 'text-slate-500')} block">
                            ${b.cvd !== null && b.cvd !== undefined ? ((b.cvd > 0 ? '+' : '') + Math.round(b.cvd/1000) + 'k CVD') : '—'}
                        </span>
                    </td>
                    <td class="py-1.5 px-2 font-sans text-[10px] text-slate-300 max-w-xs truncate" title="${b.oi_details || ''}">
                        ${b.oi_details || '—'}
                    </td>
                    <td class="py-1.5 px-2 text-center font-sans">${outcomeBadge}</td>
                </tr>
            `;
        });

        tbody.innerHTML = html;
    };

    window.copyModalDeskBrief = function() {
        if (!_modalReportCache) {
            alert('Report not loaded yet.');
            return;
        }
        const r = _modalReportCache;
        const text = `🏛️ **NIFTY EOD CUMULATIVE INSTITUTIONAL REPORT (${r.meta.trade_date})**
━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
📊 **WHO DOMINATED:** ${r.dominance_matrix.who.verdict} (Bulls: ${r.dominance_matrix.bull_score_pct}% | Bears: ${r.dominance_matrix.bear_score_pct}%)
🎯 **ARCHETYPE:** ${r.dominance_matrix.archetype}
⏱️ **PEAK WINDOW:** ${r.dominance_matrix.when.peak_window}
📍 **POC (POINT OF CONTROL):** ${r.dominance_matrix.range.poc}
📏 **VALUE AREA SHELF:** ${r.range_summary.dominant_shelf}
📖 **JOURNAL WIN RATE:** ${r.journal_summary.win_rate_pct}% (Net PnL: ${r.journal_summary.net_pnl_pts} Pts)
━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
📐 **TOMORROW'S KEY QUANT LEVELS:**
• R3: ₹${r.tomorrow_playbook.levels[0].price}
• R2: ₹${r.tomorrow_playbook.levels[1].price}
• R1: ₹${r.tomorrow_playbook.levels[2].price}
⚡ **CENTRAL PIVOT: ₹${r.tomorrow_playbook.central_pivot}**
• S1: ₹${r.tomorrow_playbook.levels[4].price}
• S2: ₹${r.tomorrow_playbook.levels[5].price}
• S3: ₹${r.tomorrow_playbook.levels[6].price}
━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
🚀 **PLAN A (BULLISH):** Above ₹${Math.round(r.tomorrow_playbook.central_pivot)} targets ₹${Math.round(r.tomorrow_playbook.levels[1].price)}.
🩸 **PLAN B (BEARISH):** Below ₹${Math.round(r.tomorrow_playbook.central_pivot)} targets ₹${Math.round(r.tomorrow_playbook.levels[5].price)}.`;

        navigator.clipboard.writeText(text).then(() => {
            alert('Institutional Desk Brief copied to clipboard!');
        }).catch(() => {
            prompt('Copy desk brief:', text);
        });
    };

    // ── 16. NETWORK CONNECTION LIFECYCLE GUARDS ──
    window.addEventListener('offline', () => {
        state.isReconnecting = true;
        console.warn('⚠️ Network offline detected: feed will cleanly resynchronize baseline on reconnect.');
    });

    window.addEventListener('online', () => {
        state.isReconnecting = true;
        console.log('✅ Network restored: establishing clean volume baseline.');
    });

    // ── 17. DEVELOPING VOLUME PROFILE SHAPE & REASON-BASED ALERT SYNC ──
    const VP_GRADE_KEY = 'depth_vp_grades_v1';
    let vpGrades = { aPlus: true, a: true, b: false };
    try {
        const saved = JSON.parse(localStorage.getItem(VP_GRADE_KEY) || '{}');
        vpGrades = { ...vpGrades, ...saved };
    } catch (_) {}

    const bindGradeCb = (id, key) => {
        const el = document.getElementById(id);
        if (!el) return;
        el.checked = vpGrades[key];
        el.addEventListener('change', (e) => {
            vpGrades[key] = e.target.checked;
            localStorage.setItem(VP_GRADE_KEY, JSON.stringify(vpGrades));
            syncDepthVpShape();
        });
    };
    bindGradeCb('depth-vp-g-aplus', 'aPlus');
    bindGradeCb('depth-vp-g-a', 'a');
    bindGradeCb('depth-vp-g-b', 'b');

    async function syncDepthVpShape() {
        const dateEl = document.querySelector('input[type="date"]');
        const date = dateEl ? dateEl.value : new Date().toISOString().slice(0, 10);
        try {
            const res = await fetch(`/api/order-flow/vp-shape?date=${encodeURIComponent(date)}`);
            const data = await res.json();
            if (!data || !data.success || !data.current) return;
            const c = data.current;
            const shortMap = { P_SHAPE: 'P-SHAPE', B_SHAPE: 'b-SHAPE', D_SHAPE: 'D-SHAPE', DOUBLE_DIST: '2-DIST', THIN_TREND: 'THIN', FORMING: 'FORMING' };
            const short = shortMap[c.shape] || c.shape;

            const hdr = document.getElementById('dom-header-vpshape');
            if (hdr) {
                hdr.textContent = `📐 ${short} ${c.confidence}%`;
                hdr.title = c.rule_text || c.hint_text || '';
            }
            const badge = document.getElementById('depth-vp-shape-badge');
            if (badge) badge.textContent = `📐 ${short} (${c.confidence}%)`;
            const hint = document.getElementById('depth-vp-shape-hint');
            if (hint) hint.textContent = c.hint_text || '--';

            const filteredAlerts = (data.alerts || []).filter(a => {
                if (a.grade === 'A+') return vpGrades.aPlus;
                if (a.grade === 'A') return vpGrades.a;
                return vpGrades.b;
            });

            const alertEl = document.getElementById('depth-vp-shape-alert');
            const latestAlert = filteredAlerts.length ? filteredAlerts[0] : null;
            if (alertEl) {
                if (latestAlert) {
                    const isCe = latestAlert.direction === 'BUY_CE';
                    alertEl.className = `text-[10px] font-bold truncate max-w-[420px] ${isCe ? 'text-emerald-300' : 'text-rose-300'}`;
                    alertEl.textContent = `[${latestAlert.grade}] ${latestAlert.bar_time} OPT ${latestAlert.option_label || '--'} · ${latestAlert.reason}`;
                    alertEl.title = latestAlert.reason;
                } else {
                    alertEl.className = 'text-[10px] text-slate-400 truncate max-w-[360px]';
                    alertEl.textContent = 'No matching A+/A/B VP shape alert yet';
                }
            }
        } catch (_) {}
    }

    syncDepthVpShape();
    setInterval(syncDepthVpShape, 30000);

    // ── 18. STRICT WALL ENTRY (#4 PULLED WALL + #2 ICEBERG) & 1M CUMULATIVE DOM RECORDER ──
    let prevCumBuy = null;
    let prevCumSell = null;
    let latestWallSignal = null;

    function parseCompactQty(txt) {
        const s = String(txt || '').replace(/[₹,\s+]/g, '');
        if (!s) return 0;
        const m = s.match(/^(-?[\d.]+)(Cr|L|k)?$/i);
        if (!m) return parseInt(s, 10) || 0;
        const num = parseFloat(m[1]);
        const unit = (m[2] || '').toLowerCase();
        if (unit === 'cr') return Math.round(num * 10000000);
        if (unit === 'l') return Math.round(num * 100000);
        if (unit === 'k') return Math.round(num * 1000);
        return Math.round(num);
    }

    function getCurrentLtpNum() {
        const el = document.getElementById('banner-ltp-val');
        const v = parseFloat(String(el?.textContent || '').replace(/[₹,\s]/g, ''));
        return Number.isFinite(v) ? v : 0;
    }

    async function evaluateStrictWallSetups() {
        const dateEl = document.querySelector('input[type="date"]');
        const date = dateEl ? dateEl.value : new Date().toISOString().slice(0, 10);
        const ltp = getCurrentLtpNum();
        const badge = document.getElementById('depth-wall-setup-badge');

        try {
            const [liqRes, trdRes] = await Promise.all([
                fetch(`/api/order-flow/liquidity-alerts?date=${encodeURIComponent(date)}`).then(r => r.json()).catch(() => null),
                fetch(`/api/order-flow/top-traded-volume?date=${encodeURIComponent(date)}&limit=15`).then(r => r.json()).catch(() => null),
            ]);

            const alerts = Array.isArray(liqRes?.alerts) ? liqRes.alerts : (Array.isArray(liqRes) ? liqRes : []);
            const trades = Array.isArray(trdRes?.data) ? trdRes.data : (Array.isArray(trdRes?.trades) ? trdRes.trades : []);

            const spoofs = alerts.filter(a => a.alert_type === 'SPOOF');
            const icebergs = alerts.filter(a => a.alert_type === 'ICEBERG');
            const bigBuys = trades.filter(t => String(t.side || '').toUpperCase() === 'ASK' && Number(t.quantity || 0) >= 500);
            const bigSells = trades.filter(t => String(t.side || '').toUpperCase() === 'BID' && Number(t.quantity || 0) >= 500);

            let sig = null;

            // Entry #4 (Cleanest): Pulled Wall (SPOOF) + Big Sweep Through + Retest Hold
            if (ltp > 0 && spoofs.length > 0) {
                const latestSpoof = spoofs[0];
                const spPrice = parseFloat(latestSpoof.price || 0);
                const spSide = String(latestSpoof.side || '').toUpperCase();
                if (spSide === 'ASK' && bigBuys.length > 0 && ltp >= spPrice - 5 && ltp <= spPrice + 12) {
                    sig = {
                        code: 'ENTRY_4_LONG',
                        label: `🧱 #4 Pulled Ask @ ${spPrice} + Big Buy Retest`,
                        price: spPrice,
                        cls: 'bg-emerald-500/20 border-emerald-400/60 text-emerald-300',
                    };
                } else if (spSide === 'BID' && bigSells.length > 0 && ltp <= spPrice + 5 && ltp >= spPrice - 12) {
                    sig = {
                        code: 'ENTRY_4_SHORT',
                        label: `🧱 #4 Pulled Bid @ ${spPrice} + Big Sell Retest`,
                        price: spPrice,
                        cls: 'bg-rose-500/20 border-rose-400/60 text-rose-300',
                    };
                }
            }

            // Entry #2 (Better): Iceberg Hold + Quiet Pullback + Big Sweep Return
            if (!sig && ltp > 0 && icebergs.length > 0) {
                const latestIce = icebergs[0];
                const icePrice = parseFloat(latestIce.price || 0);
                const iceSide = String(latestIce.side || '').toUpperCase();
                if (iceSide === 'BID' && bigBuys.length > 0 && ltp >= icePrice && ltp <= icePrice + 15) {
                    sig = {
                        code: 'ENTRY_2_LONG',
                        label: `🧊 #2 Iceberg Bid @ ${icePrice} + Buy Return`,
                        price: icePrice,
                        cls: 'bg-cyan-500/20 border-cyan-400/60 text-cyan-300',
                    };
                } else if (iceSide === 'ASK' && bigSells.length > 0 && ltp <= icePrice && ltp >= icePrice - 15) {
                    sig = {
                        code: 'ENTRY_2_SHORT',
                        label: `🧊 #2 Iceberg Ask @ ${icePrice} + Sell Return`,
                        price: icePrice,
                        cls: 'bg-amber-500/20 border-amber-400/60 text-amber-300',
                    };
                }
            }

            latestWallSignal = sig ? { ...sig, icebergCount: icebergs.length, spoofCount: spoofs.length } : { icebergCount: icebergs.length, spoofCount: spoofs.length };

            if (badge) {
                if (sig) {
                    badge.textContent = sig.label;
                    badge.className = `px-1.5 py-0.5 rounded border font-black text-[10px] shrink-0 ${sig.cls}`;
                } else {
                    badge.textContent = `🧱 Wall: Clean (Ice:${icebergs.length} Spf:${spoofs.length})`;
                    badge.className = 'px-1.5 py-0.5 rounded bg-slate-950 border border-slate-700 text-slate-400 font-bold text-[10px] shrink-0';
                }
            }
        } catch (_) {}
    }

    // 1-minute live aggregator bucket for backtest-grade DOM snapshots
    const dom1mState = {
        minuteKey: null,
        open: null,
        high: null,
        low: null,
        close: null,
        buyQty: 0,
        sellQty: 0,
        buyTrades: 0,
        sellTrades: 0,
        bigBuyQty: 0,
        bigSellQty: 0,
        bigBuyCount: 0,
        bigSellCount: 0,
        whaleBuyQty: 0,
        whaleSellQty: 0,
        prevBuyQty: null,
        prevSellQty: null,
        prevBuyTrades: null,
        prevSellTrades: null,
    };

    function getIstMinuteStr() {
        const nowIst = new Date(new Date().toLocaleString('en-US', { timeZone: 'Asia/Kolkata' }));
        const hh = String(nowIst.getHours()).padStart(2, '0');
        const mm = String(nowIst.getMinutes()).padStart(2, '0');
        return `${hh}:${mm}`;
    }

    function ensureDom1mBucket(minKey) {
        if (dom1mState.minuteKey !== minKey) {
            dom1mState.minuteKey = minKey;
            dom1mState.open = null;
            dom1mState.high = null;
            dom1mState.low = null;
            dom1mState.close = null;
            dom1mState.buyQty = 0;
            dom1mState.sellQty = 0;
            dom1mState.buyTrades = 0;
            dom1mState.sellTrades = 0;
            dom1mState.bigBuyQty = 0;
            dom1mState.bigSellQty = 0;
            dom1mState.bigBuyCount = 0;
            dom1mState.bigSellCount = 0;
            dom1mState.whaleBuyQty = 0;
            dom1mState.whaleSellQty = 0;
        }
    }

    window.__dom1mRecordTick = function(ltp) {
        const p = Number(ltp || 0);
        if (!p || p <= 0) return;
        const minKey = getIstMinuteStr();
        ensureDom1mBucket(minKey);
        if (dom1mState.open === null) dom1mState.open = p;
        if (dom1mState.high === null || p > dom1mState.high) dom1mState.high = p;
        if (dom1mState.low === null || p < dom1mState.low) dom1mState.low = p;
        dom1mState.close = p;
    };

    window.__dom1mRecordTrade = function(side, price, qty) {
        const q = parseInt(qty || 0, 10);
        if (!q || q <= 0) return;
        const minKey = getIstMinuteStr();
        ensureDom1mBucket(minKey);
        window.__dom1mRecordTick(price);
        if (side === 'ASK') {
            dom1mState.buyQty += q;
            dom1mState.buyTrades += 1;
            if (q >= 1800) { dom1mState.bigBuyQty += q; dom1mState.bigBuyCount += 1; }
            if (q >= 8000) { dom1mState.whaleBuyQty += q; }
        } else {
            dom1mState.sellQty += q;
            dom1mState.sellTrades += 1;
            if (q >= 1800) { dom1mState.bigSellQty += q; dom1mState.bigSellCount += 1; }
            if (q >= 8000) { dom1mState.whaleSellQty += q; }
        }
    };

    function calcDepthObiRatio(bids, asks, n) {
        const bSum = (bids || []).slice(0, n).reduce((s, lv) => s + (parseInt(lv?.qty || 0, 10)), 0);
        const aSum = (asks || []).slice(0, n).reduce((s, lv) => s + (parseInt(lv?.qty || 0, 10)), 0);
        if (aSum <= 0) return bSum > 0 ? 99.0 : 1.0;
        return parseFloat((bSum / aSum).toFixed(3));
    }

    // ════════════════════════════════════════════════════════════════════════
    // PHASE-1 MICROSTRUCTURE ENGINE (Price-Level Diff, Reloads, Multi-Level Sweeps,
    // Iceberg Probability 0-100%, Live MTF Confluence 1m/3m/5m/15m + DB Persistence)
    // ════════════════════════════════════════════════════════════════════════
    window.phase1MicroEngine = (() => {
        const bookState = new Map();       // key: SIDE_PRICE -> state object
        const minuteBuckets = {};          // key: HH:MM -> per-minute telemetry
        const eventCooldowns = new Map();  // key: TYPE_SIDE_PRICE -> lastMs
        const tradeWindow = [];            // rolling 2.5s trades for sweep detection
        const bestQuoteHistory = [];       // rolling 2.5s best bid/ask snapshots
        let historical1mRows = [];         // loaded from /api/order-flow/dom-snapshots-1m
        let lastMtfConfluence = null;
        let lastUiRenderMs = 0;

        function fmtQtyShort(v) {
            const n = Number(v || 0);
            if (Math.abs(n) >= 100000) return `${(n / 100000).toFixed(1)}L`;
            if (Math.abs(n) >= 1000) return `${(n / 1000).toFixed(1)}k`;
            return `${Math.round(n)}`;
        }

        function ensureMinBucket(minKey) {
            if (!minuteBuckets[minKey]) {
                minuteBuckets[minKey] = {
                    addedQty: 0,
                    pulledQty: 0,
                    executedQty: 0,
                    reloadCount: 0,
                    sweepCount: 0,
                    icebergMaxScore: 0,
                    icebergMaxPrice: null,
                    lastReloadText: '--',
                    lastSweepText: '--',
                    reloadedLevels: {},
                    topIcebergs: {},
                };
            }
            // Keep only last 10 minute buckets in memory
            const keys = Object.keys(minuteBuckets).sort();
            if (keys.length > 10) {
                for (let i = 0; i < keys.length - 10; i++) delete minuteBuckets[keys[i]];
            }
            return minuteBuckets[minKey];
        }

        function shouldLogEvent(key, cooldownMs) {
            const now = Date.now();
            const prev = eventCooldowns.get(key) || 0;
            if ((now - prev) < cooldownMs) return false;
            eventCooldowns.set(key, now);
            return true;
        }

        function postMicroEvent(evt) {
            // Single source of truth: headless daemon persists order_flow_micro_events (no browser duplicate writes)
            return;
        }

        function computeIcebergScore(side, price, entry, ltp) {
            if (!entry || !entry.lastQty || entry.lastQty <= 0) return 0;
            const exec = entry.execWindowQty || 0;
            if (exec < 600) return 0;

            // 1) Executed vs visible ratio (0–30 pts)
            const ratio = exec / Math.max(1, entry.lastQty);
            let ratioPts = 0;
            if (ratio >= 8) ratioPts = 30;
            else if (ratio >= 5) ratioPts = 24;
            else if (ratio >= 3) ratioPts = 16;
            else if (ratio >= 1.8) ratioPts = 8;

            // 2) Reload count & speed (0–25 pts)
            const rc = entry.reloadCount || 0;
            let reloadPts = Math.min(18, rc * 6);
            if (rc >= 1 && entry.avgReloadMs > 0 && entry.avgReloadMs <= 8000) reloadPts += 7;
            else if (rc >= 1 && entry.avgReloadMs <= 18000) reloadPts += 4;
            reloadPts = Math.min(25, reloadPts);

            // 3) Price stall near level while volume hits (0–20 pts)
            const dist = ltp ? Math.abs(ltp - price) : 99;
            let stallPts = 0;
            if (dist <= 0.6 && exec >= 1200) stallPts = 20;
            else if (dist <= 1.2 && exec >= 800) stallPts = 14;
            else if (dist <= 2.0) stallPts = 8;

            // 4) Visible qty consistency across refills (0–15 pts)
            let consistPts = 0;
            const samples = entry.qtySamples || [];
            if (samples.length >= 3) {
                const avg = samples.reduce((a, b) => a + b, 0) / samples.length;
                if (avg > 0) {
                    const variance = samples.reduce((s, v) => s + Math.pow(v - avg, 2), 0) / samples.length;
                    const cv = Math.sqrt(variance) / avg;
                    if (cv <= 0.15) consistPts = 15;
                    else if (cv <= 0.30) consistPts = 10;
                    else if (cv <= 0.50) consistPts = 5;
                }
            }

            // 5) Proximity to POC / VPOC (0–10 pts)
            let proxPts = 0;
            const vpocP = Number(state.depthData?.vpoc?.price || 0);
            const pocP = Number(state.depthData?.poc?.price || 0);
            if ((vpocP > 0 && Math.abs(vpocP - price) <= 1.5) || (pocP > 0 && Math.abs(pocP - price) <= 1.5)) {
                proxPts = 10;
            } else if ((vpocP > 0 && Math.abs(vpocP - price) <= 3.5) || (pocP > 0 && Math.abs(pocP - price) <= 3.5)) {
                proxPts = 5;
            }

            return Math.min(100, Math.round(ratioPts + reloadPts + stallPts + consistPts + proxPts));
        }

        function processSide(levels, side, now, ltp, minBucket, activeKeys) {
            (levels || []).forEach(lv => {
                if (!lv || !lv.price) return;
                const price = Number(lv.price);
                const qty = parseInt(lv.qty || 0, 10);
                if (price <= 0 || qty < 0) return;
                const key = `${side}_${price.toFixed(2)}`;
                activeKeys.add(key);

                let entry = bookState.get(key);
                if (!entry) {
                    entry = {
                        side,
                        price,
                        firstSeenTs: now,
                        lastChangeTs: now,
                        lastQty: qty,
                        peakQty: qty,
                        execSinceLast: 0,
                        execWindowQty: 0,
                        lastExecTs: 0,
                        addedQty: 0,
                        pulledQty: 0,
                        reloadCount: 0,
                        totalRefilledQty: 0,
                        avgReloadMs: 0,
                        lastDropTs: 0,
                        lastDropPeakQty: 0,
                        qtySamples: qty > 0 ? [qty] : [],
                        icebergScore: 0,
                    };
                    bookState.set(key, entry);
                    if (qty > 0) minBucket.addedQty += qty;
                    return;
                }

                // Reset rolling 2-minute execution window if stale
                if ((now - entry.lastExecTs) > 120000) {
                    entry.execWindowQty = 0;
                    entry.reloadCount = 0;
                    entry.avgReloadMs = 0;
                }

                const deltaRaw = qty - entry.lastQty;
                if (deltaRaw !== 0) {
                    entry.lastChangeTs = now;
                    const deltaAdjusted = deltaRaw + entry.execSinceLast;
                    if (deltaAdjusted > 0) {
                        entry.addedQty += deltaAdjusted;
                        minBucket.addedQty += deltaAdjusted;
                    } else if (deltaAdjusted < 0) {
                        const pulled = Math.abs(deltaAdjusted);
                        entry.pulledQty += pulled;
                        minBucket.pulledQty += pulled;
                    }

                    // Track drop -> reload cycle (≥70% refill within 30s)
                    if (qty < entry.lastQty && (entry.lastQty - qty) >= 200) {
                        if (entry.peakQty >= 300 && qty <= entry.peakQty * 0.55) {
                            entry.lastDropTs = now;
                            entry.lastDropPeakQty = entry.peakQty;
                        }
                    } else if (
                        entry.lastDropTs > 0 &&
                        (now - entry.lastDropTs) <= 30000 &&
                        qty >= entry.lastDropPeakQty * 0.70 &&
                        (qty - entry.lastQty) >= 150
                    ) {
                        const reloadMs = now - entry.lastDropTs;
                        const refillQty = qty - entry.lastQty;
                        entry.reloadCount += 1;
                        entry.totalRefilledQty += refillQty;
                        entry.avgReloadMs = entry.avgReloadMs > 0
                            ? Math.round((entry.avgReloadMs * 0.6) + (reloadMs * 0.4))
                            : reloadMs;
                        entry.lastDropTs = 0;

                        minBucket.reloadCount += 1;
                        minBucket.lastReloadText = `${side} ${price.toFixed(0)} ×${entry.reloadCount}`;
                        minBucket.reloadedLevels[key] = { price, side, count: entry.reloadCount, qty: entry.totalRefilledQty };

                        // Only persist high-conviction repeated reloads to DB (prevents tick-flicker bloat)
                        if (entry.reloadCount >= 2 && refillQty >= 600 && shouldLogEvent(`RELOAD_${key}`, 30000)) {
                            postMicroEvent({
                                event_type: 'RELOAD',
                                side,
                                price,
                                qty: refillQty,
                                score: Math.min(100, 40 + (entry.reloadCount * 15)),
                                details_json: {
                                    reload_count: entry.reloadCount,
                                    visible_qty: qty,
                                    prev_peak_qty: entry.lastDropPeakQty,
                                    reload_ms: reloadMs,
                                },
                            });
                        }
                    }

                    if (qty > entry.peakQty) entry.peakQty = qty;
                    entry.execSinceLast = 0;
                    entry.lastQty = qty;
                    if (qty > 0) {
                        entry.qtySamples.push(qty);
                        if (entry.qtySamples.length > 8) entry.qtySamples.shift();
                    }
                }

                // Update continuous Iceberg Probability Score (0-100)
                const score = computeIcebergScore(side, price, entry, ltp);
                entry.icebergScore = score;
                if (score > minBucket.icebergMaxScore) {
                    minBucket.icebergMaxScore = score;
                    minBucket.icebergMaxPrice = price;
                }
                if (score >= 55) {
                    minBucket.topIcebergs[key] = { price, side, score, exec: entry.execWindowQty, visible: qty, reloads: entry.reloadCount };
                }
                if (score >= 60 && shouldLogEvent(`ICEBERG_${key}`, 20000)) {
                    postMicroEvent({
                        event_type: 'ICEBERG',
                        side,
                        price,
                        qty: entry.execWindowQty,
                        score,
                        details_json: {
                            visible_qty: qty,
                            exec_window_qty: entry.execWindowQty,
                            ratio: qty > 0 ? Number((entry.execWindowQty / qty).toFixed(2)) : 0,
                            reload_count: entry.reloadCount,
                        },
                    });
                }
            });
        }

        function onDepthUpdate(bids, asks, ltp) {
            const now = Date.now();
            const minBucket = ensureMinBucket(getIstMinuteStr());
            const activeKeys = new Set();

            processSide(bids, 'BID', now, ltp, minBucket, activeKeys);
            processSide(asks, 'ASK', now, ltp, minBucket, activeKeys);

            // Track best quote history for multi-level sweep detection
            const bestBid = (bids && bids[0]) ? Number(bids[0].price) : 0;
            const bestAsk = (asks && asks[0]) ? Number(asks[0].price) : 0;
            if (bestBid > 0 && bestAsk > 0) {
                bestQuoteHistory.push({ ts: now, bestBid, bestAsk, ltp: Number(ltp || 0) });
                while (bestQuoteHistory.length > 0 && (now - bestQuoteHistory[0].ts) > 2500) {
                    bestQuoteHistory.shift();
                }
            }

            // Prune stale levels older than 3 minutes and no longer on book
            for (const [k, v] of bookState.entries()) {
                if (!activeKeys.has(k) && (now - v.lastChangeTs) > 180000) {
                    bookState.delete(k);
                }
            }

            if ((now - lastUiRenderMs) > 600) {
                renderUi();
                lastUiRenderMs = now;
            }
        }

        function onTrade(side, price, qty) {
            const now = Date.now();
            const p = Number(price || 0);
            const q = parseInt(qty || 0, 10);
            if (p <= 0 || q <= 0) return;

            const minBucket = ensureMinBucket(getIstMinuteStr());
            minBucket.executedQty += q;

            // Attach execution to nearest matching price level in bookState
            const key = `${side}_${p.toFixed(2)}`;
            let entry = bookState.get(key);
            if (!entry) {
                // Fallback within 0.06 pts
                for (const [k, v] of bookState.entries()) {
                    if (v.side === side && Math.abs(v.price - p) <= 0.06) {
                        entry = v;
                        break;
                    }
                }
            }
            if (entry) {
                entry.execSinceLast += q;
                entry.execWindowQty += q;
                entry.lastExecTs = now;
            }

            // Multi-level Liquidity Sweep Detection (rolling 2.5s window)
            tradeWindow.push({ ts: now, side, price: p, qty: q });
            while (tradeWindow.length > 0 && (now - tradeWindow[0].ts) > 2500) {
                tradeWindow.shift();
            }

            const sameSideTrades = tradeWindow.filter(t => t.side === side);
            if (sameSideTrades.length >= 2) {
                const prices = sameSideTrades.map(t => t.price);
                const minP = Math.min(...prices);
                const maxP = Math.max(...prices);
                const distinctLevels = new Set(prices.map(x => x.toFixed(2))).size;
                const displacement = maxP - minP;
                const totalQty = sameSideTrades.reduce((s, t) => s + t.qty, 0);

                // Trigger when ≥3 distinct price levels consumed with ≥1.5 pts move & ≥1,500 qty
                if (distinctLevels >= 3 && displacement >= 1.5 && totalQty >= 1500) {
                    const sweepSide = side === 'ASK' ? 'BUY' : 'SELL';
                    if (shouldLogEvent(`SWEEP_${sweepSide}`, 5000)) {
                        minBucket.sweepCount += 1;
                        minBucket.lastSweepText = `${sweepSide} ${distinctLevels}L (${displacement.toFixed(1)}pt)`;
                        const score = Math.min(100, Math.round(45 + distinctLevels * 10 + Math.min(25, displacement * 4)));
                        if (window.phaseAlertEngine && typeof window.phaseAlertEngine.onSweep === 'function') {
                            window.phaseAlertEngine.onSweep(sweepSide, distinctLevels, displacement, p, totalQty);
                        }
                        postMicroEvent({
                            event_type: 'LIQ_SWEEP',
                            side: sweepSide,
                            price: p,
                            qty: totalQty,
                            levels_cleared: distinctLevels,
                            score,
                            price_displacement: Number(displacement.toFixed(2)),
                            details_json: {
                                min_price: minP,
                                max_price: maxP,
                                prints_count: sameSideTrades.length,
                                window_ms: 2500,
                            },
                        });
                    }
                }
            }
        }

        function computeMtfWindow(rows, minutesCount) {
            const slice = rows.slice(-minutesCount);
            if (!slice.length) {
                return { tf: `${minutesCount}m`, bars: 0, buy: 0, sell: 0, delta: 0, deltaRatio: 0, bias: 'FLAT', cvdTrend: 'FLAT', obi: 1.0 };
            }
            let buy = 0, sell = 0, obiSum = 0, obiN = 0;
            slice.forEach(r => {
                buy += parseInt(r.min_buy_qty || 0, 10);
                sell += parseInt(r.min_sell_qty || 0, 10);
                if (r.obi_ratio !== null && r.obi_ratio !== undefined) {
                    obiSum += Number(r.obi_ratio || 1);
                    obiN++;
                }
            });
            const tot = buy + sell;
            const delta = buy - sell;
            const dr = tot > 0 ? Number((delta / tot).toFixed(3)) : 0;
            const firstCvd = Number(slice[0].cvd || 0);
            const lastCvd = Number(slice[slice.length - 1].cvd || 0);
            const cvdDiff = lastCvd - firstCvd;
            const cvdTrend = cvdDiff > 500 ? 'UP' : (cvdDiff < -500 ? 'DOWN' : 'FLAT');
            const bias = dr >= 0.12 ? 'BULL' : (dr <= -0.12 ? 'BEAR' : 'NEUTRAL');
            return {
                tf: `${minutesCount}m`,
                bars: slice.length,
                buy,
                sell,
                delta,
                deltaRatio: dr,
                bias,
                cvdTrend,
                obi: obiN > 0 ? Number((obiSum / obiN).toFixed(2)) : 1.0,
            };
        }

        function buildMtfConfluence() {
            const merged = [...historical1mRows];
            const curMin = getIstMinuteStr();
            const liveRow = {
                minute_time: curMin,
                min_buy_qty: dom1mState.buyQty || 0,
                min_sell_qty: dom1mState.sellQty || 0,
                cvd: parseInt(state.cvd?.current ?? 0, 10),
                obi_ratio: Number(state.depthData?.obi30 || state.depthData?.obi10 || 1.0),
            };
            const idx = merged.findIndex(r => r.minute_time === curMin);
            if (idx >= 0) merged[idx] = { ...merged[idx], ...liveRow };
            else merged.push(liveRow);

            const tfs = {
                '1m': computeMtfWindow(merged, 1),
                '3m': computeMtfWindow(merged, 3),
                '5m': computeMtfWindow(merged, 5),
                '15m': computeMtfWindow(merged, 15),
            };

            const vals = Object.values(tfs);
            const bullCount = vals.filter(v => v.bias === 'BULL').length;
            const bearCount = vals.filter(v => v.bias === 'BEAR').length;
            let alignment = 'MIXED';
            if (bullCount >= 3) alignment = `${bullCount}/4 BULL`;
            else if (bearCount >= 3) alignment = `${bearCount}/4 BEAR`;
            else if (bullCount > bearCount) alignment = `${bullCount}/4 LEAN BULL`;
            else if (bearCount > bullCount) alignment = `${bearCount}/4 LEAN BEAR`;

            lastMtfConfluence = {
                updated_at: curMin,
                alignment,
                bull_count: bullCount,
                bear_count: bearCount,
                timeframes: tfs,
            };
            return lastMtfConfluence;
        }

        async function refreshHistorical1mForMtf() {
            try {
                const sym = state.symbol || 'NIFTY';
                const dt = state.workingDate;
                const res = await fetch(`/api/order-flow/dom-snapshots-1m?symbol=${encodeURIComponent(sym)}&date=${encodeURIComponent(dt)}`);
                const json = await res.json();
                if (json && Array.isArray(json.snapshots)) {
                    historical1mRows = json.snapshots;
                }
            } catch (_) {}
            buildMtfConfluence();
            renderMtfUi();
        }

        function renderMtfUi() {
            const mtf = buildMtfConfluence();
            const badge = document.getElementById('p1-mtf-align-badge');
            if (badge) {
                badge.textContent = `MTF: ${mtf.alignment}`;
                if (mtf.bull_count >= 3) {
                    badge.className = 'px-1.5 py-0.5 rounded text-[8.5px] font-mono font-black bg-emerald-500/20 text-emerald-300 border border-emerald-500/40';
                } else if (mtf.bear_count >= 3) {
                    badge.className = 'px-1.5 py-0.5 rounded text-[8.5px] font-mono font-black bg-rose-500/20 text-rose-300 border border-rose-500/40';
                } else {
                    badge.className = 'px-1.5 py-0.5 rounded text-[8.5px] font-mono font-black bg-slate-950 text-slate-300 border border-slate-700';
                }
            }

            ['1m', '3m', '5m', '15m'].forEach(tf => {
                const el = document.getElementById(`p1-mtf-${tf}`);
                const d = mtf.timeframes[tf];
                if (!el || !d) return;
                const valEl = el.querySelector('.p1-val');
                const subEl = el.querySelector('.p1-sub');
                const arrow = d.cvdTrend === 'UP' ? '↑' : (d.cvdTrend === 'DOWN' ? '↓' : '→');
                if (valEl) valEl.textContent = `${d.delta >= 0 ? '+' : ''}${fmtQtyShort(d.delta)}`;
                if (subEl) subEl.textContent = `CVD ${arrow} · ${d.obi.toFixed(1)}x`;

                if (d.bias === 'BULL') {
                    el.className = 'p-1 rounded bg-emerald-950/50 border border-emerald-500/40 text-emerald-300';
                } else if (d.bias === 'BEAR') {
                    el.className = 'p-1 rounded bg-rose-950/50 border border-rose-500/40 text-rose-300';
                } else {
                    el.className = 'p-1 rounded bg-slate-950 border border-slate-800 text-slate-400';
                }
            });
        }

        function renderUi() {
            const b = ensureMinBucket(getIstMinuteStr());
            const diffEl = document.getElementById('p1-book-diff');
            const execEl = document.getElementById('p1-book-exec');
            const relCnt = document.getElementById('p1-reload-count');
            const relLast = document.getElementById('p1-reload-last');
            const swpCnt = document.getElementById('p1-sweep-count');
            const swpLast = document.getElementById('p1-sweep-last');
            const iceMax = document.getElementById('p1-iceberg-max');
            const iceLvl = document.getElementById('p1-iceberg-lvl');

            if (diffEl) diffEl.textContent = `+${fmtQtyShort(b.addedQty)} / -${fmtQtyShort(b.pulledQty)}`;
            if (execEl) execEl.textContent = `Exec ${fmtQtyShort(b.executedQty)}`;
            if (relCnt) relCnt.textContent = String(b.reloadCount);
            if (relLast) relLast.textContent = b.lastReloadText;
            if (swpCnt) swpCnt.textContent = String(b.sweepCount);
            if (swpLast) swpLast.textContent = b.lastSweepText;
            if (iceMax) {
                iceMax.textContent = `${b.icebergMaxScore}%`;
                iceMax.className = b.icebergMaxScore >= 60
                    ? 'text-[11px] font-black text-cyan-300 block'
                    : 'text-[11px] font-black text-indigo-300 block';
            }
            if (iceLvl) iceLvl.textContent = b.icebergMaxPrice ? `@ ${Number(b.icebergMaxPrice).toFixed(0)}` : '--';
        }

        // Initial load + 15s MTF refresh
        setTimeout(refreshHistorical1mForMtf, 2500);
        setInterval(() => {
            renderMtfUi();
        }, 5000);
        setInterval(refreshHistorical1mForMtf, 60000);

        return {
            onDepthUpdate,
            onTrade,
            getIcebergScore(side, price) {
                const entry = bookState.get(`${side}_${Number(price).toFixed(2)}`);
                return entry ? (entry.icebergScore || 0) : 0;
            },
            getMinuteSummary(minKey) {
                const b = ensureMinBucket(minKey);
                return {
                    addedQty: b.addedQty,
                    pulledQty: b.pulledQty,
                    executedQty: b.executedQty,
                    reloadCount: b.reloadCount,
                    sweepCount: b.sweepCount,
                    icebergMaxScore: b.icebergMaxScore,
                    icebergMaxPrice: b.icebergMaxPrice,
                    topReloadedLevels: Object.values(b.reloadedLevels).slice(0, 5),
                    topIcebergs: Object.values(b.topIcebergs).sort((a, c) => c.score - a.score).slice(0, 5),
                };
            },
            getMtfConfluence() {
                return lastMtfConfluence || buildMtfConfluence();
            },
            getHistorical1mRows() {
                return historical1mRows;
            },
        };
    })();

    // ════════════════════════════════════════════════════════════════════════
    // PHASE-2 INTELLIGENCE ENGINE (Dynamic S/R Lifecycle, A/D Phase,
    // 3-Axis Market Regime, Reversal Probability 0-100%, Market State Machine)
    // ════════════════════════════════════════════════════════════════════════
    window.phase2IntelEngine = (() => {
        const dynamicZones = new Map(); // key: priceZone (rounded to 5pt) -> zone obj
        let latestIntel = {
            market_state: 'CONSOLIDATION',
            regime_label: 'RANGE | NORMAL_VOL | NORMAL_BOOK',
            ad_phase: 'NEUTRAL',
            bull_rev_prob: 0,
            bear_rev_prob: 0,
            top_support: null,
            top_resistance: null,
        };
        const ZONE_STEP = 5;

        function bucketZone(price) {
            return Math.round(Number(price || 0) / ZONE_STEP) * ZONE_STEP;
        }

        function updateDynamicZonesFromDepth() {
            const dd = state.depthData || {};
            const ltp = Number(dd.ltp || getCurrentLtpNum() || 0);
            if (ltp <= 0) return;

            const now = Date.now();
            const p1Sum = window.phase1MicroEngine?.getMinuteSummary(getIstMinuteStr()) || {};
            const bids = Array.isArray(dd.bids) ? dd.bids : [];
            const asks = Array.isArray(dd.asks) ? dd.asks : [];

            const processLevels = (levels, side) => {
                const zoneTotals = {};
                levels.forEach(lv => {
                    if (!lv || !lv.price) return;
                    const z = bucketZone(lv.price);
                    zoneTotals[z] = (zoneTotals[z] || 0) + parseInt(lv.qty || 0, 10);
                });
                Object.entries(zoneTotals).forEach(([zStr, qty]) => {
                    if (qty < 1500) return;
                    const pz = Number(zStr);
                    const key = `${pz.toFixed(2)}`;
                    let zone = dynamicZones.get(key);
                    if (!zone) {
                        zone = {
                            price_zone: pz,
                            side,
                            status: 'ACTIVE',
                            score: 20,
                            touches: 0,
                            absorptions: 0,
                            reloads: 0,
                            spoof_pulls: 0,
                            peak_resting_qty: qty,
                            last_touch_ms: 0,
                            last_event_ms: now,
                        };
                        dynamicZones.set(key, zone);
                    }
                    zone.last_event_ms = now;
                    if (qty > zone.peak_resting_qty) zone.peak_resting_qty = qty;

                    // Touch detection when LTP enters within 2.5 pts of zone
                    if (Math.abs(ltp - pz) <= 2.5 && (now - zone.last_touch_ms) > 15000) {
                        zone.touches += 1;
                        zone.last_touch_ms = now;
                        if ((dd.absorptionPct || 0) >= 60) zone.absorptions += 1;
                    }
                });
            };

            processLevels(bids, 'SUPPORT');
            processLevels(asks, 'RESISTANCE');

            // Apply Phase-1 reload counts to matching zones
            (p1Sum.topReloadedLevels || []).forEach(rl => {
                const pz = bucketZone(rl.price);
                const key = `${pz.toFixed(2)}`;
                const zone = dynamicZones.get(key);
                if (zone && rl.count > zone.reloads) zone.reloads = rl.count;
            });

            // Role-flip / break / decay lifecycle & composite score (0-100)
            for (const [k, z] of dynamicZones.entries()) {
                const ageMin = (now - z.last_event_ms) / 60000;
                if (ageMin > 45) {
                    z.status = 'EXPIRED';
                } else if (z.side === 'SUPPORT' && ltp < z.price_zone - 6 && z.touches >= 1) {
                    z.side = 'RESISTANCE';
                    z.status = 'FLIPPED';
                } else if (z.side === 'RESISTANCE' && ltp > z.price_zone + 6 && z.touches >= 1) {
                    z.side = 'SUPPORT';
                    z.status = 'FLIPPED';
                } else if (ageMin > 12 && z.status === 'ACTIVE') {
                    z.status = 'ACTIVE';
                }

                const sizePts = Math.min(30, Math.round((z.peak_resting_qty / 5000) * 18));
                const touchPts = Math.min(25, z.touches * 5);
                const reloadPts = Math.min(20, z.reloads * 6);
                const absPts = Math.min(20, z.absorptions * 7);
                const flipBonus = z.status === 'FLIPPED' ? 10 : 0;
                const penalty = Math.min(25, z.spoof_pulls * 5) + Math.min(20, Math.floor(ageMin / 3));
                z.score = Math.max(5, Math.min(100, sizePts + touchPts + reloadPts + absPts + flipBonus - penalty));

                if (z.status === 'EXPIRED' && dynamicZones.size > 40) {
                    dynamicZones.delete(k);
                }
            }
        }

        function getMergedRecentRows() {
            const hist = window.phase1MicroEngine?.getHistorical1mRows() || [];
            const rows = [...hist];
            const curMin = getIstMinuteStr();
            const ltp = Number(state.depthData?.ltp || getCurrentLtpNum() || 0);
            const liveRow = {
                minute_time: curMin,
                open_price: dom1mState.open ?? ltp,
                high_price: dom1mState.high ?? ltp,
                low_price: dom1mState.low ?? ltp,
                close_price: dom1mState.close ?? ltp,
                min_buy_qty: dom1mState.buyQty || 0,
                min_sell_qty: dom1mState.sellQty || 0,
                cvd: parseInt(state.cvd?.current ?? 0, 10),
                total_bid_depth: (state.depthData?.bids || []).reduce((s, lv) => s + parseInt(lv?.qty || 0, 10), 0),
                total_ask_depth: (state.depthData?.asks || []).reduce((s, lv) => s + parseInt(lv?.qty || 0, 10), 0),
            };
            const idx = rows.findIndex(r => r.minute_time === curMin);
            if (idx >= 0) rows[idx] = { ...rows[idx], ...liveRow };
            else if (ltp > 0) rows.push(liveRow);
            return rows;
        }

        function computePhase2() {
            updateDynamicZonesFromDepth();
            const rows = getMergedRecentRows();
            const recent15 = rows.slice(-15);
            const recent5 = rows.slice(-5);
            const ltp = Number(state.depthData?.ltp || getCurrentLtpNum() || 0);
            const p1Sum = window.phase1MicroEngine?.getMinuteSummary(getIstMinuteStr()) || {};
            const mtf = window.phase1MicroEngine?.getMtfConfluence() || null;

            // Active dynamic S/R zones (enforce >= 15 pt separation between top Support & top Resistance)
            const zonesArr = Array.from(dynamicZones.values()).filter(z => z.status !== 'EXPIRED');
            const supZones = zonesArr
                .filter(z => z.side === 'SUPPORT' && (ltp <= 0 || z.price_zone <= ltp + 3))
                .sort((a, b) => b.score - a.score);
            const resZones = zonesArr
                .filter(z => z.side === 'RESISTANCE' && (ltp <= 0 || z.price_zone >= ltp - 3))
                .sort((a, b) => b.score - a.score);
            let topSup = supZones[0] || null;
            let topRes = resZones[0] || null;
            if (topSup && topRes && Math.abs(topRes.price_zone - topSup.price_zone) < 15) {
                if (topSup.score >= topRes.score) {
                    const altRes = resZones.find(z => Math.abs(z.price_zone - topSup.price_zone) >= 15);
                    if (altRes) topRes = altRes;
                } else {
                    const altSup = supZones.find(z => Math.abs(topRes.price_zone - z.price_zone) >= 15);
                    if (altSup) topSup = altSup;
                }
            }

            // 1) Compute rolling range, ATR, price change, CVD change, depth median
            let priceDelta15 = 0, cvdDelta15 = 0, range15 = 0, avgAtr = 0;
            let avgDepth = 0;
            if (recent15.length >= 2) {
                const firstC = Number(recent15[0].open_price || recent15[0].close_price || ltp);
                const lastC = Number(recent15[recent15.length - 1].close_price || ltp);
                priceDelta15 = lastC - firstC;
                cvdDelta15 = Number(recent15[recent15.length - 1].cvd || 0) - Number(recent15[0].cvd || 0);

                const highs = recent15.map(r => Number(r.high_price || r.close_price || 0)).filter(v => v > 0);
                const lows = recent15.map(r => Number(r.low_price || r.close_price || 0)).filter(v => v > 0);
                if (highs.length && lows.length) {
                    range15 = Math.max(...highs) - Math.min(...lows);
                }
                const ranges = recent15.map(r => Math.max(0, Number(r.high_price || 0) - Number(r.low_price || 0)));
                avgAtr = ranges.reduce((a, b) => a + b, 0) / Math.max(1, ranges.length);
                const depths = recent15.map(r => Number(r.total_bid_depth || 0) + Number(r.total_ask_depth || 0)).filter(v => v > 0);
                if (depths.length) avgDepth = depths.reduce((a, b) => a + b, 0) / depths.length;
            }

            // 2) 3-Axis Market Regime Classifier
            let trendAxis = 'RANGE';
            if (priceDelta15 >= 12 && cvdDelta15 > 0) trendAxis = 'TREND_UP';
            else if (priceDelta15 <= -12 && cvdDelta15 < 0) trendAxis = 'TREND_DOWN';

            let volAxis = 'NORMAL_VOL';
            if (avgAtr > 0 && avgAtr <= 4.0) volAxis = 'LOW_VOL';
            else if (avgAtr >= 12.0) volAxis = 'HIGH_VOL';

            const curDepth = (state.depthData?.bids || []).reduce((s, lv) => s + parseInt(lv?.qty || 0, 10), 0)
                           + (state.depthData?.asks || []).reduce((s, lv) => s + parseInt(lv?.qty || 0, 10), 0);
            let bookAxis = 'NORMAL_BOOK';
            if (avgDepth > 0 && curDepth >= avgDepth * 1.25) bookAxis = 'THICK_BOOK';
            else if (avgDepth > 0 && curDepth <= avgDepth * 0.75) bookAxis = 'THIN_BOOK';

            const regimeLabel = `${trendAxis} | ${volAxis} | ${bookAxis}`;

            // 3) Accumulation / Distribution Phase Detector (includes passive absorption at S/R extremes)
            let adPhase = 'NEUTRAL';
            const absPct = Number(state.depthData?.absorptionPct || 0);
            const iceScore = Number(p1Sum.icebergMaxScore || 0);
            const nearSupZone = topSup && ltp > 0 && Math.abs(ltp - topSup.price_zone) <= 6;
            const nearResZone = topRes && ltp > 0 && Math.abs(ltp - topRes.price_zone) <= 6;
            const tightRange = range15 > 0 && range15 <= 22;
            if (recent15.length >= 3) {
                if (tightRange && priceDelta15 <= 4 && (cvdDelta15 > 1000 || (cvdDelta15 < -1000 && (absPct >= 55 || iceScore >= 60) && nearSupZone))) adPhase = 'ACCUMULATION';
                else if (tightRange && priceDelta15 >= -4 && (cvdDelta15 < -1000 || (cvdDelta15 > 1000 && (absPct >= 55 || iceScore >= 60) && nearResZone))) adPhase = 'DISTRIBUTION';
                else if (priceDelta15 < -5 && (cvdDelta15 > 1500 || (cvdDelta15 < -1500 && nearSupZone && iceScore >= 60)) && absPct >= 50) adPhase = 'ACCUMULATION';
                else if (priceDelta15 > 5 && (cvdDelta15 < -1500 || (cvdDelta15 > 1500 && nearResZone && iceScore >= 60)) && absPct >= 50) adPhase = 'DISTRIBUTION';
                else if (priceDelta15 >= 12 && cvdDelta15 > 500) adPhase = 'MARKUP';
                else if (priceDelta15 <= -12 && cvdDelta15 < -500) adPhase = 'MARKDOWN';
            }

            // 4) Reversal Probability Engine (0–100%)
            let bullRev = 0;
            let bearRev = 0;
            const nearSup = nearSupZone;
            const nearRes = nearResZone;

            // Absorption at S/R extreme (0-25)
            if (nearSup && absPct >= 50) bullRev += 25;
            else if (nearSup) bullRev += 12;
            if (nearRes && absPct >= 50) bearRev += 25;
            else if (nearRes) bearRev += 12;

            // CVD / price divergence OR passive absorption divergence (0-20)
            const divFlag = state.cvd?.divergence || 'NONE';
            if (divFlag === 'BULLISH' || (priceDelta15 <= -6 && cvdDelta15 > 1000) || (nearSup && cvdDelta15 <= -2000 && absPct >= 55 && Math.abs(priceDelta15) <= 6)) bullRev += 20;
            if (divFlag === 'BEARISH' || (priceDelta15 >= 6 && cvdDelta15 < -1000) || (nearRes && cvdDelta15 >= 2000 && absPct >= 55 && Math.abs(priceDelta15) <= 6)) bearRev += 20;

            // Exhaustion (shrinking recent volume near extreme) (0-20)
            if (recent5.length >= 2) {
                const prev = recent5[recent5.length - 2];
                const last = recent5[recent5.length - 1];
                const prevSell = Number(prev.min_sell_qty || 0);
                const lastSell = Number(last.min_sell_qty || 0);
                const prevBuy = Number(prev.min_buy_qty || 0);
                const lastBuy = Number(last.min_buy_qty || 0);
                if (prevSell > 2000 && lastSell < prevSell * 0.65 && priceDelta15 <= 0) bullRev += 18;
                if (prevBuy > 2000 && lastBuy < prevBuy * 0.65 && priceDelta15 >= 0) bearRev += 18;
            }

            // Opposing trap / whale sunk (0-20)
            const whaleTxt = document.getElementById('flow-whale-details')?.textContent || '';
            if (whaleTxt.includes('BEAR TRAP')) bullRev += 20;
            if (whaleTxt.includes('BULL TRAP')) bearRev += 20;

            // Opposing iceberg / reload score (0-15)
            if (iceScore >= 60) {
                if (nearSup || adPhase === 'ACCUMULATION') bullRev += 15;
                if (nearRes || adPhase === 'DISTRIBUTION') bearRev += 15;
            } else if ((p1Sum.reloadCount || 0) >= 2) {
                if (nearSup) bullRev += 10;
                if (nearRes) bearRev += 10;
            }

            bullRev = Math.min(100, Math.round(bullRev));
            bearRev = Math.min(100, Math.round(bearRev));

            // 5) Unified Market State Machine (incl. Reversal Candidates)
            let marketState = 'CONSOLIDATION';
            if (bullRev >= 65 && bullRev >= bearRev + 10) marketState = 'REVERSAL_CANDIDATE_UP';
            else if (bearRev >= 65 && bearRev >= bullRev + 10) marketState = 'REVERSAL_CANDIDATE_DOWN';
            else if (volAxis === 'LOW_VOL' && range15 > 0 && range15 <= 12) marketState = 'VOL_COMPRESSION';
            else if (trendAxis === 'TREND_UP' || (mtf?.bull_count >= 3 && priceDelta15 > 5)) marketState = 'EXPANSION_UP';
            else if (trendAxis === 'TREND_DOWN' || (mtf?.bear_count >= 3 && priceDelta15 < -5)) marketState = 'EXPANSION_DOWN';

            latestIntel = {
                market_state: marketState,
                regime_label: regimeLabel,
                ad_phase: adPhase,
                bull_rev_prob: bullRev,
                bear_rev_prob: bearRev,
                top_support: topSup ? { price: topSup.price_zone, score: topSup.score, status: topSup.status, touches: topSup.touches, reloads: topSup.reloads } : null,
                top_resistance: topRes ? { price: topRes.price_zone, score: topRes.score, status: topRes.status, touches: topRes.touches, reloads: topRes.reloads } : null,
                price_delta_15m: Number(priceDelta15.toFixed(2)),
                cvd_delta_15m: Math.round(cvdDelta15),
                range_15m: Number(range15.toFixed(2)),
                avg_atr_1m: Number(avgAtr.toFixed(2)),
            };
            return latestIntel;
        }

        function renderUi() {
            const d = computePhase2();
            const stEl = document.getElementById('p2-market-state');
            const phEl = document.getElementById('p2-ad-phase');
            const rgEl = document.getElementById('p2-regime-label');
            const bPct = document.getElementById('p2-bull-rev-pct');
            const bBar = document.getElementById('p2-bull-rev-bar');
            const rPct = document.getElementById('p2-bear-rev-pct');
            const rBar = document.getElementById('p2-bear-rev-bar');
            const supEl = document.getElementById('p2-dyn-sup');
            const resEl = document.getElementById('p2-dyn-res');

            if (stEl) {
                stEl.textContent = `STATE: ${d.market_state.replace('REVERSAL_CANDIDATE_', 'REV CAND ')}`;
                if (d.market_state === 'EXPANSION_UP' || d.market_state === 'REVERSAL_CANDIDATE_UP') {
                    stEl.className = 'px-1.5 py-0.5 rounded text-[8.5px] font-black bg-emerald-500/20 text-emerald-300 border border-emerald-500/40';
                } else if (d.market_state === 'EXPANSION_DOWN' || d.market_state === 'REVERSAL_CANDIDATE_DOWN') {
                    stEl.className = 'px-1.5 py-0.5 rounded text-[8.5px] font-black bg-rose-500/20 text-rose-300 border border-rose-500/40';
                } else if (d.market_state === 'VOL_COMPRESSION') {
                    stEl.className = 'px-1.5 py-0.5 rounded text-[8.5px] font-black bg-purple-500/20 text-purple-300 border border-purple-500/40';
                } else {
                    stEl.className = 'px-1.5 py-0.5 rounded text-[8.5px] font-black bg-slate-950 text-slate-300 border border-slate-700';
                }
            }

            if (phEl) {
                phEl.textContent = `PHASE: ${d.ad_phase}`;
                if (d.ad_phase === 'ACCUMULATION' || d.ad_phase === 'MARKUP') {
                    phEl.className = 'px-1.5 py-0.5 rounded text-[8.5px] font-black bg-cyan-500/15 text-cyan-300 border border-cyan-500/40';
                } else if (d.ad_phase === 'DISTRIBUTION' || d.ad_phase === 'MARKDOWN') {
                    phEl.className = 'px-1.5 py-0.5 rounded text-[8.5px] font-black bg-amber-500/15 text-amber-300 border border-amber-500/40';
                } else {
                    phEl.className = 'px-1.5 py-0.5 rounded text-[8.5px] font-black bg-slate-950 text-slate-400 border border-slate-800';
                }
            }

            if (rgEl) rgEl.textContent = d.regime_label;
            if (bPct) bPct.textContent = `${d.bull_rev_prob}%`;
            if (bBar) bBar.style.width = `${d.bull_rev_prob}%`;
            if (rPct) rPct.textContent = `${d.bear_rev_prob}%`;
            if (rBar) rBar.style.width = `${d.bear_rev_prob}%`;

            if (supEl) {
                supEl.textContent = d.top_support
                    ? `₹${d.top_support.price.toFixed(0)} (${d.top_support.score}${d.top_support.status === 'FLIPPED' ? '↺' : ''})`
                    : '--';
            }
            if (resEl) {
                resEl.textContent = d.top_resistance
                    ? `₹${d.top_resistance.price.toFixed(0)} (${d.top_resistance.score}${d.top_resistance.status === 'FLIPPED' ? '↺' : ''})`
                    : '--';
            }
        }

        async function loadDynamicLevelsFromDb() {
            try {
                const sym = state.symbol || 'NIFTY';
                const dt = state.workingDate;
                const res = await fetch(`/api/order-flow/dynamic-levels?symbol=${encodeURIComponent(sym)}&date=${encodeURIComponent(dt)}`);
                const json = await res.json();
                if (json && Array.isArray(json.levels)) {
                    json.levels.forEach(lv => {
                        const pz = Number(lv.price_zone || 0);
                        if (pz <= 0) return;
                        dynamicZones.set(pz.toFixed(2), {
                            price_zone: pz,
                            side: lv.side || 'SUPPORT',
                            status: lv.status || 'ACTIVE',
                            score: parseInt(lv.score || 0, 10),
                            touches: parseInt(lv.touches || 0, 10),
                            absorptions: parseInt(lv.absorptions || 0, 10),
                            reloads: parseInt(lv.reloads || 0, 10),
                            spoof_pulls: parseInt(lv.spoof_pulls || 0, 10),
                            peak_resting_qty: parseInt(lv.peak_resting_qty || 0, 10),
                            last_touch_ms: 0,
                            last_event_ms: Date.now(),
                        });
                    });
                }
            } catch (_) {}
            renderUi();
        }

        async function syncDynamicLevelsToDb() {
            // Single source of truth: headless daemon persists order_flow_dynamic_levels (no browser duplicate writes)
            return;
        }

        setTimeout(loadDynamicLevelsFromDb, 3000);
        setInterval(renderUi, 4000);
        setInterval(syncDynamicLevelsToDb, 30000);

        return {
            getLatestIntel() {
                return computePhase2();
            },
        };
    })();

    // ════════════════════════════════════════════════════════════════════════
    // PHASE-3/4: TIME × PRICE LIQUIDITY HEATMAP & REPLAY PLAYBACK ENGINE
    // ════════════════════════════════════════════════════════════════════════
    window.phase3HeatmapReplayEngine = (() => {
        const frames = [];            // { ts, label, ltp, bids, asks } (1 slot per minute from 09:15 → now)
        const MAX_LIVE_FRAMES = 420;  // Full trading day (09:15–15:45 = 391 mins)
        let viewMode = 'fit';         // 'fit' | 'scroll'
        let userScrolledHeatmap = false;
        let lastPushMs = 0;

        // Replay state
        let replayRows = [];
        let replayIdx = 0;
        let replayPlaying = false;
        let replaySpeed = 1;
        let replayTimer = null;
        let isReplaying = false;
        let origIsHistorical = false;

        function pushLiveFrame(bids, asks, ltp) {
            if (isReplaying) return;
            const now = Date.now();
            if ((now - lastPushMs) < 2000) return; // throttle updates to 1 / 2s
            const p = Number(ltp || 0);
            if (p <= 0 || (!bids?.length && !asks?.length)) return;
            lastPushMs = now;

            const minLabel = getIstMinuteStr();
            if (minLabel < '09:15' || minLabel > '15:45') return;
            const frame = {
                ts: now,
                label: minLabel,
                ltp: p,
                bids: (bids || []).slice(0, 30).map(lv => ({ price: Number(lv.price), qty: parseInt(lv.qty || 0, 10) })),
                asks: (asks || []).slice(0, 30).map(lv => ({ price: Number(lv.price), qty: parseInt(lv.qty || 0, 10) })),
            };
            // Update current minute in-place so earlier 09:15+ session history is NEVER evicted!
            const last = frames[frames.length - 1];
            if (last && last.label === minLabel) {
                frames[frames.length - 1] = frame;
            } else {
                frames.push(frame);
                while (frames.length > MAX_LIVE_FRAMES) frames.shift();
            }
            drawHeatmap();
        }

        function seedFromHistorical1m(rows) {
            if (!Array.isArray(rows) || !rows.length || isReplaying) return;
            const valid = rows.filter(r => {
                const mt = String(r.minute_time || '').slice(0, 5);
                return mt >= '09:15' && mt <= '15:45'
                    && Number(r.ltp || 0) > 0
                    && ((Array.isArray(r.bids_30_json) && r.bids_30_json.length > 0) || (Array.isArray(r.asks_30_json) && r.asks_30_json.length > 0));
            });
            if (!valid.length) return;
            frames.length = 0;
            valid.slice(-MAX_LIVE_FRAMES).forEach(r => {
                frames.push({
                    ts: 0,
                    label: String(r.minute_time || '').slice(0, 5),
                    ltp: Number(r.ltp || 0),
                    bids: Array.isArray(r.bids_30_json) ? r.bids_30_json : [],
                    asks: Array.isArray(r.asks_30_json) ? r.asks_30_json : [],
                });
            });
            drawHeatmap();
        }

        let zoomMinutes = 30;     // 15, 30, 60, or 0 (Full day)
        let wallsOnly = true;     // Dim tiny noise levels so real resting walls stand out
        let hoverIdx = -1;
        let lastDrawnSlice = [];

        function getVisibleSlice(allSrc, cursorIdx) {
            if (!allSrc.length) return { slice: [], offset: 0 };
            if (zoomMinutes <= 0 || allSrc.length <= zoomMinutes) {
                return { slice: allSrc, offset: 0 };
            }
            if (isReplaying && cursorIdx >= 0) {
                // Keep replay cursor ~70% across window so trader sees context + upcoming levels
                const back = Math.round(zoomMinutes * 0.70);
                let start = Math.max(0, cursorIdx - back);
                let end = start + zoomMinutes;
                if (end > allSrc.length) {
                    end = allSrc.length;
                    start = Math.max(0, end - zoomMinutes);
                }
                return { slice: allSrc.slice(start, end), offset: start };
            }
            const start = Math.max(0, allSrc.length - zoomMinutes);
            return { slice: allSrc.slice(start), offset: start };
        }

        function drawHeatmap(highlightIdx = -1) {
            const canvas = document.getElementById('p3-liquidity-heatmap-canvas');
            const emptyEl = document.getElementById('p3-heatmap-empty');
            const metaEl = document.getElementById('p3-heatmap-meta');
            if (!canvas) return;

            const allSrc = isReplaying ? replayRows.map(r => ({
                label: String(r.minute_time || '').slice(0, 5),
                ltp: Number(r.ltp || 0),
                bids: Array.isArray(r.bids_30_json) ? r.bids_30_json : [],
                asks: Array.isArray(r.asks_30_json) ? r.asks_30_json : [],
            })) : frames;

            const activeIdx = highlightIdx >= 0 ? highlightIdx : (isReplaying ? replayIdx : -1);
            const { slice: src, offset } = getVisibleSlice(allSrc, activeIdx);
            lastDrawnSlice = src;

            if (metaEl) {
                const zoomLbl = zoomMinutes > 0 ? `${zoomMinutes}m` : 'Full';
                metaEl.textContent = isReplaying
                    ? `REPLAY ${replayIdx + 1}/${allSrc.length} · ${zoomLbl}`
                    : `${src.length} frames · ${zoomLbl}`;
            }

            if (!src.length) {
                if (emptyEl) emptyEl.classList.remove('hidden');
                return;
            }
            if (emptyEl) emptyEl.classList.add('hidden');

            const dpr = window.devicePixelRatio || 1;
            const wrap = document.getElementById('p3-heatmap-scroll-wrap') || canvas.parentElement;
            const wrapRect = wrap ? wrap.getBoundingClientRect() : canvas.getBoundingClientRect();
            const minW = Math.max(120, Math.floor(wrapRect.width));
            const targetW = (viewMode === 'scroll') ? Math.max(minW, src.length * 14 + 52) : minW;
            const w = targetW;
            const h = Math.max(80, Math.floor(wrapRect.height));
            canvas.style.width = `${w}px`;
            if (canvas.width !== Math.round(w * dpr) || canvas.height !== Math.round(h * dpr)) {
                canvas.width = Math.round(w * dpr);
                canvas.height = Math.round(h * dpr);
            }
            if (wrap) {
                if (viewMode === 'scroll') {
                    wrap.classList.remove('overflow-x-hidden');
                    wrap.classList.add('overflow-x-auto');
                    if (!userScrolledHeatmap) {
                        wrap.scrollLeft = wrap.scrollWidth;
                    }
                } else {
                    wrap.classList.add('overflow-x-hidden');
                    wrap.classList.remove('overflow-x-auto');
                    wrap.scrollLeft = 0;
                }
            }
            const ctx = canvas.getContext('2d');
            if (!ctx) return;
            ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
            ctx.clearRect(0, 0, w, h);

            const padL = 44;
            const padR = 8;
            const padT = 8;
            const padB = 16;
            const plotW = Math.max(40, w - padL - padR);
            const plotH = Math.max(30, h - padT - padB);

            // Compute robust price range & max qty (ignore outlier quotes > ±80 pts from each frame's LTP)
            let minP = Infinity, maxP = -Infinity, maxQ = 100;
            const OUTLIER_BAND = zoomMinutes > 0 ? 45 : 100;
            const allQtys = [];
            src.forEach(f => {
                const fltp = f.ltp > 0 ? f.ltp : 0;
                if (fltp > 0) {
                    if (fltp < minP) minP = fltp;
                    if (fltp > maxP) maxP = fltp;
                }
                (f.bids || []).forEach(lv => {
                    const p = Number(lv.price || 0);
                    const q = parseInt(lv.qty || 0, 10);
                    if (p <= 0 || q <= 0 || (fltp > 0 && Math.abs(p - fltp) > OUTLIER_BAND)) return;
                    if (p < minP) minP = p;
                    if (p > maxP) maxP = p;
                    if (q > maxQ) maxQ = q;
                    allQtys.push(q);
                });
                (f.asks || []).forEach(lv => {
                    const p = Number(lv.price || 0);
                    const q = parseInt(lv.qty || 0, 10);
                    if (p <= 0 || q <= 0 || (fltp > 0 && Math.abs(p - fltp) > OUTLIER_BAND)) return;
                    if (p < minP) minP = p;
                    if (p > maxP) maxP = p;
                    if (q > maxQ) maxQ = q;
                    allQtys.push(q);
                });
            });

            if (!isFinite(minP) || !isFinite(maxP) || maxP <= minP) {
                minP = (src[src.length - 1].ltp || 25000) - 10;
                maxP = minP + 20;
            }
            const pad = Math.max(2, (maxP - minP) * 0.10);
            minP -= pad;
            maxP += pad;
            const pSpan = maxP - minP;
            const colW = plotW / Math.max(1, src.length);
            const toY = (p) => padT + plotH - (((p - minP) / pSpan) * plotH);
            const toX = (i) => padL + (i * colW);

            // Threshold for Walls Only mode (~75th percentile of resting sizes in window)
            let wallMinQ = 0;
            if (wallsOnly && allQtys.length > 10) {
                allQtys.sort((a, b) => a - b);
                wallMinQ = allQtys[Math.floor(allQtys.length * 0.72)] || 0;
            }

            // Subtle horizontal price grid + left price ticks
            ctx.strokeStyle = 'rgba(51, 65, 85, 0.35)';
            ctx.lineWidth = 1;
            ctx.font = 'bold 8.5px monospace';
            ctx.fillStyle = 'rgba(148, 163, 184, 0.9)';
            ctx.textAlign = 'right';
            const ticks = 4;
            for (let t = 0; t <= ticks; t++) {
                const frac = t / ticks;
                const price = minP + (pSpan * frac);
                const y = toY(price);
                ctx.beginPath();
                ctx.moveTo(padL, y);
                ctx.lineTo(padL + plotW, y);
                ctx.stroke();
                ctx.fillText(price.toFixed(0), padL - 4, Math.min(h - padB, Math.max(padT + 6, y + 3)));
            }

            // Draw resting liquidity heatmap cells
            const cellH = Math.max(2.5, Math.min(8, plotH / Math.max(12, pSpan / 1.5)));
            src.forEach((f, idx) => {
                const x = toX(idx);
                const fltp = f.ltp > 0 ? f.ltp : 0;
                const drawLevels = (arr, isBid) => {
                    (arr || []).forEach(lv => {
                        const p = Number(lv.price || 0);
                        const q = parseInt(lv.qty || 0, 10);
                        if (p <= 0 || q <= 0 || (fltp > 0 && Math.abs(p - fltp) > OUTLIER_BAND)) return;
                        if (wallsOnly && q < wallMinQ) return;
                        const norm = Math.min(1, q / Math.max(1, maxQ));
                        const alpha = wallsOnly
                            ? Math.min(0.96, 0.25 + Math.pow(norm, 0.5) * 0.72)
                            : Math.min(0.90, 0.08 + Math.pow(norm, 0.55) * 0.80);
                        const isHeavy = norm >= 0.65;
                        if (isBid) {
                            ctx.fillStyle = isHeavy
                                ? `rgba(52, 211, 153, ${alpha.toFixed(2)})`
                                : `rgba(16, 185, 129, ${alpha.toFixed(2)})`;
                        } else {
                            ctx.fillStyle = isHeavy
                                ? `rgba(251, 113, 133, ${alpha.toFixed(2)})`
                                : `rgba(244, 63, 94, ${alpha.toFixed(2)})`;
                        }
                        ctx.fillRect(x, toY(p) - cellH / 2, Math.max(1.8, colW + 0.35), cellH);
                    });
                };
                drawLevels(f.bids, true);
                drawLevels(f.asks, false);
            });

            // Horizontal dashed Dynamic Support & Resistance lines (from Phase-2)
            const p2 = window.phase2IntelEngine?.getLatestIntel?.() || null;
            const drawSrLine = (levelObj, color, lbl) => {
                if (!levelObj || !levelObj.price) return;
                const p = Number(levelObj.price);
                if (p < minP || p > maxP) return;
                const y = toY(p);
                ctx.save();
                ctx.strokeStyle = color;
                ctx.lineWidth = 1.25;
                ctx.setLineDash([4, 3]);
                ctx.beginPath();
                ctx.moveTo(padL, y);
                ctx.lineTo(padL + plotW, y);
                ctx.stroke();
                ctx.setLineDash([]);
                ctx.font = 'bold 8px monospace';
                ctx.fillStyle = color;
                ctx.textAlign = 'right';
                ctx.fillText(`${lbl} ${p.toFixed(0)}`, padL + plotW - 3, Math.max(padT + 8, y - 3));
                ctx.restore();
            };
            drawSrLine(p2?.top_support, '#34d399', 'SUP');
            drawSrLine(p2?.top_resistance, '#fb7185', 'RES');

            // Draw gold LTP line overlay
            ctx.strokeStyle = '#fbbf24';
            ctx.lineWidth = 1.8;
            ctx.beginPath();
            let started = false;
            src.forEach((f, idx) => {
                if (f.ltp <= 0) return;
                const x = toX(idx) + (colW / 2);
                const y = toY(f.ltp);
                if (!started) { ctx.moveTo(x, y); started = true; }
                else ctx.lineTo(x, y);
            });
            ctx.stroke();

            // Draw replay cursor line
            if (isReplaying && activeIdx >= offset && activeIdx < offset + src.length) {
                const cx = toX(activeIdx - offset) + (colW / 2);
                ctx.strokeStyle = '#22d3ee';
                ctx.lineWidth = 1.5;
                ctx.beginPath();
                ctx.moveTo(cx, padT);
                ctx.lineTo(cx, padT + plotH);
                ctx.stroke();
            }

            // Draw hover crosshair line
            if (hoverIdx >= 0 && hoverIdx < src.length) {
                const hx = toX(hoverIdx) + (colW / 2);
                ctx.strokeStyle = 'rgba(226, 232, 240, 0.55)';
                ctx.lineWidth = 1;
                ctx.setLineDash([2, 2]);
                ctx.beginPath();
                ctx.moveTo(hx, padT);
                ctx.lineTo(hx, padT + plotH);
                ctx.stroke();
                ctx.setLineDash([]);
            }

            // Bottom time axis labels
            ctx.font = 'bold 8px monospace';
            ctx.fillStyle = 'rgba(148, 163, 184, 0.85)';
            ctx.textAlign = 'center';
            const timeSteps = Math.min(8, Math.max(2, Math.floor(plotW / 75)));
            for (let s = 0; s <= timeSteps; s++) {
                const idx = Math.min(src.length - 1, Math.round((s / timeSteps) * (src.length - 1)));
                const lbl = src[idx]?.label || '';
                if (!lbl) continue;
                const x = toX(idx) + (colW / 2);
                ctx.fillText(lbl, Math.min(w - 18, Math.max(padL + 14, x)), h - 4);
            }
        }

        function bindHover() {
            const canvas = document.getElementById('p3-liquidity-heatmap-canvas');
            const tip = document.getElementById('p3-heatmap-tooltip');
            if (!canvas || !tip || canvas.dataset.hoverBound) return;
            canvas.dataset.hoverBound = '1';

            const wrap = document.getElementById('p3-heatmap-scroll-wrap');
            if (wrap && !wrap.dataset.scrollBound) {
                wrap.dataset.scrollBound = '1';
                wrap.addEventListener('scroll', () => {
                    if (viewMode === 'scroll') {
                        const nearEnd = (wrap.scrollWidth - wrap.clientWidth - wrap.scrollLeft) < 30;
                        userScrolledHeatmap = !nearEnd;
                    }
                });
            }

            canvas.addEventListener('mousemove', (e) => {
                if (!lastDrawnSlice.length) { tip.classList.add('hidden'); return; }
                const rect = canvas.getBoundingClientRect();
                const padL = 44, padR = 8;
                const plotW = Math.max(40, rect.width - padL - padR);
                const relX = e.clientX - rect.left - padL;
                if (relX < 0 || relX > plotW) {
                    hoverIdx = -1;
                    tip.classList.add('hidden');
                    drawHeatmap();
                    return;
                }
                const idx = Math.max(0, Math.min(lastDrawnSlice.length - 1, Math.floor((relX / plotW) * lastDrawnSlice.length)));
                hoverIdx = idx;
                const f = lastDrawnSlice[idx];
                const topBid = [...(f.bids || [])].sort((a, b) => (b.qty || 0) - (a.qty || 0))[0];
                const topAsk = [...(f.asks || [])].sort((a, b) => (b.qty || 0) - (a.qty || 0))[0];
                const bTxt = topBid ? `B:${Number(topBid.price).toFixed(0)}×${Number(topBid.qty).toLocaleString()}` : 'B:--';
                const aTxt = topAsk ? `A:${Number(topAsk.price).toFixed(0)}×${Number(topAsk.qty).toLocaleString()}` : 'A:--';
                tip.innerHTML = `<span class="text-cyan-300 font-bold">${f.label}</span> · <span class="text-amber-300 font-bold">₹${Number(f.ltp || 0).toFixed(1)}</span> · <span class="text-emerald-300">${bTxt}</span> · <span class="text-rose-300">${aTxt}</span>`;
                tip.classList.remove('hidden');
                drawHeatmap();
            });
            canvas.addEventListener('mouseleave', () => {
                hoverIdx = -1;
                tip.classList.add('hidden');
                drawHeatmap();
            });
        }

        function setViewMode(mode) {
            viewMode = (mode === 'scroll') ? 'scroll' : 'fit';
            if (viewMode === 'scroll') {
                userScrolledHeatmap = false;
                // In scroll mode, default to full day so user can scroll smoothly from 09:15 → now
                if (zoomMinutes > 0) setZoom(0);
            }
            const sBtn = document.getElementById('p3-mode-scroll-btn');
            const fBtn = document.getElementById('p3-mode-fit-btn');
            if (sBtn) sBtn.className = viewMode === 'scroll'
                ? 'px-1.5 py-0.2 rounded bg-cyan-500/25 text-cyan-300 border border-cyan-500/40 cursor-pointer'
                : 'px-1.5 py-0.2 rounded text-slate-400 hover:text-white cursor-pointer';
            if (fBtn) fBtn.className = viewMode === 'fit'
                ? 'px-1.5 py-0.2 rounded bg-emerald-500/25 text-emerald-300 border border-emerald-500/40 cursor-pointer'
                : 'px-1.5 py-0.2 rounded text-slate-400 hover:text-white cursor-pointer';
            drawHeatmap();
        }

        function setZoom(mins) {
            zoomMinutes = parseInt(mins || '0', 10);
            document.querySelectorAll('.p3-zoom-btn').forEach(btn => {
                const active = parseInt(btn.dataset.zoom || '-1', 10) === zoomMinutes;
                btn.className = active
                    ? 'p3-zoom-btn px-1.5 py-0.2 rounded bg-amber-500/25 text-amber-300 border border-amber-500/40 cursor-pointer'
                    : 'p3-zoom-btn px-1.5 py-0.2 rounded text-slate-400 hover:text-white cursor-pointer';
            });
            drawHeatmap();
        }

        function toggleWallsOnly() {
            wallsOnly = !wallsOnly;
            const btn = document.getElementById('p3-walls-only-btn');
            if (btn) {
                btn.textContent = wallsOnly ? '🧱 Walls: ON' : '🧱 Walls: ALL';
                btn.className = wallsOnly
                    ? 'px-1.5 py-0.5 rounded bg-cyan-500/15 hover:bg-cyan-500/25 text-cyan-300 border border-cyan-500/40 text-[8.5px] font-mono font-bold cursor-pointer'
                    : 'px-1.5 py-0.5 rounded bg-slate-950 hover:bg-slate-800 text-slate-400 border border-slate-700 text-[8.5px] font-mono font-bold cursor-pointer';
            }
            drawHeatmap();
        }

        setTimeout(bindHover, 800);
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                const sec = document.getElementById('phase3-heatmap-replay-section');
                if (sec && sec.dataset.fullscreen === '1' && window.phase3HeatmapReplayEngine) {
                    window.phase3HeatmapReplayEngine.toggleFullscreen();
                }
            }
        });
        window.addEventListener('resize', () => {
            if (document.getElementById('p3-liquidity-heatmap-canvas')) {
                drawHeatmap();
            }
        });

        function applyReplayFrame(idx) {
            if (!replayRows.length) return;
            replayIdx = Math.max(0, Math.min(replayRows.length - 1, idx));
            const r = replayRows[replayIdx];
            const bids = Array.isArray(r.bids_30_json) ? r.bids_30_json : [];
            const asks = Array.isArray(r.asks_30_json) ? r.asks_30_json : [];
            const ltp = Number(r.ltp || 0);
            const atp = Number(r.atp || 0);
            const vtt = parseInt(r.vtt || 0, 10);
            const tbq = parseInt(r.tbq || 0, 10);
            const tsq = parseInt(r.tsq || 0, 10);

            if (typeof applyNewDepthState === 'function') {
                applyNewDepthState(bids, asks, ltp, atp, vtt, tbq, tsq);
            }
            if (typeof renderDOM === 'function') {
                renderDOM();
            }

            const clk = document.getElementById('p3-replay-clock');
            if (clk) clk.textContent = `${String(r.minute_time || '--:--').slice(0, 5)} (${replayIdx + 1}/${replayRows.length})`;
            const scrub = document.getElementById('p3-replay-scrubber');
            if (scrub) scrub.value = String(replayIdx);
            drawHeatmap(replayIdx);
        }

        async function loadReplayFrames() {
            const sym = state.symbol || 'NIFTY';
            const dt = state.workingDate;
            try {
                const res = await fetch(`/api/order-flow/dom-snapshots-1m?symbol=${encodeURIComponent(sym)}&date=${encodeURIComponent(dt)}`);
                const json = await res.json();
                const rows = Array.isArray(json?.snapshots)
                    ? json.snapshots.filter(r => {
                        const mt = String(r.minute_time || '').slice(0, 5);
                        return mt >= '09:15' && mt <= '15:45' && Number(r.ltp || 0) > 0;
                    })
                    : [];
                if (!rows.length) {
                    const clk = document.getElementById('p3-replay-clock');
                    if (clk) clk.textContent = 'No frames';
                    return;
                }
                if (!isReplaying) origIsHistorical = !!state.isHistorical;
                isReplaying = true;
                state.isHistorical = true; // prevent replay from writing to live DB
                replayRows = rows;
                replayIdx = 0;

                const scrub = document.getElementById('p3-replay-scrubber');
                if (scrub) { scrub.max = String(Math.max(0, rows.length - 1)); scrub.value = '0'; }
                const exitBtn = document.getElementById('p3-replay-exit-btn');
                if (exitBtn) exitBtn.classList.remove('hidden');

                applyReplayFrame(0);
            } catch (_) {}
        }

        function stopTimer() {
            if (replayTimer) { clearInterval(replayTimer); replayTimer = null; }
            replayPlaying = false;
            const btn = document.getElementById('p3-replay-play-btn');
            if (btn) btn.textContent = '▶ Play';
        }

        function startTimer() {
            stopTimer();
            if (!replayRows.length) return;
            replayPlaying = true;
            const btn = document.getElementById('p3-replay-play-btn');
            if (btn) btn.textContent = '⏸ Pause';
            const intervalMs = Math.max(120, Math.round(1000 / Math.max(1, replaySpeed)));
            replayTimer = setInterval(() => {
                if (replayIdx >= replayRows.length - 1) {
                    stopTimer();
                    return;
                }
                applyReplayFrame(replayIdx + 1);
            }, intervalMs);
        }

        function togglePlay() {
            if (!replayRows.length) {
                loadReplayFrames().then(() => {
                    if (replayRows.length) startTimer();
                });
                return;
            }
            if (replayPlaying) stopTimer();
            else startTimer();
        }

        function step(delta) {
            if (!replayRows.length) return;
            stopTimer();
            applyReplayFrame(replayIdx + delta);
        }

        function scrub(val) {
            if (!replayRows.length) return;
            stopTimer();
            applyReplayFrame(parseInt(val || '0', 10));
        }

        function setSpeed(val) {
            replaySpeed = Math.max(1, parseInt(val || '1', 10));
            if (replayPlaying) startTimer();
        }

        function exitReplay() {
            stopTimer();
            isReplaying = false;
            state.isHistorical = origIsHistorical;
            replayRows = [];
            const exitBtn = document.getElementById('p3-replay-exit-btn');
            if (exitBtn) exitBtn.classList.add('hidden');
            const clk = document.getElementById('p3-replay-clock');
            if (clk) clk.textContent = '--:--';
            drawHeatmap();
        }

        // Seed heatmap from Phase-1 loaded 1m snapshots once ready
        setTimeout(() => {
            const rows = window.phase1MicroEngine?.getHistorical1mRows?.() || [];
            if (rows.length) seedFromHistorical1m(rows);
        }, 4000);

        return {
            pushLiveFrame,
            seedFromHistorical1m,
            drawHeatmap,
            loadReplayFrames,
            togglePlay,
            step,
            scrub,
            setSpeed,
            exitReplay,
            toggleReplayToolbar() {
                const tb = document.getElementById('p3-replay-toolbar');
                if (tb) tb.classList.toggle('hidden');
            },
            setZoom,
            setViewMode,
            toggleWallsOnly,
            toggleFullscreen() {
                const sec = document.getElementById('phase3-heatmap-replay-section');
                const wrap = document.getElementById('p3-heatmap-wrap');
                const btn = document.getElementById('p3-heatmap-fullscreen-btn');
                if (!sec || !wrap) return;
                const isFs = sec.dataset.fullscreen === '1';
                if (!isFs) {
                    sec.dataset.fullscreen = '1';
                    sec.className = 'fixed inset-0 z-[9990] bg-slate-950/98 p-3 flex flex-col gap-2 shadow-2xl';
                    wrap.className = 'relative w-full flex-1 min-h-[260px] rounded-lg bg-slate-950 border border-slate-800 overflow-hidden';
                    if (btn) { btn.textContent = '✕ Close'; btn.title = 'Exit Fullscreen (Esc)'; }
                    document.body.style.overflow = 'hidden';
                } else {
                    sec.dataset.fullscreen = '0';
                    sec.className = 'bg-slate-900 border border-slate-800 rounded-xl p-2 shadow-xl space-y-1.5';
                    wrap.className = 'relative w-full h-40 rounded-lg bg-slate-950 border border-slate-800 overflow-hidden';
                    if (btn) { btn.textContent = '⛶'; btn.title = 'Toggle Fullscreen Heatmap (Esc to close)'; }
                    document.body.style.overflow = '';
                }
                setTimeout(() => drawHeatmap(), 30);
            },
        };
    })();

    // ════════════════════════════════════════════════════════════════════════
    // PREDICTIVE ALERT ENGINE (Adjustable Strictness, Sound, Toast, Browser Notify, DB Log)
    // ════════════════════════════════════════════════════════════════════════
    window.phaseAlertEngine = (() => {
        const STORAGE_KEY = 'dom_predictive_alerts_v1';
        const PRESETS = {
            normal: { minRevProb: 58, minIcebergScore: 60, minSweepLevels: 3, minReloads: 2, minMtfAlign: 3, cooldownSec: 60 },
            strict: { minRevProb: 70, minIcebergScore: 72, minSweepLevels: 4, minReloads: 4, minMtfAlign: 4, cooldownSec: 120 },
            ultra:  { minRevProb: 80, minIcebergScore: 82, minSweepLevels: 5, minReloads: 6, minMtfAlign: 4, cooldownSec: 180 },
        };
        const DEFAULTS = {
            enabled: true,
            soundEnabled: true,
            browserNotify: false,
            cooldownSec: 90,
            enableRevAlert: true,
            minRevProb: 62,
            enableIcebergAlert: true,
            minIcebergScore: 70,
            enableSweepAlert: true,
            minSweepLevels: 3,
            enableReloadAlert: true,
            minReloads: 3,
            enableMtfAlert: true,
            minMtfAlign: 4,
            enablePhaseAlert: true,
        };

        let cfg = { ...DEFAULTS };
        try {
            const saved = JSON.parse(localStorage.getItem(STORAGE_KEY) || '{}');
            if (saved && typeof saved === 'object') cfg = { ...DEFAULTS, ...saved };
        } catch (_) {}

        const cooldownMap = new Map();
        let lastAdPhase = 'NEUTRAL';
        let lastMtfDir = 'MIXED';
        let logFilter = 'ALL';

        function escapeLogHtml(str) {
            return String(str ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');
        }

        function getPredAlertLogs() {
            const all = Array.isArray(state.recentAlertEvents) ? state.recentAlertEvents : [];
            return all.filter(a => a && String(a.type || '').startsWith('PRED_'));
        }

        function renderLogDrawer() {
            const countEl = document.getElementById('p1-alert-log-count');
            const sumEl = document.getElementById('p1-log-summary-count');
            const listEl = document.getElementById('p1-alert-log-list');
            const syncEl = document.getElementById('p1-log-last-sync');
            const logs = getPredAlertLogs();
            if (countEl) countEl.textContent = String(logs.length);
            if (sumEl) sumEl.textContent = `(${logs.length})`;
            if (syncEl) syncEl.textContent = `Synced ${new Date().toLocaleTimeString('en-IN', { hour12: false })}`;
            if (!listEl) return;

            const filtered = logFilter === 'ALL'
                ? logs
                : logs.filter(a => String(a.type || '').toUpperCase().includes(logFilter));

            if (!filtered.length) {
                listEl.innerHTML = `<div class="text-center py-4 text-slate-500 text-[8.5px]">${logs.length ? 'No logs match this filter.' : 'No L2 / MTF predictive alerts logged yet today.'}</div>`;
                return;
            }

            listEl.innerHTML = filtered.slice(0, 100).map(a => {
                const side = String(a.side || 'NEUTRAL').toUpperCase();
                const borderCls = (side === 'BUY' || side === 'BID')
                    ? 'border-emerald-500/40 bg-emerald-950/25'
                    : ((side === 'SELL' || side === 'ASK')
                        ? 'border-rose-500/40 bg-rose-950/25'
                        : 'border-amber-500/35 bg-slate-900/80');
                const tagCls = (side === 'BUY' || side === 'BID')
                    ? 'bg-emerald-500/20 text-emerald-300 border-emerald-500/40'
                    : ((side === 'SELL' || side === 'ASK')
                        ? 'bg-rose-500/20 text-rose-300 border-rose-500/40'
                        : 'bg-amber-500/20 text-amber-300 border-amber-500/40');
                const shortType = String(a.type || '').replace(/^PRED_/, '');
                const priceNum = Number(a.price || 0);
                return `
                    <div class="p-1.5 rounded border ${borderCls} space-y-0.5">
                        <div class="flex items-center justify-between gap-1">
                            <div class="flex items-center gap-1 min-w-0">
                                <span class="text-slate-400 text-[8px] font-bold shrink-0">${escapeLogHtml(a.time || '--:--:--')}</span>
                                <span class="px-1 py-0 rounded border text-[7.5px] font-black uppercase shrink-0 ${tagCls}">${escapeLogHtml(shortType)}</span>
                                <span class="text-slate-100 font-bold text-[8.5px] truncate">${escapeLogHtml(a.title || '')}</span>
                            </div>
                            ${priceNum > 0 ? `<span class="text-cyan-300 font-bold text-[8px] shrink-0">₹${priceNum.toFixed(1)}</span>` : ''}
                        </div>
                        ${a.details ? `<div class="text-[8px] text-slate-300/90 font-sans leading-snug">${escapeLogHtml(a.details)}</div>` : ''}
                    </div>
                `;
            }).join('');
        }

        function setLogFilter(filter) {
            logFilter = filter || 'ALL';
            document.querySelectorAll('#p1-log-filter-bar [data-p1-filter]').forEach(btn => {
                const active = btn.getAttribute('data-p1-filter') === logFilter;
                btn.className = active
                    ? 'px-1.5 py-0.5 rounded text-[7.5px] font-bold border cursor-pointer bg-cyan-500/20 text-cyan-200 border-cyan-500/50'
                    : 'px-1.5 py-0.5 rounded text-[7.5px] font-bold border cursor-pointer bg-slate-900 text-slate-400 border-slate-700 hover:text-white';
            });
            renderLogDrawer();
        }

        function toggleLogDrawer() {
            const logDrawer = document.getElementById('p1-alert-log-drawer');
            const settingsDrawer = document.getElementById('p1-alert-settings-drawer');
            if (!logDrawer) return;
            const willOpen = logDrawer.classList.contains('hidden');
            logDrawer.classList.toggle('hidden');
            if (willOpen) {
                if (settingsDrawer) settingsDrawer.classList.add('hidden');
                renderLogDrawer();
            }
        }

        function refreshLog() {
            if (typeof window.loadPersistedAlerts === 'function') {
                window.loadPersistedAlerts().then(() => renderLogDrawer()).catch(() => renderLogDrawer());
            } else {
                renderLogDrawer();
            }
        }

        function ensureToastContainer() {
            let c = document.getElementById('p1-predictive-toast-container');
            if (!c) {
                c = document.createElement('div');
                c.id = 'p1-predictive-toast-container';
                c.className = 'fixed bottom-4 right-4 z-[9999] flex flex-col gap-2 max-w-sm pointer-events-none';
                document.body.appendChild(c);
            }
            return c;
        }

        function showToast(title, details, side = 'NEUTRAL', tag = 'SETUP') {
            const c = ensureToastContainer();
            const el = document.createElement('div');
            const colorCls = side === 'BID' || side === 'BUY'
                ? 'border-emerald-400/90 bg-emerald-950/95 text-emerald-100'
                : (side === 'ASK' || side === 'SELL'
                    ? 'border-rose-400/90 bg-rose-950/95 text-rose-100'
                    : 'border-amber-400/90 bg-slate-900/95 text-amber-100');
            el.className = `pointer-events-auto cursor-pointer rounded-xl border-2 px-3 py-2 shadow-2xl text-xs font-mono ${colorCls} transition-opacity duration-300`;
            el.innerHTML = `<div class="flex items-center justify-between gap-2"><span class="font-black text-[10px] uppercase tracking-wider">${title}</span><span class="px-1 py-0.2 rounded bg-black/30 text-[8.5px] font-bold">${tag}</span></div><div class="text-[10.5px] mt-0.5 opacity-95 font-sans">${details}</div>`;
            el.onclick = () => el.remove();
            c.appendChild(el);
            while (c.children.length > 4) c.firstChild.remove();
            setTimeout(() => {
                el.style.opacity = '0';
                setTimeout(() => el.remove(), 300);
            }, 12000);
        }

        function canFire(key) {
            const now = Date.now();
            const cdMs = Math.max(15, parseInt(cfg.cooldownSec || 90, 10)) * 1000;
            const prev = cooldownMap.get(key) || 0;
            if ((now - prev) < cdMs) return false;
            cooldownMap.set(key, now);
            return true;
        }

        function fire(type, side, title, details, price = 0, qty = 0, force = false) {
            if (!force && (!cfg.enabled || state.isHistorical)) return;
            if (!force && !canFire(`${type}_${side}`)) return;

            showToast(title, details, side, type);
            const lastEl = document.getElementById('p1-alert-last-fired');
            if (lastEl) lastEl.textContent = `Last: ${new Date().toLocaleTimeString('en-IN', { hour12: false })} · ${title}`;

            if (cfg.soundEnabled && typeof triggerStackAlertAudio === 'function') {
                const audioSide = (side === 'BUY' || side === 'BID') ? 'BID' : 'ASK';
                try { triggerStackAlertAudio(audioSide); } catch (_) {}
            }
            if (cfg.browserNotify && 'Notification' in window && Notification.permission === 'granted') {
                try { new Notification(title, { body: details }); } catch (_) {}
            }
            if (!force && typeof recordAlertEvent === 'function') {
                try {
                    recordAlertEvent({
                        type: `PRED_${type}`,
                        side,
                        price: Number(price || state.depthData?.ltp || 0),
                        quantity: parseInt(qty || 0, 10),
                        title,
                        details,
                        guidance: 'Predictive Microstructure Alert',
                    });
                } catch (_) {}
            }
            if (!force) {
                try {
                    const minStr = getIstMinuteStr();
                    const tradeDate = new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Kolkata' });
                    const dir = (side === 'BUY' || side === 'BID') ? 'BULLISH' : ((side === 'SELL' || side === 'ASK') ? 'BEARISH' : 'NEUTRAL');
                    const payload = {
                        alert_key: `OF_PRED|NIFTY|${tradeDate}|${minStr}|${type}`,
                        source: 'ORDER_FLOW_PRED',
                        alert_type: `PRED_${type}`,
                        symbol: 'NIFTY',
                        trade_date: tradeDate,
                        timeframe: '1m',
                        direction: dir,
                        badge: type,
                        title,
                        detail: details,
                        price: Number(price || state.depthData?.ltp || 0),
                        bar_time: minStr,
                        payload: { type, side, quantity: parseInt(qty || 0, 10), price: Number(price || state.depthData?.ltp || 0) },
                    };
                    if (window.UnifiedAlertLog?.record) {
                        window.UnifiedAlertLog.record(payload);
                    } else {
                        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                        fetch('/api/alerts/logs', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', ...(csrf ? { 'X-CSRF-TOKEN': csrf } : {}) },
                            body: JSON.stringify(payload),
                        }).catch(() => {});
                    }
                } catch (_) {}
            }
        }

        function evaluateTick() {
            if (!cfg.enabled || state.isHistorical) return;
            const p1 = window.phase1MicroEngine?.getMinuteSummary?.(getIstMinuteStr()) || null;
            const mtf = window.phase1MicroEngine?.getMtfConfluence?.() || null;
            const p2 = window.phase2IntelEngine?.getLatestIntel?.() || null;
            const ltp = Number(state.depthData?.ltp || getCurrentLtpNum() || 0);
            if (ltp <= 0) return;

            if (cfg.enableRevAlert && p2) {
                if (p2.bull_rev_prob >= cfg.minRevProb && p2.bull_rev_prob >= p2.bear_rev_prob + 8) {
                    fire('REV_UP', 'BUY', `▲ BULL REVERSAL COOKING (${p2.bull_rev_prob}%)`, `₹${ltp.toFixed(1)} · Phase: ${p2.ad_phase} · State: ${p2.market_state}`, ltp, p2.bull_rev_prob);
                } else if (p2.bear_rev_prob >= cfg.minRevProb && p2.bear_rev_prob >= p2.bull_rev_prob + 8) {
                    fire('REV_DN', 'SELL', `▼ BEAR REVERSAL COOKING (${p2.bear_rev_prob}%)`, `₹${ltp.toFixed(1)} · Phase: ${p2.ad_phase} · State: ${p2.market_state}`, ltp, p2.bear_rev_prob);
                }
            }

            if (cfg.enableIcebergAlert && p1 && p1.icebergMaxScore >= cfg.minIcebergScore) {
                fire('ICEBERG', 'NEUTRAL', `🧊 HIGH-PROB ICEBERG (${p1.icebergMaxScore}%)`, `Suspected hidden wall near ₹${Number(p1.icebergMaxPrice || ltp).toFixed(1)}`, p1.icebergMaxPrice || ltp, p1.icebergMaxScore);
            }

            if (cfg.enableReloadAlert && p1 && p1.reloadCount >= cfg.minReloads) {
                fire('RELOAD', 'NEUTRAL', `🛡 REPEATED RELOADS (${p1.reloadCount} in 1m)`, `Active institutional defense near ₹${ltp.toFixed(1)}`, ltp, p1.reloadCount);
            }

            if (cfg.enableMtfAlert && mtf) {
                if (mtf.bull_count >= cfg.minMtfAlign && lastMtfDir !== 'BULL') {
                    lastMtfDir = 'BULL';
                    fire('MTF_BULL', 'BUY', `🚀 MTF LOCK ${mtf.bull_count}/4 BULL`, `All timeframes aligned UP · ₹${ltp.toFixed(1)}`, ltp, mtf.bull_count);
                } else if (mtf.bear_count >= cfg.minMtfAlign && lastMtfDir !== 'BEAR') {
                    lastMtfDir = 'BEAR';
                    fire('MTF_BEAR', 'SELL', `💥 MTF LOCK ${mtf.bear_count}/4 BEAR`, `All timeframes aligned DOWN · ₹${ltp.toFixed(1)}`, ltp, mtf.bear_count);
                } else if (mtf.bull_count < cfg.minMtfAlign && mtf.bear_count < cfg.minMtfAlign) {
                    lastMtfDir = 'MIXED';
                }
            }

            if (cfg.enablePhaseAlert && p2 && p2.ad_phase && p2.ad_phase !== lastAdPhase) {
                if (p2.ad_phase === 'ACCUMULATION') {
                    fire('AD_ACCUM', 'BUY', `📦 ACCUMULATION PHASE`, `15m CVD rising on flat/soft price · ₹${ltp.toFixed(1)}`, ltp, 1);
                } else if (p2.ad_phase === 'DISTRIBUTION') {
                    fire('AD_DIST', 'SELL', `📤 DISTRIBUTION PHASE`, `15m CVD falling on flat/high price · ₹${ltp.toFixed(1)}`, ltp, 1);
                }
                lastAdPhase = p2.ad_phase;
            }
        }

        function onSweep(sweepSide, levelsCleared, displacement, price, totalQty) {
            if (!cfg.enabled || !cfg.enableSweepAlert || state.isHistorical) return;
            if (levelsCleared >= cfg.minSweepLevels) {
                fire('SWEEP', sweepSide, `⚡ ${sweepSide} SWEEP (${levelsCleared} Levels)`, `${displacement.toFixed(1)} pts cleared · ${totalQty.toLocaleString()} qty @ ₹${Number(price).toFixed(1)}`, price, totalQty);
            }
        }

        function syncUi() {
            const setChk = (id, v) => { const el = document.getElementById(id); if (el) el.checked = !!v; };
            const setNum = (id, v) => { const el = document.getElementById(id); if (el) el.value = String(v); };
            setChk('pa-enabled', cfg.enabled);
            setChk('pa-sound', cfg.soundEnabled);
            setChk('pa-notify', cfg.browserNotify);
            setNum('pa-cooldown', cfg.cooldownSec);
            setChk('pa-rev-on', cfg.enableRevAlert);
            setNum('pa-rev-min', cfg.minRevProb);
            setChk('pa-ice-on', cfg.enableIcebergAlert);
            setNum('pa-ice-min', cfg.minIcebergScore);
            setChk('pa-swp-on', cfg.enableSweepAlert);
            setNum('pa-swp-lvl', cfg.minSweepLevels);
            setChk('pa-rel-on', cfg.enableReloadAlert);
            setNum('pa-rel-min', cfg.minReloads);
            setChk('pa-mtf-on', cfg.enableMtfAlert);
            setNum('pa-mtf-min', cfg.minMtfAlign);
            setChk('pa-ph-on', cfg.enablePhaseAlert);
            const dot = document.getElementById('p1-alert-status-dot');
            if (dot) dot.className = cfg.enabled ? 'text-emerald-400' : 'text-slate-500';
        }

        function saveFromUi() {
            const getChk = (id, fb) => { const el = document.getElementById(id); return el ? el.checked : fb; };
            const getNum = (id, fb) => { const el = document.getElementById(id); const v = parseInt(el?.value || '', 10); return isNaN(v) ? fb : v; };
            cfg = {
                ...cfg,
                enabled: getChk('pa-enabled', true),
                soundEnabled: getChk('pa-sound', true),
                browserNotify: getChk('pa-notify', false),
                cooldownSec: Math.max(15, Math.min(600, getNum('pa-cooldown', 90))),
                enableRevAlert: getChk('pa-rev-on', true),
                minRevProb: Math.max(40, Math.min(95, getNum('pa-rev-min', 68))),
                enableIcebergAlert: getChk('pa-ice-on', true),
                minIcebergScore: Math.max(40, Math.min(95, getNum('pa-ice-min', 70))),
                enableSweepAlert: getChk('pa-swp-on', true),
                minSweepLevels: Math.max(2, Math.min(10, getNum('pa-swp-lvl', 3))),
                enableReloadAlert: getChk('pa-rel-on', true),
                minReloads: Math.max(1, Math.min(15, getNum('pa-rel-min', 3))),
                enableMtfAlert: getChk('pa-mtf-on', true),
                minMtfAlign: Math.max(3, Math.min(4, getNum('pa-mtf-min', 4))),
                enablePhaseAlert: getChk('pa-ph-on', true),
            };
            try { localStorage.setItem(STORAGE_KEY, JSON.stringify(cfg)); } catch (_) {}
            syncUi();
        }

        function applyPreset(name) {
            const p = PRESETS[name];
            if (!p) return;
            cfg = { ...cfg, ...p };
            try { localStorage.setItem(STORAGE_KEY, JSON.stringify(cfg)); } catch (_) {}
            syncUi();
            showToast(`Preset Applied: ${name.toUpperCase()}`, `Rev ≥${cfg.minRevProb}% · Ice ≥${cfg.minIcebergScore}% · Sweep ≥${cfg.minSweepLevels}L · CD ${cfg.cooldownSec}s`, 'NEUTRAL', 'PRESET');
        }

        function onBrowserNotifyToggle(checked) {
            if (checked && 'Notification' in window && Notification.permission === 'default') {
                Notification.requestPermission().then(() => saveFromUi()).catch(() => saveFromUi());
                return;
            }
            saveFromUi();
        }

        function toggleDrawer() {
            const d = document.getElementById('p1-alert-settings-drawer');
            const logDrawer = document.getElementById('p1-alert-log-drawer');
            if (d) {
                const willOpen = d.classList.contains('hidden');
                d.classList.toggle('hidden');
                if (willOpen && logDrawer) logDrawer.classList.add('hidden');
            }
            syncUi();
        }

        function testAlert() {
            fire('TEST', 'BUY', '🔔 TEST PREDICTIVE ALERT', `Sound + toast active (Rev ≥${cfg.minRevProb}% · Ice ≥${cfg.minIcebergScore}% · Sweep ≥${cfg.minSweepLevels}L)`, state.depthData?.ltp || 0, 1, true);
        }

        setTimeout(() => { syncUi(); renderLogDrawer(); }, 500);
        setInterval(evaluateTick, 5000);

        return {
            onSweep,
            toggleDrawer,
            toggleLogDrawer,
            setLogFilter,
            refreshLog,
            renderLogDrawer,
            saveFromUi,
            applyPreset,
            onBrowserNotifyToggle,
            testAlert,
            getConfig: () => ({ ...cfg }),
        };
    })();

    async function persist1mDomSnapshot() {
        if (state.isHistorical) return;
        const dd = state.depthData || {};
        const bids = Array.isArray(dd.bids) ? dd.bids.slice(0, 30) : [];
        const asks = Array.isArray(dd.asks) ? dd.asks.slice(0, 30) : [];
        const ltp = Number(dd.ltp || getCurrentLtpNum() || 0);
        if (ltp <= 0) return;

        // Read EXACT integer session totals from window.sessionDominanceState (never formatted DOM text!)
        const sds = window.sessionDominanceState || {};
        const cumBuy = parseInt(sds.buyQty || 0, 10) || parseCompactQty(document.getElementById('session-buy-vol')?.textContent);
        const cumSell = parseInt(sds.sellQty || 0, 10) || parseCompactQty(document.getElementById('session-sell-vol')?.textContent);
        const cumBuyTrades = parseInt(sds.buyTrades || 0, 10);
        const cumSellTrades = parseInt(sds.sellTrades || 0, 10);

        const deltaBuy = dom1mState.prevBuyQty !== null ? Math.max(0, cumBuy - dom1mState.prevBuyQty) : 0;
        const deltaSell = dom1mState.prevSellQty !== null ? Math.max(0, cumSell - dom1mState.prevSellQty) : 0;
        const deltaBuyTrades = dom1mState.prevBuyTrades !== null ? Math.max(0, cumBuyTrades - dom1mState.prevBuyTrades) : 0;
        const deltaSellTrades = dom1mState.prevSellTrades !== null ? Math.max(0, cumSellTrades - dom1mState.prevSellTrades) : 0;
        dom1mState.prevBuyQty = cumBuy;
        dom1mState.prevSellQty = cumSell;
        dom1mState.prevBuyTrades = cumBuyTrades;
        dom1mState.prevSellTrades = cumSellTrades;

        // Prefer exact in-minute accumulated print volume; fall back to delta of session totals
        const minBuy = Math.max(dom1mState.buyQty, deltaBuy);
        const minSell = Math.max(dom1mState.sellQty, deltaSell);
        const minBuyTrades = Math.max(dom1mState.buyTrades, deltaBuyTrades);
        const minSellTrades = Math.max(dom1mState.sellTrades, deltaSellTrades);

        const cleanBids = bids
            .filter(lv => lv && Number(lv.price) > 0)
            .map(lv => ({ price: parseFloat(Number(lv.price).toFixed(2)), qty: parseInt(lv.qty || 0, 10), orders: parseInt(lv.orders || 1, 10) }));
        const cleanAsks = asks
            .filter(lv => lv && Number(lv.price) > 0)
            .map(lv => ({ price: parseFloat(Number(lv.price).toFixed(2)), qty: parseInt(lv.qty || 0, 10), orders: parseInt(lv.orders || 1, 10) }));

        const totalBidDepth = cleanBids.reduce((s, lv) => s + lv.qty, 0);
        const totalAskDepth = cleanAsks.reduce((s, lv) => s + lv.qty, 0);
        const bestBid = cleanBids.length > 0 ? cleanBids[0].price : null;
        const bestAsk = cleanAsks.length > 0 ? cleanAsks[0].price : null;
        const spread = (bestBid !== null && bestAsk !== null) ? parseFloat(Math.max(0, bestAsk - bestBid).toFixed(2)) : Number(dd.spread || 0);
        const obiRatio = totalAskDepth > 0 ? parseFloat((totalBidDepth / totalAskDepth).toFixed(3)) : (totalBidDepth > 0 ? 99.0 : 1.0);

        const topBidWalls = [...cleanBids].sort((a, b) => b.qty - a.qty).slice(0, 5);
        const topAskWalls = [...cleanAsks].sort((a, b) => b.qty - a.qty).slice(0, 5);

        const minuteTime = getIstMinuteStr();
        const indexLtp = parseFloat(document.getElementById('live-nifty-spot')?.textContent?.replace(/[^0-9.]/g, '') || '0') || null;
        const p1Summary = (window.phase1MicroEngine && typeof window.phase1MicroEngine.getMinuteSummary === 'function')
            ? window.phase1MicroEngine.getMinuteSummary(minuteTime)
            : null;
        const p1Mtf = (window.phase1MicroEngine && typeof window.phase1MicroEngine.getMtfConfluence === 'function')
            ? window.phase1MicroEngine.getMtfConfluence()
            : null;
        const p2Intel = (window.phase2IntelEngine && typeof window.phase2IntelEngine.getLatestIntel === 'function')
            ? window.phase2IntelEngine.getLatestIntel()
            : null;

        const payload = {
            symbol: state.symbol || 'NIFTY',
            source: 'BROWSER',
            instrument: state.activeInstrumentKey || null,
            trade_date: state.workingDate,
            minute_time: minuteTime,
            ltp,
            index_ltp: indexLtp,
            atp: Number(dd.atp || 0) || null,
            vtt: parseInt(dd.vtt || 0, 10),
            tbq: parseInt(dd.tbq || 0, 10),
            tsq: parseInt(dd.tsq || 0, 10),
            best_bid: bestBid,
            best_ask: bestAsk,
            spread,
            micro_price: Number(dd.microPrice || 0) || null,
            mid_price: Number(dd.midPrice || 0) || null,
            open_price: dom1mState.open ?? ltp,
            high_price: dom1mState.high ?? ltp,
            low_price: dom1mState.low ?? ltp,
            close_price: dom1mState.close ?? ltp,
            cum_buy_qty: cumBuy,
            cum_sell_qty: cumSell,
            cum_net_delta: cumBuy - cumSell,
            min_buy_qty: minBuy,
            min_sell_qty: minSell,
            min_net_delta: minBuy - minSell,
            min_buy_trades: minBuyTrades,
            min_sell_trades: minSellTrades,
            min_big_buy_qty: dom1mState.bigBuyQty,
            min_big_sell_qty: dom1mState.bigSellQty,
            min_big_buy_count: dom1mState.bigBuyCount,
            min_big_sell_count: dom1mState.bigSellCount,
            min_whale_buy_qty: dom1mState.whaleBuyQty,
            min_whale_sell_qty: dom1mState.whaleSellQty,
            cvd: parseInt(state.cvd?.current ?? dd.cvd ?? 0, 10),
            total_bid_depth: totalBidDepth,
            total_ask_depth: totalAskDepth,
            obi_ratio: obiRatio,
            obi_5: calcDepthObiRatio(cleanBids, cleanAsks, 5),
            obi_10: calcDepthObiRatio(cleanBids, cleanAsks, 10),
            obi_20: calcDepthObiRatio(cleanBids, cleanAsks, 20),
            obi_30: calcDepthObiRatio(cleanBids, cleanAsks, 30),
            book_slope_ratio: Number(dd.bookSlopeRatio || 1.0),
            bid_levels_count: cleanBids.length,
            ask_levels_count: cleanAsks.length,
            top_bid_walls_json: topBidWalls,
            top_ask_walls_json: topAskWalls,
            bids_30_json: cleanBids,
            asks_30_json: cleanAsks,
            bid_stack_json: dd.bidStack || null,
            ask_stack_json: dd.askStack || null,
            iceberg_count: latestWallSignal?.icebergCount || 0,
            iceberg_max_score: p1Summary?.icebergMaxScore || 0,
            reload_events_count: p1Summary?.reloadCount || 0,
            sweep_events_count: p1Summary?.sweepCount || 0,
            spoof_count: latestWallSignal?.spoofCount || 0,
            wall_setup_signal: latestWallSignal?.code || null,
            wall_setup_price: latestWallSignal?.price || null,
            wall_setup_reason: latestWallSignal?.label || null,
            meta_json: {
                absorption_pct: Number(dd.absorptionPct || 0),
                pulled_spoof_count: parseInt(dd.pulledSpoofCount || 0, 10),
                vpoc: dd.vpoc || null,
                cvd_divergence: state.cvd?.divergence || 'NONE',
                depth_mode: state.depthMode || 'full_d30',
                phase1_summary: p1Summary,
                phase2_summary: p2Intel,
            },
            mtf_confluence_json: p1Mtf,
            market_state: p2Intel?.market_state || null,
            regime_label: p2Intel?.regime_label || null,
            ad_phase: p2Intel?.ad_phase || null,
            bull_rev_prob: p2Intel?.bull_rev_prob || 0,
            bear_rev_prob: p2Intel?.bear_rev_prob || 0,
        };

        if (window.ENABLE_BROWSER_ORDER_FLOW_DB_WRITES !== true) {
            return;
        }
        try {
            await fetch('/api/order-flow/dom-snapshot-1m', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                },
                body: JSON.stringify(payload),
            });
        } catch (_) {}
    }

    evaluateStrictWallSetups();
    setInterval(evaluateStrictWallSetups, 15000);
    setInterval(persist1mDomSnapshot, 60000);

})();
</script>
@include('components.day-regime-pill')
@endsection
