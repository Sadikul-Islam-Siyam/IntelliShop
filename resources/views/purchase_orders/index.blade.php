<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Purchase Orders — IntelliShop</title>
    <link rel="stylesheet" href="{{ asset('css/navbar-footer.css') }}">
    <link rel="stylesheet" href="{{ asset('css/purchase-orders.css') }}?v={{ filemtime(public_path('css/purchase-orders.css')) }}">
</head>
<body>
    @include('partials.navbar')

    <main class="po-container">
        <div class="po-header">
            <div>
                <h1 class="po-title">Purchase Orders</h1>
                <p class="po-subtitle">Create, approve, track, and receive supplier purchase orders across branches.</p>
            </div>
            <div class="po-header-actions">
                <a href="{{ route('suppliers.evaluate') }}" class="po-btn po-btn-secondary">SAW Supplier Ranking</a>
                <a href="{{ route('reorder.index') }}" class="po-btn po-btn-secondary">Replenishment Queue</a>
                @if($canCreate)
                    <a href="{{ route('purchase-orders.create') }}" class="po-btn po-btn-primary">+ New Purchase Order</a>
                @endif
            </div>
        </div>

        @if(session('status'))
            <div class="po-alert po-alert-success">{{ session('status') }}</div>
        @endif
        @if($errors->any())
            <div class="po-alert po-alert-danger">
                @foreach($errors->all() as $err)
                    <div>{{ $err }}</div>
                @endforeach
            </div>
        @endif

        <div class="po-kpi-grid">
            <div class="po-kpi-card tone-amber">
                <div class="po-kpi-label">Pending Approval</div>
                <div class="po-kpi-value">{{ number_format((int) ($statusCounts['pending'] ?? 0)) }}</div>
                <div class="po-kpi-sub">Draft &amp; auto-generated POs</div>
            </div>
            <div class="po-kpi-card tone-blue">
                <div class="po-kpi-label">Approved / Ordered</div>
                <div class="po-kpi-value">{{ number_format((int) ($statusCounts['approved'] ?? 0) + (int) ($statusCounts['ordered'] ?? 0)) }}</div>
                <div class="po-kpi-sub">Ready for warehouse receiving</div>
            </div>
            <div class="po-kpi-card tone-indigo">
                <div class="po-kpi-label">Partially Received</div>
                <div class="po-kpi-value">{{ number_format((int) ($statusCounts['partially_received'] ?? 0)) }}</div>
                <div class="po-kpi-sub">Awaiting remaining deliveries</div>
            </div>
            <div class="po-kpi-card tone-emerald">
                <div class="po-kpi-label">Completed (Received)</div>
                <div class="po-kpi-value">{{ number_format((int) ($statusCounts['received'] ?? 0)) }}</div>
                <div class="po-kpi-sub">Closed into inventory batches</div>
            </div>
        </div>

        <form method="GET" action="{{ route('purchase-orders.index') }}" class="po-filter-bar">
            <div class="po-field">
                <label for="search" class="po-label">Search PO / Supplier</label>
                <input type="text" id="search" name="search" class="po-input" value="{{ $search }}" placeholder="e.g. 71724 or Pran-RFL">
            </div>

            <div class="po-field">
                <label for="branch_id" class="po-label">Branch</label>
                <select id="branch_id" name="branch_id" class="po-select">
                    <option value="">All Branches</option>
                    @foreach($branches as $b)
                        <option value="{{ $b->id }}" {{ $selectedBranchId === (int) $b->id ? 'selected' : '' }}>{{ $b->name }}</option>
                    @endforeach
                </select>
            </div>

            <div class="po-field">
                <label for="status" class="po-label">Status</label>
                <select id="status" name="status" class="po-select">
                    <option value="">All Statuses</option>
                    <option value="receivable" {{ $selectedStatus === 'receivable' ? 'selected' : '' }}>Ready to Receive</option>
                    <option value="pending" {{ $selectedStatus === 'pending' ? 'selected' : '' }}>Pending</option>
                    <option value="approved" {{ $selectedStatus === 'approved' ? 'selected' : '' }}>Approved</option>
                    <option value="ordered" {{ $selectedStatus === 'ordered' ? 'selected' : '' }}>Ordered</option>
                    <option value="partially_received" {{ $selectedStatus === 'partially_received' ? 'selected' : '' }}>Partially Received</option>
                    <option value="received" {{ $selectedStatus === 'received' ? 'selected' : '' }}>Received</option>
                    <option value="cancelled" {{ $selectedStatus === 'cancelled' ? 'selected' : '' }}>Cancelled</option>
                </select>
            </div>

            <div class="po-field">
                <label for="supplier_id" class="po-label">Supplier</label>
                <select id="supplier_id" name="supplier_id" class="po-select">
                    <option value="">All Suppliers</option>
                    @foreach($suppliers as $s)
                        <option value="{{ $s->id }}" {{ $selectedSupplierId === (int) $s->id ? 'selected' : '' }}>{{ $s->name }}</option>
                    @endforeach
                </select>
            </div>

            <div style="display:flex; gap:0.5rem;">
                <button type="submit" class="po-btn po-btn-primary">Filter</button>
                @if($selectedBranchId || $selectedSupplierId || $selectedStatus !== '' || $search !== '' || $onlyAuto)
                    <a href="{{ route('purchase-orders.index') }}" class="po-btn po-btn-secondary">Reset</a>
                @endif
            </div>
        </form>

        <div class="po-card">
            <div class="po-card-header">
                <h2 class="po-card-title">Purchase Order Ledger</h2>
                <span style="font-size:0.8rem; color:#475569;">
                    Showing {{ $purchaseOrders->firstItem() ?? 0 }}–{{ $purchaseOrders->lastItem() ?? 0 }} of {{ number_format($purchaseOrders->total()) }}
                </span>
            </div>
            <div class="po-table-scroll">
                <table class="po-table">
                    <thead>
                        <tr>
                            <th>PO #</th>
                            <th>Supplier</th>
                            <th>Branch</th>
                            <th>Order / Expected</th>
                            <th>Lines</th>
                            <th>Total (৳)</th>
                            <th>Status</th>
                            <th style="text-align:right;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($purchaseOrders as $po)
                            <tr>
                                <td>
                                    <a href="{{ route('purchase-orders.show', $po) }}" class="po-mono" style="text-decoration:none; color:#1d4ed8;">
                                        #PO-{{ $po->id }}
                                    </a>
                                    @if($po->is_auto_generated)
                                        <div><span class="po-badge po-badge-auto" style="margin-top:0.2rem;">Auto-Draft</span></div>
                                    @endif
                                </td>
                                <td style="font-weight:600;">{{ $po->supplier?->name ?? 'Unassigned Supplier' }}</td>
                                <td>{{ $po->branch?->name ?? '—' }}</td>
                                <td class="po-num">
                                    <div>{{ $po->order_date?->format('Y-m-d') ?? '—' }}</div>
                                    <div style="font-size:0.78rem; color:#64748b;">Exp: {{ $po->expected_date?->format('Y-m-d') ?? '—' }}</div>
                                </td>
                                <td class="po-num">{{ (int) $po->items_count }}</td>
                                <td class="po-num" style="font-weight:700;">৳{{ number_format((float) $po->total_amount, 2) }}</td>
                                <td>
                                    <span class="po-badge po-badge-{{ $po->status }}">
                                        {{ str_replace('_', ' ', $po->status) }}
                                    </span>
                                </td>
                                <td style="text-align:right; white-space:nowrap;">
                                    <a href="{{ route('purchase-orders.show', $po) }}" class="po-btn po-btn-sm po-btn-secondary">View / Edit</a>
                                    @if($canReceive && $po->canReceive() && Route::has('purchase-orders.receive.form'))
                                        <a href="{{ route('purchase-orders.receive.form', $po) }}" class="po-btn po-btn-sm po-btn-success">Receive</a>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" style="text-align:center; padding:2.5rem; color:#64748b;">
                                    No purchase orders match the selected filters.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($purchaseOrders->hasPages())
                <div style="padding:0.9rem 1.25rem; border-top:1px solid #e2e8f0; background:#f8fafc;">
                    {{ $purchaseOrders->links() }}
                </div>
            @endif
        </div>
    </main>

    @include('partials.footer')
</body>
</html>
