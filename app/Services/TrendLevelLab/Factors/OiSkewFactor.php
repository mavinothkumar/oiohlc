<?php

namespace App\Services\TrendLevelLab\Factors;

class OiSkewFactor implements TrendLevelFactorInterface
{
    public function evaluate(array $context): array
    {
        $oi = $context['oi_summary'] ?? null;

        if (!$oi) {
            return [
                'columns' => [
                    'oisq_diff_pct' => null,
                    'pcr_diff_oi' => null,
                    'has_oi_data' => false,
                ],
                'features' => [
                    'available' => false,
                ],
            ];
        }

        $ceDiff = (int) ($oi->ce_diff_oi ?? 0);
        $peDiff = (int) ($oi->pe_diff_oi ?? 0);

        return [
            'columns' => [
                'oisq_diff_pct' => $oi->oisq_diff_pct !== null ? round((float) $oi->oisq_diff_pct, 2) : null,
                'pcr_diff_oi' => $oi->pcr_diff_oi !== null ? round((float) $oi->pcr_diff_oi, 4) : null,
                'has_oi_data' => true,
            ],
            'features' => [
                'available' => true,
                'oisq_diff_pct' => $oi->oisq_diff_pct !== null ? (float) $oi->oisq_diff_pct : null,
                'oisq_total_pct' => $oi->oisq_total_pct !== null ? (float) $oi->oisq_total_pct : null,
                'pcr_oi' => $oi->pcr_oi !== null ? (float) $oi->pcr_oi : null,
                'pcr_diff_oi' => $oi->pcr_diff_oi !== null ? (float) $oi->pcr_diff_oi : null,
                'ce_diff_oi' => $ceDiff,
                'pe_diff_oi' => $peDiff,
                'net_oi_diff' => $peDiff - $ceDiff,
                'atm_ce_buildup' => $oi->atm_ce_buildup ?? null,
                'atm_pe_buildup' => $oi->atm_pe_buildup ?? null,
                'max_ce_oi_strike' => $oi->max_ce_oi_strike !== null ? (float) $oi->max_ce_oi_strike : null,
                'max_pe_oi_strike' => $oi->max_pe_oi_strike !== null ? (float) $oi->max_pe_oi_strike : null,
            ],
        ];
    }
}
