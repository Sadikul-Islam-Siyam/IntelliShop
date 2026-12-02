<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\PurchaseOrder;
use App\Services\ReceivingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReceivingController extends Controller
{
    public function __construct(
        protected ReceivingService $receivingService
    ) {}

    /**
     * POST /api/v1/purchase-orders/{purchaseOrder}/receive
     */
    public function store(Request $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        $validated = $request->validate([
            'notes' => 'nullable|string|max:200',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|integer|exists:products,id',
            'items.*.quantity_received' => 'required|integer|min:0',
            'items.*.batch_no' => 'nullable|string|max:50',
            'items.*.expiry_date' => 'nullable|date',
            'items.*.unit_cost' => 'nullable|numeric|min:0',
        ]);

        $result = $this->receivingService->receive(
            $purchaseOrder,
            $validated['items'],
            (int) $request->user()->id,
            $validated['notes'] ?? null
        );

        return response()->json([
            'data' => $result,
        ], 201);
    }
}
