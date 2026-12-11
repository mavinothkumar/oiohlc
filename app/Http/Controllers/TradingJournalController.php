<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\StrategyPanel;
use App\Models\StrategyPanelLeg;
use Illuminate\Support\Facades\DB;
use App\Models\Instrument;
use Illuminate\Support\Facades\Http;
use Carbon\Carbon;

class TradingJournalController extends Controller {
    public function index() {
        $backtestStrategies = DB::table( 'backtest_strategies' )
                                ->select( 'id', 'slug', 'name', 'version' )
                                ->where( 'is_active', 1 )
                                ->orderBy( 'id', 'asc' )
                                ->get();

        $expiries = DB::table( 'nse_expiries' )
                        ->where( 'trading_symbol', 'NIFTY' )
                        ->where( 'instrument_type', 'OPT' )
                        ->where( 'expiry_date', '>=', today()->toDateString() )
                        ->orderBy( 'expiry_date' )
                        ->take( 5 )
                        ->get();

        $availableExpiries = [];
        foreach ( $expiries as $idx => $exp ) {
            $value = match ($idx) {
                0 => 'Current',
                1 => 'Next',
                default => 'Expiry ' . ($idx + 1),
            };

            $dateFormatted = Carbon::parse($exp->expiry_date)->format('d M');
            $label = match ($idx) {
                0 => "Current ({$dateFormatted})",
                1 => "Next ({$dateFormatted})",
                default => "Expiry " . ($idx + 1) . " ({$dateFormatted})",
            };

            $availableExpiries[] = [
                'value'       => $value,
                'label'       => $label,
                'expiry_date' => $exp->expiry_date,
                'expiry'      => $exp->expiry,
            ];
        }

        return view( 'trading-journal.index', compact( 'backtestStrategies', 'availableExpiries' ) );
    }

    public function getPanels() {
        $panels = StrategyPanel::with( 'legs' )->orderBy( 'sort_order', 'asc' )->get();

        $expiries = DB::table( 'nse_expiries' )
                        ->where( 'trading_symbol', 'NIFTY' )
                        ->where( 'instrument_type', 'OPT' )
                        ->where( 'expiry_date', '>=', today()->toDateString() )
                        ->orderBy( 'expiry_date' )
                        ->take( 5 )
                        ->get();

        $expiryMap = [];
        foreach ( $expiries as $idx => $exp ) {
            if ( $idx === 0 ) {
                $expiryMap['Current'] = $exp->expiry;
            } elseif ( $idx === 1 ) {
                $expiryMap['Next'] = $exp->expiry;
            }
            $expiryMap['Expiry ' . ($idx + 1)] = $exp->expiry;
            $expiryMap['Exp' . ($idx + 1)] = $exp->expiry;
            $expiryMap[$exp->expiry_date] = $exp->expiry;
            $expiryMap[(string)$exp->expiry] = $exp->expiry;
        }

        $defaultExpiry = $expiries->first()->expiry ?? null;

        foreach ( $panels as $panel ) {
            // Find closest ohlc_quotes time matching panel->entry_time (and exit_time if set) for today
            $today         = Carbon::today()->format( 'Y-m-d' );
            $entryDateTime = $today . ' ' . $panel->entry_time;
            $exitDateTime  = $panel->exit_time ? ( $today . ' ' . $panel->exit_time ) : null;
            $nowDateTime   = Carbon::now()->format( 'Y-m-d H:i:s' );

            foreach ( $panel->legs as $leg ) {
                $expiryToUse = $expiryMap[$leg->expiry_type] ?? $defaultExpiry;

                // Find instrument key
                $instrument = Instrument::where( 'name', 'NIFTY' )
                                        ->where( 'strike_price', $leg->strike_price )
                                        ->where( 'instrument_type', $leg->option_type )
                                        ->where( 'expiry', $expiryToUse )
                                        ->first();

                $leg->instrument_key = $instrument ? $instrument->instrument_key : null;
                $leg->entry_price    = 0;
                $leg->exit_price     = null;

                if ( $leg->instrument_key ) {
                    $ohlc_quotes = getTableName( 'ohlc_quotes' );
                    // Fetch entry price
                    $quote = DB::table( $ohlc_quotes )
                               ->where( 'instrument_key', $leg->instrument_key )
                               ->where( 'ts_at', '>=', $entryDateTime )
                               ->orderBy( 'ts_at', 'asc' )
                               ->first();

                    if ( $quote ) {
                        $leg->entry_price = $quote->open; // or close, depending on preference
                    }

                    // Fetch exit price from DB if exit_time is configured
                    if ( $exitDateTime ) {
                        $exitQuote = DB::table( $ohlc_quotes )
                                       ->where( 'instrument_key', $leg->instrument_key )
                                       ->where( 'ts_at', '>=', $exitDateTime )
                                       ->where( 'ts_at', '<=', $today . ' 23:59:59' )
                                       ->orderBy( 'ts_at', 'asc' )
                                       ->first();

                        if ( $exitQuote ) {
                            $leg->exit_price = $exitQuote->open;
                        } elseif ( $nowDateTime >= $exitDateTime ) {
                            // Fallback for market-close boundary (e.g. 15:30 when last 1m candle is 15:29)
                            $lastQuote = DB::table( $ohlc_quotes )
                                           ->where( 'instrument_key', $leg->instrument_key )
                                           ->where( 'ts_at', '<=', $exitDateTime )
                                           ->where( 'ts_at', '>=', $today . ' 09:15:00' )
                                           ->orderBy( 'ts_at', 'desc' )
                                           ->first();

                            if ( $lastQuote ) {
                                $leg->exit_price = $lastQuote->close;
                            }
                        }
                    }
                }
            }
        }

        return response()->json( $panels );
    }

    public function savePanel( Request $request ) {
        $validated = $request->validate( [
            'id'                  => 'nullable|exists:strategy_panels,id',
            'name'                => 'required|string',
            'entry_time'          => 'required',
            'exit_time'           => 'nullable|string',
            'legs'                => 'required|array',
            'legs.*.strike_price' => 'required|numeric',
            'legs.*.option_type'  => 'required|string|in:CE,PE',
            'legs.*.expiry_type'  => 'required|string',
            'legs.*.quantity'     => 'required|integer',
            'legs.*.side'         => 'required|string|in:Buy,Sell',
        ] );

        $isNew = empty( $validated['id'] );

        if ( $isNew ) {
            // Shift all existing panels down to make room at the top (sort_order = 0)
            StrategyPanel::query()->increment( 'sort_order' );
        }

        $panel = StrategyPanel::updateOrCreate(
            [ 'id' => $validated['id'] ?? null ],
            [
                'name'       => $validated['name'],
                'entry_time' => $validated['entry_time'],
                'exit_time'  => $validated['exit_time'] ?? null,
                'sort_order' => $isNew ? 0 : DB::raw( 'sort_order' ), // keep existing order on update
            ]
        );

        $panel->legs()->delete();
        foreach ( $validated['legs'] as $legData ) {
            $panel->legs()->create( $legData );
        }

        return response()->json( [ 'success' => true, 'panel' => $panel->load( 'legs' ) ] );
    }

    public function deletePanel( $id ) {
        StrategyPanel::findOrFail( $id )->delete();

        return response()->json( [ 'success' => true ] );
    }

    public function reorderPanels( Request $request ) {
        $validated = $request->validate( [
            'ordered_ids'   => 'required|array',
            'ordered_ids.*' => 'integer|exists:strategy_panels,id',
        ] );

        foreach ( $validated['ordered_ids'] as $index => $id ) {
            StrategyPanel::where( 'id', $id )->update( [ 'sort_order' => $index ] );
        }

        return response()->json( [ 'success' => true ] );
    }

    public function updateAllTimes( Request $request ) {
        $validated = $request->validate( [
            'entry_time' => 'nullable|string',
            'exit_time'  => 'nullable|string',
        ] );

        $updates = [];
        if ( $request->filled( 'entry_time' ) ) {
            $updates['entry_time'] = $validated['entry_time'];
        }
        if ( $request->exists( 'exit_time' ) ) {
            $updates['exit_time'] = $validated['exit_time'] ?: null;
        }

        if ( ! empty( $updates ) ) {
            StrategyPanel::query()->update( $updates );
        }

        return response()->json( [ 'success' => true ] );
    }

    public function getWsUrl() {
        $token = config( 'services.upstox.analytics_token' );
        if ( ! $token ) {
            return response()->json( [ 'error' => 'Upstox access token not configured' ], 400 );
        }

        $response = Http::withHeaders( [
            'Accept'        => 'application/json',
            'Authorization' => 'Bearer ' . $token,
        ] )->get( 'https://api.upstox.com/v3/feed/market-data-feed/authorize' );

        if ( $response->successful() ) {
            return response()->json( $response->json() );
        }

        return response()->json( [ 'error' => 'Failed to fetch WS URL', 'details' => $response->body() ], $response->status() );
    }

    public function generateFromTemplate( Request $request ) {
        $validated = $request->validate([
            'strategy_id'         => 'required|integer',
            'atm'                 => 'required|numeric',
            'expiry_type'         => 'nullable|string',
            'entry_time'          => 'nullable|string',
            'exit_time'           => 'nullable|string',
            'auto_hedge'          => 'nullable|boolean',
            'target_margin_lakhs' => 'nullable|numeric|min:0.5|max:100',
        ]);

        // 1. Fetch template strategy definition
        $strategy = DB::table('backtest_strategies')->where('id', $validated['strategy_id'])->first();
        if (!$strategy) {
            return response()->json(['error' => 'Strategy template not found.'], 404);
        }

        $definition = json_decode($strategy->definition, true);
        $parameters = json_decode($strategy->parameters, true);

        $atm = (float) $validated['atm'];
        $entryTime = !empty($validated['entry_time']) ? $validated['entry_time'] : ($parameters['entry_time'] ?? '09:15');
        $exitTime = !empty($validated['exit_time']) ? $validated['exit_time'] : null;
        $targetExpiryType = $validated['expiry_type'] ?? 'Current';
        $autoHedge = $request->has('auto_hedge') ? (bool) $validated['auto_hedge'] : true;
        $targetMarginLakhs = (float) ($validated['target_margin_lakhs'] ?? 8.5);
        $maxMarginRupees = $targetMarginLakhs * 100000;

        // Resolve expiry timestamp for broker instrument lookup
        $expiries = DB::table('nse_expiries')
            ->where('trading_symbol', 'NIFTY')
            ->where('instrument_type', 'OPT')
            ->where('expiry_date', '>=', today()->toDateString())
            ->orderBy('expiry_date')
            ->take(5)
            ->get();

        $expiryMap = [];
        foreach ($expiries as $idx => $exp) {
            if ($idx === 0) $expiryMap['Current'] = $exp->expiry;
            elseif ($idx === 1) $expiryMap['Next'] = $exp->expiry;
            $expiryMap['Expiry ' . ($idx + 1)] = $exp->expiry;
            $expiryMap['Exp' . ($idx + 1)] = $exp->expiry;
            $expiryMap[$exp->expiry_date] = $exp->expiry;
            $expiryMap[(string) $exp->expiry] = $exp->expiry;
        }
        $expiryToUse = $expiryMap[$targetExpiryType] ?? ($expiries->first()->expiry ?? null);

        $legsData = [];
        if (isset($definition['legs']) && is_array($definition['legs'])) {
            foreach ($definition['legs'] as $legDef) {
                $moneyness    = strtoupper($legDef['moneyness'] ?? 'ATM');
                $offset       = (float) ($legDef['strike_offset'] ?? 0);
                $optionType   = strtoupper($legDef['option_type'] ?? 'CE');
                $lots         = (int) ($legDef['lots'] ?? 1);
                $side         = ucfirst(strtolower($legDef['side'] ?? 'Sell'));

                // Standard NIFTY lot size multiplier is 65
                $quantity = $lots * 65;

                $moneynessAdj = match ($moneyness) {
                    'ITM'   => -50 - $offset,
                    'OTM'   => 50 + $offset,
                    default => 0,
                };
                $strikePrice = $atm + $moneynessAdj;

                $legsData[] = [
                    'strike_price' => $strikePrice,
                    'option_type'  => $optionType,
                    'expiry_type'  => $targetExpiryType,
                    'quantity'     => $quantity,
                    'side'         => $side,
                ];
            }
        }

        // 2. Auto-add BUY hedge legs via Upstox Broker Margin API
        $marginInfo = [
            'final_margin'        => null,
            'required_margin'     => null,
            'final_margin_lakhs'  => null,
            'target_margin_lakhs' => $targetMarginLakhs,
            'within_budget'       => true,
            'hedges_added'        => [],
            'alert'               => false,
            'message'             => null,
        ];

        if ($autoHedge && !empty($legsData) && $expiryToUse) {
            $hedgeResult = $this->resolveAutoBuyHedges($legsData, $expiryToUse, $targetExpiryType, $maxMarginRupees);
            if (!empty($hedgeResult['hedges'])) {
                $legsData = array_merge($hedgeResult['hedges'], $legsData);
            }
            $marginInfo = array_merge($marginInfo, $hedgeResult['margin']);
        }

        // Shift existing panels down so newly generated strategy appears at top
        StrategyPanel::query()->increment('sort_order');

        // 3. Create Strategy Panel & Save Legs
        $panel = StrategyPanel::create([
            'name'       => $strategy->name . ' (ATM ' . $atm . ')',
            'entry_time' => $entryTime,
            'exit_time'  => $exitTime,
            'sort_order' => 0,
        ]);

        foreach ($legsData as $leg) {
            $panel->legs()->create($leg);
        }

        return response()->json([
            'success' => true,
            'panel'   => $panel->load('legs'),
            'margin'  => $marginInfo,
        ]);
    }

    /**
     * Resolve OTM BUY hedge legs for SELL positions so hedged final_margin <= $maxMarginRupees.
     */
    protected function resolveAutoBuyHedges(array $legsData, $expiryToUse, string $targetExpiryType, float $maxMarginRupees): array
    {
        $sellCeQty = 0;
        $sellPeQty = 0;
        $maxSellCeStrike = null;
        $minSellPeStrike = null;

        foreach ($legsData as $leg) {
            $isSell = strtoupper($leg['side'] ?? '') === 'SELL';
            $isBuy  = strtoupper($leg['side'] ?? '') === 'BUY';
            $type   = strtoupper($leg['option_type'] ?? '');
            $qty    = (int) ($leg['quantity'] ?? 0);
            $strike = (float) ($leg['strike_price'] ?? 0);

            if ($type === 'CE') {
                if ($isSell) {
                    $sellCeQty += $qty;
                    $maxSellCeStrike = ($maxSellCeStrike === null) ? $strike : max($maxSellCeStrike, $strike);
                } elseif ($isBuy) {
                    $sellCeQty = max(0, $sellCeQty - $qty);
                }
            } elseif ($type === 'PE') {
                if ($isSell) {
                    $sellPeQty += $qty;
                    $minSellPeStrike = ($minSellPeStrike === null) ? $strike : min($minSellPeStrike, $strike);
                } elseif ($isBuy) {
                    $sellPeQty = max(0, $sellPeQty - $qty);
                }
            }
        }

        if ($sellCeQty <= 0 && $sellPeQty <= 0) {
            $baseMargin = $this->fetchBrokerMarginForLegs($legsData, $expiryToUse);
            return [
                'hedges' => [],
                'margin' => $this->formatMarginOutcome($baseMargin, [], $maxMarginRupees),
            ];
        }

        // Candidate OTM offsets from furthest (cheapest) to closest (max margin reduction)
        $offsets = [1000, 750, 500, 400, 300, 250, 200, 150, 100, 50];
        $bestHedges = [];
        $bestMargin = null;
        $chosenHedges = [];
        $chosenMargin = null;

        foreach ($offsets as $offset) {
            $candidateHedges = [];
            if ($sellCeQty > 0 && $maxSellCeStrike !== null) {
                $candidateHedges[] = [
                    'strike_price' => $maxSellCeStrike + $offset,
                    'option_type'  => 'CE',
                    'expiry_type'  => $targetExpiryType,
                    'quantity'     => $sellCeQty,
                    'side'         => 'Buy',
                ];
            }
            if ($sellPeQty > 0 && $minSellPeStrike !== null) {
                $candidateHedges[] = [
                    'strike_price' => $minSellPeStrike - $offset,
                    'option_type'  => 'PE',
                    'expiry_type'  => $targetExpiryType,
                    'quantity'     => $sellPeQty,
                    'side'         => 'Buy',
                ];
            }

            $res = $this->fetchBrokerMarginForLegs(array_merge($candidateHedges, $legsData), $expiryToUse);
            if (!$res['success']) {
                // If API failed (token/network/missing instrument), stop probing
                if ($bestMargin === null) {
                    $bestMargin = $res;
                    $bestHedges = $candidateHedges;
                }
                break;
            }

            $finalMargin = (float) $res['final_margin'];
            if ($bestMargin === null || $finalMargin < (float) $bestMargin['final_margin']) {
                $bestMargin = $res;
                $bestHedges = $candidateHedges;
            }

            if ($finalMargin <= $maxMarginRupees) {
                $chosenHedges = $candidateHedges;
                $chosenMargin = $res;
                break; // Furthest OTM hedge that fits within budget
            }
        }

        $finalHedges = !empty($chosenHedges) ? $chosenHedges : $bestHedges;
        $finalMarginRes = $chosenMargin ?? $bestMargin ?? ['success' => false, 'error' => 'Unable to fetch margin from broker API.'];

        return [
            'hedges' => $finalHedges,
            'margin' => $this->formatMarginOutcome($finalMarginRes, $finalHedges, $maxMarginRupees),
        ];
    }

    protected function formatMarginOutcome(array $marginRes, array $hedges, float $maxMarginRupees): array
    {
        $targetLakhs = round($maxMarginRupees / 100000, 2);

        if (empty($marginRes['success'])) {
            return [
                'final_margin'        => null,
                'required_margin'     => null,
                'final_margin_lakhs'  => null,
                'target_margin_lakhs' => $targetLakhs,
                'within_budget'       => false,
                'hedges_added'        => $hedges,
                'alert'               => true,
                'message'             => 'Broker Margin API Alert: ' . ($marginRes['error'] ?? 'Could not fetch margin.') . " (Target: ₹{$targetLakhs}L)",
            ];
        }

        $final = (float) $marginRes['final_margin'];
        $required = (float) $marginRes['required_margin'];
        $finalLakhs = round($final / 100000, 2);
        $withinBudget = ($final <= $maxMarginRupees);

        $hedgeDesc = collect($hedges)->map(fn($h) => "BUY {$h['strike_price']} {$h['option_type']} ({$h['quantity']})")->implode(', ');
        $msg = $withinBudget
            ? "Hedged Margin: ₹{$finalLakhs}L (within ₹{$targetLakhs}L limit)" . ($hedgeDesc ? " · Added: {$hedgeDesc}" : '')
            : "ALERT: Hedged Margin ₹{$finalLakhs}L exceeds ₹{$targetLakhs}L limit!" . ($hedgeDesc ? " (Closest hedge added: {$hedgeDesc})" : '');

        return [
            'final_margin'        => round($final, 2),
            'required_margin'     => round($required, 2),
            'final_margin_lakhs'  => $finalLakhs,
            'target_margin_lakhs' => $targetLakhs,
            'within_budget'       => $withinBudget,
            'hedges_added'        => $hedges,
            'alert'               => !$withinBudget,
            'message'             => $msg,
        ];
    }

    /**
     * Call Upstox Margin API (/v2/charges/margin) for a set of strategy legs.
     */
    protected function fetchBrokerMarginForLegs(array $legs, $expiryToUse): array
    {
        $instrumentsPayload = [];
        foreach ($legs as $leg) {
            $inst = Instrument::where('name', 'NIFTY')
                ->where('strike_price', $leg['strike_price'])
                ->where('instrument_type', strtoupper($leg['option_type']))
                ->where('expiry', $expiryToUse)
                ->first();

            if (!$inst) {
                return [
                    'success' => false,
                    'error'   => "Instrument not found for NIFTY {$leg['strike_price']} {$leg['option_type']}.",
                ];
            }

            $instrumentsPayload[] = [
                'instrument_key'   => $inst->instrument_key,
                'quantity'         => (int) $leg['quantity'],
                'transaction_type' => strtoupper($leg['side']) === 'BUY' ? 'BUY' : 'SELL',
                'product'          => 'D',
            ];
        }

        $tokens = array_values(array_filter([
            config('services.upstox.analytics_token'),
            config('services.upstox.access_token'),
        ]));

        $lastError = 'No Upstox API token configured.';
        foreach ($tokens as $token) {
            try {
                $response = Http::withToken($token)
                    ->acceptJson()
                    ->timeout(10)
                    ->post('https://api.upstox.com/v2/charges/margin', [
                        'instruments' => $instrumentsPayload,
                    ]);

                if ($response->successful()) {
                    $json = $response->json();
                    $data = $json['data'] ?? [];
                    return [
                        'success'         => true,
                        'required_margin' => (float) ($data['required_margin'] ?? 0),
                        'final_margin'    => (float) ($data['final_margin'] ?? $data['required_margin'] ?? 0),
                    ];
                }

                $errJson = $response->json();
                $lastError = $errJson['errors'][0]['message'] ?? ("HTTP " . $response->status());
                if ($response->status() !== 401) {
                    break;
                }
            } catch (\Throwable $e) {
                $lastError = $e->getMessage();
            }
        }

        return [
            'success' => false,
            'error'   => $lastError,
        ];
    }
}
