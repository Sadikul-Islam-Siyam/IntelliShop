<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Purchase Order #PO-{{ $po->id }} — IntelliShop</title>
    <link rel="stylesheet" href="{{ asset('css/navbar-footer.css') }}">
    <link rel="stylesheet" href="{{ asset('css/purchase-orders.css') }}?v={{ filemtime(public_path('css/purchase-orders.css')) }}">
</head>
<body>
    @include('partials.navbar')

    <main class="po-container">
        <div class="po-header">
            <div>
                <h1 class="po-title">
                    Purchase Order #PO-{{ $po->id }}
                    <span class="po-badge po-badge-{{ $po->status }}" style="vertical-align: middle; margin-left: 0.45rem;">
                        {{ str_replace('_', ' ', $po->status) }}
                    </span>
                    @if($po->is_auto_generated)
                        <span class="po-badge po-badge-auto" style="vertical-align: middle; margin-left: 0.25rem;">Auto-Generated Draft</span>
                    @endif
                </h1>
                <p class="po-subtitle">
                    {{ $po->supplier?->name ?? 'Unassigned Supplier' }} &middot; {{ $po->branch?->name ?? 'Unknown Branch' }}
                </p>
            </div>
            <div class="po-header-actions">
                <a href="{{ route('purchase-orders.index') }}" class="po-btn po-btn-secondary">&larr; All POs</a>
                @if($canReceive && $po->canReceive() && Route::has('purchase-orders.receive.form'))
                    <a href="{{ route('purchase-orders.receive.form', $po) }}" class="po-btn po-btn-success">Receive Goods</a>
                @endif
                @if($canManage && $po->canTransitionTo('approved'))
                    <form method="POST" action="{{ route('purchase-orders.status', $po) }}" style="display:inline;">
                        @csrf
                        <input type="hidden" name="status" value="approved">
                        <button type="submit" class="po-btn po-btn-primary">Approve PO</button>
                    </form>
                @endif
                @if($canManage && $po->canTransitionTo('ordered'))
                    <form method="POST" action="{{ route('purchase-orders.status', $po) }}" style="display:inline;">
                        @csrf
                        <input type="hidden" name="status" value="ordered">
                        <button type="submit" class="po-btn po-btn-primary">Mark Ordered</button>
                    </form>
                @endif
                @if($canManage && $po->canTransitionTo('cancelled'))
                    <form method="POST" action="{{ route('purchase-orders.status', $po) }}" style="display:inline;" onsubmit="return confirm('Cancel Purchase Order #PO-{{ $po->id }}?');">
                        @csrf
                        <input type="hidden" name="status" value="cancelled">
                        <button type="submit" class="po-btn po-btn-danger">Cancel PO</button>
                    </form>
                @endif
            </div>
        </div>

        @if(session('status'))
            <div class="po-alert po-alert-success">{{ session('status') }}</div>
        @endif
        @if(session('warnings'))
            <div class="po-alert po-alert-warning">
                <strong>Supplier Term Warnings:</strong>
                <ul style="margin: 0.35rem 0 0 1.2rem;">
                    @foreach((array) session('warnings') as $w)
                        <li>{{ $w }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
        @if($errors->any())
            <div class="po-alert po-alert-danger">
                @foreach($errors->all() as $err)
                    <div>{{ $err }}</div>
                @endforeach
            </div>
        @endif

        <div class="po-card">
            <div class="po-card-body">
                <div class="po-meta-grid">
                    <div class="po-meta-item">
                        <div class="po-meta-label">Supplier</div>
                        <div class="po-meta-value">{{ $po->supplier?->name ?? 'Unassigned' }}</div>
                    </div>
                    <div class="po-meta-item">
                        <div class="po-meta-label">Destination Branch</div>
                        <div class="po-meta-value">{{ $po->branch?->name ?? '—' }}</div>
                    </div>
                    <div class="po-meta-item">
                        <div class="po-meta-label">Order / Expected Date</div>
                        <div class="po-meta-value po-num">
                            {{ $po->order_date?->format('Y-m-d') ?? '—' }} &rarr; {{ $po->expected_date?->format('Y-m-d') ?? '—' }}
                        </div>
                    </div>
                    <div class="po-meta-item">
                        <div class="po-meta-label">Total Order Value</div>
                        <div class="po-meta-value po-num" style="color:#1d4ed8;">৳{{ number_format((float) $po->total_amount, 2) }}</div>
                    </div>
                    <div class="po-meta-item">
                        <div class="po-meta-label">Created By</div>
                        <div class="po-meta-value">{{ $po->creator?->name ?? 'System' }}</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="po-card">
            <div class="po-card-header">
                <h2 class="po-card-title">Order Line Items ({{ $po->items->count() }})</h2>
                <span class="po-num" style="font-weight:700; color:#0f172a;">Subtotal: ৳{{ number_format((float) $po->total_amount, 2) }}</span>
            </div>
            <div class="po-table-scroll">
                <table class="po-table">
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th>SKU</th>
                            <th>Ordered Qty</th>
                            <th>Received</th>
                            <th>Remaining</th>
                            <th>Unit Price</th>
                            <th>Subtotal</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($po->items as $item)
                            @php
                                $recQty = (int) ($receivedByProduct[$item->product_id] ?? 0);
                                $remQty = max(0, (int) $item->quantity - $recQty);
                            @endphp
                            <tr>
                                <td style="font-weight:600;">{{ $item->product?->name ?? "Product #{$item->product_id}" }}</td>
                                <td class="po-mono" style="font-size:0.8rem;">{{ $item->product?->sku ?? '—' }}</td>
                                <td class="po-num">{{ (int) $item->quantity }}</td>
                                <td class="po-num">{{ $recQty }}</td>
                                <td class="po-num" style="font-weight:700; color:{{ $remQty > 0 ? '#b45309' : '#047857' }};">{{ $remQty }}</td>
                                <td class="po-num">৳{{ number_format((float) $item->unit_price, 2) }}</td>
                                <td class="po-num" style="font-weight:700;">৳{{ number_format((float) $item->subtotal, 2) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" style="text-align:center; padding:2rem; color:#64748b;">
                                    No line items added to this purchase order yet.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @if($po->purchases->isNotEmpty())
            <div class="po-card">
                <div class="po-card-header">
                    <h2 class="po-card-title">Goods Receiving History ({{ $po->purchases->count() }} receipts)</h2>
                </div>
                <div class="po-table-scroll">
                    <table class="po-table">
                        <thead>
                            <tr>
                                <th>Receipt #</th>
                                <th>Product</th>
                                <th>Batch No</th>
                                <th>Expiry Date</th>
                                <th>Qty Received</th>
                                <th>Unit Cost</th>
                                <th>Received By</th>
                                <th>Received At</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($po->purchases->sortByDesc('id') as $receipt)
                                <tr>
                                    <td class="po-mono">#{{ $receipt->id }}</td>
                                    <td style="font-weight:600;">{{ $receipt->product?->name ?? "Product #{$receipt->product_id}" }}</td>
                                    <td class="po-mono" style="font-size:0.8rem;">{{ $receipt->batch_no ?: '—' }}</td>
                                    <td class="po-num">{{ $receipt->expiry_date?->format('Y-m-d') ?? 'No Expiry' }}</td>
                                    <td class="po-num" style="font-weight:700; color:#047857;">+{{ (int) $receipt->quantity_received }}</td>
                                    <td class="po-num">৳{{ number_format((float) $receipt->unit_cost, 2) }}</td>
                                    <td>{{ $receipt->receiver?->name ?? 'System' }}</td>
                                    <td class="po-num">{{ $receipt->received_at?->format('Y-m-d H:i') ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </main>

    @include('partials.footer')
</body>
</html>
