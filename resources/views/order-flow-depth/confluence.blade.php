@extends('layouts.app')

@section('title', 'Nifty 50 ↔ Bank Nifty Dual 30-DOM Confluence')

@push('styles')
<style>
    body { background-color: #090d16 !important; }
    .custom-scrollbar { scrollbar-width: thin; scrollbar-color: #334155 #090d16; }
    .custom-scrollbar::-webkit-scrollbar { width: 6px; height: 6px; }
    .custom-scrollbar::-webkit-scrollbar-track { background: #090d16; }
    .custom-scrollbar::-webkit-scrollbar-thumb { background: #334155; border-radius: 4px; }
</style>
@endpush

@section('content')
<div class="w-full px-2 sm:px-4 py-2 space-y-3 text-slate-100 font-sans">

    <div class="bg-slate-900 border border-amber-500/40 rounded-xl px-4 py-3 shadow-lg">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center flex-wrap gap-2.5">
                <a href="{{ route('order-flow-depth.index') }}" class="px-2.5 py-1 rounded-lg bg-slate-950 border border-slate-700 hover:border-emerald-500 text-slate-300 text-xs font-bold">← Nifty DOM</a>
                <a href="{{ route('banknifty-order-flow-depth.index') }}" class="px-2.5 py-1 rounded-lg bg-slate-950 border border-indigo-500/50 hover:border-indigo-400 text-indigo-300 text-xs font-bold">🏦 BNF DOM</a>
                <a href="{{ route('order-flow-depth.confluence-lab', ['date' => $selectedDate]) }}" class="px-2.5 py-1 rounded-lg bg-amber-950/70 border border-amber-500/60 hover:border-amber-400 text-amber-200 text-xs font-bold">🧪 Lab</a>
                <div>
                    <h1 class="text-base font-black bg-gradient-to-r from-emerald-300 via-amber-300 to-indigo-300 bg-clip-text text-transparent">
                        ⚖️ NIFTY 50 ↔ BANK NIFTY DUAL 30-DOM CONFLUENCE
                    </h1>
                    <p class="text-[11px] text-slate-400">Minute-by-minute alignment & divergence check across live and archived history tables</p>
                </div>
            </div>
            <form method="GET" action="{{ route('order-flow-depth.confluence') }}" class="flex items-center gap-2">
                <input type="date" name="date" value="{{ $selectedDate }}" max="{{ $todayDate }}" onchange="this.form.submit()" class="bg-slate-950 border border-slate-700 rounded-lg px-2.5 py-1 text-xs font-mono font-bold text-amber-300">
                <button type="submit" class="px-3 py-1 rounded-lg bg-amber-600 hover:bg-amber-500 text-white text-xs font-bold cursor-pointer">Load</button>
            </form>
        </div>

        <div class="mt-2.5 pt-2 border-t border-slate-800 flex items-center flex-wrap gap-1.5">
            <span class="text-[10px] uppercase font-bold text-slate-400 mr-1">Dates:</span>
            @foreach($availableDates as $d)
                <a href="{{ route('order-flow-depth.confluence', ['date' => $d]) }}" class="px-2 py-0.5 rounded border text-[11px] font-mono font-bold {{ $d === $selectedDate ? 'bg-amber-500/20 border-amber-400 text-amber-200' : 'bg-slate-950 border-slate-800 text-slate-400 hover:text-white' }}">
                    {{ $d }}
                </a>
            @endforeach
        </div>
    </div>

    <div class="grid grid-cols-2 sm:grid-cols-5 gap-2">
        <div class="bg-slate-900 border border-slate-800 rounded-lg px-3 py-2">
            <div class="text-[10px] uppercase font-bold text-slate-400">Total Minutes</div>
            <div class="text-base font-black font-mono text-white">{{ $stats['total'] }}</div>
        </div>
        <div class="bg-slate-900 border border-slate-800 rounded-lg px-3 py-2">
            <div class="text-[10px] uppercase font-bold text-slate-400">Both Present</div>
            <div class="text-base font-black font-mono text-cyan-300">{{ $stats['both'] }}</div>
        </div>
        <div class="bg-slate-900 border border-emerald-500/40 rounded-lg px-3 py-2">
            <div class="text-[10px] uppercase font-bold text-emerald-400">Bull Aligned</div>
            <div class="text-base font-black font-mono text-emerald-300">{{ $stats['bull_align'] }}</div>
        </div>
        <div class="bg-slate-900 border border-rose-500/40 rounded-lg px-3 py-2">
            <div class="text-[10px] uppercase font-bold text-rose-400">Bear Aligned</div>
            <div class="text-base font-black font-mono text-rose-300">{{ $stats['bear_align'] }}</div>
        </div>
        <div class="bg-slate-900 border border-amber-500/40 rounded-lg px-3 py-2">
            <div class="text-[10px] uppercase font-bold text-amber-400">Divergent</div>
            <div class="text-base font-black font-mono text-amber-300">{{ $stats['diverge'] }}</div>
        </div>
    </div>

    <div class="bg-slate-900 border border-slate-800 rounded-xl overflow-hidden shadow-lg">
        <div class="overflow-x-auto max-h-[72vh] custom-scrollbar">
            <table class="w-full text-[11px] font-mono border-collapse">
                <thead class="sticky top-0 bg-slate-950 text-slate-300 text-[10px] uppercase border-b border-slate-700">
                    <tr>
                        <th class="px-2 py-2 text-left">Time</th>
                        <th class="px-2 py-2 text-center">Alignment</th>
                        <th class="px-2 py-2 text-right text-emerald-300">NIFTY LTP</th>
                        <th class="px-2 py-2 text-right text-emerald-300">NIFTY 1m Δ</th>
                        <th class="px-2 py-2 text-right text-emerald-300">NIFTY OBI</th>
                        <th class="px-2 py-2 text-center text-emerald-300">NIFTY Ice/Spf</th>
                        <th class="px-2 py-2 text-right text-indigo-300">BNF LTP</th>
                        <th class="px-2 py-2 text-right text-indigo-300">BNF 1m Δ</th>
                        <th class="px-2 py-2 text-right text-indigo-300">BNF OBI</th>
                        <th class="px-2 py-2 text-center text-indigo-300">BNF Ice/Spf</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/70">
                    @forelse($aligned as $row)
                        @php
                            $n = $row['nifty'];
                            $b = $row['banknifty'];
                            $al = $row['alignment'];
                            $badge = match ($al) {
                                'BULL_ALIGN' => 'bg-emerald-500/20 text-emerald-300 border-emerald-500/50',
                                'BEAR_ALIGN' => 'bg-rose-500/20 text-rose-300 border-rose-500/50',
                                'DIVERGE'    => 'bg-amber-500/20 text-amber-300 border-amber-500/50',
                                'NEUTRAL'    => 'bg-slate-800 text-slate-300 border-slate-700',
                                default      => 'bg-slate-950 text-slate-500 border-slate-800',
                            };
                        @endphp
                        <tr class="hover:bg-slate-800/50">
                            <td class="px-2 py-1.5 font-black text-cyan-300">{{ $row['minute_time'] }}</td>
                            <td class="px-2 py-1.5 text-center">
                                <span class="px-1.5 py-0.5 rounded border text-[9.5px] font-bold {{ $badge }}">{{ $al }}</span>
                            </td>
                            <td class="px-2 py-1.5 text-right text-white">{{ $n ? number_format((float) $n->ltp, 2) : '--' }}</td>
                            <td class="px-2 py-1.5 text-right {{ $n && $n->min_net_delta >= 0 ? 'text-emerald-400' : 'text-rose-400' }}">{{ $n ? number_format((int) $n->min_net_delta) : '--' }}</td>
                            <td class="px-2 py-1.5 text-right text-slate-200">{{ $n ? number_format((float) $n->obi_ratio, 2) . 'x' : '--' }}</td>
                            <td class="px-2 py-1.5 text-center text-cyan-300">{{ $n ? "{$n->iceberg_count}/{$n->spoof_count}" : '--' }}</td>
                            <td class="px-2 py-1.5 text-right text-white">{{ $b ? number_format((float) $b->ltp, 2) : '--' }}</td>
                            <td class="px-2 py-1.5 text-right {{ $b && $b->min_net_delta >= 0 ? 'text-emerald-400' : 'text-rose-400' }}">{{ $b ? number_format((int) $b->min_net_delta) : '--' }}</td>
                            <td class="px-2 py-1.5 text-right text-slate-200">{{ $b ? number_format((float) $b->obi_ratio, 2) . 'x' : '--' }}</td>
                            <td class="px-2 py-1.5 text-center text-indigo-300">{{ $b ? "{$b->iceberg_count}/{$b->spoof_count}" : '--' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="10" class="px-4 py-10 text-center text-slate-500">No snapshots recorded yet for {{ $selectedDate }}.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
