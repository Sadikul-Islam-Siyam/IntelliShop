<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Services\Ai\PromotionDraftService;
use App\Services\PromotionEngineService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PromotionController extends Controller
{
    public function __construct(
        protected PromotionEngineService $promotionService,
        protected PromotionDraftService $draftService
    ) {}
    public function index(Request $request): JsonResponse
    {
        $promotions = $this->promotionService->paginateHistory((int) $request->query('per_page', 50));

        return response()->json($promotions);
    }
    public function send(Request $request): JsonResponse
    {
        $targetCustomer = $request->filled('customer_id')
            ? Customer::findOrFail((int) $request->input('customer_id'))
            : null;

        $result = $this->promotionService->run($targetCustomer);

        return response()->json([
            'message' => "Promotion dispatch completed: {$result['dispatched_count']} queued, {$result['skipped_count']} skipped.",
            'data' => $result,
        ]);
    }
    public function aiDraft(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'segment' => ['nullable', 'string', 'max:50'],
            'goal' => ['nullable', 'string', 'max:200'],
        ]);

        $draft = $this->draftService->draftCampaign(
            segment: (string) ($validated['segment'] ?? 'VIP'),
            goal: $validated['goal'] ?? null
        );

        return response()->json(['data' => $draft]);
    }
}
