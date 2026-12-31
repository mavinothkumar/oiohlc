<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (!$this->indexExists('option_chains_history', 'idx_och_uk_exp_cap')) {
            DB::statement(
                'ALTER TABLE `option_chains_history` '
                . 'ADD INDEX `idx_och_uk_exp_cap` (`underlying_key`, `expiry`, `captured_at`), '
                . 'ALGORITHM=INPLACE, LOCK=NONE'
            );
        }

        if (!$this->indexExists('ohlc_quotes_history', 'idx_oqh_inst_tsat')) {
            DB::statement(
                'ALTER TABLE `ohlc_quotes_history` '
                . 'ADD INDEX `idx_oqh_inst_tsat` (`instrument_key`, `ts_at`), '
                . 'ALGORITHM=INPLACE, LOCK=NONE'
            );
        }

        if (!$this->indexExists('ohlc_quotes_history', 'idx_oqh_tsat')) {
            DB::statement(
                'ALTER TABLE `ohlc_quotes_history` '
                . 'ADD INDEX `idx_oqh_tsat` (`ts_at`), '
                . 'ALGORITHM=INPLACE, LOCK=NONE'
            );
        }
    }

    public function down(): void
    {
        if ($this->indexExists('option_chains_history', 'idx_och_uk_exp_cap')) {
            DB::statement('ALTER TABLE `option_chains_history` DROP INDEX `idx_och_uk_exp_cap`, ALGORITHM=INPLACE, LOCK=NONE');
        }
        if ($this->indexExists('ohlc_quotes_history', 'idx_oqh_inst_tsat')) {
            DB::statement('ALTER TABLE `ohlc_quotes_history` DROP INDEX `idx_oqh_inst_tsat`, ALGORITHM=INPLACE, LOCK=NONE');
        }
        if ($this->indexExists('ohlc_quotes_history', 'idx_oqh_tsat')) {
            DB::statement('ALTER TABLE `ohlc_quotes_history` DROP INDEX `idx_oqh_tsat`, ALGORITHM=INPLACE, LOCK=NONE');
        }
    }

    private function indexExists(string $table, string $indexName): bool
    {
        $rows = DB::select(
            'SELECT 1 FROM information_schema.statistics '
            . 'WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ? LIMIT 1',
            [$table, $indexName]
        );
        return !empty($rows);
    }
};
