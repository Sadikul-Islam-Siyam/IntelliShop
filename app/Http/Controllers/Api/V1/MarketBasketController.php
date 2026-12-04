<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\MarketBasketRule;
use App\Services\MarketBasketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MarketBasketController extends Controller
{
    public function __construct(
        protected MarketBasketService $basketService
    ) {}

    public function run(Request $request): JsonResponse
    {
        $minSupport = (float) ($request->input('min_support', 0.01) ?? 0.01);
        $minConfidence = (float) ($request->input('min_confidence', 0.10) ?? 0.10);
        $minLift = (float) ($request->input('min_lift', 1.00) ?? 1.00);

        $rules = $this->basketService->mineRules($minSupport, $minConfidence, $minLift);

        $loaded = MarketBasketRule::whereIn('id', $rules->pluck('id'))
            ->with(['antecedent:id,name,sku', 'consequent:id,name,sku'])
            ->get();

        return response()->json([
            'message' => "Association rule mining completed. {$loaded->count()} rules stored.",
            'rule_count' => $loaded->count(),
            'data' => $loaded,
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $productId = $request->filled('product_id') ? (int) $request->input('product_id') : null;
        $perPage = (int) $request->input('per_page', 25);

        return response()->json($this->basketService->listRules($productId, $perPage));
    }
}
