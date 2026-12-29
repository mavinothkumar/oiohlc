<?php

namespace App\Console\Commands;

use App\Models\AlertDailyScorecard;
use App\Models\AlertTuningFinding;
use App\Models\UnifiedAlertLog;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AlertDailyAuditCommand extends Command
{
    protected $signature = 'alerts:daily-audit
        {--date= : Single trade date (YYYY-MM-DD, defaults to today IST)}
        {--all : Audit all dates present in unified_alert_logs}
        {--summary : Print cumulative multi-day leaderboard after auditing}';

    protected $description = 'Score all unified_alert_logs (plus cross-source combos) against forward NIFTY 1m spot moves and store daily scorecards & tuning findings.';

    public function handle(): int
    {
        if ($this->option('all')) {
            $dates = UnifiedAlertLog::query()
                ->selectRaw('DISTINCT trade_date')
                ->orderBy('trade_date')
                ->pluck('trade_date')
                ->map(fn ($d) => Carbon::parse($d)->toDateString())
                ->all();
        } else {
            $dates = [
                $this->option('date')
                    ? Carbon::parse((string) $this->option('date'), 'Asia/Kolkata')->toDateString()
                    : Carbon::now('Asia/Kolkata')->toDateString(),
            ];
        }

        if (empty($dates)) {
            $this->warn('No dates found in unified_alert_logs.');
            return self::SUCCESS;
        }

        foreach ($dates as $date) {
            $this->auditDate($date);
        }

        if ($this->option('summary') || count($dates) > 1) {
            $this->printLeaderboard();
        }

        return self::SUCCESS;
    }

    private function auditDate(string $date): void
    {
        $bars = $this->loadSpot1mBars($date);
        $times = array_keys($bars);
        sort($times);
        $timeIdx = array_flip($times);
        $barCount = count($times);

        $alerts = UnifiedAlertLog::where('trade_date', $date)
            ->orderBy('bar_time')
            ->orderBy('id')
            ->get();

        if ($alerts->isEmpty()) {
            $this->line("[{$date}] 0 alerts in unified_alert_logs.");
            return;
        }

        $scoreAt = function (?string $hm, string $dir) use ($bars, $times, $timeIdx, $barCount): array {
            $dSign = $dir === 'BULLISH' ? 1 : ($dir === 'BEARISH' ? -1 : 0);
            if (!$hm || $dSign === 0 || $barCount === 0) {
                return ['f5' => null, 'f15' => null, 'f30' => null, 'mfe30' => null, 'mae30' => null];
            }
            $idx = $timeIdx[$hm] ?? null;
            if ($idx === null) {
                foreach ($times as $i => $t) {
                    if ($t >= $hm) {
                        $idx = $i;
                        break;
                    }
                }
            }
            if ($idx === null) {
                return ['f5' => null, 'f15' => null, 'f30' => null, 'mfe30' => null, 'mae30' => null];
            }
            $entry = $bars[$times[$idx]]['c'];
            $f5 = ($idx + 5 < $barCount) ? $dSign * ($bars[$times[$idx + 5]]['c'] - $entry) : null;
            $f15 = ($idx + 15 < $barCount) ? $dSign * ($bars[$times[$idx + 15]]['c'] - $entry) : null;
            $f30 = ($idx + 30 < $barCount) ? $dSign * ($bars[$times[$idx + 30]]['c'] - $entry) : null;
            $mfe30 = null;
            $mae30 = null;
            $end = min($barCount - 1, $idx + 30);
            if ($end > $idx) {
                $best = -99999.0;
                $worst = 99999.0;
                for ($k = $idx + 1; $k <= $end; $k++) {
                    $fav = $dSign > 0 ? ($bars[$times[$k]]['h'] - $entry) : ($entry - $bars[$times[$k]]['l']);
                    $adv = $dSign > 0 ? ($bars[$times[$k]]['l'] - $entry) : ($entry - $bars[$times[$k]]['h']);
                    if ($fav > $best) $best = $fav;
                    if ($adv < $worst) $worst = $adv;
                }
                $mfe30 = $best;
                $mae30 = $worst;
            }
            return compact('f5', 'f15', 'f30', 'mfe30', 'mae30');
        };

        $toMin = function (?string $hm): ?int {
            if (!$hm || !preg_match('/^(\d{2}):(\d{2})$/', $hm, $m)) {
                return null;
            }
            return ((int) $m[1]) * 60 + (int) $m[2];
        };

        $extractHm = function (UnifiedAlertLog $a): ?string {
            if (!empty($a->bar_time) && preg_match('/(\d{2}:\d{2})/', (string) $a->bar_time, $m)) {
                return $m[1];
            }
            return $a->triggered_at ? $a->triggered_at->format('H:i') : null;
        };

        $buckets = [];
        $offHoursBySource = [];
        $dirEvents = [];

        foreach ($alerts as $a) {
            $src = (string) $a->source;
            $typ = (string) $a->alert_type;
            $dir = (string) ($a->direction ?: 'NEUTRAL');
            $hm = $extractHm($a);

            if ($hm && ($hm < '09:15' || $hm > '15:40')) {
                $offHoursBySource["{$src}|{$typ}"][] = $hm;
            }

            $res = $scoreAt($hm, $dir);
            $key = "0|{$src}|{$typ}|{$dir}";
            $this->accumulate($buckets, $key, $src, $typ, $dir, false, $hm, $res);

            if ($hm && in_array($dir, ['BULLISH', 'BEARISH'], true) && $hm >= '09:15' && $hm <= '15:30') {
                $dirEvents[] = ['src' => $src, 'typ' => $typ, 'dir' => $dir, 'hm' => $hm, 'min' => $toMin($hm)];
            }
        }

        // Cross-source combo detection (2 distinct sources firing same direction within 5 minutes, deduped per 10m window)
        $seenCombo = [];
        $evCount = count($dirEvents);
        for ($i = 0; $i < $evCount; $i++) {
            for ($j = $i + 1; $j < $evCount; $j++) {
                $e1 = $dirEvents[$i];
                $e2 = $dirEvents[$j];
                if ($e2['min'] - $e1['min'] > 5) {
                    break;
                }
                if ($e1['dir'] !== $e2['dir'] || $e1['src'] === $e2['src']) {
                    continue;
                }
                $pair = [$e1['src'], $e2['src']];
                sort($pair);
                $comboName = $pair[0] . '+' . $pair[1];
                $win10 = intdiv($e2['min'], 10);
                $ck = "{$comboName}|{$e1['dir']}|{$win10}";
                if (isset($seenCombo[$ck])) {
                    continue;
                }
                $seenCombo[$ck] = true;
                $res = $scoreAt($e2['hm'], $e2['dir']);
                $this->accumulate($buckets, "1|COMBO|{$comboName}|{$e2['dir']}", 'COMBO', $comboName, $e2['dir'], true, $e2['hm'], $res);
            }
        }

        $scorecardCount = 0;
        $findingsCount = 0;

        foreach ($buckets as $b) {
            $wr5 = $b['n5'] > 0 ? round($b['w5'] / $b['n5'] * 100, 1) : null;
            $wr15 = $b['n15'] > 0 ? round($b['w15'] / $b['n15'] * 100, 1) : null;
            $wr30 = $b['n30'] > 0 ? round($b['w30'] / $b['n30'] * 100, 1) : null;
            $avg5 = $b['n5'] > 0 ? round($b['s5'] / $b['n5'], 2) : null;
            $avg15 = $b['n15'] > 0 ? round($b['s15'] / $b['n15'], 2) : null;
            $avg30 = $b['n30'] > 0 ? round($b['s30'] / $b['n30'], 2) : null;
            $avgMfe = $b['nmfe'] > 0 ? round($b['smfe'] / $b['nmfe'], 2) : null;
            $avgMae = $b['nmfe'] > 0 ? round($b['smae'] / $b['nmfe'], 2) : null;

            $verdict = $this->classifyVerdict($b['dir'], $b['total'], $b['n30'], $wr15, $wr30, $avg30);

            AlertDailyScorecard::updateOrCreate(
                [
                    'trade_date' => $date,
                    'symbol' => 'NIFTY',
                    'source' => $b['src'],
                    'alert_type' => $b['typ'],
                    'direction' => $b['dir'],
                    'is_combo' => $b['is_combo'],
                ],
                [
                    'total_count' => $b['total'],
                    'scored_count' => $b['nmfe'],
                    'win_5m' => $b['w5'],
                    'n_5m' => $b['n5'],
                    'wr_5m' => $wr5,
                    'avg_5m' => $avg5,
                    'win_15m' => $b['w15'],
                    'n_15m' => $b['n15'],
                    'wr_15m' => $wr15,
                    'avg_15m' => $avg15,
                    'win_30m' => $b['w30'],
                    'n_30m' => $b['n30'],
                    'wr_30m' => $wr30,
                    'avg_30m' => $avg30,
                    'avg_mfe_30m' => $avgMfe,
                    'avg_mae_30m' => $avgMae,
                    'hit_20p_count' => $b['h20'],
                    'verdict' => $verdict,
                    'sample_times' => array_slice($b['samples'], 0, 5),
                ]
            );
            $scorecardCount++;

            // Auto-record notable daily findings (idempotent; preserves any manual status edits)
            if ($verdict === 'PRUNE_CANDIDATE' && $b['n30'] >= 5) {
                $findingsCount += $this->recordFinding(
                    "PRUNE:{$date}:{$b['src']}:{$b['typ']}:{$b['dir']}",
                    $date, $b['src'], $b['typ'], 'PRUNE', 'HIGH',
                    "{$b['src']} {$b['typ']} ({$b['dir']}) underperformed ({$wr30}% @30m, {$avg30}p)",
                    "Count={$b['total']}, WR15={$wr15}%, WR30={$wr30}%, Avg30={$avg30}p, MFE={$avgMfe}p, MAE={$avgMae}p.",
                    'Watch 3-5 days; if WR30 stays <35%, tighten threshold or remove alert.',
                    ['wr_30m' => $wr30, 'avg_30m' => $avg30, 'count' => $b['total'], 'mae_30m' => $avgMae]
                );
            } elseif ($verdict === 'NOISE_NEUTRAL' && $b['total'] >= 30) {
                $findingsCount += $this->recordFinding(
                    "NOISE:{$date}:{$b['src']}:{$b['typ']}",
                    $date, $b['src'], $b['typ'], 'TUNE', 'MEDIUM',
                    "{$b['src']} {$b['typ']} flooded Alert History ({$b['total']} neutral rows)",
                    "Neutral telemetry accounted for {$b['total']} rows on {$date}.",
                    'Separate neutral telemetry from directional alerts or throttle logging frequency.',
                    ['count' => $b['total']]
                );
            } elseif ($b['is_combo'] && $b['n30'] >= 2 && ($wr30 ?? 0) >= 80 && ($avg30 ?? 0) >= 20) {
                $findingsCount += $this->recordFinding(
                    "COMBO:{$date}:{$b['typ']}:{$b['dir']}",
                    $date, 'COMBO', $b['typ'], 'COMBO_EDGE', 'HIGH',
                    "Combo {$b['typ']} ({$b['dir']}) hit {$wr30}% WR (+{$avg30}p @30m)",
                    "Cross-source confluence within 5m: n={$b['n30']}, MFE={$avgMfe}p, MAE={$avgMae}p.",
                    'Track across multi-day leaderboard; promote to high-confidence signal if consistent.',
                    ['wr_30m' => $wr30, 'avg_30m' => $avg30, 'n' => $b['n30'], 'mfe_30m' => $avgMfe, 'mae_30m' => $avgMae]
                );
            }
        }

        // Flag any post-market / pre-market timestamp leaks
        foreach ($offHoursBySource as $key => $hms) {
            [$src, $typ] = explode('|', $key, 2);
            $uniq = array_values(array_unique($hms));
            $findingsCount += $this->recordFinding(
                "OFFHOURS:{$date}:{$src}:{$typ}",
                $date, $src, $typ, 'BUG', 'MEDIUM',
                "Off-hours alert leak: {$src} {$typ} logged at " . implode(', ', array_slice($uniq, 0, 5)),
                count($hms) . ' rows recorded outside 09:15–15:40 IST on ' . $date . '.',
                'Add strict market-hours guard (09:15–15:30 IST) before calling UnifiedAlertLog::record().',
                ['times' => $uniq, 'count' => count($hms)]
            );
        }

        $this->info("[{$date}] Audited {$alerts->count()} alerts → {$scorecardCount} scorecards saved, {$findingsCount} new findings logged.");
    }

    private function accumulate(array &$buckets, string $key, string $src, string $typ, string $dir, bool $isCombo, ?string $hm, array $res): void
    {
        if (!isset($buckets[$key])) {
            $buckets[$key] = [
                'src' => $src, 'typ' => $typ, 'dir' => $dir, 'is_combo' => $isCombo,
                'total' => 0, 'w5' => 0, 'n5' => 0, 's5' => 0.0,
                'w15' => 0, 'n15' => 0, 's15' => 0.0,
                'w30' => 0, 'n30' => 0, 's30' => 0.0,
                'nmfe' => 0, 'smfe' => 0.0, 'smae' => 0.0, 'h20' => 0,
                'samples' => [],
            ];
        }
        $b = &$buckets[$key];
        $b['total']++;
        if ($res['f5'] !== null) { $b['n5']++; $b['s5'] += $res['f5']; if ($res['f5'] > 0) $b['w5']++; }
        if ($res['f15'] !== null) { $b['n15']++; $b['s15'] += $res['f15']; if ($res['f15'] > 0) $b['w15']++; }
        if ($res['f30'] !== null) { $b['n30']++; $b['s30'] += $res['f30']; if ($res['f30'] > 0) $b['w30']++; }
        if ($res['mfe30'] !== null) {
            $b['nmfe']++;
            $b['smfe'] += $res['mfe30'];
            $b['smae'] += $res['mae30'];
            if ($res['mfe30'] >= 20.0) $b['h20']++;
        }
        if ($hm && count($b['samples']) < 5) {
            $b['samples'][] = $res['f30'] !== null ? sprintf('%s:%+.1f', $hm, $res['f30']) : $hm;
        }
    }

    private function classifyVerdict(string $dir, int $total, int $n30, ?float $wr15, ?float $wr30, ?float $avg30): string
    {
        if ($dir === 'NEUTRAL') {
            return $total >= 20 ? 'NOISE_NEUTRAL' : 'MONITOR';
        }
        if ($n30 < 2) {
            return 'LOW_SAMPLE';
        }
        if ($wr30 !== null && $wr30 >= 75 && ($avg30 ?? 0) >= 15) {
            return 'PROMOTE';
        }
        if ($wr30 !== null && $wr30 >= 60 && ($avg30 ?? 0) >= 5) {
            return 'KEEP';
        }
        if ($wr30 !== null && $wr30 <= 35 && ($avg30 ?? 0) <= -5 && $n30 >= 5) {
            return 'PRUNE_CANDIDATE';
        }
        if ($wr15 !== null && $wr15 < 50 && ($wr30 ?? 50) < 50) {
            return 'TUNE';
        }
        return 'MONITOR';
    }

    private function recordFinding(
        string $key,
        string $date,
        string $src,
        string $typ,
        string $category,
        string $severity,
        string $title,
        string $evidence,
        string $action,
        array $metrics
    ): int {
        $existing = AlertTuningFinding::where('finding_key', $key)->first();
        if ($existing) {
            return 0;
        }
        AlertTuningFinding::create([
            'finding_key' => $key,
            'trade_date' => $date,
            'symbol' => 'NIFTY',
            'source' => $src,
            'alert_type' => $typ,
            'category' => $category,
            'status' => 'OPEN',
            'severity' => $severity,
            'title' => substr($title, 0, 255),
            'evidence' => $evidence,
            'proposed_action' => $action,
            'metrics_json' => $metrics,
        ]);
        return 1;
    }

    private function loadSpot1mBars(string $date): array
    {
        $bars = [];
        foreach (['ohlc_quotes', 'ohlc_quotes_history'] as $tbl) {
            $rows = DB::table($tbl)
                ->selectRaw('TIME(ts_at) as t, open, high, low, close')
                ->where('instrument_key', 'NSE_INDEX|Nifty 50')
                ->where('instrument_type', 'INDEX')
                ->where('ts_at', '>=', "{$date} 09:15:00")
                ->where('ts_at', '<=', "{$date} 15:40:00")
                ->orderBy('ts_at', 'asc')
                ->get();
            if ($rows->isNotEmpty()) {
                foreach ($rows as $r) {
                    $hm = substr((string) $r->t, 0, 5);
                    if (!isset($bars[$hm])) {
                        $bars[$hm] = ['o' => (float) $r->open, 'h' => (float) $r->high, 'l' => (float) $r->low, 'c' => (float) $r->close];
                    }
                }
                break;
            }
        }
        return $bars;
    }

    private function printLeaderboard(): void
    {
        $rows = DB::table('alert_daily_scorecards')
            ->where('direction', '!=', 'NEUTRAL')
            ->selectRaw('
                is_combo, source, alert_type, direction,
                COUNT(DISTINCT trade_date) as days,
                SUM(total_count) as total,
                SUM(n_30m) as n30,
                SUM(win_30m) as w30,
                ROUND(SUM(win_30m) * 100.0 / NULLIF(SUM(n_30m), 0), 1) as wr30,
                ROUND(SUM(COALESCE(avg_30m, 0) * n_30m) / NULLIF(SUM(n_30m), 0), 1) as avg30,
                SUM(hit_20p_count) as h20
            ')
            ->groupBy('is_combo', 'source', 'alert_type', 'direction')
            ->havingRaw('SUM(n_30m) >= 2')
            ->orderByDesc('wr30')
            ->orderByDesc('avg30')
            ->limit(25)
            ->get();

        $this->newLine();
        $this->info('=== MULTI-DAY CUMULATIVE LEADERBOARD (SINGLE + COMBO, n30 >= 2) ===');
        $headers = ['Type', 'Source / Combo', 'Alert Type', 'Dir', 'Days', 'n30', 'WR30%', 'Avg30p', '>=20p'];
        $table = [];
        foreach ($rows as $r) {
            $table[] = [
                $r->is_combo ? 'COMBO' : 'SINGLE',
                $r->source,
                substr($r->alert_type, 0, 36),
                $r->direction,
                $r->days,
                $r->n30,
                $r->wr30 . '%',
                ($r->avg30 >= 0 ? '+' : '') . $r->avg30,
                $r->h20,
            ];
        }
        $this->table($headers, $table);
    }
}
