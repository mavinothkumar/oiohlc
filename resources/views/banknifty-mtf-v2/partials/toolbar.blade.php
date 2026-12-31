<div class="bg-slate-900 border border-indigo-500/40 rounded-xl px-2.5 py-1.5 shadow-lg">
    <div class="flex flex-wrap items-center justify-between gap-1.5 text-[11px]">
        {{-- Left: Branding + Symbol + TF + Date + Chart Type + Step --}}
        <div class="flex items-center flex-wrap gap-1.5">
            <span class="font-black text-xs bg-gradient-to-r from-indigo-400 via-amber-300 to-cyan-300 bg-clip-text text-transparent mr-0.5">
                🚀 BNF V2
            </span>
            <select id="sel-v2-symbol" onchange="switchV2Symbol(this.value)" class="bg-slate-950 border border-indigo-500/50 rounded px-1.5 py-0.5 font-bold text-indigo-200 cursor-pointer">
                <option value="BANKNIFTY" {{ $symbol === 'BANKNIFTY' ? 'selected' : '' }}>BNF</option>
                <option value="NIFTY" {{ $symbol === 'NIFTY' ? 'selected' : '' }}>NIFTY</option>
            </select>
            <select id="sel-v2-tf" onchange="loadChartData(); persistUiSettings();" class="bg-slate-950 border border-slate-700 rounded px-1.5 py-0.5 font-mono font-bold text-cyan-300 cursor-pointer">
                <option value="1m" {{ $tf === '1m' ? 'selected' : '' }}>1M</option>
                <option value="5m" {{ $tf === '5m' ? 'selected' : '' }}>5M</option>
                <option value="15m" {{ $tf === '15m' ? 'selected' : '' }}>15M</option>
            </select>
            <input type="date" id="sel-v2-date" value="{{ $selectedDate }}" max="{{ $todayDate }}" onchange="loadChartData(); persistUiSettings();" class="bg-slate-950 border border-slate-700 rounded px-1.5 py-0.5 font-mono font-bold text-amber-200 cursor-pointer">
            <select id="sel-v2-type" onchange="renderChart(); persistUiSettings();" class="bg-indigo-950 border border-indigo-400/60 rounded px-1.5 py-0.5 font-bold text-white cursor-pointer">
                <option value="split_intent" {{ ($uiSettings['chart_type'] ?? 'split_intent') === 'split_intent' ? 'selected' : '' }}>1. Split</option>
                <option value="heat" {{ ($uiSettings['chart_type'] ?? '') === 'heat' ? 'selected' : '' }}>2. Heat</option>
                <option value="candle" {{ ($uiSettings['chart_type'] ?? '') === 'candle' ? 'selected' : '' }}>3. Candle</option>
                <option value="heikin_ashi" {{ ($uiSettings['chart_type'] ?? '') === 'heikin_ashi' ? 'selected' : '' }}>4. HA</option>
                <option value="footprint" {{ ($uiSettings['chart_type'] ?? '') === 'footprint' ? 'selected' : '' }}>5. FP</option>
            </select>
            <select id="sel-v2-step" onchange="loadChartData(); persistUiSettings();" class="bg-slate-950 border border-slate-700 rounded px-1.5 py-0.5 font-mono text-slate-300 cursor-pointer" title="Footprint step">
                <option value="0" {{ (int) ($uiSettings['fp_step'] ?? 0) === 0 ? 'selected' : '' }}>Auto</option>
                <option value="5" {{ (int) ($uiSettings['fp_step'] ?? 0) === 5 ? 'selected' : '' }}>5</option>
                <option value="10" {{ (int) ($uiSettings['fp_step'] ?? 0) === 10 ? 'selected' : '' }}>10</option>
                <option value="20" {{ (int) ($uiSettings['fp_step'] ?? 0) === 20 ? 'selected' : '' }}>20</option>
                <option value="50" {{ (int) ($uiSettings['fp_step'] ?? 0) === 50 ? 'selected' : '' }}>50</option>
            </select>
        </div>

        {{-- Center: Merged Backtest Replay Controls (← Prev | Play | Next → | All) --}}
        <div class="flex items-center gap-1 font-mono text-[10.5px]">
            <span id="replay-time-badge" class="px-1.5 py-0.5 rounded bg-cyan-950/60 border border-cyan-500/50 text-cyan-300 font-black">ALL</span>
            <button type="button" onclick="stepReplay(-1)" class="px-2 py-0.5 rounded bg-slate-950 hover:bg-slate-800 border border-slate-700 text-slate-200 font-bold cursor-pointer" title="Previous Candle (Arrow Left)">◀</button>
            <button type="button" id="btn-replay-play" onclick="toggleReplayPlay()" class="px-2 py-0.5 rounded bg-sky-600 hover:bg-sky-500 text-white font-bold cursor-pointer" title="Play / Pause (Space)">▶ Play</button>
            <button type="button" onclick="stepReplay(1)" class="px-2 py-0.5 rounded bg-slate-950 hover:bg-slate-800 border border-slate-700 text-slate-200 font-bold cursor-pointer" title="Next Candle (Arrow Right)">▶</button>
            <button type="button" onclick="resetReplayToLive()" class="px-1.5 py-0.5 rounded bg-emerald-950/60 hover:bg-emerald-800 border border-emerald-500/50 text-emerald-300 font-bold cursor-pointer" title="Reset to Live / All Candles">All</button>
        </div>

        {{-- Right: Overlays, Live Poll, Sound, 30-DOM link --}}
        <div class="flex items-center flex-wrap gap-1 text-[10.5px]">
            <label class="flex items-center gap-1 px-1.5 py-0.5 rounded bg-slate-950 border border-slate-800 cursor-pointer"><input type="checkbox" id="chk-vwap" {{ ($uiSettings['show_vwap'] ?? true) ? 'checked' : '' }} onchange="renderChart(); persistUiSettings();" class="accent-fuchsia-500"><span>VWAP</span></label>
            <label class="flex items-center gap-1 px-1.5 py-0.5 rounded bg-slate-950 border border-slate-800 cursor-pointer"><input type="checkbox" id="chk-walls" {{ ($uiSettings['show_walls'] ?? true) ? 'checked' : '' }} onchange="renderChart(); persistUiSettings();" class="accent-amber-500"><span>POC</span></label>
            <label class="flex items-center gap-1 px-1.5 py-0.5 rounded bg-slate-950 border border-slate-800 cursor-pointer"><input type="checkbox" id="chk-badges" {{ ($uiSettings['show_badges'] ?? true) ? 'checked' : '' }} onchange="renderChart(); persistUiSettings();" class="accent-emerald-500"><span>A+</span></label>
            <select id="sel-v2-poll" onchange="setV2Polling(this.value); persistUiSettings();" class="bg-slate-950 border border-slate-700 rounded px-1.5 py-0.5 font-bold text-slate-300 cursor-pointer">
                <option value="0" {{ (int) ($uiSettings['poll_ms'] ?? 5000) === 0 ? 'selected' : '' }}>OFF</option>
                <option value="5000" {{ (int) ($uiSettings['poll_ms'] ?? 5000) === 5000 ? 'selected' : '' }}>5s</option>
                <option value="15000" {{ (int) ($uiSettings['poll_ms'] ?? 5000) === 15000 ? 'selected' : '' }}>15s</option>
                <option value="30000" {{ (int) ($uiSettings['poll_ms'] ?? 5000) === 30000 ? 'selected' : '' }}>30s</option>
                <option value="60000" {{ (int) ($uiSettings['poll_ms'] ?? 5000) === 60000 ? 'selected' : '' }}>60s</option>
            </select>
            <button type="button" id="btn-v2-sound" onclick="toggleV2Sound(); persistUiSettings();" class="px-1.5 py-0.5 rounded bg-slate-950 border border-emerald-500/50 text-emerald-300 font-bold cursor-pointer">{{ ($uiSettings['sound_on'] ?? true) ? '🔊' : '🔇' }}</button>
            <a href="{{ route('banknifty.alarm-settings') }}" target="_blank" class="px-1.5 py-0.5 rounded bg-amber-950/60 border border-amber-500/50 hover:border-amber-400 text-amber-200 font-bold" title="Configure Alarm Thresholds & Categories">⚙</a>
            <a href="{{ route('banknifty-order-flow-depth.index') }}" class="px-1.5 py-0.5 rounded bg-slate-950 border border-indigo-500/50 text-indigo-300 font-bold">30D</a>
        </div>
    </div>
</div>
