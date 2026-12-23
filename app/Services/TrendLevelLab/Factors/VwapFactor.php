<?php

namespace App\Services\TrendLevelLab\Factors;

class VwapFactor implements TrendLevelFactorInterface
{
    public function evaluate(array $context): array
    {
        $candle = $context['candle'] ?? [];
        $vwap = $context['vwap'] ?? null;
        $close = isset($candle['close']) ? (float) $candle['close'] : null;

        if ($vwap === null || $vwap <= 0 || $close === null) {
            return [
                'columns' => [
                    'vwap_price' => null,
                    'vwap_side' => 'unknown',
                ],
                'features' => [
                    'available' => false,
                ],
            ];
        }

        $diff = round($close - $vwap, 2);
        $side = $diff >= 0 ? 'above' : 'below';

        return [
            'columns' => [
                'vwap_price' => round($vwap, 2),
                'vwap_side' => $side,
            ],
            'features' => [
                'available' => true,
                'price' => round($close, 2),
                'vwap' => round($vwap, 2),
                'distance_pts' => $diff,
                'distance_pct' => round(($diff / $vwap) * 100, 3),
                'side' => $side,
            ],
        ];
    }
}
