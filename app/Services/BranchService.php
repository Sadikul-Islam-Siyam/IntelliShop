<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

class BranchService
{
    /**
     * Paginate branches scoped to the acting user's visibility.
     *
     * @param  array<string, mixed>  $filters
     */
    public function paginate(User $actor, array $filters = [], int $perPage = 20): LengthAwarePaginator
    {
        $query = Branch::query()->with('manager:id,name,email')->orderBy('name');

        if (!$actor->isSuperAdmin()) {
            $query->whereKey($actor->branch_id);
        }

        if ($search = trim((string) ($filters['search'] ?? ''))) {
            $query->where('name', 'like', "%{$search}%");
        }

        if (!empty($filters['status'])) {
            $query->where('status', (string) $filters['status']);
        }

        return $query->paginate(min(max($perPage, 1), 100));
    }

    /**
     * Ensure the acting user is authorized to view a specific branch.
     */
    public function authorizeView(User $actor, Branch $branch): void
    {
        abort_unless(
            $actor->isSuperAdmin() || (int) $actor->branch_id === (int) $branch->id,
            Response::HTTP_FORBIDDEN
        );
    }

    /**
     * Create a new branch and log the audit event.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, ?int $actorId = null): Branch
    {
        $branch = Branch::create($data);

        AuditLogger::log(
            $actorId,
            'branches.create',
            'branches',
            $branch->id,
            $branch->only(['name', 'manager_id'])
        );

        return $branch->load('manager:id,name,email');
    }

    /**
     * Update an existing branch and log the audit event.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Branch $branch, array $data, ?int $actorId = null): Branch
    {
        $branch->fill($data)->save();

        AuditLogger::log(
            $actorId,
            'branches.update',
            'branches',
            $branch->id,
            $data
        );

        return $branch->fresh(['manager:id,name,email']);
    }

    /**
     * Deactivate (soft-disable) a branch.
     */
    public function deactivate(Branch $branch, User $actor): Branch
    {
        abort_unless($actor->isSuperAdmin(), Response::HTTP_FORBIDDEN);

        $branch->update(['status' => 'inactive']);

        AuditLogger::log(
            $actor->id,
            'branches.deactivate',
            'branches',
            $branch->id,
            ['status' => 'inactive']
        );

        return $branch->fresh(['manager:id,name,email']);
    }

    /**
     * Retrieve eligible branch managers for form dropdowns.
     */
    public function managers(): Collection
    {
        $roleId = Role::query()->where('name', Role::BRANCH_MANAGER)->value('id');

        return User::query()
            ->where('role_id', $roleId)
            ->orderBy('name')
            ->get(['id', 'name', 'email']);
    }
}
