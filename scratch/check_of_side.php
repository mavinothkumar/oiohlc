<?php
require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
echo json_encode(DB::table('order_flow_traded_volumes')->selectRaw('side, COUNT(*) as c, SUM(quantity) as q')->groupBy('side')->get(), JSON_PRETTY_PRINT);
