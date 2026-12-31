<?php

$data = json_decode(file_get_contents(__DIR__ . '/backtest_6m_results.json'), true);
$events = $data['events'];

function wilsonLower(int $wins, int $n, float $z = 1.96): float {
    if ($n === 0) return 0.0;
    $p = $wins / $n;
    $denom = 1 + ($z * $z) / $n;
    $center = $p + ($z * $z) / (2 * $n);
    $rad = $z * sqrt(($p * (1 - $p) + ($z * $z) / (4 * $n)) / $n);
    return max(0.0, ($center - $rad) / $denom) * 100.0;
}

function median(array $vals): float {
    if (empty($vals)) return 0.0;
    sort($vals);
    $c = count($vals);
    $m = intdiv($c, 2);
    return ($c % 2 === 0) ? ($vals[$m - 1] + $vals[$m]) / 2.0 : $vals[$m];
}

function summarize(array $rows): array {
    $n = count($rows);
    if ($n === 0) return ['n' => 0];
    $c1 = 0; $c2 = 0; $c3 = 0; $cl1 = 0; $cl2 = 0; $p20 = 0; $p30 = 0;
    $mfe6s = []; $mae6s = []; $streaks = [];
    foreach ($rows as $r) {
        if ($r['streak_close'] >= 1) $c1++;
        if ($r['streak_close'] >= 2) $c2++;
        if ($r['streak_close'] >= 3) $c3++;
        if ($r['streak_clean'] >= 1) $cl1++;
        if ($r['streak_clean'] >= 2) $cl2++;
        if ($r['mfe6'] >= 20.0) $p20++;
        if ($r['mfe6'] >= 30.0) $p30++;
        $mfe6s[] = $r['mfe6'];
        $mae6s[] = $r['mae6'];
        $streaks[] = $r['streak_close'];
    }
    return [
        'n' => $n,
        'c1_cnt' => $c1,
        'c1_pct' => round($c1 / $n * 100, 1),
        'c1_wilson' => round(wilsonLower($c1, $n), 1),
        'c2_cnt' => $c2,
        'c2_pct' => round($c2 / $n * 100, 1),
        'c2_wilson' => round(wilsonLower($c2, $n), 1),
        'c3_pct' => round($c3 / $n * 100, 1),
        'cl1_pct' => round($cl1 / $n * 100, 1),
        'cl2_pct' => round($cl2 / $n * 100, 1),
        'p20_pct' => round($p20 / $n * 100, 1),
        'p30_pct' => round($p30 / $n * 100, 1),
        'med_mfe6' => round(median($mfe6s), 1),
        'med_mae6' => round(median($mae6s), 1),
        'avg_streak' => round(array_sum($streaks) / $n, 2),
    ];
}

$scenarios = ['S1_STOCKS', 'S2_OPTIONS', 'S3_BOTH', 'S4_MATRIX_RAW', 'S4_MATRIX_VWAP'];

echo "=== 1. OVERALL SCENARIO SUMMARY (6 MONTHS: {$data['meta']['from']} to {$data['meta']['to']}) ===\n";
foreach ($scenarios as $sc) {
    $rows = array_values(array_filter($events, fn($e) => $e['scenario'] === $sc));
    $s = summarize($rows);
    echo sprintf(
        "%-15s | N=%4d | >=1C: %5.1f%% (W:%4.1f%%) | >=2C: %5.1f%% (W:%4.1f%%) | Clean>=1C: %5.1f%% | +20pts: %5.1f%% | +30pts: %5.1f%% | Med MFE/MAE: +%.1f / -%.1f\n",
        $sc, $s['n'], $s['c1_pct'], $s['c1_wilson'], $s['c2_pct'], $s['c2_wilson'],
        $s['cl1_pct'], $s['p20_pct'], $s['p30_pct'], $s['med_mfe6'], $s['med_mae6']
    );
}

echo "\n=== 2. TOP 10 TIME SLOTS BY SCENARIO (N >= 5, ranked by Wilson >=1C then >=2C) ===\n";
foreach ($scenarios as $sc) {
    $rows = array_values(array_filter($events, fn($e) => $e['scenario'] === $sc));
    $byTime = [];
    foreach ($rows as $r) $byTime[$r['time']][] = $r;
    $stats = [];
    foreach ($byTime as $t => $tRows) {
        if (count($tRows) < 5) continue;
        $st = summarize($tRows);
        $st['time'] = $t;
        $stats[] = $st;
    }
    usort($stats, fn($a, $b) => ($b['c1_wilson'] <=> $a['c1_wilson']) ?: ($b['c2_wilson'] <=> $a['c2_wilson']) ?: ($b['n'] <=> $a['n']));
    echo "\n--- $sc (Top 10 by >=1C Wilson, N>=5) ---\n";
    foreach (array_slice($stats, 0, 10) as $st) {
        echo sprintf(
            "  %s | N=%2d | >=1C: %2d/%2d (%5.1f%%, W:%4.1f%%) | >=2C: %2d/%2d (%5.1f%%) | +20pts:%5.1f%% +30pts:%5.1f%% | Med MFE/MAE: +%.1f/-%.1f\n",
            $st['time'], $st['n'], $st['c1_cnt'], $st['n'], $st['c1_pct'], $st['c1_wilson'],
            $st['c2_cnt'], $st['n'], $st['c2_pct'], $st['p20_pct'], $st['p30_pct'], $st['med_mfe6'], $st['med_mae6']
        );
    }
}

echo "\n=== 3. 30-MINUTE SESSION BUCKETS BY SCENARIO ===\n";
function bucket30(string $t): string {
    if ($t <= '09:40') return '09:15-09:40 (Open)';
    if ($t <= '10:10') return '09:45-10:10 (Morn1)';
    if ($t <= '10:40') return '10:15-10:40 (Morn2)';
    if ($t <= '11:10') return '10:45-11:10 (Morn3)';
    if ($t <= '12:10') return '11:15-12:10 (Mid1)';
    if ($t <= '13:15') return '12:15-13:15 (Mid2)';
    if ($t <= '14:15') return '13:20-14:15 (Aft1)';
    return '14:20-15:15 (Close)';
}
foreach (['S1_STOCKS', 'S2_OPTIONS', 'S3_BOTH', 'S4_MATRIX_VWAP'] as $sc) {
    $rows = array_values(array_filter($events, fn($e) => $e['scenario'] === $sc));
    $byB = [];
    foreach ($rows as $r) $byB[bucket30($r['time'])][] = $r;
    echo "\n--- $sc ---\n";
    foreach ($byB as $bName => $bRows) {
        $st = summarize($bRows);
        echo sprintf(
            "  %-20s | N=%3d | >=1C: %5.1f%% (W:%4.1f%%) | >=2C: %5.1f%% | +20pts:%5.1f%% +30pts:%5.1f%% | Med MFE/MAE: +%.1f/-%.1f\n",
            $bName, $st['n'], $st['c1_pct'], $st['c1_wilson'], $st['c2_pct'],
            $st['p20_pct'], $st['p30_pct'], $st['med_mfe6'], $st['med_mae6']
        );
    }
}

echo "\n=== 4. RESEARCH FILTER LIFT (ALL DAY) ===\n";
foreach (['S1_STOCKS', 'S2_OPTIONS', 'S3_BOTH', 'S4_MATRIX_RAW', 'S4_MATRIX_VWAP'] as $sc) {
    $base = array_values(array_filter($events, fn($e) => $e['scenario'] === $sc));
    $fresh = array_values(array_filter($base, fn($e) => $e['fresh'] === 1));
    $body  = array_values(array_filter($base, fn($e) => $e['body_ok'] === 1));
    $bothF = array_values(array_filter($base, fn($e) => $e['fresh'] === 1 && $e['body_ok'] === 1));
    echo "\n--- $sc ---\n";
    foreach (['Baseline' => $base, '+FreshImpulse(<70->80)' => $fresh, '+StrongBody(>=65%)' => $body, '+Fresh+StrongBody' => $bothF] as $lbl => $sub) {
        $st = summarize($sub);
        if ($st['n'] === 0) continue;
        echo sprintf(
            "  %-24s | N=%4d | >=1C: %5.1f%% (W:%4.1f%%) | >=2C: %5.1f%% | +20pts:%5.1f%% +30pts:%5.1f%% | Med MFE/MAE: +%.1f/-%.1f\n",
            $lbl, $st['n'], $st['c1_pct'], $st['c1_wilson'], $st['c2_pct'],
            $st['p20_pct'], $st['p30_pct'], $st['med_mfe6'], $st['med_mae6']
        );
    }
}

echo "\n=== 5. WALK-FORWARD CHECK ON TOP S3_BOTH & S4_MATRIX_VWAP WINDOWS (Jun-Sep vs Oct-Dec) ===\n";
foreach (['S3_BOTH', 'S4_MATRIX_VWAP'] as $sc) {
    $rows = array_values(array_filter($events, fn($e) => $e['scenario'] === $sc));
    $inSample = array_values(array_filter($rows, fn($e) => $e['date'] <= '2026-09-30'));
    $outSample = array_values(array_filter($rows, fn($e) => $e['date'] >= '2026-10-01'));
    $sIn = summarize($inSample);
    $sOut = summarize($outSample);
    echo sprintf(
        "  %-15s | Jun-Sep N=%3d: >=1C=%5.1f%% >=2C=%5.1f%% +30=%5.1f%% | Oct-Dec N=%3d: >=1C=%5.1f%% >=2C=%5.1f%% +30=%5.1f%%\n",
        $sc, $sIn['n'], $sIn['c1_pct'], $sIn['c2_pct'], $sIn['p30_pct'],
        $sOut['n'], $sOut['c1_pct'], $sOut['c2_pct'], $sOut['p30_pct']
    );
}
