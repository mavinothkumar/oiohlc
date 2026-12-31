<?php

$data = json_decode(file_get_contents(__DIR__ . '/../storage/app/private/backtest/time_slot_6m_results.json'), true);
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

function stats(array $rows): array {
    $n = count($rows);
    if ($n === 0) return ['n' => 0, 'c1' => 0, 'c1_pct' => 0, 'wilson' => 0, 'c2_pct' => 0, 'p20' => 0, 'p30' => 0, 'mfe' => 0, 'mae' => 0];
    $c1 = 0; $c2 = 0; $p20 = 0; $p30 = 0; $mfes = []; $maes = [];
    foreach ($rows as $r) {
        if ($r['streak_close'] >= 1) $c1++;
        if ($r['streak_close'] >= 2) $c2++;
        if ($r['mfe6'] >= 20) $p20++;
        if ($r['mfe6'] >= 30) $p30++;
        $mfes[] = $r['mfe6'];
        $maes[] = $r['mae6'];
    }
    return [
        'n' => $n,
        'c1' => $c1,
        'c1_pct' => round($c1 / $n * 100, 1),
        'wilson' => round(wilsonLower($c1, $n), 1),
        'c2_pct' => round($c2 / $n * 100, 1),
        'p20' => round($p20 / $n * 100, 1),
        'p30' => round($p30 / $n * 100, 1),
        'mfe' => round(median($mfes), 1),
        'mae' => round(median($maes), 1),
    ];
}

$scenarios = ['S1_STOCKS', 'S2_OPTIONS', 'S3_BOTH', 'S4_MATRIX_VWAP'];
$dirs = ['ALL', 'BULL', 'BEAR'];

$candidates = [];

foreach ($scenarios as $sc) {
    foreach ($dirs as $dir) {
        $rows = array_values(array_filter($events, fn($e) => $e['scenario'] === $sc && ($dir === 'ALL' || $e['dir'] === $dir)));
        $byTime = [];
        foreach ($rows as $r) $byTime[$r['time']][] = $r;

        foreach ($byTime as $t => $tRows) {
            if (count($tRows) < 6) continue;
            $all = stats($tRows);
            $in  = stats(array_values(array_filter($tRows, fn($e) => $e['date'] <= '2026-09-30')));
            $out = stats(array_values(array_filter($tRows, fn($e) => $e['date'] >= '2026-10-01')));

            // Walk-forward consistent: >= 60% overall, >= 50% in both halves (with N>=2 in each half)
            if ($all['c1_pct'] >= 62.0 && $in['n'] >= 2 && $out['n'] >= 2 && $in['c1_pct'] >= 50.0 && $out['c1_pct'] >= 55.0) {
                $candidates[] = [
                    'scen' => $sc,
                    'dir' => $dir,
                    'time' => $t,
                    'all' => $all,
                    'in' => $in,
                    'out' => $out,
                ];
            }
        }
    }
}

usort($candidates, fn($a, $b) => ($b['all']['wilson'] <=> $a['all']['wilson']) ?: ($b['all']['p30'] <=> $a['all']['p30']));

echo "=== WALK-FORWARD CONSISTENT SNIPER SLOTS (6M >=62%, Jun-Sep >=50%, Oct-Dec >=55%, N>=6) ===\n";
foreach (array_slice($candidates, 0, 25) as $c) {
    $a = $c['all']; $i = $c['in']; $o = $c['out'];
    echo sprintf(
        "%-14s | %-4s | %s | N=%2d (>=1C:%5.1f%% W:%4.1f%% >=2C:%5.1f%% +20:%5.1f%% +30:%5.1f%% MFE/MAE:+%.1f/-%.1f) | Jun-Sep:%2d/%2d(%.0f%%) | Oct-Dec:%2d/%2d(%.0f%%)\n",
        $c['scen'], $c['dir'], $c['time'],
        $a['n'], $a['c1_pct'], $a['wilson'], $a['c2_pct'], $a['p20'], $a['p30'], $a['mfe'], $a['mae'],
        $i['c1'], $i['n'], $i['c1_pct'],
        $o['c1'], $o['n'], $o['c1_pct']
    );
}
