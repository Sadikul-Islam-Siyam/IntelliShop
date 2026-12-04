<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Pagination\LengthAwarePaginator;

class ProductService
{
    /**
     * Paginate products with search, barcode, category, brand, and status filters.
     *
     * @param  array<string, mixed>  $filters
     */
    public function paginate(array $filters = [], int $perPage = 20): LengthAwarePaginator
    {
        $query = Product::query()
            ->with(['category:id,name', 'brand:id,name', 'unit:id,name,abbreviation'])
            ->orderBy('name');

        if ($search = trim((string) ($filters['search'] ?? ''))) {
            $query->where(fn ($q) => $q->where('name', 'like', "%{$search}%")
                ->orWhere('sku', 'like', "%{$search}%")
                ->orWhere('barcode', 'like', "%{$search}%"));
        }

        if ($barcode = trim((string) ($filters['barcode'] ?? ''))) {
            $query->where('barcode', $barcode);
        }

        if (!empty($filters['category_id'])) {
            $query->where('category_id', (int) $filters['category_id']);
        }

        if (!empty($filters['brand_id'])) {
            $query->where('brand_id', (int) $filters['brand_id']);
        }

        if (!empty($filters['status'])) {
            $query->where('status', (string) $filters['status']);
        }

        return $query->paginate(min(max($perPage, 1), 100));
    }

    /**
     * Load a product with its catalog relations.
     */
    public function loadDetails(Product $product): Product
    {
        return $product->loadMissing(['category:id,name', 'brand:id,name', 'unit:id,name,abbreviation']);
    }

    /**
     * Create a new product and log the audit entry.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, ?int $actorId = null): Product
    {
        $product = Product::create(array_merge([
            'status' => 'active',
            'min_stock_level' => 10,
            'reorder_point' => 20,
            'reorder_quantity' => 50,
            'is_expiry_tracked' => false,
        ], $data));

        AuditLogger::log(
            $actorId,
            'products.create',
            'products',
            $product->id,
            $product->only(['name', 'sku', 'barcode', 'selling_price'])
        );

        return $this->loadDetails($product);
    }

    /**
     * Update an existing product and log the audit entry.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Product $product, array $data, ?int $actorId = null): Product
    {
        $product->fill($data)->save();

        AuditLogger::log(
            $actorId,
            'products.update',
            'products',
            $product->id,
            $data
        );

        return $this->loadDetails($product->fresh());
    }

    /**
     * Deactivate (soft-disable) a product.
     */
    public function deactivate(Product $product, ?int $actorId = null): Product
    {
        $product->update(['status' => 'inactive']);

        AuditLogger::log(
            $actorId,
            'products.deactivate',
            'products',
            $product->id,
            ['status' => 'inactive']
        );

        return $this->loadDetails($product->fresh());
    }
}
