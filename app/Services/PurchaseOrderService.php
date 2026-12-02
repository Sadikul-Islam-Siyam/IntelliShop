<?php

namespace App\Services;

use App\Models\PurchaseOrder;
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
     * Recalculate and persist total_amount from all line items.
     */
    public function recalculateTotal(PurchaseOrder $po): PurchaseOrder
    {
        $total = (float) $po->items()->sum('subtotal');
        $po->update(['total_amount' => round($total, 2)]);

        return $po->refresh();
    }
}
