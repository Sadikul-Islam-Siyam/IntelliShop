<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Inventory;
use App\Models\InventoryBatch;
use App\Models\Product;
use App\Models\ProductSupplier;
use App\Models\Purchase;
use App\Models\PurchaseOrder;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PurchaseOrderAndReceivingTest extends TestCase
{
    use RefreshDatabase;

    protected Branch $branch;
    protected Supplier $supplier;
    protected Product $product;
    protected User $purchaseManager;
    protected User $inventoryManager;
    protected User $cashier;

    protected function setUp(): void
    {
        parent::setUp();

        $pmRole = Role::firstOrCreate(['name' => Role::PURCHASE_MANAGER], ['description' => 'Purchase Manager']);
        $imRole = Role::firstOrCreate(['name' => Role::INVENTORY_MANAGER], ['description' => 'Inventory Manager']);
        $cashierRole = Role::firstOrCreate(['name' => Role::CASHIER], ['description' => 'Cashier']);

        $this->branch = Branch::create([
            'name' => 'IntelliShop Bashundhara',
            'address' => 'Dhaka',
            'status' => 'active',
        ]);

        $this->supplier = Supplier::create([
            'name' => 'Pran-RFL Distribution',
            'contact_person' => 'Karim',
            'email' => 'pran@example.com',
            'status' => 'active',
        ]);

        $this->product = Product::create([
            'name' => '7Up 250 ml',
            'sku' => 'BD-TEST-001',
            'barcode' => '8941100999001',
            'cost_price' => 20.00,
            'selling_price' => 25.00,
            'is_expiry_tracked' => true,
            'shelf_life_days' => 180,
            'status' => 'active',
        ]);

        ProductSupplier::create([
            'product_id' => $this->product->id,
            'supplier_id' => $this->supplier->id,
            'supply_price' => 20.00,
            'lead_time_days' => 2,
            'min_order_qty' => 12,
            'order_multiple' => 6,
            'is_preferred' => true,
            'fulfillment_rate' => 0.9650,
        ]);

        Inventory::create([
            'product_id' => $this->product->id,
            'branch_id' => $this->branch->id,
            'quantity_available' => 10,
            'quantity_reserved' => 0,
            'last_updated' => now(),
        ]);

        $this->purchaseManager = User::factory()->create([
            'role_id' => $pmRole->id,
            'branch_id' => $this->branch->id,
            'status' => 'active',
        ]);

        $this->inventoryManager = User::factory()->create([
            'role_id' => $imRole->id,
            'branch_id' => $this->branch->id,
            'status' => 'active',
        ]);

        $this->cashier = User::factory()->create([
            'role_id' => $cashierRole->id,
            'branch_id' => $this->branch->id,
            'status' => 'active',
        ]);
    }

    public function test_purchase_manager_can_create_po_add_items_with_moq_warnings_and_progress_status(): void
    {
        // #24 Create PO via API
        $createResp = $this->actingAs($this->purchaseManager)->postJson('/api/intellishop/purchase-orders', [
            'supplier_id' => $this->supplier->id,
            'branch_id' => $this->branch->id,
            'order_date' => now()->toDateString(),
            'expected_date' => now()->addDays(5)->toDateString(),
        ]);

        $createResp->assertStatus(201)
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.supplier_id', $this->supplier->id);

        $poId = (int) $createResp->json('data.id');

        // Cannot approve an empty PO
        $this->actingAs($this->purchaseManager)
            ->patchJson("/api/intellishop/purchase-orders/{$poId}", ['status' => 'approved'])
            ->assertStatus(422);

        // #25 Add item with qty=8 (violates MOQ=12 and order_multiple=6) -> succeeds with warnings & subtotal
        $itemResp = $this->actingAs($this->purchaseManager)
            ->postJson("/api/intellishop/purchase-orders/{$poId}/items", [
                'product_id' => $this->product->id,
                'quantity' => 8,
            ]);

        $itemResp->assertStatus(201)
            ->assertJsonPath('data.item.quantity', 8)
            ->assertJsonPath('data.item.unit_price', '20.00')
            ->assertJsonPath('data.item.subtotal', '160.00')
            ->assertJsonPath('data.purchase_order.total_amount', '160.00')
            ->assertJsonPath('data.suggested_quantity', 12);

        $this->assertCount(2, $itemResp->json('data.warnings'));

        // Update item to compliant qty=18 -> 0 warnings, recalculated total=360.00
        $itemId = (int) $itemResp->json('data.item.id');
        $updResp = $this->actingAs($this->purchaseManager)
            ->putJson("/api/intellishop/purchase-orders/{$poId}/items/{$itemId}", [
                'quantity' => 18,
                'unit_price' => 20.00,
            ]);

        $updResp->assertStatus(200)
            ->assertJsonPath('data.warnings', [])
            ->assertJsonPath('data.purchase_order.total_amount', '360.00');

        // Status transitions: pending -> approved -> ordered
        $this->actingAs($this->purchaseManager)
            ->patchJson("/api/intellishop/purchase-orders/{$poId}", ['status' => 'approved'])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'approved');

        $this->actingAs($this->purchaseManager)
            ->patchJson("/api/intellishop/purchase-orders/{$poId}", ['status' => 'ordered'])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'ordered');
    }

    public function test_inventory_manager_can_perform_partial_and_full_goods_receiving_with_batch_and_ledger(): void
    {
        $po = PurchaseOrder::create([
            'supplier_id' => $this->supplier->id,
            'branch_id' => $this->branch->id,
            'order_date' => now()->toDateString(),
            'expected_date' => now()->addDays(4)->toDateString(),
            'status' => PurchaseOrder::STATUS_ORDERED,
            'total_amount' => 480.00,
            'created_by' => $this->purchaseManager->id,
            'is_auto_generated' => false,
        ]);

        $po->items()->create([
            'product_id' => $this->product->id,
            'quantity' => 24,
            'unit_price' => 20.00,
            'subtotal' => 480.00,
        ]);

        // Purchase Manager cannot receive goods (Separation of Duties: Inventory Manager+)
        $this->actingAs($this->purchaseManager)
            ->postJson("/api/intellishop/purchase-orders/{$po->id}/receive", [
                'items' => [[
                    'product_id' => $this->product->id,
                    'quantity_received' => 10,
                    'batch_no' => 'B-UNAUTH',
                    'expiry_date' => now()->addMonths(6)->toDateString(),
                ]],
            ])
            ->assertStatus(403);

        // Missing expiry_date on expiry-tracked product rejected
        $this->actingAs($this->inventoryManager)
            ->postJson("/api/intellishop/purchase-orders/{$po->id}/receive", [
                'items' => [[
                    'product_id' => $this->product->id,
                    'quantity_received' => 10,
                    'batch_no' => 'B-NOEXP',
                ]],
            ])
            ->assertStatus(422);

        // Partial receipt #1: 10 of 24 units
        $expiry1 = now()->addMonths(6)->toDateString();
        $rec1 = $this->actingAs($this->inventoryManager)
            ->postJson("/api/intellishop/purchase-orders/{$po->id}/receive", [
                'notes' => 'Shipment 1',
                'items' => [[
                    'product_id' => $this->product->id,
                    'quantity_received' => 10,
                    'batch_no' => 'PO-TEST-BATCH-01',
                    'expiry_date' => $expiry1,
                    'unit_cost' => 19.50,
                ]],
            ]);

        $rec1->assertStatus(201)
            ->assertJsonPath('data.purchase_order.status', PurchaseOrder::STATUS_PARTIALLY_RECEIVED);

        // Verify purchases row, inventory_batches row (qty_received === qty_remaining === 10), inventory=20, and stock_in ledger row
        $this->assertDatabaseHas('purchases', [
            'purchase_order_id' => $po->id,
            'product_id' => $this->product->id,
            'batch_no' => 'PO-TEST-BATCH-01',
            'quantity_received' => 10,
        ]);

        $batch1 = InventoryBatch::where('batch_no', 'PO-TEST-BATCH-01')->firstOrFail();
        $this->assertSame(10, $batch1->quantity_received);
        $this->assertSame(10, $batch1->quantity_remaining);
        $this->assertSame('active', $batch1->status);

        $inv = Inventory::where('product_id', $this->product->id)->where('branch_id', $this->branch->id)->firstOrFail();
        $this->assertSame(20, (int) $inv->quantity_available);

        $ledger1 = DB::table('inventory_transactions')->where('batch_id', $batch1->id)->first();
        $this->assertNotNull($ledger1);
        $this->assertSame('stock_in', $ledger1->transaction_type);
        $this->assertSame(10, (int) $ledger1->quantity);
        $this->assertSame(10, (int) $ledger1->quantity_before);
        $this->assertSame(20, (int) $ledger1->quantity_after);

        // Over-receiving rejected (15 > remaining 14)
        $this->actingAs($this->inventoryManager)
            ->postJson("/api/intellishop/purchase-orders/{$po->id}/receive", [
                'items' => [[
                    'product_id' => $this->product->id,
                    'quantity_received' => 15,
                    'batch_no' => 'PO-TEST-BATCH-OVER',
                    'expiry_date' => now()->addMonths(8)->toDateString(),
                ]],
            ])
            ->assertStatus(422);

        // Partial receipt #2: remaining 14 units -> PO becomes `received`, inventory=34
        $rec2 = $this->actingAs($this->inventoryManager)
            ->postJson("/api/intellishop/purchase-orders/{$po->id}/receive", [
                'notes' => 'Final shipment',
                'items' => [[
                    'product_id' => $this->product->id,
                    'quantity_received' => 14,
                    'batch_no' => 'PO-TEST-BATCH-02',
                    'expiry_date' => now()->addMonths(8)->toDateString(),
                ]],
            ]);

        $rec2->assertStatus(201)
            ->assertJsonPath('data.purchase_order.status', PurchaseOrder::STATUS_RECEIVED);

        $this->assertSame(2, Purchase::where('purchase_order_id', $po->id)->count());
        $this->assertSame(34, (int) $inv->fresh()->quantity_available);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'purchase_orders.received',
            'entity_type' => 'purchase_orders',
            'entity_id' => $po->id,
        ]);
    }

    public function test_cashier_cannot_access_purchase_orders(): void
    {
        $this->actingAs($this->cashier)->get('/purchase-orders')->assertStatus(403);
        $this->actingAs($this->cashier)->getJson('/api/intellishop/purchase-orders')->assertStatus(403);
    }
}
