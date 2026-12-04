<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Services\CustomerService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CustomerHistoryController extends Controller
{
    public function __construct(
        protected CustomerService $customerService
    ) {}

    /**
     * GET /history
     * Customer Purchase History workspace with customer selector.
     */
    public function index(Request $request): View
    {
        $selectedCustomerId = (int) $request->input('customer_id', 0);
        $customer = $selectedCustomerId > 0
            ? Customer::query()->find($selectedCustomerId)
            : Customer::query()->orderBy('name')->first();

        if ($customer) {
            return $this->renderHistoryView($request, $customer);
        }

        return view('customers.history', [
            'user' => $request->user(),
            'customer' => null,
            'sales' => collect(),
            'totalOrders' => 0,
            'totalSpent' => 0.0,
            'totalItems' => 0,
        ]);
    }

    /**
     * GET /customers/{customer}/history
     * Purchase History tab for a specific customer (#29).
     */
    public function show(Request $request, Customer $customer): View
    {
        return $this->renderHistoryView($request, $customer);
    }

    protected function renderHistoryView(Request $request, Customer $customer): View
    {
        $history = $this->customerService->purchaseHistory(
            $customer,
            $request->only(['status', 'branch_id']),
            $request->user(),
            $request->ip(),
            false
        );

        return view('customers.history', [
            'user' => $request->user(),
            'customer' => $customer,
            'sales' => $history['sales'],
            'totalOrders' => $history['summary']['total_orders'],
            'totalSpent' => $history['summary']['all_orders_spent'],
            'totalItems' => $history['summary']['all_orders_items'],
        ]);
    }
}
