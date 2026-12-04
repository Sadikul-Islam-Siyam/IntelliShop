<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

class CustomerService
{
    /**
     * Paginate customers with search and segment filters.
     *
     * @param  array<string, mixed>  $filters
     */
    public function paginate(array $filters = [], int $perPage = 20): LengthAwarePaginator
    {
        $query = Customer::query()->orderBy('name');

        if ($search = trim((string) ($filters['search'] ?? ''))) {
            $query->where(fn ($q) => $q->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")
                ->orWhere('phone', 'like', "%{$search}%"));
        }

        if (!empty($filters['segment'])) {
            $query->where('segment', (string) $filters['segment']);
        }

        return $query->paginate(min(max($perPage, 1), 100));
    }

    /**
     * Return distinct non-null customer segments.
     */
    public function distinctSegments(): Collection
    {
        return Customer::query()
            ->whereNotNull('segment')
            ->distinct()
            ->orderBy('segment')
            ->pluck('segment');
    }

    /**
     * Create a new customer and log the audit entry.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, ?int $actorId = null): Customer
    {
        $customer = Customer::create($data);

        AuditLogger::log(
            $actorId,
            'customers.create',
            'customers',
            $customer->id,
            $customer->only(['name', 'email', 'segment'])
        );

        return $customer;
    }

    /**
     * Update an existing customer and log the audit entry.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Customer $customer, array $data, ?int $actorId = null): Customer
    {
        $customer->fill($data)->save();

        AuditLogger::log(
            $actorId,
            'customers.update',
            'customers',
            $customer->id,
            $data
        );

        return $customer->fresh();
    }

    /**
     * Delete a customer while preserving historical sales links (SET NULL).
     */
    public function delete(Customer $customer, User $actor): int
    {
        abort_unless($actor->hasPermission('customers.manage'), Response::HTTP_FORBIDDEN);

        $customerId = (int) $customer->id;

        AuditLogger::log(
            $actor->id,
            'customers.delete',
            'customers',
            $customerId,
            $customer->only(['name', 'email', 'segment'])
        );

        $customer->delete();

        return $customerId;
    }

    /**
     * Fetch a customer's purchase history and summary statistics (#29).
     *
     * @param  array<string, mixed>  $filters
     * @return array{sales: Collection<int, Sale>, formatted_sales: array<int, array<string, mixed>>, summary: array<string, mixed>}
     */
    public function purchaseHistory(
        Customer $customer,
        array $filters = [],
        ?User $actor = null,
        ?string $ip = null,
        bool $audit = false
    ): array {
        $query = Sale::query()
            ->with(['items.product', 'branch', 'cashier'])
            ->where('customer_id', $customer->id)
            ->orderByDesc('sale_date')
            ->orderByDesc('id');

        if (!empty($filters['status'])) {
            $query->where('status', (string) $filters['status']);
        }

        if (!empty($filters['branch_id'])) {
            $query->where('branch_id', (int) $filters['branch_id']);
        }

        $sales = $query->get();

        $formattedSales = $sales->map(function (Sale $sale): array {
            return [
                'id' => $sale->id,
                'invoice_no' => $sale->invoice_no,
                'customer_id' => $sale->customer_id,
                'branch_id' => $sale->branch_id,
                'branch_name' => $sale->branch?->name,
                'cashier_id' => $sale->cashier_id,
                'cashier_name' => $sale->cashier?->name,
                'sale_date' => $sale->sale_date?->toIso8601String(),
                'subtotal' => (float) $sale->subtotal,
                'discount_amount' => (float) $sale->discount_amount,
                'tax_amount' => (float) $sale->tax_amount,
                'total_amount' => (float) $sale->total_amount,
                'payment_method' => $sale->payment_method,
                'status' => $sale->status,
                'items_count' => (int) $sale->items->sum('quantity'),
                'items' => $sale->items->map(function ($item): array {
                    return [
                        'id' => $item->id,
                        'product_id' => $item->product_id,
                        'product_name' => $item->product?->name ?? 'Unknown Product',
                        'sku' => $item->product?->sku,
                        'quantity' => (int) $item->quantity,
                        'unit_price' => (float) $item->unit_price,
                        'discount' => (float) ($item->discount ?? 0.0),
                        'subtotal' => (float) $item->subtotal,
                    ];
                })->values()->all(),
            ];
        })->values()->all();

        if ($audit) {
            AuditLogger::log(
                $actor?->id,
                'customers.history.view',
                'customers',
                $customer->id,
                ['sales_count' => count($formattedSales)],
                $ip
            );
        }

        $completedSales = $sales->where('status', 'completed');

        $summary = [
            'customer_id' => $customer->id,
            'total_orders' => count($formattedSales),
            'completed_orders' => $completedSales->count(),
            'total_spent' => round((float) $completedSales->sum('total_amount'), 2),
            'total_items' => (int) $completedSales->sum(fn (Sale $s) => $s->items->sum('quantity')),
            'all_orders_spent' => round((float) $sales->sum('total_amount'), 2),
            'all_orders_items' => (int) $sales->sum(fn (Sale $s) => $s->items->sum('quantity')),
        ];

        return [
            'sales' => $sales,
            'formatted_sales' => $formattedSales,
            'summary' => $summary,
        ];
    }
}
