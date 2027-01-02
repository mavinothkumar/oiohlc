<?php

namespace App\Console\Commands;

use App\Models\SystemStatusIncident;
use App\Models\UnifiedAlertLog;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

class BackupLiveDataCommand extends Command
{
    protected $signature = 'backup:live-data
        {--days= : Number of daily backup folders to keep (default env BACKUP_RETENTION_DAYS or 3)}
        {--tier1-only : Back up only Tier 1 core live-only tables (skip large option_chains_history/ohlc_live_snapshots/option_chains_3m)}
        {--dry-run : List tables, sizes, and target OneDrive path without creating a backup}';

    protected $description = 'Stream-compress live-only (non-broker-recoverable) MySQL tables to OneDrive with rolling retention';

    /**
     * Tier 1: Irreplaceable live-only tables (~350 MB raw -> ~40-60 MB gzipped).
     */
    protected array $tier1Tables = [
        // 30-DOM & Order Flow
        'order_flow_dom_snapshots_1m',
        'order_flow_dom_snapshots_1m_history',
        'order_flow_5m_candles',
        'order_flow_5m_candles_history',
        'order_flow_session_summaries',
        'order_flow_session_summaries_history',
        'order_flow_traded_volumes',
        'order_flow_micro_events',
        'order_flow_dynamic_levels',
        'order_flow_intelligence_snapshots',
        'order_flow_lab_snapshots',
        'volume_profile_shape_snapshots',

        // Futures & Story Snapshots
        'future_5m_flow_candles',
        'market_story_5m_snapshots',
        'dual_confluence_5m_snapshots',
        'top8_oi_slots',
        'oi_5m_summary',

        // Alerts, Signals & Audit Logs
        'unified_alert_logs',
        'order_flow_alert_logs',
        'order_flow_liquidity_alerts',
        'order_flow_liquidity_alerts_history',
        'order_flow_signal_logs',
        'order_flow_lab_alerts',
        'gamma_blast_alert_logs',
        'cpr_level_alerts',
        'zero_click_alert_logs',
        'v2_video_testing_alerts',
        'trend_level_testing_alerts',
        'nifty_trend_level_events',
        'eod_next_day_signals',
        'market_switch_events',
        'market_switch_states',
        'alert_daily_scorecards',
        'alert_tuning_findings',
        'alert_source_classifications',
        'system_status_incidents',

        // Trades, Backtests, Journals & Settings
        'auto_trade_v2_trades',
        'auto_trade_v2_days',
        'v2_session_trades',
        'v2_candle_decision_logs',
        'trade_engine_settings',
        'bnf_v2_ui_settings',
        'order_flow_lab_settings',
        'sim_orders',
        'sim_positions',
        'sim_trade_notes',
        'positions',
        'position_legs',
        'entries',
        'strategy_panels',
        'strategy_panel_legs',
        'strategy_call_logs',
        'straddle_entries',
        'straddle_entry_slots',
        'backtest_strategies',
        'backtest_trades',
        'unified_backtest_trades',

        // External / Non-Broker Data
        'fii_dii_flows',
        'market_news_items',
        'market_economic_events',
        'market_daily_briefings',
        'pre_market_outlooks',
        'daily_trend',
        'daily_trend_meta',
        'bias_snapshots',
        'index_gap',
        'nse_atm_day_data',
    ];

    /**
     * Tier 2: Large live-only historical tables (~6.6 GB raw, compressed on the fly).
     */
    protected array $tier2Tables = [
        'option_chains_history',
        'option_chains',
        'ohlc_live_snapshots',
        'option_chains_3m',
    ];

    public function handle(): int
    {
        @set_time_limit(0);

        $now = Carbon::now('Asia/Kolkata');
        $today = $now->toDateString();
        $stamp = $now->format('Y-m-d_His');
        $tier1Only = (bool) $this->option('tier1-only');
        $dryRun = (bool) $this->option('dry-run');
        $retentionDays = max(1, (int) ($this->option('days') ?: env('BACKUP_RETENTION_DAYS', 3)));

        $oneDriveBase = rtrim((string) env('BACKUP_ONEDRIVE_PATH', 'D:\\OneDrive - Buffercode\\0iohlc\\db-backup'), '\\/');
        $targetDir = $oneDriveBase . DIRECTORY_SEPARATOR . $today;
        $tmpDir = rtrim(sys_get_temp_dir(), '\\/') . DIRECTORY_SEPARATOR . 'oiohlc-backups-tmp';
        $scopeTag = $tier1Only ? 'tier1' : 'full';
        $fileName = "oiohlc_live_{$scopeTag}_{$stamp}.sql.gz";
        $tmpFile = $tmpDir . DIRECTORY_SEPARATOR . $fileName;
        $finalFile = $targetDir . DIRECTORY_SEPARATOR . $fileName;
        $manifestFile = $targetDir . DIRECTORY_SEPARATOR . 'manifest.json';

        $mysqldump = $this->resolveMysqldumpPath();
        if (! $mysqldump) {
            $msg = 'mysqldump.exe not found. Set MYSQLDUMP_PATH in .env.';
            $this->error($msg);
            $this->recordFailure($today, $msg);
            return self::FAILURE;
        }

        // Filter to existing tables only (avoids broken/orphaned tables like expiries)
        $candidateTables = $tier1Only
            ? $this->tier1Tables
            : array_merge($this->tier1Tables, $this->tier2Tables);

        $tables = [];
        $missing = [];
        foreach (array_unique($candidateTables) as $table) {
            if (Schema::hasTable($table)) {
                $tables[] = $table;
            } else {
                $missing[] = $table;
            }
        }

        if (empty($tables)) {
            $msg = 'No live-only tables found to back up.';
            $this->error($msg);
            $this->recordFailure($today, $msg);
            return self::FAILURE;
        }

        // Fetch approximate sizes from information_schema
        $dbName = config('database.connections.mysql.database');
        $sizeMap = [];
        $totalMb = 0.0;
        try {
            $placeholders = implode(',', array_fill(0, count($tables), '?'));
            $params = array_merge([$dbName], $tables);
            $rows = DB::select(
                "SELECT TABLE_NAME, TABLE_ROWS, ROUND((DATA_LENGTH + INDEX_LENGTH)/1024/1024, 2) AS SIZE_MB
                 FROM information_schema.TABLES
                 WHERE TABLE_SCHEMA = ? AND TABLE_NAME IN ({$placeholders})",
                $params
            );
            foreach ($rows as $r) {
                $mb = (float) $r->SIZE_MB;
                $sizeMap[$r->TABLE_NAME] = [
                    'rows' => (int) $r->TABLE_ROWS,
                    'size_mb' => $mb,
                ];
                $totalMb += $mb;
            }
        } catch (\Throwable $e) {
            // Non-fatal; continue without estimates
        }

        $this->info("[" . $now->format('Y-m-d H:i:s') . " IST] Live Data Backup ({$scopeTag})");
        $this->line("mysqldump : {$mysqldump}");
        $this->line("Target    : {$finalFile}");
        $this->line("Retention : Keep last {$retentionDays} backup date folder(s)");
        $this->line("Tables    : " . count($tables) . " (est. " . round($totalMb, 2) . " MB raw)" . ($missing ? " · skipped missing: " . implode(', ', $missing) : ''));

        if ($dryRun) {
            $this->info('[DRY RUN] No files written.');
            return self::SUCCESS;
        }

        // Ensure staging and target directories exist
        if (! File::isDirectory($tmpDir)) {
            File::makeDirectory($tmpDir, 0755, true);
        }
        if (! File::isDirectory($targetDir)) {
            File::makeDirectory($targetDir, 0755, true);
        }

        // Build mysqldump command (read credentials from MySQL config)
        $conn = config('database.connections.mysql');
        $host = $conn['host'] ?? '127.0.0.1';
        $port = $conn['port'] ?? '3306';
        $user = $conn['username'] ?? 'root';
        $pass = $conn['password'] ?? '';

        // Write temporary option file so password is never exposed in CLI args/process list
        $cnfFile = $tmpDir . DIRECTORY_SEPARATOR . "dump_{$stamp}.cnf";
        $cnfContent = "[client]\n"
            . "host={$host}\n"
            . "port={$port}\n"
            . "user={$user}\n"
            . "password=\"{$pass}\"\n";
        File::put($cnfFile, $cnfContent);

        $startedAt = microtime(true);
        $errorText = '';
        $bytesUncompressed = 0;
        $errFile = $tmpDir . DIRECTORY_SEPARATOR . "dump_{$stamp}.err";

        try {
            $cmd = array_merge(
                [
                    $mysqldump,
                    "--defaults-extra-file={$cnfFile}",
                    '--single-transaction',
                    '--quick',
                    '--skip-lock-tables',
                    '--no-tablespaces',
                    '--default-character-set=utf8mb4',
                    '--routines=false',
                    '--triggers=false',
                    $dbName,
                ],
                $tables
            );

            $descriptors = [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['file', $errFile, 'w'],
            ];

            $process = proc_open($cmd, $descriptors, $pipes);
            if (! is_resource($process)) {
                throw new \RuntimeException('Failed to launch mysqldump process.');
            }

            fclose($pipes[0]);

            $gz = gzopen($tmpFile, 'wb6');
            if ($gz === false) {
                fclose($pipes[1]);
                proc_terminate($process);
                throw new \RuntimeException("Unable to open temp gzip file: {$tmpFile}");
            }

            while (! feof($pipes[1])) {
                $chunk = fread($pipes[1], 1024 * 1024); // 1 MB streaming chunks
                if ($chunk === false) {
                    break;
                }
                if ($chunk !== '') {
                    $bytesUncompressed += strlen($chunk);
                    gzwrite($gz, $chunk);
                }
            }

            fclose($pipes[1]);
            gzclose($gz);

            $exitCode = proc_close($process);
            $errorText = File::exists($errFile) ? trim(File::get($errFile)) : '';

            if ($exitCode !== 0) {
                throw new \RuntimeException("mysqldump exited with code {$exitCode}: " . $errorText);
            }
        } catch (\Throwable $e) {
            @unlink($tmpFile);
            @unlink($cnfFile);
            @unlink($errFile);
            $msg = 'Backup failed: ' . $e->getMessage();
            $this->error($msg);
            $this->recordFailure($today, $msg);
            return self::FAILURE;
        } finally {
            @unlink($cnfFile);
            @unlink($errFile);
        }

        clearstatcache(true, $tmpFile);
        $compressedBytes = File::exists($tmpFile) ? filesize($tmpFile) : 0;
        if ($compressedBytes < 100 || $bytesUncompressed < 100) {
            @unlink($tmpFile);
            $msg = "Backup file verification failed (raw={$bytesUncompressed}B, gz={$compressedBytes}B).";
            $this->error($msg);
            $this->recordFailure($today, $msg);
            return self::FAILURE;
        }

        // Atomic move from C:\temp into OneDrive (prevents OneDrive syncing partial files)
        $moved = @rename($tmpFile, $finalFile);
        if (! $moved) {
            if (! @copy($tmpFile, $finalFile)) {
                @unlink($tmpFile);
                $msg = "Failed to move verified backup to OneDrive: {$finalFile}";
                $this->error($msg);
                $this->recordFailure($today, $msg);
                return self::FAILURE;
            }
            @unlink($tmpFile);
        }

        $durationSec = round(microtime(true) - $startedAt, 2);
        $rawMb = round($bytesUncompressed / 1024 / 1024, 2);
        $gzMb = round($compressedBytes / 1024 / 1024, 2);

        // Save manifest inside the date folder
        $manifest = [
            'date' => $today,
            'timestamp' => $now->toIso8601String(),
            'scope' => $scopeTag,
            'file' => $fileName,
            'path' => $finalFile,
            'table_count' => count($tables),
            'missing_tables' => $missing,
            'raw_mb' => $rawMb,
            'compressed_mb' => $gzMb,
            'duration_sec' => $durationSec,
            'tables' => $sizeMap,
        ];
        File::put($manifestFile, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        // Rolling retention cleanup (always keep the N most recent YYYY-MM-DD folders)
        $pruned = $this->pruneOldBackups($oneDriveBase, $retentionDays);

        $summary = "OK: {$fileName} | {$rawMb} MB raw -> {$gzMb} MB gz ({$durationSec}s) | "
            . count($tables) . " tables | Retained last {$retentionDays} day(s)"
            . ($pruned ? " | Pruned: " . implode(', ', $pruned) : '');
        $this->info($summary);

        // Record success in centralized alert & incident systems
        try {
            if (class_exists(UnifiedAlertLog::class)) {
                UnifiedAlertLog::record([
                    'alert_key' => "LIVE_BACKUP:{$today}:{$scopeTag}:OK",
                    'source' => 'SYSTEM_BACKUP',
                    'symbol' => 'SYSTEM',
                    'severity' => 'INFO',
                    'title' => "OneDrive Live Backup Completed ({$scopeTag})",
                    'message' => $summary,
                    'meta' => $manifest,
                ]);
            }
            if (class_exists(SystemStatusIncident::class)) {
                SystemStatusIncident::resolveIfOpen('CRON:backup:live-data', "Backup completed ({$gzMb} MB gz).");
            }
        } catch (\Throwable $e) {
            // Do not fail backup because of alert logging
        }

        return self::SUCCESS;
    }

    protected function resolveMysqldumpPath(): ?string
    {
        $configured = env('MYSQLDUMP_PATH');
        if ($configured && file_exists($configured)) {
            return $configured;
        }

        $candidates = [
            'D:\\flyenv\\PhpWebStudy-Data\\env\\mysql\\bin\\mysqldump.exe',
            'C:\\laragon\\bin\\mysql\\mysql-8.4.0\\bin\\mysqldump.exe',
        ];
        foreach ($candidates as $path) {
            if (file_exists($path)) {
                return $path;
            }
        }

        // Check PATH
        $where = @shell_exec('where mysqldump 2>NUL');
        if ($where) {
            $first = trim(strtok($where, "\r\n"));
            if ($first && file_exists($first)) {
                return $first;
            }
        }

        return null;
    }

    protected function pruneOldBackups(string $baseDir, int $keepCount): array
    {
        if (! File::isDirectory($baseDir)) {
            return [];
        }

        $dirs = [];
        foreach (File::directories($baseDir) as $dir) {
            $name = basename($dir);
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $name)) {
                $dirs[$name] = $dir;
            }
        }

        krsort($dirs); // newest first
        $toDelete = array_slice($dirs, $keepCount, null, true);
        $pruned = [];

        foreach ($toDelete as $name => $dir) {
            if (File::deleteDirectory($dir)) {
                $pruned[] = $name;
            }
        }

        return $pruned;
    }

    protected function recordFailure(string $today, string $message): void
    {
        try {
            if (class_exists(UnifiedAlertLog::class)) {
                UnifiedAlertLog::record([
                    'alert_key' => "LIVE_BACKUP:{$today}:FAILED",
                    'source' => 'SYSTEM_BACKUP',
                    'symbol' => 'SYSTEM',
                    'severity' => 'CRITICAL',
                    'title' => 'OneDrive Live Backup Failed',
                    'message' => $message,
                ]);
            }
            if (class_exists(SystemStatusIncident::class)) {
                SystemStatusIncident::openOrUpdate(
                    'CRON:backup:live-data',
                    'CRON',
                    'CRITICAL',
                    'OneDrive live data backup failed',
                    $message
                );
            }
        } catch (\Throwable $e) {
            // Silent fallback
        }
    }
}
