<?php

namespace App\Services\MarketPulse;

use App\Models\MarketNewsItem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class MarketNewsFetcherService
{
    /**
     * Public RSS feeds grouped by region (zero API key required).
     */
    protected array $feeds = [
        'india' => [
            [
                'source' => 'Economic Times',
                'url'    => 'https://economictimes.indiatimes.com/markets/rssfeeds/1977021501.cms',
            ],
            [
                'source' => 'LiveMint',
                'url'    => 'https://www.livemint.com/rss/markets',
            ],
            [
                'source' => 'Google News India',
                'url'    => 'https://news.google.com/rss/search?q=Nifty+OR+Sensex+OR+RBI+OR+SEBI+stock+market&hl=en-IN&gl=IN&ceid=IN:en',
            ],
        ],
        'global' => [
            [
                'source' => 'Google News Global',
                'url'    => 'https://news.google.com/rss/search?q=global+stock+market+Fed+OR+Nasdaq+OR+S%26P+500+OR+treasury&hl=en-US&gl=US&ceid=US:en',
            ],
            [
                'source' => 'Google News Macro',
                'url'    => 'https://news.google.com/rss/search?q=crude+oil+OR+gold+OR+central+bank+inflation+markets&hl=en-US&gl=US&ceid=US:en',
            ],
        ],
    ];

    /**
     * Fetch and persist trending news for both India and Global regions.
     */
    public function fetchAll(): array
    {
        $stats = [
            'india_upserted'  => 0,
            'global_upserted' => 0,
            'errors'          => [],
        ];

        $now = Carbon::now('Asia/Kolkata');

        foreach ($this->feeds as $region => $regionFeeds) {
            foreach ($regionFeeds as $feed) {
                try {
                    $items = $this->fetchRssFeed($feed['url'], $feed['source']);
                    $rows = [];

                    foreach (array_slice($items, 0, 25) as $item) {
                        $publishedAt = $item['published_at'] ?? $now;
                        $title = $item['title'];
                        $summary = $item['summary'];

                        $rows[] = [
                            'region'       => $region,
                            'source'       => $item['source'],
                            'title'        => Str::limit($title, 495, ''),
                            'url'          => $item['url'],
                            'url_hash'     => hash('sha256', $item['url']),
                            'summary'      => $summary,
                            'category'     => $this->classifyCategory($title . ' ' . $summary),
                            'sentiment'    => $this->classifySentiment($title . ' ' . $summary),
                            'trend_score'  => $this->computeTrendScore($title, $publishedAt, $now),
                            'published_at' => $publishedAt->format('Y-m-d H:i:s'),
                            'fetched_at'   => $now->format('Y-m-d H:i:s'),
                            'created_at'   => $now->format('Y-m-d H:i:s'),
                            'updated_at'   => $now->format('Y-m-d H:i:s'),
                        ];
                    }

                    if (!empty($rows)) {
                        MarketNewsItem::upsert(
                            $rows,
                            ['url_hash'],
                            ['source', 'title', 'summary', 'category', 'sentiment', 'trend_score', 'published_at', 'fetched_at', 'updated_at']
                        );
                        $stats[$region . '_upserted'] += count($rows);
                    }
                } catch (\Throwable $e) {
                    $msg = "{$region}/{$feed['source']}: {$e->getMessage()}";
                    $stats['errors'][] = $msg;
                    Log::warning('MarketNewsFetcherService feed failed: ' . $msg);
                }
            }
        }

        // Prune news older than 7 days to keep table fast
        MarketNewsItem::where('published_at', '<', $now->copy()->subDays(7)->format('Y-m-d H:i:s'))->delete();

        return $stats;
    }

    /**
     * Fetch and parse an RSS 2.0 XML feed.
     */
    protected function fetchRssFeed(string $url, string $defaultSource): array
    {
        $response = Http::timeout(10)
            ->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; OIOHLC-MarketPulse/1.0)'])
            ->get($url);

        if (!$response->successful()) {
            throw new \RuntimeException('HTTP ' . $response->status());
        }

        $xmlString = $response->body();
        libxml_use_internal_errors(true);
        $xml = simplexml_load_string($xmlString, 'SimpleXMLElement', LIBXML_NOCDATA);
        libxml_clear_errors();

        if ($xml === false || !isset($xml->channel->item)) {
            return [];
        }

        $items = [];
        foreach ($xml->channel->item as $node) {
            $title = trim(html_entity_decode(strip_tags((string) $node->title), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $link = trim((string) $node->link);
            if ($title === '' || $link === '') {
                continue;
            }

            $source = $defaultSource;
            if (isset($node->source) && trim((string) $node->source) !== '') {
                $source = trim((string) $node->source);
                // Strip trailing " - Source" from Google News titles
                $suffix = ' - ' . $source;
                if (str_ends_with($title, $suffix)) {
                    $title = trim(substr($title, 0, -strlen($suffix)));
                }
            }

            $rawDesc = (string) ($node->description ?? '');
            $cleanDesc = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($rawDesc), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
            // Google News descriptions often just repeat the title; avoid redundant summary
            if ($cleanDesc === '' || str_starts_with($cleanDesc, $title)) {
                $cleanDesc = null;
            } else {
                $cleanDesc = Str::limit($cleanDesc, 260);
            }

            $pubDateStr = trim((string) ($node->pubDate ?? ''));
            $publishedAt = null;
            if ($pubDateStr !== '') {
                try {
                    $publishedAt = Carbon::parse($pubDateStr)->setTimezone('Asia/Kolkata');
                } catch (\Throwable) {
                    $publishedAt = null;
                }
            }

            $items[] = [
                'title'        => $title,
                'url'          => $link,
                'source'       => Str::limit($source, 115, ''),
                'summary'      => $cleanDesc,
                'published_at' => $publishedAt,
            ];
        }

        return $items;
    }

    protected function classifyCategory(string $text): string
    {
        $t = strtolower($text);

        if (preg_match('/\b(rbi|fed|fomc|ecb|boj|rate|inflation|cpi|ppi|gdp|pmi|yield|treasury|monetary|policy|tariff)\b/', $t)) {
            return 'Macro & Rates';
        }
        if (preg_match('/\b(crude|brent|oil|gold|silver|rupee|inr|dollar|usd|forex|commodity|opec)\b/', $t)) {
            return 'Commodities & FX';
        }
        if (preg_match('/\b(fii|dii|nifty|sensex|bank nifty|nasdaq|s&p|dow|wall street|rally|selloff|ipo)\b/', $t)) {
            return 'Indices & Flows';
        }
        if (preg_match('/\b(q[1-4]|earnings|profit|revenue|dividend|results|guidance|sebi)\b/', $t)) {
            return 'Earnings & Corp';
        }

        return 'Markets';
    }

    protected function classifySentiment(string $text): string
    {
        $t = strtolower($text);

        $bullishHits = preg_match_all('/\b(rally|surge|soar|gain|jump|bull|record high|beat|upgrade|rate cut|inflow|buying|rebound|optimism|dovish)\b/', $t);
        $bearishHits = preg_match_all('/\b(crash|plunge|slump|drop|fall|tumble|bear|miss|downgrade|rate hike|outflow|selloff|fear|recession|hawkish|warning)\b/', $t);

        if ($bullishHits > $bearishHits) {
            return 'bullish';
        }
        if ($bearishHits > $bullishHits) {
            return 'bearish';
        }

        return 'neutral';
    }

    protected function computeTrendScore(string $title, Carbon $publishedAt, Carbon $now): int
    {
        $hoursAgo = max(0, $publishedAt->diffInMinutes($now) / 60);

        $score = match (true) {
            $hoursAgo <= 2  => 85,
            $hoursAgo <= 6  => 75,
            $hoursAgo <= 12 => 65,
            $hoursAgo <= 24 => 55,
            default         => 40,
        };

        $t = strtolower($title);
        if (preg_match('/\b(rbi|fed|fomc|cpi|gdp|nifty|sensex|fii|rate|crash|surge|record|tariff|crude|breaking)\b/', $t)) {
            $score += 12;
        }

        return min(100, max(10, $score));
    }
}
