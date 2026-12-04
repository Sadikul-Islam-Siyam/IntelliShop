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
                <a href="{{ route('suppliers.evaluate', ['branch_id' => $po->branch_id]) }}" class="po-btn po-btn-secondary">SAW Supplier Ranking</a>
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
                <strong>Supplier Term Warnings (MOQ / Pack Multiple):</strong>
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

        @if($canManage && $po->canEditItems())
            <div class="po-card">
                <div class="po-card-header">
                    <h2 class="po-card-title">Add Line Item</h2>
                    <span style="font-size:0.8rem; color:#475569;">Supplier contracted products appear first with auto-filled price, MOQ &amp; pack multiple.</span>
                </div>
                <div class="po-card-body">
                    <form method="POST" action="{{ route('purchase-orders.items.store', $po) }}" id="po-add-item-form">
                        @csrf
                        <div class="po-item-add-grid">
                            <div class="po-field">
                                <label for="add_product_search" class="po-label">Product *</label>
                                <div class="is-combobox" data-combobox="products" data-supplier-id="{{ $po->supplier_id }}">
                                    <input type="hidden" id="add_product_id" name="product_id" value="" required>
                                    <input
                                        type="text"
                                        id="add_product_search"
                                        class="is-combobox-input"
                                        placeholder="Search product by name, SKU, or barcode..."
                                        autocomplete="off"
                                        required
                                    >
                                    <span class="is-combobox-caret">&#9662;</span>
                                    <div class="is-combobox-menu"></div>
                                </div>
                            </div>

                            <div class="po-field">
                                <label for="add_quantity" class="po-label">Quantity *</label>
                                <input type="number" id="add_quantity" name="quantity" class="po-input" min="1" value="12" required>
                            </div>

                            <div class="po-field">
                                <label for="add_unit_price" class="po-label">Unit Price (৳)</label>
                                <input type="number" id="add_unit_price" name="unit_price" class="po-input" min="0" step="0.01" placeholder="Auto">
                            </div>

                            <div>
                                <button type="submit" class="po-btn po-btn-primary" style="width:100%;">+ Add Item</button>
                            </div>
                        </div>

                        <div id="po-live-warning" class="po-alert po-alert-warning" style="display:none; margin-top:0.85rem; margin-bottom:0;">
                            <div id="po-live-warning-text"></div>
                            <button type="button" id="po-round-qty-btn" class="po-btn po-btn-sm po-btn-secondary" style="margin-top:0.45rem;">Use Suggested Quantity</button>
                        </div>
                    </form>
                </div>
            </div>
        @endif

        <div class="po-card">
            <div class="po-card-header">
                <h2 class="po-card-title">Order Line Items ({{ $po->items->count() }})</h2>
                <span class="po-num" style="font-weight:700; color:#0f172a;">Total: ৳{{ number_format((float) $po->total_amount, 2) }}</span>
            </div>
            <div class="po-table-scroll">
                <table class="po-table">
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th>Ordered Qty</th>
                            <th>Received / Remaining</th>
                            <th>Unit Price (৳)</th>
                            <th>Subtotal</th>
                            @if($canManage && $po->canEditItems())
                                <th style="text-align:right;">Line Actions</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($po->items as $item)
                            @php
                                $recQty = (int) ($receivedByProduct[$item->product_id] ?? 0);
                                $remQty = max(0, (int) $item->quantity - $recQty);
                                $eval = $itemEvaluations[$item->id] ?? ['warnings' => [], 'terms' => null];
                            @endphp
                            <tr>
                                <td>
                                    <div style="font-weight:600;">{{ $item->product?->name ?? "Product #{$item->product_id}" }}</div>
                                    <div class="po-mono" style="font-size:0.76rem; color:#64748b;">
                                        {{ $item->product?->sku ?? '—' }}
                                        @if(!empty($eval['terms']))
                                            &middot; MOQ {{ $eval['terms']['min_order_qty'] }} &middot; Mult ×{{ $eval['terms']['order_multiple'] }}
                                        @endif
                                    </div>
                                    @foreach($eval['warnings'] ?? [] as $warn)
                                        <div><span class="po-warning-pill">&#9888; {{ $warn }}</span></div>
                                    @endforeach
                                </td>
                                <td class="po-num">
                                    @if($canManage && $po->canEditItems())
                                        <input type="number" name="quantity" form="edit-item-{{ $item->id }}" value="{{ (int) $item->quantity }}" min="1" class="po-input" style="width:82px; height:32px; padding:0.2rem 0.5rem;">
                                    @else
                                        <strong>{{ (int) $item->quantity }}</strong>
                                    @endif
                                </td>
                                <td class="po-num">
                                    <span>{{ $recQty }} rec</span> /
                                    <strong style="color:{{ $remQty > 0 ? '#b45309' : '#047857' }};">{{ $remQty }} rem</strong>
                                </td>
                                <td class="po-num">
                                    @if($canManage && $po->canEditItems())
                                        <input type="number" name="unit_price" form="edit-item-{{ $item->id }}" value="{{ number_format((float) $item->unit_price, 2, '.', '') }}" min="0" step="0.01" class="po-input" style="width:96px; height:32px; padding:0.2rem 0.5rem;">
                                    @else
                                        ৳{{ number_format((float) $item->unit_price, 2) }}
                                    @endif
                                </td>
                                <td class="po-num" style="font-weight:700;">৳{{ number_format((float) $item->subtotal, 2) }}</td>
                                @if($canManage && $po->canEditItems())
                                    <td style="text-align:right; white-space:nowrap;">
                                        <form method="POST" action="{{ route('purchase-orders.items.update', [$po, $item]) }}" id="edit-item-{{ $item->id }}" style="display:inline;">
                                            @csrf
                                            @method('PUT')
                                            <button type="submit" class="po-btn po-btn-sm po-btn-secondary">Save</button>
                                        </form>
                                        <form method="POST" action="{{ route('purchase-orders.items.destroy', [$po, $item]) }}" style="display:inline;" onsubmit="return confirm('Remove this line item?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="po-btn po-btn-sm po-btn-danger">Remove</button>
                                        </form>
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ ($canManage && $po->canEditItems()) ? 6 : 5 }}" style="text-align:center; padding:2rem; color:#64748b;">
                                    No line items added yet. Use the form above to add products to this purchase order.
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

    @if($canManage && $po->canEditItems())
        <script>
            (function () {
                const catalog = @json($catalogOptions);
                const byId = {};
                catalog.forEach(item => { byId[String(item.id)] = item; });

                const prodSelect = document.getElementById('add_product_id');
                const qtyInput = document.getElementById('add_quantity');
                const priceInput = document.getElementById('add_unit_price');
                const warnBox = document.getElementById('po-live-warning');
                const warnText = document.getElementById('po-live-warning-text');
                const roundBtn = document.getElementById('po-round-qty-btn');

                let currentSuggested = null;

                function checkTerms() {
                    const opt = byId[prodSelect.value];
                    if (!opt || !opt.contracted) {
                        warnBox.style.display = 'none';
                        currentSuggested = null;
                        return;
                    }
                    const qty = parseInt(qtyInput.value || '0', 10);
                    const moq = Math.max(1, opt.min_order_qty || 1);
                    const mult = Math.max(1, opt.order_multiple || 1);
                    let suggested = Math.max(qty, moq);
                    if (mult > 1 && suggested % mult !== 0) {
                        suggested = Math.ceil(suggested / mult) * mult;
                    }

                    const msgs = [];
                    if (qty > 0 && qty < moq) {
                        msgs.push(`Quantity (${qty}) is below supplier MOQ (${moq}).`);
                    }
                    if (qty > 0 && mult > 1 && qty % mult !== 0) {
                        msgs.push(`Quantity (${qty}) is not a multiple of pack size (×${mult}).`);
                    }

                    if (msgs.length > 0) {
                        currentSuggested = suggested;
                        warnText.innerHTML = '<strong>Supplier Term Warning:</strong> ' + msgs.join(' ') + ` Suggested quantity: <strong>${suggested}</strong> units.`;
                        roundBtn.textContent = `Round to ${suggested} units`;
                        warnBox.style.display = 'block';
                    } else {
                        warnBox.style.display = 'none';
                        currentSuggested = null;
                    }
                }

                prodSelect?.addEventListener('combobox:select', function (e) {
                    if (e.detail && e.detail.id) {
                        byId[String(e.detail.id)] = e.detail;
                    }
                });

                prodSelect?.addEventListener('change', function () {
                    const opt = byId[this.value];
                    if (opt) {
                        priceInput.value = Number(opt.supply_price).toFixed(2);
                        if (opt.contracted && opt.min_order_qty) {
                            qtyInput.value = opt.min_order_qty;
                        }
                    }
                    checkTerms();
                });

                qtyInput?.addEventListener('input', checkTerms);
                roundBtn?.addEventListener('click', function () {
                    if (currentSuggested) {
                        qtyInput.value = currentSuggested;
                        checkTerms();
                    }
                });
            })();
        </script>
    @endif
</body>
</html>
