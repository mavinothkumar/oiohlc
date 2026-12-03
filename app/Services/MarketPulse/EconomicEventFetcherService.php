<?php

namespace App\Services\MarketPulse;

use App\Models\MarketEconomicEvent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class EconomicEventFetcherService
{
    protected string $endpoint = 'https://economic-calendar.tradingview.com/events';

    /**
     * Fetch economic events (India + Major Global economies) for [now - 2d, now + 7d].
     */
    public function fetchAll(): array
    {
        $nowUtc = Carbon::now('UTC');
        $from = $nowUtc->copy()->subDays(2)->startOfDay()->format('Y-m-d\TH:i:s.000\Z');
        $to   = $nowUtc->copy()->addDays(7)->endOfDay()->format('Y-m-d\TH:i:s.000\Z');

        $stats = [
            'upserted'  => 0,
            'completed' => 0,
            'upcoming'  => 0,
            'errors'    => [],
        ];

        try {
            $response = Http::timeout(15)
                ->withHeaders([
                    'Origin'     => 'https://www.tradingview.com',
                    'Referer'    => 'https://www.tradingview.com/',
                    'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
                ])
                ->get($this->endpoint, [
                    'from'      => $from,
                    'to'        => $to,
                    'countries' => 'IN,US,EU,GB,JP,CN',
                ]);

            if (!$response->successful()) {
                throw new \RuntimeException('TradingView HTTP ' . $response->status());
            }

            $json = $response->json();
            $events = $json['result'] ?? [];

            $rows = [];
            foreach ($events as $ev) {
                $id = (string) ($ev['id'] ?? '');
                $title = trim((string) ($ev['title'] ?? ''));
                $dateStr = (string) ($ev['date'] ?? '');
                if ($id === '' || $title === '' || $dateStr === '') {
                    continue;
                }

                $eventAtIst = Carbon::parse($dateStr)->setTimezone('Asia/Kolkata');
                $eventDateIst = $eventAtIst->toDateString();

                $country = strtoupper((string) ($ev['country'] ?? 'US'));
                $region = $country === 'IN' ? 'india' : 'global';

                $importance = (int) ($ev['importance'] ?? 0);
                $importanceLabel = match ($importance) {
                    1       => 'High',
                    0       => 'Medium',
                    default => 'Low',
                };

                $unit = isset($ev['unit']) && $ev['unit'] !== null ? trim((string) $ev['unit']) : '';
                $actualRaw = $ev['actual'] ?? null;
                $forecastRaw = $ev['forecast'] ?? null;
                $previousRaw = $ev['previous'] ?? null;

                $actualStr   = $this->formatVal($actualRaw, $unit);
                $forecastStr = $this->formatVal($forecastRaw, $unit);
                $previousStr = $this->formatVal($previousRaw, $unit);

                $isCompleted = $actualRaw !== null && $actualRaw !== '';
                $status = $isCompleted ? 'completed' : 'upcoming';

                $analysis = $this->analyzeReaction(
                    $title,
                    $country,
                    $isCompleted,
                    $actualRaw,
                    $forecastRaw,
                    $previousRaw,
                    $actualStr,
                    $forecastStr,
                    $previousStr
                );

                if ($isCompleted) {
                    $stats['completed']++;
                } else {
                    $stats['upcoming']++;
                }

                $rows[] = [
                    'external_id'       => 'tv_' . $id,
                    'title'             => Str::limit($title, 295, ''),
                    'country'           => $country,
                    'region'            => $region,
                    'currency'          => $ev['currency'] ?? null,
                    'importance'        => $importance,
                    'importance_label'  => $importanceLabel,
                    'event_at'          => $eventAtIst->format('Y-m-d H:i:s'),
                    'event_date'        => $eventDateIst,
                    'period'            => isset($ev['period']) ? Str::limit((string) $ev['period'], 60, '') : null,
                    'unit'              => $unit !== '' ? Str::limit($unit, 20, '') : null,
                    'forecast'          => $forecastStr,
                    'previous'          => $previousStr,
                    'actual'            => $actualStr,
                    'status'            => $status,
                    'outcome_status'    => $analysis['outcome_status'],
                    'reaction_bias'     => $analysis['reaction_bias'],
                    'expected_reaction' => $analysis['expected_reaction'],
                    'market_reaction'   => $analysis['market_reaction'],
                    'description'       => isset($ev['comment']) ? Str::limit(trim((string) $ev['comment']), 1000) : null,
                    'source'            => isset($ev['source']) ? Str::limit((string) $ev['source'], 115, '') : null,
                    'created_at'        => Carbon::now('Asia/Kolkata')->format('Y-m-d H:i:s'),
                    'updated_at'        => Carbon::now('Asia/Kolkata')->format('Y-m-d H:i:s'),
                ];
            }

            if (!empty($rows)) {
                foreach (array_chunk($rows, 200) as $chunk) {
                    MarketEconomicEvent::upsert(
                        $chunk,
                        ['external_id'],
                        [
                            'title', 'country', 'region', 'currency', 'importance', 'importance_label',
                            'event_at', 'event_date', 'period', 'unit', 'forecast', 'previous', 'actual',
                            'status', 'outcome_status', 'reaction_bias', 'expected_reaction',
                            'market_reaction', 'description', 'source', 'updated_at',
                        ]
                    );
                }
                $stats['upserted'] = count($rows);
            }

            // Prune events older than 14 days
            MarketEconomicEvent::where('event_date', '<', Carbon::now('Asia/Kolkata')->subDays(14)->toDateString())->delete();
        } catch (\Throwable $e) {
            $stats['errors'][] = $e->getMessage();
            Log::warning('EconomicEventFetcherService failed: ' . $e->getMessage());
        }

        return $stats;
    }

    protected function formatVal(mixed $val, string $unit): ?string
    {
        if ($val === null || $val === '') {
            return null;
        }

        $str = (string) $val;
        if ($unit !== '' && !str_ends_with($str, $unit)) {
            return $str . $unit;
        }

        return $str;
    }

    /**
     * Rule-based macro & equity market reaction analyzer.
     */
    protected function analyzeReaction(
        string $title,
        string $country,
        bool $isCompleted,
        mixed $actualRaw,
        mixed $forecastRaw,
        mixed $previousRaw,
        ?string $actualStr,
        ?string $forecastStr,
        ?string $previousStr
    ): array {
        $t = strtolower($title);
        $isIndia = $country === 'IN';
        $marketLabel = $isIndia ? 'Nifty/BankNifty & INR' : ($country === 'US' ? 'US Equities, Yields & FII Flows to India' : "{$country} & Global Risk Sentiment");

        // Determine indicator category
        $category = 'general';
        if (preg_match('/\b(cpi|ppi|pce|inflation|price index|def)\b/', $t)) {
            $category = 'inflation';
        } elseif (preg_match('/\b(interest rate|rate decision|rbi|fomc|fed|ecb|boj|boe|monetary policy|repo rate)\b/', $t)) {
            $category = 'rates';
        } elseif (preg_match('/\b(unemployment|jobless|claims)\b/', $t)) {
            $category = 'unemployment';
        } elseif (preg_match('/\b(pmi|gdp|retail sales|payroll|employment|industrial|manufacturing|services|ism|housing|orders)\b/', $t)) {
            $category = 'growth';
        } elseif (preg_match('/\b(trade balance|current account|exports|imports|crude|oil|inventories)\b/', $t)) {
            $category = 'trade';
        }

        $expectedReaction = match ($category) {
            'inflation'    => "Hotter-than-expected print is hawkish (bearish for equities, pushes yields/USD up). Cooler print supports rate cuts (bullish for {$marketLabel}).",
            'rates'        => "Rate hike or hawkish guidance pressures rate-sensitive sectors (Banks, Auto, Realty). Rate cut or dovish hold is bullish for {$marketLabel}.",
            'unemployment' => "Higher unemployment/claims signals labor cooling (increases rate-cut odds, though weak growth can weigh on cyclicals).",
            'growth'       => "Reading above forecast signals economic resilience (bullish for equities & cyclicals). Below forecast raises slowdown concerns.",
            'trade'        => "Stronger surplus/lower deficit supports local currency ({$country}). Watch commodity & energy-sensitive sectors.",
            default        => "Watch deviation from consensus ({$forecastStr}) for short-term volatility in {$marketLabel}.",
        };

        if (!$isCompleted) {
            return [
                'outcome_status'    => 'pending',
                'reaction_bias'     => 'neutral',
                'expected_reaction' => $expectedReaction,
                'market_reaction'   => $forecastStr
                    ? "Expected: {$forecastStr}" . ($previousStr ? " (Prev: {$previousStr})" : '') . ". " . $expectedReaction
                    : $expectedReaction,
            ];
        }

        // Completed event: compare actual vs forecast (fallback to previous)
        $benchmarkRaw = ($forecastRaw !== null && $forecastRaw !== '') ? $forecastRaw : $previousRaw;
        $benchmarkLabel = ($forecastRaw !== null && $forecastRaw !== '') ? 'forecast' : 'previous';

        $outcomeStatus = 'neutral';
        $direction = 0; // 1 = higher, -1 = lower, 0 = inline

        if (is_numeric($actualRaw) && is_numeric($benchmarkRaw)) {
            $a = (float) $actualRaw;
            $b = (float) $benchmarkRaw;
            $diff = $a - $b;
            $tol = max(0.01, abs($b) * 0.005);

            if (abs($diff) <= $tol) {
                $outcomeStatus = 'inline';
                $direction = 0;
            } elseif ($diff > 0) {
                $outcomeStatus = 'beat';
                $direction = 1;
            } else {
                $outcomeStatus = 'missed';
                $direction = -1;
            }
        }

        $reactionBias = 'neutral';
        $reactionText = "Actual {$actualStr}" . ($forecastStr ? " vs Forecast {$forecastStr}" : ($previousStr ? " vs Prev {$previousStr}" : '')) . ". ";

        if ($direction === 0 && $outcomeStatus === 'inline') {
            $reactionBias = 'neutral';
            $reactionText .= "In line with {$benchmarkLabel}; muted immediate surprise expected for {$marketLabel}.";
        } elseif ($category === 'inflation' || $category === 'rates') {
            if ($direction > 0) {
                $reactionBias = 'bearish';
                $reactionText .= "Came in hotter/higher than {$benchmarkLabel} — hawkish tilt: yields & USD may firm up, creating near-term headwinds for {$marketLabel}.";
            } elseif ($direction < 0) {
                $reactionBias = 'bullish';
                $reactionText .= "Came in cooler/lower than {$benchmarkLabel} — dovish relief: supports rate-cut expectations and upside in {$marketLabel}.";
            } else {
                $reactionBias = 'volatile';
                $reactionText .= "Released with policy implications; watch bond yields and {$marketLabel} reaction.";
            }
        } elseif ($category === 'unemployment') {
            if ($direction > 0) {
                $reactionBias = 'volatile';
                $reactionText .= "Higher than {$benchmarkLabel} — labor market cooling; raises dovish hopes but may trigger growth caution in {$marketLabel}.";
            } elseif ($direction < 0) {
                $reactionBias = 'bullish';
                $reactionText .= "Lower than {$benchmarkLabel} — resilient labor market; supportive for risk appetite unless it delays rate cuts.";
            }
        } elseif ($category === 'growth') {
            if ($direction > 0) {
                $reactionBias = 'bullish';
                $reactionText .= "Beat {$benchmarkLabel} — signals stronger economic momentum, positive for {$marketLabel} and cyclical sectors.";
            } elseif ($direction < 0) {
                $reactionBias = 'bearish';
                $reactionText .= "Missed {$benchmarkLabel} — signals softer activity, which may weigh on {$marketLabel} and cyclicals.";
            }
        } else {
            if ($direction > 0) {
                $reactionBias = 'volatile';
                $reactionText .= "Printed above {$benchmarkLabel}; watch currency and sector reaction in {$marketLabel}.";
            } elseif ($direction < 0) {
                $reactionBias = 'volatile';
                $reactionText .= "Printed below {$benchmarkLabel}; watch currency and sector reaction in {$marketLabel}.";
            } else {
                $reactionText .= "Outcome released; monitor {$marketLabel} for follow-through.";
            }
        }

        return [
            'outcome_status'    => $outcomeStatus,
            'reaction_bias'     => $reactionBias,
            'expected_reaction' => $expectedReaction,
            'market_reaction'   => $reactionText,
        ];
    }
}
