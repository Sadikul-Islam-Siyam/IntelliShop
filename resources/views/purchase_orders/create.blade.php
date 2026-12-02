<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>New Purchase Order — IntelliShop</title>
    <link rel="stylesheet" href="{{ asset('css/navbar-footer.css') }}">
    <link rel="stylesheet" href="{{ asset('css/purchase-orders.css') }}?v={{ filemtime(public_path('css/purchase-orders.css')) }}">
</head>
<body>
    @include('partials.navbar')

    <main class="po-container" style="max-width: 920px;">
        <div class="po-header">
            <div>
                <h1 class="po-title">Create Purchase Order</h1>
                <p class="po-subtitle">Select branch, supplier, and expected delivery date, then add line items on the next screen.</p>
            </div>
            <div class="po-header-actions">
                <a href="{{ route('suppliers.evaluate') }}" class="po-btn po-btn-secondary">Compare Suppliers (SAW)</a>
                <a href="{{ route('purchase-orders.index') }}" class="po-btn po-btn-secondary">&larr; All Purchase Orders</a>
            </div>
        </div>

        @if($errors->any())
            <div class="po-alert po-alert-danger">
                @foreach($errors->all() as $err)
                    <div>{{ $err }}</div>
                @endforeach
            </div>
        @endif

        <div class="po-card">
            <div class="po-card-header">
                <h2 class="po-card-title">Purchase Order Details</h2>
            </div>
            <div class="po-card-body">
                <form method="POST" action="{{ route('purchase-orders.store') }}">
                    @csrf
                    <div class="po-form-grid">
                        <div class="po-field">
                            <label for="branch_id" class="po-label">Destination Branch *</label>
                            <select id="branch_id" name="branch_id" class="po-select" required>
                                <option value="">Select Branch</option>
                                @foreach($branches as $b)
                                    <option value="{{ $b->id }}" {{ (int) old('branch_id', $defaultBranchId) === (int) $b->id ? 'selected' : '' }}>
                                        {{ $b->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="po-field">
                            <label for="supplier_id" class="po-label">Supplier *</label>
                            <select id="supplier_id" name="supplier_id" class="po-select" required>
                                <option value="">Select Active Supplier</option>
                                @foreach($suppliers as $s)
                                    <option value="{{ $s->id }}" {{ (int) old('supplier_id', $defaultSupplierId) === (int) $s->id ? 'selected' : '' }}>
                                        {{ $s->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="po-field">
                            <label for="order_date" class="po-label">Order Date *</label>
                            <input type="date" id="order_date" name="order_date" class="po-input"
                                   value="{{ old('order_date', now()->toDateString()) }}" required>
                        </div>

                        <div class="po-field">
                            <label for="expected_date" class="po-label">Expected Delivery Date *</label>
                            <input type="date" id="expected_date" name="expected_date" class="po-input"
                                   value="{{ old('expected_date', now()->addDays(5)->toDateString()) }}" required>
                        </div>
                    </div>

                    <div style="margin-top:1.35rem; display:flex; justify-content:flex-end; gap:0.65rem;">
                        <a href="{{ route('purchase-orders.index') }}" class="po-btn po-btn-secondary">Cancel</a>
                        <button type="submit" class="po-btn po-btn-primary">Create Draft Purchase Order &rarr;</button>
                    </div>
                </form>
            </div>
        </div>
    </main>

    @include('partials.footer')
</body>
</html>
