<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\RecommendationReviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * RecommendationReviewController (Sub-Features #46 & #59)
 */
class RecommendationReviewController extends Controller
{
    public function __construct(
        protected RecommendationReviewService $reviewService
    ) {}
    public function review(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'action' => 'required|string|in:approve,approved,modify,modified,reject,rejected',
            'notes' => 'nullable|string|max:500',
            'reason' => 'nullable|string|max:500',
            'quantity' => 'nullable|integer|min:0',
            'modified_quantity' => 'nullable|integer|min:0',
            'discount_pct' => 'nullable|numeric|min:1|max:90',
            'supplier_id' => 'nullable|integer|exists:suppliers,id',
            'branch_id' => 'nullable|integer|exists:branches,id',
            'unit_price' => 'nullable|numeric|min:0',
        ]);

        return response()->json(
            $this->reviewService->review($id, $validated, $request->user(), $request->ip())
        );
    }
    public function reviewReorder(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'action' => 'required|string|in:approve,approved,modify,modified,reject,rejected',
            'quantity' => 'nullable|integer|min:0',
            'modified_quantity' => 'nullable|integer|min:0',
            'supplier_id' => 'nullable|integer|exists:suppliers,id',
            'branch_id' => 'nullable|integer|exists:branches,id',
            'unit_price' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:500',
            'reason' => 'nullable|string|max:500',
        ]);

        return response()->json(
            $this->reviewService->reviewReorder($id, $validated, $request->user(), $request->ip())
        );
    }
}
