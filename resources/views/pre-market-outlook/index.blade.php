<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>09:15 Pre-Market Outlook — OI OHLC PRO</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-slate-950 text-slate-100 min-h-screen font-sans antialiased">
    <x-header-nav />

    @php
        $biasColor = match($outlook->bias) {
            'BULLISH' => 'from-emerald-950/90 to-slate-900 border-emerald-500/50 text-emerald-300',
            'BEARISH' => 'from-rose-950/90 to-slate-900 border-rose-500/50 text-rose-300',
            default   => 'from-amber-950/80 to-slate-900 border-amber-500/50 text-amber-300',
        };
        $biasBadge = match($outlook->bias) {
            'BULLISH' => 'bg-emerald-500/20 text-emerald-300 border-emerald-500/50',
            'BEARISH' => 'bg-rose-500/20 text-rose-300 border-rose-500/50',
            default   => 'bg-amber-500/20 text-amber-300 border-amber-500/50',
        };
        $volBadge = match($outlook->volatility_regime) {
            'HIGH_EVENT' => 'bg-rose-950 text-rose-300 border-rose-500/60',
            'ELEVATED'   => 'bg-amber-950 text-amber-300 border-amber-500/60',
            default      => 'bg-sky-950 text-sky-300 border-sky-500/60',
        };
        $factors = $outlook->priority_factors_json ?? [];
        $lh = $outlook->last_hour_json ?? [];
        $fd = $outlook->fii_dii_json ?? [];
        $nd = $outlook->news_events_json ?? [];
        $gaugePct = max(0, min(100, (($outlook->bias_score + 100) / 200) * 100));
    @endphp

    <main class="w-full px-4 sm:px-6 lg:px-8 py-6 space-y-6">
        <!-- Top Header & Controls -->
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-black tracking-tight text-white flex items-center gap-2">
                    <span>🌅</span>
                    <span>09:15 Pre-Market Bias &amp; Priority Engine</span>
                </h1>
                <p class="text-xs text-slate-400 mt-0.5 font-mono">
                    Auto-generated weekdays at 09:15 IST • Prev Session: <span class="text-slate-200 font-bold">{{ $outlook->prev_trade_date?->toDateString() ?? 'N/A' }}</span>
                    • Last Updated: <span class="text-cyan-300">{{ $outlook->generated_at?->setTimezone('Asia/Kolkata')->format('d M Y, H:i:s') ?? '--' }} IST</span>
                </p>
            </div>
            <div class="flex items-center gap-2">
                <form method="GET" action="{{ route('pre-market-outlook.index') }}" class="flex items-center gap-2">
                    <input type="date" name="date" value="{{ $selectedDate }}"
                           onchange="this.form.submit()"
                           class="bg-slate-900 border border-slate-700 rounded-lg px-3 py-1.5 text-xs font-mono text-slate-200 focus:outline-none focus:border-cyan-500">
                </form>
                <button type="button" id="btn-regen-outlook" onclick="regenerateOutlook()"
                        class="px-3.5 py-1.5 rounded-lg bg-cyan-600 hover:bg-cyan-500 text-white text-xs font-bold shadow cursor-pointer transition flex items-center gap-1.5">
                    <span>🔄</span>
                    <span>Regenerate Now</span>
                </button>
            </div>
        </div>

        <!-- Hero Bias Gauge + Playbook -->
        <section class="rounded-2xl border bg-gradient-to-br {{ $biasColor }} p-5 shadow-xl space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div class="space-y-1">
                    <div class="text-[11px] font-mono uppercase tracking-widest text-slate-400">Overall Pre-Market Directional Bias</div>
                    <div class="flex items-center gap-3 flex-wrap">
                        <span class="px-3.5 py-1 rounded-xl border text-xl font-black tracking-wide {{ $biasBadge }}">
                            {{ $outlook->bias }}
                        </span>
                        <span class="text-2xl font-black font-mono text-white">
                            {{ $outlook->bias_score >= 0 ? '+' : '' }}{{ number_format($outlook->bias_score, 1) }} <span class="text-xs text-slate-400 font-normal">/ ±100</span>
                        </span>
                        <span class="px-2.5 py-1 rounded-lg bg-slate-900/80 border border-slate-700 text-xs font-mono text-slate-200">
                            Confidence: <strong class="text-cyan-300">{{ $outlook->confidence_pct }}%</strong>
                        </span>
                        <span class="px-2.5 py-1 rounded-lg border text-xs font-mono font-bold {{ $volBadge }}">
                            Volatility: {{ str_replace('_', ' ', $outlook->volatility_regime) }}
                        </span>
                    </div>
                </div>
                <div class="flex items-center gap-4 text-xs font-mono bg-slate-950/60 px-4 py-2.5 rounded-xl border border-slate-800">
                    <div>
                        <div class="text-slate-400 text-[10px]">PREV CLOSE</div>
                        <div class="text-white font-bold text-sm">{{ $outlook->prev_close ? number_format($outlook->prev_close, 2) : '--' }}</div>
                    </div>
                    <div class="h-6 w-px bg-slate-800"></div>
                    <div>
                        <div class="text-slate-400 text-[10px]">PRE-OPEN</div>
                        <div class="text-cyan-300 font-bold text-sm">{{ $outlook->preopen_price ? number_format($outlook->preopen_price, 2) : 'Awaiting' }}</div>
                    </div>
                    <div class="h-6 w-px bg-slate-800"></div>
                    <div>
                        <div class="text-slate-400 text-[10px]">GAP</div>
                        <div class="font-bold text-sm {{ ($outlook->gap_points ?? 0) >= 0 ? 'text-emerald-400' : 'text-rose-400' }}">
                            {{ $outlook->gap_points !== null ? (($outlook->gap_points >= 0 ? '+' : '') . number_format($outlook->gap_points, 1) . 'p') : '--' }}
                        </div>
                    </div>
                </div>
            </div>

            <!-- Visual Bias Spectrum Bar -->
            <div class="space-y-1">
                <div class="flex justify-between text-[10px] font-mono text-slate-400">
                    <span>-100 STRONG BEAR</span>
                    <span>0 NEUTRAL</span>
                    <span>+100 STRONG BULL</span>
                </div>
                <div class="relative h-3 rounded-full bg-gradient-to-r from-rose-600/60 via-slate-700 to-emerald-600/60 overflow-hidden border border-slate-700">
                    <div class="absolute top-0 bottom-0 w-1.5 bg-white shadow-[0_0_8px_#fff] rounded-full" style="left: calc({{ $gaugePct }}% - 3px);"></div>
                </div>
            </div>

            <!-- Enterprise Step-by-Step First Few Candles Playbook -->
            @php
                $supLabel = !empty($lh['yd_sup']) ? number_format((float) $lh['yd_sup'], 0) : 'Prev Day Low';
                $resLabel = !empty($lh['yd_res']) ? number_format((float) $lh['yd_res'], 0) : 'Prev Day High';
                $scoreFormatted = ($outlook->bias_score >= 0 ? '+' : '') . number_format($outlook->bias_score, 1);
                $isHighVol = $outlook->volatility_regime === 'HIGH_EVENT';

                $playbookSteps = match($outlook->bias) {
                    'BULLISH' => [
                        [
                            'step' => '01',
                            'tag'  => '09:15 BIAS',
                            'title' => 'Opening Bias & Key Levels',
                            'accent' => 'border-emerald-500/40 bg-emerald-950/25',
                            'badge' => 'bg-emerald-500/20 text-emerald-300 border-emerald-500/40',
                            'points' => [
                                "Directional Bias: BULLISH (Score {$scoreFormatted})",
                                "Key Support (YD Sup): {$supLabel}",
                                "Upside Target (YD Res): {$resLabel}",
                            ],
                        ],
                        [
                            'step' => '02',
                            'tag'  => '09:15–09:30',
                            'title' => 'First 2–3 Candles Trigger',
                            'accent' => 'border-cyan-500/40 bg-slate-950/75',
                            'badge' => 'bg-cyan-500/20 text-cyan-300 border-cyan-500/40',
                            'points' => [
                                'Watch initial 5m candles holding above VWAP',
                                "Defending YD Support ({$supLabel}) confirms buyers",
                                'Avoid chasing if price gaps straight into resistance',
                            ],
                        ],
                        [
                            'step' => '03',
                            'tag'  => 'V2 GATE',
                            'title' => 'Entry Confirmation Checklist',
                            'accent' => 'border-indigo-500/40 bg-slate-950/75',
                            'badge' => 'bg-indigo-500/20 text-indigo-300 border-indigo-500/40',
                            'points' => [
                                'V2 Live 30-Depth Bullish score ≥ 75',
                                'Nifty 50 Stocks breadth ≥ 70% Green',
                                "Enter CE / Bullish setup targeting {$resLabel}",
                            ],
                        ],
                    ],
                    'BEARISH' => [
                        [
                            'step' => '01',
                            'tag'  => '09:15 BIAS',
                            'title' => 'Opening Bias & Key Levels',
                            'accent' => 'border-rose-500/40 bg-rose-950/25',
                            'badge' => 'bg-rose-500/20 text-rose-300 border-rose-500/40',
                            'points' => [
                                "Directional Bias: BEARISH (Score {$scoreFormatted})",
                                "Key Resistance (YD Res): {$resLabel}",
                                "Downside Target (YD Sup): {$supLabel}",
                            ],
                        ],
                        [
                            'step' => '02',
                            'tag'  => '09:15–09:30',
                            'title' => 'First 2–3 Candles Trigger',
                            'accent' => 'border-cyan-500/40 bg-slate-950/75',
                            'badge' => 'bg-cyan-500/20 text-cyan-300 border-cyan-500/40',
                            'points' => [
                                'Watch initial 5m candles rejecting VWAP',
                                "Rejection near YD Resistance ({$resLabel}) confirms supply",
                                'Do not short blindly into immediate support',
                            ],
                        ],
                        [
                            'step' => '03',
                            'tag'  => 'V2 GATE',
                            'title' => 'Entry Confirmation Checklist',
                            'accent' => 'border-indigo-500/40 bg-slate-950/75',
                            'badge' => 'bg-indigo-500/20 text-indigo-300 border-indigo-500/40',
                            'points' => [
                                'V2 Live 30-Depth Bearish score ≥ 75',
                                'Nifty 50 Stocks breadth ≥ 70% Red',
                                "Enter PE / Bearish breakdown toward {$supLabel}",
                            ],
                        ],
                    ],
                    default => [
                        [
                            'step' => '01',
                            'tag'  => '09:15 BIAS',
                            'title' => 'Opening Bias & Key Levels',
                            'accent' => 'border-amber-500/40 bg-amber-950/20',
                            'badge' => 'bg-amber-500/20 text-amber-300 border-amber-500/40',
                            'points' => [
                                "Directional Bias: NEUTRAL / TWO-WAY ({$scoreFormatted})",
                                "Range Floor (YD Sup): {$supLabel}",
                                "Range Ceiling (YD Res): {$resLabel}",
                            ],
                        ],
                        [
                            'step' => '02',
                            'tag'  => '09:15–09:35',
                            'title' => 'Opening Range Formation',
                            'accent' => 'border-cyan-500/40 bg-slate-950/75',
                            'badge' => 'bg-cyan-500/20 text-cyan-300 border-cyan-500/40',
                            'points' => [
                                'No strong overnight directional edge',
                                "Let 09:15–09:35 range form between {$supLabel} & {$resLabel}",
                                'Avoid early whipsaws in first 15 minutes',
                            ],
                        ],
                        [
                            'step' => '03',
                            'tag'  => 'V2 GATE',
                            'title' => 'Breakout Confirmation',
                            'accent' => 'border-indigo-500/40 bg-slate-950/75',
                            'badge' => 'bg-indigo-500/20 text-indigo-300 border-indigo-500/40',
                            'points' => [
                                'Wait for clean Opening Range breakout',
                                'Require V1 Structural + V2 30-Depth alignment',
                                'Follow confirmed breakout direction only',
                            ],
                        ],
                    ],
                };

                $playbookSteps[] = [
                    'step' => '04',
                    'tag'  => $isHighVol ? 'HIGH EVENT VOL' : 'RISK / SL',
                    'title' => 'Volatility & Risk Protocol',
                    'accent' => $isHighVol ? 'border-rose-500/50 bg-rose-950/30' : 'border-slate-700 bg-slate-950/75',
                    'badge' => $isHighVol ? 'bg-rose-500/25 text-rose-300 border-rose-500/50' : 'bg-sky-500/20 text-sky-300 border-sky-500/40',
                    'points' => $isHighVol ? [
                        'HIGH EVENT VOLATILITY: Expect wide opening swings',
                        'Prefer Breakout Confirmation or V2-SCALP mode',
                        'Use strict Stop Loss & reduced position sizing',
                    ] : [
                        'Normal volatility regime active',
                        'Wait for 09:35 structural breadth confirmation',
                        'Scale in only with V2 30-Depth alignment',
                    ],
                ];
            @endphp

            <div class="rounded-xl bg-slate-950/80 border border-slate-800/90 p-4 space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-2">
                        <span class="text-xs font-black text-cyan-300 uppercase tracking-wider">⚡ First Few Candles Execution Playbook</span>
                        <span class="px-2 py-0.5 rounded bg-slate-900 border border-slate-700 text-[10px] font-mono text-slate-300">09:15–09:45 IST</span>
                    </div>
                    <span class="text-[11px] font-mono text-slate-400">Follow Steps 01 → 04 in sequence</span>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3">
                    @foreach($playbookSteps as $ps)
                        <div class="rounded-xl border {{ $ps['accent'] }} p-3.5 flex flex-col justify-between space-y-2.5">
                            <div class="flex items-center justify-between gap-2">
                                <span class="px-2 py-0.5 rounded-md border text-[10px] font-black font-mono uppercase tracking-wider {{ $ps['badge'] }}">
                                    STEP {{ $ps['step'] }}
                                </span>
                                <span class="text-[10px] font-mono font-bold uppercase tracking-wider text-slate-400">
                                    {{ $ps['tag'] }}
                                </span>
                            </div>
                            <h3 class="text-sm font-extrabold text-white tracking-tight">{{ $ps['title'] }}</h3>
                            <ul class="space-y-1.5 text-xs text-slate-200 leading-snug">
                                @foreach($ps['points'] as $pt)
                                    <li class="flex items-start gap-2">
                                        <span class="text-cyan-400 font-bold mt-0.5">›</span>
                                        <span>{{ $pt }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        <!-- Priority Factor Breakdown -->
        <section class="rounded-2xl bg-slate-900/90 border border-slate-800 p-5 space-y-3">
            <div class="flex items-center justify-between">
                <h2 class="text-sm font-black uppercase tracking-wider text-white">📊 Weighted Factor Priorities (What Drives Today's Bias)</h2>
                <span class="text-[11px] font-mono text-slate-400">Ranked by Impact Weight (Total ±100)</span>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                @foreach($factors as $f)
                    @php
                        $sc = (float) ($f['score'] ?? 0);
                        $max = max(1, (float) ($f['weight_max'] ?? 25));
                        $barW = min(100, (abs($sc) / $max) * 100);
                        $barClr = $sc > 0 ? 'bg-emerald-500' : ($sc < 0 ? 'bg-rose-500' : 'bg-slate-600');
                        $txtClr = $sc > 0 ? 'text-emerald-400' : ($sc < 0 ? 'text-rose-400' : 'text-slate-400');
                    @endphp
                    <div class="rounded-xl bg-slate-950/80 border border-slate-800 p-3.5 space-y-2">
                        <div class="flex items-center justify-between gap-2">
                            <div class="flex items-center gap-2">
                                <span class="px-1.5 py-0.5 rounded bg-indigo-950 text-indigo-300 border border-indigo-700/60 text-[10px] font-mono font-bold">
                                    P{{ $f['priority'] }} ({{ $max }}%)
                                </span>
                                <span class="text-xs font-bold text-white">{{ $f['label'] }}</span>
                            </div>
                            <span class="font-mono font-black text-sm {{ $txtClr }}">
                                {{ $sc > 0 ? '+' : '' }}{{ $sc }} / ±{{ $max }}
                            </span>
                        </div>
                        <div class="h-1.5 w-full rounded-full bg-slate-800 overflow-hidden">
                            <div class="h-full {{ $barClr }} transition-all" style="width: {{ $barW }}%;"></div>
                        </div>
                        <div class="text-[11px] font-mono text-slate-300">{{ $f['summary'] }}</div>
                    </div>
                @endforeach
            </div>
        </section>

        <!-- Yesterday EOD OI Carryover & 09:20 Confirmation Rule -->
        @php
            $eodCeChg = $lh['eod_call_oi_chg'] ?? null;
            $eodPeChg = $lh['eod_put_oi_chg'] ?? null;
            $eodDiff  = $lh['eod_oi_diff'] ?? null;
            $eodStr   = $lh['eod_oi_strength'] ?? null;
            $prevExp  = (bool) ($lh['prev_was_expiry'] ?? false);
            $eodExpiry = $lh['eod_expiry'] ?? null;
            $eodTime  = $lh['eod_oi_time'] ?? '15:25';

            $oiSignalLabel = 'NEUTRAL';
            $oiSignalBadge = 'bg-slate-800 text-slate-300 border-slate-600';
            if ($eodStr !== null) {
                if ($eodStr <= -60) {
                    $oiSignalLabel = 'STRONG BEAR (Call Sellers)';
                    $oiSignalBadge = 'bg-rose-500/20 text-rose-300 border-rose-500/50';
                } elseif ($eodStr <= -20) {
                    $oiSignalLabel = 'MOD BEAR';
                    $oiSignalBadge = 'bg-rose-950/80 text-rose-300 border-rose-700/60';
                } elseif ($eodStr >= 60) {
                    $oiSignalLabel = 'STRONG BULL (Put Sellers)';
                    $oiSignalBadge = 'bg-emerald-500/20 text-emerald-300 border-emerald-500/50';
                } elseif ($eodStr >= 20) {
                    $oiSignalLabel = 'MOD BULL';
                    $oiSignalBadge = 'bg-emerald-950/80 text-emerald-300 border-emerald-700/60';
                }
            }
        @endphp
        <section class="rounded-2xl bg-slate-900/90 border border-slate-800 p-5 space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2.5 flex-wrap">
                    <h2 class="text-sm font-black uppercase tracking-wider text-cyan-300">📌 Yesterday EOD OI Carryover &amp; 09:20 Rule</h2>
                    <span class="px-2 py-0.5 rounded border text-[10px] font-mono font-bold {{ $oiSignalBadge }}">
                        {{ $oiSignalLabel }}
                    </span>
                    @if($prevExp)
                        <span class="px-2 py-0.5 rounded bg-amber-500/20 border border-amber-500/50 text-[10px] font-mono font-bold text-amber-300">
                            ⚠️ Prev Session Was Expiry — Skip Overnight OI Carryover
                        </span>
                    @elseif($eodExpiry)
                        <span class="px-2 py-0.5 rounded bg-slate-950 border border-slate-700 text-[10px] font-mono text-slate-300">
                            Expiry: {{ $eodExpiry }} • As of {{ $eodTime }} IST
                        </span>
                    @endif
                </div>
                <span class="text-[11px] font-mono text-slate-400">15-Strike ATM Basket • Regenerate if blank</span>
            </div>

            <div class="grid grid-cols-2 md:grid-cols-4 gap-3 text-xs font-mono">
                <div class="rounded-xl bg-slate-950/80 border border-slate-800 p-3">
                    <div class="text-[10px] text-slate-400 uppercase">Call OI Change (CE)</div>
                    <div class="text-base font-black mt-0.5 {{ ($eodCeChg ?? 0) >= 0 ? 'text-rose-400' : 'text-emerald-400' }}">
                        {{ $eodCeChg !== null ? (($eodCeChg >= 0 ? '+' : '') . number_format($eodCeChg)) : '--' }}
                    </div>
                    <div class="text-[10px] text-slate-500 mt-0.5">{{ ($eodCeChg ?? 0) > 0 ? 'Call Writers Added' : (($eodCeChg ?? 0) < 0 ? 'Call Unwinding' : '') }}</div>
                </div>

                <div class="rounded-xl bg-slate-950/80 border border-slate-800 p-3">
                    <div class="text-[10px] text-slate-400 uppercase">Put OI Change (PE)</div>
                    <div class="text-base font-black mt-0.5 {{ ($eodPeChg ?? 0) >= 0 ? 'text-emerald-400' : 'text-rose-400' }}">
                        {{ $eodPeChg !== null ? (($eodPeChg >= 0 ? '+' : '') . number_format($eodPeChg)) : '--' }}
                    </div>
                    <div class="text-[10px] text-slate-500 mt-0.5">{{ ($eodPeChg ?? 0) > 0 ? 'Put Writers Added' : (($eodPeChg ?? 0) < 0 ? 'Put Unwinding' : '') }}</div>
                </div>

                <div class="rounded-xl bg-slate-950/80 border border-slate-800 p-3">
                    <div class="text-[10px] text-slate-400 uppercase">Diff in OI (Put − Call)</div>
                    <div class="text-base font-black mt-0.5 {{ ($eodDiff ?? 0) >= 0 ? 'text-emerald-400' : 'text-rose-400' }}">
                        {{ $eodDiff !== null ? (($eodDiff >= 0 ? '+' : '') . number_format($eodDiff)) : '--' }}
                    </div>
                    <div class="text-[10px] text-slate-500 mt-0.5">{{ ($eodDiff ?? 0) < 0 ? 'Net Bearish Pressure' : (($eodDiff ?? 0) > 0 ? 'Net Bullish Pressure' : '') }}</div>
                </div>

                <div class="rounded-xl bg-slate-950/80 border border-slate-800 p-3">
                    <div class="text-[10px] text-slate-400 uppercase">Yesterday OI Strength</div>
                    <div class="text-base font-black mt-0.5 {{ ($eodStr ?? 0) >= 0 ? 'text-emerald-400' : 'text-rose-400' }}">
                        {{ $eodStr !== null ? (($eodStr >= 0 ? '+' : '') . $eodStr . '%') : '--' }}
                    </div>
                    <div class="text-[10px] text-slate-500 mt-0.5">Range: -100% to +100%</div>
                </div>
            </div>

            <div class="rounded-xl bg-slate-950/75 border border-slate-800/90 p-3.5 text-xs text-slate-200 space-y-1.5">
                @if($eodStr === null)
                    <div class="text-slate-400 font-mono">Click <strong>Regenerate Now</strong> to populate yesterday's EOD OI Change &amp; Strength.</div>
                @elseif($prevExp)
                    <div class="text-amber-300 font-semibold">Yesterday was an expiry session — expired contracts settled at close and do not carry over. Rely on today's fresh 09:15–09:35 Opening Range &amp; V2 30-Depth.</div>
                @elseif($eodStr <= -60)
                    <div class="font-bold text-rose-300">Overnight Call Sellers Dominant ({{ $eodStr }}%) — Skip Candle 1 (09:15) &amp; Check Trending OI at 09:20:</div>
                    <ul class="space-y-1 text-slate-300 pl-3">
                        <li>› <strong class="text-rose-300">If 09:20 Strength &lt; 0</strong> (Call OI rising faster — sellers defending): Short on Candle 2 (09:20) / Candle 3 (09:25).</li>
                        <li>› <strong class="text-emerald-300">If 09:20 Strength &gt; 0</strong> (Put writing / Call short covering): Do NOT short — Flip Long or stand aside for short-covering squeeze.</li>
                    </ul>
                @elseif($eodStr >= 60)
                    <div class="font-bold text-emerald-300">Overnight Put Sellers Dominant (+{{ $eodStr }}%) — Skip Candle 1 (09:15) &amp; Check Trending OI at 09:20:</div>
                    <ul class="space-y-1 text-slate-300 pl-3">
                        <li>› <strong class="text-emerald-300">If 09:20 Strength &gt; 0</strong> (Put OI rising faster — sellers defending): Long on Candle 2 (09:20) / Candle 3 (09:25).</li>
                        <li>› <strong class="text-rose-300">If 09:20 Strength &lt; 0</strong> (Call writing / Put short covering): Do NOT go long — Flip Short or stand aside.</li>
                    </ul>
                @else
                    <div class="text-slate-300">Moderate/Neutral overnight OI strength ({{ $eodStr >= 0 ? '+' : '' }}{{ $eodStr }}%). No extreme carryover edge — wait for 09:15–09:35 Opening Range &amp; V2 30-Depth confirmation.</div>
                @endif
            </div>
        </section>

        <!-- 3-Column Deep Dive: Last 1H | FII/DII | News & Events -->
        <section class="grid grid-cols-1 lg:grid-cols-3 gap-4">
            <!-- Card 1: Prev Day Last 1 Hour (14:30 - 15:30) -->
            <div class="rounded-2xl bg-slate-900/90 border border-slate-800 p-4 space-y-3">
                <h3 class="text-xs font-black uppercase tracking-wider text-cyan-300">⏱️ Prev Day Last 1H (14:30–15:30)</h3>
                <div class="space-y-2 text-xs font-mono">
                    <div class="flex justify-between py-1 border-b border-slate-800/70">
                        <span class="text-slate-400">14:30 → 15:30 Move</span>
                        <span class="font-bold {{ ($lh['last_hour_move_pts'] ?? 0) >= 0 ? 'text-emerald-400' : 'text-rose-400' }}">
                            {{ isset($lh['last_hour_move_pts']) ? (($lh['last_hour_move_pts'] >= 0 ? '+' : '') . $lh['last_hour_move_pts'] . ' pts') : '--' }}
                        </span>
                    </div>
                    <div class="flex justify-between py-1 border-b border-slate-800/70">
                        <span class="text-slate-400">Closing Stock Breadth</span>
                        <span class="font-bold text-white">
                            <span class="text-emerald-400">{{ $lh['stock_bull_wt'] ?? '--' }}%</span> /
                            <span class="text-rose-400">{{ $lh['stock_bear_wt'] ?? '--' }}%</span>
                        </span>
                    </div>
                    <div class="flex justify-between py-1 border-b border-slate-800/70">
                        <span class="text-slate-400">Closing OI Skew</span>
                        <span class="font-bold {{ ($lh['oi_diff_pct'] ?? 0) >= 0 ? 'text-emerald-400' : 'text-rose-400' }}">
                            {{ isset($lh['oi_diff_pct']) ? (($lh['oi_diff_pct'] >= 0 ? '+' : '') . $lh['oi_diff_pct'] . '%') : '--' }}
                        </span>
                    </div>
                    <div class="flex justify-between py-1 border-b border-slate-800/70">
                        <span class="text-slate-400">30-Depth Last 1H Delta</span>
                        <span class="font-bold {{ ($lh['of_net_delta'] ?? 0) >= 0 ? 'text-emerald-400' : 'text-rose-400' }}">
                            {{ number_format($lh['of_net_delta'] ?? 0) }} ({{ $lh['of_ratio'] ?? 1 }}x)
                        </span>
                    </div>
                    <div class="flex justify-between py-1">
                        <span class="text-slate-400">YD Support / Resistance</span>
                        <span class="font-bold text-amber-300">
                            {{ $lh['yd_sup'] ? number_format($lh['yd_sup'], 0) : '--' }} / {{ $lh['yd_res'] ? number_format($lh['yd_res'], 0) : '--' }}
                        </span>
                    </div>
                </div>
            </div>

            <!-- Card 2: FII / DII Institutional Flow -->
            <div class="rounded-2xl bg-slate-900/90 border border-slate-800 p-4 space-y-3">
                <div class="flex items-center justify-between">
                    <h3 class="text-xs font-black uppercase tracking-wider text-indigo-300">🏦 FII &amp; DII Flow</h3>
                    <a href="{{ route('fii-dii.index') }}" class="text-[10px] text-cyan-400 hover:underline font-mono">Full FII/DII →</a>
                </div>
                @if(!empty($fd['available']))
                    <div class="space-y-2 text-xs font-mono">
                        <div class="flex justify-between py-1 border-b border-slate-800/70">
                            <span class="text-slate-400">Latest Data Date</span>
                            <span class="text-white font-bold">{{ $fd['date'] ?? '--' }}</span>
                        </div>
                        <div class="flex justify-between py-1 border-b border-slate-800/70">
                            <span class="text-slate-400">FII Cash Net</span>
                            <span class="font-bold {{ ($fd['fii_cash_net'] ?? 0) >= 0 ? 'text-emerald-400' : 'text-rose-400' }}">
                                {{ isset($fd['fii_cash_net']) ? number_format($fd['fii_cash_net'], 2) : '--' }}
                            </span>
                        </div>
                        <div class="flex justify-between py-1 border-b border-slate-800/70">
                            <span class="text-slate-400">DII Cash Net</span>
                            <span class="font-bold {{ ($fd['dii_cash_net'] ?? 0) >= 0 ? 'text-emerald-400' : 'text-rose-400' }}">
                                {{ isset($fd['dii_cash_net']) ? number_format($fd['dii_cash_net'], 2) : '--' }}
                            </span>
                        </div>
                        <div class="flex justify-between py-1 border-b border-slate-800/70">
                            <span class="text-slate-400">FII Index Futures Net</span>
                            <span class="font-bold {{ ($fd['fii_idx_fut_net'] ?? 0) >= 0 ? 'text-emerald-400' : 'text-rose-400' }}">
                                {{ isset($fd['fii_idx_fut_net']) ? number_format($fd['fii_idx_fut_net'], 2) : '--' }}
                            </span>
                        </div>
                        <div class="flex justify-between py-1">
                            <span class="text-slate-400">FII Idx Fut Long %</span>
                            <span class="font-bold text-cyan-300">{{ isset($fd['fii_idx_fut_long_pct']) ? $fd['fii_idx_fut_long_pct'] . '%' : '--' }}</span>
                        </div>
                    </div>
                @else
                    <div class="text-xs text-slate-400 font-mono py-4 text-center">
                        FII/DII feed unavailable or token expired. Check <a href="{{ route('fii-dii.index') }}" class="text-cyan-400 underline">FII/DII Desk</a>.
                    </div>
                @endif
            </div>

            <!-- Card 3: News & Economic Events Impacting Today -->
            <div class="rounded-2xl bg-slate-900/90 border border-slate-800 p-4 space-y-3">
                <div class="flex items-center justify-between">
                    <h3 class="text-xs font-black uppercase tracking-wider text-amber-300">🌐 News &amp; Events Impact</h3>
                    <a href="{{ route('market-pulse.index') }}" class="text-[10px] text-cyan-400 hover:underline font-mono">Market Pulse →</a>
                </div>
                <div class="space-y-2 max-h-56 overflow-y-auto pr-1 text-xs">
                    @forelse(($nd['events'] ?? []) as $ev)
                        <div class="p-2 rounded-lg bg-slate-950 border border-slate-800 flex items-center justify-between gap-2">
                            <div class="truncate">
                                <span class="px-1 py-0.2 rounded text-[9px] font-bold mr-1 {{ ($ev['importance'] ?? 0) === 1 ? 'bg-rose-950 text-rose-300 border border-rose-700' : 'bg-amber-950 text-amber-300 border border-amber-700' }}">
                                    {{ $ev['importance_label'] ?? 'EVENT' }}
                                </span>
                                <span class="text-slate-200 font-semibold">{{ $ev['title'] }}</span>
                            </div>
                            <span class="text-[10px] font-mono text-slate-400 shrink-0">{{ $ev['time_ist'] ?? '' }}</span>
                        </div>
                    @empty
                        <div class="text-[11px] text-slate-400 font-mono">No major economic events scheduled for {{ $selectedDate }}.</div>
                    @endforelse

                    @foreach(($nd['top_news'] ?? []) as $nw)
                        <div class="p-2 rounded-lg bg-slate-950/60 border border-slate-800/70 text-[11px] text-slate-300">
                            <span class="font-bold text-cyan-400 mr-1">[{{ strtoupper($nw['region'] ?? 'NEWS') }}]</span>
                            {{ $nw['title'] }}
                        </div>
                    @endforeach
                </div>
            </div>
        </section>
    </main>

    <script>
        async function regenerateOutlook() {
            const btn = document.getElementById('btn-regen-outlook');
            if (btn) { btn.disabled = true; btn.textContent = 'Generating...'; }
            try {
                const res = await fetch('{{ route('pre-market-outlook.generate') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || ''
                    },
                    body: JSON.stringify({ date: '{{ $selectedDate }}' })
                });
                if (res.ok) window.location.reload();
            } finally {
                if (btn) { btn.disabled = false; btn.textContent = '🔄 Regenerate Now'; }
            }
        }
    </script>
</body>
</html>
