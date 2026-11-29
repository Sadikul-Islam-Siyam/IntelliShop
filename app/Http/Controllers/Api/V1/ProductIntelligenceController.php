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
 * (`GET /api/v1/products/{product}/intelligence`) and Global Quick Search
 * (`GET /api/v1/quick-search`).
 */
class ProductIntelligenceController extends Controller
{
    /**
     * GET /api/v1/products/{product}/intelligence?branch_id=...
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
                'can_approve_po' => $user ? $user->hasRole(['admin', 'super-admin', 'branch-manager', 'inventory-manager', 'purchase-manager', 'system-analyst']) : false,
            ],
        ]);
    }

    /**
     * GET /api/v1/quick-search?q=...
     * Global topbar spotlight search across products, suppliers, customers, and authorized modules.
     */
    public function quickSearch(Request $request): JsonResponse
    {
        $user = $request->user();
        $q = trim((string) $request->query('q', ''));
        $branchId = $user?->branch_id ? (int) $user->branch_id : (int) (Branch::where('status', 'active')->value('id') ?? 1);

        // Authorized navigation modules
        $modules = [];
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

        $products = [];
        $suppliers = [];
        $customers = [];

        if ($q !== '') {
            $productRows = Product::query()
                ->where('status', 'active')
                ->where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('sku', 'like', "%{$q}%"))
                ->orderBy('name')
                ->limit(6)
                ->get(['id', 'name', 'sku', 'selling_price']);

            $invMap = Inventory::query()
                ->whereIn('product_id', $productRows->pluck('id'))
                ->when($branchId, fn ($w) => $w->where('branch_id', $branchId))
                ->pluck('quantity_available', 'product_id');

            foreach ($productRows as $p) {
                $products[] = [
                    'id' => $p->id,
                    'name' => $p->name,
                    'sku' => $p->sku,
                    'selling_price' => (float) $p->selling_price,
                    'on_hand' => (int) ($invMap[$p->id] ?? 0),
                    'branch_id' => $branchId,
                ];
            }

            if ($user && $user->hasRole(['admin', 'super-admin', 'branch-manager', 'inventory-manager', 'purchase-manager', 'system-analyst'])) {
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

            if ($user && $user->hasRole(['admin', 'super-admin', 'branch-manager', 'sales-employee', 'cashier'])) {
                $customers = Customer::query()
                    ->where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%"))
                    ->orderBy('name')
                    ->limit(4)
                    ->get(['id', 'name', 'segment'])
                    ->map(fn ($c) => [
                        'id' => $c->id,
                        'name' => $c->name,
                        'segment' => $c->segment,
                        'href' => route('customers.history', $c->id),
                    ])
                    ->all();
            }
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
