<?php

namespace App\Services;

use App\Models\UnifiedAlertLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Enterprise Dual-Index Confluence Engine (NIFTY vs BANKNIFTY).
 *
 * Strictly isolates NIFTY (left) and BANKNIFTY (right) telemetry, computes a
 * weighted combined confluence score, detects Lead-Lag and Divergence states,
 * surfaces explicit "Still Waiting For..." pre-trade triggers, and records
 * saturation/lock events idempotently into unified_alert_logs.
 */
class DualIndexConfluenceService
{
    public const SOURCE = 'DUAL_CONFLUENCE';
    public const PAIR_SYMBOL = 'DUAL_NF_BN';

    // Recalibrated from 923-bar empirical distribution (2026-12-15 -> 2026-12-31):
    // NF p95=69.2 vs BN p95=57.6, so BN lead/lock thresholds are tuned ~10 pts lower for parity.
    public const DUAL_LOCK_THRESHOLD = 60;
    public const DUAL_LOCK_BN_THRESHOLD = 55;
    public const SINGLE_LEAD_THRESHOLD = 68;
    public const SINGLE_LEAD_BN_THRESHOLD = 58;
    public const SATURATION_WATCH_THRESHOLD = 45;

    public function __construct(private readonly MarketSwitchboardEngine $switchboard)
    {
    }

    public function evaluate(string $tradeDate, ?string $asOfTime = null, bool $persistAlerts = false): array
    {
        $date = Carbon::parse($tradeDate, 'Asia/Kolkata')->toDateString();

        $nifty = $this->buildIndexSnapshot($date, 'NIFTY', $asOfTime, 15.0);
        $bn    = $this->buildIndexSnapshot($date, 'BANKNIFTY', $asOfTime, 35.0);

        $nfScore = $nifty['composite_score'];
        $bnScore = $bn['composite_score'];
        $combinedScore = round(($nfScore + $bnScore) / 2, 1);
        $absCombined = abs($combinedScore);

        $nfDir = $this->dirOf($nfScore, 20);
        $bnDir = $this->dirOf($bnScore, 20);
        $overallDir = $this->dirOf($combinedScore, 15);

        $sameSign = ($nfScore >= 0 && $bnScore >= 0) || ($nfScore <= 0 && $bnScore <= 0);
        $strongDivergence = (abs($nfScore) >= 35 && abs($bnScore) >= 35 && !$sameSign);

        // Determine combined state & conviction tier
        $state = 'NEUTRAL';
        $badge = 'WAITING';
        $severity = 'info';
        $soundLevel = 'none'; // none | watch | lead | lock
        $headline = 'Both indices are consolidating — waiting for institutional alignment.';

        if ($strongDivergence) {
            $state = 'DIVERGENCE';
            $badge = 'DIVERGENCE';
            $severity = 'warning';
            $soundLevel = 'none';
            $headline = "NIFTY ({$nfDir} {$nfScore}) and BN ({$bnDir} {$bnScore}) are pulling in opposite directions — stay patient.";
        } elseif (abs($nfScore) >= self::DUAL_LOCK_THRESHOLD && abs($bnScore) >= self::DUAL_LOCK_BN_THRESHOLD && $sameSign) {
            $state = 'DUAL_LOCKED';
            $overallDir = $nfScore >= 0 ? 'BULLISH' : 'BEARISH';
            $badge = 'DUAL LOCKED';
            $severity = 'critical';
            $soundLevel = 'lock';
            $headline = "HIGH PROBABILITY {$overallDir}: Both NIFTY ({$nfScore}) and BN ({$bnScore}) are aligned and locked!";
        } elseif (abs($nfScore) >= self::SINGLE_LEAD_THRESHOLD && ($sameSign || abs($bnScore) < 35)) {
            $state = 'LEAD_LAG_NIFTY';
            $overallDir = $nfScore >= 0 ? 'BULLISH' : 'BEARISH';
            $badge = 'NIFTY LEADING';
            $severity = 'high';
            $soundLevel = 'lead';
            $headline = "NIFTY is firing strong {$overallDir} ({$nfScore}) — prepare for BN ({$bnScore}) to follow.";
        } elseif (abs($bnScore) >= self::SINGLE_LEAD_BN_THRESHOLD && ($sameSign || abs($nfScore) < 35)) {
            $state = 'LEAD_LAG_BN';
            $overallDir = $bnScore >= 0 ? 'BULLISH' : 'BEARISH';
            $badge = 'BN LEADING';
            $severity = 'high';
            $soundLevel = 'lead';
            $headline = "BN is firing strong {$overallDir} ({$bnScore}) — prepare for NIFTY ({$nfScore}) to follow.";
        } elseif ($absCombined >= self::SATURATION_WATCH_THRESHOLD && $sameSign) {
            $state = 'SATURATION_WATCH';
            $badge = 'SATURATION WATCH';
            $severity = 'watch';
            $soundLevel = 'watch';
            $headline = "Building {$overallDir} saturation ({$combinedScore}) — get ready, waiting for final confirmation trigger.";
        }

        // Compute saturation % (0..100 toward dual lock)
        $saturationPct = (int) min(100, round(max($absCombined, max(abs($nfScore), abs($bnScore)) * 0.85)));

        // Build explicit "Still Waiting For..." triggers so trader prepares early
        $waitingFor = $this->buildWaitingChecklist($nifty, $bn, $overallDir, $state);

        $latestBar = $nifty['latest_time'] ?: $bn['latest_time'] ?: Carbon::now('Asia/Kolkata')->format('H:i');

        // Recent persisted Dual Confluence alerts for this date
        $persistedAlert = null;
        if ($persistAlerts && in_array($state, ['DUAL_LOCKED', 'LEAD_LAG_NIFTY', 'LEAD_LAG_BN', 'SATURATION_WATCH'], true)) {
            $alertKey = "DUAL:{$state}:{$date}:{$overallDir}:{$latestBar}";
            $reasons = array_merge(
                ["NIFTY composite: {$nfScore} ({$nfDir})", "BN composite: {$bnScore} ({$bnDir})"],
                array_slice(array_column($waitingFor, 'label'), 0, 3)
            );
            $persistedAlert = UnifiedAlertLog::record([
                'alert_key'  => $alertKey,
                'source'     => self::SOURCE,
                'alert_type' => $state,
                'symbol'     => self::PAIR_SYMBOL,
                'trade_date' => $date,
                'timeframe'  => '5m',
                'direction'  => $overallDir,
                'badge'      => $badge,
                'title'      => $headline,
                'detail'     => 'Combined Score: ' . $combinedScore . ' | Saturation: ' . $saturationPct . '%',
                'reasons'    => $reasons,
                'price'      => $nifty['spot'] ?: null,
                'bar_time'   => $latestBar,
                'payload'    => [
                    'nifty_score'    => $nfScore,
                    'bn_score'       => $bnScore,
                    'combined_score' => $combinedScore,
                    'saturation_pct' => $saturationPct,
                    'state'          => $state,
                    'waiting_for'    => $waitingFor,
                ],
            ]);
        }

        $dualAlertLogs = $this->loadAlertsForDate($date, self::PAIR_SYMBOL, 25);

        return [
            'trade_date'     => $date,
            'as_of'          => $latestBar,
            'nifty'          => $nifty,
            'banknifty'      => $bn,
            'combined'       => [
                'score'           => $combinedScore,
                'abs_score'       => $absCombined,
                'direction'       => $overallDir,
                'state'           => $state,
                'badge'           => $badge,
                'severity'        => $severity,
                'sound_level'     => $soundLevel,
                'saturation_pct'  => $saturationPct,
                'headline'        => $headline,
                'is_dual_locked'  => $state === 'DUAL_LOCKED',
                'is_lead_lag'     => in_array($state, ['LEAD_LAG_NIFTY', 'LEAD_LAG_BN'], true),
                'is_divergence'   => $state === 'DIVERGENCE',
                'waiting_for'     => $waitingFor,
                'persisted_id'    => $persistedAlert?->id,
                'alerts'          => $dualAlertLogs,
            ],
            'thresholds'     => [
                'dual_lock'        => self::DUAL_LOCK_THRESHOLD,
                'dual_lock_bn'     => self::DUAL_LOCK_BN_THRESHOLD,
                'single_lead'      => self::SINGLE_LEAD_THRESHOLD,
                'single_lead_bn'   => self::SINGLE_LEAD_BN_THRESHOLD,
                'saturation_watch' => self::SATURATION_WATCH_THRESHOLD,
            ],
        ];
    }

    private function buildIndexSnapshot(string $date, string $symbol, ?string $asOfTime, float $zoneTol): array
    {
        $short = $symbol === 'BANKNIFTY' ? 'BN' : 'NIFTY';

        // 1. Switchboard evaluation (read-only)
        $sw = $this->switchboard->evaluate($date, $symbol, $asOfTime, false, $zoneTol, false);
        $swScore = (int) ($sw['net_score'] ?? 0);
        $swAlign = (string) ($sw['alignment'] ?? 'NEUTRAL');
        $swActive = is_array($sw['active'] ?? null) ? array_slice($sw['active'], 0, 8) : [];
        $swStacked = is_array($sw['stacked'] ?? null) ? array_slice($sw['stacked'], 0, 6) : [];
        $swTime = (string) ($sw['as_of'] ?? '');
        $swSpot = (float) ($sw['latest_spot'] ?? 0);

        // 2. Market Story latest snapshot
        $story = null;
        if (Schema::hasTable('market_story_5m_snapshots')) {
            $q = DB::table('market_story_5m_snapshots')
                ->where('symbol', $symbol)
                ->where('trade_date', $date);
            if ($asOfTime) {
                $q->where('bar_time', '<=', $asOfTime);
            }
            $story = $q->orderByDesc('bar_time')->first();
        }
        $story5m = $story ? (float) ($story->score_5m ?? 0) : 0.0;
        $story15m = $story ? (float) ($story->score_15m ?? 0) : 0.0;
        $storyDay = $story ? (float) ($story->score_day ?? 0) : 0.0;
        $storyNorm = max(-100.0, min(100.0, ($story5m * 0.6 + $story15m * 0.4) * 2.0));

        // 3. Top-8 OI Slot latest
        $top8 = null;
        if (Schema::hasTable('top8_oi_slots')) {
            $q = DB::table('top8_oi_slots')
                ->where('underlying_symbol', $symbol)
                ->where('trade_date', $date);
            if ($asOfTime) {
                $q->where('slot_time', '<=', $asOfTime);
            }
            $top8 = $q->orderByDesc('slot_time')->first();
        }
        $t8Prob = $top8 ? (float) ($top8->prob_pct ?? 0) : 0.0;
        $t8DirRaw = strtoupper((string) ($top8->direction ?? ''));
        $t8Sign = str_contains($t8DirRaw, 'BULL') ? 1 : (str_contains($t8DirRaw, 'BEAR') ? -1 : 0);
        $t8Norm = $t8Sign * min(100.0, $t8Prob);

        // 4. Trending OI 5m Summary latest
        $oi = null;
        if (Schema::hasTable('oi_5m_summary')) {
            $expiry = DB::table('oi_5m_summary')
                ->where('symbol', $symbol)
                ->where('trade_date', $date)
                ->where('expiry_date', '>=', $date)
                ->min('expiry_date')
                ?: DB::table('oi_5m_summary')
                    ->where('symbol', $symbol)
                    ->where('trade_date', $date)
                    ->min('expiry_date');
            if ($expiry) {
                $q = DB::table('oi_5m_summary')
                    ->where('symbol', $symbol)
                    ->where('trade_date', $date)
                    ->where('expiry_date', $expiry);
                if ($asOfTime) {
                    $q->where('bar_time', '<=', $asOfTime);
                }
                $oi = $q->orderByDesc('bar_time')->first();
            }
        }
        $oiSkew = $oi && $oi->oisq_total_pct !== null ? (float) $oi->oisq_total_pct : 0.0;
        $oiNorm = max(-100.0, min(100.0, $oiSkew * 5.0)); // +-20% skew maps to +-100

        // Dynamically normalize weights across available pillars so unpopulated live feeds
        // (e.g., EOD-only Top-8 OI intraday) never artificially dilute active scores toward zero.
        $wSum = 0.0;
        $weighted = 0.0;
        $hasSw = ($swTime !== '') || ($sw['bull_active'] ?? 0) > 0 || ($sw['bear_active'] ?? 0) > 0;
        if ($hasSw) { $weighted += $swScore * 0.35; $wSum += 0.35; }
        if ($story) { $weighted += $storyNorm * 0.25; $wSum += 0.25; }
        if ($top8)  { $weighted += $t8Norm * 0.20; $wSum += 0.20; }
        if ($oi)    { $weighted += $oiNorm * 0.20; $wSum += 0.20; }
        $composite = $wSum > 0 ? round($weighted / $wSum, 1) : 0.0;

        // Strictly isolated alerts for this index ONLY
        $alerts = $this->loadAlertsForDate($date, $symbol, 30);

        return [
            'symbol'          => $symbol,
            'short_name'      => $short,
            'latest_time'     => $swTime ?: ($story ? substr((string) $story->bar_time, 0, 5) : ''),
            'spot'            => $swSpot ?: ($oi ? (float) ($oi->spot_close ?? 0) : 0.0),
            'composite_score' => $composite,
            'direction'       => $this->dirOf($composite, 15),
            'switchboard'     => [
                'net_score'   => $swScore,
                'alignment'   => $swAlign,
                'bull_active' => (int) ($sw['bull_active'] ?? 0),
                'bear_active' => (int) ($sw['bear_active'] ?? 0),
                'bull_score'  => (int) ($sw['bull_score'] ?? 0),
                'bear_score'  => (int) ($sw['bear_score'] ?? 0),
                'active'      => $swActive,
                'stacked'     => $swStacked,
            ],
            'story'           => [
                'bar_time'         => $story ? substr((string) $story->bar_time, 0, 5) : null,
                'score_5m'         => round($story5m, 1),
                'score_15m'        => round($story15m, 1),
                'score_day'        => round($storyDay, 1),
                'regime'           => $story->regime ?? 'UNKNOWN',
                'shadow_triggered' => (bool) ($story->shadow_triggered ?? false),
                'shadow_direction' => $story->shadow_direction ?? null,
            ],
            'top8'            => [
                'slot_time'   => $top8 ? substr((string) $top8->slot_time, 0, 5) : null,
                'prob_pct'    => round($t8Prob, 1),
                'direction'   => $t8DirRaw ?: 'NEUTRAL',
                'signal_tier' => $top8->signal_tier ?? null,
                'alert_title' => $top8->alert_title ?? null,
            ],
            'trending_oi'     => [
                'bar_time'       => $oi ? substr((string) $oi->bar_time, 0, 5) : null,
                'oisq_total_pct' => round($oiSkew, 2),
                'oisq_diff_pct'  => $oi && $oi->oisq_diff_pct !== null ? round((float) $oi->oisq_diff_pct, 2) : 0.0,
                'pcr_oi'         => $oi && $oi->pcr_oi !== null ? round((float) $oi->pcr_oi, 3) : null,
                'atm_strike'     => $oi ? (int) ($oi->atm_strike ?? 0) : null,
            ],
            'alerts'          => $alerts,
        ];
    }

    private function buildWaitingChecklist(array $nf, array $bn, string $targetDir, string $state): array
    {
        if ($state === 'DUAL_LOCKED') {
            return [[
                'symbol' => 'BOTH',
                'status' => 'READY',
                'label'  => "All primary triggers aligned {$targetDir} — ready for execution!",
            ]];
        }

        $dir = in_array($targetDir, ['BULLISH', 'BEARISH'], true) ? $targetDir : 'BULLISH';
        $isBull = $dir === 'BULLISH';
        $items = [];

        foreach ([$nf, $bn] as $idx) {
            $s = $idx['short_name'];
            $swScore = $idx['switchboard']['net_score'];
            if ($isBull ? $swScore < 50 : $swScore > -50) {
                $items[] = [
                    'symbol' => $idx['symbol'],
                    'status' => 'WAIT',
                    'label'  => "Waiting for {$s} Switchboard Regime Flip (" . ($isBull ? '≥+50' : '≤-50') . ", now {$swScore})",
                ];
            }

            $t8Dir = strtoupper($idx['top8']['direction']);
            $t8Aligned = $isBull ? str_contains($t8Dir, 'BULL') : str_contains($t8Dir, 'BEAR');
            if (!$t8Aligned || $idx['top8']['prob_pct'] < 65) {
                $items[] = [
                    'symbol' => $idx['symbol'],
                    'status' => 'WAIT',
                    'label'  => "Waiting for {$s} Top-8 OI Slot ({$dir} ≥65%, now {$t8Dir} {$idx['top8']['prob_pct']}%)",
                ];
            }

            $st5m = $idx['story']['score_5m'];
            if ($isBull ? $st5m < 25 : $st5m > -25) {
                $items[] = [
                    'symbol' => $idx['symbol'],
                    'status' => 'WAIT',
                    'label'  => "Waiting for {$s} Market Story 5m momentum (" . ($isBull ? '≥+25' : '≤-25') . ", now {$st5m})",
                ];
            }

            $oiSkew = $idx['trending_oi']['oisq_total_pct'];
            if ($isBull ? $oiSkew < 2.0 : $oiSkew > -2.0) {
                $items[] = [
                    'symbol' => $idx['symbol'],
                    'status' => 'WAIT',
                    'label'  => "Waiting for {$s} Trending OI Skew (" . ($isBull ? '≥+2%' : '≤-2%') . ", now {$oiSkew}%)",
                ];
            }
        }

        if (empty($items)) {
            $items[] = [
                'symbol' => 'BOTH',
                'status' => 'WATCH',
                'label'  => 'Composite saturation threshold nearly reached — stay on standby.',
            ];
        }

        return $items;
    }

    /**
     * Build a full 09:15 → 15:30 IST 5-minute backtrack timeline comparing NIFTY vs BN.
     * Locked closed bars are served straight from dual_confluence_5m_snapshots (zero repaint!).
     */
    public function timeline(string $tradeDate, bool $persistSnapshots = false): array
    {
        $date = Carbon::parse($tradeDate, 'Asia/Kolkata')->toDateString();
        $nowIst = Carbon::now('Asia/Kolkata');
        $todayStr = $nowIst->toDateString();
        $isPastDate = $date < $todayStr;
        $curBucketMins = intdiv(((int) $nowIst->format('H')) * 60 + (int) $nowIst->format('i'), 5) * 5;
        $curBucketHm = sprintf('%02d:%02d', intdiv($curBucketMins, 60), $curBucketMins % 60);

        $lockedMap = [];
        if (Schema::hasTable('dual_confluence_5m_snapshots')) {
            $existing = DB::table('dual_confluence_5m_snapshots')
                ->where('trade_date', $date)
                ->where('is_locked', 1)
                ->orderBy('bar_time')
                ->get();
            foreach ($existing as $r) {
                $hm = substr((string) $r->bar_time, 0, 5);
                $lockedMap[$hm] = [
                    'time'     => $hm,
                    'nf'       => [
                        'score'   => (float) $r->nf_score,
                        'sw'      => $r->nf_sw !== null ? (int) $r->nf_sw : null,
                        'oi_skew' => $r->nf_oi_skew !== null ? (float) $r->nf_oi_skew : null,
                        'story'   => $r->nf_story !== null ? (float) $r->nf_story : null,
                        'top8'    => $r->nf_top8 !== null ? (float) $r->nf_top8 : null,
                        'spot'    => $r->nf_spot !== null ? (float) $r->nf_spot : null,
                    ],
                    'bn'       => [
                        'score'   => (float) $r->bn_score,
                        'sw'      => $r->bn_sw !== null ? (int) $r->bn_sw : null,
                        'oi_skew' => $r->bn_oi_skew !== null ? (float) $r->bn_oi_skew : null,
                        'story'   => $r->bn_story !== null ? (float) $r->bn_story : null,
                        'top8'    => $r->bn_top8 !== null ? (float) $r->bn_top8 : null,
                        'spot'    => $r->bn_spot !== null ? (float) $r->bn_spot : null,
                    ],
                    'combined' => (float) $r->combined_score,
                    'sat_pct'  => (int) $r->saturation_pct,
                    'state'    => (string) $r->state,
                    'dir'      => (string) $r->direction,
                    'locked'   => true,
                ];
            }
        }

        // Fast path: past date fully cached & locked (and not forcing recompute)
        if (!$persistSnapshots && $isPastDate && count($lockedMap) >= 70) {
            return ['trade_date' => $date, 'bars' => array_values($lockedMap)];
        }

        $nfSw = $this->switchboard->evaluate($date, 'NIFTY', null, false, 15.0, true)['timeline'] ?? [];
        $bnSw = $this->switchboard->evaluate($date, 'BANKNIFTY', null, false, 35.0, true)['timeline'] ?? [];
        $nfSwMap = collect($nfSw)->keyBy(fn ($r) => substr((string) ($r['time'] ?? ''), 0, 5));
        $bnSwMap = collect($bnSw)->keyBy(fn ($r) => substr((string) ($r['time'] ?? ''), 0, 5));

        $loadStory = fn (string $sym) => Schema::hasTable('market_story_5m_snapshots')
            ? DB::table('market_story_5m_snapshots')->where('symbol', $sym)->where('trade_date', $date)->get()->keyBy(fn ($r) => substr((string) $r->bar_time, 0, 5))
            : collect();
        $loadTop8 = fn (string $sym) => Schema::hasTable('top8_oi_slots')
            ? DB::table('top8_oi_slots')->where('underlying_symbol', $sym)->where('trade_date', $date)->get()->keyBy(fn ($r) => substr((string) $r->slot_time, 0, 5))
            : collect();
        $loadOi = function (string $sym) use ($date) {
            if (!Schema::hasTable('oi_5m_summary')) return collect();
            $exp = DB::table('oi_5m_summary')->where('symbol', $sym)->where('trade_date', $date)->where('expiry_date', '>=', $date)->min('expiry_date')
                ?: DB::table('oi_5m_summary')->where('symbol', $sym)->where('trade_date', $date)->min('expiry_date');
            if (!$exp) return collect();
            return DB::table('oi_5m_summary')->where('symbol', $sym)->where('trade_date', $date)->where('expiry_date', $exp)->get()->keyBy(fn ($r) => substr((string) $r->bar_time, 0, 5));
        };

        $nfSt = $loadStory('NIFTY');     $bnSt = $loadStory('BANKNIFTY');
        $nfT8 = $loadTop8('NIFTY');      $bnT8 = $loadTop8('BANKNIFTY');
        $nfOi = $loadOi('NIFTY');        $bnOi = $loadOi('BANKNIFTY');

        $allTimes = collect()
            ->merge(array_keys($lockedMap))
            ->merge($nfSwMap->keys())->merge($bnSwMap->keys())
            ->merge($nfSt->keys())->merge($bnSt->keys())
            ->merge($nfT8->keys())->merge($bnT8->keys())
            ->merge($nfOi->keys())->merge($bnOi->keys())
            ->filter(fn ($t) => preg_match('/^\d{2}:\d{2}$/', $t) && $t >= '09:15' && $t <= '15:30')
            ->unique()->sort()->values();

        $calcBar = function ($swRow, $stRow, $t8Row, $oiRow): array {
            $w = 0.0; $val = 0.0;
            $swScore = $swRow ? (int) ($swRow['net_score'] ?? 0) : null;
            if ($swRow) { $val += $swScore * 0.35; $w += 0.35; }
            $stScore = null;
            if ($stRow) {
                $stScore = round((float) ($stRow->score_5m ?? 0), 1);
                $stNorm = max(-100.0, min(100.0, (((float) ($stRow->score_5m ?? 0)) * 0.6 + ((float) ($stRow->score_15m ?? 0)) * 0.4) * 2.0));
                $val += $stNorm * 0.25; $w += 0.25;
            }
            $t8Prob = null;
            if ($t8Row) {
                $t8Prob = round((float) ($t8Row->prob_pct ?? 0), 1);
                $d = strtoupper((string) ($t8Row->direction ?? ''));
                $s = str_contains($d, 'BULL') ? 1 : (str_contains($d, 'BEAR') ? -1 : 0);
                $val += ($s * min(100.0, $t8Prob)) * 0.20; $w += 0.20;
            }
            $oiSkew = null;
            if ($oiRow && $oiRow->oisq_total_pct !== null) {
                $oiSkew = round((float) $oiRow->oisq_total_pct, 2);
                $val += max(-100.0, min(100.0, $oiSkew * 5.0)) * 0.20; $w += 0.20;
            }
            return [
                'score'   => $w > 0 ? round($val / $w, 1) : 0.0,
                'sw'      => $swScore,
                'story'   => $stScore,
                'top8'    => $t8Prob,
                'oi_skew' => $oiSkew,
                'spot'    => $swRow['spot'] ?? ($oiRow->spot_close ?? null),
            ];
        };

        $rows = [];
        $toUpsert = [];
        $now = now();

        foreach ($allTimes as $hm) {
            // Respect already-locked closed bars (zero repaint!)
            if (isset($lockedMap[$hm])) {
                $rows[] = $lockedMap[$hm];
                continue;
            }

            $n = $calcBar($nfSwMap->get($hm), $nfSt->get($hm), $nfT8->get($hm), $nfOi->get($hm));
            $b = $calcBar($bnSwMap->get($hm), $bnSt->get($hm), $bnT8->get($hm), $bnOi->get($hm));
            $comb = round(($n['score'] + $b['score']) / 2, 1);
            $sameSign = ($n['score'] >= 0 && $b['score'] >= 0) || ($n['score'] <= 0 && $b['score'] <= 0);
            $state = 'NEUTRAL';
            if (abs($n['score']) >= 35 && abs($b['score']) >= 35 && !$sameSign) $state = 'DIVERGENCE';
            elseif (abs($n['score']) >= self::DUAL_LOCK_THRESHOLD && abs($b['score']) >= self::DUAL_LOCK_BN_THRESHOLD && $sameSign) $state = 'DUAL_LOCKED';
            elseif (abs($n['score']) >= self::SINGLE_LEAD_THRESHOLD && ($sameSign || abs($b['score']) < 35)) $state = 'LEAD_LAG_NIFTY';
            elseif (abs($b['score']) >= self::SINGLE_LEAD_BN_THRESHOLD && ($sameSign || abs($n['score']) < 35)) $state = 'LEAD_LAG_BN';
            elseif (abs($comb) >= self::SATURATION_WATCH_THRESHOLD && $sameSign) $state = 'SATURATION_WATCH';

            $satPct = (int) min(100, round(max(abs($comb), max(abs($n['score']), abs($b['score'])) * 0.85)));
            $dir = $this->dirOf($comb, 15);
            $shouldLock = $isPastDate || ($date === $todayStr && $hm < $curBucketHm);

            $rows[] = [
                'time'     => $hm,
                'nf'       => $n,
                'bn'       => $b,
                'combined' => $comb,
                'sat_pct'  => $satPct,
                'state'    => $state,
                'dir'      => $dir,
                'locked'   => $shouldLock && $persistSnapshots,
            ];

            if ($persistSnapshots && Schema::hasTable('dual_confluence_5m_snapshots')) {
                $toUpsert[] = [
                    'trade_date'     => $date,
                    'bar_time'       => $hm,
                    'nf_score'       => $n['score'],
                    'nf_sw'          => $n['sw'],
                    'nf_oi_skew'     => $n['oi_skew'],
                    'nf_story'       => $n['story'],
                    'nf_top8'        => $n['top8'],
                    'nf_spot'        => $n['spot'],
                    'bn_score'       => $b['score'],
                    'bn_sw'          => $b['sw'],
                    'bn_oi_skew'     => $b['oi_skew'],
                    'bn_story'       => $b['story'],
                    'bn_top8'        => $b['top8'],
                    'bn_spot'        => $b['spot'],
                    'combined_score' => $comb,
                    'saturation_pct' => $satPct,
                    'direction'      => $dir,
                    'state'          => $state,
                    'is_locked'      => $shouldLock ? 1 : 0,
                    'created_at'     => $now,
                    'updated_at'     => $now,
                ];
            }
        }

        if (!empty($toUpsert)) {
            DB::table('dual_confluence_5m_snapshots')->upsert(
                $toUpsert,
                ['trade_date', 'bar_time'],
                [
                    'nf_score', 'nf_sw', 'nf_oi_skew', 'nf_story', 'nf_top8', 'nf_spot',
                    'bn_score', 'bn_sw', 'bn_oi_skew', 'bn_story', 'bn_top8', 'bn_spot',
                    'combined_score', 'saturation_pct', 'direction', 'state', 'is_locked', 'updated_at',
                ]
            );
        }

        return ['trade_date' => $date, 'bars' => $rows];
    }

    private function loadAlertsForDate(string $date, string $symbol, int $limit = 25): array
    {
        if (!Schema::hasTable('unified_alert_logs')) {
            return [];
        }
        return DB::table('unified_alert_logs')
            ->where('symbol', $symbol)
            ->whereDate('trade_date', $date)
            ->orderByDesc('bar_time')
            ->orderByDesc('id')
            ->limit($limit)
            ->get(['id', 'source', 'alert_type', 'symbol', 'direction', 'badge', 'title', 'detail', 'price', 'bar_time', 'triggered_at'])
            ->map(fn ($r) => (array) $r)
            ->all();
    }

    private function dirOf(float $score, float $deadband): string
    {
        if ($score >= $deadband) return 'BULLISH';
        if ($score <= -$deadband) return 'BEARISH';
        return 'NEUTRAL';
    }
}
