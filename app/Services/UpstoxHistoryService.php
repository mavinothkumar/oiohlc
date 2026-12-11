<?php

// app/Services/UpstoxHistoryService.php
namespace App\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class UpstoxHistoryService
{
    protected string $baseUrl;
    protected string $token;

    public function __construct()
    {
        $this->baseUrl = 'https://api.upstox.com';
        $this->token   = (string) config('services.upstox.access_token');
    }

    public function setToken(?string $token): self
    {
        if ($token !== null && trim($token) !== '') {
            $this->token = trim($token);
        }

        return $this;
    }

    protected function client()
    {
        return Http::withToken($this->token)
                   ->acceptJson()
                   ->asJson()
                   ->timeout(30);
    }

    protected function getWithRetry(string $url, int $maxRetries = 6, int $postDelayUs = 250_000): Response
    {
        $attempt = 0;
        $cooldownSchedule = [15, 30, 60, 120, 180, 300];

        while (true) {
            $response = $this->client()->get($url);

            if ($response->status() === 429 || $response->serverError()) {
                $attempt++;
                if ($attempt > $maxRetries) {
                    return $response;
                }

                $retryAfter = (int) $response->header('Retry-After', 0);
                $scheduled  = $cooldownSchedule[$attempt - 1] ?? 300;
                $sleepSeconds = $response->status() === 429
                    ? max($retryAfter, $scheduled)
                    : min(30, (int) pow(2, $attempt));

                Log::warning("Upstox History API {$response->status()} on {$url}; cooling down {$sleepSeconds}s (attempt {$attempt}/{$maxRetries}).");
                sleep($sleepSeconds);
                continue;
            }

            if ($postDelayUs > 0) {
                usleep($postDelayUs);
            }

            return $response;
        }
    }

    /**
     * Get historical candles V3 for a given instrument and unit.
     *
     * @param  string      $instrumentKey  e.g. 'NSE_INDEX|Nifty 50'
     * @param  string      $unit           'days' or 'minutes'
     * @param  int|string  $interval       1 for days, 5 for 5min, etc.
     * @param  string      $fromDate       'YYYY-MM-DD'
     * @param  string      $toDate         'YYYY-MM-DD'
     * @return array        Array of candle arrays [ts, o, h, l, c, v, oi]
     */
    public function getHistoricalCandles(
        string $instrumentKey,
        string $unit,
        int|string $interval,
        string $fromDate,
        string $toDate
    ): array {
        $path = sprintf(
            '/v3/historical-candle/%s/%s/%s/%s/%s',
            rawurlencode($instrumentKey),
            $unit,
            $interval,
            $toDate,
            $fromDate
        );

        $response = $this->getWithRetry($this->baseUrl . $path);
        $response->throw();

        return $response->json('data.candles') ?? [];
    }
}
