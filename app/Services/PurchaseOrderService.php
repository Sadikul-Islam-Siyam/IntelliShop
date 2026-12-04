<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductSupplier;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PurchaseOrderService
{
    /**
     * Create a new Purchase Order with optional initial metadata.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, ?int $userId = null): PurchaseOrder
    {
        return DB::transaction(function () use ($data, $userId): PurchaseOrder {
            $orderDate = $data['order_date'] ?? now()->toDateString();
            $expectedDate = $data['expected_date'] ?? now()->addDays(7)->toDateString();

            $po = PurchaseOrder::create([
                'supplier_id' => (int) $data['supplier_id'],
                'branch_id' => (int) $data['branch_id'],
                'order_date' => $orderDate,
                'expected_date' => $expectedDate,
                'status' => $data['status'] ?? PurchaseOrder::STATUS_PENDING,
                'total_amount' => 0.00,
                'created_by' => $userId,
                'is_auto_generated' => (bool) ($data['is_auto_generated'] ?? false),
            ]);

            if ($userId) {
                AuditLogger::log(
                    $userId,
                    'purchase_orders.create',
                    'purchase_orders',
                    $po->id,
                    [
                        'supplier_id' => $po->supplier_id,
                        'branch_id' => $po->branch_id,
                        'status' => $po->status,
                        'expected_date' => $po->expected_date?->toDateString(),
                    ]
                );
            }

            return $po->fresh(['supplier', 'branch', 'creator', 'items.product']);
        });
    }

    /**
     * Transition a Purchase Order through its lifecycle status flow.
     */
    public function updateStatus(PurchaseOrder $po, string $targetStatus, ?int $userId = null): PurchaseOrder
    {
        $targetStatus = strtolower(trim($targetStatus));
        $previousStatus = (string) $po->status;

        if ($targetStatus === $previousStatus) {
            return $po;
        }

        if (!$po->canTransitionTo($targetStatus)) {
            throw ValidationException::withMessages([
                'status' => ["Cannot transition Purchase Order #{$po->id} from '{$previousStatus}' to '{$targetStatus}'."],
            ]);
        }

        if (in_array($targetStatus, [PurchaseOrder::STATUS_APPROVED, PurchaseOrder::STATUS_ORDERED], true)
            && $po->items()->count() === 0) {
            throw ValidationException::withMessages([
                'status' => ['Add at least one line item before approving or placing this purchase order.'],
            ]);
        }

        $po->update(['status' => $targetStatus]);

        if ($userId) {
            AuditLogger::log(
                $userId,
                'purchase_orders.status_updated',
                'purchase_orders',
                $po->id,
                [
                    'from' => $previousStatus,
                    'to' => $targetStatus,
                ]
            );
        }

        return $po->fresh(['supplier', 'branch', 'creator', 'items.product']);
    }

    /**
     * Evaluate non-blocking MOQ and order_multiple warnings against product_suppliers terms (#25).
     *
     * @return array{warnings: array<int, string>, terms: array<string, mixed>|null, suggested_quantity: int}
     */
    public function evaluateLineWarnings(?int $supplierId, int $productId, int $quantity): array
    {
        $terms = null;
        if ($supplierId) {
            $terms = ProductSupplier::query()
                ->where('supplier_id', $supplierId)
                ->where('product_id', $productId)
                ->first();
        }

        if (!$terms) {
            return [
                'warnings' => [],
                'terms' => null,
                'suggested_quantity' => $quantity,
            ];
        }

        $moq = max(1, (int) ($terms->min_order_qty ?? 1));
        $orderMultiple = max(1, (int) ($terms->order_multiple ?? 1));
        $warnings = [];

        $suggested = max($quantity, $moq);
        if ($orderMultiple > 1 && ($suggested % $orderMultiple) !== 0) {
            $suggested = (int) (ceil($suggested / $orderMultiple) * $orderMultiple);
        }

        if ($quantity < $moq) {
            $warnings[] = "Quantity ({$quantity}) is below supplier MOQ ({$moq}). Suggested minimum: {$suggested} units.";
        }

        if ($orderMultiple > 1 && ($quantity % $orderMultiple) !== 0) {
            $warnings[] = "Quantity ({$quantity}) is not a multiple of supplier pack size (×{$orderMultiple}). Suggested rounded quantity: {$suggested} units.";
        }

        return [
            'warnings' => $warnings,
            'terms' => [
                'supply_price' => (float) $terms->supply_price,
                'min_order_qty' => $moq,
                'order_multiple' => $orderMultiple,
                'lead_time_days' => (int) ($terms->lead_time_days ?? 0),
                'is_preferred' => (bool) $terms->is_preferred,
            ],
            'suggested_quantity' => $suggested,
        ];
    }

    /**
     * Add or merge a line item on an editable Purchase Order (#25).
     *
     * @param  array<string, mixed>  $data
     * @return array{item: PurchaseOrderItem, purchase_order: PurchaseOrder, warnings: array<int, string>, terms: array<string, mixed>|null, suggested_quantity: int}
     */
    public function addItem(PurchaseOrder $po, array $data, ?int $userId = null): array
    {
        if (!$po->canEditItems()) {
            throw ValidationException::withMessages([
                'purchase_order' => ["Cannot modify line items while Purchase Order #{$po->id} is '{$po->status}'."],
            ]);
        }

        return DB::transaction(function () use ($po, $data, $userId): array {
            $productId = (int) $data['product_id'];
            $quantity = (int) $data['quantity'];
            $product = Product::findOrFail($productId);

            $supplierTerm = $po->supplier_id
                ? ProductSupplier::query()
                    ->where('supplier_id', $po->supplier_id)
                    ->where('product_id', $productId)
                    ->first()
                : null;

            $unitPrice = isset($data['unit_price']) && $data['unit_price'] !== '' && $data['unit_price'] !== null
                ? round((float) $data['unit_price'], 2)
                : round((float) ($supplierTerm?->supply_price ?? $product->cost_price ?? 0), 2);

            $existing = PurchaseOrderItem::query()
                ->where('purchase_order_id', $po->id)
                ->where('product_id', $productId)
                ->first();

            if ($existing) {
                $newQty = (int) $existing->quantity + $quantity;
                $existing->update([
                    'quantity' => $newQty,
                    'unit_price' => $unitPrice,
                    'subtotal' => round($newQty * $unitPrice, 2),
                ]);
                $item = $existing->fresh('product');
            } else {
                $item = PurchaseOrderItem::create([
                    'purchase_order_id' => $po->id,
                    'product_id' => $productId,
                    'quantity' => $quantity,
                    'unit_price' => $unitPrice,
                    'subtotal' => round($quantity * $unitPrice, 2),
                ])->load('product');
            }

            $po = $this->recalculateTotal($po);
            $evaluation = $this->evaluateLineWarnings(
                $po->supplier_id ? (int) $po->supplier_id : null,
                $productId,
                (int) $item->quantity
            );

            if ($userId) {
                AuditLogger::log(
                    $userId,
                    'purchase_orders.item_added',
                    'purchase_order_items',
                    $item->id,
                    [
                        'purchase_order_id' => $po->id,
                        'product_id' => $productId,
                        'quantity' => (int) $item->quantity,
                        'unit_price' => (float) $item->unit_price,
                        'subtotal' => (float) $item->subtotal,
                        'warnings' => $evaluation['warnings'],
                    ]
                );
            }

            return [
                'item' => $item,
                'purchase_order' => $po,
                'warnings' => $evaluation['warnings'],
                'terms' => $evaluation['terms'],
                'suggested_quantity' => $evaluation['suggested_quantity'],
            ];
        });
    }

    /**
     * Update quantity or unit price of an existing PO line item (#25).
     *
     * @param  array<string, mixed>  $data
     * @return array{item: PurchaseOrderItem, purchase_order: PurchaseOrder, warnings: array<int, string>, terms: array<string, mixed>|null, suggested_quantity: int}
     */
    public function updateItem(PurchaseOrder $po, PurchaseOrderItem $item, array $data, ?int $userId = null): array
    {
        if (!$po->canEditItems()) {
            throw ValidationException::withMessages([
                'purchase_order' => ["Cannot edit line items while Purchase Order #{$po->id} is '{$po->status}'."],
            ]);
        }

        if ((int) $item->purchase_order_id !== (int) $po->id) {
            throw ValidationException::withMessages([
                'item' => ['Line item does not belong to this purchase order.'],
            ]);
        }

        return DB::transaction(function () use ($po, $item, $data, $userId): array {
            $quantity = isset($data['quantity']) ? (int) $data['quantity'] : (int) $item->quantity;
            $unitPrice = isset($data['unit_price']) && $data['unit_price'] !== ''
                ? round((float) $data['unit_price'], 2)
                : round((float) $item->unit_price, 2);

            $item->update([
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'subtotal' => round($quantity * $unitPrice, 2),
            ]);

            $po = $this->recalculateTotal($po);
            $evaluation = $this->evaluateLineWarnings(
                $po->supplier_id ? (int) $po->supplier_id : null,
                (int) $item->product_id,
                $quantity
            );

            if ($userId) {
                AuditLogger::log(
                    $userId,
                    'purchase_orders.item_updated',
                    'purchase_order_items',
                    $item->id,
                    [
                        'purchase_order_id' => $po->id,
                        'quantity' => $quantity,
                        'unit_price' => $unitPrice,
                        'subtotal' => (float) $item->subtotal,
                    ]
                );
            }

            return [
                'item' => $item->fresh('product'),
                'purchase_order' => $po,
                'warnings' => $evaluation['warnings'],
                'terms' => $evaluation['terms'],
                'suggested_quantity' => $evaluation['suggested_quantity'],
            ];
        });
    }

    /**
     * Remove a line item from an editable Purchase Order (#25).
     */
    public function removeItem(PurchaseOrder $po, PurchaseOrderItem $item, ?int $userId = null): PurchaseOrder
    {
        if (!$po->canEditItems()) {
            throw ValidationException::withMessages([
                'purchase_order' => ["Cannot remove line items while Purchase Order #{$po->id} is '{$po->status}'."],
            ]);
        }

        if ((int) $item->purchase_order_id !== (int) $po->id) {
            throw ValidationException::withMessages([
                'item' => ['Line item does not belong to this purchase order.'],
            ]);
        }

        return DB::transaction(function () use ($po, $item, $userId): PurchaseOrder {
            $itemId = $item->id;
            $productId = $item->product_id;
            $item->delete();

            $po = $this->recalculateTotal($po);

            if ($userId) {
                AuditLogger::log(
                    $userId,
                    'purchase_orders.item_removed',
                    'purchase_order_items',
                    $itemId,
                    [
                        'purchase_order_id' => $po->id,
                        'product_id' => $productId,
                        'new_total' => (float) $po->total_amount,
                    ]
                );
            }

            return $po;
        });
    }

    /**
     * Paginate Purchase Orders with branch, supplier, status, auto-generated, and search filters.
     *
     * @param  array<string, mixed>  $filters
     */
    public function paginate(array $filters = [], int $perPage = 20): LengthAwarePaginator
    {
        $query = PurchaseOrder::query()
            ->with(['supplier:id,name', 'branch:id,name', 'creator:id,name'])
            ->withCount('items')
            ->orderByDesc('id');

        if (!empty($filters['branch_id'])) {
            $query->where('branch_id', (int) $filters['branch_id']);
        }
        if (!empty($filters['supplier_id'])) {
            $query->where('supplier_id', (int) $filters['supplier_id']);
        }

        $status = trim((string) ($filters['status'] ?? ''));
        if ($status === 'receivable') {
            $query->whereIn('status', [
                PurchaseOrder::STATUS_APPROVED,
                PurchaseOrder::STATUS_ORDERED,
                PurchaseOrder::STATUS_PARTIALLY_RECEIVED,
            ]);
        } elseif ($status !== '') {
            $query->where('status', $status);
        }

        if (isset($filters['is_auto_generated']) && $filters['is_auto_generated'] !== '' && $filters['is_auto_generated'] !== null) {
            $query->where('is_auto_generated', filter_var($filters['is_auto_generated'], FILTER_VALIDATE_BOOLEAN));
        }

        if ($search = trim((string) ($filters['search'] ?? ''))) {
            $cleanId = ltrim($search, '#POpo-');
            $query->where(function ($q) use ($search, $cleanId): void {
                if (ctype_digit($cleanId)) {
                    $q->orWhere('id', (int) $cleanId);
                }
                $q->orWhereHas('supplier', fn ($sq) => $sq->where('name', 'like', "%{$search}%"));
            });
        }

        return $query->paginate(min(max($perPage, 1), 100));
    }

    /**
     * Aggregate PO counts grouped by status.
     *
     * @return array<string, int>
     */
    public function statusCounts(?int $branchId = null): array
    {
        $kpiQuery = DB::table('purchase_orders')
            ->select('status', DB::raw('COUNT(*) as total'));

        if ($branchId) {
            $kpiQuery->where('branch_id', $branchId);
        }

        return $kpiQuery->groupBy('status')->pluck('total', 'status')->all();
    }

    /**
     * Load full PO details including items, supplier, branch, and receipts.
     */
    public function loadDetails(PurchaseOrder $po): PurchaseOrder
    {
        return $po->load([
            'supplier:id,name,contact_person,phone,email',
            'branch:id,name,address',
            'creator:id,name',
            'items.product:id,name,sku,barcode,is_expiry_tracked,shelf_life_days',
            'purchases.product:id,name,sku',
            'purchases.receiver:id,name',
        ]);
    }

    /**
     * Recalculate and persist total_amount from all line items.
     */
    public function recalculateTotal(PurchaseOrder $po): PurchaseOrder
    {
        $total = (float) $po->items()->sum('subtotal');
        $po->update(['total_amount' => round($total, 2)]);

        return $po->refresh();
    }
}
