<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;

class Oi2CandleResearchController extends Controller
{
    public function index(): View
    {
        $path1y = storage_path('app/research/oi_2candle_patterns_1y.json');
        $path1m = storage_path('app/research/oi_2candle_patterns_1m.json');
        $path = file_exists($path1y) ? $path1y : $path1m;
        $payload = file_exists($path)
            ? (json_decode((string) file_get_contents($path), true) ?: [])
            : [];

        $path1c = storage_path('app/research/oi_1candle_stk_opt_1y.json');
        $payload1c = file_exists($path1c)
            ? (json_decode((string) file_get_contents($path1c), true) ?: [])
            : [];

        $meta = $payload['meta'] ?? [
            'from_date'     => '2025-12-01',
            'to_date'       => '2026-12-03',
            'days_count'    => 234,
            'generated_at'  => null,
            'total_records' => 0,
        ];

        return view('research.oi-2candle-research', [
            'meta'       => $meta,
            'records'    => $payload['records'] ?? [],
            'records1c'  => $payload1c['records'] ?? [],
            'meta1c'     => $payload1c['meta'] ?? ['total_records' => 0],
        ]);
    }
}
