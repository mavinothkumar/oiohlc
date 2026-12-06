<?php

namespace App\Http\Controllers;

use App\Models\MarketDailyBriefing;
use App\Models\MarketEconomicEvent;
use App\Models\MarketNewsItem;
use App\Services\MarketPulse\DailyMarketBriefingService;
use App\Services\MarketPulse\EconomicEventFetcherService;
use App\Services\MarketPulse\MarketNewsFetcherService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class MarketPulseController extends Controller
{
    public function index(Request $request)
    {
        $todayIst = Carbon::now('Asia/Kolkata')->toDateString();

        $briefing = MarketDailyBriefing::where('briefing_date', $todayIst)->first();

        $indiaNews = MarketNewsItem::where('region', 'india')
            ->orderByDesc('trend_score')
            ->orderByDesc('published_at')
            ->limit(25)
            ->get();

        $globalNews = MarketNewsItem::where('region', 'global')
            ->orderByDesc('trend_score')
            ->orderByDesc('published_at')
            ->limit(25)
            ->get();

        $events = MarketEconomicEvent::where('event_date', '>=', Carbon::now('Asia/Kolkata')->subDays(2)->toDateString())
            ->orderBy('event_date')
            ->orderByDesc('importance')
            ->orderBy('event_at')
            ->get();

        $lastFetchedAt = MarketNewsItem::max('fetched_at');

        return view('market-pulse.index', [
            'briefing'      => $briefing,
            'indiaNews'     => $indiaNews,
            'globalNews'    => $globalNews,
            'events'        => $events,
            'todayIst'      => $todayIst,
            'lastFetchedAt' => $lastFetchedAt ? Carbon::parse($lastFetchedAt)->setTimezone('Asia/Kolkata') : null,
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $region = $request->query('region', 'all'); // all | india | global
        $importance = $request->query('importance', 'top'); // top (High+Med) | high | all
        $status = $request->query('status', 'all'); // all | upcoming | completed
        $showCompleted = $request->boolean('show_completed', false);
        $search = trim((string) $request->query('search', ''));
        $date = trim((string) $request->query('date', ''));

        $todayIst = Carbon::now('Asia/Kolkata')->toDateString();
        $includeCompleted = $showCompleted || $status === 'completed' || $date !== '';

        $eventsQuery = MarketEconomicEvent::query();

        if ($date !== '') {
            $eventsQuery->where('event_date', $date);
        } elseif ($includeCompleted) {
            $eventsQuery->where('event_date', '>=', Carbon::now('Asia/Kolkata')->subDays(2)->toDateString());
        } else {
            $eventsQuery->where('event_date', '>=', $todayIst)
                ->where('status', 'upcoming');
        }

        if (in_array($region, ['india', 'global'], true)) {
            $eventsQuery->where('region', $region);
        }

        if ($importance === 'high') {
            $eventsQuery->where('importance', 1);
        } elseif ($importance === 'top') {
            $eventsQuery->where('importance', '>=', 0);
        }

        if (in_array($status, ['upcoming', 'completed'], true)) {
            $eventsQuery->where('status', $status);
        }

        if ($search !== '') {
            $eventsQuery->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                  ->orWhere('country', 'like', "%{$search}%");
            });
        }

        $events = $eventsQuery
            ->orderBy('event_date')
            ->orderByDesc('importance')
            ->orderBy('event_at')
            ->get()
            ->map(function (MarketEconomicEvent $ev) {
                return [
                    'id'                => $ev->id,
                    'title'             => $ev->title,
                    'country'           => $ev->country,
                    'region'            => $ev->region,
                    'importance'        => $ev->importance,
                    'importance_label'  => $ev->importance_label,
                    'event_date'        => $ev->event_date->format('Y-m-d'),
                    'event_date_label'  => $ev->event_date->format('D, d M Y'),
                    'time_ist'          => $ev->event_at->copy()->setTimezone('Asia/Kolkata')->format('h:i A'),
                    'period'            => $ev->period,
                    'forecast'          => $ev->forecast,
                    'previous'          => $ev->previous,
                    'actual'            => $ev->actual,
                    'status'            => $ev->status,
                    'outcome_status'    => $ev->outcome_status,
                    'reaction_bias'     => $ev->reaction_bias,
                    'expected_reaction' => $ev->expected_reaction,
                    'market_reaction'   => $ev->market_reaction,
                    'description'       => $ev->description,
                ];
            });

        $newsQuery = function (string $reg) use ($search) {
            $q = MarketNewsItem::where('region', $reg);
            if ($search !== '') {
                $q->where('title', 'like', "%{$search}%");
            }
            return $q->orderByDesc('trend_score')
                ->orderByDesc('published_at')
                ->limit(25)
                ->get()
                ->map(fn (MarketNewsItem $n) => [
                    'id'           => $n->id,
                    'region'       => $n->region,
                    'source'       => $n->source,
                    'title'        => $n->title,
                    'url'          => $n->url,
                    'summary'      => $n->summary,
                    'category'     => $n->category,
                    'sentiment'    => $n->sentiment,
                    'trend_score'  => $n->trend_score,
                    'published_at' => $n->published_at?->copy()->setTimezone('Asia/Kolkata')->format('d M, h:i A'),
                    'time_ago'     => $n->published_at?->diffForHumans(),
                ]);
        };

        $todayIst = Carbon::now('Asia/Kolkata')->toDateString();
        $briefing = MarketDailyBriefing::where('briefing_date', $todayIst)->first();

        $nowIst = Carbon::now('Asia/Kolkata');
        $preAlerts = MarketEconomicEvent::where('importance', 1)
            ->where('status', 'upcoming')
            ->whereBetween('event_at', [
                $nowIst->format('Y-m-d H:i:s'),
                $nowIst->copy()->addMinutes(10)->format('Y-m-d H:i:s'),
            ])
            ->orderBy('event_at')
            ->get()
            ->map(fn (MarketEconomicEvent $ev) => [
                'id'       => $ev->id,
                'title'    => $ev->title,
                'country'  => $ev->country,
                'time_ist' => $ev->event_at->format('h:i A') . ' IST',
                'mins'     => max(1, (int) $nowIst->diffInMinutes($ev->event_at, false)),
                'forecast' => $ev->forecast,
                'previous' => $ev->previous,
            ]);

        return response()->json([
            'events'      => $events,
            'india_news'  => $newsQuery('india'),
            'global_news' => $newsQuery('global'),
            'briefing'    => $briefing,
            'pre_alerts'  => $preAlerts,
            'today_ist'   => $todayIst,
        ]);
    }

    public function refresh(
        MarketNewsFetcherService $newsFetcher,
        EconomicEventFetcherService $eventFetcher
    ): JsonResponse {
        $newsStats = $newsFetcher->fetchAll();
        $eventStats = $eventFetcher->fetchAll();

        return response()->json([
            'ok'          => true,
            'news'        => $newsStats,
            'events'      => $eventStats,
            'refreshed_at' => Carbon::now('Asia/Kolkata')->format('d M Y, h:i:s A') . ' IST',
        ]);
    }

    public function acknowledgeBriefing(): JsonResponse
    {
        $todayIst = Carbon::now('Asia/Kolkata')->toDateString();
        $briefing = MarketDailyBriefing::where('briefing_date', $todayIst)->first();

        if ($briefing && $briefing->acknowledged_at === null) {
            $briefing->update(['acknowledged_at' => Carbon::now('Asia/Kolkata')]);
        }

        return response()->json(['ok' => true]);
    }

    public function sendBriefing(Request $request, DailyMarketBriefingService $briefingService): JsonResponse
    {
        $result = $briefingService->generateAndNotifyOnce($request->boolean('force'));

        return response()->json([
            'ok'       => true,
            'sent'     => $result['sent'],
            'reason'   => $result['reason'],
            'briefing' => $result['briefing'],
        ]);
    }
}
