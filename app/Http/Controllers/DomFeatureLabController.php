<?php

namespace App\Http\Controllers;

use App\Services\OrderFlow\DomFeatureLabService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DomFeatureLabController extends Controller
{
    public function __construct(private readonly DomFeatureLabService $service)
    {
    }

    public function index(Request $request): View
    {
        $symbol = strtoupper(trim((string) $request->input('symbol', 'NIFTY')));
        if (!in_array($symbol, ['NIFTY', 'BANKNIFTY'], true)) {
            $symbol = 'NIFTY';
        }

        $availableMeta = $this->service->getAvailableDatesMeta($symbol);
        $todayDate = Carbon::today('Asia/Kolkata')->toDateString();

        $datesParam = $this->parseDatesParam($request);
        $analysis = $this->service->analyze([
            'symbol'    => $symbol,
            'tf'        => $request->input('tf', 5),
            'max_qty'   => $request->input('max_qty', DomFeatureLabService::DEFAULT_MAX_QTY),
            'from_date' => $request->input('from_date'),
            'to_date'   => $request->input('to_date'),
            'dates'     => $datesParam,
        ]);

        return view('order-flow-depth.feature-lab', [
            'todayDate'      => $todayDate,
            'availableMeta'  => $availableMeta,
            'analysis'       => $analysis,
            'selectedDates'  => $analysis['meta']['selected_dates'],
            'explicitDates'  => $datesParam,
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $datesParam = $this->parseDatesParam($request);
        $analysis = $this->service->analyze([
            'symbol'    => $request->input('symbol', 'NIFTY'),
            'tf'        => $request->input('tf', 5),
            'max_qty'   => $request->input('max_qty', DomFeatureLabService::DEFAULT_MAX_QTY),
            'from_date' => $request->input('from_date'),
            'to_date'   => $request->input('to_date'),
            'dates'     => $datesParam,
        ]);

        return response()->json([
            'success' => true,
            'data'    => $analysis,
        ]);
    }

    private function parseDatesParam(Request $request): array
    {
        $raw = $request->input('dates');
        if (is_array($raw)) {
            return array_values(array_filter($raw));
        }
        if (is_string($raw) && trim($raw) !== '') {
            return array_values(array_filter(array_map('trim', explode(',', $raw))));
        }
        return [];
    }
}
