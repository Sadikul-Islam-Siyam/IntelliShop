<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customers\StoreCustomerRequest;
use App\Http\Requests\Customers\UpdateCustomerRequest;
use App\Models\Customer;
use App\Services\CustomerMembershipService;
use App\Services\CustomerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CustomerController extends Controller
{
    public function __construct(
        protected CustomerService $customerService,
        protected CustomerMembershipService $membershipService
    ) {}

    public function index(Request $request): View
    {
        return view('customers.index', [
            'customers' => $this->customerService
                ->paginate($request->only(['search', 'segment']), 20)
                ->withQueryString(),
            'segments' => $this->customerService->distinctSegments(),
            'canManage' => $request->user()->hasPermission('customers.manage'),
            'premiumPlans' => $this->membershipService->plans(),
            'premiumDiscountPct' => $this->membershipService->discountPercent(),
        ]);
    }

    public function create(): View
    {
        return view('customers.form', ['customer' => new Customer()]);
    }

    public function store(StoreCustomerRequest $request): RedirectResponse
    {
        $this->customerService->create($request->validated(), $request->user()->id);

        return redirect()->route('customers.index')->with('status', 'Customer created.');
    }

    public function edit(Customer $customer): View
    {
        return view('customers.form', ['customer' => $customer]);
    }

    public function update(UpdateCustomerRequest $request, Customer $customer): RedirectResponse
    {
        $this->customerService->update($customer, $request->validated(), $request->user()->id);

        return redirect()->route('customers.index')->with('status', 'Customer profile updated.');
    }

    public function destroy(Request $request, Customer $customer): RedirectResponse
    {
        $this->customerService->delete($customer, $request->user());

        return redirect()->route('customers.index')
            ->with('status', 'Customer deleted. Historical sales are retained without a customer link.');
    }
}
