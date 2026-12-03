<?php

namespace App\Services\MarketPulse;

use App\Models\MarketDailyBriefing;
use App\Models\MarketEconomicEvent;
use App\Models\MarketNewsItem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class DailyMarketBriefingService
{
    /**
     * Build today's pre-market briefing and notify once per day (idempotent).
     */
    public function generateAndNotifyOnce(bool $force = false): array
    {
        $nowIst = Carbon::now('Asia/Kolkata');
        $todayStr = $nowIst->toDateString();

        $existing = MarketDailyBriefing::where('briefing_date', $todayStr)->first();
        if ($existing && $existing->notified_at !== null && !$force) {
            return [
                'sent'     => false,
                'reason'   => 'Daily briefing already notified for ' . $todayStr,
                'briefing' => $existing,
            ];
        }

        // 1. Today's top-rated events (High & Medium importance)
        $todayEvents = MarketEconomicEvent::where('event_date', $todayStr)
            ->where('importance', '>=', 0)
            ->orderByDesc('importance')
            ->orderBy('event_at')
            ->limit(15)
            ->get()
            ->map(fn (MarketEconomicEvent $e) => $this->formatEvent($e))
            ->values()
            ->all();

        // 2. Recently completed top-rated events (last 24 hours) with outcome & market reaction
        $completedEvents = MarketEconomicEvent::where('status', 'completed')
            ->where('importance', '>=', 0)
            ->where('event_at', '>=', $nowIst->copy()->subHours(24)->format('Y-m-d H:i:s'))
            ->orderByDesc('importance')
            ->orderByDesc('event_at')
            ->limit(12)
            ->get()
            ->map(fn (MarketEconomicEvent $e) => $this->formatEvent($e))
            ->values()
            ->all();

        // 3. Top trending India & Global news
        $indiaNews = MarketNewsItem::where('region', 'india')
            ->orderByDesc('trend_score')
            ->orderByDesc('published_at')
            ->limit(5)
            ->get(['id', 'title', 'source', 'url', 'category', 'sentiment', 'published_at'])
            ->toArray();

        $globalNews = MarketNewsItem::where('region', 'global')
            ->orderByDesc('trend_score')
            ->orderByDesc('published_at')
            ->limit(5)
            ->get(['id', 'title', 'source', 'url', 'category', 'sentiment', 'published_at'])
            ->toArray();

        $upcomingCount = collect($todayEvents)->where('status', 'upcoming')->count();
        $completedCount = count($completedEvents);
        $summaryTitle = sprintf(
            'Pre-Market Briefing (%s): %d Upcoming Events Today, %d Completed Outcomes',
            $nowIst->format('d M Y'),
            $upcomingCount,
            $completedCount
        );

        $payload = [
            'generated_at_ist' => $nowIst->format('Y-m-d H:i:s T'),
            'today_events'     => $todayEvents,
            'completed_events' => $completedEvents,
            'india_news'       => $indiaNews,
            'global_news'      => $globalNews,
        ];

        $channelsSent = ['in_app'];

        // Optional Telegram dispatch
        $tgToken = (string) env('TELEGRAM_BOT_TOKEN', '');
        $tgChatId = (string) env('TELEGRAM_CHAT_ID', '');
        if ($tgToken !== '' && $tgChatId !== '') {
            if ($this->sendTelegram($tgToken, $tgChatId, $summaryTitle, $todayEvents, $completedEvents)) {
                $channelsSent[] = 'telegram';
            }
        }

        // Optional Webhook dispatch
        $webhookUrl = (string) env('MARKET_BRIEFING_WEBHOOK_URL', '');
        if ($webhookUrl !== '') {
            if ($this->sendWebhook($webhookUrl, $summaryTitle, $payload)) {
                $channelsSent[] = 'webhook';
            }
        }

        // Optional Email dispatch
        $emailTo = (string) env('MARKET_BRIEFING_EMAIL', '');
        if ($emailTo !== '' && config('mail.default') !== 'log') {
            if ($this->sendEmail($emailTo, $summaryTitle, $todayEvents, $completedEvents)) {
                $channelsSent[] = 'email';
            }
        }

        $briefing = MarketDailyBriefing::updateOrCreate(
            ['briefing_date' => $todayStr],
            [
                'summary_title'   => $summaryTitle,
                'payload'         => $payload,
                'notified_at'     => $nowIst->copy(),
                'acknowledged_at' => $force ? null : ($existing?->acknowledged_at),
                'channels_sent'   => $channelsSent,
            ]
        );

        return [
            'sent'     => true,
            'reason'   => 'Briefing generated and dispatched',
            'briefing' => $briefing,
        ];
    }

    protected function formatEvent(MarketEconomicEvent $e): array
    {
        return [
            'id'                => $e->id,
            'title'             => $e->title,
            'country'           => $e->country,
            'region'            => $e->region,
            'importance'        => $e->importance,
            'importance_label'  => $e->importance_label,
            'time_ist'          => $e->event_at->copy()->setTimezone('Asia/Kolkata')->format('d M, h:i A'),
            'status'            => $e->status,
            'forecast'          => $e->forecast,
            'previous'          => $e->previous,
            'actual'            => $e->actual,
            'outcome_status'    => $e->outcome_status,
            'reaction_bias'     => $e->reaction_bias,
            'expected_reaction' => $e->expected_reaction,
            'market_reaction'   => $e->market_reaction,
        ];
    }

    protected function sendTelegram(string $token, string $chatId, string $title, array $todayEvents, array $completedEvents): bool
    {
        try {
            $lines = ["*{$title}*", ""];

            $lines[] = "*Today's Top Events:*";
            if (empty($todayEvents)) {
                $lines[] = "• No High/Medium events scheduled today.";
            } else {
                foreach (array_slice($todayEvents, 0, 6) as $ev) {
                    $exp = $ev['forecast'] ? "Exp: {$ev['forecast']}" : ($ev['previous'] ? "Prev: {$ev['previous']}" : 'No consensus');
                    $lines[] = "• [{$ev['country']}] *{$ev['title']}* ({$ev['time_ist']}) — {$exp}";
                }
            }

            if (!empty($completedEvents)) {
                $lines[] = "";
                $lines[] = "*Completed Outcomes & Reaction:*";
                foreach (array_slice($completedEvents, 0, 5) as $ev) {
                    $lines[] = "• [{$ev['country']}] *{$ev['title']}*: Actual {$ev['actual']} (Exp: " . ($ev['forecast'] ?? 'N/A') . ") -> {$ev['market_reaction']}";
                }
            }

            $resp = Http::timeout(10)->post("https://api.telegram.org/bot{$token}/sendMessage", [
                'chat_id'    => $chatId,
                'text'       => implode("\n", $lines),
                'parse_mode' => 'Markdown',
            ]);

            return $resp->successful();
        } catch (\Throwable $e) {
            Log::warning('DailyMarketBriefingService Telegram failed: ' . $e->getMessage());
            return false;
        }
    }

    protected function sendWebhook(string $url, string $title, array $payload): bool
    {
        try {
            $resp = Http::timeout(10)->post($url, [
                'title'   => $title,
                'payload' => $payload,
            ]);
            return $resp->successful();
        } catch (\Throwable $e) {
            Log::warning('DailyMarketBriefingService Webhook failed: ' . $e->getMessage());
            return false;
        }
    }

    protected function sendEmail(string $to, string $title, array $todayEvents, array $completedEvents): bool
    {
        try {
            $lines = [$title, str_repeat('=', 50), '', "TODAY'S TOP EVENTS:"];
            foreach ($todayEvents as $ev) {
                $lines[] = "- [{$ev['country']}] {$ev['title']} ({$ev['time_ist']}) | Exp: " . ($ev['forecast'] ?? 'N/A') . " | Prev: " . ($ev['previous'] ?? 'N/A');
            }
            $lines[] = '';
            $lines[] = 'COMPLETED OUTCOMES & MARKET REACTION:';
            foreach ($completedEvents as $ev) {
                $lines[] = "- [{$ev['country']}] {$ev['title']} | Actual: {$ev['actual']} vs Exp: " . ($ev['forecast'] ?? 'N/A') . " | {$ev['market_reaction']}";
            }

            Mail::raw(implode("\n", $lines), function ($message) use ($to, $title) {
                $message->to($to)->subject($title);
            });

            return true;
        } catch (\Throwable $e) {
            Log::warning('DailyMarketBriefingService Email failed: ' . $e->getMessage());
            return false;
        }
    }
}
