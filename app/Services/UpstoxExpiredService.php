<?php
// app/Services/UpstoxExpiredService.php
namespace App\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class UpstoxExpiredService
{
    protected string $baseUrl;
    protected string $token;

    public function __construct()
    {
        $token = Arr::random([
            config('services.upstox.access_token'),
        ]);

        $this->baseUrl = rtrim((string) config('services.upstox.base_url', 'https://api.upstox.com/v2'), '/');
        $this->token   = (string) $token;
    }

    public function setToken(?string $token): self
    {
        if ($token !== null && trim($token) !== '') {
            $this->token = trim($token);
        }

        return $this;
    }

    public function getToken(): string
    {
        return $this->token;
    }

    protected function client()
    {
        return Http::withToken($this->token)
                   ->acceptJson()
                   ->asJson()
                   ->timeout(30);
    }

    /**
     * Validate that the configured Upstox access token is active.
     */
    public function validateToken(): bool
    {
        if ($this->token === '') {
            return false;
        }

        $response = $this->client()->get($this->baseUrl . '/user/profile');

        return $response->successful();
    }

    /**
     * Execute a GET request with automatic 429 / 5xx retry and cooling backoff.
     */
    protected function getWithRetry(string $url, array $query = [], int $maxRetries = 6, int $postDelayUs = 400_000): Response
    {
        $attempt = 0;
        $cooldownSchedule = [15, 30, 60, 120, 180, 300];

        while (true) {
            $response = $this->client()->get($url, $query);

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

                Log::warning("Upstox API {$response->status()} on {$url}; cooling down {$sleepSeconds}s (attempt {$attempt}/{$maxRetries}).");
                sleep($sleepSeconds);
                continue;
            }

            if ($postDelayUs > 0) {
                usleep($postDelayUs);
            }

            return $response;
        }
    }

    public function getNiftyExpiries(): array
    {
        $url = $this->baseUrl . '/expired-instruments/expiries';

        $response = $this->getWithRetry($url, [
            'instrument_key' => 'NSE_INDEX|Nifty 50',
        ], 5, 200_000);

        $response->throw();

        return $response->json('data') ?? [];
    }

    public function getExpiredOptionContracts(string $expiry): array
    {
        $url = $this->baseUrl . '/expired-instruments/option/contract';

        $response = $this->getWithRetry($url, [
            'instrument_key' => 'NSE_INDEX|Nifty 50',
            'expiry_date'    => $expiry, // YYYY-MM-DD
        ], 5, 250_000);

        $response->throw();

        return $response->json('data') ?? [];
    }

    public function getExpiredFutureContracts(
        string $expiry,
        string $instrumentKey = 'NSE_INDEX|Nifty 50',
        bool $throwOnError = true
    ): array {
        $url = $this->baseUrl . '/expired-instruments/future/contract';

        $response = $this->getWithRetry($url, [
            'instrument_key' => $instrumentKey,
            'expiry_date'    => $expiry,
        ], 5, 250_000);

        if ($response->status() === 401 || $response->status() === 403) {
            $response->throw();
        }

        if ($response->failed()) {
            if ($throwOnError) {
                $response->throw();
            }

            return [];
        }

        return $response->json('data') ?? [];
    }

    public function getExpiredHistoricalCandles(
        string $instrumentKey,
        string $interval,
        string $fromDate,
        string $toDate
    ): array {
        $path = sprintf(
            '/expired-instruments/historical-candle/%s/%s/%s/%s',
            rawurlencode($instrumentKey),
            $interval,
            $toDate,
            $fromDate
        );

        $response = $this->getWithRetry($this->baseUrl . $path, [], 6, 400_000);
        $response->throw();

        return $response->json('data.candles') ?? [];
    }
}
