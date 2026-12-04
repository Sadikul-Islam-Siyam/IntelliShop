<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Services\PriorityScorer;
use App\Services\RecommendationEngine;
use App\Services\RecommendationReviewService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RecommendationController extends Controller
{
    public function __construct(
        protected RecommendationEngine $recommendationEngine,
        protected PriorityScorer $priorityScorer,
        protected RecommendationReviewService $reviewService
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $branches = Branch::query()->where('status', 'active')->orderBy('name')->get();
        $selectedBranchId = $request->filled('branch_id') ? (int) $request->input('branch_id') : $user?->branch_id;

        $recommendations = $this->reviewService->listRankedQueue([
            'status' => $request->input('status'),
            'type' => $request->input('type'),
            'priority' => $request->input('priority'),
            'branch_id' => $selectedBranchId,
        ]);

        return view('recommendations.index', [
            'user' => $user,
            'branches' => $branches,
            'selectedBranchId' => $selectedBranchId,
            'recommendations' => $recommendations,
            'weights' => $this->priorityScorer->resolveWeights(),
        ]);
    }

    public function run(Request $request): RedirectResponse
    {
        $branchId = $request->filled('branch_id') ? (int) $request->input('branch_id') : $request->user()?->branch_id;
        $recs = $this->recommendationEngine->runForBranch($branchId ? (int) $branchId : null);

        return redirect()->route('recommendations.index', ['branch_id' => $branchId])
            ->with('success', "Forward-chaining recommendation engine executed. {$recs->count()} recommendations ranked.");
    }

    public function review(Request $request, int $id): RedirectResponse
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

        $result = $this->reviewService->review($id, $validated, $request->user(), $request->ip());

        return redirect()->back()->with('success', $result['message'] ?? 'Recommendation review completed.');
    }
}
