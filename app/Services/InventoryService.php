<?php

namespace App\Services;

use App\Contracts\InventoryService as InventoryServiceContract;
use App\Models\Inventory;
use App\Models\InventoryBatch;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class InventoryService implements InventoryServiceContract
{
    /**
     * Paginate inventory stock records with optional branch, product, search, and low-stock filters.
     *
     * @param  array<string, mixed>  $filters
     */
    public function paginateStock(User $actor, array $filters = [], int $perPage = 25): LengthAwarePaginator
    {
        $query = Inventory::query()
            ->with(['product:id,name,sku,barcode,selling_price,cost_price,min_stock_level,reorder_point,status', 'branch:id,name'])
            ->orderBy('branch_id')
            ->orderBy('product_id');

        if (!empty($filters['branch_id'])) {
            $query->where('branch_id', (int) $filters['branch_id']);
        } elseif (!$actor->isAdmin() && !$actor->isSuperAdmin() && $actor->branch_id) {
            $query->where('branch_id', (int) $actor->branch_id);
        }

        if (!empty($filters['product_id'])) {
            $query->where('product_id', (int) $filters['product_id']);
        }

        if ($search = trim((string) ($filters['search'] ?? ''))) {
            $query->whereHas('product', fn ($q) => $q->where('name', 'like', "%{$search}%")
                ->orWhere('sku', 'like', "%{$search}%")
                ->orWhere('barcode', 'like', "%{$search}%"));
        }

        if (!empty($filters['low_stock_only'])) {
            $query->whereHas('product', function ($q) {
                $q->whereColumn('inventory.quantity_available', '<=', 'products.reorder_point');
            });
        }

        return $query->paginate(min(max($perPage, 1), 100));
    }

    /**
     * The single canonical application choke point for changing inventory balances.
     * Records signed inventory movements into the immutable inventory_transactions ledger.
     */
    public function adjust(
        int $productId,
        int $branchId,
        int $signedQuantity,
        string $type,
        string $reason,
        ?int $batchId = null,
        ?string $referenceType = null,
        ?int $referenceId = null
    ): int {
        return DB::transaction(function () use (
            $productId,
            $branchId,
            $signedQuantity,
            $type,
            $reason,
            $batchId,
            $referenceType,
            $referenceId
        ) {
            $inventory = Inventory::where('product_id', $productId)
                ->where('branch_id', $branchId)
                ->lockForUpdate()
                ->first();

            $quantityBefore = $inventory ? (int) $inventory->quantity_available : 0;
            $quantityAfter = max(0, $quantityBefore + $signedQuantity);

            if ($inventory) {
                $inventory->update([
                    'quantity_available' => $quantityAfter,
                    'last_updated' => now(),
                ]);
            } else {
                $inventory = Inventory::create([
                    'product_id' => $productId,
                    'branch_id' => $branchId,
                    'quantity_available' => $quantityAfter,
                    'quantity_reserved' => 0,
                    'last_updated' => now(),
                ]);
            }

            if ($batchId) {
                $batch = InventoryBatch::where('id', $batchId)->lockForUpdate()->first();
                if ($batch) {
                    $batchBefore = (int) $batch->quantity_remaining;
                    $batchAfter = max(0, $batchBefore + $signedQuantity);
                    $batch->update([
                        'quantity_remaining' => $batchAfter,
                        'status' => $batchAfter === 0 ? 'depleted' : $batch->status,
                    ]);
                }
            }

            $txId = DB::table('inventory_transactions')->insertGetId([
                'product_id' => $productId,
                'branch_id' => $branchId,
                'transaction_type' => $type,
                'quantity' => $signedQuantity,
                'batch_id' => $batchId,
                'quantity_before' => $quantityBefore,
                'quantity_after' => $quantityAfter,
                'reason' => $reason,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'performed_by' => auth()->id() ?? null,
                'notes' => $reason,
                'created_at' => now(),
            ]);

            return (int) $txId;
        });
    }
}
