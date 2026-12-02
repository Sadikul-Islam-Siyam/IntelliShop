<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Services\PurchaseOrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PurchaseOrderItemController extends Controller
{
    public function __construct(
        protected PurchaseOrderService $purchaseOrderService
    ) {}

    /**
     * POST /api/v1/purchase-orders/{purchaseOrder}/items
     * Supports either a single item payload or an `items` array.
     */
    public function store(Request $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        if (is_array($request->input('items'))) {
            $validated = $request->validate([
                'items' => 'required|array|min:1',
                'items.*.product_id' => 'required|integer|exists:products,id',
                'items.*.quantity' => 'required|integer|min:1',
                'items.*.unit_price' => 'nullable|numeric|min:0',
            ]);

            $savedItems = [];
            $allWarnings = [];
            foreach ($validated['items'] as $line) {
                $res = $this->purchaseOrderService->addItem($purchaseOrder, $line, $request->user()?->id);
                $savedItems[] = $res['item'];
                if (!empty($res['warnings'])) {
                    $allWarnings[(string) $res['item']->product_id] = $res['warnings'];
                }
            }

            return response()->json([
                'data' => [
                    'items' => $savedItems,
                    'purchase_order' => $purchaseOrder->fresh(['items.product']),
                    'warnings' => $allWarnings,
                ],
            ], 201);
        }

        $validated = $request->validate([
            'product_id' => 'required|integer|exists:products,id',
            'quantity' => 'required|integer|min:1',
            'unit_price' => 'nullable|numeric|min:0',
        ]);

        $result = $this->purchaseOrderService->addItem($purchaseOrder, $validated, $request->user()?->id);

        return response()->json([
            'data' => [
                'item' => $result['item'],
                'purchase_order' => $result['purchase_order'],
                'warnings' => $result['warnings'],
                'terms' => $result['terms'],
                'suggested_quantity' => $result['suggested_quantity'],
            ],
        ], 201);
    }

    /**
     * PUT/PATCH /api/v1/purchase-orders/{purchaseOrder}/items/{item}
     */
    public function update(Request $request, PurchaseOrder $purchaseOrder, PurchaseOrderItem $item): JsonResponse
    {
        $validated = $request->validate([
            'quantity' => 'required|integer|min:1',
            'unit_price' => 'nullable|numeric|min:0',
        ]);

        $result = $this->purchaseOrderService->updateItem($purchaseOrder, $item, $validated, $request->user()?->id);

        return response()->json([
            'data' => [
                'item' => $result['item'],
                'purchase_order' => $result['purchase_order'],
                'warnings' => $result['warnings'],
                'terms' => $result['terms'],
                'suggested_quantity' => $result['suggested_quantity'],
            ],
        ]);
    }

    /**
     * DELETE /api/v1/purchase-orders/{purchaseOrder}/items/{item}
     */
    public function destroy(Request $request, PurchaseOrder $purchaseOrder, PurchaseOrderItem $item): JsonResponse
    {
        $po = $this->purchaseOrderService->removeItem($purchaseOrder, $item, $request->user()?->id);

        return response()->json([
            'data' => [
                'purchase_order' => $po->fresh(['items.product']),
            ],
        ]);
    }
}
