<?php

namespace App\Services;

use App\Jobs\PromotionJob;
use App\Models\Customer;
use App\Models\Discount;
use App\Models\Product;
use App\Models\ProductPromotion;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PromotionEngineService
{
    /**
     * Run promotion matching and dispatch jobs for all eligible customers or a specific customer.
     * Uses a single aggregated SQL query instead of per-customer N+1 Eloquent loops.
     *
     * @param Customer|null $targetCustomer
     * @return array
     */
    public function run(?Customer $targetCustomer = null): array
    {
        $customers = $targetCustomer
            ? collect([$targetCustomer])
            : Customer::query()->whereNotNull('email')->get(['id', 'name', 'email', 'segment']);

        $dispatched = [];
        $skipped = [];

        $activeDiscounts = Discount::active()->with(['product', 'category'])->get();

        if ($activeDiscounts->isEmpty() || $customers->isEmpty()) {
            return [
                'dispatched_count' => 0,
                'skipped_count' => $customers->count(),
                'dispatched' => [],
                'skipped' => $customers->pluck('id')->toArray(),
            ];
        }

        // Index active discounts by product_id and category_id for O(1) lookup
        $discountByProduct = [];
        $discountByCategory = [];
        foreach ($activeDiscounts as $discount) {
            if ($discount->product_id && !isset($discountByProduct[$discount->product_id])) {
                $discountByProduct[(int) $discount->product_id] = $discount;
            }
            if ($discount->category_id && !isset($discountByCategory[$discount->category_id])) {
                $discountByCategory[(int) $discount->category_id] = $discount;
            }
        }

        $discountedProductIds = array_keys($discountByProduct);
        $discountedCategoryIds = array_keys($discountByCategory);

        if (empty($discountedProductIds) && empty($discountedCategoryIds)) {
            return [
                'dispatched_count' => 0,
                'skipped_count' => $customers->count(),
                'dispatched' => [],
                'skipped' => $customers->pluck('id')->toArray(),
            ];
        }

        // Single aggregated SQL query across only discounted products/categories
        $aggQuery = DB::table('sales')
            ->join('sale_items', 'sale_items.sale_id', '=', 'sales.id')
            ->join('products', 'products.id', '=', 'sale_items.product_id')
            ->where('sales.status', 'completed')
            ->whereNotNull('sales.customer_id')
            ->where(function ($q) use ($discountedProductIds, $discountedCategoryIds) {
                if (!empty($discountedProductIds)) {
                    $q->whereIn('sale_items.product_id', $discountedProductIds);
                }
                if (!empty($discountedCategoryIds)) {
                    $q->orWhereIn('products.category_id', $discountedCategoryIds);
                }
            });

        if ($targetCustomer) {
            $aggQuery->where('sales.customer_id', $targetCustomer->id);
        }

        $rows = $aggQuery
            ->selectRaw('sales.customer_id, sale_items.product_id, products.category_id, SUM(sale_items.quantity) as total_qty')
            ->groupBy('sales.customer_id', 'sale_items.product_id', 'products.category_id')
            ->get();

        // Build per-customer best direct product match and best category match in memory
        $bestDirectByCustomer = [];   // customer_id => [qty, product_id]
        $catQtyByCustomer = [];       // customer_id => [category_id => total_qty]
        $topProdInCatByCustomer = []; // customer_id => [category_id => [qty, product_id]]
        $matchedProductIds = [];

        foreach ($rows as $r) {
            $cid = (int) $r->customer_id;
            $pid = (int) $r->product_id;
            $catId = $r->category_id ? (int) $r->category_id : null;
            $qty = (int) $r->total_qty;

            if (isset($discountByProduct[$pid])) {
                if (!isset($bestDirectByCustomer[$cid]) || $qty > $bestDirectByCustomer[$cid]['qty']) {
                    $bestDirectByCustomer[$cid] = ['qty' => $qty, 'product_id' => $pid];
                }
            }

            if ($catId && isset($discountByCategory[$catId])) {
                $catQtyByCustomer[$cid][$catId] = ($catQtyByCustomer[$cid][$catId] ?? 0) + $qty;
                if (!isset($topProdInCatByCustomer[$cid][$catId]) || $qty > $topProdInCatByCustomer[$cid][$catId]['qty']) {
                    $topProdInCatByCustomer[$cid][$catId] = ['qty' => $qty, 'product_id' => $pid];
                }
            }
        }

        // Resolve final product + discount per customer
        $matches = [];
        foreach ($customers as $customer) {
            $cid = (int) $customer->id;
            if (isset($bestDirectByCustomer[$cid])) {
                $pid = $bestDirectByCustomer[$cid]['product_id'];
                $matches[$cid] = [
                    'customer' => $customer,
                    'product_id' => $pid,
                    'discount' => $discountByProduct[$pid],
                ];
                $matchedProductIds[$pid] = true;
            } elseif (!empty($catQtyByCustomer[$cid])) {
                arsort($catQtyByCustomer[$cid]);
                $bestCatId = (int) array_key_first($catQtyByCustomer[$cid]);
                $pid = $topProdInCatByCustomer[$cid][$bestCatId]['product_id'] ?? null;
                if ($pid) {
                    $matches[$cid] = [
                        'customer' => $customer,
                        'product_id' => $pid,
                        'discount' => $discountByCategory[$bestCatId],
                    ];
                    $matchedProductIds[$pid] = true;
                } else {
                    $skipped[] = $cid;
                }
            } else {
                $skipped[] = $cid;
            }
        }

        $productsById = !empty($matchedProductIds)
            ? Product::query()->whereIn('id', array_keys($matchedProductIds))->get()->keyBy('id')
            : collect();

        foreach ($matches as $cid => $m) {
            $product = $productsById->get($m['product_id']);
            if (!$product) {
                $skipped[] = $cid;
                continue;
            }

            $message = $this->buildMessage($m['customer'], $product, $m['discount']);
            PromotionJob::dispatch(
                $m['customer'],
                $product,
                $m['discount'],
                $message
            )->onConnection('sync');

            $dispatched[] = [
                'customer_id' => $cid,
                'product_id' => $product->id,
                'discount_id' => $m['discount']->id,
                'message' => $message,
            ];
        }

        return [
            'dispatched_count' => count($dispatched),
            'skipped_count' => count($skipped),
            'dispatched' => $dispatched,
            'skipped' => $skipped,
        ];
    }

    /**
     * Find a relevant active discount for a customer based on purchase history.
     */
    public function findPromotionMatchForCustomer(Customer $customer, Collection $activeDiscounts): ?array
    {
        $completedSales = $customer->sales()
            ->where('status', 'completed')
            ->with('items.product')
            ->get();

        if ($completedSales->isEmpty()) {
            return null;
        }

        $productCounts = [];
        $categoryCounts = [];
        $productMap = [];

        foreach ($completedSales as $sale) {
            foreach ($sale->items as $item) {
                if (!$item->product) {
                    continue;
                }
                $pid = $item->product_id;
                $cid = $item->product->category_id;

                $productCounts[$pid] = ($productCounts[$pid] ?? 0) + $item->quantity;
                $productMap[$pid] = $item->product;

                if ($cid) {
                    $categoryCounts[$cid] = ($categoryCounts[$cid] ?? 0) + $item->quantity;
                }
            }
        }

        if (empty($productCounts)) {
            return null;
        }

        arsort($productCounts);
        arsort($categoryCounts);

        // 1. Check direct product match on most frequently bought products
        foreach (array_keys($productCounts) as $pid) {
            $matchedDiscount = $activeDiscounts->firstWhere('product_id', $pid);
            if ($matchedDiscount) {
                $product = $productMap[$pid];
                return [
                    'product' => $product,
                    'discount' => $matchedDiscount,
                    'message' => $this->buildMessage($customer, $product, $matchedDiscount),
                ];
            }
        }

        // 2. Check category match on most frequently bought categories
        foreach (array_keys($categoryCounts) as $cid) {
            $matchedDiscount = $activeDiscounts->firstWhere('category_id', $cid);
            if ($matchedDiscount) {
                // Find highest bought product in this category
                $product = null;
                foreach (array_keys($productCounts) as $pid) {
                    if ($productMap[$pid]->category_id == $cid) {
                        $product = $productMap[$pid];
                        break;
                    }
                }
                if (!$product) {
                    $product = Product::where('category_id', $cid)->first();
                }

                if ($product) {
                    return [
                        'product' => $product,
                        'discount' => $matchedDiscount,
                        'message' => $this->buildMessage($customer, $product, $matchedDiscount),
                    ];
                }
            }
        }

        return null;
    }

    /**
     * Paginate sent/logged promotion history.
     */
    public function paginateHistory(int $perPage = 25): LengthAwarePaginator
    {
        return ProductPromotion::with(['customer:id,name,email', 'product:id,name,sku'])
            ->latest('sent_at')
            ->paginate(min(max($perPage, 1), 100));
    }

    /**
     * Compute promotion dashboard summary metrics.
     *
     * @return array{total_sent: int, total_opened: int, total_customers: int}
     */
    public function summary(): array
    {
        return [
            'total_sent' => ProductPromotion::where('status', 'sent')->count(),
            'total_opened' => ProductPromotion::where('opened', true)->count(),
            'total_customers' => Customer::whereNotNull('email')->count(),
        ];
    }

    protected function buildMessage(Customer $customer, Product $product, Discount $discount): string
    {
        $discountText = $discount->type === 'percentage'
            ? "{$discount->value}% off"
            : "৳{$discount->value} off";

        return "Special offer for {$customer->name}: Get {$discountText} on your favorite product '{$product->name}'!";
    }
}
