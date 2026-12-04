<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Services\Ai\PromotionDraftService;
use App\Services\PromotionEngineService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PromotionController extends Controller
{
    public function __construct(
        protected PromotionEngineService $promotionService,
        protected PromotionDraftService $draftService
    ) {}

    public function index(): View
    {
        $promotions = $this->promotionService->paginateHistory(25);
        $summary = $this->promotionService->summary();

        return view('promotions.index', [
            'promotions' => $promotions,
            'totalSent' => $summary['total_sent'],
            'totalOpened' => $summary['total_opened'],
            'totalCustomers' => $summary['total_customers'],
        ]);
    }

    public function send(Request $request): RedirectResponse
    {
        @set_time_limit(120);

        $targetCustomer = $request->filled('customer_id')
            ? Customer::findOrFail((int) $request->input('customer_id'))
            : null;

        $result = $this->promotionService->run($targetCustomer);

        return redirect()->route('promotions.index')->with(
            'success',
            "Promotion dispatch completed: {$result['dispatched_count']} queued, {$result['skipped_count']} skipped."
        );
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
