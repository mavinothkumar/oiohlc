@extends('layouts.app')

@section('title', 'Market Pulse & Economic Events')

@section('content')
<!-- Enterprise Toast Notification Stack -->
<div id="enterprise-toast-container" class="fixed top-16 right-4 z-50 flex flex-col gap-3 w-[400px] max-w-[92vw] pointer-events-none"></div>

<div class="w-full px-2 sm:px-4 pb-10 space-y-5">

    <!-- Top Header & Controls -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-xs p-4 sm:p-5 flex flex-col xl:flex-row xl:items-center xl:justify-between gap-4">
        <div>
            <div class="flex items-center gap-3">
                <span class="inline-flex items-center justify-center w-10 h-10 rounded-xl bg-indigo-600 text-white text-xl shadow-xs">🌐</span>
                <div>
                    <h1 class="text-xl sm:text-2xl font-extrabold text-slate-900 tracking-tight">
                        Market Pulse &amp; Economic Events
                    </h1>
                    <p class="text-xs sm:text-sm text-slate-500 mt-0.5">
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

        <div class="flex flex-wrap items-center gap-2.5">
            <button id="btn-enable-browser-notif" type="button"
                    class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl text-xs sm:text-sm font-bold border border-slate-200 bg-slate-50 hover:bg-slate-100 text-slate-700 transition cursor-pointer">
                <span id="browser-notif-icon">🔔</span>
                <span id="browser-notif-label">Enable Browser Alerts</span>
            </button>

            <button id="btn-send-briefing" type="button"
                    class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl text-xs sm:text-sm font-bold border border-amber-300 bg-amber-50 hover:bg-amber-100 text-amber-800 transition cursor-pointer">
                <span>📬</span>
                <span>Run Daily Briefing</span>
            </button>

            <button id="btn-refresh-pulse" type="button"
                    class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs sm:text-sm font-bold bg-indigo-600 hover:bg-indigo-700 disabled:opacity-60 text-white shadow-xs transition cursor-pointer">
                <svg id="refresh-icon" class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M21 12a9 9 0 1 1-2.64-6.36"/>
                    <polyline points="21 3 21 9 15 9"/>
                </svg>
                <span id="refresh-btn-text">Refresh News &amp; Events</span>
            </button>
        </div>
    </div>

    <!-- One-Time Daily Pre-Market Briefing Banner -->
    <div id="daily-briefing-card"
         class="rounded-2xl border {{ ($briefing && $briefing->acknowledged_at) ? 'border-slate-200 bg-white' : 'border-indigo-300 bg-gradient-to-br from-indigo-50/90 via-white to-amber-50/60 shadow-sm' }} p-4 sm:p-5">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-3 border-b border-slate-200/80">
            <div class="flex flex-wrap items-center gap-2.5">
                <span class="px-2.5 py-1 rounded-lg text-xs font-black uppercase tracking-wider {{ $briefing ? 'bg-emerald-100 text-emerald-800 border border-emerald-200' : 'bg-amber-100 text-amber-800 border border-amber-200' }}">
                    {{ $briefing ? '1-Time Daily Digest Active' : 'Pending 08:45 AM Digest' }}
                </span>
                <h2 class="text-base sm:text-lg font-bold text-slate-900" id="briefing-title">
                    {{ $briefing?->summary_title ?? "Today's Pre-Market Briefing (" . \Illuminate\Support\Carbon::now('Asia/Kolkata')->format('d M Y') . ')' }}
                </h2>
            </div>

            <div class="flex items-center gap-3">
                @if($briefing && $briefing->notified_at)
                    <span class="text-xs font-mono text-slate-500">
                        Notified: {{ $briefing->notified_at->copy()->setTimezone('Asia/Kolkata')->format('h:i A') }} IST
                    </span>
                @endif
                <button id="btn-ack-briefing" type="button"
                        class="{{ ($briefing && !$briefing->acknowledged_at) ? '' : 'hidden' }} px-3.5 py-1.5 rounded-lg text-xs sm:text-sm font-bold bg-slate-900 hover:bg-slate-800 text-white transition cursor-pointer">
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
            <div class="bg-white/95 rounded-xl border border-slate-200/80 p-4">
                <div class="flex items-center justify-between mb-3">
                    <h3 class="text-xs sm:text-sm font-black uppercase tracking-wider text-indigo-700">📅 Today's Expected Top Events</h3>
                    <span class="text-xs font-semibold text-slate-500">{{ count($bTodayEvents) }} scheduled</span>
                </div>
                <div id="briefing-today-list" class="space-y-2.5 max-h-64 overflow-y-auto pr-1">
                    @forelse($bTodayEvents as $ev)
                        <div class="p-3 rounded-lg bg-slate-50 border border-slate-200/70 text-sm">
                            <div class="flex items-center justify-between gap-2">
                                <div class="font-bold text-slate-800">
                                    <span class="inline-block px-1.5 py-0.5 rounded bg-slate-200 text-slate-700 font-mono text-xs mr-1.5">{{ $ev['country'] }}</span>
                                    {{ $ev['title'] }}
                                </div>
                                <span class="shrink-0 font-mono text-xs text-slate-500">{{ $ev['time_ist'] }}</span>
                            </div>
                            <div class="mt-1.5 flex flex-wrap items-center gap-3 text-xs text-slate-600">
                                <span>Expected: <strong class="text-slate-900">{{ $ev['forecast'] ?? 'N/A' }}</strong></span>
                                <span>Prev: <strong>{{ $ev['previous'] ?? 'N/A' }}</strong></span>
                                @if(!empty($ev['actual']))
                                    <span class="text-emerald-700 font-bold">Actual: {{ $ev['actual'] }}</span>
                                @endif
                            </div>
                            <p class="mt-1 text-xs sm:text-sm text-slate-600 leading-snug">{{ $ev['market_reaction'] ?? $ev['expected_reaction'] }}</p>
                        </div>
                    @empty
                        <p class="text-sm text-slate-500 italic">No High/Medium rated events in today's digest yet. Click "Refresh News &amp; Events" or "Run Daily Briefing".</p>
                    @endforelse
                </div>
            </div>

            <!-- Completed Outcomes & Market Reaction -->
            <div class="bg-white/95 rounded-xl border border-slate-200/80 p-4">
                <div class="flex items-center justify-between mb-3">
                    <h3 class="text-xs sm:text-sm font-black uppercase tracking-wider text-emerald-700">⚡ Completed Outcomes &amp; Market Reaction</h3>
                    <span class="text-xs font-semibold text-slate-500">Last 24h</span>
                </div>
                <div id="briefing-completed-list" class="space-y-2.5 max-h-64 overflow-y-auto pr-1">
                    @forelse($bCompletedEvents as $ev)
                        @php
                            $biasColor = match($ev['reaction_bias'] ?? 'neutral') {
                                'bullish'  => 'bg-emerald-100 text-emerald-800 border-emerald-200',
                                'bearish'  => 'bg-rose-100 text-rose-800 border-rose-200',
                                'volatile' => 'bg-amber-100 text-amber-800 border-amber-200',
                                default    => 'bg-slate-100 text-slate-700 border-slate-200',
                            };
                        @endphp
                        <div class="p-3 rounded-lg bg-slate-50 border border-slate-200/70 text-sm">
                            <div class="flex items-center justify-between gap-2">
                                <div class="font-bold text-slate-800">
                                    <span class="inline-block px-1.5 py-0.5 rounded bg-slate-200 text-slate-700 font-mono text-xs mr-1.5">{{ $ev['country'] }}</span>
                                    {{ $ev['title'] }}
                                </div>
                                <span class="shrink-0 px-2 py-0.5 rounded-full border text-[11px] font-extrabold uppercase {{ $biasColor }}">
                                    {{ $ev['reaction_bias'] ?? 'neutral' }}
                                </span>
                            </div>
                            <div class="mt-1.5 flex flex-wrap items-center gap-3 text-xs">
                                <span>Actual: <strong class="text-slate-900">{{ $ev['actual'] }}</strong></span>
                                <span class="text-slate-600">Exp: <strong>{{ $ev['forecast'] ?? 'N/A' }}</strong></span>
                                <span class="text-slate-500">Prev: {{ $ev['previous'] ?? 'N/A' }}</span>
                            </div>
                            <p class="mt-1 text-xs sm:text-sm text-slate-700 leading-snug">{{ $ev['market_reaction'] }}</p>
                        </div>
                    @empty
                        <p class="text-sm text-slate-500 italic">No recently completed top-rated events recorded in the last 24 hours.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    <!-- Top-Rated Economic Events by Date & Event Name -->
    <section class="bg-white rounded-2xl border border-slate-200 shadow-xs p-4 sm:p-5">
        <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-3 pb-4 border-b border-slate-200">
            <div>
                <h2 class="text-lg sm:text-xl font-extrabold text-slate-900 flex items-center gap-2">
                    <span>📊</span>
                    <span>Top-Rated Economic Events (By Date &amp; Event Name)</span>
                </h2>
                <p class="text-xs sm:text-sm text-slate-500 mt-0.5">All times in IST (Asia/Kolkata). Past dates &amp; completed events are hidden by default.</p>
            </div>

            <!-- Filters -->
            <div class="flex flex-wrap items-center gap-2">
                <input id="filter-search" type="text" placeholder="Search event name or country..."
                       class="px-3.5 py-2 rounded-xl border border-slate-300 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 w-60">

                <select id="filter-region" class="px-3 py-2 rounded-xl border border-slate-300 text-xs sm:text-sm bg-white font-semibold text-slate-700">
                    <option value="all">All Regions (India + Global)</option>
                    <option value="india">India Only (IN)</option>
                    <option value="global">Global Only (US/EU/UK/JP/CN)</option>
                </select>

                <select id="filter-importance" class="px-3 py-2 rounded-xl border border-slate-300 text-xs sm:text-sm bg-white font-semibold text-slate-700">
                    <option value="top" selected>Top Rated (High + Medium)</option>
                    <option value="high">High Impact Only</option>
                    <option value="all">All Ratings (Incl. Low)</option>
                </select>

                <select id="filter-status" class="px-3 py-2 rounded-xl border border-slate-300 text-xs sm:text-sm bg-white font-semibold text-slate-700">
                    <option value="all">All Status</option>
                    <option value="upcoming">Upcoming</option>
                    <option value="completed">Completed</option>
                </select>

                <label class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl border border-slate-300 bg-slate-50 hover:bg-slate-100 text-xs sm:text-sm font-semibold text-slate-700 cursor-pointer select-none">
                    <input id="filter-show-completed" type="checkbox" class="w-4 h-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                    <span>Show Completed</span>
                </label>

                <input id="filter-date" type="date" class="px-3 py-2 rounded-xl border border-slate-300 text-xs sm:text-sm bg-white text-slate-700">
                <button id="btn-clear-date" type="button" class="text-xs sm:text-sm text-indigo-600 hover:underline font-semibold hidden cursor-pointer">Clear Date</button>
            </div>
        </div>

        <div id="events-container" class="mt-4 space-y-5">
            <div class="text-sm text-slate-500 py-6 text-center">Loading events...</div>
        </div>
    </section>

    <!-- Top Trending Market News: India-Wise & Global-Wise -->
    <section class="grid grid-cols-1 lg:grid-cols-2 gap-5">
        <!-- India-Wise Trending News -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs p-4 sm:p-5 flex flex-col">
            <div class="flex items-center justify-between pb-3 border-b border-slate-200">
                <div class="flex items-center gap-2">
                    <span class="px-2.5 py-0.5 rounded-md bg-orange-100 text-orange-800 border border-orange-200 text-xs font-black">IN</span>
                    <h2 class="text-lg font-extrabold text-slate-900">India Market Trending News</h2>
                </div>
                <span id="india-news-count" class="text-xs sm:text-sm font-semibold text-slate-500">{{ $indiaNews->count() }} stories</span>
            </div>
            <div id="india-news-list" class="mt-3 space-y-3 max-h-[720px] overflow-y-auto pr-1">
                @forelse($indiaNews as $item)
                    @include('market-pulse._news_card', ['item' => $item])
                @empty
                    <p class="text-sm text-slate-500 py-8 text-center">No India market news yet. Click "Refresh News &amp; Events" above.</p>
                @endforelse
            </div>
        </div>

        <!-- Global-Wise Trending News -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs p-4 sm:p-5 flex flex-col">
            <div class="flex items-center justify-between pb-3 border-b border-slate-200">
                <div class="flex items-center gap-2">
                    <span class="px-2.5 py-0.5 rounded-md bg-sky-100 text-sky-800 border border-sky-200 text-xs font-black">GLOBAL</span>
                    <h2 class="text-lg font-extrabold text-slate-900">Global Market Trending News</h2>
                </div>
                <span id="global-news-count" class="text-xs sm:text-sm font-semibold text-slate-500">{{ $globalNews->count() }} stories</span>
            </div>
            <div id="global-news-list" class="mt-3 space-y-3 max-h-[720px] overflow-y-auto pr-1">
                @forelse($globalNews as $item)
                    @include('market-pulse._news_card', ['item' => $item])
                @empty
                    <p class="text-sm text-slate-500 py-8 text-center">No Global market news yet. Click "Refresh News &amp; Events" above.</p>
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
        toastContainer: document.getElementById('enterprise-toast-container'),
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
        refreshIcon: document.getElementById('refresh-icon'),
        refreshBtnText: document.getElementById('refresh-btn-text'),
        lastUpdated: document.getElementById('last-updated-label'),
        btnAck: document.getElementById('btn-ack-briefing'),
        btnSendBriefing: document.getElementById('btn-send-briefing'),
        btnNotif: document.getElementById('btn-enable-browser-notif'),
        notifIcon: document.getElementById('browser-notif-icon'),
        notifLabel: document.getElementById('browser-notif-label'),
    };

    /**
     * Web Audio API 2-tone chime for High-impact 10-minute pre-event alerts.
     */
    let audioCtx = null;
    function unlockAudio() {
        const Ctx = window.AudioContext || window.webkitAudioContext;
        if (!Ctx) return;
        if (!audioCtx) audioCtx = new Ctx();
        if (audioCtx.state === 'suspended') audioCtx.resume().catch(() => {});
    }
    ['click', 'keydown'].forEach(evt => document.addEventListener(evt, unlockAudio, { once: true }));

    function playAlertChime() {
        try {
            const Ctx = window.AudioContext || window.webkitAudioContext;
            if (!Ctx) return;
            if (!audioCtx) audioCtx = new Ctx();
            if (audioCtx.state === 'suspended') audioCtx.resume();

            const now = audioCtx.currentTime;
            [880, 1174.66].forEach((freq, idx) => {
                const osc = audioCtx.createOscillator();
                const gain = audioCtx.createGain();
                osc.type = 'sine';
                osc.frequency.setValueAtTime(freq, now + idx * 0.16);
                gain.gain.setValueAtTime(0.001, now + idx * 0.16);
                gain.gain.exponentialRampToValueAtTime(0.18, now + idx * 0.16 + 0.02);
                gain.gain.exponentialRampToValueAtTime(0.001, now + idx * 0.16 + 0.32);
                osc.connect(gain);
                gain.connect(audioCtx.destination);
                osc.start(now + idx * 0.16);
                osc.stop(now + idx * 0.16 + 0.34);
            });
        } catch (e) {}
    }

    /**
     * Enterprise-grade Toast Notification System (replaces native JS alert()).
     */
    function showEnterpriseToast({ type = 'info', title = 'Notification', message = '', duration = 6000 }) {
        const themes = {
            success: {
                border: 'border-emerald-500/40',
                bg: 'bg-slate-900',
                badge: 'bg-emerald-500/20 text-emerald-300 border-emerald-500/30',
                bar: 'bg-emerald-400',
                icon: '✓',
            },
            warning: {
                border: 'border-amber-500/40',
                bg: 'bg-slate-900',
                badge: 'bg-amber-500/20 text-amber-300 border-amber-500/30',
                bar: 'bg-amber-400',
                icon: '!',
            },
            error: {
                border: 'border-rose-500/40',
                bg: 'bg-slate-900',
                badge: 'bg-rose-500/20 text-rose-300 border-rose-500/30',
                bar: 'bg-rose-400',
                icon: '✕',
            },
            info: {
                border: 'border-indigo-500/40',
                bg: 'bg-slate-900',
                badge: 'bg-indigo-500/20 text-indigo-300 border-indigo-500/30',
                bar: 'bg-indigo-400',
                icon: 'ℹ',
            },
        };

        const t = themes[type] || themes.info;
        const nowStr = new Date().toLocaleTimeString('en-IN', { hour: '2-digit', minute: '2-digit', second: '2-digit' });

        const toast = document.createElement('div');
        toast.className = `pointer-events-auto relative overflow-hidden rounded-xl border ${t.border} ${t.bg} text-slate-100 shadow-2xl p-4 transition-all duration-300 translate-x-6 opacity-0`;
        toast.innerHTML = `
            <div class="flex items-start gap-3">
                <div class="w-7 h-7 rounded-lg border ${t.badge} flex items-center justify-center font-black text-xs shrink-0 mt-0.5">${t.icon}</div>
                <div class="flex-1 min-w-0">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-sm font-bold text-white tracking-tight">${escapeHtml(title)}</span>
                        <span class="text-[11px] font-mono text-slate-400 shrink-0">${nowStr}</span>
                    </div>
                    <p class="mt-1 text-xs sm:text-sm text-slate-300 leading-relaxed">${escapeHtml(message)}</p>
                </div>
                <button type="button" class="toast-close text-slate-400 hover:text-white text-sm font-bold px-1 cursor-pointer">✕</button>
            </div>
            <div class="absolute bottom-0 left-0 h-0.5 ${t.bar} transition-all" style="width: 100%"></div>
        `;

        els.toastContainer.appendChild(toast);
        requestAnimationFrame(() => {
            toast.classList.remove('translate-x-6', 'opacity-0');
        });

        const dismiss = () => {
            toast.classList.add('translate-x-6', 'opacity-0');
            setTimeout(() => toast.remove(), 250);
        };

        toast.querySelector('.toast-close').addEventListener('click', dismiss);

        if (duration > 0) {
            const bar = toast.querySelector('div.absolute');
            requestAnimationFrame(() => {
                bar.style.transitionDuration = `${duration}ms`;
                bar.style.width = '0%';
            });
            setTimeout(dismiss, duration);
        }
    }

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
            els.eventsContainer.innerHTML = '<div class="text-sm text-slate-500 py-8 text-center bg-slate-50 rounded-xl border border-dashed border-slate-300">No economic events match your current filters. Try checking "Show Completed", changing Rating to "All Ratings", or clicking "Refresh News & Events".</div>';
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
                    <div class="px-4 py-3 ${isToday ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-800'} flex items-center justify-between">
                        <div class="font-extrabold text-sm sm:text-base flex items-center gap-2">
                            <span>${escapeHtml(g.label)}</span>
                            ${isToday ? '<span class="px-2.5 py-0.5 rounded-full bg-white/20 text-white text-xs uppercase tracking-wider">Today</span>' : ''}
                        </div>
                        <span class="text-xs sm:text-sm font-semibold opacity-85">${g.items.length} events</span>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse text-sm">
                            <thead>
                                <tr class="bg-slate-50 text-slate-500 border-b border-slate-200 text-xs uppercase tracking-wider">
                                    <th class="py-2.5 px-3.5">Time (IST)</th>
                                    <th class="py-2.5 px-3.5">Region</th>
                                    <th class="py-2.5 px-3.5">Rating</th>
                                    <th class="py-2.5 px-3.5">Event Name</th>
                                    <th class="py-2.5 px-3.5">Expected</th>
                                    <th class="py-2.5 px-3.5">Previous</th>
                                    <th class="py-2.5 px-3.5">Actual / Outcome</th>
                                    <th class="py-2.5 px-3.5 min-w-[340px]">Expected / Actual Market Reaction</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 bg-white">
            `;

            g.items.forEach(ev => {
                const ratingBadge = ev.importance === 1
                    ? '<span class="px-2.5 py-0.5 rounded-full bg-rose-100 text-rose-800 border border-rose-200 font-black text-xs">HIGH</span>'
                    : (ev.importance === 0
                        ? '<span class="px-2.5 py-0.5 rounded-full bg-amber-100 text-amber-800 border border-amber-200 font-bold text-xs">MED</span>'
                        : '<span class="px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-600 border border-slate-200 font-semibold text-xs">LOW</span>');

                const countryBadge = ev.country === 'IN'
                    ? '<span class="px-2.5 py-0.5 rounded bg-orange-100 text-orange-800 font-mono font-bold text-xs">🇮🇳 IN</span>'
                    : `<span class="px-2.5 py-0.5 rounded bg-sky-100 text-sky-800 font-mono font-bold text-xs">${escapeHtml(ev.country)}</span>`;

                let actualCell = '<span class="text-slate-400 italic text-xs sm:text-sm">Upcoming</span>';
                if (ev.status === 'completed') {
                    const outColor = ev.outcome_status === 'beat'
                        ? 'bg-emerald-100 text-emerald-800'
                        : (ev.outcome_status === 'missed' ? 'bg-rose-100 text-rose-800' : 'bg-slate-100 text-slate-700');
                    actualCell = `
                        <div class="font-extrabold text-slate-900">${escapeHtml(ev.actual)}</div>
                        <span class="inline-block mt-0.5 px-2 py-0.5 rounded text-[11px] font-bold uppercase ${outColor}">${escapeHtml(ev.outcome_status)}</span>
                    `;
                }

                const biasBadge = ev.status === 'completed'
                    ? (ev.reaction_bias === 'bullish'
                        ? '<span class="inline-block mr-1.5 px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 font-extrabold text-[11px] uppercase">Bullish</span>'
                        : (ev.reaction_bias === 'bearish'
                            ? '<span class="inline-block mr-1.5 px-2 py-0.5 rounded bg-rose-100 text-rose-800 font-extrabold text-[11px] uppercase">Bearish</span>'
                            : '<span class="inline-block mr-1.5 px-2 py-0.5 rounded bg-amber-100 text-amber-800 font-extrabold text-[11px] uppercase">Volatile</span>'))
                    : '';

                html += `
                    <tr class="hover:bg-slate-50/80 transition">
                        <td class="py-3 px-3.5 font-mono text-slate-600 whitespace-nowrap">${escapeHtml(ev.time_ist)}</td>
                        <td class="py-3 px-3.5 whitespace-nowrap">${countryBadge}</td>
                        <td class="py-3 px-3.5 whitespace-nowrap">${ratingBadge}</td>
                        <td class="py-3 px-3.5">
                            <div class="font-bold text-slate-900">${escapeHtml(ev.title)}</div>
                            ${ev.period ? `<div class="text-xs text-slate-400 mt-0.5">${escapeHtml(ev.period)}</div>` : ''}
                        </td>
                        <td class="py-3 px-3.5 font-mono font-semibold text-slate-800 whitespace-nowrap">${escapeHtml(ev.forecast ?? '—')}</td>
                        <td class="py-3 px-3.5 font-mono text-slate-500 whitespace-nowrap">${escapeHtml(ev.previous ?? '—')}</td>
                        <td class="py-3 px-3.5 whitespace-nowrap">${actualCell}</td>
                        <td class="py-3 px-3.5 text-xs sm:text-sm text-slate-700 leading-snug">${biasBadge}${escapeHtml(ev.market_reaction)}</td>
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
            container.innerHTML = '<p class="text-sm text-slate-500 py-8 text-center">No matching stories found.</p>';
            return;
        }

        container.innerHTML = items.map(n => {
            const sentBadge = n.sentiment === 'bullish'
                ? 'bg-emerald-100 text-emerald-800 border-emerald-200'
                : (n.sentiment === 'bearish' ? 'bg-rose-100 text-rose-800 border-rose-200' : 'bg-slate-100 text-slate-600 border-slate-200');

            return `
                <a href="${escapeHtml(n.url)}" target="_blank" rel="noopener noreferrer"
                   class="block p-4 rounded-xl border border-slate-200/90 hover:border-indigo-300 hover:bg-indigo-50/25 transition group">
                    <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-slate-500 mb-1.5">
                        <div class="flex items-center gap-2">
                            <span class="font-bold text-slate-700">${escapeHtml(n.source)}</span>
                            <span>&bull;</span>
                            <span>${escapeHtml(n.time_ago || n.published_at || '')}</span>
                        </div>
                        <div class="flex items-center gap-1.5">
                            <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 font-semibold text-[11px]">${escapeHtml(n.category)}</span>
                            <span class="px-2 py-0.5 rounded border text-[11px] font-bold uppercase ${sentBadge}">${escapeHtml(n.sentiment)}</span>
                        </div>
                    </div>
                    <h3 class="text-base font-bold text-slate-900 group-hover:text-indigo-700 leading-snug">${escapeHtml(n.title)}</h3>
                    ${n.summary ? `<p class="mt-1.5 text-sm text-slate-600 line-clamp-2 leading-relaxed">${escapeHtml(n.summary)}</p>` : ''}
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
        maybeFireHighImpactPreAlerts(data.pre_alerts || []);
    }

    function maybeFireHighImpactPreAlerts(preAlerts) {
        preAlerts.forEach(ev => {
            const key = `market_pulse_pre_alert_${ev.id}`;
            if (localStorage.getItem(key)) return;

            const title = `High-Impact Event in ${ev.mins} min`;
            const body = `[${ev.country}] ${ev.title} (${ev.time_ist}) — Expected: ${ev.forecast ?? 'N/A'} | Prev: ${ev.previous ?? 'N/A'}`;

            showEnterpriseToast({
                type: 'warning',
                title,
                message: body,
                duration: 12000,
            });
            playAlertChime();

            if ('Notification' in window && Notification.permission === 'granted') {
                new Notification(title, { body });
            }

            localStorage.setItem(key, '1');
        });
    }

    function maybeFireDailyBrowserNotification(briefing) {
        if (!briefing || !briefing.notified_at) return;
        const key = `market_pulse_notified_${briefing.briefing_date}`;
        if (localStorage.getItem(key)) return;

        const todayCount = (briefing.payload?.today_events || []).length;
        const completedCount = (briefing.payload?.completed_events || []).length;
        const bodyText = `${todayCount} top events today, ${completedCount} completed outcomes & market reaction ready.`;

        if ('Notification' in window && Notification.permission === 'granted') {
            new Notification('Daily Pre-Market Briefing', { body: bodyText });
            localStorage.setItem(key, '1');
        } else {
            // Enterprise In-App Toast fallback when browser OS notifications are not enabled/blocked
            showEnterpriseToast({
                type: 'info',
                title: 'Daily Pre-Market Briefing',
                message: bodyText,
                duration: 9000,
            });
            localStorage.setItem(key, '1');
        }
    }

    function updateNotifButton() {
        if (!('Notification' in window)) {
            els.notifLabel.textContent = 'In-App Alerts Active';
            els.notifIcon.textContent = '🔔';
            return;
        }
        if (Notification.permission === 'granted') {
            els.notifLabel.textContent = 'Browser Alerts Enabled';
            els.notifIcon.textContent = '✅';
        } else if (Notification.permission === 'denied') {
            els.notifLabel.textContent = 'Browser Alerts Blocked';
            els.notifIcon.textContent = '⚠️';
        } else {
            els.notifLabel.textContent = 'Enable Browser Alerts';
            els.notifIcon.textContent = '🔔';
        }
    }

    els.btnNotif.addEventListener('click', async () => {
        if (!('Notification' in window)) {
            showEnterpriseToast({
                type: 'info',
                title: 'In-App Alerts Active',
                message: 'Your browser does not support desktop notifications, so enterprise in-app alerts will be used.',
            });
            return;
        }

        if (!window.isSecureContext) {
            showEnterpriseToast({
                type: 'warning',
                title: 'HTTPS Required for Browser Notifications',
                message: 'Browsers block OS notifications on plain HTTP (except localhost). Access via HTTPS or rely on the built-in Enterprise In-App & Telegram alerts.',
                duration: 9000,
            });
            return;
        }

        if (Notification.permission === 'denied') {
            showEnterpriseToast({
                type: 'warning',
                title: 'How to Unblock Browser Alerts',
                message: 'Click the lock/settings icon in your browser address bar -> Site Settings -> Notifications -> Allow, then refresh this page.',
                duration: 9000,
            });
            return;
        }

        if (Notification.permission === 'granted') {
            showEnterpriseToast({
                type: 'success',
                title: 'Browser Alerts Already Enabled',
                message: 'You will receive a one-time daily desktop notification for your pre-market briefing.',
            });
            return;
        }

        const result = await Notification.requestPermission();
        updateNotifButton();
        if (result === 'granted') {
            showEnterpriseToast({
                type: 'success',
                title: 'Browser Alerts Enabled',
                message: 'Desktop notifications are now active for your daily 9:00 AM briefing.',
            });
        } else {
            showEnterpriseToast({
                type: 'warning',
                title: 'Browser Alerts Not Allowed',
                message: 'Permission was not granted. Enterprise in-app toast alerts will still notify you once daily.',
            });
        }
    });

    els.btnRefresh.addEventListener('click', async () => {
        els.refreshIcon.classList.add('animate-spin');
        els.refreshBtnText.textContent = 'Refreshing...';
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
            showEnterpriseToast({
                type: 'success',
                title: 'Market Pulse Updated',
                message: `Fetched ${data.news?.india_upserted ?? 0} India & ${data.news?.global_upserted ?? 0} Global stories, plus ${data.events?.upserted ?? 0} economic events.`,
            });
        } catch (err) {
            showEnterpriseToast({
                type: 'error',
                title: 'Refresh Failed',
                message: 'Could not refresh feeds right now. Please try again shortly.',
            });
        } finally {
            els.refreshIcon.classList.remove('animate-spin');
            els.refreshBtnText.textContent = 'Refresh News & Events';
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
            if (data.sent) {
                showEnterpriseToast({
                    type: 'success',
                    title: 'Daily Briefing Dispatched',
                    message: data.briefing?.summary_title || 'Your 1-time daily briefing has been generated and dispatched.',
                });
                setTimeout(() => window.location.reload(), 1200);
            } else {
                showEnterpriseToast({
                    type: 'info',
                    title: 'Daily Briefing Already Sent',
                    message: data.reason || 'Today’s 1-time daily briefing has already been delivered.',
                });
            }
        } catch (err) {
            showEnterpriseToast({
                type: 'error',
                title: 'Briefing Error',
                message: 'Failed to check or send daily briefing.',
            });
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
            showEnterpriseToast({
                type: 'success',
                title: 'Briefing Acknowledged',
                message: 'Today’s pre-market briefing has been marked as read.',
            });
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
    // Poll every 60s for 10-minute High-impact pre-event alerts
    setInterval(loadData, 60000);
});
</script>
@endsection
