<?php

namespace App\Http\Controllers;

use App\Services\OrderFlow\DualDomConfluenceService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DualDomConfluenceLabController extends Controller
{
    public function __construct(private readonly DualDomConfluenceService $service)
    {
    }

    public function index(Request $request): View
    {
        $availableDates = $this->service->getAvailableDates();
        $todayDate = Carbon::today('Asia/Kolkata')->toDateString();
        $defaultDate = $availableDates->first() ?? $todayDate;

        $selectedDate = $request->filled('date')
            ? Carbon::parse($request->input('date'))->toDateString()
            : $defaultDate;

        $weights = $this->extractWeights($request);
        $analysis = $this->service->analyze($selectedDate, $weights);

        return view('order-flow-depth.confluence-lab', [
            'selectedDate'   => $selectedDate,
            'todayDate'      => $todayDate,
            'availableDates' => $availableDates,
            'analysis'       => $analysis,
            'defaultWeights' => DualDomConfluenceService::DEFAULT_WEIGHTS,
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $todayDate = Carbon::today('Asia/Kolkata')->toDateString();
        $date = $request->filled('date')
            ? Carbon::parse($request->input('date'))->toDateString()
            : ($this->service->getAvailableDates()->first() ?? $todayDate);

        $weights = $this->extractWeights($request);

        return response()->json([
            'success' => true,
            'data'    => $this->service->analyze($date, $weights),
        ]);
    }

    private function extractWeights(Request $request): array
    {
        $out = [];
        foreach (array_keys(DualDomConfluenceService::DEFAULT_WEIGHTS) as $key) {
            if ($request->filled("w_{$key}")) {
                $out[$key] = (float) $request->input("w_{$key}");
            }
        }
        return $out;
    }
}
