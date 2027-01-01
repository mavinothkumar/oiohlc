<?php

namespace App\Services;

use App\Models\UnifiedAlertLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Enterprise Dual-Index Confluence Engine V2 (NIFTY × BANKNIFTY).
 *
 * Evaluates all 10 Switchboard factors head-to-head between NIFTY and BN,
 * rewarding simultaneous same-direction institutional matches (synergy bonus),
 * penalizing same-factor conflicts (trap warning), tracking 5m/15m momentum
 * velocity (IGNITION detection), and locking closed 5m bars zero-repaint.
 */
class DualIndexConfluenceService
{
    public const SOURCE = 'DUAL_CONFLUENCE';
    public const PAIR_SYMBOL = 'DUAL_NF_BN';

    public const DUAL_LOCK_THRESHOLD = 60;
    public const DUAL_LOCK_BN_THRESHOLD = 55;
    public const SINGLE_LEAD_THRESHOLD = 68;
    public const SINGLE_LEAD_BN_THRESHOLD = 58;
    public const SATURATION_WATCH_THRESHOLD = 45;

    /**
     * Exact 10 monitored Switchboard factors (weights sum to 100).
     * Core flow factors carry highest conviction and gate DUAL_LOCKED.
     */
    public const FACTOR_CONFIG = [
        'ABSORPTION'      => ['label' => 'Absorption',    'weight' => 16, 'core' => true],
        'DELTA_TOP10'     => ['label' => 'Top-10 Delta',  'weight' => 14, 'core' => true],
        'EXPANSION'       => ['label' => 'Vol Expansion', 'weight' => 12, 'core' => true],
        'DUAL_SURGE'      => ['label' => 'Dual Surge',    'weight' => 12, 'core' => false],
        'POC_TANK'        => ['label' => 'POC Tank',      'weight' => 10, 'core' => false],
        'EXHAUSTION'      => ['label' => 'Exhaustion',    'weight' => 8,  'core' => false],
        'VWAP'            => ['label' => 'VWAP',          'weight' => 8,  'core' => false],
        'OI_SKEW'         => ['label' => 'OI Diff Skew',  'weight' => 8,  'core' => false],
        'OPT_FLOW_70'     => ['label' => 'Opt Flow >70',  'weight' => 6,  'core' => false],
        'STOCK_WEIGHT_80' => ['label' => 'Stock Wt ≥80%', 'weight' => 6,  'core' => false],
    ];

    public function __construct(private readonly MarketSwitchboardEngine $switchboard)
    {
    }

    public function evaluate(string $tradeDate, ?string $asOfTime = null, bool $persistAlerts = false): array
    {
        $date = Carbon::parse($tradeDate, 'Asia/Kolkata')->toDateString();

        $nifty = $this->buildIndexSnapshot($date, 'NIFTY', $asOfTime, 15.0);
        $bn    = $this->buildIndexSnapshot($date, 'BANKNIFTY', $asOfTime, 35.0);

        // 1. 10-Factor Head-to-Head Confluence Matrix (Primary Engine)
        $matrix = $this->buildFactorMatrix($nifty['switchboard']['active'], $bn['switchboard']['active']);
        $factorScore = $matrix['factor_score'];

        // 2. 4-Pillar Sanity Score (Secondary Confirmation)
        $nfScore = $nifty['composite_score'];
        $bnScore = $bn['composite_score'];
        $pillarScore = round(($nfScore + $bnScore) / 2, 1);

        // 3. Blended Headline Score (70% 10-Factor Match Matrix + 30% 4-Pillar Macro Sanity)
        $combinedScore = round(($factorScore * 0.70) + ($pillarScore * 0.30), 1);
        $absCombined = abs($combinedScore);

        $latestBar = $nifty['latest_time'] ?: $bn['latest_time'] ?: Carbon::now('Asia/Kolkata')->format('H:i');

        // 4. Momentum Velocity (Δ5m & Δ15m vs recent snapshots)
        $velocity = $this->computeVelocity($date, $latestBar, $combinedScore, $nfScore, $bnScore);

        // 4b. Proven Anchor Retest Trap Detector (backtest: 71.4% WR all / 87.5% WR hidden-color)
        $anchorTrap = $this->detectAnchorRetestTrap($date, $asOfTime);

        $nfDir = $this->dirOf($nfScore, 20);
        $bnDir = $this->dirOf($bnScore, 20);
        $overallDir = $this->dirOf($combinedScore, 15);
        $sameSign = ($nfScore >= 0 && $bnScore >= 0) || ($nfScore <= 0 && $bnScore <= 0);
        $strongDivergence = (abs($nfScore) >= 35 && abs($bnScore) >= 35 && !$sameSign);

        // 5. Actionable Conviction State Machine
        $state = 'NEUTRAL';
        $badge = 'WAITING';
        $severity = 'info';
        $soundLevel = 'none'; // none | watch | lead | lock
        $nextAction = 'Stand aside — wait for simultaneous factor matches before entering.';
        $headline = 'Both indices are quiet/mixed — no institutional confluence yet.';

        $matchMax = max($matrix['matched_bull'], $matrix['matched_bear']);
        $matchDir = $matrix['matched_bull'] >= $matrix['matched_bear'] ? 'BULLISH' : 'BEARISH';

        if ($anchorTrap && $anchorTrap['is_recent']) {
            $state = $anchorTrap['hidden'] ? 'ANCHOR_TRAP_HIDDEN' : 'ANCHOR_TRAP';
            $overallDir = $anchorTrap['dir'] === 'BULL' ? 'BULLISH' : 'BEARISH';
            $badge = $anchorTrap['hidden'] ? 'HIDDEN TRAP ★' : 'ANCHOR TRAP';
            $severity = 'critical';
            $soundLevel = 'lock';
            $optLbl = $overallDir === 'BULLISH' ? 'CE' : 'PE';
            $headline = "🎯 {$badge} ({$anchorTrap['anchor_time']}→{$anchorTrap['trig_time']}): {$overallDir} reload (Δ {$anchorTrap['delta']}, {$anchorTrap['vol_x']}× vol)!";
            $nextAction = "SNIPER {$optLbl}: {$anchorTrap['anchor_time']} anchor extreme held — SL beyond {$anchorTrap['sl_level']} (backtest: " . ($anchorTrap['hidden'] ? '87.5% 30m WR, +50.7p avg' : '71.4% 30m WR, +28.2p avg') . ').';
        } elseif ($matrix['conflicts'] >= 2 || $strongDivergence) {
            $state = 'CONFLICT_TRAP';
            $badge = 'CONFLICT TRAP';
            $severity = 'warning';
            $soundLevel = 'none';
            $overallDir = 'NEUTRAL';
            $headline = "⚔️ {$matrix['conflicts']} factor conflict(s) between NIFTY and BN — high whipsaw trap risk!";
            $nextAction = 'DO NOT CHASE — wait for conflicting factors to flip onto the same side.';
        } elseif ($matchMax >= 4 && $matrix['core_flow_match'] && $matrix['conflicts'] <= 1) {
            $state = 'DUAL_LOCKED';
            $overallDir = $matchDir;
            $badge = "DUAL LOCKED {$matchMax}/10";
            $severity = 'critical';
            $soundLevel = 'lock';
            $headline = "🔥 HIGH PROBABILITY {$overallDir}: {$matchMax}/10 Switchboard factors MATCHED (core flow confirmed)!";
            $nextAction = $overallDir === 'BULLISH'
                ? 'ACTION: Look for 5m pullback / breakout CE entry with tight SL below absorbed low.'
                : 'ACTION: Look for 5m pullback / breakdown PE entry with tight SL above absorbed high.';
        } elseif (abs($velocity['comb_d5m']) >= 18 && $matrix['conflicts'] <= 1) {
            $state = 'MOMENTUM_IGNITION';
            $overallDir = $velocity['comb_d5m'] >= 0 ? 'BULLISH' : 'BEARISH';
            $badge = $overallDir === 'BULLISH' ? 'IGNITION ▲' : 'IGNITION ▼';
            $severity = 'high';
            $soundLevel = 'lead';
            $dSign = $velocity['comb_d5m'] > 0 ? '+' : '';
            $headline = "⚡ FAST {$overallDir} IGNITION (Δ5m {$dSign}{$velocity['comb_d5m']}) — momentum accelerating!";
            $nextAction = "PREPARE {$overallDir} entry early — watch for {$matchMax}/10 factors to lock above 4.";
        } elseif (abs($nfScore) >= self::SINGLE_LEAD_THRESHOLD && ($sameSign || abs($bnScore) < 35)) {
            $state = 'LEAD_LAG_NIFTY';
            $overallDir = $nfScore >= 0 ? 'BULLISH' : 'BEARISH';
            $badge = 'NIFTY LEADING';
            $severity = 'high';
            $soundLevel = 'lead';
            $headline = "NIFTY leading strong {$overallDir} ({$nfScore}) — prepare for BN ({$bnScore}) catch-up.";
            $nextAction = 'PREPARE: Track lagging BN factors below to confirm entry.';
        } elseif (abs($bnScore) >= self::SINGLE_LEAD_BN_THRESHOLD && ($sameSign || abs($nfScore) < 35)) {
            $state = 'LEAD_LAG_BN';
            $overallDir = $bnScore >= 0 ? 'BULLISH' : 'BEARISH';
            $badge = 'BN LEADING';
            $severity = 'high';
            $soundLevel = 'lead';
            $headline = "BN leading strong {$overallDir} ({$bnScore}) — prepare for NIFTY ({$nfScore}) catch-up.";
            $nextAction = 'PREPARE: Track lagging NIFTY factors below to confirm entry.';
        } elseif ($absCombined >= self::SATURATION_WATCH_THRESHOLD || $matchMax >= 3) {
            $state = 'SATURATION_WATCH';
            $overallDir = $matchMax >= 3 ? $matchDir : $overallDir;
            $badge = 'SATURATION WATCH';
            $severity = 'watch';
            $soundLevel = 'watch';
            $headline = "Building {$overallDir} saturation ({$combinedScore} | {$matchMax}/10 matched) — almost ready.";
            $nextAction = 'STANDBY: One more core flow match (Absorption / Top-10 Delta / Expansion) triggers lock.';
        }

        $saturationPct = (int) min(100, round(max($absCombined, ($matchMax / 6) * 100 * 0.85)));

        $waitingFor = $this->buildWaitingChecklist($matrix, $nifty, $bn, $overallDir, $state);

        // Persist alerts idempotently into unified_alert_logs
        $persistedAlert = null;
        if ($persistAlerts && in_array($state, ['ANCHOR_TRAP_HIDDEN', 'ANCHOR_TRAP', 'DUAL_LOCKED', 'MOMENTUM_IGNITION', 'LEAD_LAG_NIFTY', 'LEAD_LAG_BN', 'SATURATION_WATCH'], true)) {
            $alertKey = "DUAL:{$state}:{$date}:{$overallDir}:{$latestBar}";
            $reasons = array_merge(
                [
                    "10-Factor Match: {$matrix['matched_bull']} Bull / {$matrix['matched_bear']} Bear / {$matrix['conflicts']} Conflict",
                    "Velocity: Δ5m " . ($velocity['comb_d5m'] >= 0 ? '+' : '') . $velocity['comb_d5m'],
                    "4-Pillar Sanity: NF {$nfScore} | BN {$bnScore}",
                ],
                array_slice(array_column($waitingFor, 'label'), 0, 2)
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
                'detail'     => "Combined: {$combinedScore} | Factor Score: {$factorScore} | Sat: {$saturationPct}%",
                'reasons'    => $reasons,
                'price'      => $nifty['spot'] ?: null,
                'bar_time'   => $latestBar,
                'payload'    => [
                    'nifty_score'    => $nfScore,
                    'bn_score'       => $bnScore,
                    'factor_score'   => $factorScore,
                    'pillar_score'   => $pillarScore,
                    'combined_score' => $combinedScore,
                    'velocity'       => $velocity,
                    'matched_bull'   => $matrix['matched_bull'],
                    'matched_bear'   => $matrix['matched_bear'],
                    'conflicts'      => $matrix['conflicts'],
                    'saturation_pct' => $saturationPct,
                    'state'          => $state,
                    'next_action'    => $nextAction,
                ],
            ]);
        }

        return [
            'trade_date' => $date,
            'as_of'      => $latestBar,
            'nifty'      => $nifty,
            'banknifty'  => $bn,
            'matrix'     => $matrix,
            'velocity'   => $velocity,
            'anchor_trap' => $anchorTrap,
            'combined'   => [
                'score'           => $combinedScore,
                'factor_score'    => $factorScore,
                'pillar_score'    => $pillarScore,
                'abs_score'       => $absCombined,
                'direction'       => $overallDir,
                'state'           => $state,
                'badge'           => $badge,
                'severity'        => $severity,
                'sound_level'     => $soundLevel,
                'saturation_pct'  => ($anchorTrap && $anchorTrap['is_recent']) ? max($saturationPct, $anchorTrap['hidden'] ? 90 : 78) : $saturationPct,
                'headline'        => $headline,
                'next_action'     => $nextAction,
                'is_dual_locked'  => in_array($state, ['DUAL_LOCKED', 'ANCHOR_TRAP_HIDDEN', 'ANCHOR_TRAP'], true),
                'is_lead_lag'     => in_array($state, ['LEAD_LAG_NIFTY', 'LEAD_LAG_BN', 'MOMENTUM_IGNITION'], true),
                'is_divergence'   => $state === 'CONFLICT_TRAP',
                'waiting_for'     => $waitingFor,
                'persisted_id'    => $persistedAlert?->id,
                'alerts'          => $this->loadAlertsForDate($date, self::PAIR_SYMBOL, 25),
            ],
            'thresholds' => [
                'dual_lock'        => self::DUAL_LOCK_THRESHOLD,
                'dual_lock_bn'     => self::DUAL_LOCK_BN_THRESHOLD,
                'single_lead'      => self::SINGLE_LEAD_THRESHOLD,
                'single_lead_bn'   => self::SINGLE_LEAD_BN_THRESHOLD,
                'saturation_watch' => self::SATURATION_WATCH_THRESHOLD,
            ],
        ];
    }

    /**
     * Evaluate all 10 Switchboard factors side-by-side between NIFTY and BN.
     * - Same direction match => full weight * 1.35 synergy bonus
     * - Single-sided lead    => 0.45 * weight (flags lagging index)
     * - Opposite conflict    => -0.60 * weight penalty (trap warning)
     */
    private function buildFactorMatrix(array $nfSwitches, array $bnSwitches): array
    {
        $byCat = function (array $switches): array {
            $map = [];
            foreach ($switches as $s) {
                $cat = strtoupper((string) ($s['category'] ?? ''));
                if ($cat === '') continue;
                $dir = strtoupper((string) ($s['direction'] ?? ''));
                $score = (int) ($s['strength_score'] ?? $s['weight'] ?? 50);
                if (!isset($map[$cat]) || $score > $map[$cat]['score']) {
                    $map[$cat] = [
                        'dir'   => $dir === 'BULL' ? 'BULL' : ($dir === 'BEAR' ? 'BEAR' : 'NEUTRAL'),
                        'stack' => (int) ($s['stack_count'] ?? 1),
                        'score' => $score,
                        'time'  => substr((string) ($s['first_seen_at'] ?? $s['last_reinforced_at'] ?? ''), 0, 5),
                        'label' => (string) ($s['label'] ?? $cat),
                    ];
                }
            }
            return $map;
        };

        $nfMap = $byCat($nfSwitches);
        $bnMap = $byCat($bnSwitches);

        $rows = [];
        $totalPoints = 0.0;
        $maxPossible = 0.0;
        $matchedBull = 0;
        $matchedBear = 0;
        $conflicts = 0;
        $nfLeads = 0;
        $bnLeads = 0;
        $coreFlowMatch = false;

        foreach (self::FACTOR_CONFIG as $key => $cfg) {
            $n = $nfMap[$key] ?? null;
            $b = $bnMap[$key] ?? null;
            $w = (float) $cfg['weight'];
            $maxPossible += $w * 1.35;

            $nDir = $n['dir'] ?? null;
            $bDir = $b['dir'] ?? null;
            $status = 'OFF';
            $pts = 0.0;

            if ($nDir && $bDir && $nDir === $bDir && in_array($nDir, ['BULL', 'BEAR'], true)) {
                $status = $nDir === 'BULL' ? 'MATCH_BULL' : 'MATCH_BEAR';
                $pts = ($nDir === 'BULL' ? 1 : -1) * ($w * 1.35);
                if ($nDir === 'BULL') $matchedBull++;
                else $matchedBear++;
                if ($cfg['core']) $coreFlowMatch = true;
            } elseif ($nDir && $bDir && $nDir !== $bDir) {
                $status = 'CONFLICT';
                $pts = 0.0; // Cancel directional credit; conflict count triggers trap guard
                $conflicts++;
            } elseif ($nDir && in_array($nDir, ['BULL', 'BEAR'], true)) {
                $status = 'NF_LEAD';
                $pts = ($nDir === 'BULL' ? 1 : -1) * ($w * 0.45);
                $nfLeads++;
            } elseif ($bDir && in_array($bDir, ['BULL', 'BEAR'], true)) {
                $status = 'BN_LEAD';
                $pts = ($bDir === 'BULL' ? 1 : -1) * ($w * 0.45);
                $bnLeads++;
            }

            $totalPoints += $pts;

            $rows[] = [
                'key'    => $key,
                'label'  => $cfg['label'],
                'weight' => $cfg['weight'],
                'core'   => $cfg['core'],
                'status' => $status,
                'points' => round($pts, 1),
                'nf'     => $n,
                'bn'     => $b,
            ];
        }

        // Apply conflict dampening penalty so whipsaws cannot masquerade as high conviction
        $rawNorm = $maxPossible > 0 ? ($totalPoints / $maxPossible) * 100.0 : 0.0;
        $dampen = $conflicts > 0 ? max(0.35, 1.0 - ($conflicts * 0.22)) : 1.0;
        $factorScore = max(-100.0, min(100.0, round($rawNorm * $dampen, 1)));

        return [
            'rows'            => $rows,
            'factor_score'    => $factorScore,
            'matched_bull'    => $matchedBull,
            'matched_bear'    => $matchedBear,
            'conflicts'       => $conflicts,
            'nf_leads'        => $nfLeads,
            'bn_leads'        => $bnLeads,
            'core_flow_match' => $coreFlowMatch,
        ];
    }

    private function computeVelocity(string $date, string $latestBar, float $combNow, float $nfNow, float $bnNow): array
    {
        if (!Schema::hasTable('dual_confluence_5m_snapshots')) {
            return ['comb_d5m' => 0.0, 'comb_d15m' => 0.0, 'nf_d5m' => 0.0, 'bn_d5m' => 0.0];
        }
        $prev = DB::table('dual_confluence_5m_snapshots')
            ->where('trade_date', $date)
            ->where('bar_time', '<', $latestBar)
            ->orderByDesc('bar_time')
            ->limit(3)
            ->get(['bar_time', 'combined_score', 'nf_score', 'bn_score']);

        $b1 = $prev->get(0);
        $b3 = $prev->get(2) ?: $prev->last();

        return [
            'comb_d5m'  => $b1 ? round($combNow - (float) $b1->combined_score, 1) : 0.0,
            'comb_d15m' => $b3 ? round($combNow - (float) $b3->combined_score, 1) : 0.0,
            'nf_d5m'    => $b1 ? round($nfNow - (float) $b1->nf_score, 1) : 0.0,
            'bn_d5m'    => $b1 ? round($bnNow - (float) $b1->bn_score, 1) : 0.0,
        ];
    }

    private function buildIndexSnapshot(string $date, string $symbol, ?string $asOfTime, float $zoneTol): array
    {
        $short = $symbol === 'BANKNIFTY' ? 'BN' : 'NIFTY';

        $sw = $this->switchboard->evaluate($date, $symbol, $asOfTime, false, $zoneTol, false);
        $swScore = (int) ($sw['net_score'] ?? 0);
        $swAlign = (string) ($sw['alignment'] ?? 'NEUTRAL');
        $swActive = is_array($sw['active'] ?? null) ? $sw['active'] : [];
        $swStacked = is_array($sw['stacked'] ?? null) ? array_slice($sw['stacked'], 0, 6) : [];
        $swTime = (string) ($sw['as_of'] ?? '');
        $swSpot = (float) ($sw['latest_spot'] ?? 0);

        $story = null;
        if (Schema::hasTable('market_story_5m_snapshots')) {
            $q = DB::table('market_story_5m_snapshots')->where('symbol', $symbol)->where('trade_date', $date);
            if ($asOfTime) $q->where('bar_time', '<=', $asOfTime);
            $story = $q->orderByDesc('bar_time')->first();
        }
        $story5m = $story ? (float) ($story->score_5m ?? 0) : 0.0;
        $story15m = $story ? (float) ($story->score_15m ?? 0) : 0.0;
        $storyDay = $story ? (float) ($story->score_day ?? 0) : 0.0;
        $storyNorm = max(-100.0, min(100.0, ($story5m * 0.6 + $story15m * 0.4) * 2.0));

        $top8 = null;
        if (Schema::hasTable('top8_oi_slots')) {
            $q = DB::table('top8_oi_slots')->where('underlying_symbol', $symbol)->where('trade_date', $date);
            if ($asOfTime) $q->where('slot_time', '<=', $asOfTime);
            $top8 = $q->orderByDesc('slot_time')->first();
        }
        $t8Prob = $top8 ? (float) ($top8->prob_pct ?? 0) : 0.0;
        $t8DirRaw = strtoupper((string) ($top8->direction ?? ''));
        $t8Sign = str_contains($t8DirRaw, 'BULL') ? 1 : (str_contains($t8DirRaw, 'BEAR') ? -1 : 0);
        $t8Norm = $t8Sign * min(100.0, $t8Prob);

        $oi = null;
        if (Schema::hasTable('oi_5m_summary')) {
            $expiry = DB::table('oi_5m_summary')->where('symbol', $symbol)->where('trade_date', $date)->where('expiry_date', '>=', $date)->min('expiry_date')
                ?: DB::table('oi_5m_summary')->where('symbol', $symbol)->where('trade_date', $date)->min('expiry_date');
            if ($expiry) {
                $q = DB::table('oi_5m_summary')->where('symbol', $symbol)->where('trade_date', $date)->where('expiry_date', $expiry);
                if ($asOfTime) $q->where('bar_time', '<=', $asOfTime);
                $oi = $q->orderByDesc('bar_time')->first();
            }
        }
        $oiSkew = $oi && $oi->oisq_total_pct !== null ? (float) $oi->oisq_total_pct : 0.0;
        $oiNorm = max(-100.0, min(100.0, $oiSkew * 5.0));

        $wSum = 0.0;
        $weighted = 0.0;
        $hasSw = ($swTime !== '') || ($sw['bull_active'] ?? 0) > 0 || ($sw['bear_active'] ?? 0) > 0;
        if ($hasSw) { $weighted += $swScore * 0.35; $wSum += 0.35; }
        if ($story) { $weighted += $storyNorm * 0.25; $wSum += 0.25; }
        if ($top8)  { $weighted += $t8Norm * 0.20; $wSum += 0.20; }
        if ($oi)    { $weighted += $oiNorm * 0.20; $wSum += 0.20; }
        $composite = $wSum > 0 ? round($weighted / $wSum, 1) : 0.0;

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
            'alerts'          => $this->loadAlertsForDate($date, $symbol, 30),
        ];
    }

    private function buildWaitingChecklist(array $matrix, array $nf, array $bn, string $targetDir, string $state): array
    {
        if ($state === 'DUAL_LOCKED') {
            return [[
                'symbol' => 'BOTH',
                'status' => 'READY',
                'label'  => "All core triggers matched {$targetDir} — ready for execution!",
            ]];
        }

        $items = [];
        foreach ($matrix['rows'] as $row) {
            if ($row['status'] === 'CONFLICT') {
                $items[] = [
                    'symbol' => 'BOTH',
                    'status' => 'CONFLICT',
                    'label'  => "CONFLICT on {$row['label']}: NIFTY {$row['nf']['dir']} vs BN {$row['bn']['dir']}",
                ];
            } elseif ($row['status'] === 'NF_LEAD') {
                $items[] = [
                    'symbol' => 'BANKNIFTY',
                    'status' => 'WAIT',
                    'label'  => "Waiting for BN {$row['label']} ({$row['nf']['dir']}) to match NIFTY",
                ];
            } elseif ($row['status'] === 'BN_LEAD') {
                $items[] = [
                    'symbol' => 'NIFTY',
                    'status' => 'WAIT',
                    'label'  => "Waiting for NIFTY {$row['label']} ({$row['bn']['dir']}) to match BN",
                ];
            }
        }

        if (!$matrix['core_flow_match']) {
            $items[] = [
                'symbol' => 'BOTH',
                'status' => 'WATCH',
                'label'  => 'Need at least 1 core flow match (Absorption / Top-10 Delta / Vol Expansion) to unlock DUAL LOCK.',
            ];
        }

        return array_slice($items, 0, 8);
    }

    /**
     * Full 09:15 → 15:30 IST 5-minute backtrack timeline (zero-repaint locked closed bars).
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
        $trapMap = $this->detectAllAnchorRetestTraps($date);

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
            if (isset($lockedMap[$hm])) {
                $rows[] = $lockedMap[$hm];
                continue;
            }

            $n = $calcBar($nfSwMap->get($hm), $nfSt->get($hm), $nfT8->get($hm), $nfOi->get($hm));
            $b = $calcBar($bnSwMap->get($hm), $bnSt->get($hm), $bnT8->get($hm), $bnOi->get($hm));
            $comb = round(($n['score'] + $b['score']) / 2, 1);
            $sameSign = ($n['score'] >= 0 && $b['score'] >= 0) || ($n['score'] <= 0 && $b['score'] <= 0);
            $state = 'NEUTRAL';
            if (abs($n['score']) >= 35 && abs($b['score']) >= 35 && !$sameSign) $state = 'CONFLICT_TRAP';
            elseif (abs($n['score']) >= self::DUAL_LOCK_THRESHOLD && abs($b['score']) >= self::DUAL_LOCK_BN_THRESHOLD && $sameSign) $state = 'DUAL_LOCKED';
            elseif (abs($n['score']) >= self::SINGLE_LEAD_THRESHOLD && ($sameSign || abs($b['score']) < 35)) $state = 'LEAD_LAG_NIFTY';
            elseif (abs($b['score']) >= self::SINGLE_LEAD_BN_THRESHOLD && ($sameSign || abs($n['score']) < 35)) $state = 'LEAD_LAG_BN';
            elseif (abs($comb) >= self::SATURATION_WATCH_THRESHOLD && $sameSign) $state = 'SATURATION_WATCH';

            $satPct = (int) min(100, round(max(abs($comb), max(abs($n['score']), abs($b['score'])) * 0.85)));
            $dir = $this->dirOf($comb, 15);
            if (isset($trapMap[$hm])) {
                $tr = $trapMap[$hm];
                $state = $tr['hidden'] ? 'ANCHOR_TRAP_HIDDEN' : 'ANCHOR_TRAP';
                $dir = $tr['dir'] === 'BULL' ? 'BULLISH' : 'BEARISH';
                $satPct = max($satPct, $tr['hidden'] ? 90 : 78);
            }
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

    private function detectAnchorRetestTrap(string $date, ?string $asOfTime = null): ?array
    {
        $all = $this->detectAllAnchorRetestTraps($date, $asOfTime);
        if (empty($all)) return null;
        ksort($all);
        return end($all);
    }

    /**
     * Causal (zero look-ahead) Anchor Retest Trap detector returning ALL traps for a date keyed by trigger time.
     * Finds institutional Anchor Bars (strong body + Δ spike), weak retrace, and delta-reload trigger near anchor extreme.
     */
    private function detectAllAnchorRetestTraps(string $date, ?string $asOfTime = null): array
    {
        $ofRows = collect();
        foreach (['order_flow_5m_candles', 'order_flow_5m_candles_history'] as $tbl) {
            if (!Schema::hasTable($tbl)) continue;
            $q = DB::table($tbl)->where('symbol', 'NIFTY')->where('trade_date', $date)->where('window_time', '>=', '09:15');
            if ($asOfTime) $q->where('window_time', '<=', $asOfTime);
            $r = $q->orderBy('window_time')->get();
            if ($r->isNotEmpty()) { $ofRows = $r; break; }
        }
        if ($ofRows->count() < 6) return [];

        $bars = [];
        foreach ($ofRows as $r) {
            $bars[] = [
                't'   => substr((string) $r->window_time, 0, 5),
                'o'   => (float) ($r->open_price ?? 0),
                'h'   => (float) ($r->high_price ?? 0),
                'l'   => (float) ($r->low_price ?? 0),
                'c'   => (float) ($r->close_price ?? 0),
                'vol' => (float) ($r->total_qty ?? 0),
                'd'   => (float) ($r->net_delta ?? 0),
            ];
        }

        $bnMap = [];
        $bnRows = DB::table('ohlc_5m_quotes')
            ->where('instrument_key', 'NSE_INDEX|Nifty Bank')
            ->whereBetween('ts_at', ["{$date} 09:15:00", "{$date} 15:30:00"])
            ->get(['ts_at', 'open', 'close']);
        foreach ($bnRows as $b) {
            $bnMap[substr((string) $b->ts_at, 11, 5)] = (float) $b->close - (float) $b->open;
        }

        $n = count($bars);
        $latestIdx = $n - 1;
        $found = [];

        for ($i = 0; $i < $n - 2; $i++) {
            $slice = array_slice($bars, 0, max(5, $i + 1));
            $absD = array_map(fn ($x) => abs($x['d']), $slice);
            sort($absD);
            $dSpikeMin = max(2500.0, $absD[(int) floor(count($absD) * 0.70)] ?? 2500.0);

            $a = $bars[$i];
            $rng = max(0.1, $a['h'] - $a['l']);
            $body = $a['c'] - $a['o'];
            $closePos = ($a['c'] - $a['l']) / $rng;

            $isBearAnchor = ($body <= -15.0 && $closePos <= 0.35 && $a['d'] <= -$dSpikeMin * 0.8);
            $isBullAnchor = ($body >= 15.0 && $closePos >= 0.65 && $a['d'] >= $dSpikeMin * 0.8);
            if (!$isBearAnchor && !$isBullAnchor) continue;

            $dir = $isBearAnchor ? 'BEAR' : 'BULL';
            $bnMove = $bnMap[$a['t']] ?? null;
            $bnSync = $bnMove !== null && ($isBearAnchor ? $bnMove <= -25 : $bnMove >= 25);

            $maxJ = min($n - 1, $i + 12);
            for ($j = $i + 2; $j <= $maxJ; $j++) {
                $b = $bars[$j];
                if ($isBearAnchor && $b['c'] > $a['h'] + 5.0) break;
                if ($isBullAnchor && $b['c'] < $a['l'] - 5.0) break;

                $nearExtreme = $isBearAnchor
                    ? ($b['h'] >= $a['h'] - 8.0 && $b['h'] <= $a['h'] + 8.0)
                    : ($b['l'] <= $a['l'] + 8.0 && $b['l'] >= $a['l'] - 8.0);
                if (!$nearExtreme) continue;

                $prevVol = ($bars[$j - 1]['vol'] + $bars[$j - 2]['vol'] + ($bars[$j - 3]['vol'] ?? $bars[$j - 2]['vol'])) / 3;
                $volSurge = $prevVol > 0 ? ($b['vol'] / $prevVol) : 0;
                $deltaReload = $isBearAnchor ? ($b['d'] <= -$dSpikeMin) : ($b['d'] >= $dSpikeMin);
                if (!$deltaReload || $volSurge < 1.35) continue;

                $hidden = $isBearAnchor ? ($b['c'] >= $b['o']) : ($b['c'] <= $b['o']);
                $slLevel = $isBearAnchor ? round($a['h'] + 8.0, 1) : round($a['l'] - 8.0, 1);
                $barsAgo = $latestIdx - $j;

                $found[$b['t']] = [
                    'anchor_time' => $a['t'],
                    'trig_time'   => $b['t'],
                    'dir'         => $dir,
                    'delta'       => round($b['d']),
                    'vol_x'       => round($volSurge, 2),
                    'hidden'      => $hidden,
                    'bn_sync'     => $bnSync,
                    'sl_level'    => $slLevel,
                    'bars_ago'    => $barsAgo,
                    'is_recent'   => $barsAgo <= 2,
                ];
                break;
            }
        }

        return $found;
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
