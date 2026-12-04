<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Services\CustomerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerHistoryController extends Controller
{
    public function __construct(
        protected CustomerService $customerService
    ) {}

    /**
     * GET /api/intellishop/customers/{customer}/history
     * List all sales and line items for a given customer (#29).
     */
    public function show(Request $request, Customer $customer): JsonResponse
    {
        $history = $this->customerService->purchaseHistory(
            $customer,
            $request->only(['status', 'branch_id']),
            $request->user(),
            $request->ip(),
            true
        );

        $summary = [
            'customer_id' => $history['summary']['customer_id'],
            'total_orders' => $history['summary']['total_orders'],
            'completed_orders' => $history['summary']['completed_orders'],
            'total_spent' => $history['summary']['total_spent'],
            'total_items' => $history['summary']['total_items'],
        ];

        return response()->json([
            'data' => $history['formatted_sales'],
            'customer' => [
                'id' => $customer->id,
                'name' => $customer->name,
                'email' => $customer->email,
                'phone' => $customer->phone,
                'segment' => $customer->segment,
                'loyalty_points' => (int) $customer->loyalty_points,
            ],
            'summary' => $summary,
            'meta' => $summary,
        ]);
    }
}
