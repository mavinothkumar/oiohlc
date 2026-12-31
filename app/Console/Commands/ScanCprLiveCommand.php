<?php

namespace App\Console\Commands;

use App\Models\CprLevelAlert;
use App\Models\UnifiedAlertLog;
use App\Services\CprIntelligenceService;
use Illuminate\Console\Command;

class ScanCprLiveCommand extends Command
{
    protected $signature = 'cpr:scan-live
        {--date= : Trade date (YYYY-MM-DD), defaults to today IST}
        {--proximity=15 : Watch zone distance in points}
        {--all-touches : Also persist basic TOUCH_TEST events (default: persist all meaningful + touches)}';

    protected $description = 'Scan 1-minute NIFTY spot candles and DOM-30 snapshots against CPR/Pivot/PDH/PDL/PDC/VCPR levels and persist events to cpr_level_alerts & unified_alert_logs.';

    public function handle(CprIntelligenceService $service): int
    {
        $date = (string) ($this->option('date') ?: now('Asia/Kolkata')->toDateString());
        $proximity = max(3.0, min(100.0, (float) $this->option('proximity')));

        $data = $service->buildDashboard($date, $proximity);
        if (!empty($data['error'])) {
            $this->warn("cpr:scan-live skipped for {$date}: {$data['error']}");
            return self::SUCCESS;
        }

        $tradeDate = $data['meta']['trade_date'] ?? $date;
        $cpr = $data['cpr'] ?? [];
        $market = $data['market'] ?? [];
        $oi = $data['oi'] ?? [];
        $dom = $data['dom30'] ?? [];
        $events1m = $data['level_events_1m'] ?? [];

        $logged = 0;
        $skipped = 0;

        foreach ($events1m as $ev) {
            $eventType = (string) ($ev['event_type'] ?? 'TOUCH_TEST');
            $levelName = (string) ($ev['level_name'] ?? 'UNKNOWN');
            $bucket5m = (string) ($ev['bucket_5m'] ?? substr((string) $ev['minute_time'], 0, 5));
            $alertTime = (string) ($ev['minute_time'] ?? $bucket5m);
            $category = str_starts_with($levelName, 'VCPR_') ? 'VCPR_TOUCH' : 'LEVEL_DOM_REACTION';

            // Idempotent check on (trade_date, level_name, event_type, alert_time)
            $exists = CprLevelAlert::where('trade_date', $tradeDate)
                ->where('level_name', $levelName)
                ->where('event_type', $eventType)
                ->where('alert_time', $alertTime)
                ->exists();

            if (!$exists) {
                CprLevelAlert::create([
                    'trade_date' => $tradeDate,
                    'alert_time' => $alertTime,
                    'symbol' => 'NIFTY',
                    'category' => $category,
                    'event_type' => $eventType,
                    'severity' => $ev['severity'] ?? 'INFO',
                    'level_name' => $levelName,
                    'level_price' => $ev['level_price'] ?? null,
                    'spot_price' => $ev['spot_close'] ?? ($market['spot_ltp'] ?? null),
                    'futures_price' => $market['futures_ltp'] ?? null,
                    'distance_pts' => $ev['distance_pts'] ?? null,
                    'cpr_width_bucket' => $cpr['width_bucket'] ?? null,
                    'value_rel' => $cpr['value_rel'] ?? null,
                    'vwap_side' => $market['vwap_side'] ?? null,
                    'pcr_diff_oi' => $oi['pcr_diff_oi'] ?? null,
                    'obi_5' => $ev['obi_5'] ?? null,
                    'obi_30' => $ev['obi_30'] ?? null,
                    'net_delta' => $ev['net_delta'] ?? null,
                    'cvd' => $ev['cvd'] ?? null,
                    'iceberg_count' => (int) ($ev['iceberg_count'] ?? 0),
                    'reload_count' => (int) ($ev['reload_count'] ?? 0),
                    'sweep_count' => (int) ($ev['sweep_count'] ?? 0),
                    'spoof_count' => (int) ($ev['spoof_count'] ?? 0),
                    'bull_rev_prob' => $ev['bull_rev_prob'] ?? null,
                    'bear_rev_prob' => $ev['bear_rev_prob'] ?? null,
                    'wall_setup_signal' => $ev['wall_setup_signal'] ?? null,
                    'market_state' => $ev['market_state'] ?? null,
                    'direction' => ($ev['direction'] ?? '') === 'BULL' ? 'CE' : (($ev['direction'] ?? '') === 'BEAR' ? 'PE' : 'WATCH'),
                    'confidence_score' => (int) ($ev['confidence'] ?? 0),
                    'outcome' => 'PENDING',
                    'notes' => $ev['note'] ?? null,
                    'payload_json' => $ev,
                ]);
                $logged++;
            } else {
                $skipped++;
            }

            // Always persist meaningful events into centralized unified_alert_logs
            if ($eventType !== 'TOUCH_TEST') {
                $alertKey = "CPR1M|{$tradeDate}|{$bucket5m}|{$levelName}|{$eventType}";
                UnifiedAlertLog::record([
                    'alert_key' => $alertKey,
                    'source' => 'CPR_INTELLIGENCE',
                    'alert_type' => $eventType,
                    'symbol' => 'NIFTY',
                    'trade_date' => $tradeDate,
                    'timeframe' => '1m',
                    'direction' => $ev['direction'] ?? 'NEUTRAL',
                    'badge' => $ev['severity'] ?? 'WATCH',
                    'title' => "{$eventType} @ {$levelName} ({$ev['level_price']})",
                    'detail' => $ev['note'] ?? '',
                    'reasons' => [
                        "1m Candle {$alertTime}: O={$ev['spot_open']} H={$ev['spot_high']} L={$ev['spot_low']} C={$ev['spot_close']}",
                        "Wick U{$ev['upper_wick_pct']}% / L{$ev['lower_wick_pct']}%",
                        "5m Fwd Move: {$ev['fwd_5m_move']} pts",
                    ],
                    'price' => $ev['spot_close'] ?? null,
                    'bar_time' => $alertTime,
                    'payload' => $ev,
                ]);
            }
        }

        // Also persist any active PASS strategies (deduped by date + strategy + direction)
        foreach (($data['strategies'] ?? []) as $s) {
            if (($s['status'] ?? '') !== 'PASS') {
                continue;
            }
            $sCode = (string) ($s['code'] ?? '');
            $sDir = (string) ($s['direction'] ?? 'NEUTRAL');
            $barTime = (string) ($data['meta']['last_bar_time'] ?? '');

            $exists = CprLevelAlert::where('trade_date', $tradeDate)
                ->where('category', 'CPR_SIGNAL')
                ->where('strategy_code', $sCode)
                ->where('direction', $sDir)
                ->exists();

            if (!$exists) {
                CprLevelAlert::create([
                    'trade_date' => $tradeDate,
                    'alert_time' => $barTime,
                    'symbol' => 'NIFTY',
                    'category' => 'CPR_SIGNAL',
                    'event_type' => 'SETUP_PASS',
                    'severity' => $s['tier'] === 'TIER_S' ? 'TIER_S' : 'TIER_A',
                    'level_name' => $sCode,
                    'spot_price' => $market['spot_ltp'] ?? null,
                    'futures_price' => $market['futures_ltp'] ?? null,
                    'cpr_width_bucket' => $cpr['width_bucket'] ?? null,
                    'value_rel' => $cpr['value_rel'] ?? null,
                    'vwap_side' => $market['vwap_side'] ?? null,
                    'pcr_diff_oi' => $oi['pcr_diff_oi'] ?? null,
                    'obi_5' => $dom['obi_5'] ?? null,
                    'obi_10' => $dom['obi_10'] ?? null,
                    'obi_20' => $dom['obi_20'] ?? null,
                    'obi_30' => $dom['obi_30'] ?? null,
                    'net_delta' => $dom['min_net_delta'] ?? null,
                    'cvd' => $dom['cvd'] ?? null,
                    'iceberg_count' => (int) ($dom['iceberg_count'] ?? 0),
                    'reload_count' => (int) ($dom['reload_events_count'] ?? 0),
                    'sweep_count' => (int) ($dom['sweep_events_count'] ?? 0),
                    'spoof_count' => (int) ($dom['spoof_count'] ?? 0),
                    'bull_rev_prob' => $dom['bull_rev_prob'] ?? null,
                    'bear_rev_prob' => $dom['bear_rev_prob'] ?? null,
                    'market_state' => $dom['market_state'] ?? null,
                    'strategy_code' => $sCode,
                    'direction' => $sDir,
                    'suggested_mode' => $s['best_mode'] ?? null,
                    'option_strike' => $s['recommendation']['strike'] ?? null,
                    'option_type' => $s['recommendation']['option_type'] ?? null,
                    'confidence_score' => (int) round($s['stats']['dec_wr'] ?? 0),
                    'outcome' => 'PENDING',
                    'notes' => ($s['name'] ?? '') . ' — ' . ($s['recommendation']['label'] ?? ''),
                ]);
                $logged++;
            }

            UnifiedAlertLog::record([
                'alert_key' => "CPRSTRAT|{$tradeDate}|{$sCode}|{$sDir}",
                'source' => 'CPR_INTELLIGENCE',
                'alert_type' => 'SETUP_PASS',
                'symbol' => 'NIFTY',
                'trade_date' => $tradeDate,
                'timeframe' => '5m',
                'direction' => $sDir === 'CE' ? 'BULLISH' : ($sDir === 'PE' ? 'BEARISH' : 'NEUTRAL'),
                'badge' => $s['tier'] ?? 'TIER_A',
                'title' => "PASS: {$s['name']} ({$sDir})",
                'detail' => $s['recommendation']['label'] ?? '',
                'price' => $market['spot_ltp'] ?? null,
                'bar_time' => $barTime,
                'payload' => $s,
            ]);
        }

        $src = $data['meta']['data_source_1m'] ?? 'none';
        $bars1m = (int) ($data['meta']['bars_1m_count'] ?? 0);
        $this->info("cpr:scan-live [{$tradeDate}] 1m_src={$src} bars={$bars1m} events=" . count($events1m) . " logged={$logged} skipped={$skipped}");

        return self::SUCCESS;
    }
}
