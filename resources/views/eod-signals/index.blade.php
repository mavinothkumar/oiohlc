@extends('layouts.app')

@section('title', '15:25 EOD Next-Day Signal Scanner — ' . $symbol)

@section('content')
<div class="max-w-[1600px] mx-auto px-2 sm:px-4 pb-10 space-y-5">

    {{-- Header Banner --}}
    <div class="bg-slate-900 text-white rounded-2xl p-5 border border-slate-800 shadow-lg flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div>
            <div class="flex items-center gap-2.5 flex-wrap">
                <span class="text-xl font-black tracking-tight">15:25 EOD Next-Day Signal Scanner</span>
                <span class="px-2 py-0.5 text-[11px] font-bold uppercase rounded bg-indigo-600/90 text-white">{{ $symbol }}</span>
                <span class="px-2 py-0.5 text-[11px] font-semibold rounded bg-emerald-500/20 text-emerald-300 border border-emerald-500/30">Auto-Runs 15:37 IST</span>
            </div>
            <p class="text-xs sm:text-sm text-slate-300 mt-1">
                Validated across 533 NIFTY trading days (2024–2026). Flags concrete end-of-day option & futures setups to trade at the <strong>next day's 09:15 open</strong>.
            </p>
        </div>

        <div class="flex items-center gap-2.5 flex-wrap">
            <input type="date" id="scan-date-input"
                   value="{{ $latest?->signal_date?->toDateString() ?? now('Asia/Kolkata')->toDateString() }}"
                   class="bg-slate-800 border border-slate-700 text-slate-100 text-xs rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500">
            <button type="button" id="btn-run-scan"
                    class="inline-flex items-center gap-2 bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-bold px-4 py-2 rounded-lg shadow transition cursor-pointer">
                <span>Run Scan</span>
            </button>
            <span id="scan-status" class="text-xs text-slate-300"></span>
        </div>
    </div>

    {{-- Latest Scan Status Card --}}
    @if($latest)
        @php
            $biasStyle = match($latest->primary_bias) {
                'LONG' => 'border-emerald-500/40 bg-emerald-50',
                'SHORT' => 'border-rose-500/40 bg-rose-50',
                'MIXED' => 'border-amber-500/40 bg-amber-50',
                'WATCH_GAP' => 'border-sky-500/40 bg-sky-50',
                default => 'border-slate-200 bg-white',
            };
            $biasBadge = match($latest->primary_bias) {
                'LONG' => 'bg-emerald-600 text-white',
                'SHORT' => 'bg-rose-600 text-white',
                'MIXED' => 'bg-amber-500 text-white',
                'WATCH_GAP' => 'bg-sky-600 text-white',
                default => 'bg-slate-200 text-slate-700',
            };
            $dowNames = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];
        @endphp
        <div class="rounded-2xl border {{ $biasStyle }} p-5 shadow-xs">
            <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3 mb-4">
                <div>
                    <div class="flex items-center gap-2.5 flex-wrap">
                        <span class="text-sm font-bold text-slate-600 uppercase tracking-wider">Latest EOD Scan:</span>
                        <span class="text-base font-black text-slate-900">
                            {{ $latest->signal_date->format('d M Y') }} ({{ $dowNames[$latest->dow] ?? '' }})
                        </span>
                        <span class="px-2.5 py-0.5 text-xs font-black rounded-full {{ $biasBadge }}">
                            {{ $latest->primary_bias }}
                        </span>
                        @if($latest->dte === 0)
                            <span class="px-2 py-0.5 text-[10px] font-bold uppercase rounded bg-purple-600 text-white">Expiry Day (DTE=0)</span>
                        @endif
                    </div>
                    <div class="flex flex-wrap gap-x-5 gap-y-1 text-xs text-slate-700 mt-2 font-mono">
                        <span>Close: <strong>{{ number_format((float)$latest->spot_close, 2) }}</strong></span>
                        <span>Range: <strong>{{ number_format((float)$latest->day_range_pct, 2) }}%</strong></span>
                        <span>DayRet: <strong>{{ sprintf('%+.2f%%', (float)$latest->day_ret_pct) }}</strong></span>
                        <span>C2C: <strong>{{ sprintf('%+.2f%%', (float)$latest->c2c_pct) }}</strong></span>
                        <span>PCR(15:25): <strong>{{ $latest->pcr_1525 !== null ? number_format((float)$latest->pcr_1525, 2) : '—' }}</strong></span>
                        <span>PCR ΔDay: <strong>{{ $latest->pcr_chg_day !== null ? sprintf('%+.2f', (float)$latest->pcr_chg_day) : '—' }}</strong></span>
                        <span>ATM Imb 30m: <strong>{{ $latest->atm_imbal_30m !== null ? sprintf('%+.2f', (float)$latest->atm_imbal_30m) : '—' }}</strong></span>
                        <span>OI Imb 30m: <strong>{{ $latest->oi_imbal_30m !== null ? sprintf('%+.2f', (float)$latest->oi_imbal_30m) : '—' }}</strong></span>
                        <span>Fut Day: <strong>{{ $latest->fut_buildup_day ?? '—' }}</strong></span>
                        <span>Fut 30m: <strong>{{ $latest->fut_buildup_30m ?? '—' }}</strong></span>
                    </div>
                </div>
            </div>

            @if(!empty($latest->matched_signals))
                <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-3">
                    @foreach($latest->matched_signals as $sig)
                        <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-2xs">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-black text-sm text-slate-900">{{ $sig['code'] }} · {{ $sig['name'] }}</span>
                                <span class="px-2 py-0.5 text-[10px] font-black rounded uppercase
                                    {{ $sig['direction'] === 'LONG' ? 'bg-emerald-100 text-emerald-800' : ($sig['direction'] === 'SHORT' ? 'bg-rose-100 text-rose-800' : 'bg-sky-100 text-sky-800') }}">
                                    {{ $sig['direction'] }} · Exit {{ $sig['exit_time'] }}
                                </span>
                            </div>
                            <p class="text-xs font-mono text-indigo-700 mt-1.5">{{ $sig['detail'] ?? $sig['condition_text'] }}</p>
                            <div class="mt-2.5 pt-2.5 border-t border-slate-100 text-xs text-slate-700 space-y-1">
                                <div><strong>Instrument:</strong> {{ $sig['instrument'] }}</div>
                                <div><strong>Risk/Reward:</strong> {{ $sig['sl_tp'] }}</div>
                                <div class="flex items-center gap-3 text-[11px] text-slate-500 pt-0.5">
                                    <span>Spot WR: <strong class="text-slate-800">{{ $sig['spot_wr'] }}%</strong></span>
                                    <span>SL/TP WR: <strong class="text-slate-800">{{ $sig['spot_sltp_wr'] }}%</strong></span>
                                    <span>ATM Opt WR: <strong class="{{ $sig['opt_wr'] >= 60 ? 'text-emerald-700' : 'text-rose-600' }}">{{ $sig['opt_wr'] }}%</strong></span>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="bg-white/80 rounded-xl border border-dashed border-slate-300 px-4 py-3 text-xs text-slate-600">
                    No validated setup triggered at 15:25 on {{ $latest->signal_date->format('d M Y') }}. Stand aside at tomorrow's open for these strategies.
                </div>
            @endif
        </div>
    @endif

    {{-- Rule Catalog & Live/Backtest Performance Cards --}}
    <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-xs">
        <div class="flex items-center justify-between flex-wrap gap-2 mb-3">
            <h2 class="text-sm font-black uppercase tracking-wider text-slate-800">Validated Rules & Instrument Reality Check</h2>
            <span class="text-[11px] text-amber-700 bg-amber-50 border border-amber-200 px-2.5 py-1 rounded-lg font-semibold">
                Tip: Buy ATM Options ONLY for 09:30/10:00 exits (S6, S1, S3, S2). For EOD holds (S4, S5), sell put spreads or trade futures to avoid IV crush/theta!
            </span>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 xl:grid-cols-7 gap-3">
            @foreach($rules as $code => $meta)
                @php
                    $st = $ruleStats[$code] ?? ['n' => $meta['sample_n'], 'hits' => 0, 'wr' => $meta['spot_wr'], 'avg_pts' => $meta['avg_pts']];
                    $isActiveFilter = $filterCode === $code;
                @endphp
                <a href="{{ route('eod-signals.index', ['symbol' => $symbol, 'code' => $isActiveFilter ? '' : $code]) }}"
                   class="block rounded-xl border p-3 transition {{ $isActiveFilter ? 'border-indigo-600 bg-indigo-50 ring-1 ring-indigo-500' : 'border-slate-200 hover:border-indigo-400 bg-slate-50/60' }}">
                    <div class="flex items-center justify-between gap-1">
                        <span class="text-xs font-black text-slate-900">{{ $code }}</span>
                        <span class="text-[9px] font-bold px-1.5 py-0.5 rounded uppercase
                            {{ $meta['direction'] === 'LONG' ? 'bg-emerald-100 text-emerald-700' : ($meta['direction'] === 'SHORT' ? 'bg-rose-100 text-rose-700' : 'bg-sky-100 text-sky-700') }}">
                            {{ $meta['direction'] === 'WATCH_SHORT' ? 'WATCH' : $meta['direction'] }}
                        </span>
                    </div>
                    <div class="text-[11px] font-bold text-slate-700 mt-1 leading-snug">{{ $meta['name'] }}</div>
                    <div class="mt-2 space-y-0.5 text-[10px] font-mono text-slate-600">
                        <div>DB Spot WR: <strong class="text-slate-900">{{ $st['wr'] }}%</strong> (N={{ $st['n'] }})</div>
                        <div>Avg Pts: <strong class="{{ $st['avg_pts'] >= 0 ? 'text-emerald-700' : 'text-rose-600' }}">{{ sprintf('%+.1f', $st['avg_pts']) }}</strong></div>
                        <div>ATM Opt WR: <strong class="{{ $meta['opt_wr'] >= 60 ? 'text-emerald-700' : 'text-rose-600' }}">{{ $meta['opt_wr'] }}%</strong></div>
                        <div>Exit: <strong>{{ $meta['exit_time'] }}</strong></div>
                    </div>
                </a>
            @endforeach
        </div>
    </div>

    {{-- Historical Triggered Signal Ledger --}}
    <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-xs">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-4">
            <h2 class="text-sm font-black uppercase tracking-wider text-slate-800">
                Historical Signal Ledger
                <span class="text-slate-400 font-semibold">({{ $totalSignalDays }} days matched{{ $filterCode ? " · Filter: $filterCode" : '' }})</span>
            </h2>
            <div class="flex items-center gap-2 flex-wrap">
                @foreach(['' => 'All', 'LONG' => 'LONG', 'SHORT' => 'SHORT', 'MIXED' => 'MIXED', 'WATCH_GAP' => 'WATCH GAP'] as $val => $lbl)
                    <a href="{{ route('eod-signals.index', array_filter(['symbol' => $symbol, 'code' => $filterCode, 'bias' => $val])) }}"
                       class="px-2.5 py-1 text-xs font-bold rounded-lg border transition
                       {{ $filterBias === $val ? 'bg-slate-900 text-white border-slate-900' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50' }}">
                        {{ $lbl }}
                    </a>
                @endforeach
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-xs border-collapse">
                <thead>
                    <tr class="bg-slate-100 text-slate-600 uppercase text-[10px] tracking-wider border-b border-slate-200">
                        <th class="py-2.5 px-3 text-left">Signal Date</th>
                        <th class="py-2.5 px-2 text-left">Bias</th>
                        <th class="py-2.5 px-2 text-left">Rules</th>
                        <th class="py-2.5 px-2 text-right">Range%</th>
                        <th class="py-2.5 px-2 text-right">C2C%</th>
                        <th class="py-2.5 px-2 text-right">PCR</th>
                        <th class="py-2.5 px-2 text-right">ATM30</th>
                        <th class="py-2.5 px-2 text-right">OI30</th>
                        <th class="py-2.5 px-2 text-left">Fut Day / 30m</th>
                        <th class="py-2.5 px-2 text-left">Next Day</th>
                        <th class="py-2.5 px-2 text-right">Gap</th>
                        <th class="py-2.5 px-2 text-right">O→09:30</th>
                        <th class="py-2.5 px-2 text-right">O→10:00</th>
                        <th class="py-2.5 px-2 text-right">O→Close</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 font-mono">
                    @forelse($signals as $row)
                        <tr class="hover:bg-slate-50 transition">
                            <td class="py-2 px-3 whitespace-nowrap font-bold text-slate-900">
                                {{ $row->signal_date->format('Y-m-d') }}
                                <span class="text-[10px] text-slate-400 ml-0.5">{{ $dowNames[$row->dow] ?? '' }}</span>
                                @if($row->dte === 0)
                                    <span class="ml-1 px-1 py-0.2 rounded bg-purple-100 text-purple-700 text-[9px] font-bold">EXP</span>
                                @endif
                            </td>
                            <td class="py-2 px-2">
                                <span class="px-2 py-0.5 rounded text-[10px] font-black
                                    {{ $row->primary_bias === 'LONG' ? 'bg-emerald-100 text-emerald-800' : ($row->primary_bias === 'SHORT' ? 'bg-rose-100 text-rose-800' : ($row->primary_bias === 'MIXED' ? 'bg-amber-100 text-amber-800' : 'bg-sky-100 text-sky-800')) }}">
                                    {{ $row->primary_bias }}
                                </span>
                            </td>
                            <td class="py-2 px-2">
                                <div class="flex flex-wrap gap-1">
                                    @foreach($row->matched_signals ?? [] as $s)
                                        <span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-800 text-[10px] font-bold border border-slate-200" title="{{ $s['name'] }}">
                                            {{ $s['code'] }}
                                        </span>
                                    @endforeach
                                </div>
                            </td>
                            <td class="py-2 px-2 text-right">{{ number_format((float)$row->day_range_pct, 2) }}%</td>
                            <td class="py-2 px-2 text-right {{ (float)$row->c2c_pct < 0 ? 'text-rose-600' : 'text-emerald-700' }}">{{ sprintf('%+.2f%%', (float)$row->c2c_pct) }}</td>
                            <td class="py-2 px-2 text-right">{{ $row->pcr_1525 !== null ? number_format((float)$row->pcr_1525, 2) : '—' }}</td>
                            <td class="py-2 px-2 text-right">{{ $row->atm_imbal_30m !== null ? sprintf('%+.2f', (float)$row->atm_imbal_30m) : '—' }}</td>
                            <td class="py-2 px-2 text-right">{{ $row->oi_imbal_30m !== null ? sprintf('%+.2f', (float)$row->oi_imbal_30m) : '—' }}</td>
                            <td class="py-2 px-2 text-[10px] text-slate-600 whitespace-nowrap">
                                {{ $row->fut_buildup_day ?? '—' }} / {{ $row->fut_buildup_30m ?? '—' }}
                            </td>
                            <td class="py-2 px-2 text-slate-500 whitespace-nowrap">{{ $row->next_trade_date?->format('Y-m-d') ?? 'Pending' }}</td>
                            <td class="py-2 px-2 text-right {{ ($row->next_gap_pts ?? 0) >= 0 ? 'text-emerald-700' : 'text-rose-600' }}">
                                {{ $row->next_gap_pts !== null ? sprintf('%+.0f', (float)$row->next_gap_pts) : '—' }}
                            </td>
                            <td class="py-2 px-2 text-right font-bold {{ ($row->next_0930_pts ?? 0) >= 0 ? 'text-emerald-700' : 'text-rose-600' }}">
                                {{ $row->next_0930_pts !== null ? sprintf('%+.0f', (float)$row->next_0930_pts) : '—' }}
                            </td>
                            <td class="py-2 px-2 text-right font-bold {{ ($row->next_1000_pts ?? 0) >= 0 ? 'text-emerald-700' : 'text-rose-600' }}">
                                {{ $row->next_1000_pts !== null ? sprintf('%+.0f', (float)$row->next_1000_pts) : '—' }}
                            </td>
                            <td class="py-2 px-2 text-right font-bold {{ ($row->next_o2c_pts ?? 0) >= 0 ? 'text-emerald-700' : 'text-rose-600' }}">
                                {{ $row->next_o2c_pts !== null ? sprintf('%+.0f', (float)$row->next_o2c_pts) : '—' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="14" class="py-8 text-center text-slate-400">No signals found. Run <code>php artisan eod:scan-next-day-signals --all</code> to backfill.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
document.getElementById('btn-run-scan')?.addEventListener('click', async function () {
    const btn = this;
    const status = document.getElementById('scan-status');
    const dateVal = document.getElementById('scan-date-input').value;
    btn.disabled = true;
    status.textContent = 'Scanning...';
    try {
        const res = await fetch('{{ route('api.eod-signals.run') }}', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            },
            body: JSON.stringify({ date: dateVal, symbol: '{{ $symbol }}' }),
        });
        const data = await res.json();
        if (!res.ok || !data.ok) {
            status.textContent = data.message || 'Scan failed';
            btn.disabled = false;
            return;
        }
        status.textContent = `Done: ${data.primary_bias} (${data.signal_count} rules). Reloading...`;
        setTimeout(() => window.location.reload(), 600);
    } catch (e) {
        status.textContent = 'Request error';
        btn.disabled = false;
    }
});
</script>
@endsection
