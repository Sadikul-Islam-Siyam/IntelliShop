<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Goods Receiving Terminal — IntelliShop</title>
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <link rel="stylesheet" href="{{ asset('css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('css/pos.css') }}?v={{ filemtime(public_path('css/pos.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/receiving.css') }}?v={{ filemtime(public_path('css/receiving.css')) }}">
</head>
<body>
    @include('partials.navbar')

    <main class="main-content" style="padding: 1.25rem 1.5rem 2.5rem;">
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:0.75rem;margin-bottom:1rem;">
            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                <h1 style="margin:0;">Goods Receiving Terminal</h1>
                <a href="{{ route('purchase-orders.index', ['status' => 'receivable']) }}" class="is-btn" style="padding:4px 10px;font-size:0.76rem;">Open Purchase Orders &rarr;</a>
            </div>
            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                <button type="button" id="rcv-manual-register-btn" class="is-btn" style="padding:5px 11px;font-size:0.76rem;">+ Register New Product</button>
                <label style="display:inline-flex;align-items:center;gap:5px;font-size:0.76rem;color:#475569;cursor:pointer;">
                    <input type="checkbox" id="rcv-beep-toggle" checked>
                    Beep
                </label>
                <label for="rcv-branch" style="font-size:0.78rem;font-weight:600;color:#475569;">Branch:</label>
                <select id="rcv-branch" style="height:34px;border-radius:7px;border:1px solid #cbd5e1;padding:0 10px;font-size:0.82rem;background:#fff;">
                    @foreach($branches as $b)
                        <option value="{{ $b->id }}" @selected($b->id == $selectedBranchId)>{{ $b->name }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="rcv-layout">
            {{-- Left: Barcode Scanner + Missing Product Registration --}}
            <div class="card" style="padding:1.15rem 1.25rem;">
                <div class="pos-scan-bar">
                    <div class="pos-input-wrap">
                        <input
                            type="text"
                            id="rcv-scan-input"
                            class="pos-scan-input"
                            placeholder="Scan or type incoming product barcode..."
                            autocomplete="off"
                            autofocus
                        >
                        <span class="pos-kbd">F2</span>
                    </div>
                    <button type="button" id="rcv-camera-btn" class="is-btn is-btn-primary" style="height:44px;padding:0 16px;border-radius:10px;display:inline-flex;align-items:center;gap:7px;">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/></svg>
                        <span id="rcv-camera-btn-label">Open Camera</span>
                    </button>
                </div>

                {{-- Idle Stage --}}
                <div id="rcv-idle-stage" class="pos-idle-stage">
                    <div class="pos-idle-icon" aria-hidden="true">
                        <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M16 16h6"/><path d="M19 13v6"/><path d="M21 10V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l2-1.14"/><path d="m7.5 4.27 9 5.15"/><polyline points="3.29 7 12 12 20.71 7"/><line x1="12" y1="22" x2="12" y2="12"/></svg>
                    </div>
                    <h3 class="pos-idle-title">Ready to receive incoming stock</h3>
                    <p class="pos-idle-sub">
                        Scan arriving cartons with your phone or laptop camera, or type a barcode above. If a barcode isn't in the catalog yet, you can register the product right here.
                    </p>
                    <button type="button" id="rcv-idle-start-btn" class="is-btn is-btn-primary" style="padding:9px 20px;border-radius:10px;font-size:0.86rem;">
                        Start Scanning
                    </button>
                </div>

                {{-- Live Camera Stage --}}
                <div id="rcv-camera-box" class="pos-camera-box">
                    <div class="pos-cam-toolbar">
                        <select id="rcv-camera-select" class="pos-cam-select" aria-label="Select camera">
                            <option value="">Looking for camera...</option>
                        </select>
                        <button type="button" id="rcv-camera-refresh" class="is-btn" style="padding:4px 10px;font-size:0.74rem;">Refresh</button>
                        <button type="button" id="rcv-camera-snap" class="is-btn is-btn-primary" style="padding:4px 11px;font-size:0.74rem;">Scan Now</button>
                        <button type="button" id="rcv-camera-close" class="is-btn" style="padding:4px 10px;font-size:0.74rem;">Done</button>
                    </div>

                    <div id="rcv-usb-wait" class="pos-usb-wait">
                        <div class="pos-usb-pulse" aria-hidden="true">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#38bdf8" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="2" width="14" height="20" rx="2" ry="2"/><line x1="12" y1="18" x2="12.01" y2="18"/></svg>
                        </div>
                        <div style="font-size:0.95rem;font-weight:700;color:#f8fafc;margin-bottom:5px;">Connect your phone camera</div>
                        <div style="font-size:0.8rem;color:#94a3b8;max-width:410px;margin:0 auto 1rem;line-height:1.5;">
                            Plug in your phone and open <strong>Iriun Webcam</strong>, or switch to your laptop camera below.
                        </div>
                        <div style="display:flex;justify-content:center;gap:8px;flex-wrap:wrap;">
                            <button type="button" id="rcv-usb-recheck-btn" class="is-btn is-btn-primary" style="padding:6px 14px;font-size:0.78rem;">Check Again</button>
                            <button type="button" id="rcv-use-webcam-btn" class="is-btn" style="padding:6px 14px;font-size:0.78rem;">Use Laptop Camera</button>
                        </div>
                    </div>

                    <div id="rcv-camera-reader" class="pos-camera-reader" style="position:relative;width:100%;height:280px;background:#020617;overflow:hidden;">
                        <video id="rcv-live-video" autoplay playsinline muted style="width:100%;height:100%;object-fit:cover;display:block;"></video>
                        <div id="rcv-scan-reticle" class="pos-scan-reticle"><div class="pos-scan-laser"></div></div>
                    </div>
                    <canvas id="rcv-capture-canvas" style="display:none;"></canvas>
                    <div id="rcv-cam-status" class="pos-cam-status">
                        <span>Hold a product barcode steady inside the frame.</span>
                        <span style="opacity:0.7;">Fast Scan</span>
                    </div>
                </div>

                {{-- Last Scanned Item Readout --}}
                <div id="rcv-last-strip" class="pos-last-strip"></div>

                {{-- Inline Missing Barcode / New Product Registration Panel --}}
                <div id="rcv-missing-panel" class="rcv-missing-panel" style="display:none;">
                    <div class="rcv-missing-head">
                        <h3 class="rcv-missing-title" id="rcv-missing-heading">Barcode Not Found — Register New Product</h3>
                        <button type="button" id="rcv-missing-close" class="pos-quick-form-close" title="Dismiss">&times;</button>
                    </div>
                    <p class="rcv-missing-sub" id="rcv-missing-subtext">
                        This barcode is not in the catalog yet. Register it below to add it to the database and immediately queue it for inventory intake.
                    </p>
                    <div class="rcv-reg-grid">
                        <div class="rcv-field">
                            <label for="rcv-reg-barcode">Barcode *</label>
                            <input type="text" id="rcv-reg-barcode" placeholder="e.g. 8941100555123" maxlength="50" autocomplete="off">
                        </div>
                        <div class="rcv-field">
                            <label for="rcv-reg-name">Product Name *</label>
                            <input type="text" id="rcv-reg-name" placeholder="e.g. Pran Frooto Mango 250 ml" maxlength="150" autocomplete="off">
                        </div>
                        <div class="rcv-field">
                            <label for="rcv-reg-category">Category</label>
                            <select id="rcv-reg-category">
                                <option value="">Select category...</option>
                                @foreach($categories as $c)
                                    <option value="{{ $c->id }}">{{ $c->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="rcv-field">
                            <label for="rcv-reg-brand">Brand</label>
                            <select id="rcv-reg-brand">
                                <option value="">Select brand (optional)</option>
                                @foreach($brands as $br)
                                    <option value="{{ $br->id }}">{{ $br->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="rcv-field">
                            <label for="rcv-reg-unit">Unit</label>
                            <select id="rcv-reg-unit">
                                <option value="">Select unit...</option>
                                @foreach($units as $u)
                                    <option value="{{ $u->id }}">{{ $u->name }}@if(!empty($u->abbreviation)) ({{ $u->abbreviation }})@endif</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="rcv-field">
                            <label for="rcv-reg-cost">Unit Cost Price (৳) *</label>
                            <input type="number" id="rcv-reg-cost" min="0" step="0.01" placeholder="e.g. 20.00">
                        </div>
                        <div class="rcv-field">
                            <label for="rcv-reg-sell">Selling Price (৳)</label>
                            <input type="number" id="rcv-reg-sell" min="0" step="0.01" placeholder="Auto (+20% if blank)">
                        </div>
                        <div class="rcv-field">
                            <label for="rcv-reg-shelf">Shelf Life (days)</label>
                            <input type="number" id="rcv-reg-shelf" min="1" max="3650" placeholder="e.g. 180">
                        </div>
                    </div>
                    <div style="margin-top:0.65rem;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:0.65rem;">
                        <label style="display:inline-flex;align-items:center;gap:6px;font-size:0.8rem;font-weight:600;color:#475569;cursor:pointer;">
                            <input type="checkbox" id="rcv-reg-expiry-tracked">
                            Expiry-tracked perishable product
                        </label>
                        <div style="display:flex;gap:0.5rem;">
                            <button type="button" id="rcv-reg-cancel-btn" class="is-btn" style="padding:5px 12px;font-size:0.78rem;">Cancel</button>
                            <button type="button" id="rcv-reg-save-btn" class="is-btn is-btn-primary" style="padding:5px 14px;font-size:0.78rem;">Register &amp; Add to Receiving</button>
                        </div>
                    </div>
                    <div id="rcv-reg-error" class="pos-quick-form-error" style="display:none;"></div>
                </div>
            </div>

            {{-- Right: Supplier Selector + Incoming Inventory Queue --}}
            <div class="card" style="padding:1rem 1.15rem;">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:0.75rem;">
                    <div style="display:flex;align-items:center;gap:8px;">
                        <h3 style="margin:0;">Incoming Stock</h3>
                        <span id="rcv-item-count" style="font-size:0.74rem;font-weight:700;padding:2px 8px;border-radius:999px;background:#ecfdf5;color:#047857;font-family:var(--is-mono);">0 items</span>
                    </div>
                    <button type="button" id="rcv-clear-queue" class="is-btn" style="padding:3px 9px;font-size:0.75rem;">Clear</button>
                </div>

                {{-- Supplier Selector (mirrors POS Customer Selector) --}}
                <div class="pos-customer-wrap" id="rcv-supplier-wrap">
                    <label for="rcv-supplier-search" style="display:block;font-size:0.72rem;font-weight:600;color:#64748b;margin-bottom:3px;">Supplier</label>
                    <input type="hidden" id="rcv-supplier-id" value="">
                    <div id="rcv-supplier-input-box" class="pos-customer-input-box">
                        <input
                            type="text"
                            id="rcv-supplier-search"
                            class="pos-customer-input"
                            placeholder="Select or search supplier by name or phone..."
                            autocomplete="off"
                        >
                        <div id="rcv-supplier-results" class="pos-customer-results" role="listbox"></div>
                    </div>
                    <div id="rcv-supplier-selected" class="pos-customer-pill" style="display:none;">
                        <div class="pos-customer-pill-info">
                            <strong id="rcv-supplier-pill-name"></strong>
                            <span id="rcv-supplier-pill-meta"></span>
                        </div>
                        <button type="button" id="rcv-supplier-clear" class="pos-customer-clear" title="Clear supplier">&times;</button>
                    </div>
                    <div id="rcv-supplier-quick-form" class="pos-customer-quick-form" style="display:none;">
                        <div class="pos-quick-form-head">
                            <strong>New Supplier</strong>
                            <button type="button" id="rcv-new-sup-cancel" class="pos-quick-form-close" title="Cancel">&times;</button>
                        </div>
                        <div class="pos-quick-form-fields">
                            <input type="text" id="rcv-new-sup-name" class="pos-customer-input" placeholder="Supplier company name *" maxlength="150" autocomplete="off">
                            <input type="text" id="rcv-new-sup-contact" class="pos-customer-input" placeholder="Contact person (optional)" maxlength="100" autocomplete="off">
                            <input type="text" id="rcv-new-sup-phone" class="pos-customer-input" placeholder="Phone number (optional)" maxlength="20" autocomplete="off">
                            <input type="email" id="rcv-new-sup-email" class="pos-customer-input" placeholder="Email (optional)" maxlength="100" autocomplete="off">
                        </div>
                        <div id="rcv-new-sup-error" class="pos-quick-form-error" style="display:none;"></div>
                        <div class="pos-quick-form-actions">
                            <button type="button" id="rcv-new-sup-cancel-btn" class="is-btn" style="padding:4px 10px;font-size:0.75rem;">Cancel</button>
                            <button type="button" id="rcv-new-sup-save" class="is-btn is-btn-primary" style="padding:4px 12px;font-size:0.75rem;">Save &amp; Attach</button>
                        </div>
                    </div>
                </div>

                {{-- Scanned Items Queue --}}
                <div id="rcv-items-list" class="rcv-queue-list">
                    <div style="text-align:center;color:#94a3b8;font-size:0.82rem;padding:2rem 0;">
                        Scan a barcode or enter one on the left to queue items for inventory intake.
                    </div>
                </div>

                <div style="margin-bottom:0.75rem;">
                    <label for="rcv-notes" style="display:block;font-size:0.72rem;font-weight:600;color:#64748b;margin-bottom:3px;">Delivery / Challan Notes (Optional)</label>
                    <input type="text" id="rcv-notes" class="pos-customer-input" placeholder="e.g. Challan #CH-8841 inspected at dock" maxlength="200">
                </div>

                <div class="pos-summary-line">
                    <span>Total Units to Add</span>
                    <span id="rcv-total-units" style="font-family:var(--is-mono);font-weight:700;">0 units</span>
                </div>
                <div class="pos-summary-total">
                    <span>Total Intake Cost</span>
                    <span id="rcv-total-cost">৳0.00</span>
                </div>

                <button type="button" id="rcv-submit-btn" class="is-btn rcv-submit-btn" disabled>
                    Add to Inventory [F9]
                </button>

                {{-- Confirmation Box --}}
                <div id="rcv-receipt-box" class="pos-receipt-box">
                    <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:6px;">
                        <strong style="color:#065f46;" id="rcv-receipt-title">Stock Added to Inventory</strong>
                    </div>
                    <div id="rcv-receipt-details" style="color:#047857;"></div>
                </div>
            </div>
        </div>

        {{-- Recent Goods Receipts Live Feed --}}
        <div class="card" style="margin-top:1.25rem;padding:0;overflow:hidden;">
            <div style="padding:0.85rem 1.15rem;border-bottom:1px solid #e2e8f0;display:flex;justify-content:space-between;align-items:center;">
                <h3 style="margin:0;">Recent Goods Receipts</h3>
                <a href="{{ route('purchase-orders.index') }}" class="is-btn" style="padding:4px 10px;font-size:0.76rem;">View Purchase Orders &rarr;</a>
            </div>
            <div class="is-table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Receipt #</th>
                            <th>Product</th>
                            <th>Supplier</th>
                            <th>Batch No</th>
                            <th>Expiry</th>
                            <th>Qty Added</th>
                            <th>Unit Cost</th>
                            <th>Received At</th>
                        </tr>
                    </thead>
                    <tbody id="rcv-recent-tbody">
                        @forelse($recentReceipts as $rec)
                            <tr>
                                <td style="font-family:var(--is-mono);font-weight:600;">#{{ $rec->id }}</td>
                                <td style="font-weight:600;">{{ $rec->product?->name ?? "Product #{$rec->product_id}" }}</td>
                                <td>{{ $rec->purchaseOrder?->supplier?->name ?? 'Direct Intake' }}</td>
                                <td style="font-family:var(--is-mono);font-size:0.78rem;">{{ $rec->batch_no ?: '—' }}</td>
                                <td>{{ $rec->expiry_date?->format('Y-m-d') ?? 'No Expiry' }}</td>
                                <td style="font-weight:700;color:#047857;font-family:var(--is-mono);">+{{ (int) $rec->quantity_received }}</td>
                                <td style="font-family:var(--is-mono);">৳{{ number_format((float) $rec->unit_cost, 2) }}</td>
                                <td>{{ $rec->received_at?->format('Y-m-d H:i') ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" style="text-align:center;color:#94a3b8;padding:1.5rem;">No goods receipts recorded yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </main>

    @include('partials.footer')

    @php
        $rcvConfig = [
            'allCatalog' => $allCatalog,
        ];
    @endphp
    <script id="rcv-config" type="application/json">@json($rcvConfig)</script>
    <script src="https://unpkg.com/@zxing/library@0.21.3/umd/index.min.js" defer></script>
    <script src="{{ asset('js/receiving.js') }}?v={{ filemtime(public_path('js/receiving.js')) }}" defer></script>
</body>
</html>
