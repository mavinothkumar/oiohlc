<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BuildOi5mSummaryCommand extends Command
{
    protected $signature = 'oi:build-5m-summary
        {--symbol= : Symbol (NIFTY, BANKNIFTY, FINNIFTY, SENSEX, or ALL)}
        {--from= : Start date YYYY-MM-DD}
        {--to= : End date YYYY-MM-DD}
        {--today : Process only today}
        {--force : Recompute even if date already exists in oi_5m_summary}
        {--interactive : Prompt interactively for options}';

    protected $description = 'Aggregate 5-minute option_chains_history + option_chains into oi_5m_summary day by day';

    private const STRIKE_STEPS = [
        'NIFTY' => 50,
        'BANKNIFTY' => 100,
        'FINNIFTY' => 50,
        'SENSEX' => 100,
    ];

    public function handle(): int
    {
        $symbolOpt = $this->option('symbol');
        $fromOpt = $this->option('from');
        $toOpt = $this->option('to');
        $todayOnly = (bool) $this->option('today');
        $force = (bool) $this->option('force');
        $interactive = (bool) $this->option('interactive');

        if ($interactive) {
            $symbolOpt = $this->choice(
                'Which symbol do you want to accumulate?',
                ['ALL', 'NIFTY', 'BANKNIFTY', 'FINNIFTY', 'SENSEX'],
                $symbolOpt ? strtoupper($symbolOpt) : 'ALL'
            );
            $fromOpt = $this->ask('Start date (YYYY-MM-DD) or leave blank for earliest available', $fromOpt ?? '');
            $toOpt = $this->ask('End date (YYYY-MM-DD) or leave blank for latest available', $toOpt ?? '');
            $force = $this->confirm('Recompute days that already exist in oi_5m_summary?', $force);
        }

        $symbolOpt = strtoupper(trim((string) ($symbolOpt ?: 'ALL')));
        $symbols = $symbolOpt === 'ALL' ? array_keys(self::STRIKE_STEPS) : [$symbolOpt];

        if ($todayOnly) {
            $today = now('Asia/Kolkata')->format('Y-m-d');
            $fromOpt = $today;
            $toOpt = $today;
            $force = true;
        }

        foreach ($symbols as $sym) {
            $this->processSymbol($sym, $fromOpt ?: null, $toOpt ?: null, $force);
        }

        $this->info('All requested symbols completed.');
        return self::SUCCESS;
    }

    private function processSymbol(string $sym, ?string $fromDate, ?string $toDate, bool $force): void
    {
        $step = self::STRIKE_STEPS[$sym] ?? 50;
        $this->line("\n<info>=== Processing {$sym} (step {$step}) ===</info>");

        $dates = $this->discoverDates($sym, $fromDate, $toDate);
        if (empty($dates)) {
            $this->warn("No option_chains_history / option_chains dates found for {$sym}.");
            return;
        }

        if (!$force) {
            $existing = DB::table('oi_5m_summary')
                ->where('symbol', $sym)
                ->distinct()
                ->pluck('trade_date')
                ->map(fn ($d) => substr((string) $d, 0, 10))
                ->flip()
                ->all();
            $dates = array_values(array_filter($dates, fn ($d) => !isset($existing[$d])));
        }

        if (empty($dates)) {
            $this->info("{$sym}: All dates already accumulated in oi_5m_summary. (Use --force to rebuild.)");
            return;
        }

        $this->info("{$sym}: Found " . count($dates) . " day(s) to process...");
        $bar = $this->output->createProgressBar(count($dates));
        $bar->start();

        $totalRows = 0;
        foreach ($dates as $date) {
            $rows = $this->buildDayRows($sym, $date, $step);
            if (!empty($rows)) {
                DB::table('oi_5m_summary')->upsert(
                    $rows,
                    ['symbol', 'trade_date', 'bar_time'],
                    [
                        'expiry_date', 'spot_close', 'atm_strike',
                        'ce_oi', 'pe_oi', 'ce_diff_oi', 'pe_diff_oi',
                        'ce_volume', 'pe_volume', 'ce_diff_volume', 'pe_diff_volume',
                        'oisq_diff_pct', 'oisq_total_pct', 'pcr_oi', 'pcr_diff_oi',
                        'atm_ce_diff_oi', 'atm_pe_diff_oi', 'atm_ce_buildup', 'atm_pe_buildup',
                        'max_ce_oi_strike', 'max_pe_oi_strike', 'max_ce_diff_oi_strike', 'max_pe_diff_oi_strike',
                        'updated_at',
                    ]
                );
                $totalRows += count($rows);
            }
            $bar->advance();
        }

        $bar->finish();
        $this->newLine();
        $this->info("{$sym}: Accumulated {$totalRows} 5m summary rows across " . count($dates) . " day(s).");
    }

    private function discoverDates(string $sym, ?string $fromDate, ?string $toDate): array
    {
        $where = "trading_symbol = ?";
        $bindings = [$sym];
        if ($fromDate) {
            $where .= " AND captured_at >= ?";
            $bindings[] = "{$fromDate} 00:00:00";
        }
        if ($toDate) {
            $where .= " AND captured_at <= ?";
            $bindings[] = "{$toDate} 23:59:59";
        }

        $sql = "SELECT DISTINCT d FROM (
                    SELECT DATE_FORMAT(captured_at, '%Y-%m-%d') AS d FROM option_chains_history WHERE {$where}
                    UNION
                    SELECT DATE_FORMAT(captured_at, '%Y-%m-%d') AS d FROM option_chains WHERE {$where}
                ) t ORDER BY d ASC";

        return array_map(
            fn ($r) => $r->d,
            DB::select($sql, array_merge($bindings, $bindings))
        );
    }

    private function buildDayRows(string $sym, string $date, int $step): array
    {
        $dtFrom = "{$date} 09:15:00";
        $dtTo = "{$date} 15:30:00";

        // Nearest active expiry >= date
        $expRow = DB::selectOne(
            "SELECT MIN(expiry) AS min_exp FROM (
                SELECT expiry FROM option_chains_history WHERE trading_symbol = ? AND captured_at BETWEEN ? AND ? AND expiry >= ?
                UNION
                SELECT expiry FROM option_chains WHERE trading_symbol = ? AND captured_at BETWEEN ? AND ? AND expiry >= ?
            ) e",
            [$sym, $dtFrom, $dtTo, $date, $sym, $dtFrom, $dtTo, $date]
        );
        $expiry = $expRow?->min_exp ? substr((string) $expRow->min_exp, 0, 10) : null;
        if (!$expiry) {
            return [];
        }

        // Load strike-level 5m snapshots for this single day & nearest expiry (uses captured_at index -> fast)
        $snaps = DB::select(
            "SELECT DATE_FORMAT(FROM_UNIXTIME(FLOOR(UNIX_TIMESTAMP(captured_at) / 300) * 300), '%H:%i') AS bar_time,
                    CAST(strike_price AS DOUBLE) AS strike,
                    option_type,
                    MAX(CAST(oi AS SIGNED)) AS oi,
                    MAX(CAST(diff_oi AS SIGNED)) AS diff_oi,
                    MAX(CAST(volume AS SIGNED)) AS volume,
                    MAX(CAST(diff_volume AS SIGNED)) AS diff_volume,
                    AVG(CAST(underlying_spot_price AS DOUBLE)) AS spot,
                    MAX(build_up) AS build_up
             FROM (
                SELECT captured_at, strike_price, option_type, oi, diff_oi, volume, diff_volume, underlying_spot_price, build_up
                FROM option_chains_history
                WHERE trading_symbol = ? AND expiry = ? AND captured_at BETWEEN ? AND ?
                UNION ALL
                SELECT captured_at, strike_price, option_type, oi, diff_oi, volume, diff_volume, underlying_spot_price, build_up
                FROM option_chains
                WHERE trading_symbol = ? AND expiry = ? AND captured_at BETWEEN ? AND ?
             ) raw
             GROUP BY 1, 2, 3
             ORDER BY 1 ASC",
            [$sym, $expiry, $dtFrom, $dtTo, $sym, $expiry, $dtFrom, $dtTo]
        );

        if (empty($snaps)) {
            return [];
        }

        $byBar = [];
        foreach ($snaps as $s) {
            $bt = (string) $s->bar_time;
            if ($bt < '09:15' || $bt > '15:30') {
                continue;
            }
            $byBar[$bt][] = $s;
        }

        $now = now()->format('Y-m-d H:i:s');
        $out = [];

        foreach ($byBar as $bt => $items) {
            $spotSum = 0.0;
            $spotCnt = 0;
            $ceOi = 0; $peOi = 0;
            $ceDiff = 0; $peDiff = 0;
            $ceVol = 0; $peVol = 0;
            $ceDiffVol = 0; $peDiffVol = 0;

            $maxCeOi = -1; $maxCeStrike = null;
            $maxPeOi = -1; $maxPeStrike = null;
            $maxCeDiff = PHP_INT_MIN; $maxCeDiffStrike = null;
            $maxPeDiff = PHP_INT_MIN; $maxPeDiffStrike = null;

            foreach ($items as $it) {
                $sp = (float) ($it->spot ?? 0);
                if ($sp > 0) {
                    $spotSum += $sp;
                    $spotCnt++;
                }
                $oi = (int) $it->oi;
                $doi = (int) $it->diff_oi;
                $vol = (int) $it->volume;
                $dvol = (int) $it->diff_volume;
                $stk = (float) $it->strike;

                if ($it->option_type === 'CE') {
                    $ceOi += $oi;
                    $ceDiff += $doi;
                    $ceVol += $vol;
                    $ceDiffVol += $dvol;
                    if ($oi > $maxCeOi) { $maxCeOi = $oi; $maxCeStrike = $stk; }
                    if ($doi > $maxCeDiff) { $maxCeDiff = $doi; $maxCeDiffStrike = $stk; }
                } else {
                    $peOi += $oi;
                    $peDiff += $doi;
                    $peVol += $vol;
                    $peDiffVol += $dvol;
                    if ($oi > $maxPeOi) { $maxPeOi = $oi; $maxPeStrike = $stk; }
                    if ($doi > $maxPeDiff) { $maxPeDiff = $doi; $maxPeDiffStrike = $stk; }
                }
            }

            $spotClose = $spotCnt > 0 ? round($spotSum / $spotCnt, 2) : null;
            $atmStrike = $spotClose ? round($spotClose / $step) * $step : null;

            $atmCeDiff = 0; $atmPeDiff = 0;
            $ceBuCounts = []; $peBuCounts = [];
            if ($atmStrike !== null) {
                $band = $step * 2;
                foreach ($items as $it) {
                    $stk = (float) $it->strike;
                    if (abs($stk - $atmStrike) <= $band) {
                        if ($it->option_type === 'CE') {
                            $atmCeDiff += (int) $it->diff_oi;
                            if ($it->build_up) $ceBuCounts[$it->build_up] = ($ceBuCounts[$it->build_up] ?? 0) + 1;
                        } else {
                            $atmPeDiff += (int) $it->diff_oi;
                            if ($it->build_up) $peBuCounts[$it->build_up] = ($peBuCounts[$it->build_up] ?? 0) + 1;
                        }
                    }
                }
            }

            arsort($ceBuCounts);
            arsort($peBuCounts);
            $atmCeBu = $ceBuCounts ? array_key_first($ceBuCounts) : null;
            $atmPeBu = $peBuCounts ? array_key_first($peBuCounts) : null;

            $diffDenom = abs($peDiff) + abs($ceDiff);
            $oisqDiffPct = $diffDenom > 0 ? round((($peDiff - $ceDiff) / $diffDenom) * 100, 2) : 0.0;

            $totDenom = abs($peOi) + abs($ceOi);
            $oisqTotalPct = $totDenom > 0 ? round((($peOi - $ceOi) / $totDenom) * 100, 2) : 0.0;

            $pcrOi = $ceOi > 0 ? max(-999.9999, min(999.9999, round($peOi / $ceOi, 4))) : 0.0;
            $pcrDiffOi = abs($ceDiff) > 0 ? max(-999.9999, min(999.9999, round($peDiff / abs($ceDiff), 4))) : 0.0;

            $out[] = [
                'symbol' => $sym,
                'trade_date' => $date,
                'bar_time' => $bt,
                'expiry_date' => $expiry,
                'spot_close' => $spotClose,
                'atm_strike' => $atmStrike,
                'ce_oi' => $ceOi,
                'pe_oi' => $peOi,
                'ce_diff_oi' => $ceDiff,
                'pe_diff_oi' => $peDiff,
                'ce_volume' => $ceVol,
                'pe_volume' => $peVol,
                'ce_diff_volume' => $ceDiffVol,
                'pe_diff_volume' => $peDiffVol,
                'oisq_diff_pct' => $oisqDiffPct,
                'oisq_total_pct' => $oisqTotalPct,
                'pcr_oi' => $pcrOi,
                'pcr_diff_oi' => $pcrDiffOi,
                'atm_ce_diff_oi' => $atmCeDiff,
                'atm_pe_diff_oi' => $atmPeDiff,
                'atm_ce_buildup' => $atmCeBu,
                'atm_pe_buildup' => $atmPeBu,
                'max_ce_oi_strike' => $maxCeStrike,
                'max_pe_oi_strike' => $maxPeStrike,
                'max_ce_diff_oi_strike' => $maxCeDiffStrike,
                'max_pe_diff_oi_strike' => $maxPeDiffStrike,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        return $out;
    }
}
