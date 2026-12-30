<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class UnifiedAlertLog extends Model
{
    protected $table = 'unified_alert_logs';

    protected $fillable = [
        'alert_key',
        'source',
        'alert_type',
        'symbol',
        'trade_date',
        'timeframe',
        'direction',
        'badge',
        'title',
        'detail',
        'reasons',
        'price',
        'bar_time',
        'payload',
        'triggered_at',
        'acknowledged_at',
    ];

    protected $casts = [
        'trade_date'      => 'date:Y-m-d',
        'reasons'         => 'array',
        'payload'         => 'array',
        'price'           => 'float',
        'triggered_at'    => 'datetime',
        'acknowledged_at' => 'datetime',
    ];

    /**
     * Centralized, idempotent helper to record any alert or investigation event.
     * Safe to call from controllers, jobs, commands, or API endpoints.
     */
    public static function record(array $data): self
    {
        $nowIst = Carbon::now('Asia/Kolkata');

        $source    = Str::upper(Str::limit((string) ($data['source'] ?? 'GENERAL'), 64, ''));
        $alertType = Str::upper(Str::limit((string) ($data['alert_type'] ?? 'ALERT'), 64, ''));
        $symbol    = Str::upper(Str::limit((string) ($data['symbol'] ?? 'NIFTY'), 32, ''));
        $tradeDate = !empty($data['trade_date'])
            ? Carbon::parse($data['trade_date'], 'Asia/Kolkata')->toDateString()
            : $nowIst->toDateString();
        $timeframe = Str::limit((string) ($data['timeframe'] ?? '5m'), 16, '');
        $title     = Str::limit(trim((string) ($data['title'] ?? 'Alert')), 255, '');
        $alertKey  = !empty($data['alert_key'])
            ? Str::limit((string) $data['alert_key'], 191, '')
            : null;

        $direction = null;
        if (!empty($data['direction'])) {
            $d = Str::upper((string) $data['direction']);
            $direction = match (true) {
                str_contains($d, 'BULL') || str_contains($d, 'LONG') || str_contains($d, 'BUY')  => 'BULLISH',
                str_contains($d, 'BEAR') || str_contains($d, 'SHORT') || str_contains($d, 'SELL') => 'BEARISH',
                default => 'NEUTRAL',
            };
        }

        $attributes = [
            'source'       => $source,
            'alert_type'   => $alertType,
            'symbol'       => $symbol,
            'trade_date'   => $tradeDate,
            'timeframe'    => $timeframe,
            'direction'    => $direction,
            'badge'        => isset($data['badge']) ? Str::limit((string) $data['badge'], 100, '') : null,
            'title'        => $title,
            'detail'       => isset($data['detail']) ? (string) $data['detail'] : null,
            'reasons'      => isset($data['reasons']) && is_array($data['reasons']) ? array_values($data['reasons']) : null,
            'price'        => isset($data['price']) && is_numeric($data['price']) ? (float) $data['price'] : null,
            'bar_time'     => isset($data['bar_time']) ? Str::limit((string) $data['bar_time'], 40, '') : null,
            'payload'      => isset($data['payload']) && is_array($data['payload']) ? $data['payload'] : null,
            'triggered_at' => !empty($data['triggered_at'])
                ? Carbon::parse($data['triggered_at'], 'Asia/Kolkata')
                : $nowIst,
        ];

        if ($alertKey) {
            $existingByKey = static::where('alert_key', $alertKey)->first();
            if ($existingByKey) {
                return $existingByKey;
            }
        }

        // Slot-level deduplication: prevent duplicate alerts for the same (trade_date, source, alert_type, symbol, bar_time, title)
        $barTime = $attributes['bar_time'] ?? null;
        $dupQuery = static::whereDate('trade_date', $tradeDate)
            ->where('source', $source)
            ->where('alert_type', $alertType)
            ->where('symbol', $symbol)
            ->where('title', $title);
        if ($barTime === null || $barTime === '') {
            $dupQuery->whereNull('bar_time');
        } else {
            $dupQuery->where('bar_time', $barTime);
        }
        $existingSlot = $dupQuery->first();
        if ($existingSlot) {
            return $existingSlot;
        }

        if ($alertKey) {
            $row = static::firstOrCreate(
                ['alert_key' => $alertKey],
                $attributes
            );
        } else {
            $row = static::create($attributes);
        }

        // Non-blocking real-time check for 2/3 or 3/3 A+ Confluence alerts (never blocks or alters existing alerts)
        if ($row->wasRecentlyCreated && $row->source !== 'A_PLUS_CONFLUENCE') {
            try {
                \App\Services\APlusConfluenceService::evaluateFromLog($row);
            } catch (\Throwable $e) {
                // Silent guard so primary alert recording never fails
            }
        }

        return $row;
    }

    /**
     * Recursion-free idempotent write helper used by APlusConfluenceService.
     */
    public static function createOrFirstSafe(string $alertKey, array $attributes): self
    {
        $attributes['alert_key'] = Str::limit($alertKey, 191, '');
        return static::firstOrCreate(
            ['alert_key' => $attributes['alert_key']],
            $attributes
        );
    }
}
