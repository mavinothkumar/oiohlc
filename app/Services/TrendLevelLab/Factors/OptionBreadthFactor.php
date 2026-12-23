<?php

namespace App\Services\TrendLevelLab\Factors;

class OptionBreadthFactor implements TrendLevelFactorInterface
{
    public function evaluate(array $context): array
    {
        $opt = $context['option_breadth'] ?? null;
        $threshold = (float) config('trend_level_lab.thresholds.option_breadth_pct', 70.0);

        if (!$opt || !is_array($opt)) {
            return [
                'columns' => [
                    'opt_bull_pct' => null,
                    'opt_bear_pct' => null,
                    'option_hit' => false,
                ],
                'features' => [
                    'available' => false,
                    'threshold' => $threshold,
                ],
            ];
        }

        $bullPct = (float) ($opt['up_weight'] ?? $opt['bull_pct'] ?? 0);
        $bearPct = (float) ($opt['down_weight'] ?? $opt['bear_pct'] ?? 0);

        $bullHit = $bullPct >= $threshold;
        $bearHit = $bearPct >= $threshold;
        $hit = $bullHit || $bearHit;

        return [
            'columns' => [
                'opt_bull_pct' => round($bullPct, 2),
                'opt_bear_pct' => round($bearPct, 2),
                'option_hit' => $hit,
            ],
            'features' => [
                'available' => true,
                'threshold' => $threshold,
                'bull_pct' => round($bullPct, 2),
                'bear_pct' => round($bearPct, 2),
                'bull_hit' => $bullHit,
                'bear_hit' => $bearHit,
            ],
        ];
    }
}
