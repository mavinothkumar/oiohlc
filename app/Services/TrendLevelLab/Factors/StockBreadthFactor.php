<?php

namespace App\Services\TrendLevelLab\Factors;

class StockBreadthFactor implements TrendLevelFactorInterface
{
    public function evaluate(array $context): array
    {
        $stock = $context['stock_breadth'] ?? null;
        $threshold = (float) config('trend_level_lab.thresholds.stock_breadth_pct', 80.0);

        if (!$stock || !is_array($stock)) {
            return [
                'columns' => [
                    'stock_adv_pct' => null,
                    'stock_dec_pct' => null,
                    'strike_hit' => false,
                ],
                'features' => [
                    'available' => false,
                    'threshold' => $threshold,
                ],
            ];
        }

        $advPct = (float) ($stock['green_count_pct'] ?? $stock['up_weight'] ?? 0);
        $decPct = (float) ($stock['red_count_pct'] ?? $stock['down_weight'] ?? 0);
        $advWeight = (float) ($stock['green_weight'] ?? $stock['up_weight'] ?? 0);
        $decWeight = (float) ($stock['red_weight'] ?? $stock['down_weight'] ?? 0);

        $bullHit = ($advPct >= $threshold || $advWeight >= $threshold);
        $bearHit = ($decPct >= $threshold || $decWeight >= $threshold);
        $hit = $bullHit || $bearHit;

        return [
            'columns' => [
                'stock_adv_pct' => round($advPct, 2),
                'stock_dec_pct' => round($decPct, 2),
                'strike_hit' => $hit,
            ],
            'features' => [
                'available' => true,
                'threshold' => $threshold,
                'adv_count_pct' => round($advPct, 2),
                'dec_count_pct' => round($decPct, 2),
                'adv_weight_pct' => round($advWeight, 2),
                'dec_weight_pct' => round($decWeight, 2),
                'bull_hit' => $bullHit,
                'bear_hit' => $bearHit,
            ],
        ];
    }
}
