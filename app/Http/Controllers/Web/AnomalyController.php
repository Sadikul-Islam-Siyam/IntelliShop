<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\SalesAnomaly;
use App\Services\SalesAnomalyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AnomalyController extends Controller
{
    public function __construct(
        protected SalesAnomalyService $anomalyService
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $branches = Branch::query()->where('status', 'active')->orderBy('name')->get();
        $selectedBranchId = $request->filled('branch_id') ? (int) $request->input('branch_id') : $user?->branch_id;
        $selectedStatus = (string) $request->input('status', '');

        $anomalies = $this->anomalyService->paginate([
            'branch_id' => $selectedBranchId,
            'status' => $selectedStatus !== '' ? $selectedStatus : null,
        ], 25)->withQueryString();

        return view('anomalies.index', [
            'user' => $user,
            'branches' => $branches,
            'selectedBranchId' => $selectedBranchId,
            'selectedStatus' => $selectedStatus,
            'anomalies' => $anomalies,
        ]);
    }

    public function review(Request $request, SalesAnomaly $anomaly): RedirectResponse
    {
        $validated = $request->validate([
            'action' => 'required|string|in:acknowledge,acknowledged,explain,explained,dismiss,dismissed',
            'notes' => 'nullable|string|max:500',
        ]);

        $result = $this->anomalyService->review(
            $anomaly,
            (string) $validated['action'],
            $validated['notes'] ?? null,
            $request->user()?->id,
            $request->ip()
        );

        return redirect()->back()->with('success', "Anomaly #{$anomaly->id} marked as {$result['status']}.");
    }
}
