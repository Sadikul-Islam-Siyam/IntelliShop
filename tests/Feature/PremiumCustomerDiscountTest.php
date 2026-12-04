<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PremiumCustomerDiscountTest extends TestCase
{
    use RefreshDatabase;

    private function createCashierAndBranch(): array
    {
        $branch = Branch::create([
            'name' => 'Dhanmondi Branch',
            'address' => 'Road 27',
            'status' => 'active',
        ]);

        $role = Role::firstOrCreate(
            ['name' => Role::CASHIER],
            ['description' => 'POS Cashier']
        );

        $cashier = User::create([
            'name' => 'POS Cashier',
            'email' => 'cashier-' . uniqid() . '@intellishop.test',
            'password' => Hash::make('secret1234'),
            'role_id' => $role->id,
            'branch_id' => $branch->id,
            'status' => 'active',
        ]);

        return [$cashier, $branch];
    }

    public function test_cashier_can_enroll_customer_as_premium_and_sale_applies_10_percent_discount(): void
    {
        [$cashier, $branch] = $this->createCashierAndBranch();

        $customer = Customer::create([
            'name' => 'Rahim Uddin',
            'phone' => '01711000111',
            'email' => 'rahim@example.com',
            'segment' => 'regular',
            'loyalty_points' => 10,
        ]);

        $product = Product::create([
            'name' => 'Premium Tea 500g',
            'sku' => 'SKU-TEA-500',
            'barcode' => '8941111222233',
            'cost_price' => 400,
            'selling_price' => 500,
            'status' => 'active',
        ]);

        Inventory::create([
            'product_id' => $product->id,
            'branch_id' => $branch->id,
            'quantity_available' => 50,
            'quantity_reserved' => 0,
        ]);

        // Plans endpoint returns 10% special discount
        $this->actingAs($cashier)
            ->getJson('/api/intellishop/pos/premium/plans')
            ->assertOk()
            ->assertJsonPath('data.discount_pct', 10);

        // Reject zero/negative membership fee
        $this->actingAs($cashier)
            ->postJson("/api/intellishop/pos/customers/{$customer->id}/premium", [
                'duration_days' => 30,
                'fee_paid' => 0,
            ])
            ->assertStatus(422);

        // Cashier collects ৳500 for 30 days and registers customer as Premium
        $enrollRes = $this->actingAs($cashier)
            ->postJson("/api/intellishop/pos/customers/{$customer->id}/premium", [
                'plan_code' => 'monthly',
                'duration_days' => 30,
                'fee_paid' => 500,
                'payment_method' => 'cash',
                'branch_id' => $branch->id,
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.is_active_premium', true)
            ->assertJsonPath('data.premium_discount_pct', 10)
            ->assertJsonPath('membership.fee_paid', 500)
            ->assertJsonPath('membership.duration_days', 30);

        $firstExpiry = $customer->fresh()->premium_expires_at;
        $this->assertNotNull($firstExpiry);

        // Renewal extends from existing expiry date without losing remaining days
        $this->actingAs($cashier)
            ->postJson("/api/intellishop/pos/customers/{$customer->id}/premium", [
                'plan_code' => 'monthly',
                'duration_days' => 30,
                'fee_paid' => 500,
                'payment_method' => 'card',
                'branch_id' => $branch->id,
            ])
            ->assertStatus(201);

        $this->assertEquals(
            $firstExpiry->copy()->addDays(30)->toDateString(),
            $customer->fresh()->premium_expires_at->toDateString()
        );
        $this->assertDatabaseCount('customer_memberships', 2);

        // POS sale of 2 × ৳500 = ৳1000 automatically grants 10% (৳100) Premium discount -> net ৳900
        $saleRes = $this->actingAs($cashier)
            ->postJson('/api/intellishop/pos/sales', [
                'branch_id' => $branch->id,
                'customer_id' => $customer->id,
                'payment_method' => 'cash',
                'discount_amount' => 0,
                'items' => [
                    ['product_id' => $product->id, 'quantity' => 2],
                ],
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.sale.subtotal', 1000)
            ->assertJsonPath('data.sale.customer_is_premium', true)
            ->assertJsonPath('data.sale.premium_discount_pct', 10)
            ->assertJsonPath('data.sale.premium_discount_amount', 100)
            ->assertJsonPath('data.sale.discount_amount', 100)
            ->assertJsonPath('data.sale.total_amount', 900);
    }

    public function test_expired_premium_customer_does_not_receive_special_discount_and_new_customer_can_enroll_in_one_step(): void
    {
        [$cashier, $branch] = $this->createCashierAndBranch();

        $expiredCustomer = Customer::create([
            'name' => 'Expired Member',
            'phone' => '01722000222',
            'segment' => 'Premium',
            'loyalty_points' => 0,
            'is_premium' => true,
            'premium_started_at' => now()->subDays(40),
            'premium_expires_at' => now()->subDays(10),
        ]);

        $product = Product::create([
            'name' => 'Olive Oil 1L',
            'sku' => 'SKU-OIL-1L',
            'cost_price' => 700,
            'selling_price' => 1000,
            'status' => 'active',
        ]);

        Inventory::create([
            'product_id' => $product->id,
            'branch_id' => $branch->id,
            'quantity_available' => 20,
            'quantity_reserved' => 0,
        ]);

        // Expired member pays full price (৳1000), 0% premium discount
        $this->actingAs($cashier)
            ->postJson('/api/intellishop/pos/sales', [
                'branch_id' => $branch->id,
                'customer_id' => $expiredCustomer->id,
                'payment_method' => 'cash',
                'items' => [
                    ['product_id' => $product->id, 'quantity' => 1],
                ],
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.sale.customer_is_premium', false)
            ->assertJsonPath('data.sale.premium_discount_amount', 0)
            ->assertJsonPath('data.sale.total_amount', 1000);

        // One-step new customer + Premium enrollment from POS counter
        $newCustomerId = $this->actingAs($cashier)
            ->postJson('/api/intellishop/pos/customers', [
                'name' => 'Nadia Karim',
                'phone' => '01811000999',
                'email' => 'nadia@example.com',
                'enroll_premium' => true,
                'duration_days' => 90,
                'fee_paid' => 1200,
                'payment_method' => 'mobile_banking',
                'branch_id' => $branch->id,
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.is_active_premium', true)
            ->assertJsonPath('data.premium_discount_pct', 10)
            ->json('data.id');

        // Immediately gets 10% off on checkout (৳1000 -> ৳900)
        $this->actingAs($cashier)
            ->postJson('/api/intellishop/pos/sales', [
                'branch_id' => $branch->id,
                'customer_id' => $newCustomerId,
                'payment_method' => 'card',
                'items' => [
                    ['product_id' => $product->id, 'quantity' => 1],
                ],
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.sale.customer_is_premium', true)
            ->assertJsonPath('data.sale.premium_discount_amount', 100)
            ->assertJsonPath('data.sale.total_amount', 900);
    }
}
