{{-- TOP-5 Δ SO FAR --}}
<div class="bg-slate-900 border border-slate-800 rounded-xl overflow-hidden">
    <div class="px-3 py-1.5 bg-slate-950 border-b border-slate-800 flex items-center justify-between text-[11px] font-black">
        <span class="text-cyan-300">TOP-5 Δ <span id="top5-time-tag" class="text-[9.5px] font-mono text-amber-300 ml-1"></span></span>
        <span id="vp-hint-mini" class="text-[9.5px] font-mono text-slate-400 truncate max-w-[110px]">--</span>
    </div>
    <div class="p-2 grid grid-cols-2 gap-2 text-[10px] font-mono">
        <div>
            <div class="text-emerald-400 font-bold mb-1">+ POSITIVE</div>
            <div id="top5-pos-list" class="space-y-0.5 text-slate-300">--</div>
        </div>
        <div>
            <div class="text-rose-400 font-bold mb-1">- NEGATIVE</div>
            <div id="top5-neg-list" class="space-y-0.5 text-slate-300">--</div>
        </div>
    </div>
</div>

{{-- BANK NIFTY 12 CONSTITUENTS WEIGHTAGE --}}
<div class="bg-slate-900 border border-slate-800 rounded-xl overflow-hidden">
    <div class="px-3 py-1.5 bg-slate-950 border-b border-slate-800 flex items-center justify-between text-[11px] font-black">
        <span class="text-indigo-300">BNF WEIGHT <span id="bnf-stk-time-tag" class="text-[9.5px] font-mono text-amber-300 ml-0.5"></span></span>
        <span id="bnf-stk-summary" class="text-[10px] font-mono text-slate-400">--</span>
    </div>
    <div class="p-2.5 space-y-2 text-[10.5px]">
        <div class="grid grid-cols-2 gap-2 font-mono">
            <div class="bg-emerald-950/30 border border-emerald-500/30 rounded-lg px-2 py-1.5">
                <div class="text-[9.5px] text-emerald-400 font-bold">UP WEIGHT</div>
                <div id="bnf-stk-up-wt" class="text-sm font-black text-emerald-300">0%</div>
                <div id="bnf-stk-up-cnt" class="text-[9.5px] text-slate-400">0 stocks</div>
            </div>
            <div class="bg-rose-950/30 border border-rose-500/30 rounded-lg px-2 py-1.5">
                <div class="text-[9.5px] text-rose-400 font-bold">DOWN WEIGHT</div>
                <div id="bnf-stk-dn-wt" class="text-sm font-black text-rose-300">0%</div>
                <div id="bnf-stk-dn-cnt" class="text-[9.5px] text-slate-400">0 stocks</div>
            </div>
        </div>
        <div id="bnf-stk-list" class="flex flex-wrap gap-1 font-mono text-[9.5px]"></div>
    </div>
</div>

{{-- OPTIONS FLOW BREADTH (ATM ± 8 CE/PE) --}}
<div class="bg-slate-900 border border-slate-800 rounded-xl overflow-hidden">
    <div class="px-3 py-1.5 bg-slate-950 border-b border-slate-800 flex items-center justify-between text-[11px] font-black">
        <span class="text-amber-300">OPT FLOW <span id="bnf-opt-time-tag" class="text-[9.5px] font-mono text-cyan-300 ml-0.5"></span></span>
        <span id="bnf-opt-atm" class="text-[10px] font-mono text-slate-400">ATM: --</span>
    </div>
    <div class="p-2.5 text-[10.5px] font-mono space-y-1.5">
        <div class="flex justify-between text-xs font-black">
            <span class="text-emerald-400">BUY: <span id="bnf-opt-buy-wt">0%</span></span>
            <span class="text-rose-400">SELL: <span id="bnf-opt-sell-wt">0%</span></span>
        </div>
        <div class="h-2 rounded-full bg-slate-950 overflow-hidden flex">
            <div id="bnf-opt-buy-bar" class="bg-emerald-500 h-full" style="width:50%"></div>
            <div id="bnf-opt-sell-bar" class="bg-rose-500 h-full" style="width:50%"></div>
        </div>
    </div>
</div>

{{-- TOP-8 OI SLOTS --}}
<div class="bg-slate-900 border border-slate-800 rounded-xl overflow-hidden">
    <div class="px-3 py-1.5 bg-slate-950 border-b border-slate-800 flex items-center justify-between text-[11px] font-black">
        <span class="text-cyan-300">TOP-8 OI SLOTS</span>
        <span id="bnf-oi-slots-time-tag" class="text-[9.5px] font-mono text-amber-300">5m</span>
    </div>
    <div class="p-2 space-y-1.5 max-h-[300px] overflow-y-auto custom-scrollbar text-[10px] font-mono">
        <div class="text-[9.5px] font-bold text-amber-300 uppercase">DAY TOP-3</div>
        <div id="bnf-oi-day-top3" class="space-y-0.5 pb-1.5 border-b border-slate-800"></div>
        <div id="bnf-oi-top8-slots" class="space-y-1"></div>
    </div>
</div>
