<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>@yield('title', 'Market Depth')</title>
    @vite('resources/css/app.css')
    @stack('styles')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <style>
        /* ════════════════════════ GLOBAL DISTRACTION-FREE (ZEN MODE) ════════════════════════ */
        body.zen-mode header {
            display: none !important;
        }
        body.zen-mode #page-updated-time {
            display: none !important;
        }
        body.zen-mode main {
            padding: 0 !important;
            margin: 0 !important;
            max-width: 100vw !important;
            width: 100% !important;
        }
        body.zen-mode main > div.mt-4,
        body.zen-mode main > .mt-4 {
            margin-top: 0 !important;
        }
    </style>
</head>
<body class="antialiased bg-gray-100 min-h-screen w-full">
<script>
    window.toggleGlobalZenMode = function(forceState = null) {
        const isZen = forceState !== null
            ? document.body.classList.toggle('zen-mode', forceState)
            : document.body.classList.toggle('zen-mode');

        try {
            sessionStorage.setItem('zen_mode', isZen ? '1' : '0');
        } catch (e) {}

        // Update in-page Zen button labels and states
        const zenBtns = document.querySelectorAll('.zen-mode-toggle-btn, #btn-zen-mode');
        zenBtns.forEach(btn => {
            const icon = btn.querySelector('.zen-btn-icon, #zen-btn-icon');
            const label = btn.querySelector('.zen-btn-label, #zen-btn-label');
            if (icon) icon.textContent = isZen ? '✕' : '⛶';
            if (label) label.textContent = isZen ? 'Exit Zen' : 'Zen';
            if (isZen) {
                btn.classList.add('bg-rose-950', 'border-rose-500/80', 'text-rose-300');
                btn.classList.remove('bg-slate-950', 'border-slate-800', 'text-slate-300');
                btn.title = 'Exit Zen Mode (Esc)';
            } else {
                btn.classList.remove('bg-rose-950', 'border-rose-500/80', 'text-rose-300');
                btn.classList.add('bg-slate-950', 'border-slate-800', 'text-slate-300');
                btn.title = 'Toggle Zen Mode / Distraction-Free (Esc)';
            }
        });

        // Notify charts and dynamic layouts to fit new viewport
        setTimeout(() => {
            window.dispatchEvent(new Event('resize'));
        }, 80);
    };

    // Keyboard shortcut: Press Escape to exit Zen Mode
    window.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && document.body.classList.contains('zen-mode')) {
            window.toggleGlobalZenMode(false);
        }
    });
</script>
@php
    $format = $format ?? 'd M Y, h:i:s'; // e.g. “02 Jun 2025, 10:15 AM”
    $routeName = request()->route()?->getName() ?? '';
@endphp

<header class="sticky top-0 z-40 bg-white border-b border-slate-200 shadow-xs">
    <x-header-nav :format="$format"/>
</header>

<main class="p-2 w-full">
    @yield('filters')
    <div class="mt-4">
        @yield('content')
    </div>
</main>
@if(!Str::startsWith($routeName, ['test.', 'trading.', 'live.strike.chart', 'straddle.chart', 'delta.neutral', 'matching.', 'strike.', 'nifty.matrix', 'nifty.weightage', 'options.breadth', 'vega.analysis', 'nifty.unified', 'order-flow', 'order.flow', 'banknifty-order-flow-depth', 'banknifty.multi.timeframe', 'banknifty.alarm-settings', 'open-high-low', 'expiry.oi.volume.analysis', 'live.straddle.radar', 'gamma-blast', 'nifty.multi.timeframe.monitor', 'nifty.future.flow', 'nifty.option.trader', 'nifty.participation', 'automated.trading']))
{{--    @if(!request()->has('nr'))--}}
<script>
    ( function () {
        function isWithinTradingHours() {
            const now = new Date();
            const day = now.getDay();
            if (day === 0 || day === 6) return false;

            const currentSeconds =
                now.getHours() * 3600 +
                now.getMinutes() * 60 +
                now.getSeconds();

            const startSeconds = 9 * 3600 + 15 * 60 + 9; // 09:15:09
            const endSeconds = 15 * 3600 + 30 * 60 + 9;  // 15:30:09

            return currentSeconds >= startSeconds && currentSeconds <= endSeconds;
        }

        function msUntilNextNineSeconds () {
            const now = new Date();
            const seconds = now.getSeconds();
            const ms = now.getMilliseconds();

            if (seconds < 9) {
                return ( ( 9 - seconds ) * 1000 ) - ms;
            } else {
                return ( ( 60 - seconds + 9 ) * 1000 ) - ms;
            }
        }

        function scheduleReload () {
            const initialDelay = msUntilNextNineSeconds();

            setTimeout(() => {
                if (isWithinTradingHours()) {
                    window.location.reload();
                }

                setInterval(() => {
                    if (isWithinTradingHours()) {
                        window.location.reload();
                    }
                }, 309000); // 5 minutes 9 seconds = 309,000 milliseconds
            }, initialDelay);
        }

        scheduleReload();
    } )();
</script>
@endif
<script>
    // ── Global 09:15:02 AM IST Market-Open One-Shot Reload (All Pages) ──
    (function () {
        function getIstParts() {
            const now = new Date();
            const parts = new Intl.DateTimeFormat('en-CA', {
                timeZone: 'Asia/Kolkata',
                year: 'numeric',
                month: '2-digit',
                day: '2-digit',
                hour: '2-digit',
                minute: '2-digit',
                second: '2-digit',
                weekday: 'short',
                hour12: false
            }).formatToParts(now);
            const map = {};
            parts.forEach(p => { map[p.type] = p.value; });
            const h = parseInt(map.hour, 10) % 24;
            const m = parseInt(map.minute, 10);
            const s = parseInt(map.second, 10);
            return {
                dateStr: `${map.year}-${map.month}-${map.day}`,
                weekday: map.weekday,
                secondsOfDay: h * 3600 + m * 60 + s
            };
        }

        const TARGET_SEC = 9 * 3600 + 15 * 60 + 2; // 09:15:02 IST
        const initIst = getIstParts();
        const isWeekday = (initIst.weekday !== 'Sat' && initIst.weekday !== 'Sun');
        if (!isWeekday || initIst.secondsOfDay >= TARGET_SEC) return;

        const reloadKey = `market_open_reloaded_${initIst.dateStr}_${window.location.pathname}`;
        try {
            if (sessionStorage.getItem(reloadKey) === '1') return;
        } catch (e) {}

        let triggered = false;
        function checkAndReload() {
            if (triggered) return;
            const cur = getIstParts();
            if (cur.dateStr === initIst.dateStr && cur.secondsOfDay >= TARGET_SEC) {
                triggered = true;
                try { sessionStorage.setItem(reloadKey, '1'); } catch (e) {}
                window.location.reload();
            }
        }

        const msUntilTarget = Math.max(1000, (TARGET_SEC - initIst.secondsOfDay) * 1000);
        setTimeout(checkAndReload, msUntilTarget);
        setInterval(checkAndReload, 5000);
        document.addEventListener('visibilitychange', () => {
            if (!document.hidden) checkAndReload();
        });
    })();
</script>
@stack('scripts')
</body>
</html>
