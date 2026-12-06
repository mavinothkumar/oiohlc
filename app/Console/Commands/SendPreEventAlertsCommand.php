<?php

namespace App\Console\Commands;

use App\Models\MarketEconomicEvent;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SendPreEventAlertsCommand extends Command
{
    protected $signature = 'market:send-pre-event-alerts';

    protected $description = 'Notify 10 minutes before High-impact economic events';

    public function handle(): int
    {
        $nowIst = Carbon::now('Asia/Kolkata');
        $windowEnd = $nowIst->copy()->addMinutes(10);

        $events = MarketEconomicEvent::where('importance', 1)
            ->where('status', 'upcoming')
            ->whereNull('pre_alert_sent_at')
            ->whereBetween('event_at', [
                $nowIst->format('Y-m-d H:i:s'),
                $windowEnd->format('Y-m-d H:i:s'),
            ])
            ->orderBy('event_at')
            ->get();

        if ($events->isEmpty()) {
            return self::SUCCESS;
        }

        $tgToken = (string) env('TELEGRAM_BOT_TOKEN', '');
        $tgChatId = (string) env('TELEGRAM_CHAT_ID', '');
        $webhookUrl = (string) env('MARKET_BRIEFING_WEBHOOK_URL', '');

        foreach ($events as $ev) {
            $minsLeft = max(1, (int) $nowIst->diffInMinutes($ev->event_at, false));
            $timeIst = $ev->event_at->format('h:i A') . ' IST';
            $exp = $ev->forecast ?? 'N/A';
            $prev = $ev->previous ?? 'N/A';

            $msg = "HIGH-IMPACT EVENT IN {$minsLeft} MIN\n"
                . "[{$ev->country}] {$ev->title} ({$timeIst})\n"
                . "Expected: {$exp} | Prev: {$prev}\n"
                . ($ev->expected_reaction ?? '');

            if ($tgToken !== '' && $tgChatId !== '') {
                try {
                    Http::timeout(8)->post("https://api.telegram.org/bot{$tgToken}/sendMessage", [
                        'chat_id' => $tgChatId,
                        'text'    => $msg,
                    ]);
                } catch (\Throwable $e) {
                    Log::warning('Pre-event Telegram failed: ' . $e->getMessage());
                }
            }

            if ($webhookUrl !== '') {
                try {
                    Http::timeout(8)->post($webhookUrl, [
                        'type'    => 'high_impact_pre_alert',
                        'minutes' => $minsLeft,
                        'event'   => $ev->toArray(),
                    ]);
                } catch (\Throwable $e) {
                    Log::warning('Pre-event Webhook failed: ' . $e->getMessage());
                }
            }

            $ev->update(['pre_alert_sent_at' => $nowIst]);
            $this->info("Pre-alert sent for [{$ev->country}] {$ev->title} ({$timeIst})");
        }

        return self::SUCCESS;
    }
}
