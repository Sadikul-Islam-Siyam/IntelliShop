<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Category;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PosSaleIngestionTest extends TestCase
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

    public function test_unauthenticated_pos_sale_without_token_is_rejected(): void
    {
        $branch = Branch::create(['name' => 'Dhaka Main', 'address' => 'Gulshan', 'status' => 'active']);

        $this->postJson('/api/intellishop/pos/sales', [
            'branch_id' => $branch->id,
            'items' => [['barcode' => '123456', 'quantity' => 1]],
        ])->assertStatus(401);
    }

    public function test_cashier_can_record_walk_in_pos_sale_and_deduct_inventory_atomically(): void
    {
        $branch = Branch::create(['name' => 'Dhaka Main', 'address' => 'Gulshan', 'status' => 'active']);
        $category = Category::create(['name' => 'Beverages', 'slug' => 'beverages']);
        $product = Product::create([
            'name' => 'Sparkling Water 500ml',
            'sku' => 'BEV-500',
            'barcode' => '8901112223334',
            'category_id' => $category->id,
            'cost_price' => 20,
            'selling_price' => 35,
            'reorder_point' => 10,
            'status' => 'active',
        ]);

        Inventory::create([
            'branch_id' => $branch->id,
            'product_id' => $product->id,
            'quantity_available' => 50,
            'quantity_reserved' => 0,
        ]);

        $cashier = $this->createUserWithRole('cashier', $branch->id);

        $response = $this->actingAs($cashier)->postJson('/api/intellishop/pos/sales', [
            'branch_id' => $branch->id,
            'payment_method' => 'cash',
            'discount_amount' => 5,
            'items' => [
                ['barcode' => '8901112223334', 'quantity' => 3],
            ],
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.sale.subtotal', 105)
            ->assertJsonPath('data.sale.discount_amount', 5)
            ->assertJsonPath('data.sale.total_amount', 100)
            ->assertJsonPath('data.items.0.stock_before', 50)
            ->assertJsonPath('data.items.0.stock_after', 47);

        $this->assertDatabaseHas('sales', [
            'branch_id' => $branch->id,
            'customer_id' => null,
            'total_amount' => 100.0,
            'status' => 'completed',
        ]);

        $this->assertDatabaseHas('inventory', [
            'branch_id' => $branch->id,
            'product_id' => $product->id,
            'quantity_available' => 47,
        ]);

        $this->assertDatabaseHas('inventory_transactions', [
            'branch_id' => $branch->id,
            'product_id' => $product->id,
            'transaction_type' => 'sale',
            'quantity' => -3,
            'quantity_before' => 50,
            'quantity_after' => 47,
        ]);
    }

    public function test_external_pos_machine_can_ingest_sale_using_pos_token_header(): void
    {
        $branch = Branch::create(['name' => 'Dhaka Main', 'address' => 'Gulshan', 'status' => 'active']);
        $category = Category::create(['name' => 'Snacks', 'slug' => 'snacks']);
        $product = Product::create([
            'name' => 'Salted Peanuts',
            'sku' => 'SNK-009',
            'barcode' => '8909998887776',
            'category_id' => $category->id,
            'cost_price' => 40,
            'selling_price' => 60,
            'reorder_point' => 10,
            'status' => 'active',
        ]);

        Inventory::create([
            'branch_id' => $branch->id,
            'product_id' => $product->id,
            'quantity_available' => 20,
            'quantity_reserved' => 0,
        ]);

        $token = trim((string) env('POS_API_TOKEN', ''))
            ?: trim((string) env('ANALYTICS_SERVICE_TOKEN', ''))
            ?: 'intellishop-pos-dev-token';

        $response = $this->withHeaders(['X-POS-TOKEN' => $token])
            ->postJson('/api/intellishop/pos/sales', [
                'branch_id' => $branch->id,
                'payment_method' => 'card',
                'items' => [
                    ['sku' => 'SNK-009', 'quantity' => 2],
                ],
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.sale.total_amount', 120)
            ->assertJsonPath('data.items.0.stock_after', 18);
    }

    public function test_insufficient_stock_rejects_sale_and_rolls_back_transaction(): void
    {
        $branch = Branch::create(['name' => 'Dhaka Main', 'address' => 'Gulshan', 'status' => 'active']);
        $category = Category::create(['name' => 'Dairy', 'slug' => 'dairy']);
        $product = Product::create([
            'name' => 'Butter 200g',
            'sku' => 'DRY-200',
            'category_id' => $category->id,
            'cost_price' => 180,
            'selling_price' => 220,
            'reorder_point' => 5,
            'status' => 'active',
        ]);

        Inventory::create([
            'branch_id' => $branch->id,
            'product_id' => $product->id,
            'quantity_available' => 2,
            'quantity_reserved' => 0,
        ]);

        $cashier = $this->createUserWithRole('cashier', $branch->id);

        $this->actingAs($cashier)->postJson('/api/intellishop/pos/sales', [
            'branch_id' => $branch->id,
            'items' => [
                ['product_id' => $product->id, 'quantity' => 5],
            ],
        ])->assertStatus(422);

        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseHas('inventory', [
            'branch_id' => $branch->id,
            'product_id' => $product->id,
            'quantity_available' => 2,
        ]);
    }

    public function test_virtual_pos_simulator_page_renders_for_cashier(): void
    {
        $branch = Branch::create(['name' => 'Dhaka Main', 'address' => 'Gulshan', 'status' => 'active']);
        $cashier = $this->createUserWithRole('cashier', $branch->id);

        $this->actingAs($cashier)
            ->get('/pos')
            ->assertOk()
            ->assertSee('POS Terminal');
    }
}
