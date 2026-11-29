<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use App\Services\UserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class UserController extends Controller
{
    public function __construct(
        protected UserService $userService
    ) {}

    public function index(Request $request): View
    {
        $filters = $request->only(['search', 'role_id', 'branch_id', 'status']);
        $users = $this->userService->list(array_merge($filters, ['per_page' => 20]))->withQueryString();
        $roles = Role::query()->orderBy('name')->get();
        $branches = Branch::query()->where('status', 'active')->orderBy('name')->get();
        $branchMap = $branches->pluck('name', 'id');

        return view('users.index', [
            'user' => $request->user(),
            'users' => $users,
            'roles' => $roles,
            'branches' => $branches,
            'branchMap' => $branchMap,
            'filters' => $filters,
        ]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:100', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:20'],
            'password' => ['required', 'string', 'min:8'],
            'role_id' => ['required', 'integer', 'exists:roles,id'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'status' => ['required', 'string', 'in:active,inactive'],
        ]);

        $created = $this->userService->create($validated, $request->user()?->id);

        if ($request->wantsJson()) {
            return response()->json([
                'message' => "User {$created->name} created.",
                'data' => $created,
            ], 201);
        }

        return redirect()->route('users.index')->with('success', "User {$created->name} created successfully.");
    }

    public function update(Request $request, User $managedUser): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:100', 'unique:users,email,' . $managedUser->id],
            'phone' => ['nullable', 'string', 'max:20'],
            'password' => ['nullable', 'string', 'min:8'],
            'role_id' => ['required', 'integer', 'exists:roles,id'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'status' => ['required', 'string', 'in:active,inactive'],
        ]);

        // Prevent admin from deactivating their own account
        if ($managedUser->id === $request->user()?->id && $validated['status'] === 'inactive') {
            $msg = 'You cannot deactivate your own account.';
            if ($request->wantsJson()) {
                return response()->json(['message' => $msg], 422);
            }
            return redirect()->route('users.index')->withErrors(['status' => $msg]);
        }

        $updated = $this->userService->update($managedUser, $validated, $request->user()?->id);

        if ($request->wantsJson()) {
            return response()->json([
                'message' => "User {$updated->name} updated.",
                'data' => $updated,
            ]);
        }

        return redirect()->route('users.index')->with('success', "User {$updated->name} updated successfully.");
    }

    public function toggleStatus(Request $request, User $managedUser): RedirectResponse|JsonResponse
    {
        if ($managedUser->id === $request->user()?->id) {
            $msg = 'You cannot deactivate your own account.';
            if ($request->wantsJson()) {
                return response()->json(['message' => $msg], 422);
            }
            return redirect()->route('users.index')->withErrors(['status' => $msg]);
        }

        $nextStatus = $managedUser->status === 'active' ? 'inactive' : 'active';
        $updated = $this->userService->update($managedUser, ['status' => $nextStatus], $request->user()?->id);

        $msg = "User {$updated->name} marked as {$nextStatus}.";
        if ($request->wantsJson()) {
            return response()->json(['message' => $msg, 'status' => $nextStatus]);
        }

        return redirect()->route('users.index')->with('success', $msg);
    }
}
