<?php

namespace App\Services\TrendLevelLab\Factors;

class TrendRegimeFactor implements TrendLevelFactorInterface
{
    public function evaluate(array $context): array
    {
        $trend = $context['trend'] ?? null;
        $tradeDate = $context['trade_date'] ?? null;
        $expiryDate = $trend?->expiry_date ? (string) substr((string) $trend->expiry_date, 0, 10) : null;
        $isExpiryDay = $tradeDate && $expiryDate && $tradeDate === $expiryDate;

        return [
            'columns' => [
                'open_type' => $trend?->open_type,
                'market_type' => $trend?->market_type,
                'ce_type' => $trend?->ce_type,
                'pe_type' => $trend?->pe_type,
                'is_expiry_day' => $isExpiryDay,
            ],
            'features' => [
                'open_value' => $trend?->open_value !== null ? (float) $trend->open_value : null,
                'index_day_range' => $trend?->index_day_range !== null ? (float) $trend->index_day_range : null,
                'earth_value' => $trend?->earth_value !== null ? (float) $trend->earth_value : null,
                'mid_point' => $trend?->mid_point !== null ? (float) $trend->mid_point : null,
                'is_expiry_day' => $isExpiryDay,
                'atm_strike' => $trend?->strike !== null ? (float) $trend->strike : null,
            ],
        ];
    }
}
