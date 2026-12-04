<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Category;
use App\Models\Product;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class HybridRestServiceArchitectureTest extends TestCase
{
    use RefreshDatabase;

    private function createAdminUser(?Branch $branch = null): User
    {
        $role = Role::firstOrCreate(
            ['name' => Role::ADMIN],
            ['description' => 'Administrator']
        );

        $branch ??= Branch::create([
            'name' => 'HQ Branch',
            'address' => 'Dhaka',
            'status' => 'active',
        ]);

        return User::create([
            'name' => 'Admin User',
            'email' => 'admin-' . uniqid() . '@intellishop.test',
            'password' => Hash::make('secret1234'),
            'role_id' => $role->id,
            'branch_id' => $branch->id,
            'status' => 'active',
        ]);
    }

    public function test_profile_rest_endpoints_share_profile_service(): void
    {
        $admin = $this->createAdminUser();

        $this->actingAs($admin)
            ->getJson('/api/intellishop')
            ->assertOk()
            ->assertJsonPath('data.prefix', '/api/intellishop');

        $this->actingAs($admin)
            ->getJson('/api/v1/profile')
            ->assertNotFound();

        $this->actingAs($admin)
            ->getJson('/api/intellishop/profile')
            ->assertOk()
            ->assertJsonPath('data.user.email', $admin->email)
            ->assertJsonPath('data.branch.name', 'HQ Branch');

        $this->actingAs($admin)
            ->putJson('/api/intellishop/profile', [
                'name' => 'Updated Admin Name',
                'phone' => '01700000001',
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Updated Admin Name')
            ->assertJsonPath('data.phone', '01700000001');

        // Wrong current password returns standardized 422 validation error
        $this->actingAs($admin)
            ->putJson('/api/intellishop/profile/password', [
                'current_password' => 'wrong-pass',
                'password' => 'newpass1234',
                'password_confirmation' => 'newpass1234',
            ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');

        // Valid current password updates hash
        $this->actingAs($admin)
            ->putJson('/api/intellishop/profile/password', [
                'current_password' => 'secret1234',
                'password' => 'newpass1234',
                'password_confirmation' => 'newpass1234',
            ])
            ->assertOk();

        $this->assertTrue(Hash::check('newpass1234', $admin->fresh()->password));
    }

    public function test_products_and_inventory_rest_crud_and_ledger_adjustment(): void
    {
        $branch = Branch::create(['name' => 'Dhanmondi', 'address' => 'Road 27', 'status' => 'active']);
        $admin = $this->createAdminUser($branch);
        $category = Category::create(['name' => 'Beverages']);
        $unit = Unit::create(['name' => 'Bottle', 'abbreviation' => 'btl']);

        // Create product via REST API
        $created = $this->actingAs($admin)
            ->postJson('/api/intellishop/products', [
                'name' => 'Mojo 500 ml',
                'sku' => 'SKU-MOJO-500',
                'barcode' => '8941100500500',
                'category_id' => $category->id,
                'unit_id' => $unit->id,
                'cost_price' => 28.5,
                'selling_price' => 35.0,
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.sku', 'SKU-MOJO-500')
            ->json('data');

        $productId = $created['id'];

        // Index + search + show + update
        $this->actingAs($admin)
            ->getJson('/api/intellishop/products?search=Mojo')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);

        $this->actingAs($admin)
            ->getJson("/api/intellishop/products/{$productId}")
            ->assertOk()
            ->assertJsonPath('data.barcode', '8941100500500');

        $this->actingAs($admin)
            ->patchJson("/api/intellishop/products/{$productId}", [
                'selling_price' => 40.0,
            ])
            ->assertOk()
            ->assertJsonPath('data.selling_price', 40);

        // Inventory adjust + list
        $this->actingAs($admin)
            ->postJson('/api/intellishop/inventory/adjust', [
                'product_id' => $productId,
                'branch_id' => $branch->id,
                'signed_quantity' => 50,
                'type' => 'stock_in',
                'reason' => 'Initial API stock intake',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.signed_quantity', 50);

        $this->actingAs($admin)
            ->getJson("/api/intellishop/inventory?branch_id={$branch->id}&product_id={$productId}")
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.quantity_available', 50);

        // Soft deactivate product
        $this->actingAs($admin)
            ->deleteJson("/api/intellishop/products/{$productId}")
            ->assertOk()
            ->assertJsonPath('data.status', 'inactive');
    }

    public function test_user_toggle_status_and_reorder_approve_and_po_status_rest_endpoints(): void
    {
        $branch = Branch::create(['name' => 'Gulshan', 'address' => 'Circle 1', 'status' => 'active']);
        $admin = $this->createAdminUser($branch);
        $cashierRole = Role::firstOrCreate(['name' => Role::CASHIER], ['description' => 'Cashier']);
        $cashier = User::create([
            'name' => 'Cashier One',
            'email' => 'cashier-' . uniqid() . '@intellishop.test',
            'password' => Hash::make('secret1234'),
            'role_id' => $cashierRole->id,
            'branch_id' => $branch->id,
            'status' => 'active',
        ]);

        // Admin cannot deactivate self
        $this->actingAs($admin)
            ->postJson("/api/intellishop/users/{$admin->id}/toggle-status")
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');

        // Admin toggles cashier status
        $this->actingAs($admin)
            ->postJson("/api/intellishop/users/{$cashier->id}/toggle-status")
            ->assertOk()
            ->assertJsonPath('data.status', 'inactive');

        // Reorder approve via REST API creates auto-generated PO
        $supplier = Supplier::create(['name' => 'Acme Supply', 'status' => 'active']);
        $product = Product::create([
            'name' => 'Rice 5kg',
            'sku' => 'SKU-RICE-5K',
            'cost_price' => 350,
            'selling_price' => 420,
            'status' => 'active',
        ]);

        $poId = $this->actingAs($admin)
            ->postJson('/api/intellishop/reorder/approve', [
                'product_id' => $product->id,
                'branch_id' => $branch->id,
                'supplier_id' => $supplier->id,
                'quantity' => 25,
                'unit_price' => 350,
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.is_auto_generated', true)
            ->json('purchase_order_id');

        // Transition PO status via REST status endpoint
        $this->actingAs($admin)
            ->postJson("/api/intellishop/purchase-orders/{$poId}/status", [
                'status' => 'approved',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');
    }

    public function test_promotion_ai_draft_rest_endpoint(): void
    {
        $admin = $this->createAdminUser();

        $this->actingAs($admin)
            ->postJson('/api/intellishop/promotions/ai-draft', [
                'segment' => 'VIP',
                'goal' => 'Weekend beverage offer',
            ])
            ->assertOk()
            ->assertJsonStructure(['data']);
    }

    public function test_api_intellishop_prefix_exposes_all_rest_endpoints(): void
    {
        $branch = Branch::create(['name' => 'Uttara', 'address' => 'Sector 7', 'status' => 'active']);
        $admin = $this->createAdminUser($branch);
        $product = Product::create([
            'name' => 'Mojo 250 ml',
            'sku' => 'SKU-MOJO-250',
            'cost_price' => 18,
            'selling_price' => 25,
            'status' => 'active',
        ]);

        $this->actingAs($admin)
            ->getJson('/api/intellishop')
            ->assertOk()
            ->assertJsonPath('data.prefix', '/api/intellishop');

        $this->actingAs($admin)
            ->getJson('/api/v1/profile')
            ->assertNotFound();

        $this->actingAs($admin)
            ->getJson('/api/intellishop/profile')
            ->assertOk()
            ->assertJsonPath('data.user.email', $admin->email);

        $this->actingAs($admin)
            ->getJson('/api/intellishop/products?search=Mojo')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);

        $this->actingAs($admin)
            ->postJson('/api/intellishop/inventory/adjust', [
                'product_id' => $product->id,
                'branch_id' => $branch->id,
                'signed_quantity' => 30,
                'type' => 'stock_in',
                'reason' => 'Prefix verification intake',
            ])
            ->assertStatus(201);

        $this->actingAs($admin)
            ->getJson("/api/intellishop/inventory?branch_id={$branch->id}&product_id={$product->id}")
            ->assertOk()
            ->assertJsonPath('data.0.quantity_available', 30);

        $this->actingAs($admin)
            ->getJson('/api/intellishop/branches')
            ->assertOk();

        $this->actingAs($admin)
            ->getJson('/api/intellishop/customers')
            ->assertOk();

        $this->actingAs($admin)
            ->getJson('/api/intellishop/suppliers')
            ->assertOk();

        $this->actingAs($admin)
            ->getJson('/api/intellishop/purchase-orders')
            ->assertOk();
    }

    public function test_web_and_api_controllers_have_zero_cross_controller_coupling(): void
    {
        $webFiles = glob(app_path('Http/Controllers/Web/*.php')) ?: [];
        $this->assertNotEmpty($webFiles);

        foreach ($webFiles as $file) {
            $contents = file_get_contents($file);
            $this->assertStringNotContainsString(
                'App\\Http\\Controllers\\Api\\',
                (string) $contents,
                basename($file) . ' should share a Service layer instead of coupling to an API controller.'
            );
        }
    }
}
