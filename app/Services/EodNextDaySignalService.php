<?php

namespace App\Services;

use App\Models\EodNextDaySignal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class EodNextDaySignalService
{
    /**
     * Rule metadata from the 2-year NIFTY historical study (2024-09 to 2026-12, 533 days).
     */
    public static function ruleCatalog(): array
    {
        return [
            'S1' => [
                'code' => 'S1',
                'name' => 'Big Red Day + Last-30m ATM Flip',
                'direction' => 'LONG',
                'exit_time' => '09:30',
                'instrument' => 'Buy ATM CE (exit 09:30) or Futures/BPS to EOD',
                'spot_wr' => 93.3,
                'spot_sltp_wr' => 93.3,
                'opt_wr' => 64.3,
                'sl_tp' => 'Spot TP +100 / SL -60 (Opt +40% / -30%)',
                'avg_pts' => 70.4,
                'pf' => 10.1,
                'sample_n' => 15,
                'condition_text' => 'C2C < -0.8% AND ATM_Imb30m > 0.25',
            ],
            'S2' => [
                'code' => 'S2',
                'name' => 'Monday + Last-30m PE OI Surge',
                'direction' => 'SHORT',
                'exit_time' => '10:00',
                'instrument' => 'Buy ATM PE or Sell Call Spread (exit 10:00)',
                'spot_wr' => 89.5,
                'spot_sltp_wr' => 73.7,
                'opt_wr' => 63.2,
                'sl_tp' => 'Spot TP +100 / SL -80 (exit by 10:00)',
                'avg_pts' => 41.2,
                'pf' => 5.5,
                'sample_n' => 19,
                'condition_text' => 'Day T = Mon AND OI_Imb30m > 0.25',
            ],
            'S3' => [
                'code' => 'S3',
                'name' => 'PCR Crash + Last-30m ATM Flip',
                'direction' => 'LONG',
                'exit_time' => '09:30',
                'instrument' => 'Buy ATM CE (exit 09:30) or Futures',
                'spot_wr' => 88.9,
                'spot_sltp_wr' => 88.9,
                'opt_wr' => 64.7,
                'sl_tp' => 'Spot TP +100 / SL -60 (exit by 09:30)',
                'avg_pts' => 53.4,
                'pf' => 6.3,
                'sample_n' => 18,
                'condition_text' => 'PCR_ChgDay < -0.30 AND ATM_Imb30m > 0.25',
            ],
            'S4' => [
                'code' => 'S4',
                'name' => 'Capitulation Range + Low PCR',
                'direction' => 'LONG',
                'exit_time' => '15:25',
                'instrument' => 'Sell ATM PE / Bull Put Spread or Futures (avoid bare CE to EOD)',
                'spot_wr' => 87.0,
                'spot_sltp_wr' => 73.9,
                'opt_wr' => 45.5,
                'sl_tp' => 'Credit spread / Futures (theta crushes bare CE)',
                'avg_pts' => 98.7,
                'pf' => 7.4,
                'sample_n' => 23,
                'condition_text' => 'Day Range > 1.2% AND PCR_1525 < 0.55',
            ],
            'S5' => [
                'code' => 'S5',
                'name' => 'High-Range + Futures Short Build',
                'direction' => 'LONG',
                'exit_time' => '15:25',
                'instrument' => 'Sell ATM PE / Bull Put Spread or Futures (p = 6.2e-7)',
                'spot_wr' => 82.1,
                'spot_sltp_wr' => 73.2,
                'opt_wr' => 53.8,
                'sl_tp' => 'Spot TP +60 / SL -80 or EOD hold (Futures/BPS)',
                'avg_pts' => 89.5,
                'pf' => 4.2,
                'sample_n' => 56,
                'condition_text' => 'Day Range > 1.2% AND FutDay = Short Build',
            ],
            'S6' => [
                'code' => 'S6',
                'name' => 'Expiry Panic Reversal',
                'direction' => 'LONG',
                'exit_time' => '10:00',
                'instrument' => 'Buy ATM CE (BEST option-buyer setup!)',
                'spot_wr' => 81.8,
                'spot_sltp_wr' => 86.4,
                'opt_wr' => 71.4,
                'sl_tp' => 'Opt +40% TP / -30% SL (or Spot +100 / -60)',
                'avg_pts' => 54.6,
                'pf' => 7.0,
                'sample_n' => 22,
                'condition_text' => 'DTE = 0 (Expiry Day) AND DayRet < -0.5%',
            ],
            'S7' => [
                'code' => 'S7',
                'name' => 'Watch: Gap-Up Fade (Confirm at 09:15)',
                'direction' => 'WATCH_SHORT',
                'exit_time' => '09:30',
                'instrument' => 'Only SHORT at 09:15 if Nifty opens Gap Up > +0.2%',
                'spot_wr' => 77.3,
                'spot_sltp_wr' => 77.3,
                'opt_wr' => 46.5,
                'sl_tp' => 'Futures / Call Credit Spread, Spot +100 / -60',
                'avg_pts' => 42.6,
                'pf' => 5.2,
                'sample_n' => 44,
                'condition_text' => 'Fut30m = Short Build + Next Gap > +0.2%',
            ],
        ];
    }

    public function scanDate(?string $date = null, string $symbol = 'NIFTY'): ?EodNextDaySignal
    {
        $date = $date ?: Carbon::now('Asia/Kolkata')->toDateString();

        $spotBars = $this->loadSpotBars($date, $symbol);
        $oiBars = $this->loadOiBars($date, $symbol);
        $futBars = $this->loadFutBars($date, $symbol);

        if (empty($spotBars) && empty($oiBars)) {
            return null;
        }

        // Derive Day T spot OHLC (prefer spot 5m bars; fall back to oi_5m_summary.spot_close)
        $spotOpen = $spotHigh = $spotLow = $spotClose = null;
        if (!empty($spotBars)) {
            ksort($spotBars);
            $spotOpen = reset($spotBars)['o'];
            $spotClose = end($spotBars)['c'];
            $spotHigh = max(array_column($spotBars, 'h'));
            $spotLow = min(array_column($spotBars, 'l'));
        } elseif (!empty($oiBars)) {
            ksort($oiBars);
            $closes = array_values(array_filter(array_column($oiBars, 'spot_close'), fn ($v) => $v > 0));
            if (!empty($closes)) {
                $spotOpen = $closes[0];
                $spotClose = end($closes);
                $spotHigh = max($closes);
                $spotLow = min($closes);
            }
        }

        if (!$spotOpen || !$spotClose || $spotOpen <= 0) {
            return null;
        }

        $prevClose = $this->getPrevClose($date, $symbol) ?? $spotOpen;
        $rangePct = ($spotHigh - $spotLow) / $spotOpen * 100;
        $dayRetPct = ($spotClose - $spotOpen) / $spotOpen * 100;
        $c2cPct = $prevClose > 0 ? ($spotClose - $prevClose) / $prevClose * 100 : 0.0;
        $dow = (int) date('N', strtotime($date));

        // Option Chain OI Metrics from oi_5m_summary
        $hasOi = false;
        $pcr0915 = $pcr1525 = $pcrChgDay = $oiImbal30m = $atmImbal30m = $dte = null;
        $expiryDate = null;

        if (!empty($oiBars)) {
            ksort($oiBars);
            $oFirst = reset($oiBars);
            $o1500 = $this->nearestBar($oiBars, '15:00', ['14:55', '15:05']);
            $o1525 = $this->nearestBar($oiBars, '15:25', ['15:20', '15:30']);

            if ($oFirst && $o1500 && $o1525) {
                $hasOi = true;
                $expiryDate = $o1525['expiry_date'] ?: null;
                $dte = $expiryDate ? (int) round((strtotime($expiryDate) - strtotime($date)) / 86400) : null;

                $pcr0915 = (float) $oFirst['pcr_oi'];
                $pcr1525 = (float) $o1525['pcr_oi'];
                $pcrChgDay = $pcr1525 - $pcr0915;

                $ceChg30 = (float) $o1525['ce_oi'] - (float) $o1500['ce_oi'];
                $peChg30 = (float) $o1525['pe_oi'] - (float) $o1500['pe_oi'];
                $oiImbal30m = $this->imbal($peChg30, $ceChg30);

                $atmCe30 = 0.0;
                $atmPe30 = 0.0;
                foreach ($oiBars as $t => $bar) {
                    if ($t >= '15:00' && $t <= '15:25') {
                        $atmCe30 += (float) $bar['atm_ce_diff_oi'];
                        $atmPe30 += (float) $bar['atm_pe_diff_oi'];
                    }
                }
                $atmImbal30m = $this->imbal($atmPe30, $atmCe30);
            }
        }

        // Futures Metrics
        $hasFut = false;
        $futBuildupDay = $futBuildup30m = null;
        $futRetDayPct = $futOiChgDayPct = null;

        if (!empty($futBars)) {
            ksort($futBars);
            $fFirst = reset($futBars);
            $f1500 = $this->nearestBar($futBars, '15:00', ['14:55', '15:05']);
            $f1525 = $this->nearestBar($futBars, '15:25', ['15:20', '15:30']);

            if ($fFirst && $f1500 && $f1525 && $f1500['oi'] > 0 && $fFirst['oi'] > 0 && $fFirst['o'] > 0 && $f1500['o'] > 0) {
                $hasFut = true;
                $futRetDayPct = ($f1525['c'] - $fFirst['o']) / $fFirst['o'] * 100;
                $futOiChgDayPct = ($f1525['oi'] - $fFirst['oi']) / $fFirst['oi'] * 100;
                $futBuildupDay = $this->classifyBuildup($futRetDayPct, $futOiChgDayPct);

                $futRet30 = ($f1525['c'] - $f1500['o']) / $f1500['o'] * 100;
                $futOiChg30 = ($f1525['oi'] - $f1500['oi']) / $f1500['oi'] * 100;
                $futBuildup30m = $this->classifyBuildup($futRet30, $futOiChg30);
            }
        }

        // Evaluate all 7 rules
        $catalog = self::ruleCatalog();
        $matched = [];

        if ($hasOi && $c2cPct < -0.8 && $atmImbal30m > 0.25) {
            $matched[] = array_merge($catalog['S1'], [
                'detail' => sprintf('C2C %.2f%%, ATM_Imb30m %+.2f', $c2cPct, $atmImbal30m),
            ]);
        }
        if ($hasOi && $dow === 1 && $oiImbal30m > 0.25) {
            $matched[] = array_merge($catalog['S2'], [
                'detail' => sprintf('Monday close, OI_Imb30m %+.2f', $oiImbal30m),
            ]);
        }
        if ($hasOi && $pcrChgDay < -0.30 && $atmImbal30m > 0.25) {
            $matched[] = array_merge($catalog['S3'], [
                'detail' => sprintf('PCR_ChgDay %+.2f, ATM_Imb30m %+.2f', $pcrChgDay, $atmImbal30m),
            ]);
        }
        if ($hasOi && $rangePct > 1.2 && $pcr1525 < 0.55) {
            $matched[] = array_merge($catalog['S4'], [
                'detail' => sprintf('Range %.2f%%, PCR %.2f', $rangePct, $pcr1525),
            ]);
        }
        if ($hasFut && $rangePct > 1.2 && $futBuildupDay === 'Short Build') {
            $matched[] = array_merge($catalog['S5'], [
                'detail' => sprintf('Range %.2f%%, FutDay Short Build (OI %+.2f%%)', $rangePct, $futOiChgDayPct),
            ]);
        }
        if ($hasOi && $dte === 0 && $dayRetPct < -0.5) {
            $matched[] = array_merge($catalog['S6'], [
                'detail' => sprintf('Expiry Day (DTE=0), DayRet %.2f%%', $dayRetPct),
            ]);
        }
        if ($hasFut && $futBuildup30m === 'Short Build') {
            $matched[] = array_merge($catalog['S7'], [
                'detail' => 'Fut30m Short Build — trigger SHORT only if Gap > +0.2% at 09:15',
            ]);
        }

        // Determine primary bias (ignore WATCH_SHORT unless it's the only flag)
        $hasLong = count(array_filter($matched, fn ($m) => $m['direction'] === 'LONG')) > 0;
        $hasShort = count(array_filter($matched, fn ($m) => $m['direction'] === 'SHORT')) > 0;
        $hasWatch = count(array_filter($matched, fn ($m) => $m['direction'] === 'WATCH_SHORT')) > 0;

        $primaryBias = 'NONE';
        if ($hasLong && $hasShort) {
            $primaryBias = 'MIXED';
        } elseif ($hasLong) {
            $primaryBias = 'LONG';
        } elseif ($hasShort) {
            $primaryBias = 'SHORT';
        } elseif ($hasWatch) {
            $primaryBias = 'WATCH_GAP';
        }

        $record = EodNextDaySignal::updateOrCreate(
            ['symbol' => $symbol, 'signal_date' => $date],
            [
                'dow' => $dow,
                'dte' => $dte,
                'expiry_date' => $expiryDate,
                'spot_open' => round($spotOpen, 2),
                'spot_high' => round($spotHigh, 2),
                'spot_low' => round($spotLow, 2),
                'spot_close' => round($spotClose, 2),
                'day_range_pct' => round($rangePct, 4),
                'day_ret_pct' => round($dayRetPct, 4),
                'c2c_pct' => round($c2cPct, 4),
                'pcr_0915' => $pcr0915 !== null ? round($pcr0915, 4) : null,
                'pcr_1525' => $pcr1525 !== null ? round($pcr1525, 4) : null,
                'pcr_chg_day' => $pcrChgDay !== null ? round($pcrChgDay, 4) : null,
                'oi_imbal_30m' => $oiImbal30m !== null ? round($oiImbal30m, 4) : null,
                'atm_imbal_30m' => $atmImbal30m !== null ? round($atmImbal30m, 4) : null,
                'has_oi' => $hasOi,
                'fut_buildup_day' => $futBuildupDay,
                'fut_buildup_30m' => $futBuildup30m,
                'fut_ret_day_pct' => $futRetDayPct !== null ? round($futRetDayPct, 4) : null,
                'fut_oi_chg_day_pct' => $futOiChgDayPct !== null ? round($futOiChgDayPct, 4) : null,
                'has_fut' => $hasFut,
                'signal_count' => count($matched),
                'primary_bias' => $primaryBias,
                'matched_signals' => $matched,
            ]
        );

        return $record;
    }

    /**
     * Evaluate next-day outcomes for any unevaluated signal rows.
     */
    public function evaluateOutcomes(string $symbol = 'NIFTY'): int
    {
        $pending = EodNextDaySignal::where('symbol', $symbol)
            ->where('outcome_evaluated', false)
            ->orderBy('signal_date')
            ->get();

        $updated = 0;
        foreach ($pending as $row) {
            $sigDate = $row->signal_date->toDateString();
            $nextDate = $this->getNextSpotDate($sigDate, $symbol);
            if (!$nextDate) {
                continue;
            }
            $nb = $this->loadSpotBars($nextDate, $symbol);
            if (count($nb) < 10) {
                continue;
            }
            ksort($nb);
            $nOpen = reset($nb)['o'];
            $nClose = end($nb)['c'];
            $n0930 = $this->nearestBar($nb, '09:30', ['09:25', '09:35']);
            $n1000 = $this->nearestBar($nb, '10:00', ['09:55', '10:05']);

            $row->update([
                'next_trade_date' => $nextDate,
                'next_open' => round($nOpen, 2),
                'next_gap_pts' => $row->spot_close ? round($nOpen - (float) $row->spot_close, 2) : null,
                'next_0930_pts' => $n0930 ? round($n0930['c'] - $nOpen, 2) : null,
                'next_1000_pts' => $n1000 ? round($n1000['c'] - $nOpen, 2) : null,
                'next_o2c_pts' => round($nClose - $nOpen, 2),
                'outcome_evaluated' => true,
            ]);
            $updated++;
        }

        return $updated;
    }

    private function loadSpotBars(string $date, string $symbol): array
    {
        $rows = DB::table('expired_ohlc')
            ->where('underlying_symbol', $symbol)
            ->where('instrument_type', 'INDEX')
            ->where('interval', '5minute')
            ->whereBetween('timestamp', ["$date 09:15:00", "$date 15:35:00"])
            ->orderBy('timestamp')
            ->get(['timestamp', 'open', 'high', 'low', 'close']);

        $out = [];
        foreach ($rows as $r) {
            $out[substr($r->timestamp, 11, 5)] = [
                'o' => (float) $r->open,
                'h' => (float) $r->high,
                'l' => (float) $r->low,
                'c' => (float) $r->close,
            ];
        }

        // Live-day fallback to ohlc_5m_quotes if expired_ohlc doesn't have today yet
        if (empty($out) && Schema::hasTable('ohlc_5m_quotes')) {
            $qRows = DB::table('ohlc_5m_quotes')
                ->where('instrument_type', 'INDEX')
                ->where('trading_symbol', 'like', "%$symbol%")
                ->whereBetween('ts_at', ["$date 09:15:00", "$date 15:35:00"])
                ->orderBy('ts_at')
                ->get(['ts_at', 'open', 'high', 'low', 'close']);
            foreach ($qRows as $r) {
                $out[substr((string) $r->ts_at, 11, 5)] = [
                    'o' => (float) $r->open,
                    'h' => (float) $r->high,
                    'l' => (float) $r->low,
                    'c' => (float) $r->close,
                ];
            }
        }

        return $out;
    }

    private function loadOiBars(string $date, string $symbol): array
    {
        $rows = DB::table('oi_5m_summary')
            ->where('symbol', $symbol)
            ->where('trade_date', $date)
            ->orderBy('bar_time')
            ->get([
                'bar_time', 'expiry_date', 'spot_close', 'pcr_oi',
                'ce_oi', 'pe_oi', 'atm_ce_diff_oi', 'atm_pe_diff_oi',
            ]);

        $out = [];
        foreach ($rows as $r) {
            $out[$r->bar_time] = (array) $r;
        }
        return $out;
    }

    private function loadFutBars(string $date, string $symbol): array
    {
        $exp = DB::table('expired_ohlc')
            ->where('underlying_symbol', $symbol)
            ->where('instrument_type', 'FUT')
            ->where('interval', '5minute')
            ->where('expiry', '>=', $date)
            ->whereBetween('timestamp', ["$date 09:15:00", "$date 15:35:00"])
            ->orderBy('expiry')
            ->value('expiry');

        if (!$exp) {
            return [];
        }

        $rows = DB::table('expired_ohlc')
            ->where('underlying_symbol', $symbol)
            ->where('instrument_type', 'FUT')
            ->where('interval', '5minute')
            ->where('expiry', $exp)
            ->whereBetween('timestamp', ["$date 09:15:00", "$date 15:35:00"])
            ->orderBy('timestamp')
            ->get(['timestamp', 'open', 'high', 'low', 'close', 'open_interest']);

        $out = [];
        foreach ($rows as $r) {
            $out[substr($r->timestamp, 11, 5)] = [
                'o' => (float) $r->open,
                'h' => (float) $r->high,
                'l' => (float) $r->low,
                'c' => (float) $r->close,
                'oi' => (float) $r->open_interest,
            ];
        }
        return $out;
    }

    private function getPrevClose(string $date, string $symbol): ?float
    {
        $val = DB::table('expired_ohlc')
            ->where('underlying_symbol', $symbol)
            ->where('instrument_type', 'INDEX')
            ->where('interval', 'day')
            ->where('timestamp', '<', "$date 00:00:00")
            ->orderByDesc('timestamp')
            ->value('close');

        if ($val !== null) {
            return (float) $val;
        }

        $fb = DB::table('expired_ohlc')
            ->where('underlying_symbol', $symbol)
            ->where('instrument_type', 'INDEX')
            ->where('interval', '5minute')
            ->where('timestamp', '<', "$date 00:00:00")
            ->orderByDesc('timestamp')
            ->value('close');

        return $fb !== null ? (float) $fb : null;
    }

    private function getNextSpotDate(string $date, string $symbol): ?string
    {
        $ts = DB::table('expired_ohlc')
            ->where('underlying_symbol', $symbol)
            ->where('instrument_type', 'INDEX')
            ->where('interval', '5minute')
            ->where('timestamp', '>', "$date 23:59:59")
            ->orderBy('timestamp')
            ->value('timestamp');

        return $ts ? substr((string) $ts, 0, 10) : null;
    }

    private function nearestBar(array $bars, string $target, array $fallbacks): ?array
    {
        if (isset($bars[$target])) {
            return $bars[$target];
        }
        foreach ($fallbacks as $fb) {
            if (isset($bars[$fb])) {
                return $bars[$fb];
            }
        }
        return null;
    }

    private function imbal(float $a, float $b): float
    {
        $den = abs($a) + abs($b);
        return $den > 0 ? ($a - $b) / $den : 0.0;
    }

    private function classifyBuildup(float $pChg, float $oiChg): string
    {
        if ($pChg >= 0 && $oiChg >= 0) return 'Long Build';
        if ($pChg < 0 && $oiChg >= 0) return 'Short Build';
        if ($pChg >= 0 && $oiChg < 0) return 'Short Cover';
        return 'Long Unwind';
    }
}
