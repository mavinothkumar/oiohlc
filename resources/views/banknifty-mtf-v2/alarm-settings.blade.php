@extends('layouts.app')

@section('title', 'Bank Nifty Alarm Settings')

@push('styles')
<style>
    body { background-color: #080c15 !important; }
</style>
@endpush

@section('content')
<div class="max-w-5xl mx-auto px-4 py-5 space-y-4 text-slate-100 font-sans">

    {{-- Header --}}
    <div class="bg-slate-900 border border-indigo-500/40 rounded-xl px-5 py-4 flex flex-wrap items-center justify-between gap-3 shadow-lg">
        <div>
            <h1 class="text-lg font-black bg-gradient-to-r from-amber-300 via-indigo-300 to-cyan-300 bg-clip-text text-transparent">
                🔔 BANK NIFTY ALARM &amp; HIGHLIGHT SETTINGS
            </h1>
            <p class="text-xs text-slate-400 mt-0.5">
                Fine-tune exactly which grades, patterns, and percentage thresholds trigger sound chimes &amp; popup alerts in Bank Nifty MTF V2
            </p>
        </div>
        <div class="flex items-center gap-2 text-xs">
            <a href="{{ route('banknifty.multi.timeframe.v2') }}" class="px-3 py-1.5 rounded-lg bg-slate-950 border border-slate-700 hover:border-indigo-400 text-slate-200 font-bold">← BNF MTF V2</a>
            <button type="button" onclick="testConfiguredAlarm()" class="px-3 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-500 text-white font-bold cursor-pointer">🔔 Test Alarm</button>
        </div>
    </div>

    <form id="alarm-settings-form" onsubmit="saveAlarmSettings(event)" class="space-y-4">

        {{-- 1. Percentage Thresholds --}}
        <div class="bg-slate-900 border border-slate-800 rounded-xl p-4 space-y-3">
            <h2 class="text-xs uppercase font-black tracking-wider text-cyan-300">1. Conviction &amp; Flow Thresholds (%)</h2>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs">
                <div class="bg-slate-950 border border-slate-800 rounded-lg p-3 space-y-1.5">
                    <div class="flex items-center justify-between">
                        <label class="font-bold text-amber-300 flex items-center gap-2">
                            <input type="checkbox" name="enable_opt_flow" {{ $settings['enable_opt_flow'] ? 'checked' : '' }} class="accent-amber-500">
                            Options Flow (ATM ±8) Trigger
                        </label>
                        <span class="font-mono font-black text-white">≥ <span id="lbl-opt">{{ $settings['opt_flow_pct'] }}</span>%</span>
                    </div>
                    <input type="range" min="50" max="100" step="1" name="opt_flow_pct" value="{{ $settings['opt_flow_pct'] }}" oninput="document.getElementById('lbl-opt').textContent=this.value" class="w-full accent-amber-500">
                    <p class="text-[10.5px] text-slate-500">Triggers alarm when ATM ±8 CE/PE Buy or Sell weight hits or exceeds this % (e.g. 70%+).</p>
                </div>

                <div class="bg-slate-950 border border-slate-800 rounded-lg p-3 space-y-1.5">
                    <div class="flex items-center justify-between">
                        <label class="font-bold text-indigo-300 flex items-center gap-2">
                            <input type="checkbox" name="enable_stock_wt" {{ $settings['enable_stock_wt'] ? 'checked' : '' }} class="accent-indigo-500">
                            Bank Nifty 12-Stock Weightage Trigger
                        </label>
                        <span class="font-mono font-black text-white">≥ <span id="lbl-stk">{{ $settings['stock_weight_pct'] }}</span>%</span>
                    </div>
                    <input type="range" min="50" max="100" step="1" name="stock_weight_pct" value="{{ $settings['stock_weight_pct'] }}" oninput="document.getElementById('lbl-stk').textContent=this.value" class="w-full accent-indigo-500">
                    <p class="text-[10.5px] text-slate-500">Triggers alarm when Up or Down stock weightage hits or exceeds this % (e.g. 80%+).</p>
                </div>

                <div class="bg-slate-950 border border-slate-800 rounded-lg p-3 space-y-1.5">
                    <div class="flex items-center justify-between">
                        <label class="font-bold text-emerald-300 flex items-center gap-2">
                            <input type="checkbox" name="enable_oi_skew" {{ $settings['enable_oi_skew'] ? 'checked' : '' }} class="accent-emerald-500">
                            Strike OI Skew / Conviction Trigger
                        </label>
                        <span class="font-mono font-black text-white">≥ <span id="lbl-skew">{{ $settings['strike_skew_pct'] }}</span>%</span>
                    </div>
                    <input type="range" min="50" max="100" step="1" name="strike_skew_pct" value="{{ $settings['strike_skew_pct'] }}" oninput="document.getElementById('lbl-skew').textContent=this.value" class="w-full accent-emerald-500">
                    <p class="text-[10.5px] text-slate-500">Triggers alarm when net OI Skew % (CE vs PE buildup) reaches ± this % (e.g. ±80%).</p>
                </div>

                <div class="bg-slate-950 border border-slate-800 rounded-lg p-3 space-y-1.5">
                    <div class="flex items-center justify-between">
                        <label class="font-bold text-cyan-300">Dual DOM A+ GOLD Threshold</label>
                        <span class="font-mono font-black text-white">≥ <span id="lbl-conf">{{ $settings['confluence_min'] }}</span>%</span>
                    </div>
                    <input type="range" min="50" max="100" step="1" name="confluence_min" value="{{ $settings['confluence_min'] }}" oninput="document.getElementById('lbl-conf').textContent=this.value" class="w-full accent-cyan-500">
                    <p class="text-[10.5px] text-slate-500">Minimum score for both NIFTY &amp; BANKNIFTY in the Dual DOM Confluence Lab.</p>
                </div>
            </div>
        </div>

        {{-- 2. Absorption, Grade & Pattern Toggles --}}
        <div class="bg-slate-900 border border-slate-800 rounded-xl p-4 space-y-3">
            <h2 class="text-xs uppercase font-black tracking-wider text-amber-300">2. Grades, Absorption, Traps &amp; Exhaustion Categories</h2>
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5 text-xs">
                @php
                    $toggles = [
                        ['enable_a_plus', 'A+ Grade', 'amber', 'Highest-effort absorption / institutional hold'],
                        ['enable_a_grade', 'A Grade', 'cyan', 'Strong absorption candle (below A+ threshold)'],
                        ['enable_bull_abs', 'Bull Absorption', 'emerald', 'Heavy selling absorbed near lows'],
                        ['enable_bear_abs', 'Bear Absorption', 'rose', 'Heavy buying absorbed near highs'],
                        ['enable_bull_trap', 'Bull Trap', 'rose', 'Whale buy trapped by bearish close'],
                        ['enable_bear_trap', 'Bear Trap', 'emerald', 'Whale sell trapped by bullish close'],
                        ['enable_exhaustion', 'Exhaustion (EXH)', 'cyan', 'High volume effort with tiny range'],
                    ];
                @endphp
                @foreach($toggles as [$name, $label, $color, $desc])
                    <label class="p-3 rounded-lg bg-slate-950 border border-slate-800 hover:border-slate-600 cursor-pointer space-y-1">
                        <div class="flex items-center justify-between">
                            <span class="font-black text-{{ $color }}-300">{{ $label }}</span>
                            <input type="checkbox" name="{{ $name }}" {{ $settings[$name] ? 'checked' : '' }} class="accent-{{ $color }}-500 h-4 w-4">
                        </div>
                        <div class="text-[10px] text-slate-500 leading-snug">{{ $desc }}</div>
                    </label>
                @endforeach
            </div>
        </div>

        {{-- 3. Sound & Popup Delivery --}}
        <div class="bg-slate-900 border border-slate-800 rounded-xl p-4 space-y-3">
            <h2 class="text-xs uppercase font-black tracking-wider text-emerald-300">3. Sound &amp; Popup Behavior</h2>
            <div class="grid grid-cols-1 sm:grid-cols-4 gap-3 text-xs">
                <label class="flex items-center gap-2 p-3 rounded-lg bg-slate-950 border border-slate-800 cursor-pointer font-bold">
                    <input type="checkbox" name="sound_enabled" {{ $settings['sound_enabled'] ? 'checked' : '' }} class="accent-emerald-500 h-4 w-4">
                    <span>🔊 Sound Chime Enabled</span>
                </label>
                <label class="flex items-center gap-2 p-3 rounded-lg bg-slate-950 border border-slate-800 cursor-pointer font-bold">
                    <input type="checkbox" name="popup_enabled" {{ $settings['popup_enabled'] ? 'checked' : '' }} class="accent-cyan-500 h-4 w-4">
                    <span>💬 Centered Popup Modal</span>
                </label>
                <div class="p-3 rounded-lg bg-slate-950 border border-slate-800">
                    <label class="block text-[10px] uppercase font-bold text-slate-400 mb-1">Chime Style</label>
                    <select name="chime_style" class="w-full bg-slate-900 border border-slate-700 rounded px-2 py-1 text-white font-bold">
                        <option value="chime" {{ $settings['chime_style'] === 'chime' ? 'selected' : '' }}>Soft Chime</option>
                        <option value="bell" {{ $settings['chime_style'] === 'bell' ? 'selected' : '' }}>Triple Bell</option>
                        <option value="beep" {{ $settings['chime_style'] === 'beep' ? 'selected' : '' }}>Sharp Beep</option>
                    </select>
                </div>
                <div class="p-3 rounded-lg bg-slate-950 border border-slate-800">
                    <label class="block text-[10px] uppercase font-bold text-slate-400 mb-1">Auto-Close Seconds (0 = manual)</label>
                    <input type="number" name="auto_close_sec" min="0" max="120" value="{{ $settings['auto_close_sec'] }}" class="w-full bg-slate-900 border border-slate-700 rounded px-2 py-1 font-mono text-white">
                </div>
            </div>
        </div>

        <div class="flex items-center justify-between gap-3">
            <span id="save-feedback" class="text-xs font-bold text-emerald-400"></span>
            <div class="flex items-center gap-2">
                <button type="button" onclick="resetAlarmDefaults()" class="px-4 py-2 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-200 text-xs font-bold cursor-pointer">Reset Defaults</button>
                <button type="submit" class="px-5 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-black cursor-pointer shadow-lg">💾 Save Alarm Settings</button>
            </div>
        </div>
    </form>
</div>

<script>
    const CSRF = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const DEFAULTS = @json($defaults);

    function playPreviewSound(style) {
        try {
            const ac = new (window.AudioContext || window.webkitAudioContext)();
            const notes = style === 'bell' ? [523.25, 659.25, 783.99] : (style === 'beep' ? [880] : [523.25, 659.25]);
            notes.forEach((f, i) => {
                const o = ac.createOscillator(), g = ac.createGain();
                o.frequency.value = f;
                g.gain.setValueAtTime(0.001, ac.currentTime + i * 0.13);
                g.gain.exponentialRampToValueAtTime(0.18, ac.currentTime + i * 0.13 + 0.03);
                g.gain.exponentialRampToValueAtTime(0.001, ac.currentTime + i * 0.13 + 0.35);
                o.connect(g); g.connect(ac.destination);
                o.start(ac.currentTime + i * 0.13); o.stop(ac.currentTime + i * 0.13 + 0.38);
            });
        } catch (_) {}
    }

    function collectForm() {
        const f = document.getElementById('alarm-settings-form');
        const out = {};
        ['opt_flow_pct','stock_weight_pct','strike_skew_pct','confluence_min','auto_close_sec','chime_style'].forEach(k => {
            out[k] = f.elements[k].value;
        });
        ['enable_a_plus','enable_a_grade','enable_bull_abs','enable_bear_abs','enable_bull_trap','enable_bear_trap','enable_exhaustion','enable_opt_flow','enable_stock_wt','enable_oi_skew','sound_enabled','popup_enabled'].forEach(k => {
            out[k] = f.elements[k].checked;
        });
        return out;
    }

    async function saveAlarmSettings(e) {
        e.preventDefault();
        const data = collectForm();
        const fb = document.getElementById('save-feedback');
        try {
            const res = await fetch('/api/banknifty-alarm-settings', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF },
                body: JSON.stringify(data),
            });
            const json = await res.json();
            if (json.success) {
                try { localStorage.setItem('bnf_alarm_settings_v1', JSON.stringify(json.settings)); } catch (_) {}
                fb.textContent = '✓ Saved! Active immediately in Bank Nifty MTF V2.';
                setTimeout(() => fb.textContent = '', 3500);
            }
        } catch (_) {
            fb.textContent = 'Save failed — check logs.';
        }
    }

    function testConfiguredAlarm() {
        const cfg = collectForm();
        if (cfg.sound_enabled) playPreviewSound(cfg.chime_style);
        const fb = document.getElementById('save-feedback');
        fb.textContent = `Test fired · Opt≥${cfg.opt_flow_pct}% · Weight≥${cfg.stock_weight_pct}% · Skew≥${cfg.strike_skew_pct}% · Style: ${cfg.chime_style}`;
    }

    function resetAlarmDefaults() {
        const f = document.getElementById('alarm-settings-form');
        Object.entries(DEFAULTS).forEach(([k, v]) => {
            if (!f.elements[k]) return;
            if (typeof v === 'boolean') f.elements[k].checked = v;
            else f.elements[k].value = v;
        });
        document.getElementById('lbl-opt').textContent = DEFAULTS.opt_flow_pct;
        document.getElementById('lbl-stk').textContent = DEFAULTS.stock_weight_pct;
        document.getElementById('lbl-skew').textContent = DEFAULTS.strike_skew_pct;
        document.getElementById('lbl-conf').textContent = DEFAULTS.confluence_min;
    }
</script>
@endsection
