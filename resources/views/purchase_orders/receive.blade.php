<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Receive Goods — #PO-{{ $po->id }} — IntelliShop</title>
    <link rel="stylesheet" href="{{ asset('css/navbar-footer.css') }}">
    <link rel="stylesheet" href="{{ asset('css/purchase-orders.css') }}?v={{ filemtime(public_path('css/purchase-orders.css')) }}">
</head>
<body>
    @include('partials.navbar')

    <main class="po-container">
        <div class="po-header">
            <div>
                <h1 class="po-title">
                    Goods Receiving — #PO-{{ $po->id }}
                    <span class="po-badge po-badge-{{ $po->status }}" style="vertical-align:middle; margin-left:0.4rem;">
                        {{ str_replace('_', ' ', $po->status) }}
                    </span>
                </h1>
                <p class="po-subtitle">
                    {{ $po->supplier?->name ?? 'Unassigned Supplier' }} &rarr; <strong>{{ $po->branch?->name ?? 'Branch' }}</strong>
                    &middot; Each received line creates a batch, a purchase receipt, and a signed <code>stock_in</code> ledger entry.
                </p>
            </div>
            <div class="po-header-actions">
                <a href="{{ route('purchase-orders.show', $po) }}" class="po-btn po-btn-secondary">&larr; Back to PO</a>
                <button type="button" id="po-fill-all-btn" class="po-btn po-btn-secondary">Fill All Remaining</button>
            </div>
        </div>

        @if($errors->any())
            <div class="po-alert po-alert-danger">
                @foreach($errors->all() as $err)
                    <div>{{ $err }}</div>
                @endforeach
            </div>
        @endif

        <form method="POST" action="{{ route('purchase-orders.receive.store', $po) }}">
            @csrf

            <div class="po-card">
                <div class="po-card-header">
                    <h2 class="po-card-title">Receive Delivery Lines (Partial Receipts Supported)</h2>
                    <span style="font-size:0.8rem; color:#475569;">Set Qty to 0 for any line not arriving in this shipment.</span>
                </div>
                <div class="po-table-scroll">
                    <table class="po-table">
                        <thead>
                            <tr>
                                <th>Product</th>
                                <th>Ordered / Rec / Rem</th>
                                <th>Qty Received Now *</th>
                                <th>Batch No</th>
                                <th>Expiry Date</th>
                                <th>Unit Cost (৳)</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($lines as $idx => $line)
                                <tr>
                                    <td>
                                        <div style="font-weight:600;">{{ $line['product_name'] }}</div>
                                        <div class="po-mono" style="font-size:0.76rem; color:#64748b;">
                                            {{ $line['sku'] ?: '—' }}
                                            @if($line['is_expiry_tracked'])
                                                &middot; <span style="color:#b45309; font-weight:700;">Expiry Tracked</span>
                                            @endif
                                        </div>
                                        <input type="hidden" name="items[{{ $idx }}][product_id]" value="{{ $line['product_id'] }}">
                                    </td>
                                    <td class="po-num">
                                        <div>Ord: <strong>{{ $line['ordered_quantity'] }}</strong></div>
                                        <div style="font-size:0.78rem; color:#475569;">
                                            Rec: {{ $line['received_quantity'] }} &middot;
                                            <strong style="color:{{ $line['remaining_quantity'] > 0 ? '#b45309' : '#047857' }};">
                                                Rem: {{ $line['remaining_quantity'] }}
                                            </strong>
                                        </div>
                                    </td>
                                    <td>
                                        @if($line['remaining_quantity'] > 0)
                                            <input type="number"
                                                   name="items[{{ $idx }}][quantity_received]"
                                                   class="po-input po-receive-qty"
                                                   data-remaining="{{ $line['remaining_quantity'] }}"
                                                   min="0"
                                                   max="{{ $line['remaining_quantity'] }}"
                                                   value="{{ old("items.{$idx}.quantity_received", $line['remaining_quantity']) }}"
                                                   style="width:105px;">
                                        @else
                                            <input type="hidden" name="items[{{ $idx }}][quantity_received]" value="0">
                                            <span class="po-badge po-badge-received">Fulfilled</span>
                                        @endif
                                    </td>
                                    <td>
                                        <input type="text"
                                               name="items[{{ $idx }}][batch_no]"
                                               class="po-input"
                                               value="{{ old("items.{$idx}.batch_no", $line['suggested_batch_no']) }}"
                                               placeholder="{{ $line['suggested_batch_no'] }}"
                                               {{ $line['remaining_quantity'] === 0 ? 'disabled' : '' }}
                                               style="min-width:155px;">
                                    </td>
                                    <td>
                                        <input type="date"
                                               name="items[{{ $idx }}][expiry_date]"
                                               class="po-input"
                                               value="{{ old("items.{$idx}.expiry_date", $line['suggested_expiry_date']) }}"
                                               {{ $line['is_expiry_tracked'] && $line['remaining_quantity'] > 0 ? 'required' : '' }}
                                               {{ $line['remaining_quantity'] === 0 ? 'disabled' : '' }}
                                               style="min-width:148px;">
                                    </td>
                                    <td>
                                        <input type="number"
                                               name="items[{{ $idx }}][unit_cost]"
                                               class="po-input"
                                               min="0"
                                               step="0.01"
                                               value="{{ old("items.{$idx}.unit_cost", number_format($line['unit_price'], 2, '.', '')) }}"
                                               {{ $line['remaining_quantity'] === 0 ? 'disabled' : '' }}
                                               style="width:110px;">
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="po-card">
                <div class="po-card-body" style="display:flex; justify-content:space-between; align-items:end; gap:1rem; flex-wrap:wrap;">
                    <div class="po-field" style="flex:1; min-width:260px;">
                        <label for="notes" class="po-label">Delivery / Gate-Pass Notes (Optional)</label>
                        <input type="text" id="notes" name="notes" class="po-input" value="{{ old('notes') }}" placeholder="e.g. Challan #CH-4412 inspected, partial delivery">
                    </div>
                    <div style="display:flex; gap:0.65rem;">
                        <a href="{{ route('purchase-orders.show', $po) }}" class="po-btn po-btn-secondary">Cancel</a>
                        <button type="submit" class="po-btn po-btn-success">Confirm Goods Receipt &amp; Post Stock-In</button>
                    </div>
                </div>
            </div>
        </form>
    </main>

    @include('partials.footer')

    <script>
        document.getElementById('po-fill-all-btn')?.addEventListener('click', function () {
            document.querySelectorAll('.po-receive-qty').forEach(input => {
                input.value = input.dataset.remaining || '0';
            });
        });
    </script>
</body>
</html>
