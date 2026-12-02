<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Services\AuditLogger;
use App\Services\ReceivingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReceivingController extends Controller
{
    public function __construct(
        protected ReceivingService $receivingService
    ) {}

    /**
     * GET /api/v1/receiving/products?branch_id=1&q=...&all=1
     * Fast barcode/SKU/name lookup with branch stock & cost/expiry metadata.
     */
    public function products(Request $request): JsonResponse
    {
        $user = $request->user();
        $branchId = $request->filled('branch_id')
            ? (int) $request->query('branch_id')
            : ($user?->branch_id ?: (int) (Branch::where('status', 'active')->value('id') ?? 1));

        $q = trim((string) $request->query('q', ''));
        $loadAll = $request->boolean('all', false);

        $products = Product::query()
            ->where('status', 'active')
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($sub) use ($q) {
                    $sub->where('barcode', $q)
                        ->orWhere('sku', 'like', "%{$q}%")
                        ->orWhere('name', 'like', "%{$q}%");
                });
            })
            ->orderBy('name')
            ->when(!$loadAll, fn ($query) => $query->limit(24))
            ->get(['id', 'name', 'sku', 'barcode', 'cost_price', 'selling_price', 'is_expiry_tracked', 'shelf_life_days']);

        $stockMap = Inventory::query()
            ->where('branch_id', $branchId)
            ->whereIn('product_id', $products->pluck('id'))
            ->pluck('quantity_available', 'product_id');

        $rows = $products->map(fn (Product $p) => [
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

        return response()->json([
            'data' => $rows,
            'branch_id' => $branchId,
        ]);
    }

    /**
     * POST /api/v1/receiving/products
     * Quick-register a product & barcode missing from the database directly on the Goods Receiving panel.
     */
    public function registerProduct(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'branch_id' => 'required|integer|exists:branches,id',
            'barcode' => 'required|string|max:50',
            'name' => 'required|string|max:150',
            'sku' => 'nullable|string|max:50|unique:products,sku',
            'category_id' => 'nullable|integer|exists:categories,id',
            'brand_id' => 'nullable|integer|exists:brands,id',
            'unit_id' => 'nullable|integer|exists:units,id',
            'cost_price' => 'required|numeric|min:0',
            'selling_price' => 'nullable|numeric|min:0',
            'is_expiry_tracked' => 'nullable|boolean',
            'shelf_life_days' => 'nullable|integer|min:1|max:3650',
            'supplier_id' => 'nullable|integer|exists:suppliers,id',
        ]);

        $result = $this->receivingService->registerProduct(
            $validated,
            (int) $request->user()->id,
            (int) $validated['branch_id']
        );

        return response()->json([
            'message' => $result['existing']
                ? "Barcode {$validated['barcode']} already exists — loaded existing product."
                : "Product {$result['product']['name']} registered with barcode {$result['product']['barcode']}.",
            'data' => $result['product'],
            'existing' => $result['existing'],
        ], $result['existing'] ? 200 : 201);
    }

    /**
     * POST /api/v1/receiving/suppliers
     * Quick-register a supplier directly from the Goods Receiving supplier selector.
     */
    public function registerSupplier(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'contact_person' => 'nullable|string|max:100',
            'phone' => 'nullable|string|max:20',
            'email' => 'nullable|email|max:100',
        ]);

        $name = trim($validated['name']);
        $phone = !empty($validated['phone']) ? trim((string) $validated['phone']) : null;

        $existing = Supplier::query()
            ->where('name', $name)
            ->when($phone, fn ($q) => $q->orWhere('phone', $phone))
            ->first();

        if ($existing) {
            return response()->json([
                'message' => 'Matching supplier already exists — attached existing supplier.',
                'data' => [
                    'id' => $existing->id,
                    'name' => $existing->name,
                    'contact_person' => $existing->contact_person,
                    'phone' => $existing->phone,
                    'email' => $existing->email,
                ],
                'existing' => true,
            ], 200);
        }

        $supplier = Supplier::create([
            'name' => $name,
            'contact_person' => !empty($validated['contact_person']) ? trim((string) $validated['contact_person']) : null,
            'phone' => $phone,
            'email' => !empty($validated['email']) ? trim((string) $validated['email']) : null,
            'status' => 'active',
        ]);

        AuditLogger::log(
            $request->user()->id,
            'suppliers.receiving_register',
            'suppliers',
            $supplier->id,
            ['name' => $supplier->name, 'phone' => $supplier->phone]
        );

        return response()->json([
            'message' => "Supplier {$supplier->name} registered.",
            'data' => [
                'id' => $supplier->id,
                'name' => $supplier->name,
                'contact_person' => $supplier->contact_person,
                'phone' => $supplier->phone,
                'email' => $supplier->email,
            ],
            'existing' => false,
        ], 201);
    }

    /**
     * POST /api/v1/receiving/direct
     * Receive scanned products directly into branch inventory (creating purchases, batches, stock_in ledger).
     */
    public function receiveDirect(Request $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'branch_id' => 'required|integer|exists:branches,id',
            'supplier_id' => 'nullable|integer|exists:suppliers,id',
            'notes' => 'nullable|string|max:200',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|integer|exists:products,id',
            'items.*.quantity_received' => 'required|integer|min:1',
            'items.*.batch_no' => 'nullable|string|max:50',
            'items.*.expiry_date' => 'nullable|date',
            'items.*.unit_cost' => 'nullable|numeric|min:0',
        ]);

        if ($user && !$user->isSuperAdmin() && !$user->isAdmin() && $user->branch_id) {
            $validated['branch_id'] = (int) $user->branch_id;
        }

        $result = $this->receivingService->receiveDirect($validated, (int) $user->id);

        return response()->json([
            'message' => "Added {$result['total_units']} unit(s) across " . count($result['items']) . ' item(s) to inventory.',
            'data' => $result,
        ], 201);
    }

    /**
     * POST /api/v1/purchase-orders/{purchaseOrder}/receive
     */
    public function store(Request $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        $validated = $request->validate([
            'notes' => 'nullable|string|max:200',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|integer|exists:products,id',
            'items.*.quantity_received' => 'required|integer|min:0',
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

        return response()->json([
            'data' => $result,
        ], 201);
    }
}
