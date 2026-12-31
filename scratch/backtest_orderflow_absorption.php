<?php

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

$dates = DB::table('order_flow_traded_volumes')
    ->where('symbol', 'NIFTY')
    ->distinct()
    ->orderBy('trade_date')
    ->pluck('trade_date')
    ->toArray();

echo "Loaded " . count($dates) . " days with 30-Depth Order Flow\n";

$buckets = [];
$rows = DB::table('order_flow_traded_volumes')
    ->where('symbol', 'NIFTY')
    ->select('trade_date', 'trade_time', 'side', 'quantity')
    ->get();

foreach ($rows as $r) {
    $hm = substr($r->trade_time, 0, 5);
    $mins = ((int)substr($hm, 0, 2)) * 60 + ((int)substr($hm, 3, 2));
    $bMins = (int)(floor($mins / 5) * 5);
    $bTime = sprintf('%02d:%02d', intdiv($bMins, 60), $bMins % 60);
    if (!isset($buckets[$r->trade_date][$bTime])) {
        $buckets[$r->trade_date][$bTime] = ['buy' => 0.0, 'sell' => 0.0, 'trd' => 0];
    }
    if (in_array(strtoupper($r->side), ['BUY', 'ASK'], true)) $buckets[$r->trade_date][$bTime]['buy'] += (float)$r->quantity;
    else $buckets[$r->trade_date][$bTime]['sell'] += (float)$r->quantity;
    $buckets[$r->trade_date][$bTime]['trd']++;
}

$events = [];

foreach ($dates as $date) {
    // Load 5m Nifty spot candles
    $candles = DB::table('ohlc_5m_quotes')
        ->where('instrument_key', 'NSE_INDEX|Nifty 50')
        ->whereBetween('ts_at', ["$date 09:15:00", "$date 15:25:00"])
        ->orderBy('ts_at')
        ->get()
        ->map(fn($c) => [
            'time'  => substr($c->ts_at, 11, 5),
            'open'  => (float)$c->open,
            'high'  => (float)$c->high,
            'low'   => (float)$c->low,
            'close' => (float)$c->close,
        ])
        ->values()
        ->toArray();

    $nC = count($candles);
    for ($i = 0; $i < $nC - 1; $i++) {
        $c = $candles[$i];
        $t = $c['time'];
        if ($t < '09:15' || $t > '15:15') continue;
        $of = $buckets[$date][$t] ?? null;
        if (!$of) continue;

        $buy = $of['buy'];
        $sell = $of['sell'];
        $tot = $buy + $sell;
        if ($tot < 10000) continue; // skip tiny illiquid buckets

        $buyRatio = $sell > 0 ? ($buy / $sell) : ($buy > 0 ? 10.0 : 1.0);
        $sellRatio = $buy > 0 ? ($sell / $buy) : ($sell > 0 ? 10.0 : 1.0);
        $priceChg = $c['close'] - $c['open'];

        $pattern = null;
        $tradeDir = null;

        if ($buyRatio >= 2.0) {
            if ($priceChg > 2.0) {
                $pattern = $buyRatio >= 3.0 ? 'BULL_EXP_3X' : 'BULL_EXP_2X';
                $tradeDir = 'BULL';
            } elseif ($priceChg < -2.0) {
                $pattern = $buyRatio >= 3.0 ? 'BEAR_ABSORB_3X' : 'BEAR_ABSORB_2X';
                $tradeDir = 'BEAR'; // Passive Asks absorbing buyers -> expect BEAR
            }
        } elseif ($sellRatio >= 2.0) {
            if ($priceChg < -2.0) {
                $pattern = $sellRatio >= 3.0 ? 'BEAR_EXP_3X' : 'BEAR_EXP_2X';
                $tradeDir = 'BEAR';
            } elseif ($priceChg > 2.0) {
                $pattern = $sellRatio >= 3.0 ? 'BULL_ABSORB_3X' : 'BULL_ABSORB_2X';
                $tradeDir = 'BULL'; // Passive Bids absorbing sellers -> expect BULL
            }
        }

        if (!$pattern) continue;

        $entry = $c['close'];
        $isBull = ($tradeDir === 'BULL');
        $streak = 0;
        for ($k = $i + 1; $k < $nC; $k++) {
            $nk = $candles[$k];
            $ok = $isBull ? ($nk['close'] > $entry) : ($nk['close'] < $entry);
            if (!$ok) break;
            $streak++;
        }

        $mfe6 = 0.0; $mae6 = 0.0;
        for ($k = $i + 1; $k < min($nC, $i + 7); $k++) {
            $nk = $candles[$k];
            $fav = $isBull ? ($nk['high'] - $entry) : ($entry - $nk['low']);
            $adv = $isBull ? ($entry - $nk['low']) : ($nk['high'] - $entry);
            if ($fav > $mfe6) $mfe6 = $fav;
            if ($adv > $mae6) $mae6 = $adv;
        }

        $events[] = [
            'pattern' => $pattern,
            'group'   => str_contains($pattern, 'EXP') ? (str_starts_with($pattern, 'BULL') ? 'BULL_EXPANSION' : 'BEAR_EXPANSION')
                                                       : (str_starts_with($pattern, 'BULL') ? 'BULL_ABSORPTION' : 'BEAR_ABSORPTION'),
            'vol'     => $tot,
            'streak'  => $streak,
            'mfe6'    => $mfe6,
            'mae6'    => $mae6,
        ];
    }
}

function summarize(array $rows): void {
    $n = count($rows);
    if (!$n) { echo "N=0\n"; return; }
    $c1 = 0; $c2 = 0; $p20 = 0; $p30 = 0; $mfes = []; $maes = [];
    foreach ($rows as $r) {
        if ($r['streak'] >= 1) $c1++;
        if ($r['streak'] >= 2) $c2++;
        if ($r['mfe6'] >= 20) $p20++;
        if ($r['mfe6'] >= 30) $p30++;
        $mfes[] = $r['mfe6']; $maes[] = $r['mae6'];
    }
    sort($mfes); sort($maes);
    $mfe = $mfes[intdiv($n, 2)]; $mae = $maes[intdiv($n, 2)];
    echo sprintf(
        "N=%3d | >=1C: %5.1f%% | >=2C: %5.1f%% | +20pts: %5.1f%% | +30pts: %5.1f%% | Med MFE/MAE: +%.1f/-%.1f\n",
        $n, $c1/$n*100, $c2/$n*100, $p20/$n*100, $p30/$n*100, $mfe, $mae
    );
}

echo "\n=== BY PATTERN GROUP (21 DAYS, VOL >= 10K) ===\n";
foreach (['BULL_EXPANSION', 'BEAR_EXPANSION', 'BULL_ABSORPTION', 'BEAR_ABSORPTION'] as $g) {
    $sub = array_values(array_filter($events, fn($e) => $e['group'] === $g));
    echo sprintf("%-18s | ", $g);
    summarize($sub);
}

echo "\n=== HIGH VOLUME (>= 50K) + >=3X DOMINANCE ===\n";
foreach (['BULL_EXP_3X', 'BEAR_EXP_3X', 'BULL_ABSORB_3X', 'BEAR_ABSORB_3X'] as $p) {
    $sub = array_values(array_filter($events, fn($e) => $e['pattern'] === $p && $e['vol'] >= 50000));
    echo sprintf("%-18s | ", $p);
    summarize($sub);
}
