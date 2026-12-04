(function () {
    const configEl = document.getElementById('rcv-config');
    const config = configEl ? JSON.parse(configEl.textContent || '{}') : {};
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';

    const branchSel = document.getElementById('rcv-branch');
    const scanInput = document.getElementById('rcv-scan-input');
    const cameraBtn = document.getElementById('rcv-camera-btn');
    const cameraBtnLabel = document.getElementById('rcv-camera-btn-label');
    const idleStage = document.getElementById('rcv-idle-stage');
    const idleStartBtn = document.getElementById('rcv-idle-start-btn');
    const lastStripEl = document.getElementById('rcv-last-strip');
    const cameraBox = document.getElementById('rcv-camera-box');
    const cameraSelect = document.getElementById('rcv-camera-select');
    const cameraRefreshBtn = document.getElementById('rcv-camera-refresh');
    const cameraSnapBtn = document.getElementById('rcv-camera-snap');
    const cameraCloseBtn = document.getElementById('rcv-camera-close');
    const usbWaitBox = document.getElementById('rcv-usb-wait');
    const useWebcamBtn = document.getElementById('rcv-use-webcam-btn');
    const usbRecheckBtn = document.getElementById('rcv-usb-recheck-btn');
    const cameraReaderWrap = document.getElementById('rcv-camera-reader');
    const scanReticle = document.getElementById('rcv-scan-reticle');
    const liveVideo = document.getElementById('rcv-live-video');
    const captureCanvas = document.getElementById('rcv-capture-canvas');
    const camStatusEl = document.getElementById('rcv-cam-status');
    const beepToggle = document.getElementById('rcv-beep-toggle');

    // Missing product registration panel
    const manualRegBtn = document.getElementById('rcv-manual-register-btn');
    const missingPanel = document.getElementById('rcv-missing-panel');
    const missingHeading = document.getElementById('rcv-missing-heading');
    const missingSubtext = document.getElementById('rcv-missing-subtext');
    const missingCloseBtn = document.getElementById('rcv-missing-close');
    const regBarcodeIn = document.getElementById('rcv-reg-barcode');
    const regNameIn = document.getElementById('rcv-reg-name');
    const regCatSel = document.getElementById('rcv-reg-category');
    const regBrandSel = document.getElementById('rcv-reg-brand');
    const regUnitSel = document.getElementById('rcv-reg-unit');
    const regCostIn = document.getElementById('rcv-reg-cost');
    const regSellIn = document.getElementById('rcv-reg-sell');
    const regShelfIn = document.getElementById('rcv-reg-shelf');
    const regExpiryChk = document.getElementById('rcv-reg-expiry-tracked');
    const regCancelBtn = document.getElementById('rcv-reg-cancel-btn');
    const regSaveBtn = document.getElementById('rcv-reg-save-btn');
    const regErrorEl = document.getElementById('rcv-reg-error');

    // Supplier selector
    const supplierIdIn = document.getElementById('rcv-supplier-id');
    const supplierInputBox = document.getElementById('rcv-supplier-input-box');
    const supplierSearchIn = document.getElementById('rcv-supplier-search');
    const supplierResultsEl = document.getElementById('rcv-supplier-results');
    const supplierSelectedEl = document.getElementById('rcv-supplier-selected');
    const supplierPillNameEl = document.getElementById('rcv-supplier-pill-name');
    const supplierPillMetaEl = document.getElementById('rcv-supplier-pill-meta');
    const supplierClearBtn = document.getElementById('rcv-supplier-clear');
    const supplierQuickForm = document.getElementById('rcv-supplier-quick-form');
    const newSupNameIn = document.getElementById('rcv-new-sup-name');
    const newSupContactIn = document.getElementById('rcv-new-sup-contact');
    const newSupPhoneIn = document.getElementById('rcv-new-sup-phone');
    const newSupEmailIn = document.getElementById('rcv-new-sup-email');
    const newSupErrorEl = document.getElementById('rcv-new-sup-error');
    const newSupSaveBtn = document.getElementById('rcv-new-sup-save');
    const newSupCancelX = document.getElementById('rcv-new-sup-cancel');
    const newSupCancelBtn = document.getElementById('rcv-new-sup-cancel-btn');

    // Receiving queue & submission
    const queueListEl = document.getElementById('rcv-items-list');
    const itemCountEl = document.getElementById('rcv-item-count');
    const clearQueueBtn = document.getElementById('rcv-clear-queue');
    const notesIn = document.getElementById('rcv-notes');
    const totalUnitsEl = document.getElementById('rcv-total-units');
    const totalCostEl = document.getElementById('rcv-total-cost');
    const submitBtn = document.getElementById('rcv-submit-btn');
    const receiptBox = document.getElementById('rcv-receipt-box');
    const receiptTitle = document.getElementById('rcv-receipt-title');
    const receiptDetails = document.getElementById('rcv-receipt-details');
    const recentTbody = document.getElementById('rcv-recent-tbody');

    let allCatalog = Array.isArray(config.allCatalog) ? config.allCatalog : [];
    const barcodeIndex = new Map();
    const productById = new Map();
    const queue = new Map(); // product_id -> { product, qty, unit_cost, batch_no, expiry_date }

    const fmt = (n) => '৳' + Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    function rebuildCatalogIndex(list) {
        barcodeIndex.clear();
        productById.clear();
        (list || []).forEach((p) => {
            productById.set(p.id, p);
            if (p.barcode) barcodeIndex.set(String(p.barcode).trim().toLowerCase(), p);
            if (p.sku) barcodeIndex.set(String(p.sku).trim().toLowerCase(), p);
        });
    }
    rebuildCatalogIndex(allCatalog);

    // Web Audio beeps
    let audioCtx = null;
    function playTone(freq, durationMs, type = 'sine', gainVal = 0.08) {
        if (!beepToggle?.checked) return;
        try {
            audioCtx = audioCtx || new (window.AudioContext || window.webkitAudioContext)();
            if (audioCtx.state === 'suspended') audioCtx.resume();
            const osc = audioCtx.createOscillator();
            const gain = audioCtx.createGain();
            osc.type = type;
            osc.frequency.value = freq;
            gain.gain.value = gainVal;
            osc.connect(gain);
            gain.connect(audioCtx.destination);
            osc.start();
            osc.stop(audioCtx.currentTime + durationMs / 1000);
        } catch (e) {}
    }
    const beepScan = () => playTone(1240, 65, 'sine', 0.09);
    const beepWarn = () => playTone(360, 150, 'triangle', 0.09);
    const beepSuccess = () => {
        playTone(880, 65, 'sine', 0.08);
        setTimeout(() => playTone(1320, 95, 'sine', 0.08), 80);
    };

    function defaultExpiryFor(product) {
        if (!product) return '';
        const days = Number(product.shelf_life_days || 0);
        if (days > 0) {
            const d = new Date();
            d.setDate(d.getDate() + days);
            return d.toISOString().slice(0, 10);
        }
        if (product.is_expiry_tracked) {
            const d = new Date();
            d.setDate(d.getDate() + 180);
            return d.toISOString().slice(0, 10);
        }
        return '';
    }

    function showLastScanned(product, addedQty) {
        if (!lastStripEl) return;
        const entry = queue.get(product.id);
        lastStripEl.innerHTML = `
            <div>
                <div class="pos-last-name">${esc(product.name)}</div>
                <div class="pos-last-meta">${esc(product.barcode || product.sku || '')} &middot; Current Stock: ${Number(product.on_hand || 0)} &middot; Cost: ${fmt(product.cost_price)}</div>
            </div>
            <div class="pos-last-badge">+${addedQty} queued (${entry ? entry.qty : addedQty} total)</div>
        `;
        lastStripEl.classList.add('is-show');
    }

    // Missing Product Registration Panel
    let missingPanelOpen = false;

    function closeMissingPanel() {
        missingPanelOpen = false;
        if (missingPanel) missingPanel.style.display = 'none';
        if (regErrorEl) {
            regErrorEl.style.display = 'none';
            regErrorEl.textContent = '';
        }
    }

    function openMissingPanel(barcodeText, isManual = false) {
        if (!missingPanel) return;
        missingPanelOpen = true;
        const code = String(barcodeText || '').trim();
        missingHeading.textContent = isManual
            ? 'Register New Product & Barcode'
            : `Barcode "${code}" Not Found — Register New Product`;
        missingSubtext.textContent = isManual
            ? 'Enter the product details and barcode below to save it to the catalog and add it to the receiving queue.'
            : 'This barcode is not in the database yet. Camera auto-scan is paused while you register this product below.';
        regBarcodeIn.value = code;
        regNameIn.value = '';
        regCostIn.value = '';
        regSellIn.value = '';
        regShelfIn.value = '';
        regExpiryChk.checked = false;
        regErrorEl.style.display = 'none';
        missingPanel.style.display = 'block';
        if (lastStripEl && code && !isManual) {
            lastStripEl.innerHTML = `
                <div>
                    <div class="pos-last-name" style="color:#92400e;">Barcode "${esc(code)}" not found in database</div>
                    <div class="pos-last-meta">Fill in the registration form below to save it and add it to inventory.</div>
                </div>
                <div class="pos-last-badge" style="background:#fef3c7;color:#92400e;border-color:#fcd34d;">New Product</div>
            `;
            lastStripEl.classList.add('is-show');
        }
        missingPanel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        if (code) regNameIn.focus();
        else regBarcodeIn.focus();
    }

    async function saveRegisteredProduct() {
        const barcode = (regBarcodeIn.value || '').trim();
        const name = (regNameIn.value || '').trim();
        const costRaw = regCostIn.value;

        if (!barcode || !name || costRaw === '') {
            regErrorEl.textContent = 'Barcode, Product Name, and Unit Cost Price are required.';
            regErrorEl.style.display = 'block';
            return;
        }

        regErrorEl.style.display = 'none';
        const origLabel = regSaveBtn.textContent;
        regSaveBtn.disabled = true;
        regSaveBtn.textContent = 'Registering...';

        try {
            const payload = {
                branch_id: Number(branchSel.value),
                barcode,
                name,
                category_id: regCatSel.value ? Number(regCatSel.value) : null,
                brand_id: regBrandSel.value ? Number(regBrandSel.value) : null,
                unit_id: regUnitSel.value ? Number(regUnitSel.value) : null,
                cost_price: Number(costRaw),
                selling_price: regSellIn.value !== '' ? Number(regSellIn.value) : null,
                shelf_life_days: regShelfIn.value !== '' ? Number(regShelfIn.value) : null,
                is_expiry_tracked: Boolean(regExpiryChk.checked),
                supplier_id: selectedSupplier ? Number(selectedSupplier.id) : null,
            };

            const res = await fetch('/api/intellishop/receiving/products', {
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
                regErrorEl.textContent = firstErr || 'Could not register product.';
                regErrorEl.style.display = 'block';
                return;
            }

            const newProduct = json.data;
            allCatalog.push(newProduct);
            rebuildCatalogIndex(allCatalog);
            closeMissingPanel();
            addToQueue(newProduct, 1);
            beepSuccess();
            window.IntelliShopUX?.toast(json.message || 'Product registered & added to receiving queue!', 'success', 2600);
            scanInput.focus();
        } catch (err) {
            regErrorEl.textContent = 'Network error registering product.';
            regErrorEl.style.display = 'block';
        } finally {
            regSaveBtn.disabled = false;
            regSaveBtn.textContent = origLabel;
        }
    }

    manualRegBtn?.addEventListener('click', () => openMissingPanel('', true));
    missingCloseBtn?.addEventListener('click', closeMissingPanel);
    regCancelBtn?.addEventListener('click', closeMissingPanel);
    regSaveBtn?.addEventListener('click', saveRegisteredProduct);
    [regBarcodeIn, regNameIn, regCostIn, regSellIn, regShelfIn].forEach((el) => {
        el?.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') {
                e.preventDefault();
                saveRegisteredProduct();
            } else if (e.key === 'Escape') {
                closeMissingPanel();
            }
        });
    });

    // Queue management
    function addToQueue(product, qty = 1) {
        const existing = queue.get(product.id);
        if (existing) {
            existing.qty += qty;
        } else {
            queue.set(product.id, {
                product,
                qty,
                unit_cost: Number(product.cost_price || 0),
                batch_no: '',
                expiry_date: defaultExpiryFor(product),
            });
        }
        renderQueue();
        showLastScanned(product, qty);
        beepScan();
    }

    function updateTotals() {
        let totalUnits = 0;
        let totalCost = 0;
        queue.forEach((entry) => {
            totalUnits += Number(entry.qty || 0);
            totalCost += Number(entry.qty || 0) * Number(entry.unit_cost || 0);
        });
        itemCountEl.textContent = `${queue.size} ${queue.size === 1 ? 'item' : 'items'}`;
        totalUnitsEl.textContent = `${totalUnits} ${totalUnits === 1 ? 'unit' : 'units'}`;
        totalCostEl.textContent = fmt(totalCost);
        submitBtn.disabled = queue.size === 0;
    }

    function renderQueue() {
        if (queue.size === 0) {
            queueListEl.innerHTML = '<div style="text-align:center;color:#94a3b8;font-size:0.82rem;padding:2rem 0;">Scan a barcode or enter one on the left to queue items for inventory intake.</div>';
            updateTotals();
            return;
        }

        queueListEl.innerHTML = Array.from(queue.values()).map((entry) => {
            const p = entry.product;
            const expReq = p.is_expiry_tracked ? ' *' : '';
            return `
                <div class="rcv-item-card" data-pid="${p.id}">
                    <div class="rcv-item-top">
                        <div>
                            <div class="rcv-item-name">${esc(p.name)}</div>
                            <div class="rcv-item-meta">${esc(p.barcode || p.sku || '')} &middot; On hand: ${Number(p.on_hand || 0)}${p.is_expiry_tracked ? ' &middot; <span style="color:#b45309;font-weight:700;">Expiry Tracked</span>' : ''}</div>
                        </div>
                        <button type="button" class="rcv-remove-btn" data-rem="${p.id}" title="Remove">&times;</button>
                    </div>
                    <div class="rcv-item-controls">
                        <div>
                            <span class="rcv-mini-label">Qty to Add</span>
                            <div class="rcv-qty-stepper">
                                <button type="button" class="rcv-qty-btn" data-dec="${p.id}">-</button>
                                <input type="number" class="rcv-mini-input" data-qty="${p.id}" min="1" value="${entry.qty}" style="text-align:center;font-weight:700;">
                                <button type="button" class="rcv-qty-btn" data-inc="${p.id}">+</button>
                            </div>
                        </div>
                        <div>
                            <span class="rcv-mini-label">Unit Cost (৳)</span>
                            <input type="number" class="rcv-mini-input" data-cost="${p.id}" min="0" step="0.01" value="${Number(entry.unit_cost).toFixed(2)}">
                        </div>
                        <div>
                            <span class="rcv-mini-label">Line Cost</span>
                            <div class="rcv-mini-input" data-sub="${p.id}" style="display:flex;align-items:center;font-weight:700;background:#f1f5f9;font-family:var(--is-mono,monospace);">${fmt(entry.qty * entry.unit_cost)}</div>
                        </div>
                    </div>
                    <div class="rcv-item-controls-row2">
                        <div>
                            <span class="rcv-mini-label">Batch No (Auto if blank)</span>
                            <input type="text" class="rcv-mini-input" data-batch="${p.id}" value="${esc(entry.batch_no)}" placeholder="Auto-generated">
                        </div>
                        <div>
                            <span class="rcv-mini-label">Expiry Date${expReq}</span>
                            <input type="date" class="rcv-mini-input" data-exp="${p.id}" value="${esc(entry.expiry_date)}" ${p.is_expiry_tracked ? 'required' : ''}>
                        </div>
                    </div>
                </div>
            `;
        }).join('');

        updateTotals();
    }

    queueListEl.addEventListener('click', (e) => {
        const inc = e.target.closest('[data-inc]');
        const dec = e.target.closest('[data-dec]');
        const rem = e.target.closest('[data-rem]');
        if (inc) {
            const entry = queue.get(Number(inc.getAttribute('data-inc')));
            if (entry) {
                entry.qty += 1;
                renderQueue();
            }
        } else if (dec) {
            const id = Number(dec.getAttribute('data-dec'));
            const entry = queue.get(id);
            if (entry) {
                if (entry.qty <= 1) queue.delete(id);
                else entry.qty -= 1;
                renderQueue();
            }
        } else if (rem) {
            queue.delete(Number(rem.getAttribute('data-rem')));
            renderQueue();
        }
    });

    queueListEl.addEventListener('input', (e) => {
        const t = e.target;
        if (t.hasAttribute('data-qty')) {
            const id = Number(t.getAttribute('data-qty'));
            const entry = queue.get(id);
            if (entry) {
                entry.qty = Math.max(1, parseInt(t.value || '1', 10));
                const subEl = queueListEl.querySelector(`[data-sub="${id}"]`);
                if (subEl) subEl.textContent = fmt(entry.qty * entry.unit_cost);
                updateTotals();
            }
        } else if (t.hasAttribute('data-cost')) {
            const id = Number(t.getAttribute('data-cost'));
            const entry = queue.get(id);
            if (entry) {
                entry.unit_cost = Math.max(0, Number(t.value || 0));
                const subEl = queueListEl.querySelector(`[data-sub="${id}"]`);
                if (subEl) subEl.textContent = fmt(entry.qty * entry.unit_cost);
                updateTotals();
            }
        } else if (t.hasAttribute('data-batch')) {
            const entry = queue.get(Number(t.getAttribute('data-batch')));
            if (entry) entry.batch_no = t.value;
        } else if (t.hasAttribute('data-exp')) {
            const entry = queue.get(Number(t.getAttribute('data-exp')));
            if (entry) entry.expiry_date = t.value;
        }
    });

    // Supplier Selector (same UX pattern as POS Customer Selector)
    let selectedSupplier = null;
    let supplierSearchTimer = null;

    function closeSupplierQuickForm() {
        if (supplierQuickForm) supplierQuickForm.style.display = 'none';
        if (newSupErrorEl) {
            newSupErrorEl.style.display = 'none';
            newSupErrorEl.textContent = '';
        }
    }

    function openSupplierQuickForm(prefill) {
        if (!supplierQuickForm) return;
        supplierResultsEl.classList.remove('is-open');
        const q = String(prefill || '').trim();
        const looksLikePhone = q.length >= 3 && /^[+\d\s\-()]+$/.test(q);
        newSupNameIn.value = looksLikePhone ? '' : q;
        newSupPhoneIn.value = looksLikePhone ? q : '';
        newSupContactIn.value = '';
        newSupEmailIn.value = '';
        newSupErrorEl.style.display = 'none';
        supplierQuickForm.style.display = 'block';
        newSupNameIn.focus();
    }

    function selectSupplier(s) {
        selectedSupplier = s;
        closeSupplierQuickForm();
        supplierIdIn.value = String(s.id);
        supplierPillNameEl.textContent = s.name || `Supplier #${s.id}`;
        const meta = [s.contact_person, s.phone].filter(Boolean).join(' • ') || 'Active Supplier';
        supplierPillMetaEl.textContent = meta;
        supplierInputBox.style.display = 'none';
        supplierSelectedEl.style.display = 'flex';
        supplierResultsEl.classList.remove('is-open');
    }

    function clearSelectedSupplier() {
        selectedSupplier = null;
        closeSupplierQuickForm();
        supplierIdIn.value = '';
        supplierSearchIn.value = '';
        supplierSelectedEl.style.display = 'none';
        supplierInputBox.style.display = 'block';
        supplierResultsEl.innerHTML = '';
        supplierResultsEl.classList.remove('is-open');
    }

    async function fetchSuppliers(query) {
        try {
            const q = String(query || '').trim();
            const res = await fetch(`/api/intellishop/suppliers?per_page=8&search=${encodeURIComponent(q)}`, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });
            if (!res.ok) return;
            const json = await res.json();
            const rows = Array.isArray(json.data) ? json.data : [];
            const regBtnHtml = `
                <button type="button" class="pos-customer-register-trigger" id="rcv-open-sup-register">
                    + Register new supplier${q ? ` ("${esc(q)}")` : ''}
                </button>
            `;

            if (!rows.length) {
                supplierResultsEl.innerHTML = `
                    <div style="padding:8px 10px;font-size:0.78rem;color:#64748b;">
                        No supplier found${q ? ` for "<strong>${esc(q)}</strong>"` : ''}.
                    </div>
                    ${regBtnHtml}
                `;
                supplierResultsEl.querySelector('#rcv-open-sup-register')?.addEventListener('click', () => openSupplierQuickForm(q));
                supplierResultsEl.classList.add('is-open');
                return;
            }

            supplierResultsEl.innerHTML = rows.map((s) => `
                <button type="button" class="pos-customer-option" data-sid="${s.id}">
                    <span>
                        <div style="font-weight:600;">${esc(s.name)}</div>
                        <div style="font-size:0.72rem;color:#64748b;">${esc(s.contact_person || s.phone || s.email || 'Active supplier')}</div>
                    </span>
                </button>
            `).join('') + regBtnHtml;

            supplierResultsEl.querySelectorAll('.pos-customer-option').forEach((btn, idx) => {
                btn.addEventListener('click', () => selectSupplier(rows[idx]));
            });
            supplierResultsEl.querySelector('#rcv-open-sup-register')?.addEventListener('click', () => openSupplierQuickForm(q));
            supplierResultsEl.classList.add('is-open');
        } catch (err) {}
    }

    async function saveQuickSupplier() {
        const name = (newSupNameIn.value || '').trim();
        if (!name) {
            newSupErrorEl.textContent = 'Supplier company name is required.';
            newSupErrorEl.style.display = 'block';
            return;
        }
        newSupErrorEl.style.display = 'none';
        const orig = newSupSaveBtn.textContent;
        newSupSaveBtn.disabled = true;
        newSupSaveBtn.textContent = 'Saving...';

        try {
            const res = await fetch('/api/intellishop/receiving/suppliers', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({
                    name,
                    contact_person: (newSupContactIn.value || '').trim() || null,
                    phone: (newSupPhoneIn.value || '').trim() || null,
                    email: (newSupEmailIn.value || '').trim() || null,
                }),
                credentials: 'same-origin',
            });
            const json = await res.json();
            if (!res.ok) {
                const firstErr = json.errors ? Object.values(json.errors).flat()[0] : json.message;
                newSupErrorEl.textContent = firstErr || 'Could not register supplier.';
                newSupErrorEl.style.display = 'block';
                return;
            }
            selectSupplier(json.data);
            window.IntelliShopUX?.toast(json.message || 'Supplier registered and attached.', 'success', 2400);
        } catch (err) {
            newSupErrorEl.textContent = 'Network error registering supplier.';
            newSupErrorEl.style.display = 'block';
        } finally {
            newSupSaveBtn.disabled = false;
            newSupSaveBtn.textContent = orig;
        }
    }

    supplierSearchIn?.addEventListener('input', () => {
        clearTimeout(supplierSearchTimer);
        supplierSearchTimer = setTimeout(() => fetchSuppliers(supplierSearchIn.value), 180);
    });
    supplierSearchIn?.addEventListener('focus', () => {
        if (!selectedSupplier) fetchSuppliers(supplierSearchIn.value);
    });
    supplierClearBtn?.addEventListener('click', clearSelectedSupplier);
    newSupSaveBtn?.addEventListener('click', saveQuickSupplier);
    newSupCancelX?.addEventListener('click', closeSupplierQuickForm);
    newSupCancelBtn?.addEventListener('click', closeSupplierQuickForm);
    document.addEventListener('click', (e) => {
        if (supplierResultsEl && !e.target.closest('#rcv-supplier-wrap')) {
            supplierResultsEl.classList.remove('is-open');
        }
    });

    // Barcode Lookup (triggers Missing Product Registration panel if not found!)
    async function processBarcode(rawCode) {
        const code = String(rawCode || '').trim();
        if (!code) return;
        const key = code.toLowerCase();

        let match = barcodeIndex.get(key);
        if (!match) {
            try {
                const res = await fetch(`/api/intellishop/receiving/products?branch_id=${encodeURIComponent(branchSel.value)}&q=${encodeURIComponent(code)}`, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                });
                if (res.ok) {
                    const json = await res.json();
                    const list = Array.isArray(json.data) ? json.data : [];
                    const isNumericCode = /^\d{4,}$/.test(code);
                    match = list.find((p) => String(p.barcode || '').toLowerCase() === key || String(p.sku || '').toLowerCase() === key)
                        || (!isNumericCode && list.length === 1 ? list[0] : null);
                    if (match && !productById.has(match.id)) {
                        allCatalog.push(match);
                        rebuildCatalogIndex(allCatalog);
                    }
                }
            } catch (e) {}
        }

        if (match) {
            closeMissingPanel();
            addToQueue(match, 1);
            scanInput.value = '';
            scanInput.focus();
            return;
        }

        // Barcode not found in DB -> prompt inline product registration!
        beepWarn();
        openMissingPanel(code, false);
        scanInput.value = '';
    }

    async function refreshBranchCatalog() {
        try {
            const res = await fetch(`/api/intellishop/receiving/products?branch_id=${encodeURIComponent(branchSel.value)}&all=1`, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });
            if (!res.ok) return;
            const json = await res.json();
            allCatalog = Array.isArray(json.data) ? json.data : [];
            rebuildCatalogIndex(allCatalog);
        } catch (e) {}
    }

    // Fast Camera Scanner (Iriun Webcam / Laptop Camera + BarcodeDetector + ZXing + Server Decode)
    let mediaStream = null;
    let cameraActive = false;
    let waitingForIriun = false;
    let detectTimer = null;
    let serverScanTimer = null;
    let iriunPollTimer = null;
    let nativeDetector = null;
    let zxingReader = null;
    let serverScanBusy = false;
    let lastDecodedCode = '';
    let lastDecodedAt = 0;

    if ('BarcodeDetector' in window) {
        try {
            nativeDetector = new window.BarcodeDetector({
                formats: ['ean_13', 'ean_8', 'upc_a', 'upc_e', 'code_128', 'code_39', 'qr_code', 'itf', 'codabar'],
            });
        } catch (e) {
            nativeDetector = null;
        }
    }

    function isIriunLabel(label) {
        return /iriun|epoccam|droidcam|camo|continuity/i.test(String(label || ''));
    }

    function findIriunCamera(cams) {
        return cams.find((c) => isIriunLabel(c.label)) || null;
    }

    function setCamStatus(msg) {
        if (camStatusEl) camStatusEl.innerHTML = `<span>${esc(msg)}</span><span style="opacity:0.7;">Fast Scan</span>`;
    }

    async function populateCameras(requestPerm = false) {
        if (!navigator.mediaDevices?.enumerateDevices) return [];
        if (requestPerm) {
            try {
                const tmp = await navigator.mediaDevices.getUserMedia({ video: true, audio: false });
                tmp.getTracks().forEach((t) => t.stop());
            } catch (e) {}
        }
        const devices = await navigator.mediaDevices.enumerateDevices();
        const cams = devices.filter((d) => d.kind === 'videoinput');
        cameraSelect.innerHTML = cams.length
            ? cams.map((c, i) => `<option value="${esc(c.deviceId)}">${esc(c.label || `Camera ${i + 1}`)}</option>`).join('')
            : '<option value="">No camera detected</option>';
        return cams;
    }

    function handleCameraDecode(rawText) {
        if (missingPanelOpen) return;
        const code = String(rawText || '').trim();
        if (!code || /^https?:\/\//i.test(code)) return;
        const now = Date.now();
        if (code === lastDecodedCode && now - lastDecodedAt < 1800) return;
        lastDecodedCode = code;
        lastDecodedAt = now;
        if (scanReticle) {
            scanReticle.classList.add('is-hit');
            setTimeout(() => scanReticle.classList.remove('is-hit'), 400);
        }
        setCamStatus(`Scanned: ${code}`);
        processBarcode(code);
    }

    async function captureAndDecodeViaApi(manual = false) {
        if (!cameraActive || missingPanelOpen || !liveVideo.videoWidth || serverScanBusy) return;
        serverScanBusy = true;
        try {
            const w = Math.min(960, liveVideo.videoWidth);
            const h = Math.round((liveVideo.videoHeight / liveVideo.videoWidth) * w);
            captureCanvas.width = w;
            captureCanvas.height = h;
            const ctx = captureCanvas.getContext('2d');
            ctx.drawImage(liveVideo, 0, 0, w, h);
            const dataUrl = captureCanvas.toDataURL('image/jpeg', 0.85);
            const res = await fetch('/api/intellishop/receiving/barcode/decode', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({ image: dataUrl }),
                credentials: 'same-origin',
            });
            if (res.ok) {
                const json = await res.json();
                if (json.barcode) handleCameraDecode(json.barcode);
                else if (manual) setCamStatus('No barcode detected in frame — move slightly closer.');
            }
        } catch (e) {} finally {
            serverScanBusy = false;
        }
    }

    function startDetectionLoops() {
        clearInterval(detectTimer);
        clearInterval(serverScanTimer);

        if (nativeDetector) {
            detectTimer = setInterval(async () => {
                if (!cameraActive || liveVideo.readyState < 2) return;
                try {
                    const hits = await nativeDetector.detect(liveVideo);
                    if (hits && hits.length && hits[0].rawValue) {
                        handleCameraDecode(hits[0].rawValue);
                    }
                } catch (e) {}
            }, 140);
        } else if (window.ZXing?.BrowserMultiFormatReader) {
            try {
                zxingReader = zxingReader || new window.ZXing.BrowserMultiFormatReader();
                detectTimer = setInterval(async () => {
                    if (!cameraActive || !liveVideo.videoWidth) return;
                    try {
                        captureCanvas.width = Math.min(720, liveVideo.videoWidth);
                        captureCanvas.height = Math.round((liveVideo.videoHeight / liveVideo.videoWidth) * captureCanvas.width);
                        captureCanvas.getContext('2d').drawImage(liveVideo, 0, 0, captureCanvas.width, captureCanvas.height);
                        const result = await zxingReader.decodeFromImageUrl(captureCanvas.toDataURL('image/jpeg', 0.8));
                        if (result?.text) handleCameraDecode(result.text);
                    } catch (e) {}
                }, 260);
            } catch (e) {}
        }

        serverScanTimer = setInterval(() => captureAndDecodeViaApi(false), 1100);
    }

    function stopIriunWait() {
        waitingForIriun = false;
        clearInterval(iriunPollTimer);
        if (usbWaitBox) usbWaitBox.classList.remove('is-show');
    }

    function stopCamera() {
        stopIriunWait();
        cameraActive = false;
        clearInterval(detectTimer);
        clearInterval(serverScanTimer);
        if (mediaStream) {
            mediaStream.getTracks().forEach((t) => t.stop());
            mediaStream = null;
        }
        liveVideo.srcObject = null;
        cameraBox.classList.remove('is-open');
        if (idleStage) idleStage.style.display = '';
        cameraBtnLabel.textContent = 'Open Camera';
    }

    async function startLiveStream(deviceId) {
        stopIriunWait();
        try {
            if (mediaStream) {
                mediaStream.getTracks().forEach((t) => t.stop());
                mediaStream = null;
            }
            const constraints = deviceId
                ? { video: { deviceId: { exact: deviceId }, width: { ideal: 1280 }, height: { ideal: 720 } }, audio: false }
                : { video: { facingMode: 'environment', width: { ideal: 1280 }, height: { ideal: 720 } }, audio: false };
            mediaStream = await navigator.mediaDevices.getUserMedia(constraints);
            liveVideo.srcObject = mediaStream;
            await liveVideo.play();
            cameraActive = true;
            if (idleStage) idleStage.style.display = 'none';
            cameraBox.classList.add('is-open');
            cameraReaderWrap.style.display = 'block';
            cameraBtnLabel.textContent = 'Close Camera';
            if (deviceId) cameraSelect.value = deviceId;
            setCamStatus('Hold an incoming product barcode steady inside the frame.');
            startDetectionLoops();
        } catch (err) {
            window.IntelliShopUX?.toast(`Camera error: ${err?.message || 'Permission denied'}. Use http://localhost:8000/receiving in Chrome.`, 'error', 4000);
            stopCamera();
        }
    }

    async function startCameraFlow() {
        if (!navigator.mediaDevices?.getUserMedia) {
            window.IntelliShopUX?.toast('Camera API unavailable. Open http://localhost:8000/receiving in Chrome.', 'error');
            return;
        }
        if (idleStage) idleStage.style.display = 'none';
        cameraBox.classList.add('is-open');
        cameraBtnLabel.textContent = 'Close Camera';
        const cams = await populateCameras(true);
        const iriun = findIriunCamera(cams);
        if (iriun) {
            await startLiveStream(iriun.deviceId);
            return;
        }
        if (cams.length > 0) {
            await startLiveStream(cams[0].deviceId);
            return;
        }
        waitingForIriun = true;
        cameraReaderWrap.style.display = 'none';
        usbWaitBox.classList.add('is-show');
    }

    cameraBtn?.addEventListener('click', () => (cameraActive || waitingForIriun) ? stopCamera() : startCameraFlow());
    idleStartBtn?.addEventListener('click', () => (!cameraActive && !waitingForIriun) && startCameraFlow());
    cameraCloseBtn?.addEventListener('click', stopCamera);
    cameraSnapBtn?.addEventListener('click', () => captureAndDecodeViaApi(true));
    cameraRefreshBtn?.addEventListener('click', async () => {
        const cams = await populateCameras(true);
        const iriun = findIriunCamera(cams);
        if (iriun) startLiveStream(iriun.deviceId);
        else if (cams.length) startLiveStream(cameraSelect.value || cams[0].deviceId);
    });
    cameraSelect?.addEventListener('change', () => cameraSelect.value && startLiveStream(cameraSelect.value));
    useWebcamBtn?.addEventListener('click', async () => {
        const cams = await populateCameras(false);
        startLiveStream(cams[0]?.deviceId || '');
    });
    usbRecheckBtn?.addEventListener('click', async () => {
        const cams = await populateCameras(true);
        const iriun = findIriunCamera(cams);
        if (iriun) startLiveStream(iriun.deviceId);
        else window.IntelliShopUX?.toast('Camera not detected yet.', 'error', 2200);
    });

    // Keyboard & input events
    scanInput?.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            scanInput.value = '';
            return;
        }
        if (e.key !== 'Enter') return;
        e.preventDefault();
        processBarcode(scanInput.value);
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'F2') {
            e.preventDefault();
            scanInput.focus();
            scanInput.select();
        } else if (e.key === 'F9') {
            if (!submitBtn.disabled) {
                e.preventDefault();
                submitBtn.click();
            }
        }
    });

    clearQueueBtn?.addEventListener('click', () => {
        queue.clear();
        notesIn.value = '';
        clearSelectedSupplier();
        renderQueue();
        scanInput.focus();
    });

    branchSel?.addEventListener('change', () => {
        queue.clear();
        renderQueue();
        refreshBranchCatalog();
    });

    // Submit Receiving -> Add to Inventory
    submitBtn?.addEventListener('click', async () => {
        if (queue.size === 0) return;

        // Validate expiry dates for expiry-tracked products before sending
        for (const entry of queue.values()) {
            if (entry.product.is_expiry_tracked && !entry.expiry_date) {
                beepWarn();
                window.IntelliShopUX?.toast(`Expiry date is required for ${entry.product.name}.`, 'error', 3000);
                return;
            }
        }

        const payload = {
            branch_id: Number(branchSel.value),
            supplier_id: selectedSupplier ? Number(selectedSupplier.id) : null,
            notes: (notesIn.value || '').trim() || null,
            items: Array.from(queue.values()).map((entry) => ({
                product_id: entry.product.id,
                quantity_received: Number(entry.qty),
                unit_cost: Number(entry.unit_cost || 0),
                batch_no: (entry.batch_no || '').trim() || null,
                expiry_date: entry.expiry_date || null,
            })),
        };

        const origText = submitBtn.textContent;
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<span class="is-spinner"></span>Adding to Inventory...';

        try {
            const res = await fetch('/api/intellishop/receiving/direct', {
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
                beepWarn();
                window.IntelliShopUX?.toast(firstErr || 'Could not receive stock.', 'error', 3500);
                return;
            }

            const data = json.data;
            (data.items || []).forEach((it) => {
                const p = productById.get(it.product_id);
                if (p) p.on_hand = it.stock_after;
            });

            const poSuffix = data.purchase_order_id ? ` (Recorded as #PO-${data.purchase_order_id})` : '';
            receiptTitle.textContent = `✓ +${data.total_units} units added to ${data.branch_name}${poSuffix}`;
            receiptDetails.innerHTML = (data.supplier_name ? `<div style="margin-bottom:4px;">Supplier: <strong>${esc(data.supplier_name)}</strong></div>` : '')
                + (data.items || []).map((it) =>
                    `<div>${esc(it.name)} &times; +${it.quantity_received} &bull; Batch <code>${esc(it.batch_no)}</code> &bull; Stock: <strong>${it.stock_before} &rarr; ${it.stock_after}</strong></div>`
                ).join('');
            receiptBox.classList.add('is-show');

            const emptyRow = recentTbody.querySelector('td[colspan]');
            if (emptyRow) recentTbody.innerHTML = '';
            (data.items || []).slice().reverse().forEach((it) => {
                const tr = document.createElement('tr');
                tr.innerHTML = `
                    <td style="font-family:var(--is-mono);font-weight:600;">#${it.purchase_id}</td>
                    <td style="font-weight:600;">${esc(it.name)}</td>
                    <td>${esc(data.supplier_name || 'Direct Intake')}</td>
                    <td style="font-family:var(--is-mono);font-size:0.78rem;">${esc(it.batch_no)}</td>
                    <td>${esc(it.expiry_date || 'No Expiry')}</td>
                    <td style="font-weight:700;color:#047857;font-family:var(--is-mono);">+${it.quantity_received}</td>
                    <td style="font-family:var(--is-mono);">${fmt(it.unit_cost)}</td>
                    <td>${esc((data.received_at || '').slice(0, 16))}</td>
                `;
                recentTbody.prepend(tr);
            });

            queue.clear();
            notesIn.value = '';
            clearSelectedSupplier();
            renderQueue();
            beepSuccess();
            window.IntelliShopUX?.toast(json.message || 'Stock added to inventory!', 'success', 2800);
            scanInput.focus();
        } catch (err) {
            beepWarn();
            window.IntelliShopUX?.toast('Network error while adding stock to inventory.', 'error');
        } finally {
            submitBtn.disabled = queue.size === 0;
            submitBtn.textContent = origText;
        }
    });

    renderQueue();

    // If redirected from POS with ?register_barcode=..., open registration form immediately
    const initialRegBarcode = new URLSearchParams(window.location.search).get('register_barcode');
    if (initialRegBarcode && initialRegBarcode.trim()) {
        openMissingPanel(initialRegBarcode.trim(), false);
    }
})();
