<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\ProductPromotion;
use App\Services\Ai\PromotionDraftService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\View\View;

class PromotionController extends Controller
{
    public function index(Request $request): View
    {
        $promotions = ProductPromotion::with(['customer', 'product'])
            ->latest('sent_at')
            ->paginate(25);

        $totalSent = ProductPromotion::where('status', 'sent')->count();
        $totalOpened = ProductPromotion::where('opened', true)->count();
        $totalCustomers = Customer::whereNotNull('email')->count();

        return view('promotions.index', compact('promotions', 'totalSent', 'totalOpened', 'totalCustomers'));
    }

    public function send(Request $request)
    {
        @set_time_limit(120);

        $arguments = [];
        if ($request->filled('customer_id')) {
            $customer = Customer::findOrFail($request->input('customer_id'));
            $arguments['--customer'] = $customer->id;
        }

        $exitCode = Artisan::call('promotions:send', $arguments);
        $output = trim(Artisan::output());

        if ($exitCode !== 0) {
            return redirect()->route('promotions.index')->withErrors([
                'promotion_run' => $output ?: 'The promotion command failed to complete.',
            ]);
        }

        return redirect()->route('promotions.index')->with('success', $output ?: 'Promotion run completed.');
    }

    public function aiDraft(Request $request, PromotionDraftService $draftService): JsonResponse
    {
        $validated = $request->validate([
            'segment' => ['nullable', 'string', 'max:50'],
            'goal' => ['nullable', 'string', 'max:200'],
        ]);

        $draft = $draftService->draftCampaign(
            segment: (string) ($validated['segment'] ?? 'VIP'),
            goal: $validated['goal'] ?? null
        );

        return response()->json(['data' => $draft]);
    }
}
