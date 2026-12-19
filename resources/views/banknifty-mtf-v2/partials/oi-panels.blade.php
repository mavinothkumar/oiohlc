{{-- TRENDING OI & SENTIMENT CHART --}}
<div class="bg-slate-900 border border-slate-800 rounded-xl overflow-hidden">
    <div class="px-3 py-1.5 bg-slate-950 border-b border-slate-800 flex items-center justify-between text-[11px] font-black">
        <span class="text-emerald-300">TRENDING OI</span>
        <span id="bnf-oi-trend-time-tag" class="text-[9.5px] font-mono text-amber-300">CE/PE</span>
    </div>
    <div class="p-2">
        <canvas id="bnf-oi-canvas" class="w-full h-[210px] block"></canvas>
        <div class="flex items-center justify-center gap-3 text-[9.5px] font-mono text-slate-400 mt-1">
            <span class="text-emerald-400">● PE Diff OI</span>
            <span class="text-rose-400">● CE Diff OI</span>
            <span class="text-cyan-300">● Skew %</span>
        </div>
    </div>
</div>

{{-- NET DIFF (OI SKEW) HERO + KPI CARDS --}}
<div class="bg-slate-900 border border-emerald-500/40 rounded-xl p-3 space-y-2">
    <div class="flex items-center justify-between">
        <div>
            <div class="text-[9.5px] uppercase font-bold text-slate-400">NET DIFF (OI SKEW)</div>
            <div id="bnf-oi-net-diff" class="text-lg font-black font-mono text-emerald-400">--</div>
        </div>
        <span id="bnf-oi-skew-badge" class="px-2 py-0.5 rounded border text-[10px] font-black bg-slate-950 border-slate-700 text-slate-300">--</span>
    </div>
    <div class="grid grid-cols-2 gap-1.5 text-[10px] font-mono">
        <div class="bg-slate-950 rounded px-2 py-1"><span class="text-slate-500 block">PUT OI</span><strong id="bnf-oi-put" class="text-emerald-300">--</strong></div>
        <div class="bg-slate-950 rounded px-2 py-1"><span class="text-slate-500 block">CALL OI</span><strong id="bnf-oi-call" class="text-rose-300">--</strong></div>
        <div class="bg-slate-950 rounded px-2 py-1"><span class="text-slate-500 block">PCR (OI)</span><strong id="bnf-oi-pcr" class="text-amber-300">--</strong></div>
        <div class="bg-slate-950 rounded px-2 py-1"><span class="text-slate-500 block">SPOT</span><strong id="bnf-oi-spot" class="text-white">--</strong></div>
    </div>
</div>

{{-- TOP-8 ACTIVITY (5M) OPTION FLOWS --}}
<div class="bg-slate-900 border border-slate-800 rounded-xl overflow-hidden">
    <div class="px-3 py-1.5 bg-slate-950 border-b border-slate-800 flex items-center justify-between text-[11px] font-black">
        <span class="text-amber-300">TOP-8 STRIKES</span>
        <span id="bnf-strikes-time-tag" class="text-[9.5px] font-mono text-cyan-300">ATM ±8</span>
    </div>
    <div id="bnf-top8-activity" class="p-2.5 space-y-1.5 text-[10px] font-mono">
        <div class="text-slate-500 text-center py-4">Loading strike activity...</div>
    </div>
</div>
