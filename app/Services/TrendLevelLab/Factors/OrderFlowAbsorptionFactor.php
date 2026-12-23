<?php

namespace App\Services\TrendLevelLab\Factors;

class OrderFlowAbsorptionFactor implements TrendLevelFactorInterface
{
    public function evaluate(array $context): array
    {
        $flow = $context['flow_candle'] ?? null;
        $microEvents = $context['micro_events'] ?? [];

        $hasFlow = $flow !== null;
        $hasMicro = !empty($microEvents);

        if (!$hasFlow && !$hasMicro) {
            return [
                'columns' => [
                    'has_absorption_data' => false,
                    'absorption_confirmed' => false,
                ],
                'features' => [
                    'available' => false,
                ],
            ];
        }

        $situation = $flow?->situation ?? null;
        $topWickCause = $flow?->top_wick_cause ?? null;
        $botWickCause = $flow?->bot_wick_cause ?? null;
        $absorptionConfirmed = false;

        if ($situation && stripos($situation, 'ABSORB') !== false) {
            $absorptionConfirmed = true;
        }
        if (($topWickCause && stripos($topWickCause, 'ABSORB') !== false)
            || ($botWickCause && stripos($botWickCause, 'ABSORB') !== false)) {
            $absorptionConfirmed = true;
        }

        $icebergCount = 0;
        $sweepCount = 0;
        foreach ($microEvents as $ev) {
            $type = strtoupper((string) ($ev->event_type ?? ''));
            if ($type === 'ICEBERG' || $type === 'RELOAD') {
                $icebergCount++;
                if ((int) ($ev->score ?? 0) >= 60) {
                    $absorptionConfirmed = true;
                }
            } elseif ($type === 'LIQ_SWEEP') {
                $sweepCount++;
            }
        }

        return [
            'columns' => [
                'has_absorption_data' => true,
                'absorption_confirmed' => $absorptionConfirmed,
            ],
            'features' => [
                'available' => true,
                'situation' => $situation,
                'tier' => $flow?->tier ?? null,
                'confluence_score' => $flow?->confluence_score !== null ? (int) $flow->confluence_score : null,
                'top_wick_cause' => $topWickCause,
                'bot_wick_cause' => $botWickCause,
                'net_delta' => $flow?->net_delta !== null ? (int) $flow->net_delta : null,
                'buy_sell_ratio' => $flow?->buy_sell_ratio !== null ? (float) $flow->buy_sell_ratio : null,
                'iceberg_or_reload_events' => $icebergCount,
                'sweep_events' => $sweepCount,
                'absorption_confirmed' => $absorptionConfirmed,
            ],
        ];
    }
}
