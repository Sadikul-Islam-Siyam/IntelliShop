<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Branches\StoreBranchRequest;
use App\Http\Requests\Branches\UpdateBranchRequest;
use App\Http\Resources\BranchResource;
use App\Models\Branch;
use App\Services\BranchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class BranchController extends Controller
{
    public function __construct(
        protected BranchService $branchService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $branches = $this->branchService->paginate(
            $request->user(),
            $request->only(['search', 'status']),
            (int) $request->query('per_page', 20)
        );

        return response()->json([
            'data' => BranchResource::collection($branches->items()),
            'meta' => [
                'current_page' => $branches->currentPage(),
                'per_page' => $branches->perPage(),
                'total' => $branches->total(),
                'last_page' => $branches->lastPage(),
            ],
        ]);
    }

    public function store(StoreBranchRequest $request): JsonResponse
    {
        $branch = $this->branchService->create($request->validated(), $request->user()->id);

        return response()->json(['data' => new BranchResource($branch)], Response::HTTP_CREATED);
    }

    public function show(Request $request, Branch $branch): JsonResponse
    {
        $this->branchService->authorizeView($request->user(), $branch);

        return response()->json(['data' => new BranchResource($branch->load('manager:id,name,email'))]);
    }

    public function update(UpdateBranchRequest $request, Branch $branch): JsonResponse
    {
        $updated = $this->branchService->update($branch, $request->validated(), $request->user()->id);

        return response()->json(['data' => new BranchResource($updated)]);
    }

    public function destroy(Request $request, Branch $branch): JsonResponse
    {
        $deactivated = $this->branchService->deactivate($branch, $request->user());

        return response()->json(['data' => new BranchResource($deactivated)], Response::HTTP_OK);
    }
}
