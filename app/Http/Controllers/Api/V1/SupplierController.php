<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Suppliers\StoreSupplierRequest;
use App\Http\Requests\Suppliers\UpdateSupplierRequest;
use App\Http\Resources\SupplierResource;
use App\Models\Supplier;
use App\Services\SupplierService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SupplierController extends Controller
{
    public function __construct(
        protected SupplierService $supplierService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $suppliers = $this->supplierService->paginate(
            $request->user(),
            $request->only(['search', 'status']),
            (int) $request->query('per_page', 20)
        );

        return response()->json([
            'data' => SupplierResource::collection($suppliers->items()),
            'meta' => [
                'current_page' => $suppliers->currentPage(),
                'per_page' => $suppliers->perPage(),
                'total' => $suppliers->total(),
                'last_page' => $suppliers->lastPage(),
            ],
        ]);
    }

    public function store(StoreSupplierRequest $request): JsonResponse
    {
        $supplier = $this->supplierService->create($request->validated(), $request->user()->id);

        return response()->json(['data' => new SupplierResource($supplier)], Response::HTTP_CREATED);
    }

    public function show(Request $request, Supplier $supplier): JsonResponse
    {
        $this->supplierService->authorizeView($request->user(), $supplier);

        return response()->json(['data' => new SupplierResource($supplier)]);
    }

    public function update(UpdateSupplierRequest $request, Supplier $supplier): JsonResponse
    {
        $updated = $this->supplierService->update($supplier, $request->validated(), $request->user()->id);

        return response()->json(['data' => new SupplierResource($updated)]);
    }

    public function destroy(Request $request, Supplier $supplier): JsonResponse
    {
        $deactivated = $this->supplierService->deactivate($supplier, $request->user());

        return response()->json(['data' => new SupplierResource($deactivated)]);
    }
}
