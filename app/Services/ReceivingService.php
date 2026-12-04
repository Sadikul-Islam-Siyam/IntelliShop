<?php

namespace App\Services;

use App\Contracts\InventoryService;
use App\Models\Branch;
use App\Models\Inventory;
use App\Models\InventoryBatch;
use App\Models\Product;
use App\Models\ProductSupplier;
use App\Models\Purchase;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Supplier;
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

    /**
     * Quick-register a missing product & barcode from the Goods Receiving terminal.
     * Initializes zero-stock inventory rows across all active branches and optionally
     * links the selected supplier in product_suppliers.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function registerProduct(array $data, int $userId, int $branchId): array
    {
        return DB::transaction(function () use ($data, $userId, $branchId): array {
            $barcode = trim((string) $data['barcode']);
            $existing = Product::query()->where('barcode', $barcode)->first();
            if ($existing) {
                $onHand = (int) (Inventory::query()
                    ->where('product_id', $existing->id)
                    ->where('branch_id', $branchId)
                    ->value('quantity_available') ?? 0);

                return [
                    'product' => [
                        'id' => (int) $existing->id,
                        'name' => $existing->name,
                        'sku' => $existing->sku,
                        'barcode' => $existing->barcode,
                        'cost_price' => (float) $existing->cost_price,
                        'selling_price' => (float) $existing->selling_price,
                        'is_expiry_tracked' => (bool) $existing->is_expiry_tracked,
                        'shelf_life_days' => $existing->shelf_life_days ? (int) $existing->shelf_life_days : null,
                        'on_hand' => $onHand,
                    ],
                    'existing' => true,
                ];
            }

            $nextSeq = ((int) Product::max('id')) + 1;
            $sku = trim((string) ($data['sku'] ?? ''));
            if ($sku === '') {
                $sku = sprintf('BD-RCV-%04d', $nextSeq);
                while (Product::query()->where('sku', $sku)->exists()) {
                    $nextSeq++;
                    $sku = sprintf('BD-RCV-%04d', $nextSeq);
                }
            }

            $costPrice = round((float) ($data['cost_price'] ?? 0), 2);
            $sellingPrice = isset($data['selling_price']) && $data['selling_price'] !== '' && $data['selling_price'] !== null
                ? round((float) $data['selling_price'], 2)
                : round($costPrice * 1.20, 2);

            $isExpiryTracked = (bool) ($data['is_expiry_tracked'] ?? false);
            $shelfLifeDays = !empty($data['shelf_life_days']) ? (int) $data['shelf_life_days'] : ($isExpiryTracked ? 180 : null);

            $product = Product::create([
                'name' => trim((string) $data['name']),
                'sku' => $sku,
                'barcode' => $barcode,
                'category_id' => !empty($data['category_id']) ? (int) $data['category_id'] : null,
                'brand_id' => !empty($data['brand_id']) ? (int) $data['brand_id'] : null,
                'unit_id' => !empty($data['unit_id']) ? (int) $data['unit_id'] : null,
                'unit_size' => isset($data['unit_size']) && $data['unit_size'] !== '' ? (float) $data['unit_size'] : 1.0,
                'shelf_life_days' => $shelfLifeDays,
                'cost_price' => $costPrice,
                'selling_price' => $sellingPrice,
                'min_stock_level' => 10,
                'reorder_point' => 20,
                'reorder_quantity' => 50,
                'is_expiry_tracked' => $isExpiryTracked,
                'status' => 'active',
            ]);

            // Initialize qty=0 branch inventory rows for all active branches (#15 invariant)
            $activeBranchIds = Branch::query()->where('status', 'active')->pluck('id');
            foreach ($activeBranchIds as $bId) {
                Inventory::firstOrCreate(
                    ['product_id' => $product->id, 'branch_id' => (int) $bId],
                    ['quantity_available' => 0, 'quantity_reserved' => 0, 'max_capacity' => 500, 'last_updated' => now()]
                );
            }

            // Optionally link selected supplier in product_suppliers
            if (!empty($data['supplier_id'])) {
                $supplierId = (int) $data['supplier_id'];
                if (Supplier::query()->where('id', $supplierId)->exists()) {
                    ProductSupplier::firstOrCreate(
                        ['product_id' => $product->id, 'supplier_id' => $supplierId],
                        [
                            'supply_price' => $costPrice > 0 ? $costPrice : $sellingPrice,
                            'lead_time_days' => 2,
                            'min_order_qty' => 6,
                            'order_multiple' => 2,
                            'quality_score' => 4.60,
                            'is_preferred' => true,
                            'fulfillment_rate' => 0.9500,
                        ]
                    );
                }
            }

            AuditLogger::log(
                $userId,
                'products.receiving_register',
                'products',
                $product->id,
                ['name' => $product->name, 'sku' => $product->sku, 'barcode' => $product->barcode]
            );

            return [
                'product' => [
                    'id' => (int) $product->id,
                    'name' => $product->name,
                    'sku' => $product->sku,
                    'barcode' => $product->barcode,
                    'cost_price' => (float) $product->cost_price,
                    'selling_price' => (float) $product->selling_price,
                    'is_expiry_tracked' => (bool) $product->is_expiry_tracked,
                    'shelf_life_days' => $product->shelf_life_days ? (int) $product->shelf_life_days : null,
                    'on_hand' => 0,
                ],
                'existing' => false,
            ];
        });
    }

    /**
     * Direct barcode-driven goods receiving from the Goods Receiving Terminal.
     * Creates a received PO (when a supplier is selected), inserts `purchases` rows,
     * creates/updates `inventory_batches`, and posts `stock_in` ledger movements via InventoryService::adjust().
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function receiveDirect(array $payload, int $userId): array
    {
        $branchId = (int) $payload['branch_id'];
        $branch = Branch::query()->where('status', 'active')->find($branchId);
        if (!$branch) {
            throw ValidationException::withMessages([
                'branch_id' => ['Selected branch does not exist or is inactive.'],
            ]);
        }

        $supplierId = !empty($payload['supplier_id']) ? (int) $payload['supplier_id'] : null;
        $supplier = $supplierId ? Supplier::query()->find($supplierId) : null;
        if ($supplierId && !$supplier) {
            throw ValidationException::withMessages([
                'supplier_id' => ['Selected supplier does not exist.'],
            ]);
        }

        $lines = $payload['items'] ?? [];
        if (!is_array($lines) || empty($lines)) {
            throw ValidationException::withMessages([
                'items' => ['Scan at least one product before receiving into inventory.'],
            ]);
        }

        $notes = isset($payload['notes']) ? trim((string) $payload['notes']) : null;

        return DB::transaction(function () use ($branch, $supplier, $lines, $userId, $notes): array {
            $now = now();
            $po = null;
            $totalAmount = 0.0;

            // Validate and resolve all lines first
            $resolved = [];
            foreach ($lines as $idx => $line) {
                $product = Product::query()->find((int) ($line['product_id'] ?? 0));
                if (!$product) {
                    throw ValidationException::withMessages([
                        "items.{$idx}.product_id" => ['Selected product no longer exists.'],
                    ]);
                }

                $qty = (int) ($line['quantity_received'] ?? 0);
                if ($qty <= 0) {
                    throw ValidationException::withMessages([
                        "items.{$idx}.quantity_received" => ["Quantity for {$product->name} must be at least 1."],
                    ]);
                }

                $expiryDate = !empty($line['expiry_date']) ? (string) $line['expiry_date'] : null;
                if ($product->is_expiry_tracked && empty($expiryDate)) {
                    throw ValidationException::withMessages([
                        "items.{$idx}.expiry_date" => ["Expiry date is required for expiry-tracked product {$product->name}."],
                    ]);
                }

                $unitCost = isset($line['unit_cost']) && $line['unit_cost'] !== '' && $line['unit_cost'] !== null
                    ? round((float) $line['unit_cost'], 2)
                    : round((float) ($product->cost_price ?? 0), 2);

                $lineSubtotal = round($qty * $unitCost, 2);
                $totalAmount += $lineSubtotal;

                $resolved[] = [
                    'product' => $product,
                    'quantity' => $qty,
                    'unit_cost' => $unitCost,
                    'subtotal' => $lineSubtotal,
                    'batch_no' => trim((string) ($line['batch_no'] ?? '')),
                    'expiry_date' => $expiryDate,
                ];
            }

            // If a supplier is selected, create a completed Purchase Order so procurement history & fulfillment rate stay in sync
            if ($supplier) {
                $po = PurchaseOrder::create([
                    'supplier_id' => $supplier->id,
                    'branch_id' => $branch->id,
                    'order_date' => $now->toDateString(),
                    'expected_date' => $now->toDateString(),
                    'status' => PurchaseOrder::STATUS_RECEIVED,
                    'total_amount' => round($totalAmount, 2),
                    'created_by' => $userId,
                    'is_auto_generated' => false,
                ]);
            }

            $receiptItems = [];
            $ledgerTransactionIds = [];

            foreach ($resolved as $entry) {
                /** @var Product $product */
                $product = $entry['product'];
                $qty = $entry['quantity'];
                $unitCost = $entry['unit_cost'];
                $expiryDate = $entry['expiry_date'];

                if ($po) {
                    PurchaseOrderItem::create([
                        'purchase_order_id' => $po->id,
                        'product_id' => $product->id,
                        'quantity' => $qty,
                        'unit_price' => $unitCost,
                        'subtotal' => $entry['subtotal'],
                    ]);

                    // Ensure supplier link exists in product_suppliers
                    ProductSupplier::firstOrCreate(
                        ['product_id' => $product->id, 'supplier_id' => $supplier->id],
                        [
                            'supply_price' => $unitCost > 0 ? $unitCost : (float) ($product->cost_price ?: $product->selling_price),
                            'lead_time_days' => 2,
                            'min_order_qty' => 6,
                            'order_multiple' => 2,
                            'quality_score' => 4.60,
                            'is_preferred' => false,
                            'fulfillment_rate' => 0.9500,
                        ]
                    );
                }

                $batchNo = $entry['batch_no'];
                if ($batchNo === '') {
                    $prefix = $po ? "PO-{$po->id}-P{$product->id}" : ('RCV-' . $now->format('Ymd') . "-P{$product->id}");
                    $seq = InventoryBatch::query()
                        ->where('product_id', $product->id)
                        ->where('branch_id', $branch->id)
                        ->where('batch_no', 'like', "{$prefix}-%")
                        ->count() + 1;
                    $batchNo = sprintf('%s-%02d', $prefix, $seq);
                }

                $stockBefore = (int) (Inventory::query()
                    ->where('product_id', $product->id)
                    ->where('branch_id', $branch->id)
                    ->value('quantity_available') ?? 0);

                $purchase = Purchase::create([
                    'purchase_order_id' => $po?->id,
                    'product_id' => $product->id,
                    'batch_no' => $batchNo,
                    'expiry_date' => $expiryDate,
                    'quantity_received' => $qty,
                    'unit_cost' => $unitCost,
                    'received_by' => $userId,
                    'received_at' => $now,
                ]);

                $batch = InventoryBatch::query()
                    ->where('product_id', $product->id)
                    ->where('branch_id', $branch->id)
                    ->where('batch_no', $batchNo)
                    ->lockForUpdate()
                    ->first();

                if ($batch) {
                    $batch->update([
                        'purchase_id' => $purchase->id,
                        'quantity_received' => (int) $batch->quantity_received + $qty,
                        'unit_cost' => $unitCost,
                        'expiry_date' => $expiryDate ?? $batch->expiry_date,
                        'status' => 'active',
                    ]);
                } else {
                    $batch = InventoryBatch::create([
                        'product_id' => $product->id,
                        'branch_id' => $branch->id,
                        'purchase_id' => $purchase->id,
                        'batch_no' => $batchNo,
                        'expiry_date' => $expiryDate,
                        'quantity_received' => $qty,
                        'quantity_remaining' => 0,
                        'unit_cost' => $unitCost,
                        'received_at' => $now,
                        'status' => 'active',
                    ]);
                }

                $reason = trim(
                    ($po ? "Goods receiving PO-#{$po->id}" : 'Direct goods receiving')
                    . " (Batch {$batchNo})"
                    . ($notes ? " - {$notes}" : '')
                );

                $txId = $this->inventoryService->adjust(
                    $product->id,
                    $branch->id,
                    $qty,
                    'stock_in',
                    substr($reason, 0, 100),
                    (int) $batch->id,
                    $po ? 'purchase_orders' : 'purchases',
                    $po ? (int) $po->id : (int) $purchase->id
                );

                $ledgerTransactionIds[] = $txId;

                $receiptItems[] = [
                    'purchase_id' => (int) $purchase->id,
                    'product_id' => (int) $product->id,
                    'name' => $product->name,
                    'sku' => $product->sku,
                    'barcode' => $product->barcode,
                    'batch_no' => $batchNo,
                    'expiry_date' => $expiryDate,
                    'quantity_received' => $qty,
                    'unit_cost' => $unitCost,
                    'subtotal' => $entry['subtotal'],
                    'stock_before' => $stockBefore,
                    'stock_after' => $stockBefore + $qty,
                ];
            }

            AuditLogger::log(
                $userId,
                'goods_receiving.direct',
                $po ? 'purchase_orders' : 'purchases',
                $po ? $po->id : ($receiptItems[0]['purchase_id'] ?? null),
                [
                    'branch_id' => $branch->id,
                    'supplier_id' => $supplier?->id,
                    'purchase_order_id' => $po?->id,
                    'lines_received' => count($receiptItems),
                    'total_units' => array_sum(array_column($receiptItems, 'quantity_received')),
                    'total_cost' => round($totalAmount, 2),
                    'ledger_transaction_ids' => $ledgerTransactionIds,
                ]
            );

            return [
                'purchase_order_id' => $po?->id,
                'branch_id' => $branch->id,
                'branch_name' => $branch->name,
                'supplier_id' => $supplier?->id,
                'supplier_name' => $supplier?->name,
                'received_at' => $now->toDateTimeString(),
                'total_cost' => round($totalAmount, 2),
                'total_units' => array_sum(array_column($receiptItems, 'quantity_received')),
                'items' => $receiptItems,
                'ledger_transaction_ids' => $ledgerTransactionIds,
            ];
        });
    }
}
