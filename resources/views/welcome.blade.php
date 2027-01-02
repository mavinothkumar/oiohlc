@extends('layouts.app')

@section('title', 'Market Operations & Cron Status Dashboard')

@section('content')
<div class="max-w-[1760px] mx-auto px-2 sm:px-4 lg:px-6 pb-12 space-y-6" id="dashboard-app">

    <!-- Flash Messages -->
    @if(session('success'))
        <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 flex items-start justify-between shadow-xs">
            <div class="flex items-start gap-3">
                <svg class="w-5 h-5 text-emerald-600 mt-0.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
                <div>
                    <h4 class="font-semibold text-sm">{{ session('success') }}</h4>
                    @if(session('command_output'))
                        <pre class="mt-2 text-xs bg-emerald-950 text-emerald-100 p-3 rounded-lg overflow-x-auto font-mono max-h-48 leading-relaxed">{{ session('command_output') }}</pre>
                    @endif
                </div>
            </div>
            <button onclick="this.parentElement.remove()" class="text-emerald-500 hover:text-emerald-700 text-lg font-bold">&times;</button>
        </div>
    @endif

    @if(session('error'))
        <div class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 flex items-start justify-between shadow-xs">
            <div class="flex items-start gap-3">
                <svg class="w-5 h-5 text-rose-600 mt-0.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                </svg>
                <div>
                    <h4 class="font-semibold text-sm">{{ session('error') }}</h4>
                </div>
            </div>
            <button onclick="this.parentElement.remove()" class="text-rose-500 hover:text-rose-700 text-lg font-bold">&times;</button>
        </div>
    @endif

    <!-- HOLIDAY / WEEKEND FEED ALERT DISABLED NOTICE (HOMEPAGE ONLY) -->
    @if($isMarketHoliday)
        <div id="holiday-feed-alert-notice" class="p-4 sm:p-5 rounded-2xl bg-amber-50 border-2 border-amber-300 shadow-xs flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div class="flex items-start gap-3.5">
                <div class="p-2.5 rounded-xl bg-amber-200/70 text-amber-800 shrink-0 mt-0.5">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                    </svg>
                </div>
                <div class="space-y-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <h3 class="font-extrabold text-amber-950 text-sm sm:text-base">
                            Feed Alert & Siren Disabled Today — {{ $isWeekday ? 'Market Holiday' : 'Weekend' }}
                        </h3>
                        <span class="px-2 py-0.5 rounded-md text-[10px] font-mono font-bold bg-amber-200 text-amber-900 uppercase">
                            Alerts Off
                        </span>
                    </div>
                    <p class="text-xs text-amber-900/90 max-w-4xl leading-relaxed">
                        Today (<strong>{{ $now->format('D, d M Y') }}</strong>) is marked as a <strong>{{ $isWeekday ? 'market holiday' : 'weekend' }}</strong> (not found in <code class="px-1 py-0.5 rounded bg-amber-100 font-mono text-[11px]">nse_working_days</code>). The emergency daemon feed banner, siren alarm, and browser failover alerts are disabled for today.
                    </p>
                    <p class="text-xs text-amber-950 font-semibold leading-relaxed">
                        Important: If today is actually a live trading day (e.g., holiday calendar mismatch or special session), feed alerts will NOT trigger automatically — please verify <code class="px-1 py-0.5 rounded bg-amber-100 font-mono text-[11px]">nse_working_days</code> and daemon feeds manually.
                    </p>
                </div>
            </div>
            <div class="shrink-0 flex items-center gap-2">
                <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-mono font-bold bg-white border border-amber-300 text-amber-900 shadow-2xs">
                    <svg class="w-3.5 h-3.5 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                    </svg>
                    Next Trading Day: {{ $nextTradingFull }}
                </span>
            </div>
        </div>
    @endif

    <!-- STUCK SCHEDULE MUTEX ALERT BANNER -->
    @if(!empty($stuckLocks))
        <div class="p-4 sm:p-5 rounded-2xl bg-amber-500/10 border-2 border-amber-500/40 shadow-xs flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div class="flex items-start gap-3.5">
                <div class="p-2.5 rounded-xl bg-amber-500/20 text-amber-700 shrink-0 mt-0.5">
                    <svg class="w-6 h-6 animate-bounce" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                    </svg>
                </div>
                <div>
                    <div class="flex items-center gap-2">
                        <h3 class="font-extrabold text-slate-900 text-sm sm:text-base">
                            Active Scheduler Lock Detected (Commands May Be Blocked)
                        </h3>
                        <span class="px-2 py-0.5 rounded-md text-[10px] font-mono font-bold bg-amber-200 text-amber-900 uppercase">
                            {{ count($stuckLocks) }} {{ \Illuminate\Support\Str::plural('Lock', count($stuckLocks)) }}
                        </span>
                    </div>
                    <p class="text-xs text-slate-600 mt-1 max-w-2xl leading-relaxed">
                        A previous scheduled run exited without releasing its lock. Laravel's scheduler will skip these commands until the lock expires or is cleared.
                    </p>
                    <div class="flex flex-wrap gap-2 mt-2">
                        @foreach($stuckLocks as $lock)
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-mono bg-white border border-amber-300 text-slate-800 shadow-2xs">
                                <span class="w-2 h-2 rounded-full bg-rose-500 animate-pulse"></span>
                                <span class="font-bold text-indigo-700">{{ $lock['command'] }}</span>
                                <span class="text-slate-400">|</span>
                                <span class="text-[11px] text-slate-500">Expires in {{ gmdate('H:i:s', $lock['expires_in_seconds']) }}</span>
                            </span>
                        @endforeach
                    </div>
                </div>
            </div>

            <div class="flex flex-wrap sm:flex-nowrap items-center gap-2.5 shrink-0">
                <!-- Clear Locks Only -->
                <form action="{{ route('cron.clear-locks') }}" method="POST" class="inline" onsubmit="return handleClearSubmit(this, 'Clear Locks Only', 'Clearing active locks from cache...');">
                    @csrf
                    <button type="submit" class="px-3.5 py-2 rounded-xl text-xs font-bold text-amber-900 bg-amber-100 hover:bg-amber-200 border border-amber-300 transition-colors shadow-2xs">
                        Clear Locks Only
                    </button>
                </form>

                <!-- Clear & Refill All Missed -->
                <form action="{{ route('cron.clear-locks-and-refill') }}" method="POST" class="inline" onsubmit="return handleClearSubmit(this, 'Clear Locks & Refill Missed Data', 'Clearing locks and backfilling 1m & 5m intraday candles (10-25s)...');">
                    @csrf
                    <button type="submit" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-bold text-white bg-gradient-to-r from-emerald-600 to-teal-700 hover:from-emerald-700 hover:to-teal-800 shadow-sm transition-all transform active:scale-95">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                        </svg>
                        <span>Clear Locks & Refill Missed Data</span>
                    </button>
                </form>
            </div>
        </div>
    @endif

    @php
        $allJobs = collect($preMarketJobs)->map(function ($job, $idx) {
            $job['group'] = 'Pre-Market';
            $job['schedule_label'] = $job['time'] ?? '';
            $job['anchor'] = 'job-pre-' . $idx;
            return $job;
        })->merge(collect($intradayJobs)->map(function ($job, $idx) {
            $job['group'] = 'Intraday / EOD';
            $job['schedule_label'] = $job['schedule'] ?? '';
            $job['anchor'] = 'job-intra-' . $idx;
            return $job;
        }));

        $attentionJobs = $allJobs->filter(fn($j) => in_array($j['status'], ['danger', 'warning'], true))
            ->sortBy(fn($j) => $j['status'] === 'danger' ? 0 : 1)
            ->values();
        $pendingJobs = $allJobs->filter(fn($j) => $j['status'] === 'pending')->values();
        $holidayJobsCount = $allJobs->filter(fn($j) => $j['status'] === 'holiday')->count();
        $verifiedJobsCount = $allJobs->filter(fn($j) => $j['status'] === 'success')->count();
        $totalJobsCount = $allJobs->count();

        $readyPagesCount = collect($pageReadiness)->where('is_ready', true)->count();
        $totalPagesCount = count($pageReadiness);
        $impairedPages = collect($pageReadiness)->where('is_ready', false)->values();

        $defaultWatchlistTab = $attentionJobs->isNotEmpty() ? 'attention' : ($pendingJobs->isNotEmpty() ? 'pending' : 'all');
        $pipelinePct = $preMarketCriticalTotal > 0 ? round(($preMarketSuccessCount / $preMarketCriticalTotal) * 100) : 100;
    @endphp

    <!-- Enterprise Operations Header & Telemetry Bar -->
    <div class="bg-white rounded-2xl border border-slate-200/90 shadow-xs p-4 sm:p-5 space-y-4">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <!-- Left: Title & Live Session Telemetry -->
            <div class="space-y-1.5">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-bold uppercase tracking-wider
                        @if($sessionColor === 'emerald') bg-emerald-100 text-emerald-800 border border-emerald-300
                        @elseif($sessionColor === 'amber') bg-amber-100 text-amber-800 border border-amber-300
                        @elseif($sessionColor === 'indigo') bg-indigo-100 text-indigo-800 border border-indigo-300
                        @else bg-slate-100 text-slate-700 border border-slate-300 @endif">
                        <span class="w-1.5 h-1.5 rounded-full @if($sessionColor === 'emerald') bg-emerald-500 animate-ping @elseif($sessionColor === 'amber') bg-amber-500 @else bg-slate-400 @endif"></span>
                        {{ $sessionLabel }}
                    </span>

                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-medium bg-slate-100 text-slate-700 border border-slate-200">
                        <svg class="w-3 h-3 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                        </svg>
                        <strong class="text-slate-900">{{ $now->format('D, d M Y') }}</strong>
                    </span>

                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-mono font-medium bg-slate-100 text-slate-700 border border-slate-200" id="live-clock-pill">
                        <svg class="w-3 h-3 text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                        IST <span id="clock-display" class="font-bold text-slate-900 tabular-nums">{{ $now->format('h:i:s A') }}</span>
                    </span>

                    @if($isMarketHoliday)
                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200">
                            <span class="w-1.5 h-1.5 rounded-full bg-indigo-500"></span>
                            Holiday · {{ $holidayJobsCount }} Scheduled for {{ $nextTradingLabel }}
                        </span>
                    @elseif($preMarketAllReady)
                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                            Pre-Market Ready ({{ $preMarketSuccessCount }}/{{ $preMarketCriticalTotal }})
                        </span>
                    @else
                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-rose-50 text-rose-700 border border-rose-200">
                            <span class="w-1.5 h-1.5 rounded-full bg-rose-500 animate-pulse"></span>
                            Action Required ({{ $preMarketSuccessCount }}/{{ $preMarketCriticalTotal }} Ready)
                        </span>
                    @endif
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    <h1 class="text-xl sm:text-2xl font-extrabold text-slate-900 tracking-tight">
                        CRON & Operations Command Center
                    </h1>
                    <div class="hidden sm:flex items-center gap-2 text-xs text-slate-500">
                        <div class="w-28 h-2 bg-slate-100 rounded-full overflow-hidden border border-slate-200">
                            <div class="h-full transition-all duration-500 {{ $preMarketAllReady ? 'bg-emerald-500' : 'bg-indigo-600' }}" style="width: {{ $pipelinePct }}%"></div>
                        </div>
                        <span class="font-mono font-bold text-slate-700 tabular-nums">{{ $pipelinePct }}%</span>
                    </div>
                </div>
            </div>

            <!-- Right: Fast Operations Controls -->
            <div class="flex flex-wrap items-center gap-2 shrink-0">
                <form action="{{ route('cron.run') }}" method="POST" class="inline" onsubmit="return handlePipelineSubmit(this);">
                    @csrf
                    <input type="hidden" name="command" value="app:run-trading-pipeline">
                    <input type="hidden" name="skip_instruments" value="1">
                    <button type="submit"
                            id="btn-run-pipeline"
                            class="inline-flex items-center justify-center gap-1.5 px-3.5 py-2 rounded-xl font-bold text-xs uppercase tracking-wider text-white bg-gradient-to-r from-indigo-600 to-indigo-700 hover:from-indigo-700 hover:to-indigo-800 shadow-xs transition-all active:scale-95">
                        <svg class="w-3.5 h-3.5 text-amber-300" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd" d="M11.3 1.046A1 1 0 0112 2v5h4a1 1 0 01.82 1.573l-7 10A1 1 0 018 18v-5H4a1 1 0 01-.82-1.573l7-10a1 1 0 011.12-.38z" clip-rule="evenodd" />
                        </svg>
                        <span>Run All Pre-Market</span>
                    </button>
                </form>

                <button onclick="window.location.reload();"
                        title="Refresh Dashboard Status"
                        class="inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-xl text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 border border-slate-200 transition-colors">
                    <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                    </svg>
                    <span>Refresh</span>
                </button>

                <button type="button"
                        id="btn-auto-refresh"
                        onclick="toggleAutoRefresh()"
                        class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-xs font-semibold text-emerald-700 bg-emerald-50 border border-emerald-200 hover:bg-emerald-100 transition-colors">
                    <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                    <span id="auto-refresh-label" class="tabular-nums">Auto (30s)</span>
                </button>
            </div>
        </div>

        <!-- Compact KPI Telemetry Strip -->
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-2.5 pt-3 border-t border-slate-100">
            <div class="px-3 py-2 rounded-xl bg-slate-50/90 border border-slate-200/70">
                <span class="text-[10px] font-bold text-slate-500 uppercase tracking-wider block">Current Expiry</span>
                <span class="text-sm font-bold text-slate-900 mt-0.5 block truncate tabular-nums">{{ $metrics['currentExpiry'] }}</span>
            </div>

            <div class="px-3 py-2 rounded-xl bg-slate-50/90 border border-slate-200/70">
                <span class="text-[10px] font-bold text-slate-500 uppercase tracking-wider block">NIFTY Open</span>
                <span class="text-sm font-bold text-slate-900 mt-0.5 block tabular-nums">
                    @if($metrics['niftyOpen'])
                        {{ number_format($metrics['niftyOpen'], 2) }}
                    @else
                        <span class="text-rose-600 font-semibold">Not Set</span>
                    @endif
                </span>
            </div>

            <div class="px-3 py-2 rounded-xl bg-slate-50/90 border border-slate-200/70">
                <span class="text-[10px] font-bold text-slate-500 uppercase tracking-wider block">ATM Strike</span>
                <span class="text-sm font-bold text-indigo-700 mt-0.5 block tabular-nums">
                    @if($metrics['atmStrike'])
                        {{ number_format($metrics['atmStrike'], 0) }}
                    @else
                        <span class="text-slate-400 font-medium">Pending</span>
                    @endif
                </span>
            </div>

            <div class="px-3 py-2 rounded-xl bg-slate-50/90 border border-slate-200/70">
                <span class="text-[10px] font-bold text-slate-500 uppercase tracking-wider block">Earth High / Low</span>
                <span class="text-sm font-bold text-slate-900 mt-0.5 block truncate tabular-nums">
                    @if($metrics['earthHigh'] && $metrics['earthLow'])
                        <span class="text-emerald-700">{{ number_format($metrics['earthHigh'], 0) }}</span> / <span class="text-rose-700">{{ number_format($metrics['earthLow'], 0) }}</span>
                    @else
                        <span class="text-slate-400 font-medium">Pending</span>
                    @endif
                </span>
            </div>

            <div class="px-3 py-2 rounded-xl bg-slate-50/90 border border-slate-200/70">
                <span class="text-[10px] font-bold text-slate-500 uppercase tracking-wider block">Strategy Panels</span>
                <span class="text-sm font-bold text-slate-900 mt-0.5 block tabular-nums">
                    @if($metrics['panelsCount'] > 0)
                        <span class="text-emerald-700">{{ $metrics['panelsCount'] }} Panels</span> <span class="text-[11px] text-slate-500 font-normal">({{ $metrics['legsCount'] }} legs)</span>
                    @else
                        <span class="text-rose-600 font-bold">0 Panels</span>
                    @endif
                </span>
            </div>

            <div class="px-3 py-2 rounded-xl bg-slate-50/90 border border-slate-200/70">
                <span class="text-[10px] font-bold text-slate-500 uppercase tracking-wider block">1m Live Stream</span>
                <span class="text-sm font-bold text-slate-900 mt-0.5 block truncate tabular-nums">
                    @if($metrics['candlesCount'] > 0)
                        <span class="text-emerald-700">{{ number_format($metrics['candlesCount']) }}</span> <span class="text-[11px] text-slate-500 font-normal">({{ $metrics['latestCandleTime'] }})</span>
                    @else
                        <span class="text-slate-400 font-medium">Waiting 09:15</span>
                    @endif
                </span>
            </div>
        </div>
    </div>

    <!-- LIVE FEED HEALTH & DOWNTIME INCIDENT LOG (System Status Only — Separate from Trade unified_alert_logs) -->
    @php
        $ops = $opsHealth ?? ['all_healthy' => true, 'any_down' => false, 'daemons' => [], 'open_count' => 0, 'today_recovered_count' => 0, 'today_downtime_sec' => 0, 'incidents' => collect()];
        $opsIncidents = $ops['incidents'] ?? collect();
    @endphp
    <div class="bg-white rounded-2xl border {{ $ops['any_down'] ? 'border-rose-300' : 'border-emerald-200' }} shadow-xs overflow-hidden">
        <div class="px-4 py-3 border-b border-slate-100 {{ $ops['any_down'] ? 'bg-rose-50/70' : 'bg-emerald-50/50' }} flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-2.5">
                <span class="w-2.5 h-2.5 rounded-full {{ $ops['any_down'] ? 'bg-rose-500 animate-pulse' : 'bg-emerald-500' }}"></span>
                <div>
                    <div class="flex items-center gap-2 flex-wrap">
                        <h2 class="text-sm font-bold {{ $ops['any_down'] ? 'text-rose-900' : 'text-emerald-900' }}">
                            @if($ops['any_down'])
                                Active Downtime Detected — Check Affected Component
                            @else
                                System Operations Status: Everything Working as Expected
                            @endif
                        </h2>
                        <span class="text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded-md {{ $ops['any_down'] ? 'bg-rose-200/80 text-rose-800' : 'bg-emerald-200/70 text-emerald-800' }}">
                            Ops Only · Not in Trade Alerts
                        </span>
                    </div>
                    <p class="text-[11px] text-slate-600 mt-0.5">
                        @if($ops['today_recovered_count'] > 0)
                            Today: <strong>{{ $ops['today_recovered_count'] }}</strong> recovered incident(s) ({{ $ops['today_downtime_sec'] }}s total downtime) · Currently {{ $ops['open_count'] }} open.
                        @elseif($ops['open_count'] > 0)
                            Today: <strong>{{ $ops['open_count'] }}</strong> active incident(s) in progress.
                        @else
                            No feed or cron downtime incidents recorded today.
                        @endif
                    </p>
                </div>
            </div>

            <!-- Live Daemon Pills -->
            <div class="flex items-center gap-2 flex-wrap">
                @foreach(($ops['daemons'] ?? []) as $sym => $dm)
                    @php
                        $dmHealthy = ($dm['status'] === 'HEALTHY');
                        $dmClosed = in_array($dm['status'], ['MARKET_CLOSED', 'MARKET_HOLIDAY'], true);
                        $dmBadgeClass = $dmHealthy
                            ? 'bg-emerald-100 text-emerald-800 border-emerald-200'
                            : ($dmClosed ? 'bg-slate-100 text-slate-600 border-slate-200' : 'bg-rose-100 text-rose-800 border-rose-300');
                        $dmAge = $dm['tick_age_sec'] !== null ? $dm['tick_age_sec'] . 's' : ($dm['dom_age_sec'] !== null ? $dm['dom_age_sec'] . 's' : 'n/a');
                    @endphp
                    <div class="px-2.5 py-1 rounded-lg border text-[11px] font-semibold flex items-center gap-1.5 {{ $dmBadgeClass }}">
                        <span class="w-1.5 h-1.5 rounded-full {{ $dmHealthy ? 'bg-emerald-500' : ($dmClosed ? 'bg-slate-400' : 'bg-rose-500 animate-pulse') }}"></span>
                        <span>{{ $sym }}</span>
                        <span class="font-mono opacity-80">{{ $dm['status'] }}</span>
                        @if($dm['last_tick_time'])
                            <span class="font-mono text-[10px] opacity-70">({{ $dmAge }} ago · ₹{{ number_format((float) $dm['last_ltp'], 1) }})</span>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>

        <!-- Recent Downtime & Recovery Timeline -->
        @if($opsIncidents->isNotEmpty())
            <div class="overflow-x-auto max-h-56 overflow-y-auto">
                <table class="min-w-full divide-y divide-slate-100 text-xs">
                    <thead class="bg-slate-50/90 sticky top-0 text-[10px] uppercase tracking-wider text-slate-500 font-bold">
                        <tr>
                            <th class="px-4 py-2 text-left">Status</th>
                            <th class="px-4 py-2 text-left">Component</th>
                            <th class="px-4 py-2 text-left">Down At (IST)</th>
                            <th class="px-4 py-2 text-left">Recovered At (IST)</th>
                            <th class="px-4 py-2 text-left">Duration</th>
                            <th class="px-4 py-2 text-left">Reason / Details</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @foreach($opsIncidents as $inc)
                            <tr class="{{ $inc->status === 'DOWN' ? 'bg-rose-50/40' : 'hover:bg-slate-50/60' }}">
                                <td class="px-4 py-2 whitespace-nowrap">
                                    @if($inc->status === 'DOWN')
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-100 text-rose-800 border border-rose-200">
                                            <span class="w-1.5 h-1.5 rounded-full bg-rose-500 animate-pulse"></span>
                                            DOWN
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-200">
                                            RECOVERED
                                        </span>
                                    @endif
                                </td>
                                <td class="px-4 py-2 font-mono font-semibold text-slate-800 whitespace-nowrap">{{ $inc->component }}</td>
                                <td class="px-4 py-2 font-mono text-slate-700 whitespace-nowrap">{{ optional($inc->started_at)->format('d M, h:i:s A') }}</td>
                                <td class="px-4 py-2 font-mono whitespace-nowrap {{ $inc->recovered_at ? 'text-emerald-700' : 'text-rose-600 font-semibold' }}">
                                    {{ $inc->recovered_at ? $inc->recovered_at->format('d M, h:i:s A') : 'Still Down' }}
                                </td>
                                <td class="px-4 py-2 font-mono text-slate-700 whitespace-nowrap">{{ $inc->formatted_duration }}</td>
                                <td class="px-4 py-2 text-slate-600">
                                    <span class="font-medium text-slate-800">{{ $inc->reason }}</span>
                                    @if($inc->details)
                                        <span class="block text-[10px] font-mono text-slate-500 truncate max-w-md" title="{{ $inc->details }}">{{ $inc->details }}</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="px-4 py-2.5 text-xs text-slate-500 flex items-center justify-between">
                <span>All downtime & recovery events for daemons and scheduled crons will be logged here automatically.</span>
                <span class="font-mono text-[10px] text-slate-400">table: system_status_incidents</span>
            </div>
        @endif
    </div>

    <!-- TOP ATTENTION & PENDING WATCHLIST WIDGET (No Scrolling Needed) -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-4">
        <!-- Left: Pending & Attention Queue -->
        <div class="lg:col-span-7 bg-white rounded-2xl border {{ $attentionJobs->isNotEmpty() ? 'border-rose-200' : 'border-slate-200' }} shadow-xs flex flex-col overflow-hidden">
            <div class="px-4 py-3 border-b border-slate-100 bg-slate-50/70 flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2">
                    <span class="w-2 h-2 rounded-full {{ $attentionJobs->isNotEmpty() ? 'bg-rose-500 animate-pulse' : ($pendingJobs->isNotEmpty() ? 'bg-amber-400' : 'bg-emerald-500') }}"></span>
                    <h2 class="text-sm font-bold text-slate-900">Attention & Pending Queue</h2>
                    <span class="text-[11px] font-mono px-2 py-0.5 rounded-md bg-slate-200/70 text-slate-700 font-semibold">
                        {{ $verifiedJobsCount }}/{{ $totalJobsCount }} Verified
                    </span>
                </div>

                <div class="flex items-center gap-1.5">
                    <!-- Filter Tabs -->
                    <div class="inline-flex rounded-lg bg-slate-200/60 p-0.5 text-[11px] font-semibold">
                        <button type="button" onclick="switchWatchlistTab('attention')" id="tab-watchlist-attention"
                                class="watchlist-tab px-2.5 py-1 rounded-md transition-colors {{ $defaultWatchlistTab === 'attention' ? 'bg-white text-slate-900 shadow-2xs' : 'text-slate-600 hover:text-slate-900' }}">
                            Attention ({{ $attentionJobs->count() }})
                        </button>
                        <button type="button" onclick="switchWatchlistTab('pending')" id="tab-watchlist-pending"
                                class="watchlist-tab px-2.5 py-1 rounded-md transition-colors {{ $defaultWatchlistTab === 'pending' ? 'bg-white text-slate-900 shadow-2xs' : 'text-slate-600 hover:text-slate-900' }}">
                            Pending ({{ $pendingJobs->count() }})
                        </button>
                        <button type="button" onclick="switchWatchlistTab('all')" id="tab-watchlist-all"
                                class="watchlist-tab px-2.5 py-1 rounded-md transition-colors {{ $defaultWatchlistTab === 'all' ? 'bg-white text-slate-900 shadow-2xs' : 'text-slate-600 hover:text-slate-900' }}">
                            All Open ({{ $attentionJobs->count() + $pendingJobs->count() }})
                        </button>
                    </div>

                    @if(!$preMarketAllReady)
                        <form action="{{ route('cron.run') }}" method="POST" class="inline" onsubmit="return handlePipelineSubmit(this);">
                            @csrf
                            <input type="hidden" name="command" value="app:run-trading-pipeline">
                            <input type="hidden" name="skip_instruments" value="1">
                            <button type="submit"
                                    class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg font-bold text-[11px] text-white bg-rose-600 hover:bg-rose-700 shadow-2xs transition-colors">
                                <svg class="w-3 h-3" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M11.3 1.046A1 1 0 0112 2v5h4a1 1 0 01.82 1.573l-7 10A1 1 0 018 18v-5H4a1 1 0 01-.82-1.573l7-10a1 1 0 011.12-.38z" clip-rule="evenodd" /></svg>
                                Fix All
                            </button>
                        </form>
                    @endif
                </div>
            </div>

            <!-- Queue List -->
            <div class="divide-y divide-slate-100 max-h-64 overflow-y-auto">
                @if($attentionJobs->isEmpty() && $pendingJobs->isEmpty())
                    <div class="p-6 text-center">
                        @if($isMarketHoliday)
                            <div class="inline-flex items-center justify-center w-9 h-9 rounded-full bg-indigo-100 text-indigo-600 mb-2">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                            </div>
                            <p class="text-sm font-bold text-slate-900">No Items Due Today — Market Closed</p>
                            <p class="text-xs text-slate-500 mt-0.5">
                                Next trading session: <strong class="text-indigo-700">{{ $nextTradingFull }}</strong> (09:15 AM IST).
                                {{ $holidayJobsCount }} weekday job(s) are paused until then.
                            </p>
                        @else
                            <div class="inline-flex items-center justify-center w-9 h-9 rounded-full bg-emerald-100 text-emerald-600 mb-2">
                                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/></svg>
                            </div>
                            <p class="text-sm font-bold text-slate-900">All Operations Nominal</p>
                            <p class="text-xs text-slate-500 mt-0.5">0 attention or pending cron items remaining for today.</p>
                        @endif
                    </div>
                @else
                    @foreach($attentionJobs->merge($pendingJobs) as $item)
                        @php
                            $itemBucket = in_array($item['status'], ['danger', 'warning'], true) ? 'attention' : 'pending';
                            $isHidden = ($defaultWatchlistTab !== 'all' && $defaultWatchlistTab !== $itemBucket);
                        @endphp
                        <div class="watchlist-item px-4 py-2.5 flex items-center justify-between gap-3 hover:bg-slate-50/80 transition-colors {{ $isHidden ? 'hidden' : '' }}"
                             data-bucket="{{ $itemBucket }}">
                            <div class="min-w-0 flex items-center gap-2.5">
                                @if($item['status'] === 'danger')
                                    <span class="shrink-0 px-2 py-0.5 rounded-md text-[10px] font-bold uppercase bg-rose-100 text-rose-800 border border-rose-200">Missed</span>
                                @elseif($item['status'] === 'warning')
                                    <span class="shrink-0 px-2 py-0.5 rounded-md text-[10px] font-bold uppercase bg-amber-100 text-amber-800 border border-amber-200">Attention</span>
                                @else
                                    <span class="shrink-0 px-2 py-0.5 rounded-md text-[10px] font-bold uppercase bg-slate-100 text-slate-600 border border-slate-200">Pending</span>
                                @endif

                                <div class="min-w-0">
                                    <div class="flex items-center gap-2">
                                        <button type="button" onclick="scrollToJob('{{ $item['anchor'] }}')"
                                                class="text-xs font-bold text-slate-900 hover:text-indigo-600 truncate text-left">
                                            {{ $item['name'] }}
                                        </button>
                                        <span class="text-[10px] font-mono text-slate-400 shrink-0">{{ $item['group'] }} · {{ $item['schedule_label'] }}</span>
                                    </div>
                                    <div class="text-[11px] text-slate-500 truncate">
                                        {{ $item['verified_value'] }} — {{ $item['status_label'] }}
                                    </div>
                                </div>
                            </div>

                            <div class="flex items-center gap-1.5 shrink-0">
                                <button type="button"
                                        onclick="openLogViewer('{{ $item['log_file'] }}', '{{ $item['name'] }}')"
                                        class="px-2 py-1 rounded-md text-[11px] font-medium text-slate-600 bg-slate-100 hover:bg-slate-200 border border-slate-200">
                                    Log
                                </button>
                                <form action="{{ route('cron.run') }}" method="POST" class="inline" onsubmit="return handleSingleRun(this, '{{ $item['name'] }}');">
                                    @csrf
                                    <input type="hidden" name="command" value="{{ $item['command'] }}">
                                    <button type="submit"
                                            class="px-2.5 py-1 rounded-md text-[11px] font-bold transition-colors {{ $item['status'] === 'danger' ? 'bg-rose-600 hover:bg-rose-700 text-white' : 'bg-indigo-600 hover:bg-indigo-700 text-white' }}">
                                        Run
                                    </button>
                                </form>
                            </div>
                        </div>
                    @endforeach
                    <div id="watchlist-empty-msg" class="hidden p-5 text-center text-xs text-slate-500">
                        No items in this category.
                    </div>
                @endif
            </div>
        </div>

        <!-- Right: Pipeline Step-Matrix & Page Readiness -->
        <div class="lg:col-span-5 bg-white rounded-2xl border border-slate-200 shadow-xs p-4 flex flex-col justify-between gap-3">
            <!-- Mini Job Matrix -->
            <div>
                <div class="flex items-center justify-between mb-2">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-600">Pipeline Quick-Glance</h3>
                    <span class="text-[11px] text-slate-400">Click any badge to jump</span>
                </div>
                <div class="flex flex-wrap gap-1.5">
                    @foreach($allJobs as $item)
                        @php
                            $chipClasses = match($item['status']) {
                                'success' => 'bg-emerald-50 text-emerald-800 border-emerald-200 hover:bg-emerald-100',
                                'danger'  => 'bg-rose-50 text-rose-800 border-rose-200 hover:bg-rose-100',
                                'warning' => 'bg-amber-50 text-amber-800 border-amber-200 hover:bg-amber-100',
                                default   => 'bg-slate-50 text-slate-600 border-slate-200 hover:bg-slate-100',
                            };
                            $dotClass = match($item['status']) {
                                'success' => 'bg-emerald-500',
                                'danger'  => 'bg-rose-500 animate-pulse',
                                'warning' => 'bg-amber-500',
                                default   => 'bg-slate-400',
                            };
                        @endphp
                        <button type="button" onclick="scrollToJob('{{ $item['anchor'] }}')"
                                title="{{ $item['name'] }} ({{ $item['status_label'] }})"
                                class="inline-flex items-center gap-1.5 px-2 py-1 rounded-lg text-[11px] font-semibold border transition-colors {{ $chipClasses }}">
                            <span class="w-1.5 h-1.5 rounded-full {{ $dotClass }}"></span>
                            <span class="truncate max-w-[130px]">{{ $item['name'] }}</span>
                        </button>
                    @endforeach
                </div>
            </div>

            <!-- Dependent Pages Summary -->
            <div class="pt-3 border-t border-slate-100">
                <div class="flex items-center justify-between mb-2">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-600">Trading Screens Readiness</h3>
                    <span class="text-[11px] font-bold {{ $impairedPages->isEmpty() ? 'text-emerald-700' : 'text-rose-700' }}">
                        {{ $readyPagesCount }}/{{ $totalPagesCount }} Ready
                    </span>
                </div>
                <div class="grid grid-cols-2 gap-1.5">
                    @foreach($pageReadiness as $page)
                        <a href="{{ route($page['route']) }}"
                           class="flex items-center justify-between gap-1.5 px-2.5 py-1.5 rounded-lg border text-[11px] font-semibold transition-colors {{ $page['is_ready'] ? 'bg-slate-50/70 border-slate-200 text-slate-700 hover:border-indigo-300' : 'bg-rose-50/70 border-rose-200 text-rose-800 hover:border-rose-300' }}">
                            <span class="truncate">{{ $page['name'] }}</span>
                            <span class="w-2 h-2 rounded-full shrink-0 {{ $page['is_ready'] ? 'bg-emerald-500' : 'bg-rose-500 animate-pulse' }}"></span>
                        </a>
                    @endforeach
                </div>
            </div>
        </div>
    </div>

    <!-- SECTION 1: Pre-Market Cron Timeline (08:50 AM to 09:14 AM) -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="p-4 sm:p-5 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <div class="flex items-center gap-2">
                    <span class="w-2.5 h-2.5 rounded-full bg-indigo-600"></span>
                    <h2 class="text-base sm:text-lg font-bold text-slate-900 tracking-tight">Pre-Market Cron Jobs (Runs Before 09:15 AM)</h2>
                </div>
                <p class="text-xs text-slate-500 mt-0.5">
                    Scheduled in sequence before trade start. Run individually or all at once if morning scheduler was missed.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <div class="inline-flex rounded-lg bg-slate-100 p-0.5 text-[11px] font-semibold border border-slate-200">
                    <button type="button" onclick="filterPreMarketRows('all', this)" class="premarket-filter-btn px-2.5 py-1 rounded-md bg-white text-slate-900 shadow-2xs">All</button>
                    <button type="button" onclick="filterPreMarketRows('open', this)" class="premarket-filter-btn px-2.5 py-1 rounded-md text-slate-600 hover:text-slate-900">Attention / Pending</button>
                    <button type="button" onclick="filterPreMarketRows('success', this)" class="premarket-filter-btn px-2.5 py-1 rounded-md text-slate-600 hover:text-slate-900">Verified</button>
                </div>
                <span class="px-2.5 py-1 rounded-full text-xs font-bold {{ $preMarketAllReady ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' }}">
                    {{ $preMarketSuccessCount }} of {{ $preMarketCriticalTotal }} Complete
                </span>
            </div>
        </div>

        <!-- Table of Pre-Market Tasks -->
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-slate-50/75 border-b border-slate-200/80 text-[11px] font-bold uppercase tracking-wider text-slate-600">
                        <th class="py-3 px-4 w-28">Scheduled</th>
                        <th class="py-3 px-4">Task & Command</th>
                        <th class="py-3 px-4 w-32">Status</th>
                        <th class="py-3 px-4">Today Verified Data</th>
                        <th class="py-3 px-4 w-36 text-center">Log Snippet</th>
                        <th class="py-3 px-4 w-36 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-xs">
                    @foreach($preMarketJobs as $job)
                        <tr id="job-pre-{{ $loop->index }}" data-status="{{ $job['status'] }}" class="premarket-row hover:bg-slate-50/50 transition-colors {{ $job['status'] === 'danger' ? 'bg-rose-50/30' : '' }}">
                            
                            <!-- Scheduled Time -->
                            <td class="py-3.5 px-4 font-mono font-bold text-slate-800 whitespace-nowrap">
                                <div class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded bg-slate-100 border border-slate-200">
                                    <svg class="w-3 h-3 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                    {{ $job['time'] }}
                                </div>
                            </td>

                            <!-- Task & Command -->
                            <td class="py-3.5 px-4">
                                <div class="font-bold text-slate-900 text-sm flex items-center gap-2">
                                    {{ $job['name'] }}
                                    @if($job['critical'])
                                        <span class="text-[9px] font-bold uppercase px-1.5 py-0.2 rounded bg-rose-100 text-rose-700 border border-rose-200">Critical</span>
                                    @endif
                                </div>
                                <div class="text-[11px] text-slate-500 mt-0.5">{{ $job['description'] }}</div>
                                <code class="inline-block mt-1 text-[10px] font-mono text-indigo-700 bg-indigo-50/80 px-1.5 py-0.5 rounded border border-indigo-100">
                                    php artisan {{ $job['command'] }}
                                </code>
                            </td>

                            <!-- Status Badge -->
                            <td class="py-3.5 px-4 whitespace-nowrap">
                                @if($job['status'] === 'success')
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-bold bg-emerald-100 text-emerald-800 border border-emerald-200">
                                        <svg class="w-3.5 h-3.5 text-emerald-600" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/></svg>
                                        Verified
                                    </span>
                                @elseif($job['status'] === 'danger')
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-bold bg-rose-100 text-rose-800 border border-rose-200 animate-pulse">
                                        <svg class="w-3.5 h-3.5 text-rose-600" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z" clip-rule="evenodd"/></svg>
                                        Missed / Missing
                                    </span>
                                @elseif($job['status'] === 'warning')
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-bold bg-amber-100 text-amber-800 border border-amber-200">
                                        <svg class="w-3.5 h-3.5 text-amber-600" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z" clip-rule="evenodd"/></svg>
                                        Attention
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-slate-100 text-slate-600 border border-slate-200">
                                        <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>
                                        Pending Time
                                    </span>
                                @endif
                            </td>

                            <!-- Today Verified Value -->
                            <td class="py-3.5 px-4">
                                <div class="font-mono text-xs font-semibold text-slate-800">
                                    {{ $job['verified_value'] }}
                                </div>
                                <div class="text-[11px] text-slate-400 mt-0.5">
                                    {{ $job['status_label'] }}
                                </div>
                            </td>

                            <!-- Log Modal Trigger -->
                            <td class="py-3.5 px-4 text-center whitespace-nowrap">
                                <button type="button" 
                                        onclick="openLogViewer('{{ $job['log_file'] }}', '{{ $job['name'] }}')"
                                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[11px] font-medium text-slate-600 bg-slate-100 hover:bg-slate-200 hover:text-slate-900 border border-slate-200 transition-colors">
                                    <svg class="w-3 h-3 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                    View Log
                                </button>
                            </td>

                            <!-- Manual Run Action -->
                            <td class="py-3.5 px-4 text-right whitespace-nowrap">
                                <form action="{{ route('cron.run') }}" method="POST" class="inline" onsubmit="return handleSingleRun(this, '{{ $job['name'] }}');">
                                    @csrf
                                    <input type="hidden" name="command" value="{{ $job['command'] }}">
                                    <button type="submit" 
                                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold transition-all shadow-2xs
                                            {{ $job['status'] === 'danger' 
                                                ? 'bg-rose-600 hover:bg-rose-700 text-white animate-pulse' 
                                                : 'bg-white hover:bg-slate-100 text-slate-700 border border-slate-300' }}">
                                        <svg class="w-3.5 h-3.5 {{ $job['status'] === 'danger' ? 'text-white' : 'text-slate-500' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z" />
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                        </svg>
                                        <span>Run Now</span>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <!-- SECTION 2: Intraday Market Operations & EOD Archival (09:15 - 15:40) -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="p-5 sm:p-6 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <div class="flex items-center gap-2">
                    <span class="w-2.5 h-2.5 rounded-full bg-emerald-500"></span>
                    <h2 class="text-lg font-bold text-slate-900 tracking-tight">Intraday Live Stream & EOD Archival Jobs</h2>
                </div>
                <p class="text-xs text-slate-500 mt-1">
                    Continuous real-time collection during market hours (09:15 - 15:35) and post-market 5m candle aggregation.
                </p>
            </div>
            
            <div class="flex flex-wrap items-center gap-2.5">
                <div class="flex items-center gap-2 text-xs text-slate-500">
                    <span>Active Collector:</span>
                    <span class="font-mono font-bold text-slate-800">ohlc:collect-1min</span>
                </div>

                <!-- 1-Click Self-Healing Refill Action -->
                <form action="{{ route('cron.clear-locks-and-refill') }}" method="POST" class="inline" onsubmit="return handleClearSubmit(this, 'Heal & Refill Missed Candles', 'Clearing any locks and backfilling 1m & 5m intraday candles...');">
                    @csrf
                    <button type="submit" 
                            title="Clear any stuck locks and refill today's missed 1m/5m candles from market open"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold text-emerald-800 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 transition-colors shadow-2xs">
                        <svg class="w-3.5 h-3.5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                        </svg>
                        <span>Heal & Refill Missed Candles</span>
                    </button>
                </form>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-slate-50/75 border-b border-slate-200/80 text-[11px] font-bold uppercase tracking-wider text-slate-600">
                        <th class="py-3 px-4 w-44">Schedule Frequency</th>
                        <th class="py-3 px-4">Task & Command</th>
                        <th class="py-3 px-4 w-32">Status</th>
                        <th class="py-3 px-4">Today Live Metrics</th>
                        <th class="py-3 px-4 w-36 text-center">Log Snippet</th>
                        <th class="py-3 px-4 w-36 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-xs">
                    @foreach($intradayJobs as $job)
                        <tr id="job-intra-{{ $loop->index }}" class="hover:bg-slate-50/50 transition-colors">
                            <td class="py-3.5 px-4 font-mono font-medium text-slate-700 whitespace-nowrap">
                                <span class="px-2 py-0.5 rounded bg-slate-100 border border-slate-200 text-xs">
                                    {{ $job['schedule'] }}
                                </span>
                            </td>

                            <td class="py-3.5 px-4">
                                <div class="font-bold text-slate-900 text-sm">{{ $job['name'] }}</div>
                                <div class="text-[11px] text-slate-500 mt-0.5">{{ $job['description'] }}</div>
                                <code class="inline-block mt-1 text-[10px] font-mono text-indigo-700 bg-indigo-50/80 px-1.5 py-0.5 rounded border border-indigo-100">
                                    php artisan {{ $job['command'] }}
                                </code>
                            </td>

                            <td class="py-3.5 px-4 whitespace-nowrap">
                                @if($job['status'] === 'success')
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-bold bg-emerald-100 text-emerald-800 border border-emerald-200">
                                        <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                                        Active
                                    </span>
                                @elseif($job['status'] === 'danger')
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-bold bg-rose-100 text-rose-800 border border-rose-200">
                                        <svg class="w-3.5 h-3.5 text-rose-600" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z" clip-rule="evenodd"/></svg>
                                        Stalled / Error
                                    </span>
                                @elseif($job['status'] === 'warning')
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-bold bg-amber-100 text-amber-800 border border-amber-200">
                                        <svg class="w-3.5 h-3.5 text-amber-600" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z" clip-rule="evenodd"/></svg>
                                        Check Delay
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-slate-100 text-slate-600 border border-slate-200">
                                        <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>
                                        Scheduled
                                    </span>
                                @endif
                            </td>

                            <td class="py-3.5 px-4 font-mono text-xs font-semibold text-slate-800">
                                <div>{{ $job['verified_value'] }}</div>
                                <div class="text-[11px] text-slate-400 font-sans mt-0.5">{{ $job['status_label'] }}</div>
                            </td>

                            <td class="py-3.5 px-4 text-center whitespace-nowrap">
                                <button type="button" 
                                        onclick="openLogViewer('{{ $job['log_file'] }}', '{{ $job['name'] }}')"
                                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[11px] font-medium text-slate-600 bg-slate-100 hover:bg-slate-200 hover:text-slate-900 border border-slate-200 transition-colors">
                                    <svg class="w-3 h-3 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                    View Log
                                </button>
                            </td>

                            <td class="py-3.5 px-4 text-right whitespace-nowrap">
                                <form action="{{ route('cron.run') }}" method="POST" class="inline" onsubmit="return handleSingleRun(this, '{{ $job['name'] }}');">
                                    @csrf
                                    <input type="hidden" name="command" value="{{ $job['command'] }}">
                                    <button type="submit" 
                                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold bg-white hover:bg-slate-100 text-slate-700 border border-slate-300 transition-colors shadow-2xs">
                                        <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z" />
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                        </svg>
                                        <span>Run Once</span>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <!-- SECTION 2B: Weekly & Post-Expiry Historical Sync Operations -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="p-5 sm:p-6 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <div class="flex items-center gap-2">
                    <span class="w-2.5 h-2.5 rounded-full bg-amber-500"></span>
                    <h2 class="text-lg font-bold text-slate-900 tracking-tight">Weekly & Post-Expiry History Sync Operations</h2>
                </div>
                <p class="text-xs text-slate-500 mt-1">
                    Run every week or after weekly OPT / monthly FUT expiry to sync contracts, index & option OHLC, gaps, ATM day data, futures, and build-up in one pipeline.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2 text-xs text-slate-500">
                <span class="px-2.5 py-1 rounded-full bg-amber-50 text-amber-800 border border-amber-200 font-semibold">
                    Manual / Post-Expiry
                </span>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-slate-50/75 border-b border-slate-200/80 text-[11px] font-bold uppercase tracking-wider text-slate-600">
                        <th class="py-3 px-4 w-44">Schedule / Cadence</th>
                        <th class="py-3 px-4">Task & Command</th>
                        <th class="py-3 px-4 w-32">Status</th>
                        <th class="py-3 px-4">Synced Expiries & Metrics</th>
                        <th class="py-3 px-4 w-32 text-center">Log Snippet</th>
                        <th class="py-3 px-4 w-56 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-xs">
                    @foreach($weeklyJobs ?? [] as $job)
                        <tr id="job-weekly-{{ $loop->index }}" class="hover:bg-slate-50/50 transition-colors">
                            <td class="py-3.5 px-4 font-mono font-medium text-slate-700 whitespace-nowrap">
                                <span class="px-2 py-0.5 rounded bg-amber-50 border border-amber-200 text-amber-800 text-xs">
                                    {{ $job['schedule'] }}
                                </span>
                            </td>

                            <td class="py-3.5 px-4">
                                <div class="font-bold text-slate-900 text-sm">{{ $job['name'] }}</div>
                                <div class="text-[11px] text-slate-500 mt-0.5 max-w-2xl leading-relaxed">{{ $job['description'] }}</div>
                                <div class="mt-2 flex flex-wrap items-center gap-1.5">
                                    <code class="inline-block text-[10px] font-mono text-indigo-700 bg-indigo-50/80 px-1.5 py-0.5 rounded border border-indigo-100">
                                        php artisan {{ $job['command'] }} --pending
                                    </code>
                                    <button type="button"
                                            onclick="copyCliCommand('php artisan {{ $job['command'] }} --pending', this)"
                                            class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] font-semibold bg-slate-100 hover:bg-slate-200 text-slate-600 border border-slate-200 transition-colors">
                                        Copy
                                    </button>
                                    <code class="inline-block text-[10px] font-mono text-slate-600 bg-slate-100 px-1.5 py-0.5 rounded border border-slate-200">
                                        --dry-run
                                    </code>
                                    <code class="inline-block text-[10px] font-mono text-slate-600 bg-slate-100 px-1.5 py-0.5 rounded border border-slate-200">
                                        --expiry=YYYY-MM-DD
                                    </code>
                                    <code class="inline-block text-[10px] font-mono text-slate-600 bg-slate-100 px-1.5 py-0.5 rounded border border-slate-200">
                                        --with-3m-buildup
                                    </code>
                                </div>
                            </td>

                            <td class="py-3.5 px-4 whitespace-nowrap">
                                @if($job['status'] === 'success')
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-bold bg-emerald-100 text-emerald-800 border border-emerald-200">
                                        <svg class="w-3.5 h-3.5 text-emerald-600" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/></svg>
                                        Up to Date
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-bold bg-amber-100 text-amber-800 border border-amber-200">
                                        <span class="w-2 h-2 rounded-full bg-amber-500"></span>
                                        Pending Sync
                                    </span>
                                @endif
                            </td>

                            <td class="py-3.5 px-4 font-mono text-xs font-semibold text-slate-800">
                                <div>{{ $job['verified_value'] }}</div>
                                <div class="text-[11px] text-slate-400 font-sans mt-0.5">{{ $job['status_label'] }}</div>
                            </td>

                            <td class="py-3.5 px-4 text-center whitespace-nowrap">
                                <button type="button"
                                        onclick="openLogViewer('{{ $job['log_file'] }}', '{{ $job['name'] }}')"
                                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[11px] font-medium text-slate-600 bg-slate-100 hover:bg-slate-200 hover:text-slate-900 border border-slate-200 transition-colors">
                                    <svg class="w-3 h-3 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                    View Log
                                </button>
                            </td>

                            <td class="py-3.5 px-4 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-1.5">
                                    <form action="{{ route('cron.run') }}" method="POST" class="inline" onsubmit="return handleSingleRun(this, 'History Sync (Dry Run)');">
                                        @csrf
                                        <input type="hidden" name="command" value="{{ $job['command'] }}">
                                        <input type="hidden" name="dry_run" value="1">
                                        <button type="submit"
                                                title="Preview pending OPT/FUT expiries without executing API calls"
                                                class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-xs font-semibold bg-white hover:bg-slate-100 text-slate-700 border border-slate-300 transition-colors shadow-2xs">
                                            Dry Run
                                        </button>
                                    </form>
                                    <form action="{{ route('cron.run') }}" method="POST" class="inline" onsubmit="if(!confirm('Run upstox:sync-history-pipeline --pending? For multiple expiries, CLI is recommended due to API cooldowns.')) return false; return handleSingleRun(this, '{{ $job['name'] }}');">
                                        @csrf
                                        <input type="hidden" name="command" value="{{ $job['command'] }}">
                                        <button type="submit"
                                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold bg-amber-600 hover:bg-amber-700 text-white transition-colors shadow-2xs">
                                            Run Sync
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <!-- SECTION 2.5: OneDrive Live Data Backup (3-Day Rolling) -->
    @if(!empty($backupStatus))
        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs p-5 sm:p-6">
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                <div class="space-y-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <h3 class="text-base font-bold text-slate-900 tracking-tight flex items-center gap-2">
                            <svg class="w-5 h-5 text-sky-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 15a4 4 0 004 4h9a5 5 0 10-.1-9.999 5.002 5.002 0 10-9.78 2.096A4.001 4.001 0 003 15z" />
                            </svg>
                            OneDrive Live Data Backup
                        </h3>
                        @if($backupStatus['done_today'])
                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-200">
                                Backed Up Today
                            </span>
                        @elseif($backupStatus['retained_count'] > 0)
                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-amber-100 text-amber-800 border border-amber-200">
                                Pending Today
                            </span>
                        @else
                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-rose-100 text-rose-800 border border-rose-200">
                                No Backup Yet
                            </span>
                        @endif
                    </div>
                    <p class="text-xs text-slate-500">
                        Daily at <strong class="text-slate-700">{{ $backupStatus['daily_at'] }} IST</strong> ·
                        Keeping last <strong class="text-slate-700">{{ $backupStatus['retained_count'] }} / {{ $backupStatus['retention_days'] }} days</strong>
                        ({{ number_format($backupStatus['total_gb'], 2) }} GB gzipped) ·
                        <code class="text-[11px] bg-slate-100 px-1.5 py-0.5 rounded border border-slate-200 text-slate-600">{{ $backupStatus['base_dir'] }}</code>
                    </p>
                    @if($backupStatus['latest'])
                        <div class="text-[11px] text-slate-600 font-mono pt-1">
                            Latest: {{ $backupStatus['latest']['file'] ?? 'N/A' }}
                            ({{ number_format($backupStatus['latest']['raw_mb'] ?? 0, 1) }} MB raw →
                            {{ number_format($backupStatus['latest']['compressed_mb'] ?? 0, 1) }} MB gz ·
                            {{ $backupStatus['latest']['table_count'] ?? 0 }} tables ·
                            {{ $backupStatus['latest']['duration_sec'] ?? 0 }}s)
                        </div>
                    @endif
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <button type="button"
                            onclick="openLogViewer('{{ $backupStatus['log_file'] }}', 'OneDrive Live Data Backup')"
                            class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 border border-slate-200 transition-colors">
                        <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                        View Log
                    </button>

                    <form action="{{ route('cron.run') }}" method="POST" class="inline" onsubmit="return handleSingleRun(this, 'Quick Backup (Tier 1 Only)');">
                        @csrf
                        <input type="hidden" name="command" value="backup:live-data">
                        <input type="hidden" name="tier1_only" value="1">
                        <button type="submit"
                                class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg text-xs font-semibold bg-white hover:bg-slate-50 text-sky-700 border border-sky-300 transition-colors shadow-2xs">
                            Quick Backup (Tier 1)
                        </button>
                    </form>

                    <form action="{{ route('cron.run') }}" method="POST" class="inline" onsubmit="if(!confirm('Run full live-only backup (Tier 1 + option_chains_history) to OneDrive? This streams gzip directly to disk and may take several minutes.')) return false; return handleSingleRun(this, 'Full Live Data Backup (OneDrive)');">
                        @csrf
                        <input type="hidden" name="command" value="backup:live-data">
                        <button type="submit"
                                class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg text-xs font-bold bg-sky-600 hover:bg-sky-700 text-white transition-colors shadow-2xs">
                            Run Full Backup Now
                        </button>
                    </form>
                </div>
            </div>

            @if(!empty($backupStatus['backups']))
                <div class="mt-4 pt-3 border-t border-slate-100 flex flex-wrap gap-2">
                    @foreach($backupStatus['backups'] as $bk)
                        <div class="inline-flex items-center gap-2 px-3 py-1.5 rounded-lg bg-slate-50 border border-slate-200 text-xs">
                            <span class="font-bold text-slate-800">{{ $bk['date'] }}</span>
                            <span class="px-1.5 py-0.5 rounded text-[10px] font-bold uppercase {{ $bk['scope'] === 'full' ? 'bg-sky-100 text-sky-700' : 'bg-slate-200 text-slate-600' }}">{{ $bk['scope'] }}</span>
                            <span class="font-mono text-slate-600">{{ number_format($bk['compressed_mb'], 1) }} MB</span>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    @endif

    <!-- SECTION 3: Dependent Trading Pages Readiness Matrix -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-xs p-5 sm:p-6">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-4 mb-4 border-b border-slate-100">
            <div>
                <h3 class="text-base font-bold text-slate-900 tracking-tight flex items-center gap-2">
                    <svg class="w-5 h-5 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
                    </svg>
                    Trading Pages & Application Features Readiness
                </h3>
                <p class="text-xs text-slate-500 mt-0.5">
                    Real-time sanity check of each trading cockpit based on current day database completeness.
                </p>
            </div>
            <span class="text-xs text-slate-400">Click any card to launch</span>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            @foreach($pageReadiness as $page)
                <div class="p-4 rounded-xl border transition-all hover:shadow-md flex flex-col justify-between
                    {{ $page['is_ready'] ? 'bg-slate-50/60 border-slate-200/80 hover:border-indigo-300' : 'bg-rose-50/40 border-rose-200 hover:border-rose-300' }}">
                    
                    <div>
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded
                                {{ $page['is_ready'] ? 'bg-slate-200/80 text-slate-700' : 'bg-rose-100 text-rose-700' }}">
                                {{ $page['category'] }}
                            </span>

                            @if($page['is_ready'])
                                <span class="inline-flex items-center gap-1 text-[11px] font-bold text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded-full border border-emerald-200">
                                    <svg class="w-3 h-3 text-emerald-600" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/></svg>
                                    Ready
                                </span>
                            @else
                                <span class="inline-flex items-center gap-1 text-[11px] font-bold text-rose-700 bg-rose-100 px-2 py-0.5 rounded-full border border-rose-300 animate-pulse">
                                    <svg class="w-3 h-3 text-rose-600" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z" clip-rule="evenodd"/></svg>
                                    Impaired
                                </span>
                            @endif
                        </div>

                        <h4 class="text-sm font-bold text-slate-900 mt-2">
                            <a href="{{ route($page['route']) }}" class="hover:text-indigo-600 transition-colors inline-flex items-center gap-1">
                                {{ $page['name'] }}
                                <svg class="w-3.5 h-3.5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                            </a>
                        </h4>

                        <p class="text-xs mt-1 leading-relaxed {{ $page['is_ready'] ? 'text-slate-500' : 'text-rose-700 font-medium' }}">
                            {{ $page['reason'] }}
                        </p>
                    </div>

                    <div class="pt-3 mt-3 border-t {{ $page['is_ready'] ? 'border-slate-100' : 'border-rose-200/60' }} flex items-center justify-between gap-2">
                        <a href="{{ route($page['route']) }}" class="text-xs font-semibold text-indigo-600 hover:text-indigo-800 transition-colors inline-flex items-center gap-1">
                            <span>Open Page</span>
                            &rarr;
                        </a>

                        @if(!$page['is_ready'] && !empty($page['fix_command']))
                            <form action="{{ route('cron.run') }}" method="POST" class="inline" onsubmit="return handleSingleRun(this, 'Fix {{ $page['name'] }}');">
                                @csrf
                                <input type="hidden" name="command" value="{{ $page['fix_command'] }}">
                                <button type="submit" class="px-2.5 py-1 text-[11px] font-bold rounded-lg text-white bg-rose-600 hover:bg-rose-700 transition-colors">
                                    Run Fix
                                </button>
                            </form>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    </div>

</div>

<!-- Log Viewer Modal -->
<div id="log-modal" class="fixed inset-0 z-50 hidden bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-3 sm:p-6">
    <div class="bg-white rounded-2xl shadow-2xl border border-slate-200 w-full max-w-4xl max-h-[85vh] flex flex-col overflow-hidden animate-in fade-in duration-150">
        <!-- Modal Header -->
        <div class="p-4 sm:p-5 border-b border-slate-100 flex items-center justify-between bg-slate-50">
            <div class="flex items-center gap-3">
                <div class="w-8 h-8 rounded-lg bg-indigo-50 border border-indigo-200 text-indigo-700 flex items-center justify-center">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                </div>
                <div>
                    <h3 id="modal-log-title" class="font-bold text-sm text-slate-900">Log File Viewer</h3>
                    <p id="modal-log-file" class="text-xs font-mono text-slate-500">filename.log</p>
                </div>
            </div>

            <div class="flex items-center gap-2">
                <button type="button" onclick="refreshCurrentLog()" title="Refresh Log" class="p-2 rounded-lg text-slate-500 hover:text-slate-800 hover:bg-slate-200 transition-colors">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                </button>
                <button type="button" onclick="closeLogViewer()" class="p-2 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-200 transition-colors">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
        </div>

        <!-- Modal Body -->
        <div class="p-4 sm:p-5 flex-1 overflow-y-auto bg-slate-950 font-mono text-xs leading-relaxed text-slate-200">
            <div id="modal-log-updated" class="text-[11px] text-slate-500 mb-2 pb-2 border-b border-slate-800"></div>
            <pre id="modal-log-content" class="whitespace-pre-wrap break-all">Loading log content...</pre>
        </div>

        <!-- Modal Footer -->
        <div class="p-3 sm:p-4 border-t border-slate-100 bg-slate-50 flex items-center justify-between text-xs text-slate-500">
            <span>Showing latest lines from <code id="modal-footer-path" class="text-indigo-600">storage/logs/</code></span>
            <button type="button" onclick="closeLogViewer()" class="px-4 py-1.5 rounded-lg bg-slate-200 hover:bg-slate-300 text-slate-800 font-semibold transition-colors">
                Close
            </button>
        </div>
    </div>
</div>

<!-- Execution Progress Toast -->
<div id="action-toast" class="fixed bottom-6 right-6 z-50 hidden max-w-md w-full bg-slate-900 text-white rounded-2xl shadow-2xl p-4 border border-slate-700 animate-in slide-in-from-bottom duration-200">
    <div class="flex items-start gap-3">
        <svg class="w-5 h-5 text-indigo-400 animate-spin mt-0.5 shrink-0" fill="none" viewBox="0 0 24 24">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
        </svg>
        <div class="flex-1">
            <h4 id="action-toast-title" class="font-bold text-sm text-white">Running Task...</h4>
            <p id="action-toast-msg" class="text-xs text-slate-300 mt-0.5">Please wait while the command executes...</p>
        </div>
    </div>
</div>

<script>
    let activeLogFile = null;
    let autoRefreshTimer = null;
    let autoRefreshCountdown = 30;
    let isAutoRefreshActive = true;

    // Real-time IST Clock display
    setInterval(() => {
        const now = new Date();
        const options = { timeZone: 'Asia/Kolkata', hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: true };
        const el = document.getElementById('clock-display');
        if (el) {
            el.textContent = now.toLocaleTimeString('en-US', options);
        }
    }, 1000);

    // Auto-refresh countdown
    function startAutoRefresh() {
        if (autoRefreshTimer) clearInterval(autoRefreshTimer);
        autoRefreshCountdown = 30;

        autoRefreshTimer = setInterval(() => {
            if (!isAutoRefreshActive) return;
            autoRefreshCountdown--;

            const label = document.getElementById('auto-refresh-label');
            if (label) {
                label.textContent = `Auto (${autoRefreshCountdown}s)`;
            }

            if (autoRefreshCountdown <= 0) {
                window.location.reload();
            }
        }, 1000);
    }

    function toggleAutoRefresh() {
        isAutoRefreshActive = !isAutoRefreshActive;
        const btn = document.getElementById('btn-auto-refresh');
        const label = document.getElementById('auto-refresh-label');

        if (isAutoRefreshActive) {
            btn.className = "inline-flex items-center gap-1.5 px-3 py-2.5 rounded-xl text-xs font-semibold text-emerald-700 bg-emerald-50 border border-emerald-200 hover:bg-emerald-100 transition-colors";
            startAutoRefresh();
        } else {
            btn.className = "inline-flex items-center gap-1.5 px-3 py-2.5 rounded-xl text-xs font-semibold text-slate-600 bg-slate-100 border border-slate-200 hover:bg-slate-200 transition-colors";
            label.textContent = "Auto (Paused)";
            if (autoRefreshTimer) clearInterval(autoRefreshTimer);
        }
    }

    // Single Task execution via AJAX with live progress & completion state
    function handleSingleRun(form, taskName) {
        const btn = form.querySelector('button[type="submit"]');
        const origHtml = btn ? btn.innerHTML : 'Run';
        const origClass = btn ? btn.className : '';
        const startedAt = Date.now();
        let tickTimer = null;

        if (btn) {
            if (btn.disabled) return false;
            btn.disabled = true;
            btn.className = 'inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-amber-500 text-white text-xs font-bold shadow-xs cursor-wait';
            btn.innerHTML = `<span class="inline-block w-3 h-3 border-2 border-white/40 border-t-white rounded-full animate-spin"></span><span>Running 0s</span>`;
            tickTimer = setInterval(() => {
                const sec = Math.floor((Date.now() - startedAt) / 1000);
                btn.innerHTML = `<span class="inline-block w-3 h-3 border-2 border-white/40 border-t-white rounded-full animate-spin"></span><span>Running ${sec}s</span>`;
            }, 1000);
        }

        showToast(`Executing ${taskName}...`, 'Running command and updating log status...');

        const formData = new FormData(form);
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

        fetch("{{ route('cron.run') }}", {
            method: 'POST',
            body: formData,
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrfToken || '',
                'Accept': 'application/json'
            }
        })
        .then(res => res.json())
        .then(data => {
            if (tickTimer) clearInterval(tickTimer);
            const dur = data.duration ?? ((Date.now() - startedAt) / 1000).toFixed(1);
            if (data.success) {
                if (btn) {
                    btn.className = 'inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-emerald-600 text-white text-xs font-bold shadow-xs';
                    btn.innerHTML = `<span>✓ Done ${dur}s</span>`;
                }
                showToast(`Completed: ${taskName}`, data.message || `Finished in ${dur}s.`, true);
                setTimeout(() => window.location.reload(), 1400);
            } else {
                if (btn) {
                    btn.className = 'inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-rose-600 text-white text-xs font-bold shadow-xs';
                    btn.innerHTML = `<span>✕ Failed</span>`;
                    setTimeout(() => {
                        btn.disabled = false;
                        btn.className = origClass;
                        btn.innerHTML = origHtml;
                    }, 3000);
                }
                showToast(`Failed: ${taskName}`, data.message || 'Error occurred.', false);
            }
        })
        .catch(() => {
            if (tickTimer) clearInterval(tickTimer);
            if (btn) {
                btn.disabled = false;
                btn.className = origClass;
                btn.innerHTML = origHtml;
            }
            form.submit();
        });

        return false;
    }

    // Clear Locks & Refill via AJAX
    function handleClearSubmit(form, title, msg) {
        showToast(title, msg);

        const formData = new FormData(form);
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

        fetch(form.action, {
            method: 'POST',
            body: formData,
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrfToken || '',
                'Accept': 'application/json'
            }
        })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                showToast(`Success: ${title}`, data.message, true);
                setTimeout(() => window.location.reload(), 1500);
            } else {
                showToast(`Failed: ${title}`, data.message || 'Error occurred.', false);
            }
        })
        .catch(err => {
            form.submit();
        });

        return false;
    }

    // Pipeline submission
    function handlePipelineSubmit(form) {
        if (!confirm('Run complete Pre-Market Trading Pipeline now? This will execute working days, expiries, previous OHLC, daily trend, index open, and strategies in sequence.')) {
            return false;
        }

        showToast('Running Pre-Market Pipeline...', 'Executing all pre-market tasks in sequence. This may take 5-15 seconds...');
        return true;
    }

    function showToast(title, msg, isSuccess = null) {
        const toast = document.getElementById('action-toast');
        const titleEl = document.getElementById('action-toast-title');
        const msgEl = document.getElementById('action-toast-msg');

        titleEl.textContent = title;
        msgEl.textContent = msg;
        toast.classList.remove('hidden');

        if (isSuccess !== null) {
            setTimeout(() => {
                toast.classList.add('hidden');
            }, 5000);
        }
    }

    // Log Viewer Modal
    function openLogViewer(filename, taskName) {
        activeLogFile = filename;
        document.getElementById('modal-log-title').textContent = `${taskName} — Log Viewer`;
        document.getElementById('modal-log-file').textContent = `storage/logs/${filename}`;
        document.getElementById('modal-footer-path').textContent = `storage/logs/${filename}`;
        document.getElementById('modal-log-content').textContent = 'Fetching latest log lines...';
        document.getElementById('modal-log-updated').textContent = '';
        document.getElementById('log-modal').classList.remove('hidden');

        fetchLogContent(filename);
    }

    function refreshCurrentLog() {
        if (activeLogFile) {
            fetchLogContent(activeLogFile);
        }
    }

    function fetchLogContent(filename) {
        fetch(`{{ route('api.cron.log') }}?file=${encodeURIComponent(filename)}`)
            .then(res => res.json())
            .then(data => {
                const contentEl = document.getElementById('modal-log-content');
                const updatedEl = document.getElementById('modal-log-updated');

                if (data.error) {
                    contentEl.textContent = data.error;
                } else {
                    contentEl.textContent = data.content || '(Log is empty)';
                    updatedEl.textContent = data.updated ? `Last modified: ${data.updated}` : '';
                }
            })
            .catch(err => {
                document.getElementById('modal-log-content').textContent = 'Failed to load log file: ' + err;
            });
    }

    function closeLogViewer() {
        document.getElementById('log-modal').classList.add('hidden');
        activeLogFile = null;
    }

    // Keyboard escape to close modal
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') closeLogViewer();
    });

    // Watchlist & Table Filtering
    function switchWatchlistTab(tab) {
        document.querySelectorAll('.watchlist-tab').forEach(btn => {
            btn.className = 'watchlist-tab px-2.5 py-1 rounded-md transition-colors text-slate-600 hover:text-slate-900';
        });
        const activeBtn = document.getElementById(`tab-watchlist-${tab}`);
        if (activeBtn) {
            activeBtn.className = 'watchlist-tab px-2.5 py-1 rounded-md transition-colors bg-white text-slate-900 shadow-2xs';
        }

        let visibleCount = 0;
        document.querySelectorAll('.watchlist-item').forEach(row => {
            const bucket = row.getAttribute('data-bucket');
            const show = (tab === 'all' || bucket === tab);
            row.classList.toggle('hidden', !show);
            if (show) visibleCount++;
        });

        const emptyMsg = document.getElementById('watchlist-empty-msg');
        if (emptyMsg) {
            emptyMsg.classList.toggle('hidden', visibleCount > 0);
        }
    }

    function filterPreMarketRows(filter, btn) {
        document.querySelectorAll('.premarket-filter-btn').forEach(b => {
            b.className = 'premarket-filter-btn px-2.5 py-1 rounded-md text-slate-600 hover:text-slate-900';
        });
        if (btn) {
            btn.className = 'premarket-filter-btn px-2.5 py-1 rounded-md bg-white text-slate-900 shadow-2xs';
        }

        document.querySelectorAll('.premarket-row').forEach(row => {
            const status = row.getAttribute('data-status');
            let show = true;
            if (filter === 'open') {
                show = status !== 'success';
            } else if (filter === 'success') {
                show = status === 'success';
            }
            row.classList.toggle('hidden', !show);
        });
    }

    function scrollToJob(anchorId) {
        const el = document.getElementById(anchorId);
        if (!el) return;
        if (el.classList.contains('hidden')) {
            const allBtn = document.querySelector('.premarket-filter-btn');
            if (allBtn) filterPreMarketRows('all', allBtn);
        }
        el.scrollIntoView({ behavior: 'smooth', block: 'center' });
        el.classList.add('ring-2', 'ring-indigo-400', 'bg-indigo-50/40');
        setTimeout(() => {
            el.classList.remove('ring-2', 'ring-indigo-400', 'bg-indigo-50/40');
        }, 1800);
    }

    // Copy CLI command helper
    function copyCliCommand(text, btn) {
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text).then(() => {
                const orig = btn.textContent;
                btn.textContent = 'Copied!';
                setTimeout(() => { btn.textContent = orig; }, 1500);
            });
        }
    }

    // Start auto-refresh on load
    startAutoRefresh();
</script>
@endsection
