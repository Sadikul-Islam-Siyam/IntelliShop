<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\SalesAnomaly;
use App\Services\SalesAnomalyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * AnomalyController (Sub-Features #52 & #54)
 *
 * Exposes statistical anomaly detection and the Anomaly Review Workflow
 * (acknowledge / explain / dismiss) with full contextual metadata.
 */
class AnomalyController extends Controller
{
    public function __construct(
        protected SalesAnomalyService $anomalyService
    ) {}
    public function run(Request $request): JsonResponse
    {
        $productId = $request->input('product_id') ? (int) $request->input('product_id') : null;
        $branchId = $request->input('branch_id') ? (int) $request->input('branch_id') : $request->user()?->branch_id;
        $lookbackDays = (int) ($request->input('lookback_days', 60) ?? 60);

        $anomalies = $this->anomalyService->runDetection($productId, $branchId ? (int) $branchId : null, $lookbackDays);

        $loaded = SalesAnomaly::whereIn('id', $anomalies->pluck('id'))
            ->with(['product:id,name,sku,category_id', 'branch:id,name'])
            ->get()
            ->map(function (SalesAnomaly $anomaly) {
                $arr = $anomaly->toArray();
                $arr['context'] = $this->anomalyService->buildContextForAnomaly($anomaly);
                return $arr;
            });

        return response()->json([
            'message' => "Statistical anomaly detection completed. {$loaded->count()} anomalies flagged.",
            'count' => $loaded->count(),
            'signal_notice' => 'Alert is a statistical screening signal, not proof of error or fraud.',
            'data' => $loaded,
        ]);
    }
    public function index(Request $request): JsonResponse
    {
        $paginated = $this->anomalyService->paginate(
            $request->only(['status', 'branch_id', 'product_id']),
            (int) $request->input('per_page', 25)
        );

        return response()->json($paginated);
    }
    public function show(SalesAnomaly $anomaly): JsonResponse
    {
        $anomaly->load(['product:id,name,sku,category_id', 'branch:id,name']);
        $context = $this->anomalyService->buildContextForAnomaly($anomaly);

        return response()->json([
            'data' => array_merge($anomaly->toArray(), [
                'context' => $context,
            ]),
            'context' => $context,
        ]);
    }
    public function review(Request $request, SalesAnomaly $anomaly): JsonResponse
    {
        $validated = $request->validate([
            'action' => 'required|string|in:acknowledge,acknowledged,explain,explained,dismiss,dismissed',
            'notes' => 'nullable|string|max:500',
            'explanation' => 'nullable|string|max:500',
        ]);

        $result = $this->anomalyService->review(
            $anomaly,
            (string) $validated['action'],
            $validated['notes'] ?? $validated['explanation'] ?? null,
            $request->user()?->id,
            $request->ip()
        );

        return response()->json([
            'message' => "Anomaly status updated to {$result['status']}.",
            'data' => array_merge($result['anomaly']->toArray(), [
                'context' => $result['context'],
            ]),
            'context' => $result['context'],
        ]);
    }
}
