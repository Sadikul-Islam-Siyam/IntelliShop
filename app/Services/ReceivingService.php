<?php

namespace App\Services;

use App\Contracts\InventoryService;
use App\Models\InventoryBatch;
use App\Models\Purchase;
use App\Models\PurchaseOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReceivingService
{
    public function __construct(
        protected InventoryService $inventoryService
    ) {}

    /**
     * Build per-line receiving summary (ordered, previously received, remaining, suggested batch & expiry).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getReceivingSummary(PurchaseOrder $po): array
    {
        $po->loadMissing(['items.product', 'purchases']);

        $receivedByProduct = $po->purchases
            ->groupBy('product_id')
            ->map(fn ($rows) => (int) $rows->sum('quantity_received'))
            ->all();

        $receiptCountByProduct = $po->purchases
            ->groupBy('product_id')
            ->map(fn ($rows) => $rows->count())
            ->all();

        $summary = [];
        foreach ($po->items as $item) {
            $product = $item->product;
            $ordered = (int) $item->quantity;
            $received = (int) ($receivedByProduct[$item->product_id] ?? 0);
            $remaining = max(0, $ordered - $received);
            $seq = ((int) ($receiptCountByProduct[$item->product_id] ?? 0)) + 1;

            $shelfLife = $product?->shelf_life_days ? (int) $product->shelf_life_days : null;
            $suggestedExpiry = $shelfLife && $shelfLife > 0
                ? now()->addDays($shelfLife)->toDateString()
                : ($product?->is_expiry_tracked ? now()->addDays(90)->toDateString() : null);

            $summary[] = [
                'item_id' => (int) $item->id,
                'product_id' => (int) $item->product_id,
                'product_name' => $product?->name ?? "Product #{$item->product_id}",
                'sku' => $product?->sku ?? '',
                'is_expiry_tracked' => (bool) ($product?->is_expiry_tracked ?? false),
                'shelf_life_days' => $shelfLife,
                'ordered_quantity' => $ordered,
                'received_quantity' => $received,
                'remaining_quantity' => $remaining,
                'unit_price' => round((float) $item->unit_price, 2),
                'suggested_batch_no' => sprintf('PO-%d-P%d-%02d', $po->id, $item->product_id, $seq),
                'suggested_expiry_date' => $suggestedExpiry,
            ];
        }

        return $summary;
    }

    /**
     * Receive goods against a Purchase Order atomically (#26).
     * For each received line:
     *   1. Inserts a `purchases` row
     *   2. Creates (or updates) an `inventory_batches` row (batch_no, expiry_date, quantity_received, quantity_remaining)
     *   3. Writes a `stock_in` ledger row & increments `inventory.quantity_available` via InventoryService::adjust()
     * Supports partial receipts and transitions PO status to `partially_received` or `received`.
     *
     * @param  array<int, array<string, mixed>>  $lines
     * @return array<string, mixed>
     */
    public function receive(PurchaseOrder $po, array $lines, int $userId, ?string $notes = null): array
    {
        return DB::transaction(function () use ($po, $lines, $userId, $notes): array {
            $lockedPo = PurchaseOrder::query()
                ->where('id', $po->id)
                ->lockForUpdate()
                ->with(['items.product', 'purchases'])
                ->firstOrFail();

            if (!$lockedPo->canReceive()) {
                throw ValidationException::withMessages([
                    'purchase_order' => [
                        "Purchase Order #PO-{$lockedPo->id} cannot be received while status is '{$lockedPo->status}'. Approve or mark it ordered first.",
                    ],
                ]);
            }

            // Filter to lines with positive received qty
            $activeLines = array_values(array_filter(
                $lines,
                fn (array $line) => (int) ($line['quantity_received'] ?? 0) > 0
            ));

            if (empty($activeLines)) {
                throw ValidationException::withMessages([
                    'items' => ['Enter a received quantity of at least 1 for at least one line item.'],
                ]);
            }

            $itemsByProduct = $lockedPo->items->keyBy('product_id');
            $alreadyReceived = $lockedPo->purchases
                ->groupBy('product_id')
                ->map(fn ($rows) => (int) $rows->sum('quantity_received'))
                ->all();

            $createdPurchases = [];
            $touchedBatches = [];
            $ledgerTransactionIds = [];
            $now = now();

            foreach ($activeLines as $idx => $line) {
                $productId = (int) ($line['product_id'] ?? 0);
                $qtyReceived = (int) ($line['quantity_received'] ?? 0);

                $poItem = $itemsByProduct->get($productId);
                if (!$poItem) {
                    throw ValidationException::withMessages([
                        "items.{$idx}.product_id" => ["Product #{$productId} is not a line item on Purchase Order #PO-{$lockedPo->id}."],
                    ]);
                }

                $orderedQty = (int) $poItem->quantity;
                $prevRec = (int) ($alreadyReceived[$productId] ?? 0);
                $remainingQty = max(0, $orderedQty - $prevRec);

                if ($qtyReceived > $remainingQty) {
                    $pName = $poItem->product?->name ?? "Product #{$productId}";
                    throw ValidationException::withMessages([
                        "items.{$idx}.quantity_received" => [
                            "Cannot receive {$qtyReceived} units of {$pName}; only {$remainingQty} units remain open on this PO.",
                        ],
                    ]);
                }

                $product = $poItem->product;
                $expiryDate = !empty($line['expiry_date']) ? (string) $line['expiry_date'] : null;
                if ($product && $product->is_expiry_tracked && empty($expiryDate)) {
                    throw ValidationException::withMessages([
                        "items.{$idx}.expiry_date" => [
                            "Expiry date is required for expiry-tracked product {$product->name}.",
                        ],
                    ]);
                }

                $unitCost = isset($line['unit_cost']) && $line['unit_cost'] !== '' && $line['unit_cost'] !== null
                    ? round((float) $line['unit_cost'], 2)
                    : round((float) $poItem->unit_price, 2);

                $batchNo = trim((string) ($line['batch_no'] ?? ''));
                if ($batchNo === '') {
                    $existingCount = InventoryBatch::query()
                        ->where('product_id', $productId)
                        ->where('branch_id', $lockedPo->branch_id)
                        ->where('batch_no', 'like', "PO-{$lockedPo->id}-P{$productId}-%")
                        ->count();
                    $batchNo = sprintf('PO-%d-P%d-%02d', $lockedPo->id, $productId, $existingCount + 1);
                }

                // 1. Insert purchases receipt record
                $purchase = Purchase::create([
                    'purchase_order_id' => $lockedPo->id,
                    'product_id' => $productId,
                    'batch_no' => $batchNo,
                    'expiry_date' => $expiryDate,
                    'quantity_received' => $qtyReceived,
                    'unit_cost' => $unitCost,
                    'received_by' => $userId,
                    'received_at' => $now,
                ]);
                $createdPurchases[] = $purchase;

                // 2. Create or update inventory_batches row.
                // Note: InventoryService::adjust() increments batch.quantity_remaining by +$qtyReceived,
                // so a brand-new batch starts with quantity_remaining = 0 before adjust() adds +$qtyReceived.
                $batch = InventoryBatch::query()
                    ->where('product_id', $productId)
                    ->where('branch_id', $lockedPo->branch_id)
                    ->where('batch_no', $batchNo)
                    ->lockForUpdate()
                    ->first();

                if ($batch) {
                    $batch->update([
                        'purchase_id' => $purchase->id,
                        'quantity_received' => (int) $batch->quantity_received + $qtyReceived,
                        'unit_cost' => $unitCost,
                        'expiry_date' => $expiryDate ?? $batch->expiry_date,
                        'status' => 'active',
                    ]);
                } else {
                    $batch = InventoryBatch::create([
                        'product_id' => $productId,
                        'branch_id' => $lockedPo->branch_id,
                        'purchase_id' => $purchase->id,
                        'batch_no' => $batchNo,
                        'expiry_date' => $expiryDate,
                        'quantity_received' => $qtyReceived,
                        'quantity_remaining' => 0,
                        'unit_cost' => $unitCost,
                        'received_at' => $now,
                        'status' => 'active',
                    ]);
                }

                // 3. Single canonical choke point: writes stock_in ledger row, increments inventory & batch.quantity_remaining
                $reason = trim("Goods receipt PO-#{$lockedPo->id} (Batch {$batchNo})" . ($notes ? " - {$notes}" : ''));
                $txId = $this->inventoryService->adjust(
                    $productId,
                    (int) $lockedPo->branch_id,
                    $qtyReceived,
                    'stock_in',
                    substr($reason, 0, 100),
                    (int) $batch->id,
                    'purchase_orders',
                    (int) $lockedPo->id
                );

                $touchedBatches[] = $batch->fresh();
                $ledgerTransactionIds[] = $txId;
                $alreadyReceived[$productId] = $prevRec + $qtyReceived;
            }

            // 4. Transition PO status based on remaining quantities across all lines
            $allFulfilled = true;
            foreach ($lockedPo->items as $item) {
                $totalRec = (int) ($alreadyReceived[$item->product_id] ?? 0);
                if ($totalRec < (int) $item->quantity) {
                    $allFulfilled = false;
                    break;
                }
            }

            $newStatus = $allFulfilled
                ? PurchaseOrder::STATUS_RECEIVED
                : PurchaseOrder::STATUS_PARTIALLY_RECEIVED;

            $lockedPo->update(['status' => $newStatus]);

            AuditLogger::log(
                $userId,
                'purchase_orders.received',
                'purchase_orders',
                $lockedPo->id,
                [
                    'new_status' => $newStatus,
                    'lines_received' => count($createdPurchases),
                    'total_units_received' => array_sum(array_map(fn (Purchase $p) => (int) $p->quantity_received, $createdPurchases)),
                    'ledger_transaction_ids' => $ledgerTransactionIds,
                ]
            );

            return [
                'purchase_order' => $lockedPo->fresh(['supplier', 'branch', 'items.product', 'purchases.product']),
                'purchases' => $createdPurchases,
                'batches' => $touchedBatches,
                'ledger_transaction_ids' => $ledgerTransactionIds,
            ];
        });
    }
}
