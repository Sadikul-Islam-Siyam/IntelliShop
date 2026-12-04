<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Category;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductSupplier;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductIntelligenceAndSearchTest extends TestCase
{
    use RefreshDatabase;

    private function createUserWithRole(string $roleName, ?int $branchId = null): User
    {
        $role = Role::firstOrCreate(['name' => $roleName]);

        return User::factory()->create([
            'role_id' => $role->id,
            'branch_id' => $branchId,
            'status' => 'active',
        ]);
    }

    public function test_unauthenticated_requests_to_intelligence_and_quick_search_are_rejected(): void
    {
        $category = Category::create(['name' => 'Beverages', 'slug' => 'beverages']);
        $product = Product::create([
            'name' => 'Mineral Water 1L',
            'sku' => 'BEV-001',
            'category_id' => $category->id,
            'cost_price' => 18,
            'selling_price' => 25,
            'reorder_point' => 20,
            'status' => 'active',
        ]);

        $this->getJson("/api/intellishop/products/{$product->id}/intelligence")->assertStatus(401);
        $this->getJson('/api/intellishop/quick-search?q=Water')->assertStatus(401);
    }

    public function test_product_intelligence_returns_complete_360_payload_and_respects_branch_scope(): void
    {
        $branchA = Branch::create(['name' => 'Dhaka Main', 'address' => 'Gulshan', 'status' => 'active']);
        $branchB = Branch::create(['name' => 'Chattogram Hub', 'address' => 'Agrabad', 'status' => 'active']);
        $category = Category::create(['name' => 'Grocery', 'slug' => 'grocery']);

        $product = Product::create([
            'name' => 'Basmati Rice 5kg',
            'sku' => 'GRC-500',
            'category_id' => $category->id,
            'cost_price' => 620,
            'selling_price' => 750,
            'reorder_point' => 25,
            'reorder_quantity' => 50,
            'status' => 'active',
        ]);

        Inventory::create([
            'branch_id' => $branchA->id,
            'product_id' => $product->id,
            'quantity_available' => 12,
            'quantity_reserved' => 2,
        ]);

        Inventory::create([
            'branch_id' => $branchB->id,
            'product_id' => $product->id,
            'quantity_available' => 95,
            'quantity_reserved' => 0,
        ]);

        $supplier = Supplier::create([
            'name' => 'Bengal Agro Foods',
            'contact_person' => 'Karim',
            'phone' => '01700000000',
            'email' => 'karim@bengalagro.test',
            'rating' => 4.8,
            'status' => 'active',
        ]);

        ProductSupplier::create([
            'product_id' => $product->id,
            'supplier_id' => $supplier->id,
            'supply_price' => 610,
            'lead_time_days' => 3,
            'min_order_qty' => 20,
            'order_multiple' => 5,
            'fulfillment_rate' => 0.96,
            'is_preferred' => true,
        ]);

        // Branch manager at Branch A tries to request Branch B -> stays scoped to Branch A
        $branchManager = $this->createUserWithRole('branch-manager', $branchA->id);

        $response = $this->actingAs($branchManager)
            ->getJson("/api/intellishop/products/{$product->id}/intelligence?branch_id={$branchB->id}");

        $response->assertOk()
            ->assertJsonPath('data.product.sku', 'GRC-500')
            ->assertJsonPath('data.branch.id', $branchA->id)
            ->assertJsonPath('data.stock.on_hand', 12)
            ->assertJsonPath('data.stock.risk_level', 'HIGH')
            ->assertJsonPath('data.suppliers.0.name', 'Bengal Agro Foods')
            ->assertJsonPath('data.can_approve_po', true);
    }

    public function test_quick_search_returns_products_suppliers_and_authorized_modules(): void
    {
        $branch = Branch::create(['name' => 'Dhaka Main', 'address' => 'Gulshan', 'status' => 'active']);
        $category = Category::create(['name' => 'Dairy', 'slug' => 'dairy']);

        $product = Product::create([
            'name' => 'Fresh Milk 1L',
            'sku' => 'DRY-101',
            'category_id' => $category->id,
            'cost_price' => 80,
            'selling_price' => 95,
            'reorder_point' => 15,
            'status' => 'active',
        ]);

        Inventory::create([
            'branch_id' => $branch->id,
            'product_id' => $product->id,
            'quantity_available' => 30,
            'quantity_reserved' => 0,
        ]);

        Supplier::create([
            'name' => 'Fresh Dairy Co',
            'status' => 'active',
            'rating' => 4.5,
        ]);

        $admin = $this->createUserWithRole('admin', $branch->id);

        $response = $this->actingAs($admin)->getJson('/api/intellishop/quick-search?q=Fresh');

        $response->assertOk()
            ->assertJsonPath('data.products.0.name', 'Fresh Milk 1L')
            ->assertJsonPath('data.products.0.on_hand', 30)
            ->assertJsonPath('data.suppliers.0.name', 'Fresh Dairy Co');
    }

    public function test_drawer_draft_po_endpoint_accepts_json_and_creates_purchase_order(): void
    {
        $branch = Branch::create(['name' => 'Dhaka Main', 'address' => 'Gulshan', 'status' => 'active']);
        $category = Category::create(['name' => 'Snacks', 'slug' => 'snacks']);
        $product = Product::create([
            'name' => 'Potato Chips 100g',
            'sku' => 'SNK-201',
            'category_id' => $category->id,
            'cost_price' => 30,
            'selling_price' => 45,
            'reorder_point' => 20,
            'status' => 'active',
        ]);
        $supplier = Supplier::create(['name' => 'Dhaka Snacks Ltd', 'status' => 'active']);

        $manager = $this->createUserWithRole('purchase-manager', $branch->id);

        $response = $this->actingAs($manager)->postJson(route('reorder.approve'), [
            'product_id' => $product->id,
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'quantity' => 40,
            'unit_price' => 30.0,
        ]);

        $response->assertOk()
            ->assertJsonStructure(['message', 'purchase_order_id']);

        $this->assertDatabaseHas('purchase_orders', [
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'status' => 'pending',
            'total_amount' => 1200.0,
        ]);
    }
}
