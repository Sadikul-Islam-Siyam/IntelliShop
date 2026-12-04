<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\CycleCount;
use App\Models\DemandForecast;
use App\Models\Inventory;
use App\Models\MarketBasketRule;
use App\Models\ModelRun;
use App\Models\Product;
use App\Models\ProductSupplier;
use App\Models\SalesAnomaly;
use App\Models\StockPrediction;
use App\Models\Supplier;
use App\Support\NavigationBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * ProductIntelligenceController
 *
 * Powers the InvenTree-inspired Product 360° Slide-Over Drawer
 * (`GET /api/intellishop/products/{product}/intelligence`) and Global Quick Search
 * (`GET /api/intellishop/quick-search`).
 */
class ProductIntelligenceController extends Controller
{
    /**
     * GET /api/intellishop/products/{product}/intelligence?branch_id=...
     * Aggregates stock health, 14-day demand forecast, top suppliers, cross-sell rules,
     * and open operational alerts for a single product at a branch.
     */
    public function show(Request $request, Product $product): JsonResponse
    {
        $user = $request->user();
        $requestedBranchId = $request->filled('branch_id') ? (int) $request->input('branch_id') : null;

        if ($user && !$user->isSuperAdmin() && !$user->hasRole(['system-analyst', 'purchase-manager'])) {
            $branchId = $user->branch_id ? (int) $user->branch_id : $requestedBranchId;
        } else {
            $branchId = $requestedBranchId ?: ($user?->branch_id ? (int) $user->branch_id : (int) (Branch::where('status', 'active')->value('id') ?? 1));
        }

        $branch = Branch::query()->find($branchId, ['id', 'name']);

        $inventory = Inventory::query()
            ->where('product_id', $product->id)
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->first();

        $prediction = StockPrediction::query()
            ->where('product_id', $product->id)
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->latest('generated_at')
            ->first();

        $forecasts = DemandForecast::query()
            ->where('product_id', $product->id)
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->orderBy('forecast_date')
            ->limit(14)
            ->get();

        $selectedRun = ModelRun::query()
            ->where('product_id', $product->id)
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->where('selected', true)
            ->latest('id')
            ->first();

        $suppliers = ProductSupplier::query()
            ->with('supplier:id,name,contact_person,phone,email,rating,status')
            ->where('product_id', $product->id)
            ->orderByDesc('is_preferred')
            ->orderBy('supply_price')
            ->limit(5)
            ->get()
            ->filter(fn ($ps) => $ps->supplier && $ps->supplier->status === 'active')
            ->values()
            ->map(fn ($ps) => [
                'supplier_id' => $ps->supplier_id,
                'name' => $ps->supplier->name,
                'contact_person' => $ps->supplier->contact_person,
                'phone' => $ps->supplier->phone,
                'supply_price' => (float) $ps->supply_price,
                'lead_time_days' => (int) ($ps->lead_time_days ?? 5),
                'min_order_qty' => (int) ($ps->min_order_qty ?? 1),
                'order_multiple' => (int) ($ps->order_multiple ?? 1),
                'fulfillment_rate' => $ps->fulfillment_rate !== null ? round((float) $ps->fulfillment_rate * 100, 1) : null,
                'is_preferred' => (bool) $ps->is_preferred,
            ]);

        $crossSell = MarketBasketRule::query()
            ->with('consequent:id,name,sku,selling_price')
            ->where('antecedent_product_id', $product->id)
            ->orderByDesc('lift')
            ->limit(4)
            ->get()
            ->filter(fn ($r) => $r->consequent !== null)
            ->values()
            ->map(fn ($r) => [
                'product_id' => $r->consequent_product_id,
                'name' => $r->consequent->name,
                'sku' => $r->consequent->sku,
                'selling_price' => (float) $r->consequent->selling_price,
                'confidence_pct' => round((float) $r->confidence * 100, 1),
                'lift' => round((float) $r->lift, 2),
            ]);

        $openAnomalies = SalesAnomaly::query()
            ->where('product_id', $product->id)
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->whereIn('status', ['new', 'pending'])
            ->count();

        $openCycleCounts = CycleCount::query()
            ->where('product_id', $product->id)
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->where('status', 'open')
            ->count();

        $onHand = (int) ($inventory?->quantity_available ?? ($prediction?->current_stock ?? 0));
        $predRop = (float) ($prediction?->reorder_point ?? 0);
        $prodRop = (float) ($product->reorder_point ?? 0);
        $rop = max($predRop, $prodRop);
        if ($rop <= 0) {
            $rop = 20.0;
        }
        $safetyStock = (float) ($prediction?->safety_stock ?? 0);
        $recommendedQty = (int) ($prediction?->recommended_reorder_qty ?? 0);
        if ($recommendedQty <= 0 && $onHand < $rop) {
            $recommendedQty = max((int) ($product->reorder_quantity ?? 20), (int) ceil($rop - $onHand));
        }

        $riskLevel = strtoupper((string) ($prediction?->risk_level ?? ($onHand <= $rop ? 'HIGH' : 'LOW')));
        if ($onHand <= $rop && $riskLevel === 'LOW') {
            $riskLevel = 'HIGH';
        }

        $topSupplier = $suppliers->first();
        if ($topSupplier && $recommendedQty > 0 && $recommendedQty < $topSupplier['min_order_qty']) {
            $recommendedQty = $topSupplier['min_order_qty'];
        }

        return response()->json([
            'data' => [
                'product' => [
                    'id' => $product->id,
                    'name' => $product->name,
                    'sku' => $product->sku,
                    'cost_price' => (float) $product->cost_price,
                    'selling_price' => (float) $product->selling_price,
                    'reorder_point' => (int) $product->reorder_point,
                    'status' => $product->status,
                ],
                'branch' => [
                    'id' => $branch?->id ?? $branchId,
                    'name' => $branch?->name ?? 'Branch #' . $branchId,
                ],
                'stock' => [
                    'on_hand' => $onHand,
                    'reserved' => (int) ($inventory?->quantity_reserved ?? 0),
                    'max_capacity' => $inventory?->max_capacity,
                    'reorder_point' => round($rop, 1),
                    'safety_stock' => round($safetyStock, 1),
                    'risk_level' => $riskLevel,
                    'predicted_stockout_date' => $prediction?->predicted_stockout_date
                        ? (is_string($prediction->predicted_stockout_date) ? substr($prediction->predicted_stockout_date, 0, 10) : $prediction->predicted_stockout_date->format('Y-m-d'))
                        : null,
                    'recommended_reorder_qty' => max(0, $recommendedQty),
                ],
                'forecast' => [
                    'model_used' => $selectedRun?->model_used ?? ($forecasts->first()?->model_used ?? 'mean'),
                    'total_horizon_units' => round((float) $forecasts->sum('predicted_demand'), 1),
                    'labels' => $forecasts->map(fn ($f) => is_string($f->forecast_date) ? substr($f->forecast_date, 5, 5) : $f->forecast_date->format('m-d'))->values()->all(),
                    'values' => $forecasts->map(fn ($f) => round((float) $f->predicted_demand, 2))->values()->all(),
                ],
                'suppliers' => $suppliers,
                'cross_sell' => $crossSell,
                'alerts' => [
                    'open_anomalies' => $openAnomalies,
                    'open_cycle_counts' => $openCycleCounts,
                ],
                'can_approve_po' => $user ? $user->hasRole(['admin', 'super-admin', 'branch-manager', 'purchase-manager']) : false,
            ],
        ]);
    }

    /**
     * GET /api/intellishop/quick-search?q=...
     * Global topbar spotlight search across products, suppliers, customers, and authorized modules.
     */
    public function quickSearch(Request $request): JsonResponse
    {
        $user = $request->user();
        $q = trim((string) $request->query('q', ''));
        $type = strtolower(trim((string) $request->query('type', '')));
        $supplierId = $request->filled('supplier_id') ? (int) $request->query('supplier_id') : null;
        $branchId = $user?->branch_id ? (int) $user->branch_id : (int) (Branch::where('status', 'active')->value('id') ?? 1);

        // Authorized navigation modules (skipped when a targeted combobox type is requested)
        $modules = [];
        if ($type === '') {
            foreach (NavigationBuilder::sidebarGroups($user) as $group) {
                foreach ($group['items'] as $item) {
                    if ($q === '' || stripos($item['label'], $q) !== false || stripos($group['group'], $q) !== false) {
                        $modules[] = [
                            'label' => $item['label'],
                            'group' => $group['group'],
                            'href' => $item['href'],
                        ];
                    }
                }
            }
        }

        $products = [];
        $suppliers = [];
        $customers = [];

        if ($type === 'products' || ($type === '' && $q !== '')) {
            $limit = $type === 'products' ? 12 : 6;
            $productRows = Product::query()
                ->where('status', 'active')
                ->when($q !== '', fn ($w) => $w->where(fn ($sub) => $sub
                    ->where('name', 'like', "%{$q}%")
                    ->orWhere('sku', 'like', "%{$q}%")
                    ->orWhere('barcode', 'like', "%{$q}%")))
                ->orderBy('name')
                ->limit($limit)
                ->get(['id', 'name', 'sku', 'barcode', 'cost_price', 'selling_price']);

            $invMap = Inventory::query()
                ->whereIn('product_id', $productRows->pluck('id'))
                ->when($branchId, fn ($w) => $w->where('branch_id', $branchId))
                ->pluck('quantity_available', 'product_id');

            $supplierTermsMap = $supplierId
                ? ProductSupplier::query()
                    ->where('supplier_id', $supplierId)
                    ->whereIn('product_id', $productRows->pluck('id'))
                    ->get()
                    ->keyBy('product_id')
                : collect();

            foreach ($productRows as $p) {
                $term = $supplierTermsMap->get($p->id);
                $products[] = [
                    'id' => $p->id,
                    'name' => $p->name,
                    'sku' => $p->sku,
                    'selling_price' => (float) $p->selling_price,
                    'supply_price' => $term ? (float) $term->supply_price : (float) $p->cost_price,
                    'contracted' => $term !== null,
                    'min_order_qty' => $term ? (int) ($term->min_order_qty ?? 1) : 1,
                    'order_multiple' => $term ? (int) ($term->order_multiple ?? 1) : 1,
                    'on_hand' => (int) ($invMap[$p->id] ?? 0),
                    'branch_id' => $branchId,
                ];
            }

            if ($supplierId) {
                usort($products, fn ($a, $b) => ((int) $b['contracted']) <=> ((int) $a['contracted']) ?: strcmp($a['name'], $b['name']));
            }
        }

        if ($type === '' && $q !== '' && $user && $user->hasRole(['admin', 'super-admin', 'branch-manager', 'inventory-manager', 'purchase-manager', 'system-analyst'])) {
            $suppliers = Supplier::query()
                ->where('name', 'like', "%{$q}%")
                ->orderBy('name')
                ->limit(4)
                ->get(['id', 'name', 'rating', 'status'])
                ->map(fn ($s) => [
                    'id' => $s->id,
                    'name' => $s->name,
                    'rating' => $s->rating !== null ? (float) $s->rating : null,
                    'href' => route('suppliers.index', ['search' => $s->name]),
                ])
                ->all();
        }

        if (($type === 'customers' || ($type === '' && $q !== '')) && $user && $user->hasRole(['admin', 'super-admin', 'branch-manager', 'sales-employee', 'cashier'])) {
            $limit = $type === 'customers' ? 12 : 4;
            $customers = Customer::query()
                ->when($q !== '', fn ($w) => $w->where(fn ($sub) => $sub
                    ->where('name', 'like', "%{$q}%")
                    ->orWhere('email', 'like', "%{$q}%")
                    ->orWhere('phone', 'like', "%{$q}%")))
                ->orderBy('name')
                ->limit($limit)
                ->get(['id', 'name', 'email', 'phone', 'segment'])
                ->map(fn ($c) => [
                    'id' => $c->id,
                    'name' => $c->name,
                    'email' => $c->email,
                    'phone' => $c->phone,
                    'segment' => $c->segment,
                    'href' => route('customers.history', $c->id),
                ])
                ->all();
        }

        return response()->json([
            'data' => [
                'products' => $products,
                'suppliers' => $suppliers,
                'customers' => $customers,
                'modules' => array_slice($modules, 0, 8),
            ],
        ]);
    }
}
