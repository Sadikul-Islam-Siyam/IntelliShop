<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\CustomerResource;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Inventory;
use App\Models\Product;
use App\Services\AuditLogger;
use App\Services\CustomerMembershipService;
use App\Services\Pos\PosSaleIngestionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PosSaleController extends Controller
{
    public function __construct(
        protected PosSaleIngestionService $ingestionService,
        protected CustomerMembershipService $membershipService
    ) {}

    /**
     * GET /api/intellishop/pos/products?branch_id=1&q=...
     * Fast product lookup by barcode, SKU, or name with live branch stock.
     */
    public function products(Request $request): JsonResponse
    {
        $user = $request->user('sanctum') ?? $request->user();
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
            ->get(['id', 'name', 'sku', 'barcode', 'selling_price']);

        $stockMap = Inventory::query()
            ->where('branch_id', $branchId)
            ->whereIn('product_id', $products->pluck('id'))
            ->pluck('quantity_available', 'product_id');

        $rows = $products->map(fn (Product $p) => [
            'id' => $p->id,
            'name' => $p->name,
            'sku' => $p->sku,
            'barcode' => $p->barcode,
            'selling_price' => (float) $p->selling_price,
            'on_hand' => (int) ($stockMap[$p->id] ?? 0),
        ])->values()->all();

        return response()->json([
            'data' => $rows,
            'branch_id' => $branchId,
        ]);
    }

    /**
     * GET /api/intellishop/pos/premium/plans
     * Return available Premium membership plans and automatic discount percentage.
     */
    public function premiumPlans(): JsonResponse
    {
        return response()->json([
            'data' => [
                'discount_pct' => $this->membershipService->discountPercent(),
                'plans' => $this->membershipService->plans(),
            ],
        ]);
    }

    /**
     * POST /api/intellishop/pos/customers
     * Quick-register a new customer (with optional immediate Premium enrollment) from the POS counter.
     */
    public function registerCustomer(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'phone' => 'required|string|max:20',
            'email' => 'nullable|email|max:100|unique:customers,email',
            'enroll_premium' => 'nullable|boolean',
            'plan_code' => 'nullable|string|max:40',
            'duration_days' => 'nullable|integer|min:1|max:3650',
            'fee_paid' => 'nullable|numeric|min:0.01',
            'payment_method' => 'nullable|string|in:cash,card,mobile_banking,other',
            'branch_id' => 'nullable|integer|exists:branches,id',
        ]);

        $phone = trim($validated['phone']);
        $existing = Customer::query()->where('phone', $phone)->first();
        if ($existing) {
            $membership = null;
            if (!empty($validated['enroll_premium'])) {
                $enrolled = $this->membershipService->enrollOrRenew($existing, $validated, $request->user(), $request->ip());
                $existing = $enrolled['customer'];
                $membership = $enrolled['membership'];
            }

            return response()->json([
                'message' => $membership
                    ? "Existing customer {$existing->name} upgraded/renewed as Premium (valid until {$existing->premium_expires_at->toDateString()})."
                    : 'A customer with this phone number already exists — attached existing profile.',
                'data' => new CustomerResource($existing),
                'membership' => $membership,
                'existing' => true,
            ], 200);
        }

        $customer = Customer::create([
            'name' => trim($validated['name']),
            'phone' => $phone,
            'email' => !empty($validated['email']) ? trim((string) $validated['email']) : null,
            'loyalty_points' => 0,
            'segment' => 'new',
        ]);

        if ($request->user()) {
            AuditLogger::log(
                $request->user()->id,
                'customers.pos_register',
                'customers',
                $customer->id,
                ['name' => $customer->name, 'phone' => $customer->phone]
            );
        }

        $membership = null;
        if (!empty($validated['enroll_premium'])) {
            $enrolled = $this->membershipService->enrollOrRenew($customer, $validated, $request->user(), $request->ip());
            $customer = $enrolled['customer'];
            $membership = $enrolled['membership'];
        }

        return response()->json([
            'message' => $membership
                ? "Premium member {$customer->name} registered (10% discount active until {$customer->premium_expires_at->toDateString()})."
                : "Customer {$customer->name} registered.",
            'data' => new CustomerResource($customer),
            'membership' => $membership,
            'existing' => false,
        ], 201);
    }

    /**
     * POST /api/intellishop/pos/customers/{customer}/premium
     * Enroll or renew an existing customer as a Premium Member upon cashier payment collection.
     */
    public function enrollPremium(Request $request, Customer $customer): JsonResponse
    {
        $validated = $request->validate([
            'plan_code' => 'nullable|string|max:40',
            'duration_days' => 'nullable|integer|min:1|max:3650',
            'fee_paid' => 'required|numeric|min:0.01',
            'payment_method' => 'nullable|string|in:cash,card,mobile_banking,other',
            'branch_id' => 'nullable|integer|exists:branches,id',
            'notes' => 'nullable|string|max:255',
        ]);

        $result = $this->membershipService->enrollOrRenew(
            $customer,
            $validated,
            $request->user(),
            $request->ip()
        );

        return response()->json([
            'message' => sprintf(
                '%s is now a Premium Member (%s%% off) valid until %s.',
                $result['customer']->name,
                rtrim(rtrim(number_format($result['discount_pct'], 2, '.', ''), '0'), '.'),
                $result['customer']->premium_expires_at->toDateString()
            ),
            'data' => new CustomerResource($result['customer']),
            'membership' => $result['membership'],
        ], 201);
    }

    /**
     * POST /api/intellishop/pos/sales
     * Ingests a completed POS sale from either an authenticated cashier session
     * or an external physical POS terminal using X-POS-TOKEN.
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user('sanctum') ?? $request->user();
        $posToken = trim((string) $request->header('X-POS-TOKEN', ''));
        $configuredToken = trim((string) env('POS_API_TOKEN', ''))
            ?: trim((string) env('ANALYTICS_SERVICE_TOKEN', ''))
            ?: 'intellishop-pos-dev-token';

        $isTokenAuthed = $posToken !== '' && $configuredToken !== '' && hash_equals($configuredToken, $posToken);

        if (!$user && !$isTokenAuthed) {
            return response()->json([
                'message' => 'Unauthenticated. Sign in or provide a valid X-POS-TOKEN header.',
            ], 401);
        }

        if ($user && !$isTokenAuthed && !$user->hasRole(['admin', 'super-admin', 'branch-manager', 'sales-employee', 'cashier'])) {
            return response()->json([
                'message' => 'Forbidden. Your role cannot submit POS sales.',
            ], 403);
        }

        $validated = $request->validate([
            'branch_id' => 'required|integer|exists:branches,id',
            'customer_id' => 'nullable|integer|exists:customers,id',
            'payment_method' => 'nullable|string|in:cash,card,mobile_banking,other',
            'discount_amount' => 'nullable|numeric|min:0',
            'tax_rate' => 'nullable|numeric|min:0|max:50',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'nullable|integer',
            'items.*.sku' => 'nullable|string|max:100',
            'items.*.barcode' => 'nullable|string|max:100',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.unit_price' => 'nullable|numeric|min:0',
            'items.*.discount' => 'nullable|numeric|min:0',
        ]);

        // Enforce branch scope for branch-bound cashiers/managers
        if ($user && !$user->isSuperAdmin() && !$user->isAdmin() && $user->branch_id) {
            $validated['branch_id'] = (int) $user->branch_id;
        }

        $receipt = $this->ingestionService->ingest($validated, $user?->id);

        return response()->json([
            'message' => "Sale {$receipt['sale']['invoice_no']} recorded and stock deducted.",
            'data' => $receipt,
        ], 201);
    }
}
