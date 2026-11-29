<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserProfileAndManagementTest extends TestCase
{
    use RefreshDatabase;

    private function createUserWithRole(string $roleName, ?int $branchId = null, string $password = 'password123'): User
    {
        $role = Role::firstOrCreate(['name' => $roleName]);

        return User::factory()->create([
            'role_id' => $role->id,
            'branch_id' => $branchId,
            'password' => Hash::make($password),
            'status' => 'active',
        ]);
    }

    public function test_authenticated_user_can_view_and_update_profile_and_password(): void
    {
        $branch = Branch::create(['name' => 'Dhaka Main', 'address' => 'Gulshan', 'status' => 'active']);
        $cashier = $this->createUserWithRole('cashier', $branch->id, 'oldpass123');

        $this->actingAs($cashier)
            ->get('/profile')
            ->assertOk()
            ->assertSee($cashier->name)
            ->assertSee('Role Access');

        $this->actingAs($cashier)
            ->put('/profile', [
                'name' => 'Updated Cashier Name',
                'phone' => '+8801711000000',
            ])
            ->assertRedirect(route('profile.show'));

        $this->assertDatabaseHas('users', [
            'id' => $cashier->id,
            'name' => 'Updated Cashier Name',
            'phone' => '+8801711000000',
        ]);

        // Wrong current password is rejected
        $this->actingAs($cashier)
            ->put('/profile/password', [
                'current_password' => 'wrongpass',
                'password' => 'newpass123',
                'password_confirmation' => 'newpass123',
            ])
            ->assertSessionHasErrors('current_password');

        // Correct current password updates hash
        $this->actingAs($cashier)
            ->put('/profile/password', [
                'current_password' => 'oldpass123',
                'password' => 'newpass123',
                'password_confirmation' => 'newpass123',
            ])
            ->assertRedirect(route('profile.show'));

        $this->assertTrue(Hash::check('newpass123', $cashier->fresh()->password));
    }

    public function test_non_admin_cannot_access_user_management(): void
    {
        $branch = Branch::create(['name' => 'Dhaka Main', 'address' => 'Gulshan', 'status' => 'active']);
        $cashier = $this->createUserWithRole('cashier', $branch->id);
        $manager = $this->createUserWithRole('branch-manager', $branch->id);

        $this->actingAs($cashier)->get('/users')->assertStatus(403);
        $this->actingAs($manager)->get('/users')->assertStatus(403);
    }

    public function test_admin_can_create_edit_and_toggle_users_dynamically(): void
    {
        $branch = Branch::create(['name' => 'Dhaka Main', 'address' => 'Gulshan', 'status' => 'active']);
        $admin = $this->createUserWithRole('admin', $branch->id);
        $cashierRole = Role::firstOrCreate(['name' => 'cashier']);
        $purchaseRole = Role::firstOrCreate(['name' => 'purchase-manager']);

        $this->actingAs($admin)->get('/users')->assertOk()->assertSee('User Management');

        // Create new user
        $this->actingAs($admin)->post('/users', [
            'name' => 'Rahim Uddin',
            'email' => 'rahim@intellishop.test',
            'phone' => '01712345678',
            'password' => 'secret1234',
            'role_id' => $cashierRole->id,
            'branch_id' => $branch->id,
            'status' => 'active',
        ])->assertRedirect(route('users.index'));

        $created = User::where('email', 'rahim@intellishop.test')->firstOrFail();
        $this->assertEquals($cashierRole->id, $created->role_id);

        // Edit user role
        $this->actingAs($admin)->put("/users/{$created->id}", [
            'name' => 'Rahim Uddin Senior',
            'email' => 'rahim@intellishop.test',
            'phone' => '01712345678',
            'role_id' => $purchaseRole->id,
            'branch_id' => $branch->id,
            'status' => 'active',
        ])->assertRedirect(route('users.index'));

        $this->assertEquals($purchaseRole->id, $created->fresh()->role_id);

        // Toggle user status -> inactive
        $this->actingAs($admin)
            ->postJson("/users/{$created->id}/toggle-status")
            ->assertOk()
            ->assertJsonPath('status', 'inactive');

        // Admin cannot deactivate self
        $this->actingAs($admin)
            ->postJson("/users/{$admin->id}/toggle-status")
            ->assertStatus(422);
    }
}
