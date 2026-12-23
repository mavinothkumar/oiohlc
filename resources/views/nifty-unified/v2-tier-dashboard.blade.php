<!DOCTYPE html>
<html lang="en" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>OIOHLC V2 — Tier S/A/B/C Trust &amp; Day Trades Dashboard</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-[#070b14] text-slate-100 min-h-screen font-mono antialiased">
    <div class="max-w-[1600px] mx-auto px-4 py-5 space-y-5">

        <!-- Header Bar -->
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-800 pb-4">
            <div>
                <div class="text-[11px] font-bold uppercase tracking-widest text-amber-400">OIOHLC V2 • Enterprise Performance Tracker</div>
                <h1 class="text-2xl font-black text-white tracking-tight mt-0.5">🏆 Tier S / A / B / C Trust &amp; Day Trades Dashboard</h1>
                <p class="text-xs text-slate-400 mt-0.5">Live day-by-day log from <code class="text-cyan-300">v2_session_trades</code> — watch win rate, profit, and tier trust grow or weaken over time.</p>
            </div>
            <div class="flex items-center gap-2">
                <a href="{{ url('/nifty-multi-timeframe-monitor-v2') }}" class="px-3 py-1.5 rounded-lg bg-slate-900 hover:bg-slate-800 border border-slate-700 text-slate-200 text-xs font-bold transition">← Back to V2 Cockpit</a>
                <a href="{{ route('nifty.v2.candle-audit') }}" class="px-3 py-1.5 rounded-lg bg-sky-950/80 hover:bg-sky-900 border border-sky-700/70 text-sky-200 text-xs font-bold transition">🗄️ 5M Stored Audit</a>
            </div>
        </div>

        <!-- Filters Form -->
        <form method="GET" action="{{ route('nifty.v2.tier-dashboard') }}" class="rounded-xl border border-slate-800 bg-[#0c1220] p-3 flex flex-wrap items-end gap-3 text-xs">
            <div class="flex flex-col gap-1">
                <label class="text-[10px] text-slate-400 uppercase font-bold">Engine</label>
                <select name="engine" class="bg-slate-950 border border-slate-700 rounded-lg px-2.5 py-1.5 text-slate-100 font-bold">
                    @foreach($engineVersions as $ev)
                        <option value="{{ $ev }}" {{ $engineFilter === $ev ? 'selected' : '' }}>{{ $ev }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex flex-col gap-1">
                <label class="text-[10px] text-slate-400 uppercase font-bold">Tier</label>
                <select name="tier" class="bg-slate-950 border border-slate-700 rounded-lg px-2.5 py-1.5 text-slate-100 font-bold">
                    <option value="ALL" {{ $tierFilter === 'ALL' ? 'selected' : '' }}>ALL TIERS</option>
                    <option value="TIER_S" {{ $tierFilter === 'TIER_S' ? 'selected' : '' }}>🏆 TIER S</option>
                    <option value="TIER_A" {{ $tierFilter === 'TIER_A' ? 'selected' : '' }}>💎 TIER A</option>
                    <option value="TIER_B" {{ $tierFilter === 'TIER_B' ? 'selected' : '' }}>🎯 TIER B</option>
                    <option value="TIER_C" {{ $tierFilter === 'TIER_C' ? 'selected' : '' }}>⚠️ TIER C</option>
                </select>
            </div>
            <div class="flex flex-col gap-1">
                <label class="text-[10px] text-slate-400 uppercase font-bold">Outcome</label>
                <select name="outcome" class="bg-slate-950 border border-slate-700 rounded-lg px-2.5 py-1.5 text-slate-100 font-bold">
                    <option value="ALL" {{ $outcomeFilter === 'ALL' ? 'selected' : '' }}>ALL</option>
                    <option value="WIN" {{ $outcomeFilter === 'WIN' ? 'selected' : '' }}>WIN ONLY</option>
                    <option value="LOSS" {{ $outcomeFilter === 'LOSS' ? 'selected' : '' }}>LOSS ONLY</option>
                </select>
            </div>
            <div class="flex flex-col gap-1">
                <label class="text-[10px] text-slate-400 uppercase font-bold">From Date</label>
                <input type="date" name="from" value="{{ $fromDate }}" class="bg-slate-950 border border-slate-700 rounded-lg px-2.5 py-1.5 text-slate-100" style="color-scheme:dark;">
            </div>
            <div class="flex flex-col gap-1">
                <label class="text-[10px] text-slate-400 uppercase font-bold">To Date</label>
                <input type="date" name="to" value="{{ $toDate }}" class="bg-slate-950 border border-slate-700 rounded-lg px-2.5 py-1.5 text-slate-100" style="color-scheme:dark;">
            </div>
            <button type="submit" class="px-4 py-1.5 rounded-lg bg-sky-600 hover:bg-sky-500 text-white font-black cursor-pointer transition">Apply</button>
            <a href="{{ route('nifty.v2.tier-dashboard') }}" class="px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 font-bold transition">Reset</a>
        </form>

        <!-- Overall KPI Strip -->
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
            <div class="rounded-xl border border-slate-800 bg-[#0c1220] p-3">
                <div class="text-[10px] text-slate-400 uppercase font-bold">Trading Days</div>
                <div class="text-2xl font-black text-white mt-0.5 tabular-nums">{{ $summary['days'] }}</div>
            </div>
            <div class="rounded-xl border border-slate-800 bg-[#0c1220] p-3">
                <div class="text-[10px] text-slate-400 uppercase font-bold">Total Trades</div>
                <div class="text-2xl font-black text-sky-300 mt-0.5 tabular-nums">{{ $summary['total'] }}</div>
                <div class="text-[10px] text-slate-400">{{ $summary['wins'] }}W / {{ $summary['losses'] }}L</div>
            </div>
            <div class="rounded-xl border border-slate-800 bg-[#0c1220] p-3">
                <div class="text-[10px] text-slate-400 uppercase font-bold">Overall Win Rate</div>
                <div class="text-2xl font-black mt-0.5 tabular-nums {{ $summary['win_rate'] >= 65 ? 'text-emerald-400' : ($summary['win_rate'] >= 50 ? 'text-amber-300' : 'text-rose-400') }}">{{ number_format($summary['win_rate'], 1) }}%</div>
            </div>
            <div class="rounded-xl border border-slate-800 bg-[#0c1220] p-3">
                <div class="text-[10px] text-slate-400 uppercase font-bold">Total Net Profit</div>
                <div class="text-2xl font-black mt-0.5 tabular-nums {{ $summary['pnl_rupees'] >= 0 ? 'text-emerald-400' : 'text-rose-400' }}">{{ $summary['pnl_rupees'] >= 0 ? '+' : '' }}₹{{ number_format($summary['pnl_rupees'], 0) }}</div>
                <div class="text-[10px] {{ $summary['pnl_points'] >= 0 ? 'text-emerald-300/80' : 'text-rose-300/80' }}">{{ $summary['pnl_points'] >= 0 ? '+' : '' }}{{ number_format($summary['pnl_points'], 1) }} pts</div>
            </div>
            <div class="rounded-xl border border-emerald-900/60 bg-emerald-950/20 p-3">
                <div class="text-[10px] text-emerald-400 uppercase font-bold">Best Tier</div>
                <div class="text-lg font-black text-white mt-0.5">{{ $summary['best_tier'] ? $summary['best_tier']['icon'].' '.$summary['best_tier']['label'] : '--' }}</div>
                <div class="text-[10px] text-emerald-300">{{ $summary['best_tier'] ? (($summary['best_tier']['pnl_rupees']>=0?'+':'').'₹'.number_format($summary['best_tier']['pnl_rupees'],0)) : '' }}</div>
            </div>
            <div class="rounded-xl border border-rose-900/60 bg-rose-950/20 p-3">
                <div class="text-[10px] text-rose-400 uppercase font-bold">Weakest Tier</div>
                <div class="text-lg font-black text-white mt-0.5">{{ $summary['worst_tier'] ? $summary['worst_tier']['icon'].' '.$summary['worst_tier']['label'] : '--' }}</div>
                <div class="text-[10px] text-rose-300">{{ $summary['worst_tier'] ? (($summary['worst_tier']['pnl_rupees']>=0?'+':'').'₹'.number_format($summary['worst_tier']['pnl_rupees'],0)) : '' }}</div>
            </div>
        </div>

        <!-- 4 Tier S / A / B / C Trust Cards -->
        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">
            @foreach($tierStats as $tk => $ts)
                @php
                    $isActive = ($tierFilter === $tk);
                    $borderCls = match($tk) {
                        'TIER_S' => $isActive ? 'border-amber-400 ring-2 ring-amber-400/30' : 'border-amber-500/50 hover:border-amber-400',
                        'TIER_A' => $isActive ? 'border-cyan-400 ring-2 ring-cyan-400/30' : 'border-cyan-500/50 hover:border-cyan-400',
                        'TIER_B' => $isActive ? 'border-sky-400 ring-2 ring-sky-400/30' : 'border-sky-500/40 hover:border-sky-400',
                        default  => $isActive ? 'border-rose-400 ring-2 ring-rose-400/30' : 'border-rose-500/40 hover:border-rose-400',
                    };
                    $trustCls = match($ts['trust_color']) {
                        'emerald' => 'bg-emerald-950 text-emerald-300 border-emerald-500/60',
                        'amber'   => 'bg-amber-950 text-amber-300 border-amber-500/60',
                        'rose'    => 'bg-rose-950 text-rose-300 border-rose-500/60',
                        default   => 'bg-slate-800 text-slate-300 border-slate-600',
                    };
                    $barColor = $ts['win_rate'] >= 75 ? 'bg-emerald-400' : ($ts['win_rate'] >= 60 ? 'bg-amber-400' : 'bg-rose-500');
                @endphp
                <a href="{{ route('nifty.v2.tier-dashboard', ['engine' => $engineFilter, 'tier' => $isActive ? 'ALL' : $tk, 'outcome' => $outcomeFilter, 'from' => $fromDate, 'to' => $toDate]) }}"
                   class="rounded-2xl border {{ $borderCls }} bg-[#0c1220] p-4 flex flex-col justify-between gap-3 transition shadow-lg">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <div class="text-lg font-black text-white flex items-center gap-1.5">{{ $ts['icon'] }} {{ $ts['label'] }}</div>
                            <div class="text-[10px] text-slate-400 mt-0.5 leading-snug">{{ $ts['desc'] }}</div>
                        </div>
                        <span class="px-2 py-0.5 rounded border text-[9.5px] font-black shrink-0 {{ $trustCls }}">{{ $ts['trust_label'] }}</span>
                    </div>

                    <div class="grid grid-cols-3 gap-2 pt-1 border-t border-slate-800/80">
                        <div>
                            <div class="text-[9.5px] text-slate-400 uppercase">Trades</div>
                            <div class="text-xl font-black text-white tabular-nums">{{ $ts['total'] }}</div>
                            <div class="text-[10px] text-slate-400">{{ $ts['wins'] }}W / {{ $ts['losses'] }}L</div>
                        </div>
                        <div>
                            <div class="text-[9.5px] text-slate-400 uppercase">Win Rate</div>
                            <div class="text-xl font-black tabular-nums {{ $ts['win_rate'] >= 70 ? 'text-emerald-400' : ($ts['win_rate'] >= 55 ? 'text-amber-300' : 'text-rose-400') }}">{{ number_format($ts['win_rate'], 1) }}%</div>
                        </div>
                        <div class="text-right">
                            <div class="text-[9.5px] text-slate-400 uppercase">Profit</div>
                            <div class="text-lg font-black tabular-nums {{ $ts['pnl_rupees'] >= 0 ? 'text-emerald-400' : 'text-rose-400' }}">{{ $ts['pnl_rupees'] >= 0 ? '+' : '' }}₹{{ number_format($ts['pnl_rupees'], 0) }}</div>
                            <div class="text-[10px] text-slate-400">Avg {{ $ts['avg_rupees'] >= 0 ? '+' : '' }}₹{{ number_format($ts['avg_rupees'], 0) }}</div>
                        </div>
                    </div>

                    <div class="space-y-1">
                        <div class="w-full h-2 rounded-full bg-slate-800 overflow-hidden">
                            <div class="h-full {{ $barColor }} transition-all" style="width: {{ min(100, max(0, $ts['win_rate'])) }}%"></div>
                        </div>
                        <div class="text-[10px] text-slate-400 flex items-center justify-between">
                            <span>{{ $ts['playbook'] }}</span>
                            <span class="text-sky-400 font-bold">{{ $isActive ? 'Showing ✓' : 'Filter →' }}</span>
                        </div>
                    </div>
                </a>
            @endforeach
        </div>

        <!-- Day-by-Day Trade Log -->
        <div class="space-y-3">
            <div class="flex items-center justify-between">
                <h2 class="text-base font-black text-white">📅 Day-by-Day Trade Log ({{ count($groupedDays) }} Days)</h2>
                <div class="flex items-center gap-2 text-xs">
                    <button type="button" onclick="document.querySelectorAll('.day-body').forEach(el => el.classList.remove('hidden'))" class="px-2.5 py-1 rounded bg-slate-800 hover:bg-slate-700 border border-slate-700 text-slate-200 font-bold cursor-pointer">Expand All</button>
                    <button type="button" onclick="document.querySelectorAll('.day-body').forEach(el => el.classList.add('hidden'))" class="px-2.5 py-1 rounded bg-slate-800 hover:bg-slate-700 border border-slate-700 text-slate-200 font-bold cursor-pointer">Collapse All</button>
                </div>
            </div>

            @forelse($groupedDays as $day)
                <div class="rounded-xl border border-slate-800 bg-[#0c1220] overflow-hidden">
                    <div onclick="this.nextElementSibling.classList.toggle('hidden')" class="px-4 py-2.5 bg-[#10182b] hover:bg-[#141f38] cursor-pointer flex flex-wrap items-center justify-between gap-2 border-b border-slate-800/80 transition">
                        <div class="flex items-center gap-3 flex-wrap">
                            <span class="text-sm font-black text-white">{{ $day['date'] }}</span>
                            <span class="text-xs px-2 py-0.5 rounded bg-slate-900 border border-slate-700 text-slate-300 font-bold">{{ count($day['trades']) }} trades • {{ $day['wins'] }}W / {{ $day['losses'] }}L</span>
                            <div class="flex items-center gap-1 text-[10px] font-black">
                                @if($day['tiers']['TIER_S'] > 0)<span class="px-1.5 py-0.5 rounded bg-amber-950/90 text-amber-300 border border-amber-500/50">S:{{ $day['tiers']['TIER_S'] }}</span>@endif
                                @if($day['tiers']['TIER_A'] > 0)<span class="px-1.5 py-0.5 rounded bg-cyan-950/90 text-cyan-300 border border-cyan-500/50">A:{{ $day['tiers']['TIER_A'] }}</span>@endif
                                @if($day['tiers']['TIER_B'] > 0)<span class="px-1.5 py-0.5 rounded bg-sky-950/90 text-sky-300 border border-sky-500/50">B:{{ $day['tiers']['TIER_B'] }}</span>@endif
                                @if($day['tiers']['TIER_C'] > 0)<span class="px-1.5 py-0.5 rounded bg-rose-950/90 text-rose-300 border border-rose-500/50">C:{{ $day['tiers']['TIER_C'] }}</span>@endif
                            </div>
                        </div>
                        <div class="flex items-center gap-3">
                            <span class="text-sm font-black tabular-nums {{ $day['pnl_rupees'] >= 0 ? 'text-emerald-400' : 'text-rose-400' }}">{{ $day['pnl_rupees'] >= 0 ? '+' : '' }}₹{{ number_format($day['pnl_rupees'], 0) }} ({{ $day['pnl_points'] >= 0 ? '+' : '' }}{{ number_format($day['pnl_points'], 1) }}p)</span>
                            <a href="{{ url('/nifty-multi-timeframe-monitor-v2?date='.$day['date']) }}" onclick="event.stopPropagation()" target="_blank" class="px-2 py-0.5 rounded bg-sky-950 hover:bg-sky-900 border border-sky-700/60 text-sky-300 text-[10px] font-bold">Open V2 ↗</a>
                        </div>
                    </div>

                    <div class="day-body overflow-x-auto">
                        <table class="w-full text-left text-[11.5px]">
                            <thead class="bg-slate-950/80 text-slate-400 uppercase text-[10px]">
                                <tr>
                                    <th class="px-3 py-2">Time</th>
                                    <th class="px-3 py-2">Engine</th>
                                    <th class="px-3 py-2">Tier</th>
                                    <th class="px-3 py-2">Action &amp; Strike</th>
                                    <th class="px-3 py-2">Setup / Score</th>
                                    <th class="px-3 py-2">Lots</th>
                                    <th class="px-3 py-2">Entry → Exit Spot</th>
                                    <th class="px-3 py-2 text-right">Pts</th>
                                    <th class="px-3 py-2 text-right">P&amp;L (₹)</th>
                                    <th class="px-3 py-2">Exit Reason</th>
                                    <th class="px-3 py-2">Status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-800/60">
                                @foreach($day['trades'] as $tr)
                                    @php
                                        $tBadge = match($tr['tier']) {
                                            'TIER_S' => 'bg-amber-950/90 text-amber-200 border-amber-500/60',
                                            'TIER_A' => 'bg-cyan-950/90 text-cyan-200 border-cyan-500/60',
                                            'TIER_B' => 'bg-sky-950/90 text-sky-200 border-sky-500/60',
                                            default  => 'bg-rose-950/90 text-rose-200 border-rose-500/60',
                                        };
                                    @endphp
                                    <tr class="hover:bg-slate-900/60">
                                        <td class="px-3 py-2 whitespace-nowrap font-bold text-slate-200">{{ $tr['entry_time'] }} → {{ $tr['exit_time'] ?: '--:--' }}</td>
                                        <td class="px-3 py-2 whitespace-nowrap"><span class="px-1.5 py-0.5 rounded bg-slate-800 border border-slate-700 text-[10px] text-cyan-300 font-bold">{{ $tr['engine'] }}</span></td>
                                        <td class="px-3 py-2 whitespace-nowrap" title="{{ $tr['tier_reason'] }}"><span class="px-1.5 py-0.5 rounded border text-[10px] font-black {{ $tBadge }}">{{ $tr['tier_icon'] }} {{ $tr['tier_label'] }}</span></td>
                                        <td class="px-3 py-2 whitespace-nowrap font-bold {{ $tr['direction'] === 'BULL' ? 'text-emerald-300' : 'text-rose-300' }}">{{ $tr['action'] }} {{ $tr['strike'] }} {{ $tr['opt_type'] }}</td>
                                        <td class="px-3 py-2 whitespace-nowrap text-slate-300">{{ $tr['setup_type'] }} <span class="text-slate-500">({{ round($tr['struct_score']) }}%{{ $tr['opt_val'] > 0 ? ' • O:'.round($tr['opt_val']).'%' : '' }})</span></td>
                                        <td class="px-3 py-2 whitespace-nowrap text-slate-300">{{ $tr['entry_lots'] }}L</td>
                                        <td class="px-3 py-2 whitespace-nowrap tabular-nums text-slate-300">{{ number_format($tr['entry_spot'], 1) }} → {{ number_format($tr['exit_spot'], 1) }}</td>
                                        <td class="px-3 py-2 whitespace-nowrap text-right font-bold tabular-nums {{ $tr['pnl_points'] >= 0 ? 'text-emerald-400' : 'text-rose-400' }}">{{ $tr['pnl_points'] >= 0 ? '+' : '' }}{{ number_format($tr['pnl_points'], 1) }}</td>
                                        <td class="px-3 py-2 whitespace-nowrap text-right font-black tabular-nums {{ $tr['pnl_rupees'] >= 0 ? 'text-emerald-400' : 'text-rose-400' }}">{{ $tr['pnl_rupees'] >= 0 ? '+' : '' }}₹{{ number_format($tr['pnl_rupees'], 0) }}</td>
                                        <td class="px-3 py-2 text-slate-300 max-w-[260px] truncate" title="{{ $tr['exit_reason'] }}">{{ $tr['exit_reason'] }}</td>
                                        <td class="px-3 py-2 whitespace-nowrap"><span class="px-1.5 py-0.5 rounded text-[9.5px] font-bold border {{ $tr['is_win'] ? 'bg-emerald-950/70 text-emerald-300 border-emerald-700/60' : ($tr['is_loss'] ? 'bg-rose-950/70 text-rose-300 border-rose-700/60' : 'bg-slate-800 text-slate-300 border-slate-700') }}">{{ $tr['status'] }}</span></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @empty
                <div class="rounded-xl border border-slate-800 bg-[#0c1220] p-8 text-center text-slate-400">
                    No trades found for the selected filters.
                </div>
            @endforelse
        </div>
    </div>
</body>
</html>
