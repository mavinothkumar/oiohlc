<?php

namespace App\Services;

use App\Models\FiiDiiFlow;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class FiiDiiCollectorService
{
    protected string $baseUrl = 'https://api.upstox.com/v2';

    /**
     * Fetch latest FII/DII rows from Upstox v2 and upsert into fii_dii_flows.
     */
    public function collectLatest(string $interval = '1D'): array
    {
        $token = (string) config('services.upstox.analytics_token', '');
        if ($token === '') {
            return ['ok' => false, 'upserted' => 0, 'error' => 'Upstox analytics_token not configured'];
        }

        try {
            $client = Http::withToken($token)->acceptJson()->timeout(12);
            $fiiRes = $client->get($this->baseUrl . '/market/fii?data_type=NSE_EQ%7CCASH&data_type=NSE_FO%7CINDEX_FUTURES&interval=' . urlencode($interval));
            $diiRes = $client->get($this->baseUrl . '/market/dii?data_type=NSE_EQ%7CCASH&interval=' . urlencode($interval));

            $fiiData = $fiiRes->successful() ? $fiiRes->json('data', []) : [];
            $diiData = $diiRes->successful() ? $diiRes->json('data', []) : [];

            $byDate = [];

            foreach ($fiiData['NSE_EQ|CASH'] ?? [] as $row) {
                $date = $this->tsToDate($row['time_stamp'] ?? null);
                if (!$date) continue;
                $buy = (float) ($row['buy_amount'] ?? 0);
                $sell = (float) ($row['sell_amount'] ?? 0);
                $byDate[$date]['trade_date'] = $date;
                $byDate[$date]['fii_cash_buy'] = round($buy, 2);
                $byDate[$date]['fii_cash_sell'] = round($sell, 2);
                $byDate[$date]['fii_cash_net'] = round($buy - $sell, 2);
                $byDate[$date]['raw_payload']['fii_cash'] = $row;
            }

            foreach ($fiiData['NSE_FO|INDEX_FUTURES'] ?? [] as $row) {
                $date = $this->tsToDate($row['time_stamp'] ?? null);
                if (!$date) continue;
                $buy = (float) ($row['buy_amount'] ?? 0);
                $sell = (float) ($row['sell_amount'] ?? 0);
                $longC = (int) ($row['total_long_contracts'] ?? 0);
                $shortC = (int) ($row['total_short_contracts'] ?? 0);
                $totalC = $longC + $shortC;

                $byDate[$date]['trade_date'] = $date;
                $byDate[$date]['fii_idx_fut_buy'] = round($buy, 2);
                $byDate[$date]['fii_idx_fut_sell'] = round($sell, 2);
                $byDate[$date]['fii_idx_fut_net'] = round($buy - $sell, 2);
                $byDate[$date]['fii_idx_fut_long_contracts'] = $longC;
                $byDate[$date]['fii_idx_fut_short_contracts'] = $shortC;
                $byDate[$date]['fii_idx_fut_long_pct'] = $totalC > 0 ? round(($longC / $totalC) * 100, 1) : null;
                $byDate[$date]['raw_payload']['fii_idx_fut'] = $row;
            }

            foreach ($diiData['NSE_EQ|CASH'] ?? [] as $row) {
                $date = $this->tsToDate($row['time_stamp'] ?? null);
                if (!$date) continue;
                $buy = (float) ($row['buy_amount'] ?? 0);
                $sell = (float) ($row['sell_amount'] ?? 0);
                $byDate[$date]['trade_date'] = $date;
                $byDate[$date]['dii_cash_buy'] = round($buy, 2);
                $byDate[$date]['dii_cash_sell'] = round($sell, 2);
                $byDate[$date]['dii_cash_net'] = round($buy - $sell, 2);
                $byDate[$date]['raw_payload']['dii_cash'] = $row;
            }

            $upserted = 0;
            foreach ($byDate as $date => $attrs) {
                FiiDiiFlow::updateOrCreate(['trade_date' => $date], $attrs);
                $upserted++;
            }

            return ['ok' => $upserted > 0, 'upserted' => $upserted, 'error' => null];
        } catch (\Throwable $e) {
            Log::warning('FiiDiiCollectorService failed: ' . $e->getMessage());
            return ['ok' => false, 'upserted' => 0, 'error' => $e->getMessage()];
        }
    }

    protected function tsToDate(mixed $ts): ?string
    {
        if (!is_numeric($ts) || (float) $ts <= 0) {
            return null;
        }
        return Carbon::createFromTimestampMs((int) $ts, 'Asia/Kolkata')->toDateString();
    }
}
