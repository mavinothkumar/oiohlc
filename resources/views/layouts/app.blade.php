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
@if(!Str::startsWith($routeName, ['test.', 'trading.', 'live.strike.chart', 'straddle.chart', 'delta.neutral', 'matching.', 'strike.', 'nifty.matrix', 'nifty.weightage', 'options.breadth', 'vega.analysis', 'nifty.unified', 'order-flow', 'order.flow', 'banknifty-order-flow-depth', 'banknifty.multi.timeframe', 'banknifty.alarm-settings', 'dual-index-confluence', 'open-high-low', 'expiry.oi.volume.analysis', 'live.straddle.radar', 'gamma-blast', 'nifty.multi.timeframe.monitor', 'nifty.future.flow', 'nifty.volume-delta-profile', 'nifty.option.trader', 'nifty.participation', 'automated.trading', 'labs.', 'cpr.']))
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

{{-- GLOBAL DAEMON HEALTH MONITOR: Loud Emergency Siren + Auto-Failover to Browser Feed --}}
<div id="daemon-emergency-banner" class="hidden fixed top-0 left-0 right-0 z-[99999] bg-rose-700 border-b-2 border-yellow-300 text-white px-4 py-2 shadow-2xl flex flex-wrap items-center justify-between gap-2 font-mono text-xs animate-pulse">
    <div class="flex items-center gap-2 min-w-0">
        <span class="px-2 py-0.5 rounded bg-yellow-300 text-black font-black tracking-wider shrink-0">🚨 EMERGENCY</span>
        <span id="daemon-emergency-text" class="font-bold truncate">Headless daemon feed stopped!</span>
        <span id="daemon-failover-badge" class="hidden px-2 py-0.5 rounded bg-emerald-400 text-black text-[10px] font-black shrink-0">BROWSER FAILOVER ACTIVE</span>
    </div>
    <div class="flex items-center gap-2 shrink-0">
        <button id="daemon-siren-test" type="button" class="px-2 py-0.5 rounded bg-black/30 hover:bg-black/50 border border-white/40 text-white text-[10px] font-bold cursor-pointer">🔊 Test Siren</button>
        <button id="daemon-siren-mute" type="button" class="px-2.5 py-0.5 rounded bg-yellow-300 hover:bg-yellow-200 text-black text-[10px] font-black cursor-pointer">🔇 Mute 5m</button>
    </div>
</div>

<script>
(() => {
    let mutedUntil = 0;
    let consecutiveErrors = 0;
    let sirenTimer = null;
    let isEmergencyActive = false;

    function playEmergencySiren() {
        if (Date.now() < mutedUntil) return;
        try {
            const AudioCtx = window.AudioContext || window.webkitAudioContext;
            if (!AudioCtx) return;
            const ctx = new AudioCtx();
            const now = ctx.currentTime;
            // Loud dual-tone emergency alarm (3 sweeps)
            for (let i = 0; i < 3; i++) {
                const t0 = now + i * 0.42;
                const osc = ctx.createOscillator();
                const gain = ctx.createGain();
                osc.type = 'sawtooth';
                osc.frequency.setValueAtTime(i % 2 === 0 ? 880 : 620, t0);
                osc.frequency.linearRampToValueAtTime(i % 2 === 0 ? 1120 : 520, t0 + 0.34);
                gain.gain.setValueAtTime(0.001, t0);
                gain.gain.exponentialRampToValueAtTime(0.28, t0 + 0.03);
                gain.gain.exponentialRampToValueAtTime(0.001, t0 + 0.38);
                osc.connect(gain);
                gain.connect(ctx.destination);
                osc.start(t0);
                osc.stop(t0 + 0.40);
            }
        } catch (_) {}
    }

    function startSirenLoop() {
        if (sirenTimer) return;
        playEmergencySiren();
        sirenTimer = setInterval(() => {
            if (!isEmergencyActive) {
                clearInterval(sirenTimer);
                sirenTimer = null;
                return;
            }
            playEmergencySiren();
        }, 4500);
    }

    function stopSirenLoop() {
        isEmergencyActive = false;
        if (sirenTimer) {
            clearInterval(sirenTimer);
            sirenTimer = null;
        }
    }

    function setEmergencyState(active, message, failoverOn) {
        const banner = document.getElementById('daemon-emergency-banner');
        const txt = document.getElementById('daemon-emergency-text');
        const fo = document.getElementById('daemon-failover-badge');

        // Auto-toggle browser DB writer ONLY when daemon is actually unhealthy
        window.ENABLE_BROWSER_ORDER_FLOW_DB_WRITES = !!failoverOn;

        if (active) {
            isEmergencyActive = true;
            if (txt) txt.textContent = message;
            if (banner) banner.classList.remove('hidden');
            if (fo) {
                if (failoverOn) fo.classList.remove('hidden');
                else fo.classList.add('hidden');
            }
            startSirenLoop();
        } else {
            stopSirenLoop();
            if (banner) banner.classList.add('hidden');
        }
    }

    async function checkDaemonHealth() {
        try {
            const res = await fetch('/api/order-flow/daemon-health', { headers: { Accept: 'application/json' }, cache: 'no-store' });
            if (!res.ok) throw new Error(`HTTP ${res.status}`);
            const d = await res.json();
            consecutiveErrors = 0;

            if (!d.is_market_hours || d.is_market_holiday) {
                setEmergencyState(false, '', false);
                return;
            }

            if (d.any_stale) {
                const parts = [];
                Object.values(d.daemons || {}).forEach((dm) => {
                    if (dm.is_stale) {
                        const age = dm.tick_age_sec != null ? `${dm.tick_age_sec}s` : (dm.dom_age_sec != null ? `${dm.dom_age_sec}s` : 'NO DATA');
                        parts.push(`${dm.symbol}: ${dm.status} (${age})`);
                    }
                });
                setEmergencyState(
                    true,
                    `DAEMON FEED DOWN/FROZEN [${parts.join(' | ')}] — Restart start-all-dom-daemons.bat!`,
                    true
                );
            } else {
                setEmergencyState(false, '', false);
            }
        } catch (err) {
            consecutiveErrors++;
            if (consecutiveErrors >= 2) {
                setEmergencyState(true, 'SERVER / INTERNET CONNECTION LOST — Unable to verify daemon health!', false);
            }
        }
    }

    document.getElementById('daemon-siren-mute')?.addEventListener('click', () => {
        mutedUntil = Date.now() + (5 * 60 * 1000);
        const btn = document.getElementById('daemon-siren-mute');
        if (btn) {
            btn.textContent = 'Muted (5m)';
            setTimeout(() => { btn.textContent = '🔇 Mute 5m'; }, 5 * 60 * 1000);
        }
    });
    document.getElementById('daemon-siren-test')?.addEventListener('click', () => {
        mutedUntil = 0;
        playEmergencySiren();
    });

    // Expose manual helpers
    window.DaemonHealthGuard = {
        checkNow: checkDaemonHealth,
        testSiren: playEmergencySiren,
    };

    // Start monitoring after short initial delay
    setTimeout(checkDaemonHealth, 4000);
    setInterval(checkDaemonHealth, 15000);
})();
</script>
</body>
</html>
