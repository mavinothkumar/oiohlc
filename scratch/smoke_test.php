<?php
require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$res = $kernel->handle(Illuminate\Http\Request::create('/time-slot-probability', 'GET'));
echo 'HTTP ' . $res->getStatusCode() . ' | Len=' . strlen($res->getContent()) . PHP_EOL;
