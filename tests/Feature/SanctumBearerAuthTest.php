<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SanctumBearerAuthTest extends TestCase
{
    use RefreshDatabase;

    private function createUser(string $roleName = Role::ADMIN, ?Branch $branch = null): User
    {
        $role = Role::firstOrCreate(
            ['name' => $roleName],
            ['description' => $roleName]
        );

        $branch ??= Branch::create([
            'name' => 'HQ Branch',
            'address' => 'Dhaka',
            'status' => 'active',
        ]);

        return User::create([
            'name' => $roleName . ' User',
            'email' => strtolower(str_replace(' ', '-', $roleName)) . '-' . uniqid() . '@intellishop.test',
            'password' => Hash::make('secret1234'),
            'role_id' => $role->id,
            'branch_id' => $branch->id,
            'status' => 'active',
        ]);
    }

    public function test_login_issues_bearer_token_and_stateless_requests_succeed_without_session(): void
    {
        $branch = Branch::create(['name' => 'Banani', 'address' => 'Road 11', 'status' => 'active']);
        $admin = $this->createUser(Role::ADMIN, $branch);
        Product::create([
            'name' => 'Mojo 250 ml',
            'sku' => 'SKU-MOJO-SANCTUM',
            'cost_price' => 18,
            'selling_price' => 25,
            'status' => 'active',
        ]);

        $loginRes = $this->postJson('/api/intellishop/auth/login', [
            'email' => $admin->email,
            'password' => 'secret1234',
            'device_name' => 'iphone-pos',
        ])
            ->assertOk()
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonStructure(['data' => ['token', 'token_type', 'user', 'role', 'permissions']]);

        $token = (string) $loginRes->json('data.token');
        $this->assertNotEmpty($token);
        $this->assertStringContainsString('|ish_', $token);

        // Clear any session state so subsequent requests are strictly stateless Bearer requests
        $this->app['auth']->forgetGuards();
        $this->flushSession();

        $headers = ['Authorization' => "Bearer {$token}"];

        $this->withHeaders($headers)
            ->getJson('/api/intellishop/auth/me')
            ->assertOk()
            ->assertJsonPath('data.user.email', $admin->email);

        $this->withHeaders($headers)
            ->getJson('/api/intellishop/profile')
            ->assertOk()
            ->assertJsonPath('data.branch.name', 'Banani');

        $this->withHeaders($headers)
            ->getJson('/api/intellishop/products?search=Mojo')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);

        $this->withHeaders($headers)
            ->getJson('/api/intellishop/branches')
            ->assertOk();

        // List active tokens
        $tokensRes = $this->withHeaders($headers)
            ->getJson('/api/intellishop/auth/tokens')
            ->assertOk();
        $this->assertCount(1, $tokensRes->json('data'));
        $this->assertSame('iphone-pos', $tokensRes->json('data.0.name'));

        // Logout revokes the current Bearer token
        $this->withHeaders($headers)
            ->postJson('/api/intellishop/auth/logout')
            ->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 0);

        // Reusing revoked token returns 401 UNAUTHENTICATED
        $this->app['auth']->forgetGuards();
        $this->withHeaders($headers)
            ->getJson('/api/intellishop/auth/me')
            ->assertStatus(401)
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');
    }

    public function test_invalid_bearer_token_returns_standardized_401(): void
    {
        $this->withHeaders(['Authorization' => 'Bearer invalid-token-value'])
            ->getJson('/api/intellishop/products')
            ->assertStatus(401)
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');
    }

    public function test_password_change_and_user_deactivation_revoke_bearer_tokens(): void
    {
        $branch = Branch::create(['name' => 'Mirpur', 'address' => 'Section 10', 'status' => 'active']);
        $admin = $this->createUser(Role::ADMIN, $branch);
        $cashier = $this->createUser(Role::CASHIER, $branch);

        // Issue two tokens for admin
        $tokenA = $admin->createToken('device-a')->plainTextToken;
        $tokenB = $admin->createToken('device-b')->plainTextToken;
        $this->assertSame(2, $admin->tokens()->count());

        // Changing password using tokenA revokes tokenB
        $this->withHeaders(['Authorization' => "Bearer {$tokenA}"])
            ->putJson('/api/intellishop/profile/password', [
                'current_password' => 'secret1234',
                'password' => 'newpass1234',
                'password_confirmation' => 'newpass1234',
            ])
            ->assertOk();

        $this->assertSame(1, $admin->tokens()->count());

        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => "Bearer {$tokenB}"])
            ->getJson('/api/intellishop/profile')
            ->assertStatus(401);

        // Admin revokes remaining token via token management endpoint
        $remainingId = (int) $admin->tokens()->first()->id;
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => "Bearer {$tokenA}"])
            ->deleteJson("/api/intellishop/auth/tokens/{$remainingId}")
            ->assertOk();
        $this->assertSame(0, $admin->tokens()->count());

        // Issue token for cashier, then deactivate cashier -> token immediately revoked
        $cashierToken = $cashier->createToken('pos-tablet')->plainTextToken;
        $this->assertSame(1, $cashier->tokens()->count());

        $adminFreshToken = $admin->createToken('admin-cli')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => "Bearer {$adminFreshToken}"])
            ->postJson("/api/intellishop/users/{$cashier->id}/toggle-status")
            ->assertOk()
            ->assertJsonPath('data.status', 'inactive');

        $this->assertSame(0, $cashier->tokens()->count());

        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => "Bearer {$cashierToken}"])
            ->getJson('/api/intellishop/pos/products')
            ->assertStatus(401);
    }

    public function test_users_api_requires_admin_and_public_register_cannot_escalate_to_admin(): void
    {
        $branch = Branch::create(['name' => 'Motijheel', 'address' => 'C/A', 'status' => 'active']);
        $admin = $this->createUser(Role::ADMIN, $branch);
        $cashier = $this->createUser(Role::CASHIER, $branch);

        // Cashier cannot access /api/intellishop/users CRUD
        $cashierToken = $cashier->createToken('cashier-app')->plainTextToken;
        $this->withHeaders(['Authorization' => "Bearer {$cashierToken}"])
            ->getJson('/api/intellishop/users')
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'FORBIDDEN');

        // Public self-registration cannot assign Admin role_id
        $regRes = $this->postJson('/api/intellishop/auth/register', [
            'name' => 'Self Registered',
            'email' => 'attacker-' . uniqid() . '@intellishop.test',
            'password' => 'secret1234',
            'password_confirmation' => 'secret1234',
            'role_id' => $admin->role_id,
        ])
            ->assertStatus(201);

        $this->assertNull($regRes->json('data.role'));
        $selfToken = (string) $regRes->json('data.token');
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => "Bearer {$selfToken}"])
            ->getJson('/api/intellishop/users')
            ->assertStatus(403);

        // Admin cannot self-deactivate via DELETE /api/intellishop/users/{id}
        $adminToken = $admin->createToken('admin-app')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => "Bearer {$adminToken}"])
            ->deleteJson("/api/intellishop/users/{$admin->id}")
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');
    }
}
