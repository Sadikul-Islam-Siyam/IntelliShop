<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Branches\StoreBranchRequest;
use App\Http\Requests\Branches\UpdateBranchRequest;
use App\Models\Branch;
use App\Services\BranchService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BranchController extends Controller
{
    public function __construct(
        protected BranchService $branchService
    ) {}

    public function index(Request $request): View
    {
        return view('branches.index', [
            'branches' => $this->branchService
                ->paginate($request->user(), $request->only(['search', 'status']), 20)
                ->withQueryString(),
            'canManage' => $request->user()->isSuperAdmin(),
        ]);
    }

    public function create(): View
    {
        return view('branches.form', [
            'branch' => new Branch(),
            'managers' => $this->branchService->managers(),
        ]);
    }

    public function store(StoreBranchRequest $request): RedirectResponse
    {
        $this->branchService->create($request->validated(), $request->user()->id);

        return redirect()->route('branches.index')->with('status', 'Branch created.');
    }

    public function edit(Branch $branch): View
    {
        return view('branches.form', [
            'branch' => $branch,
            'managers' => $this->branchService->managers(),
        ]);
    }

    public function update(UpdateBranchRequest $request, Branch $branch): RedirectResponse
    {
        $this->branchService->update($branch, $request->validated(), $request->user()->id);

        return redirect()->route('branches.index')->with('status', 'Branch updated.');
    }

    public function destroy(Request $request, Branch $branch): RedirectResponse
    {
        $this->branchService->deactivate($branch, $request->user());

        return redirect()->route('branches.index')->with('status', 'Branch deactivated.');
    }
}
