<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseOrder;
use App\Models\Unit;
use App\Services\ReceivingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReceivingController extends Controller
{
    public function __construct(
        protected ReceivingService $receivingService
    ) {}

    /**
     * Goods Receiving Terminal with barcode scanning, missing-barcode product registration,
     * supplier selector, and direct stock-in to inventory (/receiving).
     */
    public function index(Request $request): View
    {
        $user = $request->user();
        $branches = Branch::query()->where('status', 'active')->orderBy('name')->get(['id', 'name']);

        $selectedBranchId = $request->filled('branch_id')
            ? (int) $request->query('branch_id')
            : ($user?->branch_id ?: (int) ($branches->first()?->id ?? 1));

        if ($user && !$user->isSuperAdmin() && !$user->isAdmin() && $user->branch_id) {
            $selectedBranchId = (int) $user->branch_id;
            $branches = $branches->where('id', $selectedBranchId)->values();
        }

        $allActive = Product::query()
            ->where('status', 'active')
            ->orderBy('name')
            ->get(['id', 'name', 'sku', 'barcode', 'cost_price', 'selling_price', 'is_expiry_tracked', 'shelf_life_days']);

        $stockMap = Inventory::query()
            ->where('branch_id', $selectedBranchId)
            ->whereIn('product_id', $allActive->pluck('id'))
            ->pluck('quantity_available', 'product_id');

        $allCatalog = $allActive->map(fn (Product $p) => [
            'id' => (int) $p->id,
            'name' => $p->name,
            'sku' => $p->sku,
            'barcode' => $p->barcode,
            'cost_price' => (float) $p->cost_price,
            'selling_price' => (float) $p->selling_price,
            'is_expiry_tracked' => (bool) $p->is_expiry_tracked,
            'shelf_life_days' => $p->shelf_life_days ? (int) $p->shelf_life_days : null,
            'on_hand' => (int) ($stockMap[$p->id] ?? 0),
        ])->values()->all();

        $categories = Category::query()->orderBy('name')->get(['id', 'name']);
        $brands = Brand::query()->orderBy('name')->get(['id', 'name']);
        $units = Unit::query()->orderBy('name')->get(['id', 'name', 'abbreviation']);

        $recentReceipts = Purchase::query()
            ->with(['product:id,name,sku', 'purchaseOrder.supplier:id,name', 'receiver:id,name'])
            ->latest('id')
            ->limit(10)
            ->get();

        return view('receiving.index', [
            'user' => $user,
            'branches' => $branches,
            'selectedBranchId' => $selectedBranchId,
            'allCatalog' => $allCatalog,
            'categories' => $categories,
            'brands' => $brands,
            'units' => $units,
            'recentReceipts' => $recentReceipts,
        ]);
    }

    /**
     * Goods receiving form for a specific purchase order (#26).
     */
    public function create(PurchaseOrder $purchaseOrder): View|RedirectResponse
    {
        $purchaseOrder->load(['supplier', 'branch', 'items.product', 'purchases.product', 'purchases.receiver']);

        if (!$purchaseOrder->canReceive()) {
            return redirect()
                ->route('purchase-orders.show', $purchaseOrder)
                ->withErrors(['purchase_order' => "Purchase Order #PO-{$purchaseOrder->id} cannot be received in status '{$purchaseOrder->status}'. Approve or mark it ordered first."]);
        }

        $lines = $this->receivingService->getReceivingSummary($purchaseOrder);

        return view('purchase_orders.receive', [
            'po' => $purchaseOrder,
            'lines' => $lines,
        ]);
    }

    /**
     * Submit goods receipt for a purchase order (#26).
     */
    public function store(Request $request, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        $validated = $request->validate([
            'notes' => 'nullable|string|max:200',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|integer|exists:products,id',
            'items.*.quantity_received' => 'nullable|integer|min:0',
            'items.*.batch_no' => 'nullable|string|max:50',
            'items.*.expiry_date' => 'nullable|date',
            'items.*.unit_cost' => 'nullable|numeric|min:0',
        ]);

        $result = $this->receivingService->receive(
            $purchaseOrder,
            $validated['items'],
            (int) $request->user()->id,
            $validated['notes'] ?? null
        );

        $receivedUnits = array_sum(array_map(fn ($p) => (int) $p->quantity_received, $result['purchases']));
        $batchCount = count($result['batches']);
        $newStatus = str_replace('_', ' ', (string) $result['purchase_order']->status);

        return redirect()
            ->route('purchase-orders.show', $purchaseOrder)
            ->with('status', "Received {$receivedUnits} units across {$batchCount} batch(es). Stock ledger updated and PO status is now '{$newStatus}'.");
    }
}
