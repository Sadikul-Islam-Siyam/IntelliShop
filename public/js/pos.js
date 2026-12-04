(function () {
    const configEl = document.getElementById('pos-config');
    let config = {};
    if (configEl) {
        try {
            config = JSON.parse(configEl.textContent || '{}');
        } catch (_) {
            config = {};
        }
    }

    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const cashierName = config.cashierName || 'Cashier';
    const branchSel = document.getElementById('pos-branch');
    const scanInput = document.getElementById('pos-scan-input');
    const cameraBtn = document.getElementById('pos-camera-btn');
    const cameraBtnLabel = document.getElementById('pos-camera-btn-label');
    const idleStage = document.getElementById('pos-idle-stage');
    const idleStartBtn = document.getElementById('pos-idle-start-btn');
    const lastStripEl = document.getElementById('pos-last-strip');
    const cameraBox = document.getElementById('pos-camera-box');
    const cameraSelect = document.getElementById('pos-camera-select');
    const cameraRefreshBtn = document.getElementById('pos-camera-refresh');
    const cameraSnapBtn = document.getElementById('pos-camera-snap');
    const cameraCloseBtn = document.getElementById('pos-camera-close');
    const usbWaitBox = document.getElementById('pos-usb-wait');
    const useWebcamBtn = document.getElementById('pos-use-webcam-btn');
    const usbRecheckBtn = document.getElementById('pos-usb-recheck-btn');
    const cameraReaderWrap = document.getElementById('pos-camera-reader');
    const scanReticle = document.getElementById('pos-scan-reticle');
    const liveVideo = document.getElementById('pos-live-video');
    const captureCanvas = document.getElementById('pos-capture-canvas');
    const camStatusEl = document.getElementById('pos-cam-status');
    const beepToggle = document.getElementById('pos-beep-toggle');
    const autoPrintToggle = document.getElementById('pos-autoprint-toggle');
    const cartEl = document.getElementById('pos-cart-list');
    const itemCountEl = document.getElementById('pos-item-count');
    const clearBtn = document.getElementById('pos-clear-cart');
    const customerIdIn = document.getElementById('pos-customer-id');
    const customerInputBox = document.getElementById('pos-customer-input-box');
    const customerSearchIn = document.getElementById('pos-customer-search');
    const customerResultsEl = document.getElementById('pos-customer-results');
    const customerSelectedEl = document.getElementById('pos-customer-selected');
    const customerPillNameEl = document.getElementById('pos-customer-pill-name');
    const customerPillMetaEl = document.getElementById('pos-customer-pill-meta');
    const customerPremiumBadgeEl = document.getElementById('pos-customer-premium-badge');
    const openPremiumBtn = document.getElementById('pos-open-premium-btn');
    const customerClearBtn = document.getElementById('pos-customer-clear');
    const premiumFormEl = document.getElementById('pos-premium-form');
    const premiumFormTitleEl = document.getElementById('pos-premium-form-title');
    const premiumPlanGridEl = document.getElementById('pos-premium-plan-grid');
    const premiumDaysIn = document.getElementById('pos-premium-days');
    const premiumFeeIn = document.getElementById('pos-premium-fee');
    const premiumPaymentSel = document.getElementById('pos-premium-payment');
    const premiumErrorEl = document.getElementById('pos-premium-error');
    const premiumSaveBtn = document.getElementById('pos-premium-save');
    const premiumCancelX = document.getElementById('pos-premium-cancel');
    const premiumCancelBtn = document.getElementById('pos-premium-cancel-btn');
    const customerQuickForm = document.getElementById('pos-customer-quick-form');
    const newCustNameIn = document.getElementById('pos-new-cust-name');
    const newCustPhoneIn = document.getElementById('pos-new-cust-phone');
    const newCustEmailIn = document.getElementById('pos-new-cust-email');
    const newCustPremiumChk = document.getElementById('pos-new-cust-premium');
    const newCustPremiumFields = document.getElementById('pos-new-cust-premium-wrap');
    const newCustPremiumDaysIn = document.getElementById('pos-new-cust-premium-days');
    const newCustPremiumFeeIn = document.getElementById('pos-new-cust-premium-fee');
    const newCustPremiumPaymentSel = document.getElementById('pos-new-cust-premium-payment');
    const newCustErrorEl = document.getElementById('pos-new-cust-error');
    const newCustSaveBtn = document.getElementById('pos-new-cust-save');
    const newCustCancelX = document.getElementById('pos-new-cust-cancel');
    const newCustCancelBtn = document.getElementById('pos-new-cust-cancel-btn');
    const paymentSel = document.getElementById('pos-payment');
    const discountIn = document.getElementById('pos-discount');
    const subtotalEl = document.getElementById('pos-subtotal');
    const premiumDiscountRowEl = document.getElementById('pos-premium-discount-row');
    const premiumDiscountLabelEl = document.getElementById('pos-premium-discount-label');
    const premiumDiscountAmountEl = document.getElementById('pos-premium-discount-amount');
    const totalEl = document.getElementById('pos-total');
    const cashBox = document.getElementById('pos-cash-box');
    const cashReceivedIn = document.getElementById('pos-cash-received');
    const changeLine = document.getElementById('pos-change-line');
    const changeAmountEl = document.getElementById('pos-change-amount');
    const checkoutBtn = document.getElementById('pos-checkout-btn');
    const receiptBox = document.getElementById('pos-receipt-box');
    const receiptTitle = document.getElementById('pos-receipt-title');
    const receiptDetails = document.getElementById('pos-receipt-details');
    const printReceiptBtn = document.getElementById('pos-print-receipt');
    const thermalReceiptEl = document.getElementById('pos-thermal-receipt');
    const recentTbody = document.getElementById('pos-recent-tbody');

    let products = Array.isArray(config.initialProducts) ? config.initialProducts : [];
    let allCatalog = Array.isArray(config.allCatalog) ? config.allCatalog : products;
    const barcodeIndex = new Map();
    const productById = new Map();

    function rebuildBarcodeIndex(list) {
        barcodeIndex.clear();
        productById.clear();
        (list || []).forEach((p) => {
            productById.set(p.id, p);
            if (p.barcode) barcodeIndex.set(String(p.barcode).toLowerCase(), p);
            if (p.sku) barcodeIndex.set(String(p.sku).toLowerCase(), p);
        });
    }
    rebuildBarcodeIndex(allCatalog);

    const cart = new Map(); // productId -> { product, qty }
    const defaultPremiumDiscountPct = Number(config.premiumDiscountPct ?? 10);
    let selectedCustomer = null;
    let selectedPremiumPlanCode = 'monthly';
    let currentTotal = 0;
    let lastScannedId = null;
    let audioCtx = null;

    function isSelectedCustomerPremium() {
        return Boolean(selectedCustomer && selectedCustomer.is_active_premium);
    }

    function activePremiumDiscountPct() {
        if (!isSelectedCustomerPremium()) return 0;
        const pct = Number(selectedCustomer.premium_discount_pct ?? defaultPremiumDiscountPct);
        return Number.isFinite(pct) && pct > 0 ? pct : defaultPremiumDiscountPct;
    }

    // Iriun Webcam high-speed scanner state
    const IRIUN_REGEX = /iriun/i;
    const IRIUN_ID_STORAGE_KEY = 'intellishop_iriun_device_id';
    let cachedIriunDeviceId = '';
    try { cachedIriunDeviceId = localStorage.getItem(IRIUN_ID_STORAGE_KEY) || ''; } catch (_) {}
    let mediaStream = null;
    let cameraActive = false;
    let waitingForIriun = false;
    let iriunWaitTimer = null;
    let nativeDetector = null;
    let fastLoopTimer = null;
    let fastLoopInFlight = false;
    let zxingReader = null;
    let apiLoopTimer = null;
    let apiInFlight = false;
    let lastBarcode = '';
    let lastBarcodeAt = 0;
    let activeEngineLabel = 'Fast Scan';

    // Supershop Audio Feedback (Web Audio API)
    function playTone(freq, durationMs, type = 'sine', volume = 0.12) {
        if (!beepToggle?.checked) return;
        try {
            audioCtx = audioCtx || new (window.AudioContext || window.webkitAudioContext)();
            if (audioCtx.state === 'suspended') audioCtx.resume();
            const osc = audioCtx.createOscillator();
            const gain = audioCtx.createGain();
            osc.type = type;
            osc.frequency.value = freq;
            gain.gain.value = volume;
            osc.connect(gain);
            gain.connect(audioCtx.destination);
            osc.start();
            osc.stop(audioCtx.currentTime + durationMs / 1000);
        } catch (_) {}
    }

    function beepSuccess() {
        playTone(1380, 75, 'sine', 0.14);
    }

    function beepError() {
        playTone(260, 110, 'square', 0.08);
        setTimeout(() => playTone(210, 140, 'square', 0.08), 130);
    }

    function beepCheckout() {
        playTone(1046, 70, 'sine', 0.12);
        setTimeout(() => playTone(1568, 120, 'sine', 0.12), 85);
    }

    function fmt(n) {
        return '৳' + Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function esc(str) {
        return String(str ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }

    function hasSufficientCash() {
        if (paymentSel.value !== 'cash') return true;
        if (currentTotal <= 0) return true;
        const raw = String(cashReceivedIn.value ?? '').trim();
        if (raw === '') return false;
        const received = Number(raw);
        if (!Number.isFinite(received)) return false;
        return Math.round(received * 100) >= Math.round(currentTotal * 100);
    }

    function canCompleteSale() {
        return cart.size > 0 && hasSufficientCash();
    }

    function updateCheckoutButton() {
        const ready = canCompleteSale();
        checkoutBtn.disabled = !ready;
        if (cart.size === 0) {
            checkoutBtn.title = 'Add at least one item to complete a sale.';
        } else if (paymentSel.value === 'cash' && !hasSufficientCash()) {
            checkoutBtn.title = `Enter at least ${fmt(currentTotal)} in Cash Received to complete this sale.`;
        } else {
            checkoutBtn.title = 'Complete Sale [F9]';
        }
    }

    function updateChangeDue() {
        const isCash = paymentSel.value === 'cash';
        cashBox.style.display = isCash ? 'block' : 'none';
        if (!isCash) {
            updateCheckoutButton();
            return;
        }

        const raw = String(cashReceivedIn.value ?? '').trim();
        if (cart.size === 0 || currentTotal <= 0) {
            changeLine.className = 'pos-change-line is-ok';
            changeAmountEl.textContent = fmt(0);
            updateCheckoutButton();
            return;
        }

        if (raw === '') {
            changeLine.className = 'pos-change-line is-short';
            changeAmountEl.textContent = `Enter ≥ ${fmt(currentTotal)}`;
            updateCheckoutButton();
            return;
        }

        const received = Number(raw);
        const diffCents = Math.round(received * 100) - Math.round(currentTotal * 100);
        if (!Number.isFinite(received) || diffCents < 0) {
            const shortAmt = Number.isFinite(received) ? Math.abs(diffCents) / 100 : currentTotal;
            changeLine.className = 'pos-change-line is-short';
            changeAmountEl.textContent = `Short ${fmt(shortAmt)}`;
        } else {
            changeLine.className = 'pos-change-line is-ok';
            changeAmountEl.textContent = fmt(diffCents / 100);
        }
        updateCheckoutButton();
    }

    function renderCart() {
        if (cart.size === 0) {
            cartEl.innerHTML = `<div style="text-align:center;color:#94a3b8;font-size:0.82rem;padding:2rem 0;">Scan a barcode or enter one above to start a sale.</div>`;
            itemCountEl.textContent = '0 items';
            subtotalEl.textContent = fmt(0);
            if (premiumDiscountRowEl) premiumDiscountRowEl.style.display = 'none';
            totalEl.textContent = fmt(0);
            currentTotal = 0;
            checkoutBtn.disabled = true;
            updateChangeDue();
            return;
        }

        let subtotal = 0;
        let totalUnits = 0;
        const rows = [];
        cart.forEach((entry, id) => {
            const lineTotal = entry.qty * entry.product.selling_price;
            subtotal += lineTotal;
            totalUnits += entry.qty;
            const flashClass = id === lastScannedId ? ' pos-scan-flash' : '';
            rows.push(`
                <div class="pos-cart-row${flashClass}">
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

        const premPct = activePremiumDiscountPct();
        const premDisc = premPct > 0 ? Math.round(subtotal * (premPct / 100) * 100) / 100 : 0;
        const manualDisc = Math.max(0, Number(discountIn.value || 0));
        const totalDisc = Math.min(subtotal, Math.round((premDisc + manualDisc) * 100) / 100);
        const total = Math.max(0, Math.round((subtotal - totalDisc) * 100) / 100);
        currentTotal = total;

        if (premiumDiscountRowEl) {
            if (premDisc > 0) {
                if (premiumDiscountLabelEl) premiumDiscountLabelEl.innerHTML = `&#9733; Premium Discount (${premPct}%)`;
                if (premiumDiscountAmountEl) premiumDiscountAmountEl.textContent = `-${fmt(premDisc)}`;
                premiumDiscountRowEl.style.display = 'flex';
            } else {
                premiumDiscountRowEl.style.display = 'none';
            }
        }

        cartEl.innerHTML = rows.join('');
        itemCountEl.textContent = `${totalUnits} ${totalUnits === 1 ? 'item' : 'items'}`;
        subtotalEl.textContent = fmt(subtotal);
        totalEl.textContent = fmt(total);
        lastScannedId = null;
        updateChangeDue();
    }

    function addToCart(product, addQty = 1) {
        const qtyToAdd = Math.max(1, parseInt(addQty, 10) || 1);
        if (!product || product.on_hand <= 0) {
            beepError();
            window.IntelliShopUX?.toast(`${product?.name || 'Item'} is out of stock.`, 'error');
            return false;
        }
        const existing = cart.get(product.id);
        const nextQty = (existing ? existing.qty : 0) + qtyToAdd;
        if (nextQty > product.on_hand) {
            beepError();
            window.IntelliShopUX?.toast(`Only ${product.on_hand} units available for ${product.name}.`, 'error');
            return false;
        }
        cart.set(product.id, { product, qty: nextQty });
        lastScannedId = product.id;
        if (lastStripEl) {
            lastStripEl.className = 'pos-last-strip is-active';
            lastStripEl.innerHTML = `
                <div class="pos-last-item-row">
                    <div>
                        <div style="font-size:0.7rem;font-weight:700;text-transform:uppercase;letter-spacing:0.04em;color:#059669;">Last Scanned</div>
                        <div style="font-size:0.9rem;font-weight:700;color:#064e3b;">${esc(product.name)}</div>
                        <div style="font-size:0.74rem;color:#047857;font-family:var(--is-mono);">${esc(product.barcode || product.sku || '')} &middot; ${product.on_hand} in stock</div>
                    </div>
                    <div style="text-align:right;">
                        <div style="font-size:1rem;font-weight:800;color:#065f46;font-family:var(--is-mono);">${fmt(product.selling_price)}</div>
                        <div style="font-size:0.73rem;color:#047857;">In cart: <strong>${nextQty}</strong></div>
                    </div>
                </div>
            `;
        }
        beepSuccess();
        renderCart();
        return true;
    }

    async function loadProducts(q = '') {
        const url = new URL('/api/intellishop/pos/products', window.location.origin);
        url.searchParams.set('branch_id', branchSel.value);
        if (q) url.searchParams.set('q', q);

        const res = await fetch(url.toString(), {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
        });
        if (!res.ok) return;
        const json = await res.json();
        products = json.data || [];
        products.forEach((p) => {
            productById.set(p.id, p);
            if (p.barcode) barcodeIndex.set(String(p.barcode).toLowerCase(), p);
            if (p.sku) barcodeIndex.set(String(p.sku).toLowerCase(), p);
        });
    }

    async function refreshBranchCatalog() {
        const url = new URL('/api/intellishop/pos/products', window.location.origin);
        url.searchParams.set('branch_id', branchSel.value);
        url.searchParams.set('all', '1');
        const res = await fetch(url.toString(), {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
        });
        if (!res.ok) return;
        const json = await res.json();
        allCatalog = json.data || [];
        rebuildBarcodeIndex(allCatalog);
        products = allCatalog;
    }

    // =========================================================================
    // High-Speed Iriun Webcam Scanner
    // =========================================================================
    function setCamStatus(text, cls = '') {
        camStatusEl.className = 'pos-cam-status' + (cls ? ' ' + cls : '');
        camStatusEl.innerHTML = `<span>${esc(text)}</span><span style="opacity:0.75;">${esc(activeEngineLabel)}</span>`;
    }

    function drawCroppedReticleFrame(maxWidth = 640) {
        const vw = liveVideo.videoWidth;
        const vh = liveVideo.videoHeight;
        if (!vw || !vh) return false;

        const sx = Math.round(vw * 0.09);
        const sy = Math.round(vh * 0.22);
        const sw = Math.round(vw * 0.82);
        const sh = Math.round(vh * 0.56);

        const scale = Math.min(1, maxWidth / sw);
        captureCanvas.width = Math.max(160, Math.round(sw * scale));
        captureCanvas.height = Math.max(90, Math.round(sh * scale));

        const ctx = captureCanvas.getContext('2d', { willReadFrequently: true });
        ctx.drawImage(liveVideo, sx, sy, sw, sh, 0, 0, captureCanvas.width, captureCanvas.height);
        return true;
    }

    function flashReticleHit() {
        scanReticle.classList.add('is-hit');
        setTimeout(() => scanReticle.classList.remove('is-hit'), 550);
    }

    async function getVideoDevices() {
        if (!navigator.mediaDevices?.enumerateDevices) return [];
        const devices = await navigator.mediaDevices.enumerateDevices();
        return devices.filter((d) => d.kind === 'videoinput');
    }

    function findIriunCamera(cams) {
        const match = cams.find((c) => IRIUN_REGEX.test(c.label || '')) || null;
        if (match && match.deviceId) {
            cachedIriunDeviceId = match.deviceId;
            try { localStorage.setItem(IRIUN_ID_STORAGE_KEY, match.deviceId); } catch (_) {}
        }
        return match;
    }

    // Pre-detect Iriun deviceId silently on page load so clicking Open Camera needs ONLY ONE synchronous getUserMedia call!
    (async function preDetectIriun() {
        try {
            const cams = await getVideoDevices();
            findIriunCamera(cams);
        } catch (_) {}
    })();

    async function populateCameras(preferIriun = true) {
        const cams = await getVideoDevices();
        const prev = cameraSelect.value;

        if (!cams.length) {
            cameraSelect.innerHTML = '<option value="">No cameras detected</option>';
            return [];
        }

        cameraSelect.innerHTML = cams.map((c, idx) =>
            `<option value="${esc(c.deviceId)}">${esc(c.label || ('Camera ' + (idx + 1)))}</option>`
        ).join('');

        if (preferIriun) {
            const iriun = findIriunCamera(cams);
            if (iriun) {
                cameraSelect.value = iriun.deviceId;
                return cams;
            }
        }
        if (prev && cams.some((c) => c.deviceId === prev)) {
            cameraSelect.value = prev;
        }
        return cams;
    }

    function stopIriunWait() {
        waitingForIriun = false;
        if (iriunWaitTimer) {
            clearInterval(iriunWaitTimer);
            iriunWaitTimer = null;
        }
        usbWaitBox.classList.remove('is-show');
    }

    function stopCamera() {
        stopIriunWait();
        if (fastLoopTimer) {
            clearInterval(fastLoopTimer);
            fastLoopTimer = null;
        }
        if (apiLoopTimer) {
            clearInterval(apiLoopTimer);
            apiLoopTimer = null;
        }
        if (zxingReader) {
            try { zxingReader.reset(); } catch (_) {}
            zxingReader = null;
        }
        if (mediaStream) {
            mediaStream.getTracks().forEach((t) => t.stop());
            mediaStream = null;
        }
        liveVideo.srcObject = null;
        cameraActive = false;
        fastLoopInFlight = false;
        apiInFlight = false;
        cameraReaderWrap.style.display = 'block';
        cameraBox.classList.remove('is-open');
        idleStage.classList.remove('is-hidden');
        if (cameraBtnLabel) cameraBtnLabel.textContent = 'Open Camera';
    }

    async function processManualScan(rawInput) {
        const raw = String(rawInput || '').trim();
        if (!raw) return;

        let qty = 1;
        let code = raw;
        const multMatch = raw.match(/^(\d{1,3})\*(.+)$/);
        if (multMatch) {
            qty = Math.max(1, parseInt(multMatch[1], 10));
            code = multMatch[2].trim();
        }

        let exact = barcodeIndex.get(code.toLowerCase()) || null;
        if (!exact) {
            await loadProducts(code);
            exact = barcodeIndex.get(code.toLowerCase()) || (products.length === 1 ? products[0] : null);
        }

        if (exact) {
            if (addToCart(exact, qty)) {
                window.IntelliShopUX?.toast(`+ ${qty} × ${exact.name} (${fmt(exact.selling_price)})`, 'success', 1500);
            }
            scanInput.value = '';
            loadProducts('');
        } else {
            beepError();
            if (lastStripEl) {
                lastStripEl.innerHTML = `
                    <div>
                        <div class="pos-last-name" style="color:#b91c1c;">Barcode "${esc(code)}" not found in database</div>
                        <div class="pos-last-meta">Register this product and receive its stock first.</div>
                    </div>
                    <a href="/receiving?register_barcode=${encodeURIComponent(code)}" class="is-btn is-btn-primary" style="padding:5px 11px;font-size:0.75rem;text-decoration:none;white-space:nowrap;">Register Product &rarr;</a>
                `;
                lastStripEl.classList.add('is-show');
            }
            window.IntelliShopUX?.toast(`Barcode "${code}" not found in catalog.`, 'error', 2400);
            scanInput.select();
        }
    }

    async function handleDetectedBarcode(code, formatLabel = '', source = 'Scanner') {
        const clean = String(code || '').trim();
        if (!clean || /^https?:\/\//i.test(clean)) return;

        const now = Date.now();
        if (clean === lastBarcode && now - lastBarcodeAt < 1100) return;
        lastBarcode = clean;
        lastBarcodeAt = now;

        let exact = barcodeIndex.get(clean.toLowerCase()) || null;
        if (!exact) {
            await loadProducts(clean);
            exact = barcodeIndex.get(clean.toLowerCase()) || null;
        }

        const fmtTag = formatLabel ? ` (${formatLabel})` : '';
        if (exact) {
            flashReticleHit();
            if (addToCart(exact, 1)) {
                setCamStatus(`✓ ${source}: ${clean}${fmtTag} — ${exact.name} (${fmt(exact.selling_price)})`, 'is-hit');
                window.IntelliShopUX?.toast(`+ 1 × ${exact.name} (${fmt(exact.selling_price)})`, 'success', 1400);
            }
        } else {
            beepError();
            setCamStatus(`${source} read "${clean}"${fmtTag} — not in catalog.`, 'is-err');
            if (lastStripEl) {
                lastStripEl.innerHTML = `
                    <div>
                        <div class="pos-last-name" style="color:#b91c1c;">Barcode "${esc(clean)}" not found in database</div>
                        <div class="pos-last-meta">Click to register this barcode and add stock in Goods Receiving.</div>
                    </div>
                    <a href="/receiving?register_barcode=${encodeURIComponent(clean)}" class="is-btn is-btn-primary" style="padding:5px 11px;font-size:0.75rem;text-decoration:none;white-space:nowrap;">Register Product &rarr;</a>
                `;
                lastStripEl.classList.add('is-show');
            }
            window.IntelliShopUX?.toast(`Barcode "${clean}" not found in catalog.`, 'error', 2000);
        }
    }

    async function runFastLocalScanTick() {
        if (!cameraActive || fastLoopInFlight || !liveVideo.videoWidth) return;
        fastLoopInFlight = true;
        try {
            if (nativeDetector) {
                const hits = await nativeDetector.detect(liveVideo);
                if (hits && hits.length > 0) {
                    for (const h of hits) {
                        const val = (h.rawValue || '').trim();
                        if (val && !/^https?:\/\//i.test(val)) {
                            await handleDetectedBarcode(val, (h.format || '').toUpperCase(), 'Instant');
                            break;
                        }
                    }
                }
            } else if (zxingReader && drawCroppedReticleFrame(640)) {
                try {
                    const luminance = new ZXing.HTMLCanvasElementLuminanceSource(captureCanvas);
                    const bitmap = new ZXing.BinaryBitmap(new ZXing.HybridBinarizer(luminance));
                    const res = zxingReader.decode(bitmap);
                    if (res && res.getText) {
                        await handleDetectedBarcode(res.getText(), '', 'Instant');
                    }
                } catch (_) {}
            }
        } catch (_) {
        } finally {
            fastLoopInFlight = false;
        }
    }

    async function captureAndDecodeViaApi(manualTrigger = false) {
        if (!cameraActive || !liveVideo.videoWidth || !liveVideo.videoHeight) return;
        if (apiInFlight) return;

        apiInFlight = true;
        try {
            if (!drawCroppedReticleFrame(640)) return;
            const blob = await new Promise((resolve) => captureCanvas.toBlob(resolve, 'image/jpeg', 0.78));
            if (!blob) return;

            const form = new FormData();
            form.append('image', blob, 'iriun_crop.jpg');
            form.append('branch_id', branchSel.value);

            const res = await fetch('/api/intellishop/pos/barcode/decode', {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: form,
                credentials: 'same-origin',
            });

            if (!res.ok) {
                if (manualTrigger) setCamStatus('Barcode API unreachable — local scanner still active.', 'is-err');
                return;
            }

            const json = await res.json();
            if (!json.decoded || !json.barcode) {
                if (manualTrigger) {
                    beepError();
                    setCamStatus('No barcode detected — hold product barcode flat inside the box.', 'is-err');
                }
                return;
            }

            if (json.found && json.product) {
                productById.set(json.product.id, json.product);
                if (json.product.barcode) barcodeIndex.set(String(json.product.barcode).toLowerCase(), json.product);
            }
            await handleDetectedBarcode(json.barcode, json.format || '', 'API');
        } catch (_) {
            if (manualTrigger) setCamStatus('Network error calling barcode API.', 'is-err');
        } finally {
            apiInFlight = false;
        }
    }

    async function openVideoStreamWithFallback(deviceId) {
        const attempts = [];
        if (deviceId) {
            attempts.push({ video: { deviceId: { exact: deviceId }, width: { ideal: 1280 }, height: { ideal: 720 } }, audio: false });
            attempts.push({ video: { deviceId: { exact: deviceId } }, audio: false });
            attempts.push({ video: { deviceId: { ideal: deviceId } }, audio: false });
        } else {
            attempts.push({ video: { width: { ideal: 1280 }, height: { ideal: 720 } }, audio: false });
        }
        attempts.push({ video: true, audio: false });

        let lastErr = null;
        for (const constraints of attempts) {
            try {
                return await navigator.mediaDevices.getUserMedia(constraints);
            } catch (err) {
                lastErr = err;
                // Permission denied or no camera at all -> don't loop needlessly
                if (err?.name === 'NotAllowedError' || err?.name === 'PermissionDeniedError' || err?.name === 'NotFoundError') {
                    throw err;
                }
                await new Promise((r) => setTimeout(r, 150));
            }
        }
        throw lastErr || new Error('Unable to open video stream.');
    }

    function formatCameraError(err) {
        const name = err?.name || 'Error';
        const msg = err?.message || '';
        if (name === 'NotAllowedError' || name === 'PermissionDeniedError') {
            return `Camera blocked (${msg || name}). Use http://localhost:8000/pos (not 127.0.0.1), set Camera = Allow in browser settings, and enable Camera in macOS Privacy & Security (then Cmd+Q & reopen browser).`;
        }
        if (name === 'NotReadableError' || name === 'TrackStartError') {
            return 'Camera is busy or used by another app (close FaceTime/Zoom/Photo Booth or restart Iriun Webcam).';
        }
        if (name === 'NotFoundError' || name === 'DevicesNotFoundError') {
            return 'No camera detected. Make sure Iriun Webcam is open on both phone and laptop.';
        }
        return `Camera error (${name}${msg ? ': ' + msg : ''})`;
    }

    async function startLiveStream(deviceId, existingStream = null, streamPromise = null) {
        stopIriunWait();
        if (fastLoopTimer) { clearInterval(fastLoopTimer); fastLoopTimer = null; }
        if (apiLoopTimer) { clearInterval(apiLoopTimer); apiLoopTimer = null; }
        if (zxingReader) { try { zxingReader.reset(); } catch (_) {} zxingReader = null; }
        if (mediaStream && mediaStream !== existingStream) {
            mediaStream.getTracks().forEach((t) => t.stop());
            mediaStream = null;
        }

        idleStage.classList.add('is-hidden');
        cameraBox.classList.add('is-open');
        cameraReaderWrap.style.display = 'block';
        if (cameraBtnLabel) cameraBtnLabel.textContent = 'Stop Camera';
        setCamStatus('Starting camera...');

        try {
            if (existingStream) {
                mediaStream = existingStream;
            } else if (streamPromise) {
                try {
                    mediaStream = await streamPromise;
                } catch (err) {
                    if (err?.name === 'NotAllowedError' || err?.name === 'PermissionDeniedError') throw err;
                    mediaStream = await openVideoStreamWithFallback(deviceId);
                }
            } else {
                mediaStream = await openVideoStreamWithFallback(deviceId);
            }
            liveVideo.muted = true;
            liveVideo.playsInline = true;
            liveVideo.autoplay = true;
            liveVideo.srcObject = mediaStream;
            try {
                await liveVideo.play();
            } catch (_) {
                // Safari autoplay+muted plays the stream even if explicit play() rejects
            }
            cameraActive = true;

            const cams = await populateCameras(false);
            const activeTrack = mediaStream.getVideoTracks()[0];
            const activeDeviceId = activeTrack?.getSettings?.().deviceId;
            if (activeDeviceId && cams.some((c) => c.deviceId === activeDeviceId)) {
                cameraSelect.value = activeDeviceId;
            }
            findIriunCamera(cams);

            nativeDetector = null;
            if ('BarcodeDetector' in window) {
                try {
                    const supported = await window.BarcodeDetector.getSupportedFormats();
                    const wanted = ['ean_13', 'ean_8', 'upc_a', 'upc_e', 'code_128', 'code_39'].filter((f) => supported.includes(f));
                    if (wanted.length) {
                        nativeDetector = new window.BarcodeDetector({ formats: wanted });
                    }
                } catch (_) {
                    nativeDetector = null;
                }
            }

            if (!nativeDetector && typeof ZXing !== 'undefined' && ZXing.MultiFormatReader) {
                try {
                    const hints = new Map();
                    if (ZXing.DecodeHintType && ZXing.BarcodeFormat) {
                        hints.set(ZXing.DecodeHintType.POSSIBLE_FORMATS, [
                            ZXing.BarcodeFormat.EAN_13,
                            ZXing.BarcodeFormat.EAN_8,
                            ZXing.BarcodeFormat.UPC_A,
                            ZXing.BarcodeFormat.UPC_E,
                            ZXing.BarcodeFormat.CODE_128,
                            ZXing.BarcodeFormat.CODE_39,
                        ]);
                    }
                    zxingReader = new ZXing.MultiFormatReader();
                    zxingReader.setHints(hints);
                } catch (_) {}
            }

            activeEngineLabel = nativeDetector ? 'Instant Scan' : 'Fast Scan';
            const label = activeTrack?.label || 'Phone Camera';
            setCamStatus(`Live (${label}) — Hold a product barcode inside the box.`);

            fastLoopTimer = setInterval(runFastLocalScanTick, nativeDetector ? 70 : 120);
            apiLoopTimer = setInterval(() => captureAndDecodeViaApi(false), nativeDetector ? 1800 : 750);
        } catch (err) {
            const friendly = formatCameraError(err);
            stopCamera();
            window.IntelliShopUX?.toast(friendly, 'error', 6500);
        }
    }

    async function startIriunFlow() {
        if (!navigator.mediaDevices?.getUserMedia) {
            const hint = window.location.protocol !== 'https:' && window.location.hostname !== 'localhost'
                ? 'Open POS via http://localhost:8000/pos (or HTTPS) — browsers block camera on non-localhost HTTP.'
                : 'Your browser does not support camera access.';
            window.IntelliShopUX?.toast(hint, 'error', 5000);
            return;
        }

        // CRITICAL FOR SAFARI: Call getUserMedia SYNCHRONOUSLY as the very first statement on click!
        // If we already know Iriun's deviceId (from page load or localStorage), request it directly in ONE call!
        const targetId = cachedIriunDeviceId || '';
        const constraints = targetId
            ? { video: { deviceId: { ideal: targetId }, width: { ideal: 1280 }, height: { ideal: 720 } }, audio: false }
            : { video: true, audio: false };

        const firstPromise = navigator.mediaDevices.getUserMedia(constraints);
        return startLiveStream(targetId, null, firstPromise);
    }

    function buildThermalReceipt(sale, items, paidAmount, changeAmount) {
        const branchName = branchSel.options[branchSel.selectedIndex]?.text || 'Main Branch';
        const itemRows = (items || []).map((it) => `
            <div style="margin-bottom:3px;">
                <div class="tr-bold">${esc(it.name)}</div>
                <div class="tr-row">
                    <span>${it.quantity} x ${fmt(it.unit_price)}</span>
                    <span>${fmt(it.subtotal)}</span>
                </div>
            </div>
        `).join('');

        const paymentText = String(sale.payment_method || 'cash').replace('_', ' ').toUpperCase();
        const customerBlock = sale.customer_name ? `
            <div>Customer: ${esc(sale.customer_name)}</div>
        ` : '';
        const loyaltyBlock = sale.customer_name && Number(sale.loyalty_points_earned || 0) > 0 ? `
            <div class="tr-row"><span>Points Earned</span><span>+${Number(sale.loyalty_points_earned)} pts</span></div>
            <div class="tr-row"><span>Loyalty Balance</span><span>${Number(sale.customer_loyalty_points || 0)} pts</span></div>
        ` : '';
        const cashBlock = sale.payment_method === 'cash' && paidAmount > 0 ? `
            <div class="tr-row"><span>Cash Paid</span><span>${fmt(paidAmount)}</span></div>
            <div class="tr-row tr-bold"><span>Change</span><span>${fmt(Math.max(0, changeAmount))}</span></div>
        ` : '';

        thermalReceiptEl.innerHTML = `
            <div class="tr-center">
                <div class="tr-bold" style="font-size:14px;">INTELLISHOP SUPERMARKET</div>
                <div>${esc(branchName)}</div>
                <div>Invoice: ${esc(sale.invoice_no)}</div>
                <div>${esc((sale.sale_date || '').slice(0, 19).replace('T', ' '))}</div>
                <div>Cashier: ${esc(cashierName)}</div>
                ${customerBlock}
            </div>
            <hr class="tr-hr">
            ${itemRows}
            <hr class="tr-hr">
            <div class="tr-row"><span>Subtotal</span><span>${fmt(sale.subtotal)}</span></div>
            ${Number(sale.premium_discount_amount || 0) > 0 ? `<div class="tr-row"><span>Premium Discount (${Number(sale.premium_discount_pct || 10)}%)</span><span>-${fmt(sale.premium_discount_amount)}</span></div>` : ''}
            ${Number(sale.discount_amount || 0) > Number(sale.premium_discount_amount || 0) ? `<div class="tr-row"><span>Extra Discount</span><span>-${fmt(Number(sale.discount_amount) - Number(sale.premium_discount_amount || 0))}</span></div>` : ''}
            <div class="tr-row tr-bold" style="font-size:13px;margin-top:3px;"><span>NET TOTAL</span><span>${fmt(sale.total_amount)}</span></div>
            <div class="tr-row" style="margin-top:3px;"><span>Payment</span><span>${esc(paymentText)}</span></div>
            ${cashBlock}
            ${loyaltyBlock}
            <hr class="tr-hr">
            <div class="tr-center">Thank you for shopping at IntelliShop!</div>
        `;
    }

    // Event Listeners
    cartEl.addEventListener('click', (e) => {
        const inc = e.target.closest('[data-inc]');
        const dec = e.target.closest('[data-dec]');
        const rem = e.target.closest('[data-rem]');
        if (inc) {
            const entry = cart.get(Number(inc.getAttribute('data-inc')));
            if (entry) addToCart(entry.product, 1);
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

    // Optional Customer Selector & Premium Membership (live search via /api/intellishop/customers)
    let customerSearchTimer = null;
    let premPayBox = null;
    let newCustPremPayBox = null;

    function closePremiumForm() {
        if (premiumFormEl) premiumFormEl.style.display = 'none';
        premPayBox?.reset();
        if (premiumErrorEl) {
            premiumErrorEl.style.display = 'none';
            premiumErrorEl.textContent = '';
        }
    }

    function openPremiumForm() {
        if (!premiumFormEl || !selectedCustomer) return;
        closeQuickRegister();
        if (premiumFormTitleEl) {
            premiumFormTitleEl.innerHTML = selectedCustomer.is_active_premium
                ? `&#9733; Renew Premium Membership (${defaultPremiumDiscountPct}% Off)`
                : `&#9733; Register Premium Member (${defaultPremiumDiscountPct}% Off)`;
        }
        if (premiumErrorEl) {
            premiumErrorEl.style.display = 'none';
            premiumErrorEl.textContent = '';
        }
        premiumFormEl.style.display = 'block';
        premPayBox?.reset();
        document.getElementById('pos-prem-cash-received')?.focus();
    }

    function closeQuickRegister() {
        if (customerQuickForm) customerQuickForm.style.display = 'none';
        if (newCustPremiumChk) newCustPremiumChk.checked = false;
        if (newCustPremiumFields) newCustPremiumFields.style.display = 'none';
        newCustPremPayBox?.reset();
        if (newCustErrorEl) {
            newCustErrorEl.style.display = 'none';
            newCustErrorEl.textContent = '';
        }
    }

    function openQuickRegister(prefillQuery) {
        if (!customerQuickForm) return;
        closePremiumForm();
        if (customerResultsEl) customerResultsEl.classList.remove('is-open');
        const q = String(prefillQuery || '').trim();
        const looksLikePhone = q.length >= 3 && /^[+\d\s\-()]+$/.test(q);
        if (newCustNameIn) newCustNameIn.value = looksLikePhone ? '' : q;
        if (newCustPhoneIn) newCustPhoneIn.value = looksLikePhone ? q : '';
        if (newCustEmailIn) newCustEmailIn.value = '';
        if (newCustPremiumChk) newCustPremiumChk.checked = false;
        if (newCustPremiumFields) newCustPremiumFields.style.display = 'none';
        newCustPremPayBox?.reset();
        if (newCustErrorEl) {
            newCustErrorEl.style.display = 'none';
            newCustErrorEl.textContent = '';
        }
        customerQuickForm.style.display = 'block';
        if (looksLikePhone) newCustNameIn?.focus();
        else newCustPhoneIn?.focus();
    }

    function selectCustomer(c) {
        selectedCustomer = c;
        closeQuickRegister();
        closePremiumForm();
        if (customerIdIn) customerIdIn.value = String(c.id);
        if (customerPillNameEl) customerPillNameEl.textContent = c.name || `Customer #${c.id}`;
        const isPrem = Boolean(c.is_active_premium);
        if (customerPremiumBadgeEl) {
            customerPremiumBadgeEl.style.display = isPrem ? 'inline-flex' : 'none';
        }
        if (openPremiumBtn) {
            openPremiumBtn.innerHTML = isPrem ? '&#9733; Renew' : '&#9733; Make Premium';
        }
        if (customerPillMetaEl) {
            const parts = [];
            if (c.phone) parts.push(c.phone);
            parts.push(`${Number(c.loyalty_points || 0)} pts`);
            if (isPrem && c.premium_expires_at) {
                parts.push(`Premium until ${String(c.premium_expires_at).slice(0, 10)}`);
            }
            customerPillMetaEl.textContent = parts.join(' • ');
        }
        if (customerInputBox) customerInputBox.style.display = 'none';
        if (customerSelectedEl) customerSelectedEl.style.display = 'flex';
        if (customerResultsEl) customerResultsEl.classList.remove('is-open');
        renderCart();
    }

    function clearSelectedCustomer() {
        selectedCustomer = null;
        closeQuickRegister();
        closePremiumForm();
        if (customerIdIn) customerIdIn.value = '';
        if (customerSearchIn) customerSearchIn.value = '';
        if (customerSelectedEl) customerSelectedEl.style.display = 'none';
        if (customerInputBox) customerInputBox.style.display = 'block';
        if (customerResultsEl) {
            customerResultsEl.innerHTML = '';
            customerResultsEl.classList.remove('is-open');
        }
        renderCart();
    }

    async function fetchCustomers(query) {
        if (!customerResultsEl) return;
        try {
            const q = String(query || '').trim();
            const url = `/api/intellishop/customers?per_page=8&search=${encodeURIComponent(q)}`;
            const res = await fetch(url, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });
            if (!res.ok) return;
            const json = await res.json();
            const rows = Array.isArray(json.data) ? json.data : [];
            const registerLabel = q
                ? `+ Register new customer${/^[+\d\s\-()]+$/.test(q) ? ` (${esc(q)})` : ''}`
                : '+ Register new customer';

            if (!rows.length) {
                customerResultsEl.innerHTML = `
                    <div style="padding:8px 10px;font-size:0.78rem;color:#64748b;">
                        No customer found${q ? ` for "<strong>${esc(q)}</strong>"` : ''}.
                    </div>
                    <button type="button" class="pos-customer-register-trigger" id="pos-open-quick-register">
                        ${registerLabel}
                    </button>
                `;
                customerResultsEl.querySelector('#pos-open-quick-register')?.addEventListener('click', () => openQuickRegister(q));
                customerResultsEl.classList.add('is-open');
                return;
            }
            customerResultsEl.innerHTML = rows.map((c) => `
                <button type="button" class="pos-customer-option" data-cid="${c.id}">
                    <span>
                        <div style="font-weight:600;display:flex;align-items:center;gap:5px;">
                            ${esc(c.name)}
                            ${c.is_active_premium ? '<span class="pos-premium-badge">&#9733; PREMIUM -10%</span>' : ''}
                        </div>
                        <div style="font-size:0.72rem;color:#64748b;">${esc(c.phone || c.email || 'No phone')}${c.is_active_premium && c.premium_expires_at ? ` &bull; Valid until ${esc(String(c.premium_expires_at).slice(0, 10))}` : ''}</div>
                    </span>
                    <span class="pos-customer-pts">${Number(c.loyalty_points || 0)} pts</span>
                </button>
            `).join('') + `
                <button type="button" class="pos-customer-register-trigger" id="pos-open-quick-register">
                    ${registerLabel}
                </button>
            `;
            customerResultsEl.querySelectorAll('.pos-customer-option').forEach((btn, idx) => {
                btn.addEventListener('click', () => selectCustomer(rows[idx]));
            });
            customerResultsEl.querySelector('#pos-open-quick-register')?.addEventListener('click', () => openQuickRegister(q));
            customerResultsEl.classList.add('is-open');
        } catch (err) {
            // Silent fail — walk-in remains available
        }
    }

    async function saveQuickCustomer() {
        if (newCustPremPayBox && !newCustPremPayBox.canSubmit()) {
            if (newCustErrorEl) {
                newCustErrorEl.textContent = 'Enter sufficient Cash Received before activating Premium membership.';
                newCustErrorEl.style.display = 'block';
            }
            document.getElementById('pos-new-prem-cash-received')?.focus();
            return;
        }
        const name = (newCustNameIn?.value || '').trim();
        const phone = (newCustPhoneIn?.value || '').trim();
        const email = (newCustEmailIn?.value || '').trim();

        if (!name || !phone) {
            if (newCustErrorEl) {
                newCustErrorEl.textContent = 'Both customer name and phone number are required.';
                newCustErrorEl.style.display = 'block';
            }
            return;
        }

        const enrollPremium = Boolean(newCustPremiumChk?.checked);
        const newCustCashSummary = enrollPremium ? newCustPremPayBox?.getCashSummary() : null;
        const bodyPayload = {
            name,
            phone,
            email: email || null,
            branch_id: Number(branchSel.value),
        };
        if (enrollPremium) {
            const days = parseInt(newCustPremiumDaysIn?.value || '30', 10);
            const fee = Number(newCustPremiumFeeIn?.value || '0');
            if (!days || days < 1 || !fee || fee <= 0) {
                if (newCustErrorEl) {
                    newCustErrorEl.textContent = 'Enter a valid Premium duration (days) and membership fee (> ৳0).';
                    newCustErrorEl.style.display = 'block';
                }
                return;
            }
            bodyPayload.enroll_premium = true;
            bodyPayload.duration_days = days;
            bodyPayload.fee_paid = fee;
            bodyPayload.payment_method = newCustPremiumPaymentSel?.value || 'cash';
        }

        if (newCustErrorEl) newCustErrorEl.style.display = 'none';
        const origLabel = newCustSaveBtn?.textContent || 'Save & Attach';
        if (newCustSaveBtn) {
            newCustSaveBtn.disabled = true;
            newCustSaveBtn.textContent = 'Saving...';
        }

        try {
            const res = await fetch('/api/intellishop/pos/customers', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify(bodyPayload),
                credentials: 'same-origin',
            });
            const json = await res.json();
            if (!res.ok) {
                const firstErr = json.errors ? Object.values(json.errors).flat()[0] : json.message;
                if (newCustErrorEl) {
                    newCustErrorEl.textContent = firstErr || 'Could not register customer.';
                    newCustErrorEl.style.display = 'block';
                }
                return;
            }

            selectCustomer(json.data);
            const changeNote = newCustCashSummary?.isCash && newCustCashSummary.change > 0
                ? ` Change Due: ${fmt(newCustCashSummary.change)}.`
                : '';
            window.IntelliShopUX?.toast((json.message || 'Customer registered and attached.') + changeNote, 'success', 2800);
            scanInput.focus();
        } catch (err) {
            if (newCustErrorEl) {
                newCustErrorEl.textContent = 'Network error registering customer.';
                newCustErrorEl.style.display = 'block';
            }
        } finally {
            if (newCustSaveBtn) {
                newCustSaveBtn.textContent = origLabel;
            }
            newCustPremPayBox?.update();
        }
    }

    premPayBox = window.IntelliShopPaymentBox?.bind({
        paymentSelect: premiumPaymentSel,
        totalEl: document.getElementById('pos-prem-pay-total'),
        cashBox: document.getElementById('pos-prem-cash-box'),
        cashInput: document.getElementById('pos-prem-cash-received'),
        changeLine: document.getElementById('pos-prem-change-line'),
        changeAmountEl: document.getElementById('pos-prem-change-amount'),
        submitBtn: premiumSaveBtn,
        getTotal: () => Number(premiumFeeIn?.value || 0),
        isBaseReady: () => Boolean(selectedCustomer) && parseInt(premiumDaysIn?.value || '0', 10) >= 1 && Number(premiumFeeIn?.value || 0) > 0,
        readyTitle: 'Collect fee and activate Premium membership',
        emptyTitle: 'Enter a valid duration and membership fee.',
    });

    newCustPremPayBox = window.IntelliShopPaymentBox?.bind({
        paymentSelect: newCustPremiumPaymentSel,
        totalEl: document.getElementById('pos-new-prem-pay-total'),
        cashBox: document.getElementById('pos-new-prem-cash-box'),
        cashInput: document.getElementById('pos-new-prem-cash-received'),
        changeLine: document.getElementById('pos-new-prem-change-line'),
        changeAmountEl: document.getElementById('pos-new-prem-change-amount'),
        submitBtn: newCustSaveBtn,
        getTotal: () => Number(newCustPremiumFeeIn?.value || 0),
        isPaymentRequired: () => Boolean(newCustPremiumChk?.checked),
        isBaseReady: () => {
            if (!newCustPremiumChk?.checked) return true;
            return parseInt(newCustPremiumDaysIn?.value || '0', 10) >= 1 && Number(newCustPremiumFeeIn?.value || 0) > 0;
        },
        readyTitle: 'Save customer and attach to sale',
        emptyTitle: 'Enter a valid Premium duration and fee.',
    });

    async function savePremiumEnrollment() {
        if (!selectedCustomer) return;
        if (premPayBox && !premPayBox.canSubmit()) return;
        const durationDays = parseInt(premiumDaysIn?.value || '30', 10);
        const feePaid = Number(premiumFeeIn?.value || '0');
        const paymentMethod = premiumPaymentSel?.value || 'cash';
        const cashSummary = premPayBox?.getCashSummary();

        if (!durationDays || durationDays < 1 || !feePaid || feePaid <= 0) {
            if (premiumErrorEl) {
                premiumErrorEl.textContent = 'Enter a valid duration (days) and positive membership fee.';
                premiumErrorEl.style.display = 'block';
            }
            return;
        }

        if (premiumErrorEl) premiumErrorEl.style.display = 'none';
        const origLabel = premiumSaveBtn?.textContent || 'Collect Fee & Activate';
        if (premiumSaveBtn) {
            premiumSaveBtn.disabled = true;
            premiumSaveBtn.textContent = 'Activating...';
        }

        try {
            const res = await fetch(`/api/intellishop/pos/customers/${selectedCustomer.id}/premium`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({
                    plan_code: selectedPremiumPlanCode,
                    duration_days: durationDays,
                    fee_paid: feePaid,
                    payment_method: paymentMethod,
                    branch_id: Number(branchSel.value),
                }),
                credentials: 'same-origin',
            });
            const json = await res.json();
            if (!res.ok) {
                const firstErr = json.errors ? Object.values(json.errors).flat()[0] : (json.error?.message || json.message);
                if (premiumErrorEl) {
                    premiumErrorEl.textContent = firstErr || 'Could not activate Premium membership.';
                    premiumErrorEl.style.display = 'block';
                }
                return;
            }

            selectCustomer(json.data);
            beepCheckout();
            const changeNote = cashSummary?.isCash && cashSummary.change > 0
                ? ` Change Due: ${fmt(cashSummary.change)}.`
                : '';
            window.IntelliShopUX?.toast((json.message || 'Premium membership activated!') + changeNote, 'success', 3600);
            scanInput.focus();
        } catch (err) {
            if (premiumErrorEl) {
                premiumErrorEl.textContent = 'Network error activating Premium membership.';
                premiumErrorEl.style.display = 'block';
            }
        } finally {
            if (premiumSaveBtn) {
                premiumSaveBtn.textContent = origLabel;
            }
            premPayBox?.update();
        }
    }

    openPremiumBtn?.addEventListener('click', () => {
        if (premiumFormEl?.style.display === 'block') closePremiumForm();
        else openPremiumForm();
    });
    premiumCancelX?.addEventListener('click', closePremiumForm);
    premiumCancelBtn?.addEventListener('click', closePremiumForm);
    premiumSaveBtn?.addEventListener('click', savePremiumEnrollment);
    premiumDaysIn?.addEventListener('input', () => premPayBox?.update());
    premiumFeeIn?.addEventListener('input', () => premPayBox?.update());

    premiumPlanGridEl?.querySelectorAll('.pos-premium-plan-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
            premiumPlanGridEl.querySelectorAll('.pos-premium-plan-btn').forEach((b) => b.classList.remove('is-active'));
            btn.classList.add('is-active');
            selectedPremiumPlanCode = btn.getAttribute('data-plan-code') || 'custom';
            if (premiumDaysIn) premiumDaysIn.value = btn.getAttribute('data-plan-days') || '30';
            if (premiumFeeIn) premiumFeeIn.value = btn.getAttribute('data-plan-fee') || '500';
            premPayBox?.update();
        });
    });

    newCustPremiumChk?.addEventListener('change', () => {
        if (newCustPremiumFields) {
            newCustPremiumFields.style.display = newCustPremiumChk.checked ? 'block' : 'none';
        }
        newCustPremPayBox?.reset();
    });
    newCustPremiumDaysIn?.addEventListener('input', () => newCustPremPayBox?.update());
    newCustPremiumFeeIn?.addEventListener('input', () => newCustPremPayBox?.update());

    newCustSaveBtn?.addEventListener('click', saveQuickCustomer);
    newCustCancelX?.addEventListener('click', closeQuickRegister);
    newCustCancelBtn?.addEventListener('click', closeQuickRegister);
    [newCustNameIn, newCustPhoneIn, newCustEmailIn].forEach((el) => {
        el?.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') {
                e.preventDefault();
                saveQuickCustomer();
            } else if (e.key === 'Escape') {
                closeQuickRegister();
            }
        });
    });

    customerSearchIn?.addEventListener('input', () => {
        clearTimeout(customerSearchTimer);
        customerSearchTimer = setTimeout(() => fetchCustomers(customerSearchIn.value.trim()), 180);
    });
    customerSearchIn?.addEventListener('focus', () => {
        if (!selectedCustomer) fetchCustomers(customerSearchIn.value.trim());
    });
    customerClearBtn?.addEventListener('click', () => {
        clearSelectedCustomer();
        scanInput.focus();
    });
    document.addEventListener('click', (e) => {
        if (customerResultsEl && !e.target.closest('.pos-customer-wrap')) {
            customerResultsEl.classList.remove('is-open');
        }
    });

    clearBtn.addEventListener('click', () => {
        cart.clear();
        cashReceivedIn.value = '';
        clearSelectedCustomer();
        renderCart();
        scanInput.focus();
    });

    discountIn.addEventListener('input', renderCart);
    paymentSel.addEventListener('change', updateChangeDue);
    cashReceivedIn.addEventListener('input', updateChangeDue);

    printReceiptBtn.addEventListener('click', () => window.print());

    branchSel.addEventListener('change', () => {
        cart.clear();
        cashReceivedIn.value = '';
        renderCart();
        refreshBranchCatalog();
    });

    scanInput.addEventListener('keydown', async (e) => {
        if (e.key === 'Escape') {
            scanInput.value = '';
            return;
        }
        if (e.key !== 'Enter') return;
        e.preventDefault();
        await processManualScan(scanInput.value);
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'F2') {
            e.preventDefault();
            scanInput.focus();
            scanInput.select();
        } else if (e.key === 'F9' || ((e.ctrlKey || e.metaKey) && e.key === 'Enter')) {
            if (!checkoutBtn.disabled) {
                e.preventDefault();
                checkoutBtn.click();
            }
        }
    });

    cameraBtn.addEventListener('click', () => {
        if (cameraActive || waitingForIriun) stopCamera();
        else startIriunFlow();
    });
    idleStartBtn.addEventListener('click', () => {
        if (!cameraActive && !waitingForIriun) startIriunFlow();
    });
    useWebcamBtn.addEventListener('click', async () => {
        const cams = await populateCameras(false);
        if (cams.length) startLiveStream(cameraSelect.value || cams[0].deviceId);
        else startLiveStream('');
    });
    usbRecheckBtn.addEventListener('click', async () => {
        const cams = await populateCameras(true);
        const iriun = findIriunCamera(cams);
        if (iriun) {
            stopIriunWait();
            window.IntelliShopUX?.toast(`${iriun.label} connected!`, 'success', 2000);
            startLiveStream(iriun.deviceId);
        } else {
            window.IntelliShopUX?.toast('Iriun Webcam not detected yet — open Iriun on both phone and laptop.', 'error', 2600);
        }
    });
    cameraSelect.addEventListener('change', () => {
        if ((cameraActive || waitingForIriun) && cameraSelect.value) {
            const id = cameraSelect.value;
            if (mediaStream) {
                mediaStream.getTracks().forEach((t) => t.stop());
                mediaStream = null;
            }
            const switchPromise = navigator.mediaDevices.getUserMedia({ video: { deviceId: { exact: id } }, audio: false });
            startLiveStream(id, null, switchPromise);
        }
    });
    cameraRefreshBtn.addEventListener('click', async () => {
        const cams = await populateCameras(true);
        const iriun = findIriunCamera(cams);
        if (iriun && (cameraActive || waitingForIriun)) startLiveStream(iriun.deviceId);
        else if (cameraActive && cameraSelect.value) startLiveStream(cameraSelect.value);
    });
    cameraSnapBtn.addEventListener('click', () => captureAndDecodeViaApi(true));
    cameraCloseBtn.addEventListener('click', stopCamera);

    if (navigator.mediaDevices?.addEventListener) {
        navigator.mediaDevices.addEventListener('devicechange', async () => {
            if (!cameraActive && !waitingForIriun) return;
            const cams = await populateCameras(true);
            const iriun = findIriunCamera(cams);
            if (waitingForIriun && iriun) {
                stopIriunWait();
                window.IntelliShopUX?.toast(`${iriun.label} connected — live scanning started!`, 'success', 2200);
                startLiveStream(iriun.deviceId);
            }
        });
    }

    checkoutBtn.addEventListener('click', async () => {
        if (!canCompleteSale()) {
            if (cart.size > 0 && paymentSel.value === 'cash' && !hasSufficientCash()) {
                beepError();
                window.IntelliShopUX?.toast(`Please enter at least ${fmt(currentTotal)} in Cash Received.`, 'error');
                cashReceivedIn.focus();
            }
            return;
        }

        const payload = {
            branch_id: Number(branchSel.value),
            customer_id: selectedCustomer ? Number(selectedCustomer.id) : null,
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
            const res = await fetch('/api/intellishop/pos/sales', {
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
                beepError();
                window.IntelliShopUX?.toast(firstErr || 'Sale failed.', 'error');
                return;
            }

            const data = json.data;
            const sale = data.sale;
            const paidAmount = Number(cashReceivedIn.value || 0);
            const changeAmount = paidAmount > 0 ? paidAmount - Number(sale.total_amount || 0) : 0;

            (data.items || []).forEach((it) => {
                const p = productById.get(it.product_id) || products.find((x) => x.id === it.product_id);
                if (p) p.on_hand = it.stock_after;
            });

            buildThermalReceipt(sale, data.items || [], paidAmount, changeAmount);
            receiptTitle.textContent = `✓ ${sale.invoice_no} — ${fmt(sale.total_amount)}`;
            const custLine = sale.customer_name
                ? `<div style="margin-top:4px;">Customer: <strong>${esc(sale.customer_name)}</strong>${sale.customer_is_premium ? ` <span class="pos-premium-badge">&#9733; PREMIUM -${Number(sale.premium_discount_pct || 10)}% (-${fmt(sale.premium_discount_amount || 0)})</span>` : ''}${Number(sale.loyalty_points_earned || 0) > 0 ? ` &bull; +${Number(sale.loyalty_points_earned)} loyalty pts (Total: ${Number(sale.customer_loyalty_points || 0)} pts)` : ''}</div>`
                : '';
            receiptDetails.innerHTML = (data.items || []).map((it) =>
                `<div>${esc(it.name)} &times; ${it.quantity} &bull; Stock: <strong>${it.stock_before} &rarr; ${it.stock_after}</strong></div>`
            ).join('') + custLine + (sale.payment_method === 'cash' && paidAmount > 0
                ? `<div style="margin-top:4px;font-weight:700;">Paid: ${fmt(paidAmount)} &bull; Change: ${fmt(Math.max(0, changeAmount))}</div>`
                : '');
            receiptBox.classList.add('is-show');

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
            cashReceivedIn.value = '';
            clearSelectedCustomer();
            renderCart();
            beepCheckout();
            window.IntelliShopUX?.toast(`Sale ${sale.invoice_no} saved & stock deducted!`, 'success');
            if (autoPrintToggle?.checked) {
                setTimeout(() => window.print(), 150);
            }
            scanInput.focus();
        } catch (err) {
            beepError();
            window.IntelliShopUX?.toast('Network error submitting POS sale.', 'error');
        } finally {
            checkoutBtn.textContent = origText;
            updateCheckoutButton();
        }
    });

    renderCart();
})();
