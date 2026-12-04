<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Category;
use App\Models\Product;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RbacSeparationOfDutiesTest extends TestCase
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

    public function test_inventory_manager_and_system_analyst_cannot_approve_purchase_orders(): void
    {
        $branch = Branch::create(['name' => 'Dhaka Main', 'address' => 'Gulshan', 'status' => 'active']);
        $category = Category::create(['name' => 'Grocery', 'slug' => 'grocery']);
        $product = Product::create([
            'name' => 'Cooking Oil 2L',
            'sku' => 'GRC-200',
            'category_id' => $category->id,
            'cost_price' => 320,
            'selling_price' => 360,
            'reorder_point' => 15,
            'status' => 'active',
        ]);

        $supplier = Supplier::create(['name' => 'Dhaka Wholesale Ltd', 'status' => 'active']);
        $inventoryManager = $this->createUserWithRole('inventory-manager', $branch->id);
        $systemAnalyst = $this->createUserWithRole('system-analyst', $branch->id);
        $purchaseManager = $this->createUserWithRole('purchase-manager', $branch->id);

        $payload = [
            'product_id' => $product->id,
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'quantity' => 20,
            'unit_price' => 320,
        ];

        // SoD: Inventory Manager & System Analyst are blocked (403)
        $this->actingAs($inventoryManager)->postJson(route('reorder.approve'), $payload)->assertStatus(403);
        $this->actingAs($systemAnalyst)->postJson(route('reorder.approve'), $payload)->assertStatus(403);

        // Intelligence drawer reflects can_approve_po = false for both
        $this->actingAs($inventoryManager)
            ->getJson("/api/intellishop/products/{$product->id}/intelligence")
            ->assertOk()
            ->assertJsonPath('data.can_approve_po', false);

        // Purchase Manager CAN approve POs
        $this->actingAs($purchaseManager)
            ->postJson(route('reorder.approve'), $payload)
            ->assertOk()
            ->assertJsonStructure(['message', 'purchase_order_id']);
    }

    public function test_cashier_is_blocked_from_promotions_campaigns(): void
    {
        $branch = Branch::create(['name' => 'Dhaka Main', 'address' => 'Gulshan', 'status' => 'active']);
        $cashier = $this->createUserWithRole('cashier', $branch->id);
        $salesEmployee = $this->createUserWithRole('sales-employee', $branch->id);

        $this->actingAs($cashier)->get('/promotions')->assertStatus(403);
        $this->actingAs($cashier)->getJson('/api/intellishop/promotions')->assertStatus(403);
        $this->actingAs($cashier)->postJson('/api/intellishop/promotions/send', [])->assertStatus(403);

        // Sales Employee retains access to Promotions
        $this->actingAs($salesEmployee)->get('/promotions')->assertOk();
    }
}
