<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Operational / system status incident log (daemons, crons, feeds).
 * Intentionally kept separate from unified_alert_logs, which is strictly for trade-related alerts.
 */
class SystemStatusIncident extends Model
{
    protected $table = 'system_status_incidents';

    protected $fillable = [
        'component',
        'component_type',
        'status',
        'severity',
        'started_at',
        'last_seen_at',
        'recovered_at',
        'duration_sec',
        'reason',
        'details',
    ];

    protected $casts = [
        'started_at'   => 'datetime',
        'last_seen_at' => 'datetime',
        'recovered_at' => 'datetime',
        'duration_sec' => 'integer',
    ];

    /**
     * Open a new DOWN incident or update the currently open one for the same component.
     * Idempotent so 15s health polling never creates duplicate spam rows.
     */
    public static function openOrUpdate(
        string $component,
        string $componentType,
        string $severity,
        string $reason,
        ?string $details = null
    ): ?self {
        try {
            if (!Schema::hasTable('system_status_incidents')) {
                return null;
            }

            $now = Carbon::now('Asia/Kolkata');
            $component = Str::upper(Str::limit($component, 64, ''));
            $reason = Str::limit($reason, 255, '');

            $open = static::query()
                ->where('component', $component)
                ->where('status', 'DOWN')
                ->orderByDesc('id')
                ->first();

            if ($open) {
                $started = $open->started_at
                    ? Carbon::parse($open->started_at->format('Y-m-d H:i:s'), 'Asia/Kolkata')
                    : $now;
                $open->last_seen_at = $now;
                $open->duration_sec = max(0, (int) $started->diffInSeconds($now, false));
                $open->reason = $reason;
                if ($details !== null) {
                    $open->details = $details;
                }
                $open->save();
                return $open;
            }

            return static::create([
                'component'      => $component,
                'component_type' => Str::upper(Str::limit($componentType, 24, '')),
                'status'         => 'DOWN',
                'severity'       => Str::upper(Str::limit($severity, 16, '')),
                'started_at'     => $now,
                'last_seen_at'   => $now,
                'recovered_at'   => null,
                'duration_sec'   => 0,
                'reason'         => $reason,
                'details'        => $details,
            ]);
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Resolve any open DOWN incident for the given component.
     */
    public static function resolveIfOpen(string $component, ?string $recoveryNote = null): ?self
    {
        try {
            if (!Schema::hasTable('system_status_incidents')) {
                return null;
            }

            $now = Carbon::now('Asia/Kolkata');
            $component = Str::upper(Str::limit($component, 64, ''));

            $open = static::query()
                ->where('component', $component)
                ->where('status', 'DOWN')
                ->orderByDesc('id')
                ->first();

            if (!$open) {
                return null;
            }

            $started = $open->started_at
                ? Carbon::parse($open->started_at->format('Y-m-d H:i:s'), 'Asia/Kolkata')
                : $now;

            $open->status = 'RECOVERED';
            $open->recovered_at = $now;
            $open->last_seen_at = $now;
            $open->duration_sec = max(0, (int) $started->diffInSeconds($now, false));
            if ($recoveryNote) {
                $open->details = trim(($open->details ? $open->details . ' | ' : '') . $recoveryNote);
            }
            $open->save();

            return $open;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Format duration_sec as compact human-readable text (e.g. "45s", "2m 14s", "1h 5m").
     */
    public function getFormattedDurationAttribute(): string
    {
        $secs = (int) ($this->duration_sec ?? 0);
        if ($secs < 60) {
            return "{$secs}s";
        }
        $mins = intdiv($secs, 60);
        $rem = $secs % 60;
        if ($mins < 60) {
            return $rem > 0 ? "{$mins}m {$rem}s" : "{$mins}m";
        }
        $hrs = intdiv($mins, 60);
        $remM = $mins % 60;
        return $remM > 0 ? "{$hrs}h {$remM}m" : "{$hrs}h";
    }
}
