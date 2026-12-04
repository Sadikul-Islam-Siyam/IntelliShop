<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>POS Terminal — IntelliShop</title>
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <link rel="stylesheet" href="{{ asset('css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('css/payment-box.css') }}?v={{ filemtime(public_path('css/payment-box.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/pos.css') }}?v={{ filemtime(public_path('css/pos.css')) }}">
</head>
<body>
    @include('partials.navbar')

    <main class="main-content" style="padding: 1.25rem 1.5rem 2.5rem;">
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:0.75rem;margin-bottom:1rem;">
            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                <h1 style="margin:0;">POS Terminal</h1>
            </div>
            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                <label style="display:inline-flex;align-items:center;gap:5px;font-size:0.76rem;color:#475569;cursor:pointer;">
                    <input type="checkbox" id="pos-beep-toggle" checked>
                    Beep
                </label>
                <label style="display:inline-flex;align-items:center;gap:5px;font-size:0.76rem;color:#475569;cursor:pointer;">
                    <input type="checkbox" id="pos-autoprint-toggle">
                    Auto-Print
                </label>
                <label for="pos-branch" style="font-size:0.78rem;font-weight:600;color:#475569;">Branch:</label>
                <select id="pos-branch" style="height:34px;border-radius:7px;border:1px solid #cbd5e1;padding:0 10px;font-size:0.82rem;background:#fff;">
                    @foreach($branches as $b)
                        <option value="{{ $b->id }}" @selected($b->id == $selectedBranchId)>{{ $b->name }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="pos-layout">
            {{-- Left: Barcode Scanner Counter --}}
            <div class="card" style="padding:1.15rem 1.25rem;">
                <div class="pos-scan-bar">
                    <div class="pos-input-wrap">
                        <input
                            type="text"
                            id="pos-scan-input"
                            class="pos-scan-input"
                            placeholder="Scan or type a product barcode..."
                            autocomplete="off"
                            autofocus
                        >
                        <span class="pos-kbd">F2</span>
                    </div>
                    <button type="button" id="pos-camera-btn" class="is-btn is-btn-primary" style="height:44px;padding:0 16px;border-radius:10px;display:inline-flex;align-items:center;gap:7px;">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/></svg>
                        <span id="pos-camera-btn-label">Open Camera</span>
                    </button>
                </div>

                {{-- Idle Stage (shown when camera is off) --}}
                <div id="pos-idle-stage" class="pos-idle-stage">
                    <div class="pos-idle-icon" aria-hidden="true">
                        <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 7V5a2 2 0 0 1 2-2h2"/><path d="M17 3h2a2 2 0 0 1 2 2v2"/><path d="M21 17v2a2 2 0 0 1-2 2h-2"/><path d="M7 21H5a2 2 0 0 1-2-2v-2"/><path d="M7 8v8"/><path d="M12 8v8"/><path d="M17 8v8"/></svg>
                    </div>
                    <h3 class="pos-idle-title">Ready for the next customer</h3>
                    <p class="pos-idle-sub">
                        Turn on your connected phone camera to scan product barcodes automatically, or type a barcode in the bar above.
                    </p>
                    <button type="button" id="pos-idle-start-btn" class="is-btn is-btn-primary" style="padding:9px 20px;border-radius:10px;font-size:0.86rem;">
                        Start Scanning
                    </button>
                </div>

                {{-- Live Camera Stage (shown when scanning) --}}
                <div id="pos-camera-box" class="pos-camera-box">
                    <div class="pos-cam-toolbar">
                        <select id="pos-camera-select" class="pos-cam-select" aria-label="Select camera">
                            <option value="">Looking for camera...</option>
                        </select>
                        <button type="button" id="pos-camera-refresh" class="is-btn" style="padding:4px 10px;font-size:0.74rem;">Refresh</button>
                        <button type="button" id="pos-camera-snap" class="is-btn is-btn-primary" style="padding:4px 11px;font-size:0.74rem;">Scan Now</button>
                        <button type="button" id="pos-camera-close" class="is-btn" style="padding:4px 10px;font-size:0.74rem;">Done</button>
                    </div>

                    <div id="pos-usb-wait" class="pos-usb-wait">
                        <div class="pos-usb-pulse" aria-hidden="true">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#38bdf8" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="2" width="14" height="20" rx="2" ry="2"/><line x1="12" y1="18" x2="12.01" y2="18"/></svg>
                        </div>
                        <div style="font-size:0.95rem;font-weight:700;color:#f8fafc;margin-bottom:5px;">Connect your phone camera</div>
                        <div style="font-size:0.8rem;color:#94a3b8;max-width:410px;margin:0 auto 1rem;line-height:1.5;">
                            Plug in your phone and open <strong>Iriun Webcam</strong>. Live scanning will begin on its own as soon as it connects.
                        </div>
                        <div style="display:flex;justify-content:center;gap:8px;flex-wrap:wrap;">
                            <button type="button" id="pos-usb-recheck-btn" class="is-btn is-btn-primary" style="padding:6px 14px;font-size:0.78rem;">Check Again</button>
                            <button type="button" id="pos-use-webcam-btn" class="is-btn" style="padding:6px 14px;font-size:0.78rem;">Use Laptop Camera</button>
                        </div>
                    </div>

                    <div id="pos-camera-reader">
                        <video id="pos-live-video" autoplay playsinline muted></video>
                        <div id="pos-scan-reticle" class="pos-scan-reticle"><div class="pos-scan-laser"></div></div>
                    </div>
                    <canvas id="pos-capture-canvas" style="display:none;"></canvas>
                    <div id="pos-cam-status" class="pos-cam-status">
                        <span>Hold a product barcode steady inside the frame.</span>
                        <span style="opacity:0.7;">Fast Scan</span>
                    </div>
                </div>

                {{-- Last Scanned Item Readout (appears after first scan) --}}
                <div id="pos-last-strip" class="pos-last-strip"></div>
            </div>

            {{-- Right: Current Sale Cart + Checkout --}}
            <div class="card" style="padding:1rem 1.15rem;">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:0.75rem;">
                    <div style="display:flex;align-items:center;gap:8px;">
                        <h3 style="margin:0;">Current Sale</h3>
                        <span id="pos-item-count" style="font-size:0.74rem;font-weight:700;padding:2px 8px;border-radius:999px;background:#eff6ff;color:#1d4ed8;font-family:var(--is-mono);">0 items</span>
                    </div>
                    <button type="button" id="pos-clear-cart" class="is-btn" style="padding:3px 9px;font-size:0.75rem;">Clear</button>
                </div>

                <div id="pos-cart-list" class="pos-cart-list">
                    <div style="text-align:center;color:#94a3b8;font-size:0.82rem;padding:2rem 0;">
                        Scan a barcode or enter one above to start a sale.
                    </div>
                </div>

                {{-- Optional Customer Selector --}}
                <div class="pos-customer-wrap">
                    <label for="pos-customer-search" style="display:block;font-size:0.72rem;font-weight:600;color:#64748b;margin-bottom:3px;">Customer (Optional)</label>
                    <input type="hidden" id="pos-customer-id" value="">
                    <div id="pos-customer-input-box" class="pos-customer-input-box">
                        <input
                            type="text"
                            id="pos-customer-search"
                            class="pos-customer-input"
                            placeholder="Walk-in — search customer by name or phone..."
                            autocomplete="off"
                        >
                        <div id="pos-customer-results" class="pos-customer-results" role="listbox"></div>
                    </div>
                    <div id="pos-customer-selected" class="pos-customer-pill" style="display:none;">
                        <div class="pos-customer-pill-info">
                            <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
                                <strong id="pos-customer-pill-name"></strong>
                                <span id="pos-customer-premium-badge" class="pos-premium-badge" style="display:none;">&#9733; PREMIUM -{{ rtrim(rtrim(number_format((float) ($premiumDiscountPct ?? 10), 2, '.', ''), '0'), '.') }}%</span>
                            </div>
                            <span id="pos-customer-pill-meta"></span>
                        </div>
                        <div class="pos-customer-pill-actions">
                            <button type="button" id="pos-open-premium-btn" class="pos-premium-trigger-btn" title="Register or renew Premium membership">&#9733; Make Premium</button>
                            <button type="button" id="pos-customer-clear" class="pos-customer-clear" title="Revert to walk-in customer">&times;</button>
                        </div>
                    </div>

                    {{-- Inline Premium Membership Enrollment / Renewal Panel --}}
                    <div id="pos-premium-form" class="pos-premium-form" style="display:none;">
                        <div class="pos-quick-form-head">
                            <strong id="pos-premium-form-title" style="color:#92400e;">&#9733; Register Premium Member ({{ rtrim(rtrim(number_format((float) ($premiumDiscountPct ?? 10), 2, '.', ''), '0'), '.') }}% Off)</strong>
                            <button type="button" id="pos-premium-cancel" class="pos-quick-form-close" title="Cancel">&times;</button>
                        </div>
                        <div class="pos-premium-plan-grid" id="pos-premium-plan-grid">
                            @foreach(($premiumPlans ?? []) as $idx => $plan)
                                <button
                                    type="button"
                                    class="pos-premium-plan-btn{{ $idx === 0 ? ' is-active' : '' }}"
                                    data-plan-code="{{ $plan['code'] }}"
                                    data-plan-days="{{ $plan['duration_days'] }}"
                                    data-plan-fee="{{ $plan['fee'] }}"
                                >
                                    <span>{{ $plan['label'] }}</span>
                                    <strong>৳{{ number_format((float) $plan['fee'], 0) }}</strong>
                                </button>
                            @endforeach
                        </div>
                        <div class="pos-premium-inputs">
                            <div>
                                <label for="pos-premium-days">Duration (Days)</label>
                                <input type="number" id="pos-premium-days" class="pos-customer-input" min="1" max="3650" value="30">
                            </div>
                            <div>
                                <label for="pos-premium-fee">Fee Collected (৳)</label>
                                <input type="number" id="pos-premium-fee" class="pos-customer-input" min="1" step="0.01" value="500">
                            </div>
                            <div>
                                <label for="pos-premium-payment">Payment</label>
                                <select id="pos-premium-payment" class="pos-customer-input">
                                    <option value="cash">Cash</option>
                                    <option value="card">Card</option>
                                    <option value="mobile_banking">Mobile Banking</option>
                                </select>
                            </div>
                        </div>
                        @include('partials.payment-cash-box', ['prefix' => 'pos-prem', 'totalLabel' => 'Total'])
                        <div id="pos-premium-error" class="pos-quick-form-error" style="display:none;"></div>
                        <div class="pos-quick-form-actions">
                            <button type="button" id="pos-premium-cancel-btn" class="is-btn" style="padding:4px 10px;font-size:0.75rem;">Cancel</button>
                            <button type="button" id="pos-premium-save" class="pos-premium-save-btn is-pay-submit-btn" disabled>Collect Fee &amp; Activate</button>
                        </div>
                    </div>

                    <div id="pos-customer-quick-form" class="pos-customer-quick-form" style="display:none;">
                        <div class="pos-quick-form-head">
                            <strong>New Customer</strong>
                            <button type="button" id="pos-new-cust-cancel" class="pos-quick-form-close" title="Cancel">&times;</button>
                        </div>
                        <div class="pos-quick-form-fields">
                            <input type="text" id="pos-new-cust-name" class="pos-customer-input" placeholder="Customer full name *" maxlength="100" autocomplete="off">
                            <input type="text" id="pos-new-cust-phone" class="pos-customer-input" placeholder="Phone number *" maxlength="20" autocomplete="off">
                            <input type="email" id="pos-new-cust-email" class="pos-customer-input" placeholder="Email (optional)" maxlength="100" autocomplete="off">
                            <label class="pos-premium-optin">
                                <input type="checkbox" id="pos-new-cust-premium">
                                <span>&#9733; Register as Premium Member ({{ rtrim(rtrim(number_format((float) ($premiumDiscountPct ?? 10), 2, '.', ''), '0'), '.') }}% special discount)</span>
                            </label>
                            <div id="pos-new-cust-premium-wrap" style="display:none;">
                                <div class="pos-premium-inputs">
                                    <div>
                                        <label for="pos-new-cust-premium-days">Days</label>
                                        <input type="number" id="pos-new-cust-premium-days" class="pos-customer-input" min="1" max="3650" value="30">
                                    </div>
                                    <div>
                                        <label for="pos-new-cust-premium-fee">Fee (৳)</label>
                                        <input type="number" id="pos-new-cust-premium-fee" class="pos-customer-input" min="1" step="0.01" value="500">
                                    </div>
                                    <div>
                                        <label for="pos-new-cust-premium-payment">Method</label>
                                        <select id="pos-new-cust-premium-payment" class="pos-customer-input">
                                            <option value="cash">Cash</option>
                                            <option value="card">Card</option>
                                            <option value="mobile_banking">Mobile Banking</option>
                                        </select>
                                    </div>
                                </div>
                                @include('partials.payment-cash-box', ['prefix' => 'pos-new-prem', 'totalLabel' => 'Total'])
                            </div>
                        </div>
                        <div id="pos-new-cust-error" class="pos-quick-form-error" style="display:none;"></div>
                        <div class="pos-quick-form-actions">
                            <button type="button" id="pos-new-cust-cancel-btn" class="is-btn" style="padding:4px 10px;font-size:0.75rem;">Cancel</button>
                            <button type="button" id="pos-new-cust-save" class="is-btn is-btn-primary is-pay-submit-btn" style="padding:4px 12px;font-size:0.75rem;">Save &amp; Attach</button>
                        </div>
                    </div>
                </div>

                <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-bottom:0.85rem;">
                    <div>
                        <label for="pos-payment" style="display:block;font-size:0.72rem;font-weight:600;color:#64748b;margin-bottom:3px;">Payment</label>
                        <select id="pos-payment" style="width:100%;height:34px;border:1px solid #cbd5e1;border-radius:7px;padding:0 8px;font-size:0.82rem;background:#fff;">
                            <option value="cash">Cash</option>
                            <option value="card">Card</option>
                            <option value="mobile_banking">Mobile Banking</option>
                        </select>
                    </div>
                    <div>
                        <label for="pos-discount" style="display:block;font-size:0.72rem;font-weight:600;color:#64748b;margin-bottom:3px;">Discount (৳)</label>
                        <input type="number" id="pos-discount" min="0" step="1" value="0" style="width:100%;height:34px;border:1px solid #cbd5e1;border-radius:7px;padding:0 8px;font-size:0.82rem;font-family:var(--is-mono);">
                    </div>
                </div>

                <div class="pos-summary-line">
                    <span>Subtotal</span>
                    <span id="pos-subtotal" style="font-family:var(--is-mono);">৳0.00</span>
                </div>
                <div id="pos-premium-discount-row" class="pos-summary-line pos-summary-premium" style="display:none;">
                    <span id="pos-premium-discount-label">&#9733; Premium Discount ({{ rtrim(rtrim(number_format((float) ($premiumDiscountPct ?? 10), 2, '.', ''), '0'), '.') }}%)</span>
                    <span id="pos-premium-discount-amount" style="font-family:var(--is-mono);">-৳0.00</span>
                </div>
                <div class="pos-summary-total">
                    <span>Total</span>
                    <span id="pos-total">৳0.00</span>
                </div>

                <div id="pos-cash-box" class="pos-cash-box">
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;">
                        <label for="pos-cash-received" style="font-size:0.75rem;font-weight:600;color:#475569;">Cash Received (৳)</label>
                        <input type="number" id="pos-cash-received" min="0" step="0.01" placeholder="0" style="width:120px;height:32px;border:1px solid #cbd5e1;border-radius:7px;padding:0 8px;font-size:0.84rem;font-family:var(--is-mono);text-align:right;background:#fff;">
                    </div>
                    <div id="pos-change-line" class="pos-change-line is-ok">
                        <span>Change Due</span>
                        <span id="pos-change-amount">৳0.00</span>
                    </div>
                </div>

                <button type="button" id="pos-checkout-btn" class="is-btn is-btn-primary" style="width:100%;justify-content:center;padding:10px;font-size:0.9rem;" disabled>
                    Complete Sale [F9]
                </button>

                {{-- Sale Receipt Confirmation --}}
                <div id="pos-receipt-box" class="pos-receipt-box">
                    <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:6px;">
                        <strong style="color:#065f46;" id="pos-receipt-title">Sale Recorded</strong>
                        <button type="button" id="pos-print-receipt" class="is-btn" style="padding:3px 9px;font-size:0.74rem;">Print Receipt</button>
                    </div>
                    <div id="pos-receipt-details" style="color:#047857;"></div>
                </div>
            </div>
        </div>

        {{-- Hidden 80mm Thermal Receipt Template (shown only when printing) --}}
        <div id="pos-thermal-receipt" aria-hidden="true"></div>

        {{-- Recent POS Sales Live Feed --}}
        <div class="card" style="margin-top:1.25rem;padding:0;overflow:hidden;">
            <div style="padding:0.85rem 1.15rem;border-bottom:1px solid #e2e8f0;display:flex;justify-content:space-between;align-items:center;">
                <h3 style="margin:0;">Recent Branch Sales</h3>
                <a href="{{ route('reports.index') }}" class="is-btn" style="padding:4px 10px;font-size:0.76rem;">Verify in Reports &rarr;</a>
            </div>
            <div class="is-table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Invoice</th>
                            <th>Date</th>
                            <th>Items</th>
                            <th>Payment</th>
                            <th>Total</th>
                        </tr>
                    </thead>
                    <tbody id="pos-recent-tbody">
                        @forelse($recentSales as $sale)
                            <tr>
                                <td style="font-family:var(--is-mono);font-weight:600;">{{ $sale->invoice_no }}</td>
                                <td>{{ $sale->sale_date?->format('Y-m-d H:i') }}</td>
                                <td>{{ $sale->items_count }}</td>
                                <td style="text-transform:capitalize;">{{ str_replace('_', ' ', (string) $sale->payment_method) }}</td>
                                <td style="font-weight:700;font-family:var(--is-mono);color:#2563eb;">৳{{ number_format((float) $sale->total_amount, 2) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" style="text-align:center;color:#94a3b8;padding:1.5rem;">No sales recorded for this branch yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </main>

    @include('partials.footer')

    @php
        $posConfig = [
            'cashierName' => $user->name ?? 'Cashier',
            'initialProducts' => $initialProducts,
            'allCatalog' => $allCatalog ?? $initialProducts,
            'premiumPlans' => $premiumPlans ?? [],
            'premiumDiscountPct' => (float) ($premiumDiscountPct ?? 10.0),
        ];
    @endphp
    <script id="pos-config" type="application/json">@json($posConfig)</script>
    <script src="https://unpkg.com/@zxing/library@0.21.3/umd/index.min.js" defer></script>
    <script src="{{ asset('js/payment-box.js') }}?v={{ filemtime(public_path('js/payment-box.js')) }}" defer></script>
    <script src="{{ asset('js/pos.js') }}?v={{ filemtime(public_path('js/pos.js')) }}" defer></script>
</body>
</html>
