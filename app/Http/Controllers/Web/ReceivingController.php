<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\PurchaseOrder;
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
     * Shortcut route (/receiving) redirecting to receivable purchase orders queue.
     */
    public function queue(): RedirectResponse
    {
        return redirect()->route('purchase-orders.index', ['status' => 'receivable']);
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
