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

    /**
     * GET /api/v1/purchase-orders
     */
    public function index(Request $request): JsonResponse
    {
        $perPage = min(100, max(1, (int) $request->query('per_page', 20)));
        $query = PurchaseOrder::query()
            ->with(['supplier:id,name', 'branch:id,name', 'creator:id,name'])
            ->withCount('items')
            ->orderByDesc('id');

        if ($request->filled('branch_id')) {
            $query->where('branch_id', (int) $request->query('branch_id'));
        }
        if ($request->filled('supplier_id')) {
            $query->where('supplier_id', (int) $request->query('supplier_id'));
        }
        if ($status = trim((string) $request->query('status', ''))) {
            if ($status === 'receivable') {
                $query->whereIn('status', [
                    PurchaseOrder::STATUS_APPROVED,
                    PurchaseOrder::STATUS_ORDERED,
                    PurchaseOrder::STATUS_PARTIALLY_RECEIVED,
                ]);
            } else {
                $query->where('status', $status);
            }
        }
        if ($request->filled('is_auto_generated')) {
            $query->where('is_auto_generated', filter_var($request->query('is_auto_generated'), FILTER_VALIDATE_BOOLEAN));
        }

        $paginated = $query->paginate($perPage);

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

    /**
     * POST /api/v1/purchase-orders
     */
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

    /**
     * GET /api/v1/purchase-orders/{purchaseOrder}
     */
    public function show(PurchaseOrder $purchaseOrder): JsonResponse
    {
        $purchaseOrder->load([
            'supplier:id,name,contact_person,phone,email',
            'branch:id,name,address',
            'creator:id,name',
            'items.product:id,name,sku,barcode,is_expiry_tracked,shelf_life_days',
            'purchases.product:id,name,sku',
            'purchases.receiver:id,name',
        ]);

        return response()->json([
            'data' => $purchaseOrder,
        ]);
    }

    /**
     * PATCH /api/v1/purchase-orders/{purchaseOrder}
     */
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
}
