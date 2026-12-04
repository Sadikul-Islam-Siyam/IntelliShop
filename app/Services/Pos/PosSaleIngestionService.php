<?php

namespace App\Services\Pos;

use App\Contracts\InventoryService;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Inventory;
use App\Models\InventoryBatch;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use App\Services\CustomerMembershipService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * PosSaleIngestionService
 *
 * Canonical atomic checkout & data-in pipeline for physical POS machines
 * and the Virtual POS Simulator. Calculates totals, enforces automatic 10%
 * Premium Member special discount, inserts sales, and deducts branch inventory + FEFO batches.
 */
class PosSaleIngestionService
{
    public function __construct(
        protected InventoryService $inventoryService,
        protected ?CustomerMembershipService $membershipService = null
    ) {
        $this->membershipService = $membershipService ?? app(CustomerMembershipService::class);
    }

    /**
     * Ingest a completed POS sale, calculate totals, and deduct branch stock atomically.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function ingest(array $payload, ?int $cashierId = null): array
    {
        $branchId = (int) ($payload['branch_id'] ?? 0);
        $branch = Branch::query()->where('status', 'active')->find($branchId);
        if (!$branch) {
            throw ValidationException::withMessages([
                'branch_id' => ['Selected branch does not exist or is inactive.'],
            ]);
        }

        $rawItems = $payload['items'] ?? [];
        if (!is_array($rawItems) || empty($rawItems)) {
            throw ValidationException::withMessages([
                'items' => ['At least one scanned item is required.'],
            ]);
        }

        $paymentMethod = strtolower((string) ($payload['payment_method'] ?? 'cash'));
        if (!in_array($paymentMethod, ['cash', 'card', 'mobile_banking', 'other'], true)) {
            $paymentMethod = 'cash';
        }

        $orderDiscount = max(0.0, (float) ($payload['discount_amount'] ?? 0));
        $taxRate = max(0.0, min(50.0, (float) ($payload['tax_rate'] ?? 0)));

        $result = DB::transaction(function () use (
            $branch,
            $payload,
            $rawItems,
            $paymentMethod,
            $orderDiscount,
            $taxRate,
            $cashierId
        ): array {
            // Merge duplicate product lines so stock validation is accurate
            $resolvedLines = [];

            foreach ($rawItems as $idx => $line) {
                $qty = (int) ($line['quantity'] ?? 0);
                if ($qty <= 0) {
                    throw ValidationException::withMessages([
                        "items.{$idx}.quantity" => ['Quantity must be at least 1.'],
                    ]);
                }

                $product = $this->resolveProduct($line);
                if (!$product) {
                    $code = $line['barcode'] ?? $line['sku'] ?? $line['product_id'] ?? 'unknown';
                    throw ValidationException::withMessages([
                        "items.{$idx}" => ["Product not found for identifier '{$code}'."],
                    ]);
                }

                $unitPrice = isset($line['unit_price']) && is_numeric($line['unit_price'])
                    ? max(0.0, (float) $line['unit_price'])
                    : (float) $product->selling_price;
                $lineDiscount = max(0.0, (float) ($line['discount'] ?? 0));

                if (isset($resolvedLines[$product->id])) {
                    $resolvedLines[$product->id]['quantity'] += $qty;
                    $resolvedLines[$product->id]['discount'] += $lineDiscount;
                } else {
                    $resolvedLines[$product->id] = [
                        'product' => $product,
                        'quantity' => $qty,
                        'unit_price' => $unitPrice,
                        'discount' => $lineDiscount,
                    ];
                }
            }

            // Lock inventory rows and verify stock availability
            $subtotal = 0.0;
            $itemDiscountTotal = 0.0;
            $stockSnapshots = [];

            foreach ($resolvedLines as $productId => &$line) {
                $inventory = Inventory::query()
                    ->where('product_id', $productId)
                    ->where('branch_id', $branch->id)
                    ->lockForUpdate()
                    ->first();

                $available = $inventory ? (int) $inventory->quantity_available : 0;
                if ($available < $line['quantity']) {
                    throw ValidationException::withMessages([
                        'items' => [
                            "Insufficient stock for {$line['product']->name} (requested {$line['quantity']}, available {$available}).",
                        ],
                    ]);
                }

                $lineGross = round($line['quantity'] * $line['unit_price'], 2);
                $lineDiscount = min($lineGross, round($line['discount'], 2));
                $lineSubtotal = round($lineGross - $lineDiscount, 2);

                $line['subtotal'] = $lineSubtotal;
                $line['discount'] = $lineDiscount;
                $subtotal += $lineGross;
                $itemDiscountTotal += $lineDiscount;
                $stockSnapshots[$productId] = $available;
            }
            unset($line);

            $customerId = !empty($payload['customer_id']) ? (int) $payload['customer_id'] : null;
            $customerBeforePoints = null;
            $customerModel = null;
            if ($customerId) {
                $customerModel = Customer::find($customerId);
                if ($customerModel) {
                    $customerBeforePoints = (int) ($customerModel->loyalty_points ?? 0);
                } else {
                    $customerId = null;
                }
            }

            // Automatically grant the Premium Member special discount (default 10%) for active Premium customers
            $isActivePremium = $customerModel ? $customerModel->isActivePremium() : false;
            $premiumDiscountPct = $isActivePremium ? $this->membershipService->discountPercent() : 0.0;
            $premiumDiscountAmount = $isActivePremium
                ? round(max(0.0, $subtotal - $itemDiscountTotal) * ($premiumDiscountPct / 100), 2)
                : 0.0;

            $totalDiscount = min($subtotal, round($itemDiscountTotal + $premiumDiscountAmount + $orderDiscount, 2));
            $taxableAmount = max(0.0, round($subtotal - $totalDiscount, 2));
            $taxAmount = round($taxableAmount * ($taxRate / 100), 2);
            $totalAmount = round($taxableAmount + $taxAmount, 2);

            $invoiceNo = 'POS-' . now()->format('Ymd') . '-' . strtoupper(Str::random(6));

            $resolvedCashierId = $cashierId
                ?: (isset($payload['cashier_id']) ? (int) $payload['cashier_id'] : null)
                ?: User::query()->where('branch_id', $branch->id)->value('id')
                ?: User::query()->value('id');

            if (!$resolvedCashierId) {
                $posUser = User::factory()->create([
                    'name' => 'POS Terminal',
                    'branch_id' => $branch->id,
                    'status' => 'active',
                ]);
                $resolvedCashierId = $posUser->id;
            }

            $sale = Sale::create([
                'invoice_no' => $invoiceNo,
                'branch_id' => $branch->id,
                'customer_id' => $customerId,
                'cashier_id' => $resolvedCashierId,
                'sale_date' => now(),
                'subtotal' => round($subtotal, 2),
                'discount_amount' => $totalDiscount,
                'tax_amount' => $taxAmount,
                'total_amount' => $totalAmount,
                'payment_method' => $paymentMethod,
                'status' => 'completed',
            ]);

            $customerAfterPoints = $customerModel ? (int) ($customerModel->fresh()->loyalty_points ?? 0) : null;
            $pointsEarned = ($customerAfterPoints !== null && $customerBeforePoints !== null)
                ? max(0, $customerAfterPoints - $customerBeforePoints)
                : 0;

            $receiptItems = [];

            foreach ($resolvedLines as $productId => $line) {
                SaleItem::create([
                    'sale_id' => $sale->id,
                    'product_id' => $productId,
                    'quantity' => $line['quantity'],
                    'unit_price' => $line['unit_price'],
                    'discount' => $line['discount'],
                    'subtotal' => $line['subtotal'],
                ]);

                // Pick earliest-expiring active batch (FEFO) if tracked
                $fefoBatchId = InventoryBatch::query()
                    ->where('product_id', $productId)
                    ->where('branch_id', $branch->id)
                    ->where('quantity_remaining', '>', 0)
                    ->orderByRaw('CASE WHEN expiry_date IS NULL THEN 1 ELSE 0 END ASC')
                    ->orderBy('expiry_date', 'asc')
                    ->value('id');

                $this->inventoryService->adjust(
                    $productId,
                    $branch->id,
                    -$line['quantity'],
                    'sale',
                    "POS Sale {$invoiceNo}",
                    $fefoBatchId ? (int) $fefoBatchId : null,
                    'sale',
                    $sale->id
                );

                $stockBefore = $stockSnapshots[$productId];
                $stockAfter = max(0, $stockBefore - $line['quantity']);

                $receiptItems[] = [
                    'product_id' => $productId,
                    'name' => $line['product']->name,
                    'sku' => $line['product']->sku,
                    'barcode' => $line['product']->barcode,
                    'quantity' => $line['quantity'],
                    'unit_price' => $line['unit_price'],
                    'discount' => $line['discount'],
                    'subtotal' => $line['subtotal'],
                    'stock_before' => $stockBefore,
                    'stock_after' => $stockAfter,
                ];
            }

            return [
                'sale' => [
                    'id' => $sale->id,
                    'invoice_no' => $sale->invoice_no,
                    'branch_id' => $branch->id,
                    'branch_name' => $branch->name,
                    'customer_id' => $customerId,
                    'customer_name' => $customerModel?->name,
                    'customer_is_premium' => $isActivePremium,
                    'premium_discount_pct' => $premiumDiscountPct,
                    'premium_discount_amount' => $premiumDiscountAmount,
                    'loyalty_points_earned' => $pointsEarned,
                    'customer_loyalty_points' => $customerAfterPoints,
                    'sale_date' => $sale->sale_date?->toDateTimeString(),
                    'subtotal' => (float) $sale->subtotal,
                    'discount_amount' => (float) $sale->discount_amount,
                    'tax_amount' => (float) $sale->tax_amount,
                    'total_amount' => (float) $sale->total_amount,
                    'payment_method' => $sale->payment_method,
                    'status' => $sale->status,
                ],
                'items' => $receiptItems,
            ];
        });

        Cache::forget('reports_latest_sale_date');

        return $result;
    }

    /**
     * Resolve an active product by product_id, barcode, or SKU.
     *
     * @param  array<string, mixed>  $line
     */
    protected function resolveProduct(array $line): ?Product
    {
        if (!empty($line['product_id'])) {
            return Product::query()->where('status', 'active')->find((int) $line['product_id']);
        }

        if (!empty($line['barcode'])) {
            $barcode = trim((string) $line['barcode']);
            $byBarcode = Product::query()
                ->where('status', 'active')
                ->where(fn ($q) => $q->where('barcode', $barcode)->orWhere('sku', $barcode))
                ->first();
            if ($byBarcode) {
                return $byBarcode;
            }
        }

        if (!empty($line['sku'])) {
            return Product::query()
                ->where('status', 'active')
                ->where('sku', trim((string) $line['sku']))
                ->first();
        }

        return null;
    }
}
