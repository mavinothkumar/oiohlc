@php
    $sentBadge = match($item->sentiment) {
        'bullish' => 'bg-emerald-100 text-emerald-800 border-emerald-200',
        'bearish' => 'bg-rose-100 text-rose-800 border-rose-200',
        default   => 'bg-slate-100 text-slate-600 border-slate-200',
    };
@endphp
<a href="{{ $item->url }}" target="_blank" rel="noopener noreferrer"
   class="block p-3 rounded-xl border border-slate-200/90 hover:border-indigo-300 hover:bg-indigo-50/20 transition group">
    <div class="flex flex-wrap items-center justify-between gap-2 text-[11px] text-slate-500 mb-1">
        <div class="flex items-center gap-1.5">
            <span class="font-bold text-slate-700">{{ $item->source }}</span>
            <span>&bull;</span>
            <span>{{ $item->published_at?->diffForHumans() }}</span>
        </div>
        <div class="flex items-center gap-1.5">
            <span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-700 font-semibold text-[10px]">{{ $item->category }}</span>
            <span class="px-1.5 py-0.5 rounded border text-[10px] font-bold uppercase {{ $sentBadge }}">{{ $item->sentiment }}</span>
        </div>
    </div>
    <h3 class="text-sm font-bold text-slate-900 group-hover:text-indigo-700 leading-snug">{{ $item->title }}</h3>
    @if($item->summary)
        <p class="mt-1 text-xs text-slate-600 line-clamp-2">{{ $item->summary }}</p>
    @endif
</a>
