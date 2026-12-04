<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\User;
use App\Support\NavigationBuilder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class ProfileService
{
    /**
     * Load profile context for the authenticated user.
     *
     * @return array{user: User, branch: Branch|null, navGroups: array<int, mixed>, permissions: array<int, string>}
     */
    public function getProfile(User $user): array
    {
        $user->loadMissing('role');

        $branch = $user->branch_id
            ? Branch::query()->find($user->branch_id, ['id', 'name', 'address'])
            : null;

        return [
            'user' => $user,
            'branch' => $branch,
            'navGroups' => NavigationBuilder::sidebarGroups($user),
            'permissions' => $user->getPermissions(),
        ];
    }

    /**
     * Update the authenticated user's name and phone.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateProfile(User $user, array $data, ?string $ip = null): User
    {
        $user->update([
            'name' => $data['name'],
            'phone' => $data['phone'] ?? null,
        ]);

        AuditLogger::log(
            $user->id,
            'profile.update',
            'users',
            $user->id,
            ['updated_fields' => ['name', 'phone']],
            $ip
        );

        return $user->fresh(['role']);
    }

    /**
     * Change the authenticated user's password after verifying the current password.
     *
     * @throws ValidationException
     */
    public function updatePassword(User $user, string $currentPassword, string $newPassword, ?string $ip = null): void
    {
        if (!Hash::check($currentPassword, $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['Current password does not match our records.'],
            ]);
        }

        $user->update([
            'password' => Hash::make($newPassword),
        ]);

        // Revoke all other Sanctum Bearer tokens after a password change
        $currentToken = $user->currentAccessToken();
        if ($currentToken instanceof \Laravel\Sanctum\PersonalAccessToken) {
            $user->tokens()->whereKeyNot($currentToken->id)->delete();
        } else {
            $user->tokens()->delete();
        }

        AuditLogger::log(
            $user->id,
            'profile.password_change',
            'users',
            $user->id,
            [],
            $ip
        );
    }
}
