<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\PriorityScorer;
use App\Services\RecommendationEngine;
use App\Services\RecommendationReviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * RecommendationController (Sub-Features #57 & #58)
 */
class RecommendationController extends Controller
{
    public function __construct(
        protected RecommendationEngine $recommendationEngine,
        protected PriorityScorer $priorityScorer,
        protected RecommendationReviewService $reviewService
    ) {}
    public function run(Request $request): JsonResponse
    {
        $branchId = $request->filled('branch_id')
            ? (int) $request->input('branch_id')
            : ($request->user()?->branch_id ? (int) $request->user()->branch_id : null);

        if ($request->has('facts') && is_array($request->input('facts'))) {
            $evaluated = $this->recommendationEngine->evaluateForwardChainingRules($request->input('facts'));

            return response()->json([
                'message' => sprintf('Forward-chaining rule evaluation completed. %d recommendations generated.', count($evaluated)),
                'count' => count($evaluated),
                'data' => $evaluated,
            ]);
        }

        $recommendations = $this->recommendationEngine->runForBranch($branchId);

        AuditLogger::log(
            $request->user()?->id,
            'recommendations.run',
            'ai_recommendations',
            null,
            [
                'branch_id' => $branchId,
                'count' => $recommendations->count(),
            ],
            $request->ip()
        );

        return response()->json([
            'message' => sprintf('Recommendation engine run completed. %d prioritized recommendations active.', $recommendations->count()),
            'count' => $recommendations->count(),
            'data' => $recommendations->values(),
        ]);
    }
    public function index(Request $request): JsonResponse
    {
        $ranked = $this->reviewService->listRankedQueue(
            $request->only(['status', 'type', 'priority', 'branch_id'])
        );

        return response()->json([
            'data' => $ranked,
            'meta' => [
                'count' => $ranked->count(),
                'weights' => $this->priorityScorer->resolveWeights(),
            ],
        ]);
    }
}
