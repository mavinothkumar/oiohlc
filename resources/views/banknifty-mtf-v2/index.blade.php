@extends('layouts.app')

@section('title', 'Bank Nifty MTF V2 — Full Institutional Cockpit')

@push('styles')
<style>
    body { background-color: #080c15 !important; }
    .custom-scrollbar { scrollbar-width: thin; scrollbar-color: #334155 #080c15; }
    .custom-scrollbar::-webkit-scrollbar { width: 5px; height: 5px; }
    .custom-scrollbar::-webkit-scrollbar-track { background: #080c15; }
    .custom-scrollbar::-webkit-scrollbar-thumb { background: #4338ca; border-radius: 4px; }
</style>
@endpush

@section('content')
<div class="w-full px-2 py-1.5 space-y-2 text-slate-100 font-sans">

    {{-- Top Modular Toolbar --}}
    @include('banknifty-mtf-v2.partials.toolbar')

    {{-- Full 3-Column V2 Cockpit Layout (Matches Nifty MTF V2!) --}}
    <div class="grid grid-cols-1 xl:grid-cols-12 gap-2">

        {{-- COL 1: Main Fast Canvas Chart (+33% wider for 2 full days of 5m candles!) --}}
        <div class="xl:col-span-8 space-y-2">
            <div class="bg-[#0d111a] border border-slate-800 rounded-xl overflow-hidden flex flex-col">
                <div class="px-2.5 py-1.5 bg-slate-950 border-b border-slate-800 flex flex-wrap items-center justify-between gap-2 text-[10.5px] font-mono">
                    <div id="bnfv2-hover-readout" class="text-slate-300 truncate">
                        Hover any candle to inspect OHLC, Split, Delta, CVD &amp; Grade
                    </div>
                    <div class="flex items-center gap-1.5 shrink-0 text-[10px]">
                        <button type="button" id="bnfv2-ws-badge" onclick="window.connectBnfV2Manual && window.connectBnfV2Manual()" class="px-1.5 py-0.5 rounded bg-slate-900 border border-slate-700 text-slate-400 font-bold cursor-pointer" title="Optional: click to open direct Upstox WS (uses 1 of 5 account WS connections)">WS: OFF</button>
                        <span id="vp-shape-badge" class="px-1.5 py-0.5 rounded bg-amber-500/20 border border-amber-400/50 text-amber-300 font-black">VP: --</span>
                        <span id="src-badge" class="px-1.5 py-0.5 rounded bg-slate-900 border border-slate-700 text-cyan-300">--</span>
                        <span class="px-1.5 py-0.5 rounded bg-slate-900 border border-slate-700 text-amber-300">A+:<strong id="sum-aplus">0</strong></span>
                        <span class="px-1.5 py-0.5 rounded bg-slate-900 border border-slate-700 text-rose-300">T:<strong id="sum-traps">0</strong></span>
                        <span class="px-1.5 py-0.5 rounded bg-slate-900 border border-slate-700 text-emerald-300">CVD:<strong id="sum-cvd">0</strong></span>
                    </div>
                </div>
                <div class="relative w-full h-[64vh] min-h-[440px]">
                    <canvas id="bnfv2-canvas" class="w-full h-full block cursor-crosshair"></canvas>
                    <div id="bnfv2-empty" class="hidden absolute inset-0 flex flex-col items-center justify-center text-slate-500 text-sm text-center p-6">
                        <div class="text-2xl mb-2">📊</div>
                        <div class="font-bold text-slate-300">No candles found for this date</div>
                        <div class="text-xs mt-1">Try another date from the picker (e.g. 2026-12-18).</div>
                    </div>
                </div>
            </div>

            {{-- Bottom A+ / Trap / Exhaustion Alert Strip --}}
            <div class="bg-slate-900 border border-slate-800 rounded-xl overflow-hidden">
                <div class="px-3 py-1.5 bg-slate-950 border-b border-slate-800 flex items-center justify-between text-[11px] font-bold">
                    <span class="text-amber-300">⚡ A+ ABSORPTION · TRAPS · EXHAUSTION</span>
                    <span id="bnfv2-alert-count" class="text-[10px] font-mono text-slate-400">0</span>
                </div>
                <div id="bnfv2-alert-list" class="p-2 flex flex-wrap gap-1.5 max-h-[160px] overflow-y-auto custom-scrollbar text-[10.5px]">
                    <span class="text-slate-500">Loading...</span>
                </div>
            </div>
        </div>

        {{-- COL 2: Top-5 Δ So Far, BNF Stock Weightage, Options Flow Breadth & Top-8 OI Slots --}}
        <div class="xl:col-span-2 space-y-2">
            @include('banknifty-mtf-v2.partials.analytics-panels')
        </div>

        {{-- COL 3: Trending OI & Sentiment Chart, NET DIFF Skew & Top-8 Strike Activity --}}
        <div class="xl:col-span-2 space-y-2">
            @include('banknifty-mtf-v2.partials.oi-panels')
        </div>
    </div>
</div>

{{-- Centered Popup Modal for New Live A+ / Trap Alert --}}
<div id="bnfv2-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/70 backdrop-blur-sm p-4" onclick="if (event.target.id === 'bnfv2-modal') closeBnfV2Modal()">
    <div class="w-full max-w-md border-2 border-amber-400 bg-slate-950 rounded-2xl p-5 shadow-2xl text-slate-100">
        <div class="flex items-start justify-between gap-2">
            <div>
                <div id="bnfv2-modal-tag" class="text-[10px] uppercase font-black text-amber-300"></div>
                <h3 id="bnfv2-modal-title" class="text-base font-black text-white mt-0.5"></h3>
            </div>
            <button type="button" onclick="closeBnfV2Modal()" class="px-2 py-0.5 rounded bg-slate-800 hover:bg-rose-600 text-xs font-bold cursor-pointer">✕</button>
        </div>
        <p id="bnfv2-modal-reason" class="text-xs text-slate-200 mt-3 p-2.5 rounded-lg bg-slate-900 border border-slate-800"></p>
        <div class="mt-4 flex items-center justify-between">
            <span id="bnfv2-modal-cd" class="text-[10.5px] font-mono text-slate-400"></span>
            <button type="button" onclick="closeBnfV2Modal()" class="px-4 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-500 text-white text-xs font-bold cursor-pointer">Dismiss</button>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/protobufjs@7.2.6/dist/protobuf.min.js"></script>
@include('banknifty-mtf-v2.partials.chart-engine')
@endsection
