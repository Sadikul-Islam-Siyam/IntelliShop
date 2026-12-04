<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\InventoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class InventoryController extends Controller
{
    public function __construct(
        protected InventoryService $inventoryService
    ) {}
    public function index(Request $request): JsonResponse
    {
        $inventory = $this->inventoryService->paginateStock(
            $request->user(),
            $request->only(['branch_id', 'product_id', 'search', 'low_stock_only']),
            (int) $request->query('per_page', 25)
        );

        return response()->json([
            'data' => $inventory->items(),
            'meta' => [
                'current_page' => $inventory->currentPage(),
                'per_page' => $inventory->perPage(),
                'total' => $inventory->total(),
                'last_page' => $inventory->lastPage(),
            ],
        ], Response::HTTP_OK);
    }
    public function adjust(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'signed_quantity' => ['required', 'integer', 'not_in:0'],
            'type' => ['required', 'string', 'in:stock_in,stock_out,adjustment,transfer_in,transfer_out,return'],
            'reason' => ['required', 'string', 'max:255'],
            'batch_id' => ['nullable', 'integer', 'exists:inventory_batches,id'],
        ]);

        $txId = $this->inventoryService->adjust(
            productId: (int) $validated['product_id'],
            branchId: (int) $validated['branch_id'],
            signedQuantity: (int) $validated['signed_quantity'],
            type: (string) $validated['type'],
            reason: (string) $validated['reason'],
            batchId: isset($validated['batch_id']) ? (int) $validated['batch_id'] : null,
            referenceType: 'api_adjustment',
            referenceId: null
        );

        return response()->json([
            'message' => 'Inventory adjustment recorded in ledger.',
            'data' => [
                'transaction_id' => $txId,
                'product_id' => (int) $validated['product_id'],
                'branch_id' => (int) $validated['branch_id'],
                'signed_quantity' => (int) $validated['signed_quantity'],
                'type' => (string) $validated['type'],
            ],
        ], Response::HTTP_CREATED);
    }
}
