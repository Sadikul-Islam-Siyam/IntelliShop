<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\Sale;
use App\Services\CustomerMembershipService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PosController extends Controller
{
    public function __construct(
        protected CustomerMembershipService $membershipService
    ) {}
    public function index(Request $request): View
    {
        $user = $request->user();
        $branches = Branch::query()->where('status', 'active')->orderBy('name')->get();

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
            ->get(['id', 'name', 'sku', 'barcode', 'selling_price']);

        $stockMap = Inventory::query()
            ->where('branch_id', $selectedBranchId)
            ->whereIn('product_id', $allActive->pluck('id'))
            ->pluck('quantity_available', 'product_id');

        $allCatalog = $allActive->map(fn (Product $p) => [
            'id' => $p->id,
            'name' => $p->name,
            'sku' => $p->sku,
            'barcode' => $p->barcode,
            'selling_price' => (float) $p->selling_price,
            'on_hand' => (int) ($stockMap[$p->id] ?? 0),
        ])->values()->all();

        $initialProducts = array_slice($allCatalog, 0, 24);

        $recentSales = Sale::query()
            ->with(['branch:id,name'])
            ->withCount('items')
            ->where('branch_id', $selectedBranchId)
            ->latest('id')
            ->limit(8)
            ->get();

        return view('pos.index', [
            'user' => $user,
            'branches' => $branches,
            'selectedBranchId' => $selectedBranchId,
            'initialProducts' => $initialProducts,
            'allCatalog' => $allCatalog,
            'recentSales' => $recentSales,
            'posApiEndpoint' => url('/api/intellishop/pos/sales'),
            'premiumPlans' => $this->membershipService->plans(),
            'premiumDiscountPct' => $this->membershipService->discountPercent(),
        ]);
    }
}
