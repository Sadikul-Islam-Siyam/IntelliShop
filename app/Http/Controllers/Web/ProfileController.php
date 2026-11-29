<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Services\AuditLogger;
use App\Support\NavigationBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function show(Request $request): View
    {
        $user = $request->user();
        $user->loadMissing('role');
        $branch = $user->branch_id ? Branch::query()->find($user->branch_id, ['id', 'name', 'address']) : null;
        $navGroups = NavigationBuilder::sidebarGroups($user);
        $permissions = $user->getPermissions();

        return view('profile.index', [
            'user' => $user,
            'branch' => $branch,
            'navGroups' => $navGroups,
            'permissions' => $permissions,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:20'],
        ]);

        $user->update([
            'name' => $validated['name'],
            'phone' => $validated['phone'] ?? null,
        ]);

        AuditLogger::log(
            $user->id,
            'profile.update',
            'users',
            $user->id,
            ['updated_fields' => ['name', 'phone']],
            $request->ip()
        );

        return redirect()->route('profile.show')->with('success', 'Profile updated successfully.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        if (!Hash::check($validated['current_password'], $user->password)) {
            return redirect()->route('profile.show')
                ->withErrors(['current_password' => 'Current password does not match our records.']);
        }

        $user->update([
            'password' => Hash::make($validated['password']),
        ]);

        AuditLogger::log(
            $user->id,
            'profile.password_change',
            'users',
            $user->id,
            [],
            $request->ip()
        );

        return redirect()->route('profile.show')->with('success', 'Password changed successfully.');
    }
}
