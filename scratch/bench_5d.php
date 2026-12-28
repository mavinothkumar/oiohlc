<?php

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\NiftyWeightageMonitorController;
use App\Http\Controllers\OptionsBreadthMonitorController;

$t0 = microtime(true);
$sc = app(NiftyWeightageMonitorController::class);
$oc = app(OptionsBreadthMonitorController::class);

$dates = DB::table('nse_working_days')
    ->whereBetween('working_date', ['2026-11-25', '2026-12-03'])
    ->orderBy('working_date')
    ->pluck('working_date')
    ->toArray();

foreach ($dates as $d) {
    $t1 = microtime(true);
    $s = $sc->getData(new Request(['date' => $d]))->getData(true);
    $o = $oc->getData(new Request(['date' => $d, 'range' => 5, 'basket_mode' => 'dynamic']))->getData(true);
    $stkCnt = count($s['breadth_by_time'] ?? []);
    $optCnt = count($o['breadth_by_time'] ?? []);
    echo sprintf("%s: stk=%d opt=%d (%.2fs)\n", $d, $stkCnt, $optCnt, microtime(true) - $t1);
}
echo sprintf("Total for %d days: %.2fs\n", count($dates), microtime(true) - $t0);
