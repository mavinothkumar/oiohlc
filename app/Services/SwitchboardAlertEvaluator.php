<?php

namespace App\Services;

use App\Models\UnifiedAlertLog;
use Illuminate\Support\Carbon;

class SwitchboardAlertEvaluator
{
    public const SOURCE = 'SWITCHBOARD';

    public function __construct(private MarketSwitchboardEngine $engine)
    {
    }

    /**
     * Evaluate the 4 high-conviction Switchboard alert rules for a trade date
     * and persist any triggered transitions idempotently into unified_alert_logs.
     */
    public function scanAndRecord(string $tradeDate, string $symbol = 'NIFTY', bool $persist = true): array
    {
        $date = Carbon::parse($tradeDate, 'Asia/Kolkata')->toDateString();
        $symbol = strtoupper($symbol ?: 'NIFTY');

        $res = $this->engine->evaluate($date, $symbol, null, $persist, MarketSwitchboardEngine::ZONE_TOLERANCE_PTS, true);
        $timeline = $res['timeline'] ?? [];
        $active = $res['active'] ?? [];
        $exited = $res['exited'] ?? [];

        $candidates = [];

        // 1) REGIME_FLIP_BULL / REGIME_FLIP_BEAR (with hysteresis: enter >=50/-50, reset <=25/-25, after 09:40)
        $regimeState = null; // null | 'BULL' | 'BEAR'
        foreach ($timeline as $bar) {
            $hm = (string) ($bar['time'] ?? '');
            if ($hm < '09:40' || $hm > '15:30') {
                continue;
            }
            $score = (int) ($bar['net_score'] ?? 0);
            $align = (string) ($bar['alignment'] ?? '');

            if ($regimeState === 'BULL' && $score <= 25) {
                $regimeState = null;
            } elseif ($regimeState === 'BEAR' && $score >= -25) {
                $regimeState = null;
            }

            if ($regimeState !== 'BULL' && $align === 'BULL_ALIGNED' && $score >= 50) {
                $regimeState = 'BULL';
                $candidates[] = [
                    'alert_key'  => "SWB:REGIME_FLIP:{$symbol}:{$date}:BULL:{$hm}",
                    'source'     => self::SOURCE,
                    'alert_type' => 'REGIME_FLIP_BULL',
                    'symbol'     => $symbol,
                    'trade_date' => $date,
                    'timeframe'  => '5m',
                    'direction'  => 'BULLISH',
                    'badge'      => 'REGIME FLIP',
                    'title'      => "Switchboard Flipped BULL ALIGNED (+{$score})",
                    'detail'     => (string) ($bar['narrative'] ?? ''),
                    'reasons'    => [
                        "Bull {$bar['bull_active']} ({$bar['bull_score']}) vs Bear {$bar['bear_active']} ({$bar['bear_score']})",
                        'Hysteresis passed (≥+50)',
                    ],
                    'price'      => $bar['spot'],
                    'bar_time'   => $hm,
                    'payload'    => $bar,
                ];
            } elseif ($regimeState !== 'BEAR' && $align === 'BEAR_ALIGNED' && $score <= -50) {
                $regimeState = 'BEAR';
                $candidates[] = [
                    'alert_key'  => "SWB:REGIME_FLIP:{$symbol}:{$date}:BEAR:{$hm}",
                    'source'     => self::SOURCE,
                    'alert_type' => 'REGIME_FLIP_BEAR',
                    'symbol'     => $symbol,
                    'trade_date' => $date,
                    'timeframe'  => '5m',
                    'direction'  => 'BEARISH',
                    'badge'      => 'REGIME FLIP',
                    'title'      => "Switchboard Flipped BEAR ALIGNED ({$score})",
                    'detail'     => (string) ($bar['narrative'] ?? ''),
                    'reasons'    => [
                        "Bear {$bar['bear_active']} ({$bar['bear_score']}) vs Bull {$bar['bull_active']} ({$bar['bull_score']})",
                        'Hysteresis passed (≤-50)',
                    ],
                    'price'      => $bar['spot'],
                    'bar_time'   => $hm,
                    'payload'    => $bar,
                ];
            }
        }

        // 2) POWER_CONFLUENCE_BULL / POWER_CONFLUENCE_BEAR (STOCK_WEIGHT_80 or OPT_FLOW_70 + VWAP + OI_SKEW aligned)
        $byCat = [];
        foreach ($active as $s) {
            $cat = (string) ($s['category'] ?? '');
            if (!isset($byCat[$cat]) || (int) ($s['strength_score'] ?? 0) > (int) ($byCat[$cat]['strength_score'] ?? 0)) {
                $byCat[$cat] = $s;
            }
        }
        $vwap = $byCat['VWAP'] ?? null;
        $oi = $byCat['OI_SKEW'] ?? null;
        $stk = $byCat['STOCK_WEIGHT_80'] ?? null;
        $opt = $byCat['OPT_FLOW_70'] ?? null;

        foreach (['BULL', 'BEAR'] as $dir) {
            $hasVwap = $vwap && $vwap['direction'] === $dir;
            $hasOi = $oi && $oi['direction'] === $dir;
            $hasStk = $stk && $stk['direction'] === $dir;
            $hasOpt = $opt && $opt['direction'] === $dir;
            if (!$hasVwap || !$hasOi || (!$hasStk && !$hasOpt)) {
                continue;
            }
            $powerNames = [];
            if ($hasStk) $powerNames[] = $stk['label'];
            if ($hasOpt) $powerNames[] = $opt['label'];
            $powerNames[] = $vwap['label'];
            $powerNames[] = $oi['label'];
            $latestHm = max(array_filter([
                $hasStk ? $stk['activated_at'] : null,
                $hasOpt ? $opt['activated_at'] : null,
                $vwap['activated_at'] ?? null,
                $oi['activated_at'] ?? null,
            ]));
            $candidates[] = [
                'alert_key'  => "SWB:POWER_CONFLUENCE:{$symbol}:{$date}:{$dir}:{$latestHm}",
                'source'     => self::SOURCE,
                'alert_type' => "POWER_CONFLUENCE_{$dir}",
                'symbol'     => $symbol,
                'trade_date' => $date,
                'timeframe'  => '5m',
                'direction'  => $dir === 'BULL' ? 'BULLISH' : 'BEARISH',
                'badge'      => 'POWER CONFLUENCE',
                'title'      => ($dir === 'BULL' ? 'Bull' : 'Bear') . ' Power Confluence Active',
                'detail'     => implode(' · ', $powerNames),
                'reasons'    => $powerNames,
                'price'      => $res['latest_spot'],
                'bar_time'   => $latestHm,
                'payload'    => [
                    'net_score' => $res['net_score'],
                    'alignment' => $res['alignment'],
                    'switches'  => $powerNames,
                ],
            ];
        }

        // 3) STACKED_TANK_BULL / STACKED_TANK_BEAR (ABSORPTION / EXHAUSTION ×3+, Hold > 60%, fresh < 40p reward)
        foreach ($active as $s) {
            if (!in_array($s['category'], ['ABSORPTION', 'EXHAUSTION'], true)) {
                continue;
            }
            $stack = (int) ($s['stack_count'] ?? 1);
            $retr = (float) ($s['retrace_pct'] ?? 0);
            $peakFav = (float) ($s['meta_json']['peak_favor_pts'] ?? 0);
            if ($stack < 3 || $retr >= 40.0 || $peakFav >= 40.0) {
                continue;
            }
            $dir = (string) $s['direction'];
            $hm = (string) ($s['last_reinforced_at'] ?: $s['activated_at']);
            $candidates[] = [
                'alert_key'  => "SWB:STACKED_TANK:{$symbol}:{$date}:{$s['switch_key']}:{$stack}",
                'source'     => self::SOURCE,
                'alert_type' => "STACKED_TANK_{$dir}",
                'symbol'     => $symbol,
                'trade_date' => $date,
                'timeframe'  => '5m',
                'direction'  => $dir === 'BULL' ? 'BULLISH' : 'BEARISH',
                'badge'      => "STACKED ×{$stack}",
                'title'      => "Fresh {$s['category']} {$dir} Tank ×{$stack} @ {$s['zone_low']}–{$s['zone_high']}",
                'detail'     => "{$s['label']} · Hold " . max(0, round(100 - $retr)) . "% · Strength {$s['strength_score']}",
                'reasons'    => ["Zone {$s['zone_low']}–{$s['zone_high']}", "Stack ×{$stack}", "Source: {$s['source_hint']}"],
                'price'      => $s['anchor_price'],
                'bar_time'   => $hm,
                'payload'    => $s,
            ];
        }

        // 4) MAJOR_ZONE_BROKEN_BULL / MAJOR_ZONE_BROKEN_BEAR (stacked ×2+ zone broken)
        foreach ($exited as $s) {
            $reason = (string) ($s['exit_reason'] ?? '');
            if (!in_array($reason, ['ANCHOR_LOW_BROKEN', 'ANCHOR_HIGH_BROKEN'], true)) {
                continue;
            }
            if ((int) ($s['stack_count'] ?? 1) < 2) {
                continue;
            }
            $dir = (string) $s['direction'];
            $hm = (string) ($s['deactivated_at'] ?? '');
            if (!$hm) {
                continue;
            }
            $isBrokenBullZone = $dir === 'BULL';
            $biasWord = $isBrokenBullZone ? 'BEARISH' : 'BULLISH';
            $zoneKind = $isBrokenBullZone ? 'Support' : 'Resist';
            $candidates[] = [
                'alert_key'  => "SWB:ZONE_BROKEN:{$symbol}:{$date}:{$s['switch_key']}:{$hm}",
                'source'     => self::SOURCE,
                'alert_type' => "MAJOR_ZONE_BROKEN_{$dir}",
                'symbol'     => $symbol,
                'trade_date' => $date,
                'timeframe'  => '5m',
                'direction'  => $biasWord, // Breaking a Bull support zone is Bearish & vice versa
                'badge'      => 'ZONE BROKEN',
                'title'      => "{$zoneKind} Broken: {$s['category']} {$dir} ×{$s['stack_count']} @ {$s['zone_low']} ({$biasWord})",
                'detail'     => "{$s['label']} ({$s['activated_at']} → {$hm}) exited via {$reason}.",
                'reasons'    => [$reason, "Stack ×{$s['stack_count']}", "Source: {$s['source_hint']}"],
                'price'      => $s['anchor_price'],
                'bar_time'   => $hm,
                'payload'    => $s,
            ];
        }

        // 5) SWITCH_DOMINANCE_8PLUS_BULL / BEAR (8+ active switches aligned same direction)
        $bullCats = [];
        $bearCats = [];
        $bullRaw = 0;
        $bearRaw = 0;
        foreach ($active as $s) {
            $d = strtoupper((string) ($s['direction'] ?? ''));
            $cat = (string) ($s['category'] ?? '');
            if ($d === 'BULL') {
                $bullRaw++;
                $bullCats[$cat] = $s['label'] ?? $cat;
            } elseif ($d === 'BEAR') {
                $bearRaw++;
                $bearCats[$cat] = $s['label'] ?? $cat;
            }
        }
        $latestHm = (string) ($res['latest_bar_time'] ?? '');
        if ($latestHm >= '09:40' && $latestHm <= '15:25') {
            $domDir = null;
            $domCount = 0;
            $oppCount = 0;
            $domCats = [];
            if ($bullRaw >= 8 && $bullRaw >= ($bearRaw * 2)) {
                $domDir = 'BULL';
                $domCount = $bullRaw;
                $oppCount = $bearRaw;
                $domCats = $bullCats;
            } elseif ($bearRaw >= 8 && $bearRaw >= ($bullRaw * 2)) {
                $domDir = 'BEAR';
                $domCount = $bearRaw;
                $oppCount = $bullRaw;
                $domCats = $bearCats;
            }
            if ($domDir !== null && preg_match('/^(\d{2}):(\d{2})$/', $latestHm, $tm)) {
                $totActive = $bullRaw + $bearRaw;
                $bucket30 = intdiv(((int) $tm[1]) * 60 + (int) $tm[2], 30);
                $catSummary = array_slice(array_keys($domCats), 0, 8);
                $biasWord = $domDir === 'BULL' ? 'BULLISH' : 'BEARISH';
                $candidates[] = [
                    'alert_key'  => "SWB:DOM8:{$symbol}:{$date}:{$domDir}:B{$bucket30}",
                    'source'     => self::SOURCE,
                    'alert_type' => "SWITCH_DOMINANCE_8PLUS_{$domDir}",
                    'symbol'     => $symbol,
                    'trade_date' => $date,
                    'timeframe'  => '5m',
                    'direction'  => $biasWord,
                    'badge'      => "{$domCount}/{$totActive} {$domDir}",
                    'title'      => "Switchboard Dominance: {$domCount}/{$totActive} {$domDir} Active @ {$latestHm}",
                    'detail'     => "{$domCount} {$domDir} vs {$oppCount} opposing active switches (" . count($domCats) . " categories: " . implode(', ', $catSummary) . ").",
                    'reasons'    => array_merge(["{$domCount}/{$totActive} active {$domDir}"], $catSummary),
                    'price'      => $res['latest_spot'],
                    'bar_time'   => $latestHm,
                    'payload'    => [
                        'bull_active' => $bullRaw,
                        'bear_active' => $bearRaw,
                        'total_active' => $totActive,
                        'net_score' => $res['net_score'] ?? null,
                        'alignment' => $res['alignment'] ?? null,
                        'categories' => array_keys($domCats),
                    ],
                ];
            }
        }

        // Persist each candidate idempotently into unified_alert_logs
        $recorded = 0;
        $createdAlerts = [];
        foreach ($candidates as $cand) {
            $log = UnifiedAlertLog::record($cand);
            if ($log->wasRecentlyCreated) {
                $recorded++;
                $createdAlerts[] = $log;
            }
        }

        return [
            'trade_date'  => $date,
            'symbol'      => $symbol,
            'evaluated'   => count($candidates),
            'created'     => $recorded,
            'alerts'      => $candidates,
            'created_ids' => array_map(fn ($a) => $a->id, $createdAlerts),
        ];
    }
}
