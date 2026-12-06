@extends('layouts.app')

@section('title', 'NIFTY 09:15 Open = High / Low Monitor')

@section('content')
<div id="ohl-app" class="w-full space-y-3">

    {{-- ════════════════════════════════════════════════════════════════════════
         1. TOP HEADER MESSAGE BANNER (TIER + DIRECTION + FACTORS + CONTROLS)
    ════════════════════════════════════════════════════════════════════════ --}}
    @php
        $tier = $verdict['tier'] ?? 'NO_DATA';
        $tierStyles = [
            'DIAMOND'    => 'from-cyan-950 via-slate-900 to-indigo-950 border-cyan-400/70 text-cyan-100',
            'GOLD'       => 'from-amber-950 via-slate-900 to-yellow-950 border-amber-400/70 text-amber-100',
            'SILVER'     => 'from-slate-800 via-slate-900 to-slate-800 border-slate-400/60 text-slate-100',
            'VOLATILITY'  => 'from-rose-950 via-slate-900 to-orange-950 border-rose-500/70 text-rose-100',
            'INVALIDATED' => 'from-rose-950 via-red-950 to-slate-950 border-rose-500 text-rose-100',
            'CHOP'        => 'from-slate-900 via-slate-900 to-slate-950 border-slate-700 text-slate-200',
            'NO_DATA'     => 'from-slate-900 via-slate-900 to-slate-950 border-slate-700 text-slate-300',
        ];
        $badgeStyles = [
            'DIAMOND'     => 'bg-cyan-400 text-slate-950 ring-2 ring-cyan-300/60',
            'GOLD'        => 'bg-amber-400 text-slate-950 ring-2 ring-amber-300/60',
            'SILVER'      => 'bg-slate-200 text-slate-900 ring-2 ring-slate-300/50',
            'VOLATILITY'  => 'bg-rose-500 text-white ring-2 ring-rose-400/60',
            'INVALIDATED' => 'bg-rose-600 text-white ring-2 ring-rose-400',
            'CHOP'        => 'bg-slate-700 text-slate-200',
            'NO_DATA'     => 'bg-slate-700 text-slate-300',
        ];
        $tierIcons = [
            'DIAMOND'     => '💎',
            'GOLD'        => '🥇',
            'SILVER'      => '🥈',
            'VOLATILITY'  => '⚡',
            'INVALIDATED' => '⚠️',
            'CHOP'        => '⏸️',
            'NO_DATA'     => '⏳',
        ];
    @endphp

    <div id="verdict-banner" class="w-full rounded-xl border bg-gradient-to-r {{ $tierStyles[$tier] ?? $tierStyles['CHOP'] }} p-5 shadow-lg">
        <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-4">
            {{-- Left: Tier Badge + First Header Message --}}
            <div class="flex items-start sm:items-center gap-4">
                <div id="tier-badge" class="shrink-0 px-5 py-3 rounded-xl font-black text-lg tracking-wider uppercase shadow {{ $badgeStyles[$tier] ?? $badgeStyles['CHOP'] }}">
                    {{ $tierIcons[$tier] ?? '' }} {{ $tier }}
                </div>
                <div>
                    <div class="flex flex-wrap items-center gap-3">
                        <h1 id="verdict-direction" class="text-2xl sm:text-3xl font-extrabold tracking-tight text-white">
                            {{ $verdict['direction'] }}
                        </h1>
                        <span id="verdict-prob" class="text-sm font-bold px-3.5 py-1 rounded-full bg-white/10 border border-white/20 text-white">
                            No-Opposite Prob: {{ $verdict['no_opp_prob'] }}
                        </span>
                        @if(!empty($verdict['spot_candle_915']))
                            @if(!empty($verdict['spot_divergent']))
                                <span id="spot-align-badge" class="text-sm font-bold px-3.5 py-1 rounded-full bg-amber-500/25 border border-amber-400 text-amber-200">
                                    ⚠️ 09:15 Spot: {{ $verdict['spot_candle_915'] }} (DIVERGENT)
                                </span>
                            @elseif(!empty($verdict['spot_aligned']))
                                <span id="spot-align-badge" class="text-sm font-bold px-3.5 py-1 rounded-full bg-emerald-500/25 border border-emerald-400 text-emerald-200">
                                    ✓ 09:15 Spot: {{ $verdict['spot_candle_915'] }} (ALIGNED)
                                </span>
                            @else
                                <span id="spot-align-badge" class="text-sm font-bold px-3.5 py-1 rounded-full bg-white/10 border border-white/20 text-white/80">
                                    09:15 Spot: {{ $verdict['spot_candle_915'] }}
                                </span>
                            @endif
                        @endif
                    </div>
                    <p id="verdict-headline" class="text-base sm:text-lg font-semibold mt-1 text-white/95">
                        {{ $verdict['headline'] }}
                    </p>
                    <p id="verdict-subtext" class="text-sm text-white/75 mt-0.5">
                        {{ $verdict['subtext'] }}
                    </p>
                </div>
            </div>

            {{-- Right: Live Spot / ATM / Date / Auto-Refresh Controls --}}
            <div class="flex flex-wrap items-center gap-2.5 shrink-0">
                @if($hasData && $spot)
                <div class="flex items-center gap-4 px-4 py-2 rounded-lg bg-black/30 border border-white/10 text-sm">
                    <div>
                        <span class="text-white/50 uppercase text-[11px] block">NIFTY Open / LTP</span>
                        <span id="spot-info" class="font-mono font-bold text-white text-base">
                            {{ number_format($spot['open'], 1) }} → {{ number_format($spot['ltp'], 1) }}
                            <span class="{{ $spot['change'] >= 0 ? 'text-emerald-400' : 'text-rose-400' }}">
                                ({{ $spot['change'] >= 0 ? '+' : '' }}{{ number_format($spot['change'], 1) }})
                            </span>
                        </span>
                    </div>
                    <div class="h-8 w-px bg-white/15"></div>
                    <div>
                        <span class="text-white/50 uppercase text-[11px] block">ATM / Expiry</span>
                        <span id="atm-info" class="font-mono font-bold text-amber-300 text-base">{{ $atm }} · {{ $expiry }}</span>
                    </div>
                </div>
                @endif

                <form method="GET" action="{{ route('open-high-low.index') }}" class="flex items-center gap-2">
                    <input type="date" id="date-input" name="date" value="{{ $date }}"
                           class="bg-slate-900/90 border border-white/20 text-white text-sm rounded-lg px-3 py-2 focus:outline-none focus:border-cyan-400">
                    <button type="submit" class="px-3.5 py-2 rounded-lg bg-white/10 hover:bg-white/20 text-white text-sm font-semibold border border-white/15 transition">
                        Load
                    </button>
                </form>

                <button type="button" id="btn-auto-refresh"
                        class="px-3.5 py-2 rounded-lg bg-emerald-500/20 border border-emerald-400/50 text-emerald-200 text-sm font-bold transition">
                    ● Auto 10s
                </button>
                <button type="button" id="btn-manual-refresh"
                        class="px-3.5 py-2 rounded-lg bg-white/10 hover:bg-white/20 border border-white/15 text-white text-sm font-semibold transition">
                    ↻
                </button>
            </div>
        </div>

        {{-- Factor Summary Pills --}}
        @if($hasData && !empty($summary))
        <div id="factor-strip" class="mt-3.5 pt-3 border-t border-white/10 flex flex-wrap items-center gap-2.5 text-sm">
            <span class="px-3 py-1 rounded-md bg-black/30 border border-white/10 font-mono">
                Bull Score: <strong class="{{ $summary['bull_score'] >= 4 ? 'text-emerald-300' : ($summary['bull_score'] <= -4 ? 'text-rose-300' : 'text-white') }}">{{ $summary['bull_score'] >= 0 ? '+' : '' }}{{ $summary['bull_score'] }}</strong>
            </span>
            <span class="px-3 py-1 rounded-md bg-emerald-500/15 border border-emerald-400/30 text-emerald-200 font-mono">
                CE O=L: <strong>{{ $summary['ce_ol'] }}</strong>
            </span>
            <span class="px-3 py-1 rounded-md bg-rose-500/15 border border-rose-400/30 text-rose-200 font-mono">
                CE O=H: <strong>{{ $summary['ce_oh'] }}</strong> (SB: {{ $summary['ce_oh_sb'] }})
            </span>
            <span class="px-3 py-1 rounded-md bg-rose-500/15 border border-rose-400/30 text-rose-200 font-mono">
                PE O=H: <strong>{{ $summary['pe_oh'] }}</strong> (SB: {{ $summary['pe_oh_sb'] }})
            </span>
            <span class="px-3 py-1 rounded-md bg-emerald-500/15 border border-emerald-400/30 text-emerald-200 font-mono">
                PE O=L: <strong>{{ $summary['pe_ol'] }}</strong>
            </span>
            <span class="px-3 py-1 rounded-md bg-black/30 border border-white/10 text-amber-200 font-mono">
                ≥40pt Candle: <strong>CE {{ $summary['ce_big40'] }} / PE {{ $summary['pe_big40'] }}</strong>
            </span>
            <span class="ml-auto text-xs text-white/60 font-mono">
                Source: <span class="uppercase">{{ $source }}</span> · Last bar: {{ $spot['last_time'] ?? '—' }} · Updated: <span id="last-updated">{{ $updatedAt }}</span>
            </span>
        </div>
        @endif
    </div>

    {{-- ════════════════════════════════════════════════════════════════════════
         2. ONE-SCREEN DUAL CE & PE TABLE (ATM +/- 5 STRIKES)
    ════════════════════════════════════════════════════════════════════════ --}}
    @if(!$hasData)
        <div class="w-full rounded-xl bg-white border border-slate-200 p-8 text-center text-slate-600 shadow-xs">
            <p class="text-base font-semibold">No NIFTY 09:15 5-minute data available for {{ $date }}.</p>
            <p class="text-xs text-slate-400 mt-1">Select a trading day with the date picker above, or open live between 09:15 and 09:30 AM.</p>
        </div>
    @else
        <div class="grid grid-cols-1 xl:grid-cols-2 gap-3 w-full">

            {{-- LEFT PANEL: CALL (CE) --}}
            <div class="bg-slate-950 rounded-xl border border-slate-800 shadow-lg overflow-hidden">
                <div class="px-4 py-3 bg-slate-900 border-b border-slate-800 flex items-center justify-between">
                    <div class="flex items-center gap-2.5">
                        <span class="w-3 h-3 rounded-full bg-emerald-400"></span>
                        <h2 class="text-base font-extrabold text-white tracking-wide uppercase">CALL (CE) — 09:15 Candle (ATM ± 5)</h2>
                    </div>
                    <span class="text-xs text-slate-400 font-mono">O=L = Bullish · O=H = Call Writers Active</span>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm text-left">
                        <thead class="bg-slate-900/70 text-slate-400 uppercase text-xs font-bold border-b border-slate-800">
                            <tr>
                                <th class="px-4 py-3">Strike</th>
                                <th class="px-3 py-3">Signal</th>
                                <th class="px-3 py-3 text-right">09:15 O</th>
                                <th class="px-3 py-3 text-right">H / L</th>
                                <th class="px-3 py-3 text-right">Rng</th>
                                <th class="px-3 py-3">09:20 Build-Up</th>
                                <th class="px-3 py-3 text-right">LTP</th>
                                <th class="px-4 py-3 text-center">Open Status</th>
                            </tr>
                        </thead>
                        <tbody id="ce-tbody" class="divide-y divide-slate-800/80 font-mono text-sm sm:text-base">
                            @php $ceFiltered = array_values(array_filter($strikes, fn($r) => ($r['ce']['signal'] ?? 'NONE') !== 'NONE')); @endphp
                            @forelse($ceFiltered as $row)
                                @php $c = $row['ce']; @endphp
                                <tr class="{{ $row['is_atm'] ? 'bg-amber-950/30' : 'hover:bg-slate-900/60' }}">
                                    <td class="px-4 py-3 whitespace-nowrap font-extrabold {{ $row['is_atm'] ? 'text-amber-300' : 'text-white' }}">
                                        {{ $row['strike'] }}
                                        @if($row['is_atm'])
                                            <span class="ml-1.5 text-xs px-2 py-0.5 rounded bg-amber-400/20 text-amber-300 border border-amber-400/40">ATM</span>
                                        @else
                                            <span class="ml-1.5 text-xs px-2 py-0.5 rounded bg-slate-800 text-slate-300 border border-slate-700">{{ $row['atm_label'] }}</span>
                                        @endif
                                    </td>
                                    <td class="px-3 py-3 whitespace-nowrap">
                                        @if($c['signal'] === 'O=H')
                                            <span class="px-3 py-1 rounded font-black text-sm bg-rose-500/25 text-rose-300 border border-rose-500/50">O=H</span>
                                        @else
                                            <span class="px-3 py-1 rounded font-black text-sm bg-emerald-500/25 text-emerald-300 border border-emerald-500/50">O=L</span>
                                        @endif
                                    </td>
                                    <td class="px-3 py-3 text-right text-slate-200">{{ number_format($c['open'], 1) }}</td>
                                    <td class="px-3 py-3 text-right text-slate-400">{{ number_format($c['high'], 1) }} / {{ number_format($c['low'], 1) }}</td>
                                    <td class="px-3 py-3 text-right {{ $c['is_big_40'] ? 'text-amber-300 font-bold' : 'text-slate-400' }}">
                                        {{ number_format($c['range'], 1) }}
                                    </td>
                                    <td class="px-3 py-3 whitespace-nowrap">
                                        @php
                                            $bu = $c['build_up_920'];
                                            $buCls = match($bu) {
                                                'Short Build' => 'text-rose-300 bg-rose-500/15 border-rose-500/30',
                                                'Long Build'  => 'text-emerald-300 bg-emerald-500/15 border-emerald-500/30',
                                                'Short Cover' => 'text-amber-300 bg-amber-500/15 border-amber-500/30',
                                                'Long Unwind' => 'text-sky-300 bg-sky-500/15 border-sky-500/30',
                                                default       => 'text-slate-400 bg-slate-800 border-slate-700',
                                            };
                                        @endphp
                                        <span class="px-2.5 py-1 rounded text-xs border {{ $buCls }}">{{ $bu }}</span>
                                    </td>
                                    <td class="px-3 py-3 text-right font-bold {{ $c['chg_from_open_pct'] >= 0 ? 'text-emerald-300' : 'text-rose-300' }}">
                                        {{ number_format($c['ltp'], 1) }}
                                        <span class="text-xs opacity-80">({{ $c['chg_from_open_pct'] >= 0 ? '+' : '' }}{{ $c['chg_from_open_pct'] }}%)</span>
                                    </td>
                                    <td class="px-4 py-3 text-center whitespace-nowrap">
                                        @if($c['open_held'] === true)
                                            <span class="px-2.5 py-1 rounded text-xs font-bold bg-cyan-500/20 text-cyan-300 border border-cyan-500/40">HELD</span>
                                        @elseif($c['open_held'] === false)
                                            <span class="px-2.5 py-1 rounded text-xs font-bold bg-amber-500/20 text-amber-300 border border-amber-500/40">BROKEN</span>
                                        @else
                                            <span class="text-slate-600">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="px-4 py-8 text-center text-slate-500 text-base">No CE strikes with O=H or O=L at 09:15.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- RIGHT PANEL: PUT (PE) --}}
            <div class="bg-slate-950 rounded-xl border border-slate-800 shadow-lg overflow-hidden">
                <div class="px-4 py-3 bg-slate-900 border-b border-slate-800 flex items-center justify-between">
                    <div class="flex items-center gap-2.5">
                        <span class="w-3 h-3 rounded-full bg-rose-400"></span>
                        <h2 class="text-base font-extrabold text-white tracking-wide uppercase">PUT (PE) — 09:15 Candle (ATM ± 5)</h2>
                    </div>
                    <span class="text-xs text-slate-400 font-mono">O=H = Put Writers Active (Bullish) · O=L = Bearish</span>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm text-left">
                        <thead class="bg-slate-900/70 text-slate-400 uppercase text-xs font-bold border-b border-slate-800">
                            <tr>
                                <th class="px-4 py-3">Strike</th>
                                <th class="px-3 py-3">Signal</th>
                                <th class="px-3 py-3 text-right">09:15 O</th>
                                <th class="px-3 py-3 text-right">H / L</th>
                                <th class="px-3 py-3 text-right">Rng</th>
                                <th class="px-3 py-3">09:20 Build-Up</th>
                                <th class="px-3 py-3 text-right">LTP</th>
                                <th class="px-4 py-3 text-center">Open Status</th>
                            </tr>
                        </thead>
                        <tbody id="pe-tbody" class="divide-y divide-slate-800/80 font-mono text-sm sm:text-base">
                            @php $peFiltered = array_values(array_filter($strikes, fn($r) => ($r['pe']['signal'] ?? 'NONE') !== 'NONE')); @endphp
                            @forelse($peFiltered as $row)
                                @php $p = $row['pe']; @endphp
                                <tr class="{{ $row['is_atm'] ? 'bg-amber-950/30' : 'hover:bg-slate-900/60' }}">
                                    <td class="px-4 py-3 whitespace-nowrap font-extrabold {{ $row['is_atm'] ? 'text-amber-300' : 'text-white' }}">
                                        {{ $row['strike'] }}
                                        @if($row['is_atm'])
                                            <span class="ml-1.5 text-xs px-2 py-0.5 rounded bg-amber-400/20 text-amber-300 border border-amber-400/40">ATM</span>
                                        @else
                                            <span class="ml-1.5 text-xs px-2 py-0.5 rounded bg-slate-800 text-slate-300 border border-slate-700">{{ $row['atm_label'] }}</span>
                                        @endif
                                    </td>
                                    <td class="px-3 py-3 whitespace-nowrap">
                                        @if($p['signal'] === 'O=H')
                                            <span class="px-3 py-1 rounded font-black text-sm bg-rose-500/25 text-rose-300 border border-rose-500/50">O=H</span>
                                        @else
                                            <span class="px-3 py-1 rounded font-black text-sm bg-emerald-500/25 text-emerald-300 border border-emerald-500/50">O=L</span>
                                        @endif
                                    </td>
                                    <td class="px-3 py-3 text-right text-slate-200">{{ number_format($p['open'], 1) }}</td>
                                    <td class="px-3 py-3 text-right text-slate-400">{{ number_format($p['high'], 1) }} / {{ number_format($p['low'], 1) }}</td>
                                    <td class="px-3 py-3 text-right {{ $p['is_big_40'] ? 'text-amber-300 font-bold' : 'text-slate-400' }}">
                                        {{ number_format($p['range'], 1) }}
                                    </td>
                                    <td class="px-3 py-3 whitespace-nowrap">
                                        @php
                                            $bu = $p['build_up_920'];
                                            $buCls = match($bu) {
                                                'Short Build' => 'text-rose-300 bg-rose-500/15 border-rose-500/30',
                                                'Long Build'  => 'text-emerald-300 bg-emerald-500/15 border-emerald-500/30',
                                                'Short Cover' => 'text-amber-300 bg-amber-500/15 border-amber-500/30',
                                                'Long Unwind' => 'text-sky-300 bg-sky-500/15 border-sky-500/30',
                                                default       => 'text-slate-400 bg-slate-800 border-slate-700',
                                            };
                                        @endphp
                                        <span class="px-2.5 py-1 rounded text-xs border {{ $buCls }}">{{ $bu }}</span>
                                    </td>
                                    <td class="px-3 py-3 text-right font-bold {{ $p['chg_from_open_pct'] >= 0 ? 'text-emerald-300' : 'text-rose-300' }}">
                                        {{ number_format($p['ltp'], 1) }}
                                        <span class="text-xs opacity-80">({{ $p['chg_from_open_pct'] >= 0 ? '+' : '' }}{{ $p['chg_from_open_pct'] }}%)</span>
                                    </td>
                                    <td class="px-4 py-3 text-center whitespace-nowrap">
                                        @if($p['open_held'] === true)
                                            <span class="px-2.5 py-1 rounded text-xs font-bold bg-cyan-500/20 text-cyan-300 border border-cyan-500/40">HELD</span>
                                        @elseif($p['open_held'] === false)
                                            <span class="px-2.5 py-1 rounded text-xs font-bold bg-amber-500/20 text-amber-300 border border-amber-500/40">BROKEN</span>
                                        @else
                                            <span class="text-slate-600">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="px-4 py-8 text-center text-slate-500 text-base">No PE strikes with O=H or O=L at 09:15.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

        </div>
    @endif
</div>
@endsection

@push('scripts')
<script>
(function () {
    const apiUrl = @json(route('api.open-high-low.data'));
    const dateInput = document.getElementById('date-input');
    const btnAuto = document.getElementById('btn-auto-refresh');
    const btnManual = document.getElementById('btn-manual-refresh');
    let autoRefresh = true;

    async function refreshData() {
        try {
            const dt = dateInput ? dateInput.value : '';
            const res = await fetch(`${apiUrl}?date=${encodeURIComponent(dt)}`, { headers: { 'Accept': 'application/json' } });
            if (!res.ok) return;
            const d = await res.json();
            if (!d.hasData) return;

            // Update top banner text & timestamp without full page reload
            const bannerEl = document.getElementById('verdict-banner');
            const badgeEl  = document.getElementById('tier-badge');
            const dirEl    = document.getElementById('verdict-direction');
            const probEl   = document.getElementById('verdict-prob');
            const headEl   = document.getElementById('verdict-headline');
            const subEl    = document.getElementById('verdict-subtext');
            const updEl    = document.getElementById('last-updated');
            const spotEl   = document.getElementById('spot-info');

            const tierBgs = {
                DIAMOND:     'from-cyan-950 via-slate-900 to-indigo-950 border-cyan-400/70 text-cyan-100',
                GOLD:        'from-amber-950 via-slate-900 to-yellow-950 border-amber-400/70 text-amber-100',
                SILVER:      'from-slate-800 via-slate-900 to-slate-800 border-slate-400/60 text-slate-100',
                VOLATILITY:  'from-rose-950 via-slate-900 to-orange-950 border-rose-500/70 text-rose-100',
                INVALIDATED: 'from-rose-950 via-red-950 to-slate-950 border-rose-500 text-rose-100',
                CHOP:        'from-slate-900 via-slate-900 to-slate-950 border-slate-700 text-slate-200',
            };
            const badgeBgs = {
                DIAMOND:     'bg-cyan-400 text-slate-950 ring-2 ring-cyan-300/60',
                GOLD:        'bg-amber-400 text-slate-950 ring-2 ring-amber-300/60',
                SILVER:      'bg-slate-200 text-slate-900 ring-2 ring-slate-300/50',
                VOLATILITY:  'bg-rose-500 text-white ring-2 ring-rose-400/60',
                INVALIDATED: 'bg-rose-600 text-white ring-2 ring-rose-400',
                CHOP:        'bg-slate-700 text-slate-200',
            };
            const icons = { DIAMOND: '💎', GOLD: '🥇', SILVER: '🥈', VOLATILITY: '⚡', INVALIDATED: '⚠️', CHOP: '⏸️' };
            const t = d.verdict.tier;
            if (bannerEl && tierBgs[t]) bannerEl.className = `w-full rounded-xl border bg-gradient-to-r ${tierBgs[t]} p-4 shadow-lg`;
            if (badgeEl && badgeBgs[t]) {
                badgeEl.className = `shrink-0 px-3.5 py-2 rounded-lg font-black text-sm tracking-wider uppercase shadow ${badgeBgs[t]}`;
                badgeEl.textContent = `${icons[t] || ''} ${t}`;
            }

            if (dirEl) dirEl.textContent = d.verdict.direction;
            if (probEl) probEl.textContent = `No-Opposite Prob: ${d.verdict.no_opp_prob}`;
            const alignEl = document.getElementById('spot-align-badge');
            if (alignEl && d.verdict.spot_candle_915) {
                if (d.verdict.spot_divergent) {
                    alignEl.className = 'text-xs font-bold px-2.5 py-0.5 rounded-full bg-amber-500/25 border border-amber-400 text-amber-200';
                    alignEl.textContent = `⚠️ 09:15 Spot: ${d.verdict.spot_candle_915} (DIVERGENT)`;
                } else if (d.verdict.spot_aligned) {
                    alignEl.className = 'text-xs font-bold px-2.5 py-0.5 rounded-full bg-emerald-500/25 border border-emerald-400 text-emerald-200';
                    alignEl.textContent = `✓ 09:15 Spot: ${d.verdict.spot_candle_915} (ALIGNED)`;
                } else {
                    alignEl.className = 'text-xs font-bold px-2.5 py-0.5 rounded-full bg-white/10 border border-white/20 text-white/80';
                    alignEl.textContent = `09:15 Spot: ${d.verdict.spot_candle_915}`;
                }
            }
            if (headEl) headEl.textContent = d.verdict.headline;
            if (subEl) subEl.textContent = d.verdict.subtext;
            if (updEl) updEl.textContent = d.updatedAt;
            if (spotEl && d.spot) {
                const chgSign = d.spot.change >= 0 ? '+' : '';
                const chgCls = d.spot.change >= 0 ? 'text-emerald-400' : 'text-rose-400';
                spotEl.innerHTML = `${Number(d.spot.open).toFixed(1)} → ${Number(d.spot.ltp).toFixed(1)} <span class="${chgCls}">(${chgSign}${Number(d.spot.change).toFixed(1)})</span>`;
            }

            renderSide('ce-tbody', d.strikes, 'ce');
            renderSide('pe-tbody', d.strikes, 'pe');
        } catch (e) {
            console.error('O=H/O=L refresh error:', e);
        }
    }

    function renderSide(tbodyId, strikes, side) {
        const tbody = document.getElementById(tbodyId);
        if (!tbody || !Array.isArray(strikes)) return;

        const filtered = strikes.filter(row => row[side] && row[side].signal && row[side].signal !== 'NONE');
        if (filtered.length === 0) {
            tbody.innerHTML = `<tr><td colspan="8" class="px-4 py-8 text-center text-slate-500 text-base">No ${side.toUpperCase()} strikes with O=H or O=L at 09:15.</td></tr>`;
            return;
        }

        tbody.innerHTML = filtered.map(row => {
            const c = row[side];
            const rowCls = row.is_atm ? 'bg-amber-950/30' : 'hover:bg-slate-900/60';
            const strikeCls = row.is_atm ? 'text-amber-300' : 'text-white';
            const badge = row.is_atm
                ? '<span class="ml-1.5 text-xs px-2 py-0.5 rounded bg-amber-400/20 text-amber-300 border border-amber-400/40">ATM</span>'
                : `<span class="ml-1.5 text-xs px-2 py-0.5 rounded bg-slate-800 text-slate-300 border border-slate-700">${row.atm_label || ''}</span>`;

            let sigHtml = '<span class="text-slate-600">—</span>';
            if (c.signal === 'O=H') sigHtml = '<span class="px-3 py-1 rounded font-black text-sm bg-rose-500/25 text-rose-300 border border-rose-500/50">O=H</span>';
            else if (c.signal === 'O=L') sigHtml = '<span class="px-3 py-1 rounded font-black text-sm bg-emerald-500/25 text-emerald-300 border border-emerald-500/50">O=L</span>';

            const buColors = {
                'Short Build': 'text-rose-300 bg-rose-500/15 border-rose-500/30',
                'Long Build':  'text-emerald-300 bg-emerald-500/15 border-emerald-500/30',
                'Short Cover': 'text-amber-300 bg-amber-500/15 border-amber-500/30',
                'Long Unwind': 'text-sky-300 bg-sky-500/15 border-sky-500/30',
            };
            const buCls = buColors[c.build_up_920] || 'text-slate-400 bg-slate-800 border-slate-700';

            const chgCls = c.chg_from_open_pct >= 0 ? 'text-emerald-300' : 'text-rose-300';
            const chgSign = c.chg_from_open_pct >= 0 ? '+' : '';
            const rngCls = c.is_big_40 ? 'text-amber-300 font-bold' : 'text-slate-400';

            let statusHtml = '<span class="text-slate-600">—</span>';
            if (c.open_held === true) statusHtml = '<span class="px-2.5 py-1 rounded text-xs font-bold bg-cyan-500/20 text-cyan-300 border border-cyan-500/40">HELD</span>';
            else if (c.open_held === false) statusHtml = '<span class="px-2.5 py-1 rounded text-xs font-bold bg-amber-500/20 text-amber-300 border border-amber-500/40">BROKEN</span>';

            return `<tr class="${rowCls}">
                <td class="px-4 py-3 whitespace-nowrap font-extrabold ${strikeCls}">${row.strike}${badge}</td>
                <td class="px-3 py-3 whitespace-nowrap">${sigHtml}</td>
                <td class="px-3 py-3 text-right text-slate-200">${Number(c.open).toFixed(1)}</td>
                <td class="px-3 py-3 text-right text-slate-400">${Number(c.high).toFixed(1)} / ${Number(c.low).toFixed(1)}</td>
                <td class="px-3 py-3 text-right ${rngCls}">${Number(c.range).toFixed(1)}</td>
                <td class="px-3 py-3 whitespace-nowrap"><span class="px-2.5 py-1 rounded text-xs border ${buCls}">${c.build_up_920}</span></td>
                <td class="px-3 py-3 text-right font-bold ${chgCls}">${Number(c.ltp).toFixed(1)} <span class="text-xs opacity-80">(${chgSign}${c.chg_from_open_pct}%)</span></td>
                <td class="px-4 py-3 text-center whitespace-nowrap">${statusHtml}</td>
            </tr>`;
        }).join('');
    }

    if (btnAuto) {
        btnAuto.addEventListener('click', () => {
            autoRefresh = !autoRefresh;
            btnAuto.textContent = autoRefresh ? '● Auto 10s' : '○ Paused';
            btnAuto.className = autoRefresh
                ? 'px-2.5 py-1.5 rounded-lg bg-emerald-500/20 border border-emerald-400/50 text-emerald-200 text-xs font-bold transition'
                : 'px-2.5 py-1.5 rounded-lg bg-slate-800 border border-slate-600 text-slate-400 text-xs font-bold transition';
        });
    }
    if (btnManual) {
        btnManual.addEventListener('click', refreshData);
    }

    setInterval(() => {
        if (autoRefresh) refreshData();
    }, 10000);
})();
</script>
@endpush
