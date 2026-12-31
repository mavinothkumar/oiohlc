<?php

namespace App\Services;

use App\Models\ZeroClickAlertLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ZeroClickBridgeService
{
    protected string $webhookUrl;
    protected string $statusUrl;
    protected string $token;

    public function __construct()
    {
        $this->webhookUrl = (string) env('ZEROCLICK_WEBHOOK_URL', 'https://0click.in/api/webhook/tradingview');
        $this->statusUrl  = str_replace('/api/webhook/tradingview', '/api/webhook/position-status', $this->webhookUrl);
        $this->token      = (string) env('ZEROCLICK_WEBHOOK_TOKEN', '');
    }

    /**
     * Dispatch a V2 Entry (chosen single leg) to 0click.in.
     */
    public function dispatchEntry(array $data): array
    {
        $direction = strtoupper((string) ($data['direction'] ?? 'BULL'));
        $signalAction = ($direction === 'BULL') ? 'BUY' : 'SELL';
        $mode = strtoupper((string) ($data['mode'] ?? 'SIMULATION'));
        $mode = in_array($mode, ['LIVE', 'SIMULATION'], true) ? $mode : 'SIMULATION';

        $rawTier = strtoupper((string) ($data['grade'] ?? $data['tier'] ?? 'STANDARD'));
        $grade = match (true) {
            str_contains($rawTier, 'DIAMOND') || str_contains($rawTier, 'ELITE') => 'DIAMOND',
            str_contains($rawTier, 'GOLD') || str_contains($rawTier, 'HIGH') => 'GOLD',
            default => 'SILVER',
        };
        $rawSetupTier = strtoupper((string) ($data['setup_tier'] ?? 'TIER_B'));
        $setupTier = in_array($rawSetupTier, ['TIER_S', 'TIER_A', 'TIER_B', 'TIER_C'], true) ? $rawSetupTier : 'TIER_B';

        // Enforce manual tier allowlist (from UI toggle payload if provided, else optional .env fallback)
        $validTiers = ['TIER_S', 'TIER_A', 'TIER_B', 'TIER_C'];
        $allowedTiers = null;
        if (array_key_exists('allowed_tiers', $data) && is_array($data['allowed_tiers'])) {
            $allowedTiers = array_values(array_intersect(
                $validTiers,
                array_map(fn($t) => strtoupper(trim((string) $t)), $data['allowed_tiers'])
            ));
        } elseif (($envTiers = trim((string) env('ZEROCLICK_ALLOWED_TIERS', ''))) !== '') {
            $allowedTiers = array_values(array_intersect(
                $validTiers,
                array_map(fn($t) => strtoupper(trim((string) $t)), explode(',', $envTiers))
            ));
        }
        if ($allowedTiers !== null && !in_array($setupTier, $allowedTiers, true)) {
            $allowedLabel = empty($allowedTiers) ? 'NONE' : implode(', ', $allowedTiers);
            return [
                'success' => false,
                'skipped' => true,
                'setup_tier' => $setupTier,
                'allowed_tiers' => $allowedTiers,
                'message' => "Skipped 0click.in dispatch: {$setupTier} is disabled (allowed: {$allowedLabel}).",
            ];
        }

        $setupTierBadge = (string) ($data['setup_tier_badge'] ?? str_replace('_', ' ', $setupTier));
        $signalMeta = [
            'setup_tier'        => $setupTier,
            'setup_tier_badge'  => $setupTierBadge,
            'setup_tier_wr'     => (string) ($data['setup_tier_wr'] ?? ''),
            'setup_tier_reason' => (string) ($data['setup_tier_reason'] ?? ''),
            'grade'             => $grade,
            'grade_badge'       => (string) ($data['grade_badge'] ?? $grade),
            'grade_rank'        => isset($data['grade_rank']) ? (int) $data['grade_rank'] : ($grade === 'DIAMOND' ? 3 : ($grade === 'GOLD' ? 2 : 1)),
            'confidence_pct'    => isset($data['confidence_pct']) && $data['confidence_pct'] !== '' ? (float) $data['confidence_pct'] : null,
            'live30_score'      => isset($data['live30_score']) && $data['live30_score'] !== '' ? (float) $data['live30_score'] : null,
            'setup_type'        => (string) ($data['setup_type'] ?? 'STANDARD'),
            'engine_version'    => (string) ($data['engine_version'] ?? 'V1'),
            'win_rate_label'    => (string) ($data['win_rate_label'] ?? 'STANDARD'),
            'rec_lots'          => isset($data['rec_lots']) ? (int) $data['rec_lots'] : max(1, (int) ($data['lots'] ?? 1)),
            'factors'           => is_array($data['factors'] ?? null) ? $data['factors'] : [],
        ];

        $optSlPts = (isset($data['opt_sl_pts']) && is_numeric($data['opt_sl_pts']) && (float) $data['opt_sl_pts'] > 0)
            ? round((float) $data['opt_sl_pts'], 2)
            : 30.0;

        $payload = [
            'action'            => $signalAction,
            'order_side'        => strtoupper((string) ($data['order_side'] ?? 'BUY')),
            'symbol'            => 'NIFTY',
            'strike'            => (int) ($data['strike'] ?? 0),
            'opt_type'          => strtoupper((string) ($data['opt_type'] ?? 'CE')),
            'price'             => (float) ($data['entry_spot'] ?? 0),
            'sl'                => 0,
            'tp'                => 0,
            'sl_points'         => $optSlPts,
            'tp_points'         => 0,
            'protection_basis'  => 'STRIKE',
            'lots'              => max(1, (int) ($data['lots'] ?? 1)),
            'product'           => (string) ($data['product'] ?? 'MARGIN'),
            'mode'              => $mode,
            'category'          => 'OIOHLC_MTF_V2_AUTO',
            'engine_version'    => $signalMeta['engine_version'],
            'setup_type'        => $signalMeta['setup_type'],
            'setup_tier'        => $signalMeta['setup_tier'],
            'setup_tier_badge'  => $signalMeta['setup_tier_badge'],
            'setup_tier_wr'     => $signalMeta['setup_tier_wr'],
            'setup_tier_reason' => $signalMeta['setup_tier_reason'],
            'grade'             => $signalMeta['grade'],
            'grade_badge'      => $signalMeta['grade_badge'],
            'grade_rank'       => $signalMeta['grade_rank'],
            'confidence_pct'   => $signalMeta['confidence_pct'],
            'live30_score'     => $signalMeta['live30_score'],
            'win_rate_label'   => $signalMeta['win_rate_label'],
            'rec_lots'         => $signalMeta['rec_lots'],
            'factors'          => $signalMeta['factors'],
            'signal_meta'      => $signalMeta,
            'client_trade_uid' => (string) ($data['trade_uid'] ?? ''),
            'entry_reason'     => (string) ($data['entry_reason'] ?? ''),
        ];

        $log = $this->createLog('ENTRY_' . $payload['order_side'], $data, $payload, $mode);
        return $this->postToZeroClick($log, $payload);
    }

    /**
     * Query 0click.in to verify whether a strike/position is still open (and log request/response).
     */
    public function checkPositionExists(array $data): array
    {
        $mode = strtoupper((string) ($data['mode'] ?? 'SIMULATION'));
        $mode = in_array($mode, ['LIVE', 'SIMULATION'], true) ? $mode : 'SIMULATION';
        $startTime = microtime(true);

        $query = array_filter([
            'strike'           => (int) ($data['strike'] ?? 0),
            'opt_type'         => strtoupper((string) ($data['opt_type'] ?? '')),
            'client_trade_uid' => (string) ($data['trade_uid'] ?? ''),
            'mode'             => $mode,
            'category'         => 'OIOHLC_MTF_V2_AUTO',
        ]);

        $log = $this->createLog('CHECK_POSITION', $data, $query, $mode, $this->statusUrl);

        try {
            $resp = Http::timeout(8)
                ->withHeaders($this->buildHeaders())
                ->get($this->statusUrl, $query);

            $latencyMs = round((microtime(true) - $startTime) * 1000, 2);
            $statusCode = $resp->status();
            $body = $resp->json() ?: ['raw' => $resp->body()];

            if (!$resp->successful()) {
                $log->update([
                    'api_status_code' => $statusCode,
                    'api_response'    => $body,
                    'latency_ms'      => $latencyMs,
                    'dispatched_at'   => Carbon::now('Asia/Kolkata'),
                    'status'          => 'FAILED',
                ]);
                return [
                    'success' => false,
                    'is_open' => null,
                    'status'  => $statusCode,
                    'message' => $body['message'] ?? "Status check failed ({$statusCode})",
                ];
            }

            $isOpen = (bool) ($body['is_open'] ?? false);
            $log->update([
                'api_status_code' => $statusCode,
                'api_response'    => $body,
                'latency_ms'      => $latencyMs,
                'dispatched_at'   => Carbon::now('Asia/Kolkata'),
                'status'          => $isOpen ? 'OPEN' : 'CLOSED',
            ]);

            return [
                'success'        => true,
                'is_open'        => $isOpen,
                'trading_symbol' => $body['trading_symbol'] ?? null,
                'net_qty'        => (int) ($body['net_qty'] ?? 0),
                'body'           => $body,
            ];
        } catch (\Throwable $e) {
            $latencyMs = round((microtime(true) - $startTime) * 1000, 2);
            $log->update([
                'api_status_code' => 500,
                'api_response'    => ['error' => $e->getMessage()],
                'latency_ms'      => $latencyMs,
                'dispatched_at'   => Carbon::now('Asia/Kolkata'),
                'status'          => 'FAILED',
            ]);
            Log::warning('ZeroClickBridgeService checkPositionExists error: ' . $e->getMessage());
            return [
                'success' => false,
                'is_open' => null,
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * Pre-verify position existence on 0click.in, then close only if still open.
     */
    public function dispatchExit(array $data): array
    {
        $mode = strtoupper((string) ($data['mode'] ?? 'SIMULATION'));
        $mode = in_array($mode, ['LIVE', 'SIMULATION'], true) ? $mode : 'SIMULATION';
        $exitReason = mb_substr(trim((string) ($data['exit_reason'] ?? 'OI_V2_EXIT')), 0, 60);

        $check = $this->checkPositionExists($data);
        if ($check['success'] && $check['is_open'] === false) {
            $payload = [
                'action'           => 'CLOSE',
                'strike'           => (int) ($data['strike'] ?? 0),
                'opt_type'         => strtoupper((string) ($data['opt_type'] ?? '')),
                'mode'             => $mode,
                'client_trade_uid' => (string) ($data['trade_uid'] ?? ''),
                'exit_reason'      => $exitReason,
            ];
            $log = $this->createLog('EXIT_SKIPPED_CLOSED', $data, $payload, $mode);
            $log->update([
                'status'           => 'ALREADY_CLOSED',
                'api_status_code'  => 200,
                'api_response'     => ['message' => 'Position already closed on 0click.in (manual/external exit). Skipped close order.'],
                'dispatched_at'    => Carbon::now('Asia/Kolkata'),
            ]);

            return [
                'success'        => true,
                'already_closed' => true,
                'message'        => 'Position already closed on 0click.in — exit skipped safely.',
            ];
        }

        $lotsToExit = (int) ($data['lots'] ?? $data['exit_lots'] ?? 0);
        $milestoneKey = trim((string) ($data['milestone_key'] ?? ''));

        $payload = [
            'action'           => 'CLOSE',
            'symbol'           => 'NIFTY',
            'strike'           => (int) ($data['strike'] ?? 0),
            'opt_type'         => strtoupper((string) ($data['opt_type'] ?? '')),
            'price'            => (float) ($data['exit_spot'] ?? 0),
            'mode'             => $mode,
            'category'         => 'OIOHLC_MTF_V2_AUTO',
            'client_trade_uid' => (string) ($data['trade_uid'] ?? ''),
            'exit_reason'      => $exitReason,
        ];
        if ($lotsToExit > 0) {
            $payload['lots'] = $lotsToExit;
        }
        if ($milestoneKey !== '') {
            $payload['milestone_key'] = $milestoneKey;
        }

        $logType = $lotsToExit > 0 ? 'PARTIAL_EXIT' : 'EXIT_CLOSE';
        $log = $this->createLog($logType, $data, $payload, $mode);
        return $this->postToZeroClick($log, $payload);
    }

    /**
     * Sync trailing Stop Loss to 0click.in when V2 trails SL.
     * Option A: 0click.in holds a fixed strike-based emergency SL (fill ± opt_sl_pts),
     * while OIOHLC manages T1/T2 partial exits and trailing exits via CLOSE.
     */
    public function syncTrailingSl(array $data): array
    {
        return [
            'success' => true,
            'skipped' => true,
            'message' => 'Option A active: 0click.in retains fixed strike SL shield; OIOHLC manages trailing/target exits.',
        ];
    }

    /**
     * Resend an existing ZeroClickAlertLog entry by ID and update its status/response.
     */
    public function resendLog(int $id): array
    {
        $log = ZeroClickAlertLog::find($id);
        if (!$log) {
            return ['success' => false, 'status_code' => 404, 'message' => "Log #{$id} not found."];
        }

        $payload = is_array($log->payload) ? $log->payload : [];
        $endpoint = (string) ($log->endpoint_url ?: $this->webhookUrl);

        if (strtoupper((string) $log->action) === 'CHECK_POSITION' || str_contains($endpoint, 'position-status')) {
            $startTime = microtime(true);
            try {
                $resp = Http::timeout(8)
                    ->withHeaders($this->buildHeaders())
                    ->get($endpoint, $payload);

                $latencyMs = round((microtime(true) - $startTime) * 1000, 2);
                $statusCode = $resp->status();
                $body = $resp->json() ?: ['raw' => $resp->body()];
                $ok = $resp->successful();
                $isOpen = (bool) ($body['is_open'] ?? false);

                $log->update([
                    'api_status_code' => $statusCode,
                    'api_response'    => $body,
                    'latency_ms'      => $latencyMs,
                    'dispatched_at'   => Carbon::now('Asia/Kolkata'),
                    'status'          => $ok ? ($isOpen ? 'OPEN' : 'CLOSED') : 'FAILED',
                ]);

                return [
                    'success'     => $ok,
                    'status_code' => $statusCode,
                    'latency_ms'  => $latencyMs,
                    'response'    => $body,
                    'message'     => $body['message'] ?? ($ok ? ($isOpen ? 'Position OPEN' : 'Position CLOSED') : "HTTP {$statusCode}"),
                ];
            } catch (\Throwable $e) {
                $latencyMs = round((microtime(true) - $startTime) * 1000, 2);
                $log->update([
                    'api_status_code' => 500,
                    'api_response'    => ['error' => $e->getMessage()],
                    'latency_ms'      => $latencyMs,
                    'dispatched_at'   => Carbon::now('Asia/Kolkata'),
                    'status'          => 'FAILED',
                ]);
                return ['success' => false, 'status_code' => 500, 'latency_ms' => $latencyMs, 'message' => $e->getMessage()];
            }
        }

        return $this->postToZeroClick($log, $payload);
    }

    protected function buildHeaders(): array
    {
        $headers = [
            'Content-Type' => 'application/json',
            'Accept'       => 'application/json',
        ];
        if (!empty($this->token)) {
            $headers['X-Webhook-Token'] = $this->token;
            $headers['X-API-KEY']       = $this->token;
            $headers['Authorization']   = 'Bearer ' . $this->token;
        }
        return $headers;
    }

    protected function createLog(string $actionLabel, array $data, array $payload, string $mode, ?string $endpointUrl = null): ZeroClickAlertLog
    {
        $now = Carbon::now('Asia/Kolkata');
        return ZeroClickAlertLog::create([
            'triggered_at' => $now,
            'trade_date'   => $now->toDateString(),
            'candle_time'  => (string) ($data['candle_time'] ?? $now->format('H:i')),
            'signal'       => substr(strtoupper((string) ($data['direction'] ?? 'BULL')), 0, 16),
            'action'       => substr($actionLabel, 0, 30),
            'symbol'       => 'NIFTY',
            'instrument'   => substr(strtoupper((string) ($data['opt_type'] ?? $data['instrument'] ?? '')), 0, 10),
            'strike'       => (int) ($data['strike'] ?? 0),
            'spot_price'   => (float) ($data['entry_spot'] ?? $data['exit_spot'] ?? $data['current_spot'] ?? 0),
            'sl_price'     => (float) ($data['sl_spot'] ?? 0),
            'tp_price'     => (float) ($data['tp_spot'] ?? 0),
            'lots'         => max(1, (int) ($data['lots'] ?? 1)),
            'mode'         => $mode,
            'product'      => (string) ($data['product'] ?? 'MARGIN'),
            'category'     => 'OIOHLC_MTF_V2_AUTO',
            'payload'      => $payload,
            'status'       => 'PENDING',
            'endpoint_url' => $endpointUrl ?: $this->webhookUrl,
        ]);
    }

    protected function postToZeroClick(ZeroClickAlertLog $log, array $payload): array
    {
        $startTime = microtime(true);
        if (!empty($this->token) && !isset($payload['secret'])) {
            $payload['secret'] = $this->token;
        }

        try {
            $resp = Http::timeout(10)
                ->withHeaders($this->buildHeaders())
                ->post($this->webhookUrl, $payload);

            $latencyMs = round((microtime(true) - $startTime) * 1000, 2);
            $statusCode = $resp->status();
            $body = $resp->json() ?: ['raw' => $resp->body()];
            $remoteStatus = strtoupper((string) ($body['status'] ?? ''));

            // Map remote 0click.in outcome accurately even when HTTP 200 is returned
            $isAlreadyClosed = ($remoteStatus === 'ALREADY_CLOSED');
            $isDuplicate = ($remoteStatus === 'DUPLICATE_IGNORED');
            $isIgnoredOrWarn = in_array($remoteStatus, ['IGNORED', 'WARNING', 'ERROR', 'REJECTED', 'UNAUTHORIZED'], true);
            $ok = $resp->successful() && !$isIgnoredOrWarn;

            $logStatus = match (true) {
                !$resp->successful() || $remoteStatus === 'ERROR' || $remoteStatus === 'REJECTED' || $remoteStatus === 'UNAUTHORIZED' => 'FAILED',
                $isAlreadyClosed => 'ALREADY_CLOSED',
                $isDuplicate     => 'DUPLICATE_IGNORED',
                $remoteStatus === 'IGNORED' => 'IGNORED',
                $remoteStatus === 'WARNING' => 'WARNING',
                default          => 'SENT',
            };

            $log->update([
                'api_status_code' => $statusCode,
                'api_response'    => $body,
                'latency_ms'      => $latencyMs,
                'dispatched_at'   => Carbon::now('Asia/Kolkata'),
                'status'          => $logStatus,
            ]);

            return [
                'success'        => $ok,
                'already_closed' => $isAlreadyClosed,
                'status_code'    => $statusCode,
                'response'       => $body,
                'latency_ms'     => $latencyMs,
                'message'        => $body['message'] ?? ($ok ? 'Dispatched to 0click.in' : "HTTP {$statusCode} ({$logStatus})"),
            ];
        } catch (\Throwable $e) {
            $latencyMs = round((microtime(true) - $startTime) * 1000, 2);
            $log->update([
                'api_status_code' => 500,
                'api_response'    => ['error' => $e->getMessage()],
                'latency_ms'      => $latencyMs,
                'dispatched_at'   => Carbon::now('Asia/Kolkata'),
                'status'          => 'FAILED',
            ]);

            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }
}
