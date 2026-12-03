@extends('layouts.app')

@section('title', 'Market Pulse & Economic Events')

@section('content')
<div class="max-w-[1600px] mx-auto px-2 sm:px-4 pb-10 space-y-5">

    <!-- Top Header & Controls -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-xs p-4 sm:p-5 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div>
            <div class="flex items-center gap-2.5">
                <span class="inline-flex items-center justify-center w-9 h-9 rounded-xl bg-indigo-600 text-white text-lg shadow-xs">🌐</span>
                <div>
                    <h1 class="text-xl sm:text-2xl font-extrabold text-slate-900 tracking-tight">
                        Market Pulse &amp; Economic Events
                    </h1>
                    <p class="text-xs text-slate-500 mt-0.5">
                        Auto-collected daily at <span class="font-semibold text-slate-700">08:30 IST</span> &bull;
                        One-time daily briefing at <span class="font-semibold text-slate-700">08:45 IST</span> (before 9:00 AM)
                        @if($lastFetchedAt)
                            &bull; Last updated: <span id="last-updated-label" class="font-mono text-slate-700">{{ $lastFetchedAt->format('d M Y, h:i A') }} IST</span>
                        @else
                            &bull; <span id="last-updated-label" class="font-mono text-amber-600">Not fetched yet</span>
                        @endif
                    </p>
                </div>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <button id="btn-enable-browser-notif" type="button"
                    class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-xs font-bold border border-slate-200 bg-slate-50 hover:bg-slate-100 text-slate-700 transition cursor-pointer">
                <span>🔔</span>
                <span id="browser-notif-label">Enable Browser Alerts</span>
            </button>

            <button id="btn-send-briefing" type="button"
                    class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-xs font-bold border border-amber-300 bg-amber-50 hover:bg-amber-100 text-amber-800 transition cursor-pointer">
                <span>📬</span>
                <span>Run Daily Briefing</span>
            </button>

            <button id="btn-refresh-pulse" type="button"
                    class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-bold bg-indigo-600 hover:bg-indigo-700 text-white shadow-xs transition cursor-pointer">
                <span id="refresh-spinner" class="hidden animate-spin">⟳</span>
                <span>Refresh News &amp; Events</span>
            </button>
        </div>
    </div>

    <!-- One-Time Daily Pre-Market Briefing Banner -->
    <div id="daily-briefing-card"
         class="rounded-2xl border {{ ($briefing && $briefing->acknowledged_at) ? 'border-slate-200 bg-white' : 'border-indigo-300 bg-gradient-to-br from-indigo-50/90 via-white to-amber-50/60 shadow-sm' }} p-4 sm:p-5">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-3 border-b border-slate-200/80">
            <div class="flex items-center gap-2.5">
                <span class="px-2.5 py-1 rounded-lg text-[11px] font-black uppercase tracking-wider {{ $briefing ? 'bg-emerald-100 text-emerald-800 border border-emerald-200' : 'bg-amber-100 text-amber-800 border border-amber-200' }}">
                    {{ $briefing ? '1-Time Daily Digest Active' : 'Pending 08:45 AM Digest' }}
                </span>
                <h2 class="text-sm sm:text-base font-bold text-slate-900" id="briefing-title">
                    {{ $briefing?->summary_title ?? "Today's Pre-Market Briefing (" . \Illuminate\Support\Carbon::now('Asia/Kolkata')->format('d M Y') . ')' }}
                </h2>
            </div>

            <div class="flex items-center gap-2">
                @if($briefing && $briefing->notified_at)
                    <span class="text-[11px] font-mono text-slate-500">
                        Notified: {{ $briefing->notified_at->copy()->setTimezone('Asia/Kolkata')->format('h:i A') }} IST
                    </span>
                @endif
                <button id="btn-ack-briefing" type="button"
                        class="{{ ($briefing && !$briefing->acknowledged_at) ? '' : 'hidden' }} px-3 py-1.5 rounded-lg text-xs font-bold bg-slate-900 hover:bg-slate-800 text-white transition cursor-pointer">
                    Mark as Read
                </button>
            </div>
        </div>

        <div id="briefing-body" class="grid grid-cols-1 lg:grid-cols-2 gap-4 mt-4">
            @php
                $bTodayEvents = $briefing?->payload['today_events'] ?? [];
                $bCompletedEvents = $briefing?->payload['completed_events'] ?? [];
            @endphp

            <!-- Expected Events Today -->
            <div class="bg-white/90 rounded-xl border border-slate-200/80 p-3.5">
                <div class="flex items-center justify-between mb-2.5">
                    <h3 class="text-xs font-black uppercase tracking-wider text-indigo-700">📅 Today's Expected Top Events</h3>
                    <span class="text-[11px] font-semibold text-slate-500">{{ count($bTodayEvents) }} scheduled</span>
                </div>
                <div id="briefing-today-list" class="space-y-2 max-h-60 overflow-y-auto pr-1">
                    @forelse($bTodayEvents as $ev)
                        <div class="p-2.5 rounded-lg bg-slate-50 border border-slate-200/70 text-xs">
                            <div class="flex items-center justify-between gap-2">
                                <div class="font-bold text-slate-800">
                                    <span class="inline-block px-1.5 py-0.5 rounded bg-slate-200 text-slate-700 font-mono text-[10px] mr-1">{{ $ev['country'] }}</span>
                                    {{ $ev['title'] }}
                                </div>
                                <span class="shrink-0 font-mono text-[11px] text-slate-500">{{ $ev['time_ist'] }}</span>
                            </div>
                            <div class="mt-1 flex flex-wrap items-center gap-2 text-[11px] text-slate-600">
                                <span>Expected: <strong class="text-slate-900">{{ $ev['forecast'] ?? 'N/A' }}</strong></span>
                                <span>Prev: <strong>{{ $ev['previous'] ?? 'N/A' }}</strong></span>
                                @if(!empty($ev['actual']))
                                    <span class="text-emerald-700 font-bold">Actual: {{ $ev['actual'] }}</span>
                                @endif
                            </div>
                            <p class="mt-1 text-[11px] text-slate-600 leading-snug">{{ $ev['market_reaction'] ?? $ev['expected_reaction'] }}</p>
                        </div>
                    @empty
                        <p class="text-xs text-slate-500 italic">No High/Medium rated events in today's digest yet. Click "Refresh News &amp; Events" or "Run Daily Briefing".</p>
                    @endforelse
                </div>
            </div>

            <!-- Completed Outcomes & Market Reaction -->
            <div class="bg-white/90 rounded-xl border border-slate-200/80 p-3.5">
                <div class="flex items-center justify-between mb-2.5">
                    <h3 class="text-xs font-black uppercase tracking-wider text-emerald-700">⚡ Completed Outcomes &amp; Market Reaction</h3>
                    <span class="text-[11px] font-semibold text-slate-500">Last 24h</span>
                </div>
                <div id="briefing-completed-list" class="space-y-2 max-h-60 overflow-y-auto pr-1">
                    @forelse($bCompletedEvents as $ev)
                        @php
                            $biasColor = match($ev['reaction_bias'] ?? 'neutral') {
                                'bullish'  => 'bg-emerald-100 text-emerald-800 border-emerald-200',
                                'bearish'  => 'bg-rose-100 text-rose-800 border-rose-200',
                                'volatile' => 'bg-amber-100 text-amber-800 border-amber-200',
                                default    => 'bg-slate-100 text-slate-700 border-slate-200',
                            };
                        @endphp
                        <div class="p-2.5 rounded-lg bg-slate-50 border border-slate-200/70 text-xs">
                            <div class="flex items-center justify-between gap-2">
                                <div class="font-bold text-slate-800">
                                    <span class="inline-block px-1.5 py-0.5 rounded bg-slate-200 text-slate-700 font-mono text-[10px] mr-1">{{ $ev['country'] }}</span>
                                    {{ $ev['title'] }}
                                </div>
                                <span class="shrink-0 px-2 py-0.5 rounded-full border text-[10px] font-extrabold uppercase {{ $biasColor }}">
                                    {{ $ev['reaction_bias'] ?? 'neutral' }}
                                </span>
                            </div>
                            <div class="mt-1 flex flex-wrap items-center gap-3 text-[11px]">
                                <span>Actual: <strong class="text-slate-900">{{ $ev['actual'] }}</strong></span>
                                <span class="text-slate-600">Exp: <strong>{{ $ev['forecast'] ?? 'N/A' }}</strong></span>
                                <span class="text-slate-500">Prev: {{ $ev['previous'] ?? 'N/A' }}</span>
                            </div>
                            <p class="mt-1 text-[11px] text-slate-700 leading-snug">{{ $ev['market_reaction'] }}</p>
                        </div>
                    @empty
                        <p class="text-xs text-slate-500 italic">No recently completed top-rated events recorded in the last 24 hours.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    <!-- Top-Rated Economic Events by Date & Event Name -->
    <section class="bg-white rounded-2xl border border-slate-200 shadow-xs p-4 sm:p-5">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3 pb-4 border-b border-slate-200">
            <div>
                <h2 class="text-lg font-extrabold text-slate-900 flex items-center gap-2">
                    <span>📊</span>
                    <span>Top-Rated Economic Events (By Date &amp; Event Name)</span>
                </h2>
                <p class="text-xs text-slate-500 mt-0.5">All times in IST (Asia/Kolkata). Includes expected values, actual outcomes, and likely market reaction.</p>
            </div>

            <!-- Filters -->
            <div class="flex flex-wrap items-center gap-2">
                <input id="filter-search" type="text" placeholder="Search event name or country..."
                       class="px-3 py-1.5 rounded-xl border border-slate-300 text-xs focus:outline-none focus:ring-2 focus:ring-indigo-500 w-52">

                <select id="filter-region" class="px-3 py-1.5 rounded-xl border border-slate-300 text-xs bg-white font-semibold text-slate-700">
                    <option value="all">All Regions (India + Global)</option>
                    <option value="india">India Only (IN)</option>
                    <option value="global">Global Only (US/EU/UK/JP/CN)</option>
                </select>

                <select id="filter-importance" class="px-3 py-1.5 rounded-xl border border-slate-300 text-xs bg-white font-semibold text-slate-700">
                    <option value="top" selected>Top Rated (High + Medium)</option>
                    <option value="high">High Impact Only</option>
                    <option value="all">All Ratings (Incl. Low)</option>
                </select>

                <select id="filter-status" class="px-3 py-1.5 rounded-xl border border-slate-300 text-xs bg-white font-semibold text-slate-700">
                    <option value="all">All Status</option>
                    <option value="upcoming">Upcoming</option>
                    <option value="completed">Completed</option>
                </select>

                <label class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border border-slate-300 bg-slate-50 hover:bg-slate-100 text-xs font-semibold text-slate-700 cursor-pointer select-none">
                    <input id="filter-show-completed" type="checkbox" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                    <span>Show Completed</span>
                </label>

                <input id="filter-date" type="date" class="px-2.5 py-1.5 rounded-xl border border-slate-300 text-xs bg-white text-slate-700">
                <button id="btn-clear-date" type="button" class="text-xs text-indigo-600 hover:underline font-semibold hidden cursor-pointer">Clear Date</button>
            </div>
        </div>

        <div id="events-container" class="mt-4 space-y-5">
            <!-- Populated via JS for fast filtering, with initial server-rendered fallback -->
            <div class="text-xs text-slate-500 py-6 text-center">Loading events...</div>
        </div>
    </section>

    <!-- Top Trending Market News: India-Wise & Global-Wise -->
    <section class="grid grid-cols-1 lg:grid-cols-2 gap-5">
        <!-- India-Wise Trending News -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs p-4 sm:p-5 flex flex-col">
            <div class="flex items-center justify-between pb-3 border-b border-slate-200">
                <div class="flex items-center gap-2">
                    <span class="px-2 py-0.5 rounded-md bg-orange-100 text-orange-800 border border-orange-200 text-xs font-black">IN</span>
                    <h2 class="text-base sm:text-lg font-extrabold text-slate-900">India Market Trending News</h2>
                </div>
                <span id="india-news-count" class="text-xs font-semibold text-slate-500">{{ $indiaNews->count() }} stories</span>
            </div>
            <div id="india-news-list" class="mt-3 space-y-3 max-h-[680px] overflow-y-auto pr-1">
                @forelse($indiaNews as $item)
                    @include('market-pulse._news_card', ['item' => $item])
                @empty
                    <p class="text-xs text-slate-500 py-8 text-center">No India market news yet. Click "Refresh News &amp; Events" above.</p>
                @endforelse
            </div>
        </div>

        <!-- Global-Wise Trending News -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs p-4 sm:p-5 flex flex-col">
            <div class="flex items-center justify-between pb-3 border-b border-slate-200">
                <div class="flex items-center gap-2">
                    <span class="px-2 py-0.5 rounded-md bg-sky-100 text-sky-800 border border-sky-200 text-xs font-black">GLOBAL</span>
                    <h2 class="text-base sm:text-lg font-extrabold text-slate-900">Global Market Trending News</h2>
                </div>
                <span id="global-news-count" class="text-xs font-semibold text-slate-500">{{ $globalNews->count() }} stories</span>
            </div>
            <div id="global-news-list" class="mt-3 space-y-3 max-h-[680px] overflow-y-auto pr-1">
                @forelse($globalNews as $item)
                    @include('market-pulse._news_card', ['item' => $item])
                @empty
                    <p class="text-xs text-slate-500 py-8 text-center">No Global market news yet. Click "Refresh News &amp; Events" above.</p>
                @endforelse
            </div>
        </div>
    </section>

</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const csrf = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    const todayIst = @json($todayIst);

    const els = {
        search: document.getElementById('filter-search'),
        region: document.getElementById('filter-region'),
        importance: document.getElementById('filter-importance'),
        status: document.getElementById('filter-status'),
        showCompleted: document.getElementById('filter-show-completed'),
        date: document.getElementById('filter-date'),
        clearDate: document.getElementById('btn-clear-date'),
        eventsContainer: document.getElementById('events-container'),
        indiaList: document.getElementById('india-news-list'),
        globalList: document.getElementById('global-news-list'),
        indiaCount: document.getElementById('india-news-count'),
        globalCount: document.getElementById('global-news-count'),
        btnRefresh: document.getElementById('btn-refresh-pulse'),
        spinner: document.getElementById('refresh-spinner'),
        lastUpdated: document.getElementById('last-updated-label'),
        btnAck: document.getElementById('btn-ack-briefing'),
        btnSendBriefing: document.getElementById('btn-send-briefing'),
        btnNotif: document.getElementById('btn-enable-browser-notif'),
        notifLabel: document.getElementById('browser-notif-label'),
    };

    function escapeHtml(str) {
        if (str === null || str === undefined) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function renderEvents(events) {
        if (!events || events.length === 0) {
            els.eventsContainer.innerHTML = '<div class="text-xs text-slate-500 py-8 text-center bg-slate-50 rounded-xl border border-dashed border-slate-300">No economic events match your current filters. Try changing Rating to "All Ratings" or click "Refresh News & Events".</div>';
            return;
        }

        const groups = {};
        events.forEach(ev => {
            if (!groups[ev.event_date]) {
                groups[ev.event_date] = { label: ev.event_date_label, items: [] };
            }
            groups[ev.event_date].items.push(ev);
        });

        let html = '';
        Object.keys(groups).sort().forEach(dateKey => {
            const g = groups[dateKey];
            const isToday = dateKey === todayIst;
            html += `
                <div class="rounded-xl border ${isToday ? 'border-indigo-300 bg-indigo-50/20' : 'border-slate-200'} overflow-hidden">
                    <div class="px-4 py-2.5 ${isToday ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-800'} flex items-center justify-between">
                        <div class="font-extrabold text-xs sm:text-sm flex items-center gap-2">
                            <span>${escapeHtml(g.label)}</span>
                            ${isToday ? '<span class="px-2 py-0.5 rounded-full bg-white/20 text-white text-[10px] uppercase tracking-wider">Today</span>' : ''}
                        </div>
                        <span class="text-[11px] font-semibold opacity-80">${g.items.length} events</span>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse text-xs">
                            <thead>
                                <tr class="bg-slate-50 text-slate-500 border-b border-slate-200 text-[11px] uppercase tracking-wider">
                                    <th class="py-2 px-3">Time (IST)</th>
                                    <th class="py-2 px-3">Region</th>
                                    <th class="py-2 px-3">Rating</th>
                                    <th class="py-2 px-3">Event Name</th>
                                    <th class="py-2 px-3">Expected</th>
                                    <th class="py-2 px-3">Previous</th>
                                    <th class="py-2 px-3">Actual / Outcome</th>
                                    <th class="py-2 px-3 min-w-[280px]">Expected / Actual Market Reaction</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 bg-white">
            `;

            g.items.forEach(ev => {
                const ratingBadge = ev.importance === 1
                    ? '<span class="px-2 py-0.5 rounded-full bg-rose-100 text-rose-800 border border-rose-200 font-black text-[10px]">HIGH</span>'
                    : (ev.importance === 0
                        ? '<span class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 border border-amber-200 font-bold text-[10px]">MED</span>'
                        : '<span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-600 border border-slate-200 font-semibold text-[10px]">LOW</span>');

                const countryBadge = ev.country === 'IN'
                    ? '<span class="px-2 py-0.5 rounded bg-orange-100 text-orange-800 font-mono font-bold text-[11px]">🇮🇳 IN</span>'
                    : `<span class="px-2 py-0.5 rounded bg-sky-100 text-sky-800 font-mono font-bold text-[11px]">${escapeHtml(ev.country)}</span>`;

                let actualCell = '<span class="text-slate-400 italic">Upcoming</span>';
                if (ev.status === 'completed') {
                    const outColor = ev.outcome_status === 'beat'
                        ? 'bg-emerald-100 text-emerald-800'
                        : (ev.outcome_status === 'missed' ? 'bg-rose-100 text-rose-800' : 'bg-slate-100 text-slate-700');
                    actualCell = `
                        <div class="font-extrabold text-slate-900">${escapeHtml(ev.actual)}</div>
                        <span class="inline-block mt-0.5 px-1.5 py-0.2 rounded text-[10px] font-bold uppercase ${outColor}">${escapeHtml(ev.outcome_status)}</span>
                    `;
                }

                const biasBadge = ev.status === 'completed'
                    ? (ev.reaction_bias === 'bullish'
                        ? '<span class="inline-block mr-1 px-1.5 py-0.2 rounded bg-emerald-100 text-emerald-800 font-extrabold text-[10px] uppercase">Bullish</span>'
                        : (ev.reaction_bias === 'bearish'
                            ? '<span class="inline-block mr-1 px-1.5 py-0.2 rounded bg-rose-100 text-rose-800 font-extrabold text-[10px] uppercase">Bearish</span>'
                            : '<span class="inline-block mr-1 px-1.5 py-0.2 rounded bg-amber-100 text-amber-800 font-extrabold text-[10px] uppercase">Volatile</span>'))
                    : '';

                html += `
                    <tr class="hover:bg-slate-50/80 transition">
                        <td class="py-2.5 px-3 font-mono text-slate-600 whitespace-nowrap">${escapeHtml(ev.time_ist)}</td>
                        <td class="py-2.5 px-3 whitespace-nowrap">${countryBadge}</td>
                        <td class="py-2.5 px-3 whitespace-nowrap">${ratingBadge}</td>
                        <td class="py-2.5 px-3">
                            <div class="font-bold text-slate-900">${escapeHtml(ev.title)}</div>
                            ${ev.period ? `<div class="text-[10px] text-slate-400">${escapeHtml(ev.period)}</div>` : ''}
                        </td>
                        <td class="py-2.5 px-3 font-mono font-semibold text-slate-800 whitespace-nowrap">${escapeHtml(ev.forecast ?? '—')}</td>
                        <td class="py-2.5 px-3 font-mono text-slate-500 whitespace-nowrap">${escapeHtml(ev.previous ?? '—')}</td>
                        <td class="py-2.5 px-3 whitespace-nowrap">${actualCell}</td>
                        <td class="py-2.5 px-3 text-[11px] text-slate-700 leading-snug">${biasBadge}${escapeHtml(ev.market_reaction)}</td>
                    </tr>
                `;
            });

            html += `</tbody></table></div></div>`;
        });

        els.eventsContainer.innerHTML = html;
    }

    function renderNewsList(container, countEl, items) {
        countEl.textContent = `${items.length} stories`;
        if (!items.length) {
            container.innerHTML = '<p class="text-xs text-slate-500 py-8 text-center">No matching stories found.</p>';
            return;
        }

        container.innerHTML = items.map(n => {
            const sentBadge = n.sentiment === 'bullish'
                ? 'bg-emerald-100 text-emerald-800 border-emerald-200'
                : (n.sentiment === 'bearish' ? 'bg-rose-100 text-rose-800 border-rose-200' : 'bg-slate-100 text-slate-600 border-slate-200');

            return `
                <a href="${escapeHtml(n.url)}" target="_blank" rel="noopener noreferrer"
                   class="block p-3 rounded-xl border border-slate-200/90 hover:border-indigo-300 hover:bg-indigo-50/20 transition group">
                    <div class="flex flex-wrap items-center justify-between gap-2 text-[11px] text-slate-500 mb-1">
                        <div class="flex items-center gap-1.5">
                            <span class="font-bold text-slate-700">${escapeHtml(n.source)}</span>
                            <span>&bull;</span>
                            <span>${escapeHtml(n.time_ago || n.published_at || '')}</span>
                        </div>
                        <div class="flex items-center gap-1.5">
                            <span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-700 font-semibold text-[10px]">${escapeHtml(n.category)}</span>
                            <span class="px-1.5 py-0.5 rounded border text-[10px] font-bold uppercase ${sentBadge}">${escapeHtml(n.sentiment)}</span>
                        </div>
                    </div>
                    <h3 class="text-sm font-bold text-slate-900 group-hover:text-indigo-700 leading-snug">${escapeHtml(n.title)}</h3>
                    ${n.summary ? `<p class="mt-1 text-xs text-slate-600 line-clamp-2">${escapeHtml(n.summary)}</p>` : ''}
                </a>
            `;
        }).join('');
    }

    async function loadData() {
        const params = new URLSearchParams({
            region: els.region.value,
            importance: els.importance.value,
            status: els.status.value,
            show_completed: els.showCompleted.checked ? '1' : '0',
            search: els.search.value,
            date: els.date.value,
        });

        const res = await fetch(`{{ route('market-pulse.data') }}?${params.toString()}`);
        const data = await res.json();
        renderEvents(data.events);
        renderNewsList(els.indiaList, els.indiaCount, data.india_news);
        renderNewsList(els.globalList, els.globalCount, data.global_news);
        maybeFireDailyBrowserNotification(data.briefing);
    }

    function maybeFireDailyBrowserNotification(briefing) {
        if (!briefing || !briefing.notified_at || !('Notification' in window)) return;
        if (Notification.permission !== 'granted') return;

        const key = `market_pulse_notified_${briefing.briefing_date}`;
        if (localStorage.getItem(key)) return;

        const todayCount = (briefing.payload?.today_events || []).length;
        const completedCount = (briefing.payload?.completed_events || []).length;
        new Notification('Daily Pre-Market Briefing', {
            body: `${todayCount} top events today, ${completedCount} completed outcomes & market reaction ready.`,
        });
        localStorage.setItem(key, '1');
    }

    function updateNotifButton() {
        if (!('Notification' in window)) {
            els.notifLabel.textContent = 'Browser Alerts Unsupported';
            return;
        }
        if (Notification.permission === 'granted') {
            els.notifLabel.textContent = 'Browser Alerts Enabled';
        } else if (Notification.permission === 'denied') {
            els.notifLabel.textContent = 'Browser Alerts Blocked';
        }
    }

    els.btnNotif.addEventListener('click', async () => {
        if (!('Notification' in window)) return;
        await Notification.requestPermission();
        updateNotifButton();
    });

    els.btnRefresh.addEventListener('click', async () => {
        els.spinner.classList.remove('hidden');
        els.btnRefresh.disabled = true;
        try {
            const res = await fetch(`{{ route('market-pulse.refresh') }}`, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
            });
            const data = await res.json();
            if (data.refreshed_at && els.lastUpdated) {
                els.lastUpdated.textContent = data.refreshed_at;
            }
            await loadData();
        } finally {
            els.spinner.classList.add('hidden');
            els.btnRefresh.disabled = false;
        }
    });

    els.btnSendBriefing.addEventListener('click', async () => {
        els.btnSendBriefing.disabled = true;
        try {
            const res = await fetch(`{{ route('market-pulse.briefing.send') }}`, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrf, 'Content-Type': 'application/json', 'Accept': 'application/json' },
                body: JSON.stringify({ force: false }),
            });
            const data = await res.json();
            alert(data.sent ? 'Daily Briefing generated & dispatched!' : (data.reason || 'Already sent today.'));
            window.location.reload();
        } finally {
            els.btnSendBriefing.disabled = false;
        }
    });

    if (els.btnAck) {
        els.btnAck.addEventListener('click', async () => {
            await fetch(`{{ route('market-pulse.briefing.acknowledge') }}`, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
            });
            els.btnAck.classList.add('hidden');
            document.getElementById('daily-briefing-card').classList.remove('border-indigo-300', 'bg-gradient-to-br');
            document.getElementById('daily-briefing-card').classList.add('border-slate-200', 'bg-white');
        });
    }

    let searchTimer = null;
    els.search.addEventListener('input', () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(loadData, 250);
    });
    [els.region, els.importance].forEach(el => el.addEventListener('change', loadData));
    els.status.addEventListener('change', () => {
        if (els.status.value === 'completed') {
            els.showCompleted.checked = true;
        } else if (els.status.value === 'upcoming') {
            els.showCompleted.checked = false;
        }
        loadData();
    });
    els.showCompleted.addEventListener('change', () => {
        if (!els.showCompleted.checked && els.status.value === 'completed') {
            els.status.value = 'all';
        }
        loadData();
    });
    els.date.addEventListener('change', () => {
        els.clearDate.classList.toggle('hidden', !els.date.value);
        loadData();
    });
    els.clearDate.addEventListener('click', () => {
        els.date.value = '';
        els.clearDate.classList.add('hidden');
        loadData();
    });

    updateNotifButton();
    loadData();
});
</script>
@endsection
