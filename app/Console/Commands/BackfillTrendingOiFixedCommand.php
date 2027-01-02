<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class BackfillTrendingOiFixedCommand extends Command
{
    protected $signature = 'trending-oi:backfill-fixed
        {--from=2024-11-01 : Start date YYYY-MM-DD}
        {--to= : Optional end date YYYY-MM-DD}
        {--band=250 : Strike band half-width in points (±250 = ±5 NIFTY strikes)}
        {--deadzone=150 : Dead-zone threshold in points before stepped anchor shifts ±50}
        {--force : Recompute even if date already exists}';

    protected $description = 'Backfill trending_oi_fixed_5m from raw option_chains_history with BOTH pure fixed-open-anchor and jump-free 150pt-deadzone stepped-anchor metrics.';

    public function handle(): int
    {
        if (!Schema::hasTable('trending_oi_fixed_5m')) {
            $this->error('Table trending_oi_fixed_5m does not exist. Run php artisan migrate first.');
            return self::FAILURE;
        }

        $from = (string) $this->option('from');
        $to = $this->option('to') ? (string) $this->option('to') : '2099-12-31';
        $band = max(100, (int) $this->option('band'));
        $deadzone = max(50, (int) $this->option('deadzone'));
        $force = (bool) $this->option('force');

        $dates = DB::table('oi_5m_summary')
            ->where('symbol', 'NIFTY')
            ->whereBetween('trade_date', [$from, $to])
            ->distinct()
            ->orderBy('trade_date')
            ->pluck('trade_date')
            ->map(fn ($d) => substr((string) $d, 0, 10))
            ->all();

        if (!$force) {
            $done = DB::table('trending_oi_fixed_5m')
                ->where('symbol', 'NIFTY')
                ->distinct()
                ->pluck('trade_date')
                ->map(fn ($d) => substr((string) $d, 0, 10))
                ->flip()
                ->all();
            $dates = array_values(array_filter($dates, fn ($d) => !isset($done[$d])));
        }

        $total = count($dates);
        if ($total === 0) {
            $this->info('All dates are already backfilled.');
            return self::SUCCESS;
        }

        $this->info("Backfilling {$total} NIFTY trading days (band=±{$band}, deadzone={$deadzone})...");
        $bar = $this->output->createProgressBar($total);
        $bar->start();

        $insertedDays = 0;
        $insertedRows = 0;
        $now = now();

        foreach ($dates as $d) {
            $exp = DB::table('oi_5m_summary')
                ->where('symbol', 'NIFTY')
                ->where('trade_date', $d)
                ->where('expiry_date', '>=', $d)
                ->min('expiry_date');
            if (!$exp) {
                $bar->advance();
                continue;
            }
            $expDate = substr((string) $exp, 0, 10);
            $isExpiry = ($expDate === $d);

            // Load 5m spot OHLC for the day
            $ohlcRows = DB::table('ohlc_5m_quotes')
                ->where('instrument_key', 'NSE_INDEX|Nifty 50')
                ->whereBetween('ts_at', ["{$d} 09:15:00", "{$d} 15:29:59"])
                ->orderBy('ts_at')
                ->get(['ts_at', 'open', 'high', 'low', 'close']);

            if ($ohlcRows->count() < 30) {
                $bar->advance();
                continue;
            }

            $ohlc = [];
            foreach ($ohlcRows as $o) {
                $hm = substr((string) $o->ts_at, 11, 5);
                if ($hm < '09:15' || $hm > '15:25') continue;
                $ohlc[$hm] = [
                    'o' => (float) $o->open,
                    'h' => (float) $o->high,
                    'l' => (float) $o->low,
                    'c' => (float) $o->close,
                ];
            }
            ksort($ohlc);
            $times = array_keys($ohlc);
            if (empty($times)) {
                $bar->advance();
                continue;
            }

            $openSpot = $ohlc[$times[0]]['o'];
            $openAtm = (int) (round($openSpot / 50) * 50);

            // Find exact latest capture timestamp inside each 5m bucket (no double-counting!)
            $maxCaps = DB::table('option_chains_history')
                ->where('underlying_key', 'NSE_INDEX|Nifty 50')
                ->where('expiry', $expDate)
                ->whereBetween('captured_at', ["{$d} 09:15:00", "{$d} 15:29:59"])
                ->selectRaw('FLOOR((HOUR(captured_at)*60 + MINUTE(captured_at))/5)*5 as bmin, MAX(captured_at) as mcap')
                ->groupBy('bmin')
                ->get();

            if ($maxCaps->isEmpty()) {
                $bar->advance();
                continue;
            }

            $capToHm = [];
            foreach ($maxCaps as $mc) {
                $m = (int) $mc->bmin;
                $hm = sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
                if ($hm >= '09:15' && $hm <= '15:25') {
                    $capToHm[(string) $mc->mcap] = $hm;
                }
            }
            if (empty($capToHm)) {
                $bar->advance();
                continue;
            }

            // Load only rows at those exact bucket-end captures within widest possible strike range
            $allCloses = array_column($ohlc, 'c');
            $minLo = (int) (floor((min($allCloses) - $band - 150) / 50) * 50);
            $maxHi = (int) (ceil((max($allCloses) + $band + 150) / 50) * 50);

            $rawRows = DB::table('option_chains_history')
                ->where('underlying_key', 'NSE_INDEX|Nifty 50')
                ->where('expiry', $expDate)
                ->whereIn('captured_at', array_keys($capToHm))
                ->whereBetween('strike_price', [$minLo, $maxHi])
                ->get(['captured_at', 'strike_price', 'option_type', 'oi', 'diff_oi', 'volume']);

            // Organize chain by [hm][strike][CE/PE]
            $chain = [];
            foreach ($rawRows as $rr) {
                $hm = $capToHm[(string) $rr->captured_at] ?? null;
                if (!$hm) continue;
                $st = (int) round((float) $rr->strike_price);
                $ot = strtoupper((string) $rr->option_type);
                if ($ot !== 'CE' && $ot !== 'PE') continue;
                $chain[$hm][$st][$ot] = [
                    'oi'   => (int) ($rr->oi ?? 0),
                    'diff' => (int) ($rr->diff_oi ?? 0),
                    'vol'  => (int) ($rr->volume ?? 0),
                ];
            }

            $sumBand = function (array $snap, int $center) use ($band): array {
                $ceOi = 0; $peOi = 0; $ceD = 0; $peD = 0;
                $lo = $center - $band;
                $hi = $center + $band;
                for ($s = $lo; $s <= $hi; $s += 50) {
                    if (isset($snap[$s]['CE'])) {
                        $ceOi += $snap[$s]['CE']['oi'];
                        $ceD  += $snap[$s]['CE']['diff'];
                    }
                    if (isset($snap[$s]['PE'])) {
                        $peOi += $snap[$s]['PE']['oi'];
                        $peD  += $snap[$s]['PE']['diff'];
                    }
                }
                $netD = $peD - $ceD;
                $absSum = abs($peD) + abs($ceD);
                $totSum = $peOi + $ceOi;
                return [
                    'ce_oi'     => $ceOi,
                    'pe_oi'     => $peOi,
                    'ce_diff'   => $ceD,
                    'pe_diff'   => $peD,
                    'net_diff'  => $netD,
                    'diff_pct'  => $absSum > 0 ? round(($netD / $absSum) * 100, 2) : 0.0,
                    'total_pct' => $totSum > 0 ? round((($peOi - $ceOi) / $totSum) * 100, 2) : 0.0,
                ];
            };

            // Causal bar-by-bar state for BOTH Mode A (Fixed) and Mode B (Stepped 150pt dead-zone)
            $fPeakAbs = 0; $fPeakVal = 0; $fPeakDir = 0; $fPeakTime = null;
            $fPrevSign = 0; $fStreak = 0;
            $fHistNet = []; $fHistPct = [];

            $stepAnchor = $openAtm;
            $stepShifts = 0;
            $stepOffset = 0; // Jump-free offset applied so stepped continuous diff never jumps on shift
            $sPeakAbs = 0; $sPeakVal = 0; $sPeakDir = 0; $sPeakTime = null;
            $sPrevSign = 0; $sStreak = 0;
            $sHistCont = []; $sHistPct = [];
            $prevStepNetRaw = null;

            $validTimes = array_values(array_filter($times, fn ($hm) => isset($chain[$hm])));
            if (count($validTimes) < 30) {
                $bar->advance();
                continue;
            }

            $n = count($validTimes);
            $eodClose = $ohlc[$validTimes[$n - 1]]['c'];
            $toInsert = [];

            foreach ($validTimes as $idx => $hm) {
                $sp = $ohlc[$hm];
                $snap = $chain[$hm];

                // ── MODE A: Fixed Open Anchor
                $fx = $sumBand($snap, $openAtm);
                $fNet = $fx['net_diff'];
                $fPct = $fx['diff_pct'];

                if (abs($fNet) > $fPeakAbs) {
                    $fPeakAbs = abs($fNet);
                    $fPeakVal = $fNet;
                    $fPeakDir = $fNet >= 0 ? 1 : -1;
                    $fPeakTime = $hm;
                }
                // Retrace from running peak (%): 0 = at peak, 100 = back to 0, >100 = flipped past 0
                $fRetrace = 0.0;
                if ($fPeakAbs > 0) {
                    $fRetrace = $fPeakDir === 1
                        ? (($fPeakVal - $fNet) / $fPeakAbs) * 100
                        : (($fNet - $fPeakVal) / $fPeakAbs) * 100;
                    $fRetrace = max(-999.0, min(999.0, round($fRetrace, 2)));
                }
                $fSign = $fNet > 0 ? 1 : ($fNet < 0 ? -1 : 0);
                if ($fSign !== 0 && $fSign === $fPrevSign) {
                    $fStreak++;
                } elseif ($fSign !== 0) {
                    $fStreak = 1;
                    $fPrevSign = $fSign;
                }

                $fD5  = $idx >= 1 ? ($fNet - $fHistNet[$idx - 1]) : 0;
                $fD15 = $idx >= 3 ? ($fNet - $fHistNet[$idx - 3]) : 0;
                $fD30 = $idx >= 6 ? ($fNet - $fHistNet[$idx - 6]) : 0;
                $fP5  = $idx >= 1 ? round($fPct - $fHistPct[$idx - 1], 2) : 0.0;
                $fP15 = $idx >= 3 ? round($fPct - $fHistPct[$idx - 3], 2) : 0.0;
                $fP30 = $idx >= 6 ? round($fPct - $fHistPct[$idx - 6], 2) : 0.0;
                $fHistNet[$idx] = $fNet;
                $fHistPct[$idx] = $fPct;

                // ── MODE B: Jump-Free 150pt Dead-Zone Stepped Anchor
                $shiftedHere = false;
                $distStep = $sp['c'] - $stepAnchor;
                if (abs($distStep) >= $deadzone) {
                    $oldAnchor = $stepAnchor;
                    // Step by ±50 pts toward spot (repeat only if jump is extreme)
                    $stepDelta = $distStep > 0 ? 50 : -50;
                    $newAnchor = $oldAnchor + $stepDelta;
                    $oldAtNewBar = $sumBand($snap, $oldAnchor);
                    $newAtNewBar = $sumBand($snap, $newAnchor);
                    // Preserve continuity: (new_net + new_offset) == (old_net + old_offset) at the shift bar
                    $stepOffset = ($oldAtNewBar['net_diff'] + $stepOffset) - $newAtNewBar['net_diff'];
                    $stepAnchor = $newAnchor;
                    $stepShifts++;
                    $shiftedHere = true;
                }

                $sx = $sumBand($snap, $stepAnchor);
                $sNet = $sx['net_diff'];
                $sPct = $sx['diff_pct'];
                $sCont = $sNet + $stepOffset;

                if (abs($sCont) > $sPeakAbs) {
                    $sPeakAbs = abs($sCont);
                    $sPeakVal = $sCont;
                    $sPeakDir = $sCont >= 0 ? 1 : -1;
                    $sPeakTime = $hm;
                }
                $sRetrace = 0.0;
                if ($sPeakAbs > 0) {
                    $sRetrace = $sPeakDir === 1
                        ? (($sPeakVal - $sCont) / $sPeakAbs) * 100
                        : (($sCont - $sPeakVal) / $sPeakAbs) * 100;
                    $sRetrace = max(-999.0, min(999.0, round($sRetrace, 2)));
                }
                $sSign = $sCont > 0 ? 1 : ($sCont < 0 ? -1 : 0);
                if ($sSign !== 0 && $sSign === $sPrevSign) {
                    $sStreak++;
                } elseif ($sSign !== 0) {
                    $sStreak = 1;
                    $sPrevSign = $sSign;
                }

                $sD5  = $idx >= 1 ? ($sCont - $sHistCont[$idx - 1]) : 0;
                $sD15 = $idx >= 3 ? ($sCont - $sHistCont[$idx - 3]) : 0;
                $sD30 = $idx >= 6 ? ($sCont - $sHistCont[$idx - 6]) : 0;
                $sP5  = ($idx >= 1 && !$shiftedHere) ? round($sPct - $sHistPct[$idx - 1], 2) : 0.0;
                $sP15 = $idx >= 3 ? round($sPct - $sHistPct[$idx - 3], 2) : 0.0;
                $sHistCont[$idx] = $sCont;
                $sHistPct[$idx] = $sPct;

                // Forward outcomes (research only)
                $fwd15 = isset($validTimes[$idx + 3]) ? round($ohlc[$validTimes[$idx + 3]]['c'] - $sp['c'], 2) : null;
                $fwd30 = isset($validTimes[$idx + 6]) ? round($ohlc[$validTimes[$idx + 6]]['c'] - $sp['c'], 2) : null;
                $fwd60 = isset($validTimes[$idx + 12]) ? round($ohlc[$validTimes[$idx + 12]]['c'] - $sp['c'], 2) : null;
                $fwdEod = round($eodClose - $sp['c'], 2);
                $maxUp = 0.0; $maxDn = 0.0;
                for ($j = $idx + 1; $j < $n; $j++) {
                    $b2 = $ohlc[$validTimes[$j]];
                    $maxUp = max($maxUp, $b2['h'] - $sp['c']);
                    $maxDn = min($maxDn, $b2['l'] - $sp['c']);
                }

                $toInsert[] = [
                    'symbol'               => 'NIFTY',
                    'trade_date'           => $d,
                    'bar_time'             => $hm,
                    'expiry_date'          => $expDate,
                    'is_expiry_day'        => $isExpiry ? 1 : 0,
                    'spot_open'            => round($sp['o'], 2),
                    'spot_high'            => round($sp['h'], 2),
                    'spot_low'             => round($sp['l'], 2),
                    'spot_close'           => round($sp['c'], 2),
                    'open_atm_strike'      => $openAtm,
                    'step_anchor_strike'   => $stepAnchor,
                    'step_shift_count'     => min(255, $stepShifts),
                    'step_shifted_here'    => $shiftedHere ? 1 : 0,
                    'dist_from_open_pts'   => round($sp['c'] - $openAtm, 2),
                    'dist_from_step_pts'   => round($sp['c'] - $stepAnchor, 2),
                    'fixed_ce_oi'          => $fx['ce_oi'],
                    'fixed_pe_oi'          => $fx['pe_oi'],
                    'fixed_ce_diff_oi'     => $fx['ce_diff'],
                    'fixed_pe_diff_oi'     => $fx['pe_diff'],
                    'fixed_net_diff_oi'    => $fNet,
                    'fixed_net_diff_pct'   => $fPct,
                    'fixed_net_total_pct'  => $fx['total_pct'],
                    'fixed_peak_abs_diff'  => $fPeakAbs,
                    'fixed_peak_dir'       => $fPeakDir,
                    'fixed_peak_time'      => $fPeakTime,
                    'fixed_retrace_pct'    => $fRetrace,
                    'fixed_streak_bars'    => min(65535, $fStreak),
                    'fixed_d5m_diff'       => $fD5,
                    'fixed_d15m_diff'      => $fD15,
                    'fixed_d30m_diff'      => $fD30,
                    'fixed_d5m_pct'        => $fP5,
                    'fixed_d15m_pct'       => $fP15,
                    'fixed_d30m_pct'       => $fP30,
                    'step_ce_oi'           => $sx['ce_oi'],
                    'step_pe_oi'           => $sx['pe_oi'],
                    'step_ce_diff_oi'      => $sx['ce_diff'],
                    'step_pe_diff_oi'      => $sx['pe_diff'],
                    'step_net_diff_oi'     => $sNet,
                    'step_net_diff_pct'    => $sPct,
                    'step_continuous_diff' => $sCont,
                    'step_peak_abs_diff'   => $sPeakAbs,
                    'step_peak_dir'        => $sPeakDir,
                    'step_peak_time'       => $sPeakTime,
                    'step_retrace_pct'     => $sRetrace,
                    'step_streak_bars'     => min(65535, $sStreak),
                    'step_d5m_diff'        => $sD5,
                    'step_d15m_diff'       => $sD15,
                    'step_d30m_diff'       => $sD30,
                    'step_d5m_pct'         => $sP5,
                    'step_d15m_pct'        => $sP15,
                    'fwd_15m_pts'          => $fwd15,
                    'fwd_30m_pts'          => $fwd30,
                    'fwd_60m_pts'          => $fwd60,
                    'fwd_eod_pts'          => $fwdEod,
                    'fwd_max_up_pts'       => round($maxUp, 2),
                    'fwd_max_dn_pts'       => round($maxDn, 2),
                    'created_at'           => $now,
                    'updated_at'           => $now,
                ];
            }

            if (!empty($toInsert)) {
                DB::table('trending_oi_fixed_5m')->upsert(
                    $toInsert,
                    ['symbol', 'trade_date', 'bar_time'],
                    array_diff(array_keys($toInsert[0]), ['symbol', 'trade_date', 'bar_time', 'created_at'])
                );
                $insertedDays++;
                $insertedRows += count($toInsert);
            }

            $bar->advance();
        }

        $bar->finish();
        $this->newLine();
        $this->info("Done! Backfilled {$insertedDays} trading days ({$insertedRows} rows) into trending_oi_fixed_5m.");

        return self::SUCCESS;
    }
}
