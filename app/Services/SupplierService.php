<?php

namespace App\Services;

use App\Models\Supplier;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;
use Symfony\Component\HttpFoundation\Response;

class SupplierService
{
    /**
     * Paginate suppliers scoped by the acting user's permissions.
     *
     * @param  array<string, mixed>  $filters
     */
    public function paginate(User $actor, array $filters = [], int $perPage = 20): LengthAwarePaginator
    {
        $query = Supplier::query()->orderBy('name');

        if (!$actor->hasPermission('suppliers.manage')) {
            $query->where('status', 'active');
        } elseif (!empty($filters['status'])) {
            $query->where('status', (string) $filters['status']);
        }

        if ($search = trim((string) ($filters['search'] ?? ''))) {
            $query->where(fn ($q) => $q->where('name', 'like', "%{$search}%")
                ->orWhere('contact_person', 'like', "%{$search}%")
                ->orWhere('phone', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%"));
        }

        return $query->paginate(min(max($perPage, 1), 100));
    }

    /**
     * Ensure the acting user can view the specified supplier.
     */
    public function authorizeView(User $actor, Supplier $supplier): void
    {
        abort_unless(
            $actor->hasPermission('suppliers.manage') || $supplier->status === 'active',
            Response::HTTP_NOT_FOUND
        );
    }

    /**
     * Create a new supplier and log the audit entry.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, ?int $actorId = null): Supplier
    {
        $supplier = Supplier::create($data);

        AuditLogger::log(
            $actorId,
            'suppliers.create',
            'suppliers',
            $supplier->id,
            $supplier->only(['name', 'email'])
        );

        return $supplier;
    }

    /**
     * Update an existing supplier and log the audit entry.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Supplier $supplier, array $data, ?int $actorId = null): Supplier
    {
        $supplier->fill($data)->save();

        AuditLogger::log(
            $actorId,
            'suppliers.update',
            'suppliers',
            $supplier->id,
            $data
        );

        return $supplier->fresh();
    }

    /**
     * Deactivate (soft-disable) a supplier.
     */
    public function deactivate(Supplier $supplier, User $actor): Supplier
    {
        abort_unless($actor->hasPermission('suppliers.manage'), Response::HTTP_FORBIDDEN);

        $supplier->update(['status' => 'inactive']);

        AuditLogger::log(
            $actor->id,
            'suppliers.deactivate',
            'suppliers',
            $supplier->id,
            ['status' => 'inactive']
        );

        return $supplier->fresh();
    }
}
