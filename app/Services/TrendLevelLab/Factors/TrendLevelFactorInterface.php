<?php

namespace App\Services\TrendLevelLab\Factors;

interface TrendLevelFactorInterface
{
    /**
     * Evaluate this factor for a single level-touch event context.
     *
     * Returned array should contain:
     *  - 'columns': array of core indexed column overrides (optional)
     *  - 'features': array of flexible metrics stored in features_json
     */
    public function evaluate(array $context): array;
}
