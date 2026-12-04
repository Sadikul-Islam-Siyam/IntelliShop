<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\PurchaseOrder;
use App\Services\PurchaseOrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PurchaseOrderController extends Controller
{
    public function __construct(
        protected PurchaseOrderService $purchaseOrderService
    ) {}
    public function index(Request $request): JsonResponse
    {
        $paginated = $this->purchaseOrderService->paginate(
            $request->only(['branch_id', 'supplier_id', 'status', 'is_auto_generated', 'search']),
            (int) $request->query('per_page', 20)
        );

        return response()->json([
            'data' => $paginated->items(),
            'meta' => [
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'per_page' => $paginated->perPage(),
                'total' => $paginated->total(),
            ],
        ]);
    }
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'supplier_id' => 'required|integer|exists:suppliers,id',
            'branch_id' => 'required|integer|exists:branches,id',
            'order_date' => 'nullable|date',
            'expected_date' => 'nullable|date|after_or_equal:order_date',
            'is_auto_generated' => 'nullable|boolean',
        ]);

        $po = $this->purchaseOrderService->create($validated, $request->user()?->id);

        return response()->json([
            'data' => $po,
        ], 201);
    }
    public function show(PurchaseOrder $purchaseOrder): JsonResponse
    {
        return response()->json([
            'data' => $this->purchaseOrderService->loadDetails($purchaseOrder),
        ]);
    }
    public function update(Request $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        $validated = $request->validate([
            'status' => 'sometimes|string|in:pending,approved,ordered,cancelled',
            'expected_date' => 'sometimes|nullable|date',
        ]);

        if (array_key_exists('expected_date', $validated)) {
            $purchaseOrder->update(['expected_date' => $validated['expected_date']]);
        }

        if (!empty($validated['status'])) {
            $purchaseOrder = $this->purchaseOrderService->updateStatus(
                $purchaseOrder,
                $validated['status'],
                $request->user()?->id
            );
        }

        return response()->json([
            'data' => $purchaseOrder->fresh(['supplier', 'branch', 'creator', 'items.product']),
        ]);
    }
    public function updateStatus(Request $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        $validated = $request->validate([
            'status' => 'required|string|in:pending,approved,ordered,cancelled',
        ]);

        $updated = $this->purchaseOrderService->updateStatus(
            $purchaseOrder,
            (string) $validated['status'],
            $request->user()?->id
        );

        return response()->json([
            'message' => "Purchase Order #{$updated->id} updated to {$updated->status}.",
            'data' => $updated,
        ]);
    }
}
