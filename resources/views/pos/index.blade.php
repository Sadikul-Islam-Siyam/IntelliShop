<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Virtual POS Terminal — IntelliShop</title>
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <link rel="stylesheet" href="{{ asset('css/dashboard.css') }}">
    <style>
        .pos-layout {
            display: grid;
            grid-template-columns: minmax(0, 1.55fr) minmax(320px, 1fr);
            gap: 1.15rem;
            align-items: start;
        }
        @media (max-width: 980px) {
            .pos-layout { grid-template-columns: 1fr; }
        }
        .pos-scan-bar {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            align-items: center;
            margin-bottom: 0.9rem;
        }
        .pos-scan-input {
            flex: 1;
            min-width: 220px;
            height: 40px;
            padding: 0 12px;
            border: 1.5px solid #cbd5e1;
            border-radius: 8px;
            font-size: 0.88rem;
            background: #fff;
        }
        .pos-scan-input:focus {
            outline: none;
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.14);
        }
        .pos-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(175px, 1fr));
            gap: 0.65rem;
            max-height: 470px;
            overflow-y: auto;
            padding-right: 2px;
        }
        .pos-card {
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 0.72rem 0.8rem;
            background: #ffffff;
            text-align: left;
            cursor: pointer;
            display: flex;
            flex-direction: column;
            gap: 4px;
            transition: border-color 0.14s ease, transform 0.1s ease, box-shadow 0.14s ease;
        }
        .pos-card:hover:not(:disabled) {
            border-color: #2563eb;
            box-shadow: 0 3px 10px rgba(37, 99, 235, 0.1);
            transform: translateY(-1px);
        }
        .pos-card:disabled {
            opacity: 0.48;
            cursor: not-allowed;
            background: #f8fafc;
        }
        .pos-card-name {
            font-size: 0.82rem;
            font-weight: 600;
            color: #0f172a;
            line-height: 1.3;
        }
        .pos-card-sku {
            font-size: 0.71rem;
            font-family: var(--is-mono);
            color: #64748b;
        }
        .pos-card-foot {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 4px;
        }
        .pos-card-price {
            font-size: 0.84rem;
            font-weight: 700;
            font-family: var(--is-mono);
            color: #2563eb;
        }
        .pos-stock-pill {
            font-size: 0.69rem;
            font-weight: 600;
            font-family: var(--is-mono);
            padding: 2px 6px;
            border-radius: 999px;
            background: #ecfdf5;
            color: #047857;
        }
        .pos-stock-pill.is-low { background: #fffbeb; color: #b45309; }
        .pos-stock-pill.is-out { background: #fef2f2; color: #b91c1c; }

        .pos-cart-list {
            display: flex;
            flex-direction: column;
            gap: 8px;
            max-height: 290px;
            overflow-y: auto;
            margin-bottom: 0.9rem;
        }
        .pos-cart-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            padding: 8px 10px;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            background: #f8fafc;
        }
        .pos-qty-ctrl {
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }
        .pos-qty-btn {
            width: 24px;
            height: 24px;
            border-radius: 6px;
            border: 1px solid #cbd5e1;
            background: #fff;
            font-weight: 700;
            cursor: pointer;
            line-height: 1;
        }
        .pos-qty-btn:hover { border-color: #2563eb; color: #2563eb; }
        .pos-summary-line {
            display: flex;
            justify-content: space-between;
            font-size: 0.84rem;
            color: #475569;
            margin-bottom: 6px;
        }
        .pos-summary-total {
            display: flex;
            justify-content: space-between;
            font-size: 1.08rem;
            font-weight: 800;
            color: #0f172a;
            padding-top: 8px;
            border-top: 1px solid #e2e8f0;
            margin-bottom: 0.9rem;
            font-family: var(--is-mono);
        }
        .pos-receipt-box {
            display: none;
            margin-top: 0.9rem;
            padding: 0.9rem 1rem;
            border-radius: 10px;
            border: 1px solid #a7f3d0;
            background: #ecfdf5;
            font-size: 0.81rem;
        }
        .pos-receipt-box.is-show { display: block; }
        .pos-json-pre {
            margin-top: 8px;
            padding: 10px;
            border-radius: 8px;
            background: #0f172a;
            color: #e2e8f0;
            font-size: 0.72rem;
            font-family: var(--is-mono);
            overflow-x: auto;
            max-height: 220px;
            display: none;
        }
        .pos-json-pre.is-show { display: block; }
    </style>
</head>
<body>
    @include('partials.navbar')

    <main class="main-content" style="padding: 1.25rem 1.5rem 2.5rem;">
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:0.75rem;margin-bottom:1rem;">
            <div>
                <h1 style="margin:0;">Virtual POS Terminal</h1>
                <div style="font-size:0.8rem;color:#64748b;margin-top:2px;">
                    Simulates a physical POS machine posting live walk-in sales to <code>POST /api/v1/pos/sales</code> &amp; auto-deducting branch stock.
                </div>
            </div>
            <div style="display:flex;align-items:center;gap:8px;">
                <label for="pos-branch" style="font-size:0.78rem;font-weight:600;color:#475569;">Branch:</label>
                <select id="pos-branch" style="height:34px;border-radius:7px;border:1px solid #cbd5e1;padding:0 10px;font-size:0.82rem;background:#fff;">
                    @foreach($branches as $b)
                        <option value="{{ $b->id }}" @selected($b->id == $selectedBranchId)>{{ $b->name }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="pos-layout">
            {{-- Left: Barcode Scanner + Product Grid --}}
            <div class="card" style="padding:1rem 1.1rem;">
                <div class="pos-scan-bar">
                    <input
                        type="text"
                        id="pos-scan-input"
                        class="pos-scan-input"
                        placeholder="Scan barcode, type SKU or product name, press Enter..."
                        autocomplete="off"
                        autofocus
                    >
                    <button type="button" id="pos-sim-scan" class="is-btn" title="Simulate scanning a random in-stock barcode">
                        Simulate Scan
                    </button>
                </div>

                <div id="pos-product-grid" class="pos-grid"></div>
            </div>

            {{-- Right: Walk-In Sale Cart + Checkout --}}
            <div class="card" style="padding:1rem 1.15rem;">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:0.75rem;">
                    <h3 style="margin:0;">Current Sale</h3>
                    <button type="button" id="pos-clear-cart" class="is-btn" style="padding:3px 9px;font-size:0.75rem;">Clear</button>
                </div>

                <div id="pos-cart-list" class="pos-cart-list">
                    <div style="text-align:center;color:#94a3b8;font-size:0.82rem;padding:2rem 0;">
                        Scan a barcode or click a product to start a sale.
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
                <div class="pos-summary-total">
                    <span>Total</span>
                    <span id="pos-total">৳0.00</span>
                </div>

                <button type="button" id="pos-checkout-btn" class="is-btn is-btn-primary" style="width:100%;justify-content:center;padding:10px;font-size:0.9rem;" disabled>
                    Complete Sale &amp; Deduct Stock
                </button>

                {{-- Live DB Confirmation & Raw POS API Inspector --}}
                <div id="pos-receipt-box" class="pos-receipt-box">
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;">
                        <strong style="color:#065f46;" id="pos-receipt-title">Sale Recorded</strong>
                        <button type="button" id="pos-toggle-json" class="is-btn" style="padding:2px 8px;font-size:0.72rem;">View API JSON</button>
                    </div>
                    <div id="pos-receipt-details" style="color:#047857;"></div>
                    <pre id="pos-json-pre" class="pos-json-pre"></pre>
                </div>
            </div>
        </div>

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

    <script>
        (function () {
            const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            const branchSel = document.getElementById('pos-branch');
            const scanInput = document.getElementById('pos-scan-input');
            const simScanBtn = document.getElementById('pos-sim-scan');
            const gridEl = document.getElementById('pos-product-grid');
            const cartEl = document.getElementById('pos-cart-list');
            const clearBtn = document.getElementById('pos-clear-cart');
            const paymentSel = document.getElementById('pos-payment');
            const discountIn = document.getElementById('pos-discount');
            const subtotalEl = document.getElementById('pos-subtotal');
            const totalEl = document.getElementById('pos-total');
            const checkoutBtn = document.getElementById('pos-checkout-btn');
            const receiptBox = document.getElementById('pos-receipt-box');
            const receiptTitle = document.getElementById('pos-receipt-title');
            const receiptDetails = document.getElementById('pos-receipt-details');
            const toggleJsonBtn = document.getElementById('pos-toggle-json');
            const jsonPre = document.getElementById('pos-json-pre');
            const recentTbody = document.getElementById('pos-recent-tbody');

            let products = @json($initialProducts);
            const cart = new Map(); // productId -> { product, qty }

            function fmt(n) {
                return '৳' + Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            }

            function esc(str) {
                return String(str ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
            }

            function renderGrid() {
                if (!products.length) {
                    gridEl.innerHTML = `<div style="grid-column:1/-1;text-align:center;color:#94a3b8;padding:2rem;">No matching products found.</div>`;
                    return;
                }
                gridEl.innerHTML = products.map((p) => {
                    const out = p.on_hand <= 0;
                    const cls = out ? 'is-out' : (p.on_hand <= 10 ? 'is-low' : '');
                    return `
                        <button type="button" class="pos-card" data-add-id="${p.id}" ${out ? 'disabled' : ''}>
                            <div class="pos-card-name">${esc(p.name)}</div>
                            <div class="pos-card-sku">${esc(p.barcode || p.sku || '')}</div>
                            <div class="pos-card-foot">
                                <span class="pos-card-price">${fmt(p.selling_price)}</span>
                                <span class="pos-stock-pill ${cls}">${out ? 'Out' : p.on_hand + ' left'}</span>
                            </div>
                        </button>
                    `;
                }).join('');
            }

            function renderCart() {
                if (cart.size === 0) {
                    cartEl.innerHTML = `<div style="text-align:center;color:#94a3b8;font-size:0.82rem;padding:2rem 0;">Scan a barcode or click a product to start a sale.</div>`;
                    subtotalEl.textContent = fmt(0);
                    totalEl.textContent = fmt(0);
                    checkoutBtn.disabled = true;
                    return;
                }

                let subtotal = 0;
                const rows = [];
                cart.forEach((entry, id) => {
                    const lineTotal = entry.qty * entry.product.selling_price;
                    subtotal += lineTotal;
                    rows.push(`
                        <div class="pos-cart-row">
                            <div style="min-width:0;">
                                <div style="font-size:0.82rem;font-weight:600;color:#0f172a;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${esc(entry.product.name)}</div>
                                <div style="font-size:0.72rem;color:#64748b;font-family:var(--is-mono);">${fmt(entry.product.selling_price)} &times; ${entry.qty} = ${fmt(lineTotal)}</div>
                            </div>
                            <div class="pos-qty-ctrl">
                                <button type="button" class="pos-qty-btn" data-dec="${id}">-</button>
                                <span style="min-width:20px;text-align:center;font-size:0.8rem;font-family:var(--is-mono);font-weight:700;">${entry.qty}</span>
                                <button type="button" class="pos-qty-btn" data-inc="${id}">+</button>
                                <button type="button" class="pos-qty-btn" data-rem="${id}" style="color:#dc2626;">&times;</button>
                            </div>
                        </div>
                    `);
                });

                const disc = Math.max(0, Math.min(subtotal, Number(discountIn.value || 0)));
                const total = Math.max(0, subtotal - disc);

                cartEl.innerHTML = rows.join('');
                subtotalEl.textContent = fmt(subtotal);
                totalEl.textContent = fmt(total);
                checkoutBtn.disabled = false;
            }

            function addToCart(product) {
                if (!product || product.on_hand <= 0) {
                    window.IntelliShopUX?.toast(`${product?.name || 'Item'} is out of stock.`, 'error');
                    return;
                }
                const existing = cart.get(product.id);
                const nextQty = existing ? existing.qty + 1 : 1;
                if (nextQty > product.on_hand) {
                    window.IntelliShopUX?.toast(`Only ${product.on_hand} units available for ${product.name}.`, 'error');
                    return;
                }
                cart.set(product.id, { product, qty: nextQty });
                renderCart();
            }

            async function loadProducts(q = '') {
                const url = new URL("{{ route('api.v1.pos.products') }}", window.location.origin);
                url.searchParams.set('branch_id', branchSel.value);
                if (q) url.searchParams.set('q', q);

                const res = await fetch(url.toString(), {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                });
                if (!res.ok) return;
                const json = await res.json();
                products = json.data || [];
                renderGrid();
            }

            gridEl.addEventListener('click', (e) => {
                const btn = e.target.closest('[data-add-id]');
                if (!btn) return;
                const id = Number(btn.getAttribute('data-add-id'));
                const prod = products.find((p) => p.id === id);
                if (prod) addToCart(prod);
            });

            cartEl.addEventListener('click', (e) => {
                const inc = e.target.closest('[data-inc]');
                const dec = e.target.closest('[data-dec]');
                const rem = e.target.closest('[data-rem]');
                if (inc) {
                    const id = Number(inc.getAttribute('data-inc'));
                    const entry = cart.get(id);
                    if (entry) addToCart(entry.product);
                } else if (dec) {
                    const id = Number(dec.getAttribute('data-dec'));
                    const entry = cart.get(id);
                    if (entry) {
                        if (entry.qty <= 1) cart.delete(id);
                        else entry.qty -= 1;
                        renderCart();
                    }
                } else if (rem) {
                    cart.delete(Number(rem.getAttribute('data-rem')));
                    renderCart();
                }
            });

            clearBtn.addEventListener('click', () => {
                cart.clear();
                renderCart();
            });

            discountIn.addEventListener('input', renderCart);

            branchSel.addEventListener('change', () => {
                cart.clear();
                renderCart();
                loadProducts(scanInput.value.trim());
            });

            let searchTimer = null;
            scanInput.addEventListener('input', () => {
                clearTimeout(searchTimer);
                searchTimer = setTimeout(() => loadProducts(scanInput.value.trim()), 180);
            });

            // Enter key: instant barcode/SKU scan match (works with real USB barcode scanners!)
            scanInput.addEventListener('keydown', async (e) => {
                if (e.key !== 'Enter') return;
                e.preventDefault();
                const code = scanInput.value.trim();
                if (!code) return;
                await loadProducts(code);
                const exact = products.find((p) => (p.barcode && p.barcode.toLowerCase() === code.toLowerCase()) || (p.sku && p.sku.toLowerCase() === code.toLowerCase())) || (products.length === 1 ? products[0] : null);
                if (exact) {
                    addToCart(exact);
                    scanInput.value = '';
                    loadProducts('');
                }
            });

            simScanBtn.addEventListener('click', () => {
                const inStock = products.filter((p) => p.on_hand > 0);
                if (!inStock.length) {
                    window.IntelliShopUX?.toast('No in-stock products available in current list.', 'error');
                    return;
                }
                const picked = inStock[Math.floor(Math.random() * inStock.length)];
                addToCart(picked);
                window.IntelliShopUX?.toast(`Scanned ${picked.name} (${picked.barcode || picked.sku})`, 'success', 2000);
            });

            toggleJsonBtn.addEventListener('click', () => {
                jsonPre.classList.toggle('is-show');
            });

            checkoutBtn.addEventListener('click', async () => {
                if (cart.size === 0) return;

                const payload = {
                    branch_id: Number(branchSel.value),
                    payment_method: paymentSel.value,
                    discount_amount: Number(discountIn.value || 0),
                    items: Array.from(cart.values()).map((entry) => ({
                        product_id: entry.product.id,
                        sku: entry.product.sku,
                        barcode: entry.product.barcode,
                        quantity: entry.qty,
                    })),
                };

                const origText = checkoutBtn.textContent;
                checkoutBtn.disabled = true;
                checkoutBtn.innerHTML = '<span class="is-spinner"></span>Recording Sale...';

                try {
                    const res = await fetch("{{ route('api.v1.pos.sales.store') }}", {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrf,
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        body: JSON.stringify(payload),
                        credentials: 'same-origin',
                    });

                    const json = await res.json();
                    if (!res.ok) {
                        const firstErr = json.errors ? Object.values(json.errors).flat()[0] : json.message;
                        window.IntelliShopUX?.toast(firstErr || 'Sale failed.', 'error');
                        return;
                    }

                    const data = json.data;
                    const sale = data.sale;

                    // Update live local stock badges immediately
                    (data.items || []).forEach((it) => {
                        const p = products.find((x) => x.id === it.product_id);
                        if (p) p.on_hand = it.stock_after;
                    });
                    renderGrid();

                    // Show receipt + exact stock deduction confirmation
                    receiptTitle.textContent = `✓ ${sale.invoice_no} — ${fmt(sale.total_amount)}`;
                    receiptDetails.innerHTML = (data.items || []).map((it) =>
                        `<div>${esc(it.name)} &times; ${it.quantity}: Stock <strong>${it.stock_before} &rarr; ${it.stock_after}</strong></div>`
                    ).join('');
                    jsonPre.textContent = JSON.stringify({ request: payload, response: data }, null, 2);
                    receiptBox.classList.add('is-show');

                    // Prepend to Recent Sales table live
                    const emptyRow = recentTbody.querySelector('td[colspan]');
                    if (emptyRow) recentTbody.innerHTML = '';
                    const tr = document.createElement('tr');
                    tr.innerHTML = `
                        <td style="font-family:var(--is-mono);font-weight:600;">${esc(sale.invoice_no)}</td>
                        <td>${esc((sale.sale_date || '').slice(0, 16))}</td>
                        <td>${(data.items || []).length}</td>
                        <td style="text-transform:capitalize;">${esc(String(sale.payment_method || '').replace('_', ' '))}</td>
                        <td style="font-weight:700;font-family:var(--is-mono);color:#2563eb;">${fmt(sale.total_amount)}</td>
                    `;
                    recentTbody.prepend(tr);

                    cart.clear();
                    discountIn.value = '0';
                    renderCart();
                    window.IntelliShopUX?.toast(`Sale ${sale.invoice_no} saved & stock deducted!`, 'success');
                    scanInput.focus();
                } catch (err) {
                    window.IntelliShopUX?.toast('Network error submitting POS sale.', 'error');
                } finally {
                    checkoutBtn.disabled = cart.size === 0;
                    checkoutBtn.textContent = origText;
                }
            });

            renderGrid();
            renderCart();
        })();
    </script>
</body>
</html>
