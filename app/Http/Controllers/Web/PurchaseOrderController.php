<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Product;
use App\Models\ProductSupplier;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Supplier;
use App\Services\PurchaseOrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class PurchaseOrderController extends Controller
{
    public function __construct(
        protected PurchaseOrderService $purchaseOrderService
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $branches = Branch::query()->orderBy('name')->get(['id', 'name']);
        $suppliers = Supplier::query()->where('status', 'active')->orderBy('name')->get(['id', 'name']);

        $selectedBranchId = $request->filled('branch_id') ? (int) $request->query('branch_id') : null;
        $selectedSupplierId = $request->filled('supplier_id') ? (int) $request->query('supplier_id') : null;
        $selectedStatus = trim((string) $request->query('status', ''));
        $search = trim((string) $request->query('search', ''));
        $onlyAuto = $request->query('source') === 'auto';

        $query = PurchaseOrder::query()
            ->with(['supplier:id,name', 'branch:id,name', 'creator:id,name'])
            ->withCount('items')
            ->orderByDesc('id');

        if ($selectedBranchId) {
            $query->where('branch_id', $selectedBranchId);
        }
        if ($selectedSupplierId) {
            $query->where('supplier_id', $selectedSupplierId);
        }
        if ($selectedStatus === 'receivable') {
            $query->whereIn('status', [
                PurchaseOrder::STATUS_APPROVED,
                PurchaseOrder::STATUS_ORDERED,
                PurchaseOrder::STATUS_PARTIALLY_RECEIVED,
            ]);
        } elseif ($selectedStatus !== '') {
            $query->where('status', $selectedStatus);
        }
        if ($onlyAuto) {
            $query->where('is_auto_generated', true);
        }
        if ($search !== '') {
            $cleanId = ltrim($search, '#POpo-');
            $query->where(function ($q) use ($search, $cleanId): void {
                if (ctype_digit($cleanId)) {
                    $q->orWhere('id', (int) $cleanId);
                }
                $q->orWhereHas('supplier', fn ($sq) => $sq->where('name', 'like', "%{$search}%"));
            });
        }

        $kpiQuery = DB::table('purchase_orders')
            ->select('status', DB::raw('COUNT(*) as total'));
        if ($selectedBranchId) {
            $kpiQuery->where('branch_id', $selectedBranchId);
        }
        $statusCounts = $kpiQuery->groupBy('status')->pluck('total', 'status')->all();

        $roleSlug = $user?->role ? strtolower(str_replace([' ', '_'], '-', (string) $user->role->name)) : '';
        $canCreate = in_array($roleSlug, ['admin', 'administrator', 'super-admin', 'purchase-manager'], true);
        $canReceive = in_array($roleSlug, ['admin', 'administrator', 'super-admin', 'inventory-manager', 'branch-manager'], true);

        return view('purchase_orders.index', [
            'purchaseOrders' => $query->paginate(20)->withQueryString(),
            'branches' => $branches,
            'suppliers' => $suppliers,
            'selectedBranchId' => $selectedBranchId,
            'selectedSupplierId' => $selectedSupplierId,
            'selectedStatus' => $selectedStatus,
            'search' => $search,
            'onlyAuto' => $onlyAuto,
            'statusCounts' => $statusCounts,
            'canCreate' => $canCreate,
            'canReceive' => $canReceive,
        ]);
    }

    public function create(Request $request): View
    {
        $branches = Branch::query()->where('status', 'active')->orderBy('name')->get(['id', 'name']);
        $suppliers = Supplier::query()->where('status', 'active')->orderBy('name')->get(['id', 'name', 'contact_person', 'phone']);

        return view('purchase_orders.create', [
            'branches' => $branches,
            'suppliers' => $suppliers,
            'defaultBranchId' => $request->query('branch_id', $request->user()?->branch_id ?? $branches->first()?->id),
            'defaultSupplierId' => $request->query('supplier_id'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'supplier_id' => 'required|integer|exists:suppliers,id',
            'branch_id' => 'required|integer|exists:branches,id',
            'order_date' => 'required|date',
            'expected_date' => 'required|date|after_or_equal:order_date',
        ]);

        $po = $this->purchaseOrderService->create($validated, $request->user()?->id);

        return redirect()
            ->route('purchase-orders.show', $po)
            ->with('status', "Purchase Order #PO-{$po->id} created. Add line items below before approving.");
    }

    public function show(Request $request, PurchaseOrder $purchaseOrder): View
    {
        $purchaseOrder->load([
            'supplier',
            'branch',
            'creator',
            'items.product',
            'purchases.product',
            'purchases.receiver',
        ]);

        $receivedByProduct = $purchaseOrder->purchases
            ->groupBy('product_id')
            ->map(fn ($rows) => (int) $rows->sum('quantity_received'))
            ->all();

        // Load supplier terms keyed by product_id for MOQ/order_multiple warnings & price auto-fill (#25)
        $supplierTerms = $purchaseOrder->supplier_id
            ? ProductSupplier::query()
                ->where('supplier_id', $purchaseOrder->supplier_id)
                ->get()
                ->keyBy('product_id')
            : collect();

        $itemEvaluations = [];
        foreach ($purchaseOrder->items as $item) {
            $itemEvaluations[$item->id] = $this->purchaseOrderService->evaluateLineWarnings(
                $purchaseOrder->supplier_id ? (int) $purchaseOrder->supplier_id : null,
                (int) $item->product_id,
                (int) $item->quantity
            );
        }

        // Catalog options sorted with this supplier's contracted products first
        $products = Product::query()
            ->where('status', 'active')
            ->orderBy('name')
            ->get(['id', 'name', 'sku', 'cost_price', 'selling_price']);

        $catalogOptions = $products->map(function (Product $p) use ($supplierTerms): array {
            $term = $supplierTerms->get($p->id);
            return [
                'id' => (int) $p->id,
                'name' => $p->name,
                'sku' => $p->sku,
                'contracted' => $term !== null,
                'is_preferred' => (bool) ($term?->is_preferred ?? false),
                'supply_price' => round((float) ($term?->supply_price ?? $p->cost_price ?? 0), 2),
                'min_order_qty' => max(1, (int) ($term?->min_order_qty ?? 1)),
                'order_multiple' => max(1, (int) ($term?->order_multiple ?? 1)),
                'lead_time_days' => (int) ($term?->lead_time_days ?? 0),
            ];
        })->sortBy(fn (array $opt) => ($opt['contracted'] ? '0_' : '1_') . strtolower($opt['name']))
          ->values()
          ->all();

        $user = $request->user();
        $roleSlug = $user?->role ? strtolower(str_replace([' ', '_'], '-', (string) $user->role->name)) : '';
        $canManage = in_array($roleSlug, ['admin', 'administrator', 'super-admin', 'purchase-manager'], true);
        $canReceive = in_array($roleSlug, ['admin', 'administrator', 'super-admin', 'inventory-manager', 'branch-manager'], true);

        return view('purchase_orders.show', [
            'po' => $purchaseOrder,
            'receivedByProduct' => $receivedByProduct,
            'itemEvaluations' => $itemEvaluations,
            'catalogOptions' => $catalogOptions,
            'canManage' => $canManage,
            'canReceive' => $canReceive,
        ]);
    }

    public function updateStatus(Request $request, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        $validated = $request->validate([
            'status' => 'required|string|in:approved,ordered,cancelled',
        ]);

        $this->purchaseOrderService->updateStatus(
            $purchaseOrder,
            $validated['status'],
            $request->user()?->id
        );

        return redirect()
            ->route('purchase-orders.show', $purchaseOrder)
            ->with('status', "Purchase Order #PO-{$purchaseOrder->id} status updated to " . ucfirst($validated['status']) . '.');
    }

    public function storeItem(Request $request, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        $validated = $request->validate([
            'product_id' => 'required|integer|exists:products,id',
            'quantity' => 'required|integer|min:1',
            'unit_price' => 'nullable|numeric|min:0',
        ]);

        $result = $this->purchaseOrderService->addItem($purchaseOrder, $validated, $request->user()?->id);

        $redirect = redirect()
            ->route('purchase-orders.show', $purchaseOrder)
            ->with('status', "Line item saved. Updated PO total: ৳" . number_format((float) $result['purchase_order']->total_amount, 2) . '.');

        if (!empty($result['warnings'])) {
            $redirect->with('warnings', $result['warnings']);
        }

        return $redirect;
    }

    public function updateItem(Request $request, PurchaseOrder $purchaseOrder, PurchaseOrderItem $item): RedirectResponse
    {
        $validated = $request->validate([
            'quantity' => 'required|integer|min:1',
            'unit_price' => 'required|numeric|min:0',
        ]);

        $result = $this->purchaseOrderService->updateItem($purchaseOrder, $item, $validated, $request->user()?->id);

        $redirect = redirect()
            ->route('purchase-orders.show', $purchaseOrder)
            ->with('status', "Line item updated. New PO total: ৳" . number_format((float) $result['purchase_order']->total_amount, 2) . '.');

        if (!empty($result['warnings'])) {
            $redirect->with('warnings', $result['warnings']);
        }

        return $redirect;
    }

    public function destroyItem(Request $request, PurchaseOrder $purchaseOrder, PurchaseOrderItem $item): RedirectResponse
    {
        $po = $this->purchaseOrderService->removeItem($purchaseOrder, $item, $request->user()?->id);

        return redirect()
            ->route('purchase-orders.show', $purchaseOrder)
            ->with('status', "Line item removed. New PO total: ৳" . number_format((float) $po->total_amount, 2) . '.');
    }
}
