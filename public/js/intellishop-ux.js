/**
 * IntelliShop Smooth UX, History Management & Async Interactions Engine
 * Zero extra dependencies. Progressive enhancement over standard Laravel Blade + REST API.
 */
(function () {
    'use strict';

    const state = {
        activeControllers: new Map(),
        prefetchedUrls: new Set(),
        scrollMemory: new Map(),
        progressTimer: null,
    };

    /* ------------------------------------------------------------------
     * 1. Top Progress Bar
     * ------------------------------------------------------------------ */
    function getProgressBar() {
        let bar = document.getElementById('is-progress-bar');
        if (!bar) {
            bar = document.createElement('div');
            bar.id = 'is-progress-bar';
            bar.className = 'is-progress-bar';
            document.body.prepend(bar);
        }
        return bar;
    }

    function startProgress() {
        const bar = getProgressBar();
        clearTimeout(state.progressTimer);
        bar.style.width = '18%';
        bar.classList.add('is-active');
        state.progressTimer = setTimeout(() => {
            bar.style.width = '72%';
        }, 180);
    }

    function finishProgress() {
        const bar = getProgressBar();
        clearTimeout(state.progressTimer);
        bar.style.width = '100%';
        state.progressTimer = setTimeout(() => {
            bar.classList.remove('is-active');
            setTimeout(() => { bar.style.width = '0%'; }, 200);
        }, 160);
    }

    /* ------------------------------------------------------------------
     * 2. Toast Notifications
     * ------------------------------------------------------------------ */
    function getToastStack() {
        let stack = document.getElementById('is-toast-stack');
        if (!stack) {
            stack = document.createElement('div');
            stack.id = 'is-toast-stack';
            stack.className = 'is-toast-stack';
            stack.setAttribute('aria-live', 'polite');
            document.body.appendChild(stack);
        }
        return stack;
    }

    function toast(message, type = 'success', duration = 4200) {
        if (!message) return;
        const stack = getToastStack();
        const el = document.createElement('div');
        el.className = `is-toast is-${type}`;
        el.innerHTML = `
            <span>${escapeHtml(message)}</span>
            <button type="button" class="is-toast-close" aria-label="Dismiss">&times;</button>
        `;
        const dismiss = () => {
            el.classList.remove('is-show');
            setTimeout(() => el.remove(), 200);
        };
        el.querySelector('.is-toast-close').addEventListener('click', dismiss);
        stack.appendChild(el);
        requestAnimationFrame(() => el.classList.add('is-show'));
        if (duration > 0) {
            setTimeout(dismiss, duration);
        }
    }

    function escapeHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    /* ------------------------------------------------------------------
     * 3. Collapsible Desktop Sidebar + Mobile Drawer + Auto Responsive Tables
     * ------------------------------------------------------------------ */
    function isMobileViewport() {
        return window.matchMedia('(max-width: 1024px)').matches;
    }

    function ensureResponsiveTables(root = document) {
        root.querySelectorAll('.is-page-body table').forEach((table) => {
            if (table.closest('.is-table-wrap, .table-responsive, .table-wrapper, .data-table-card')) {
                return;
            }
            const wrapper = document.createElement('div');
            wrapper.className = 'is-table-wrap';
            table.parentNode.insertBefore(wrapper, table);
            wrapper.appendChild(table);
        });
    }

    function initSidebar() {
        const sidebar = document.getElementById('is-sidebar');
        const toggle = document.getElementById('is-menu-toggle');
        const closeBtn = document.getElementById('is-sidebar-close');
        const backdrop = document.getElementById('is-sidebar-backdrop');
        if (!sidebar || !toggle || !backdrop) return;

        const closeDrawer = () => {
            sidebar.classList.remove('is-open');
            backdrop.classList.remove('is-open');
            backdrop.setAttribute('aria-hidden', 'true');
            toggle.setAttribute('aria-expanded', 'false');
        };

        const openDrawer = () => {
            sidebar.classList.add('is-open');
            backdrop.classList.add('is-open');
            backdrop.setAttribute('aria-hidden', 'false');
            toggle.setAttribute('aria-expanded', 'true');
        };

        const toggleDrawer = () => {
            sidebar.classList.contains('is-open') ? closeDrawer() : openDrawer();
        };

        toggle.addEventListener('click', toggleDrawer);
        if (closeBtn) closeBtn.addEventListener('click', closeDrawer);
        backdrop.addEventListener('click', closeDrawer);

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && sidebar.classList.contains('is-open')) {
                closeDrawer();
            }
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'b') {
                const tag = (document.activeElement && document.activeElement.tagName) || '';
                if (!['INPUT', 'TEXTAREA', 'SELECT'].includes(tag)) {
                    e.preventDefault();
                    toggleDrawer();
                }
            }
        });
    }

    function initUserMenu() {
        const btn = document.getElementById('is-user-menu-btn');
        const pop = document.getElementById('is-user-menu-pop');
        if (!btn || !pop) return;

        const close = () => {
            pop.classList.remove('is-open');
            btn.setAttribute('aria-expanded', 'false');
        };

        btn.addEventListener('click', (e) => {
            e.stopPropagation();
            const open = pop.classList.toggle('is-open');
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        });

        document.addEventListener('click', (e) => {
            if (!pop.contains(e.target) && !btn.contains(e.target)) {
                close();
            }
        });

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && pop.classList.contains('is-open')) {
                close();
            }
        });
    }

    /* ------------------------------------------------------------------
     * 4. Skeleton Rows + Async Swap + Browser History
     * ------------------------------------------------------------------ */
    function renderTableSkeletons(container) {
        container.querySelectorAll('table').forEach((table) => {
            const tbody = table.querySelector('tbody');
            const thCount = table.querySelectorAll('thead th').length || 5;
            if (!tbody) return;
            const widths = ['68%', '52%', '40%', '58%', '46%', '35%'];
            let rowsHtml = '';
            for (let r = 0; r < 5; r++) {
                let cellsHtml = '';
                for (let c = 0; c < thCount; c++) {
                    const w = widths[(r + c) % widths.length];
                    cellsHtml += `<td><div class="is-skeleton-bar" style="width:${w};"></div></td>`;
                }
                rowsHtml += `<tr class="is-skeleton-row">${cellsHtml}</tr>`;
            }
            tbody.innerHTML = rowsHtml;
        });
    }

    function buildUrlFromForm(form) {
        const action = form.getAttribute('action') || window.location.pathname;
        const url = new URL(action, window.location.origin);
        const formData = new FormData(form);
        url.search = '';
        for (const [key, value] of formData.entries()) {
            const trimmed = typeof value === 'string' ? value.trim() : value;
            if (trimmed !== '') {
                url.searchParams.append(key, trimmed);
            }
        }
        // Reset pagination to page 1 whenever search or filters change
        url.searchParams.delete('page');
        return url.toString();
    }

    function syncFormsWithUrl(urlString) {
        const url = new URL(urlString, window.location.origin);
        document.querySelectorAll('form[data-async-form]').forEach((form) => {
            form.querySelectorAll('input[name], select[name]').forEach((field) => {
                if (field.type === 'hidden' || field.type === 'submit') return;
                const paramVal = url.searchParams.get(field.name);
                if (field.type === 'checkbox') {
                    field.checked = paramVal !== null && paramVal !== '' && paramVal !== '0';
                } else {
                    field.value = paramVal !== null ? paramVal : '';
                }
            });
        });
    }

    async function fetchAndSwap(url, targetSelector, historyMode = 'replace') {
        const targets = document.querySelectorAll(targetSelector);
        if (!targets.length) {
            window.location.assign(url);
            return;
        }

        // Cancel any outdated in-flight request for this target
        const prevController = state.activeControllers.get(targetSelector);
        if (prevController) {
            prevController.abort();
        }
        const controller = new AbortController();
        state.activeControllers.set(targetSelector, controller);

        targets.forEach((el) => {
            el.classList.add('is-loading');
            renderTableSkeletons(el);
        });
        startProgress();

        try {
            const response = await fetch(url, {
                method: 'GET',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'text/html, application/xhtml+xml',
                },
                credentials: 'same-origin',
                signal: controller.signal,
            });

            if (response.redirected && response.url.includes('/login')) {
                window.location.assign(response.url);
                return;
            }

            if (!response.ok) {
                throw new Error(`Request failed (${response.status})`);
            }

            const html = await response.text();
            const parser = new DOMParser();
            const doc = parser.parseFromString(html, 'text/html');

            const newTargets = doc.querySelectorAll(targetSelector);
            if (!newTargets.length) {
                window.location.assign(url);
                return;
            }

            targets.forEach((oldEl, idx) => {
                if (newTargets[idx]) {
                    oldEl.innerHTML = newTargets[idx].innerHTML;
                }
                oldEl.classList.remove('is-loading');
            });

            // Update browser history cleanly
            if (historyMode === 'push') {
                state.scrollMemory.set(window.location.href, window.scrollY);
                window.history.pushState({ isAsync: true, targetSelector, url }, '', url);
            } else if (historyMode === 'replace') {
                window.history.replaceState({ isAsync: true, targetSelector, url }, '', url);
            }

            // Re-bind dynamic listeners inside swapped regions
            ensureResponsiveTables();
            bindAsyncPagination();
            bindAsyncActions();

            // Notify module scripts (e.g., Chart.js re-init on reports)
            document.dispatchEvent(new CustomEvent('intellishop:swapped', {
                detail: { url, targetSelector, doc },
            }));
        } catch (err) {
            if (err.name === 'AbortError') return;
            targets.forEach((el) => el.classList.remove('is-loading'));
            toast('Unable to refresh data. Please try again.', 'error');
        } finally {
            if (state.activeControllers.get(targetSelector) === controller) {
                state.activeControllers.delete(targetSelector);
                finishProgress();
            }
        }
    }

    function debounce(fn, wait) {
        let timer = null;
        return function (...args) {
            clearTimeout(timer);
            timer = setTimeout(() => fn.apply(this, args), wait);
        };
    }

    function bindAsyncForms() {
        document.querySelectorAll('form[data-async-form]').forEach((form) => {
            if (form.dataset.isBound === '1') return;
            form.dataset.isBound = '1';

            const targetSelector = form.dataset.asyncTarget || '[data-async-target]';
            const trigger = () => {
                const url = buildUrlFromForm(form);
                fetchAndSwap(url, targetSelector, 'replace');
            };
            const debouncedTrigger = debounce(trigger, 350);

            form.addEventListener('submit', (e) => {
                e.preventDefault();
                trigger();
            });

            form.querySelectorAll('select, input[type="date"], input[type="checkbox"]').forEach((el) => {
                // Remove legacy inline onchange="this.form.submit()" so it stays async!
                if (el.hasAttribute('onchange')) {
                    el.removeAttribute('onchange');
                }
                el.addEventListener('change', trigger);
            });

            form.querySelectorAll('input[type="text"], input[type="search"]').forEach((el) => {
                if (el.dataset.noDebounce === '1') return;
                el.addEventListener('input', debouncedTrigger);
            });
        });
    }

    function bindAsyncPagination() {
        document.querySelectorAll('[data-async-target] .pagination a, [data-async-target] nav[role="navigation"] a').forEach((link) => {
            if (link.dataset.isBound === '1') return;
            link.dataset.isBound = '1';

            link.addEventListener('click', (e) => {
                const href = link.getAttribute('href');
                if (!href || href === '#') return;
                e.preventDefault();
                const container = link.closest('[data-async-target]');
                const selector = container && container.id ? `#${container.id}` : '[data-async-target]';
                fetchAndSwap(href, selector, 'push').then(() => {
                    if (container) {
                        container.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    }
                });
            });
        });
    }

    /* ------------------------------------------------------------------
     * 5. Async Action Forms (POST/DELETE without full-page reload)
     * ------------------------------------------------------------------ */
    function bindAsyncActions() {
        document.querySelectorAll('form[data-async-action]').forEach((form) => {
            if (form.dataset.isBound === '1') return;
            form.dataset.isBound = '1';

            form.addEventListener('submit', async (e) => {
                const confirmMsg = form.dataset.confirm;
                if (confirmMsg && !window.confirm(confirmMsg)) {
                    e.preventDefault();
                    return;
                }

                e.preventDefault();
                const submitter = e.submitter || form.querySelector('button[type="submit"]');
                const originalHtml = submitter ? submitter.innerHTML : '';
                if (submitter) {
                    submitter.disabled = true;
                    submitter.innerHTML = `<span class="is-spinner"></span>${submitter.dataset.loadingText || 'Working...'}`;
                }

                const formData = new FormData(form);
                if (submitter && submitter.name) {
                    formData.set(submitter.name, submitter.value);
                }

                const csrfMeta = document.querySelector('meta[name="csrf-token"]');
                const csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : (formData.get('_token') || '');

                startProgress();
                try {
                    const response = await fetch(form.getAttribute('action'), {
                        method: 'POST',
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest',
                            'X-CSRF-TOKEN': csrfToken,
                            'Accept': 'application/json, text/html',
                        },
                        body: formData,
                        credentials: 'same-origin',
                    });

                    const contentType = response.headers.get('content-type') || '';
                    if (contentType.includes('application/json')) {
                        const data = await response.json();
                        if (!response.ok) {
                            toast(data.message || 'Action failed.', 'error');
                        } else {
                            toast(data.message || form.dataset.successMessage || 'Action completed.', 'success');
                            const refreshTarget = form.dataset.refreshTarget || '[data-async-target]';
                            if (document.querySelector(refreshTarget)) {
                                await fetchAndSwap(window.location.href, refreshTarget, 'none');
                            }
                        }
                    } else {
                        // Server returned HTML (e.g. after standard Laravel redirect)
                        const html = await response.text();
                        const parser = new DOMParser();
                        const doc = parser.parseFromString(html, 'text/html');
                        const refreshTarget = form.dataset.refreshTarget || '[data-async-target]';
                        const targets = document.querySelectorAll(refreshTarget);
                        const newTargets = doc.querySelectorAll(refreshTarget);

                        if (targets.length && newTargets.length) {
                            targets.forEach((oldEl, idx) => {
                                if (newTargets[idx]) {
                                    oldEl.innerHTML = newTargets[idx].innerHTML;
                                }
                            });
                            bindAsyncPagination();
                            bindAsyncActions();
                        }

                        // Extract flash message if present in response
                        const flashEl = doc.querySelector('.alert-success, [data-flash-success]');
                        const msg = flashEl ? flashEl.textContent.trim().replace(/^✓\s*/, '') : (form.dataset.successMessage || 'Updated successfully.');
                        toast(msg, 'success');
                    }
                } catch (err) {
                    toast('Network error while performing action.', 'error');
                } finally {
                    if (submitter && document.body.contains(submitter)) {
                        submitter.disabled = false;
                        submitter.innerHTML = originalHtml;
                    }
                    finishProgress();
                }
            });
        });
    }

    /* ------------------------------------------------------------------
     * 6. Popstate (Browser Back / Forward Restoration)
     * ------------------------------------------------------------------ */
    function initPopstate() {
        window.addEventListener('popstate', (e) => {
            const targetSelector = (e.state && e.state.targetSelector) || '[data-async-target]';
            if (!document.querySelector(targetSelector)) {
                window.location.reload();
                return;
            }
            const url = window.location.href;
            syncFormsWithUrl(url);
            fetchAndSwap(url, targetSelector, 'none').then(() => {
                const savedY = state.scrollMemory.get(url);
                if (typeof savedY === 'number') {
                    window.scrollTo({ top: savedY, behavior: 'auto' });
                }
            });
        });
    }

    /* ------------------------------------------------------------------
     * 7. Product 360° Slide-Over Intelligence Drawer
     * ------------------------------------------------------------------ */
    let drawerChartInstance = null;
    let chartJsLoadingPromise = null;

    function ensureChartJs() {
        if (typeof window.Chart !== 'undefined') {
            return Promise.resolve(window.Chart);
        }
        if (chartJsLoadingPromise) {
            return chartJsLoadingPromise;
        }
        chartJsLoadingPromise = new Promise((resolve, reject) => {
            const script = document.createElement('script');
            script.src = 'https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js';
            script.async = true;
            script.onload = () => resolve(window.Chart);
            script.onerror = () => reject(new Error('Failed to load Chart.js'));
            document.head.appendChild(script);
        });
        return chartJsLoadingPromise;
    }

    function formatBdt(amount) {
        const num = Number(amount || 0);
        return '৳' + num.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function closeProductDrawer() {
        const drawer = document.getElementById('is-product-drawer');
        const backdrop = document.getElementById('is-drawer-backdrop');
        if (drawer) drawer.classList.remove('is-open');
        if (backdrop) {
            backdrop.classList.remove('is-open');
            backdrop.setAttribute('aria-hidden', 'true');
        }
        if (drawerChartInstance) {
            drawerChartInstance.destroy();
            drawerChartInstance = null;
        }
    }

    async function openProductDrawer(productId, branchId = null) {
        const drawer = document.getElementById('is-product-drawer');
        const backdrop = document.getElementById('is-drawer-backdrop');
        const titleEl = document.getElementById('is-drawer-title');
        const subEl = document.getElementById('is-drawer-subtitle');
        const bodyEl = document.getElementById('is-drawer-body');
        if (!drawer || !backdrop || !bodyEl) return;

        // Close spotlight if open
        closeSpotlight();

        drawer.classList.add('is-open');
        backdrop.classList.add('is-open');
        backdrop.setAttribute('aria-hidden', 'false');

        titleEl.textContent = 'Loading product intelligence...';
        subEl.textContent = '';
        bodyEl.innerHTML = `
            <div class="is-drawer-kpis">
                <div class="is-drawer-kpi"><div class="is-skeleton-bar" style="width:60%;margin-bottom:8px;"></div><div class="is-skeleton-bar" style="width:80%;height:20px;"></div></div>
                <div class="is-drawer-kpi"><div class="is-skeleton-bar" style="width:60%;margin-bottom:8px;"></div><div class="is-skeleton-bar" style="width:80%;height:20px;"></div></div>
                <div class="is-drawer-kpi"><div class="is-skeleton-bar" style="width:60%;margin-bottom:8px;"></div><div class="is-skeleton-bar" style="width:80%;height:20px;"></div></div>
            </div>
            <div class="is-drawer-section"><div class="is-skeleton-bar" style="width:100%;height:110px;"></div></div>
            <div class="is-drawer-section"><div class="is-skeleton-bar" style="width:90%;height:64px;"></div></div>
        `;

        const routes = window.IntelliShopRoutes || {};
        const base = routes.productIntelligence || '/api/intellishop/products';
        const url = new URL(`${base}/${encodeURIComponent(productId)}/intelligence`, window.location.origin);
        if (branchId) {
            url.searchParams.set('branch_id', branchId);
        }

        try {
            const res = await fetch(url.toString(), {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });
            if (!res.ok) {
                throw new Error(`HTTP ${res.status}`);
            }
            const payload = await res.json();
            renderProductDrawer(payload.data);
        } catch (err) {
            titleEl.textContent = 'Unable to load product';
            subEl.textContent = '';
            bodyEl.innerHTML = `<div class="is-drawer-section" style="color:#b91c1c;">Could not fetch live intelligence for this product. Please try again.</div>`;
        }
    }

    function renderProductDrawer(data) {
        const titleEl = document.getElementById('is-drawer-title');
        const subEl = document.getElementById('is-drawer-subtitle');
        const bodyEl = document.getElementById('is-drawer-body');
        if (!data || !bodyEl) return;

        const p = data.product || {};
        const b = data.branch || {};
        const s = data.stock || {};
        const f = data.forecast || {};
        const suppliers = Array.isArray(data.suppliers) ? data.suppliers : [];
        const crossSell = Array.isArray(data.cross_sell) ? data.cross_sell : [];
        const alerts = data.alerts || {};
        const routes = window.IntelliShopRoutes || {};

        titleEl.textContent = p.name || `Product #${p.id}`;
        subEl.innerHTML = `SKU: <span style="font-family:var(--is-mono);">${escapeHtml(p.sku || 'N/A')}</span> &bull; ${escapeHtml(b.name || 'Branch')} &bull; Sell ${formatBdt(p.selling_price)}`;

        const riskLevel = (s.risk_level || 'LOW').toUpperCase();
        const riskClass = riskLevel === 'HIGH' ? 'is-high' : (riskLevel === 'MEDIUM' ? 'is-med' : 'is-low');
        const riskBadgeColor = riskLevel === 'HIGH' ? '#dc2626' : (riskLevel === 'MEDIUM' ? '#d97706' : '#059669');
        const onHand = Number(s.on_hand || 0);
        const rop = Math.max(1, Number(s.reorder_point || 1));
        const pct = Math.min(100, Math.round((onHand / (rop * 1.5)) * 100));

        const topSupplier = suppliers[0] || null;
        const defaultQty = Math.max(1, Number(s.recommended_reorder_qty || (topSupplier ? topSupplier.min_order_qty : 20) || 20));
        const defaultPrice = topSupplier ? Number(topSupplier.supply_price || p.cost_price || 0) : Number(p.cost_price || 0);

        const supplierOptionsHtml = suppliers.length
            ? suppliers.map((sup, idx) => `
                <option value="${sup.supplier_id}" data-price="${sup.supply_price}" ${idx === 0 ? 'selected' : ''}>
                    ${escapeHtml(sup.name)} — ${formatBdt(sup.supply_price)}/u (${sup.lead_time_days}d lead${sup.is_preferred ? ', Preferred' : ''})
                </option>
            `).join('')
            : `<option value="" data-price="${defaultPrice}">Default Cost — ${formatBdt(defaultPrice)}/u</option>`;

        const crossSellHtml = crossSell.length
            ? `<div style="display:flex;flex-wrap:wrap;gap:6px;">
                ${crossSell.map((cs) => `
                    <button type="button" class="is-btn" style="padding:5px 10px;font-size:12px;" data-product-drawer="${cs.product_id}" data-branch-id="${b.id || ''}">
                        ${escapeHtml(cs.name)} <span style="color:#2563eb;font-family:var(--is-mono);">${cs.lift}x</span>
                    </button>
                `).join('')}
               </div>`
            : `<div style="font-size:12.5px;color:var(--is-muted);">No strong market-basket cross-sell rules found yet.</div>`;

        const alertPills = [];
        if (alerts.open_anomalies > 0) {
            alertPills.push(`<span class="is-badge" style="background:#fef2f2;color:#b91c1c;border:1px solid #fecaca;">${alerts.open_anomalies} Open Anomal${alerts.open_anomalies === 1 ? 'y' : 'ies'}</span>`);
        }
        if (alerts.open_cycle_counts > 0) {
            alertPills.push(`<span class="is-badge" style="background:#fffbeb;color:#b45309;border:1px solid #fde68a;">${alerts.open_cycle_counts} Open Cycle Count${alerts.open_cycle_counts === 1 ? '' : 's'}</span>`);
        }
        if (!alertPills.length) {
            alertPills.push(`<span class="is-badge" style="background:#ecfdf5;color:#047857;border:1px solid #a7f3d0;">No active alerts</span>`);
        }

        const aiPrompt = encodeURIComponent(`Analyze stock risk, recent sales trend, and recommended replenishment action for ${p.name} (SKU ${p.sku || p.id}).`);

        bodyEl.innerHTML = `
            <div class="is-drawer-kpis">
                <div class="is-drawer-kpi">
                    <div class="is-drawer-kpi-label">On Hand</div>
                    <div class="is-drawer-kpi-val">${onHand}</div>
                </div>
                <div class="is-drawer-kpi">
                    <div class="is-drawer-kpi-label">Reorder Point</div>
                    <div class="is-drawer-kpi-val">${Math.round(rop)}</div>
                </div>
                <div class="is-drawer-kpi">
                    <div class="is-drawer-kpi-label">Risk Level</div>
                    <div class="is-drawer-kpi-val" style="color:${riskBadgeColor};">${escapeHtml(riskLevel)}</div>
                </div>
            </div>

            <div class="is-drawer-section">
                <div class="is-drawer-section-title">Stock Health vs Reorder Point</div>
                <div class="is-meter-track" style="height:9px;margin-bottom:6px;">
                    <div class="is-meter-fill ${riskClass}" style="width:${Math.max(4, pct)}%;"></div>
                </div>
                <div style="display:flex;justify-content:space-between;font-size:12px;color:var(--is-muted);">
                    <span>Safety Stock: <strong style="color:var(--is-text);">${s.safety_stock ?? 0}</strong></span>
                    <span>Stockout Est: <strong style="color:var(--is-text);">${escapeHtml(s.predicted_stockout_date || 'Stable')}</strong></span>
                </div>
            </div>

            <div class="is-drawer-section">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">
                    <div class="is-drawer-section-title" style="margin:0;">14-Day Demand Forecast</div>
                    <span style="font-size:11.5px;color:var(--is-muted);font-family:var(--is-mono);">${escapeHtml(f.model_used || 'mean')} &bull; ${f.total_horizon_units ?? 0} u</span>
                </div>
                ${(f.values && f.values.length)
                    ? `<div style="height:130px;position:relative;"><canvas id="is-drawer-forecast-chart"></canvas></div>`
                    : `<div style="font-size:12.5px;color:var(--is-muted);padding:12px 0;">No forecast points generated yet for this branch.</div>`
                }
            </div>

            <div class="is-drawer-section">
                <div class="is-drawer-section-title">Operational Alerts</div>
                <div style="display:flex;flex-wrap:wrap;gap:6px;">${alertPills.join('')}</div>
            </div>

            <div class="is-drawer-section">
                <div class="is-drawer-section-title">Frequently Bought Together</div>
                ${crossSellHtml}
            </div>

            ${data.can_approve_po ? `
            <div class="is-drawer-section" style="background:#f8fafc;border-color:#cbd5e1;">
                <div class="is-drawer-section-title" style="color:#1e3a8a;">1-Click Replenishment Draft PO</div>
                <form id="is-drawer-po-form">
                    <input type="hidden" name="product_id" value="${p.id}">
                    <input type="hidden" name="branch_id" value="${b.id || 1}">
                    <div style="margin-bottom:8px;">
                        <label style="display:block;font-size:11.5px;font-weight:600;color:var(--is-muted);margin-bottom:4px;">Supplier</label>
                        <select name="supplier_id" id="is-drawer-supplier" style="width:100%;height:34px;border:1px solid #cbd5e1;border-radius:7px;padding:0 8px;font-size:12.5px;background:#fff;">
                            ${supplierOptionsHtml}
                        </select>
                    </div>
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-bottom:10px;">
                        <div>
                            <label style="display:block;font-size:11.5px;font-weight:600;color:var(--is-muted);margin-bottom:4px;">Order Qty</label>
                            <input type="number" name="quantity" id="is-drawer-qty" min="1" value="${defaultQty}" style="width:100%;height:34px;border:1px solid #cbd5e1;border-radius:7px;padding:0 10px;font-size:13px;font-family:var(--is-mono);">
                        </div>
                        <div>
                            <label style="display:block;font-size:11.5px;font-weight:600;color:var(--is-muted);margin-bottom:4px;">Unit Price (৳)</label>
                            <input type="number" name="unit_price" id="is-drawer-price" step="0.01" min="0" value="${defaultPrice.toFixed(2)}" style="width:100%;height:34px;border:1px solid #cbd5e1;border-radius:7px;padding:0 10px;font-size:13px;font-family:var(--is-mono);">
                        </div>
                    </div>
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;font-size:12.5px;">
                        <span style="color:var(--is-muted);">Estimated Total:</span>
                        <strong id="is-drawer-po-total" style="font-family:var(--is-mono);color:var(--is-text);font-size:14px;">${formatBdt(defaultQty * defaultPrice)}</strong>
                    </div>
                    <button type="submit" id="is-drawer-po-submit" class="is-btn is-btn-primary" style="width:100%;justify-content:center;padding:9px 14px;">
                        Create Draft Purchase Order
                    </button>
                </form>
            </div>
            ` : ''}

            <div style="display:flex;flex-wrap:wrap;gap:8px;margin-top:4px;">
                ${routes.nlqIndex ? `<a href="${routes.nlqIndex}?q=${aiPrompt}" class="is-btn" style="flex:1;justify-content:center;font-size:12.5px;">Ask Gemini AI</a>` : ''}
                ${routes.supplierEvaluate ? `<a href="${routes.supplierEvaluate}?product_id=${p.id}" class="is-btn" style="flex:1;justify-content:center;font-size:12.5px;">Compare Suppliers</a>` : ''}
                ${routes.forecastsIndex ? `<a href="${routes.forecastsIndex}?branch_id=${b.id || ''}&search=${encodeURIComponent(p.name || '')}" class="is-btn" style="flex:1;justify-content:center;font-size:12.5px;">Forecast Details</a>` : ''}
            </div>
        `;

        // Wire live PO total calculation & async submit
        const poForm = document.getElementById('is-drawer-po-form');
        if (poForm) {
            const supSel = document.getElementById('is-drawer-supplier');
            const qtyIn = document.getElementById('is-drawer-qty');
            const priceIn = document.getElementById('is-drawer-price');
            const totalEl = document.getElementById('is-drawer-po-total');
            const submitBtn = document.getElementById('is-drawer-po-submit');

            const recalc = () => {
                const q = Math.max(0, Number(qtyIn.value || 0));
                const pr = Math.max(0, Number(priceIn.value || 0));
                totalEl.textContent = formatBdt(q * pr);
            };
            supSel.addEventListener('change', () => {
                const opt = supSel.options[supSel.selectedIndex];
                if (opt && opt.dataset.price !== undefined) {
                    priceIn.value = Number(opt.dataset.price).toFixed(2);
                    recalc();
                }
            });
            qtyIn.addEventListener('input', recalc);
            priceIn.addEventListener('input', recalc);

            poForm.addEventListener('submit', async (e) => {
                e.preventDefault();
                if (!routes.reorderApprove) return;
                const origText = submitBtn.innerHTML;
                submitBtn.disabled = true;
                submitBtn.innerHTML = '<span class="is-spinner"></span>Creating Draft PO...';
                startProgress();
                try {
                    const csrfMeta = document.querySelector('meta[name="csrf-token"]');
                    const csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';
                    const fd = new FormData(poForm);
                    const resp = await fetch(routes.reorderApprove, {
                        method: 'POST',
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest',
                            'X-CSRF-TOKEN': csrfToken,
                            'Accept': 'application/json',
                        },
                        body: fd,
                        credentials: 'same-origin',
                    });
                    const ct = resp.headers.get('content-type') || '';
                    if (ct.includes('application/json')) {
                        const json = await resp.json();
                        if (!resp.ok) {
                            toast(json.message || 'Could not create purchase order.', 'error');
                        } else {
                            toast(json.message || 'Draft purchase order created!', 'success');
                            closeProductDrawer();
                        }
                    } else if (resp.ok) {
                        toast(`Draft PO created for ${p.name}!`, 'success');
                        closeProductDrawer();
                    } else {
                        toast('Failed to create draft purchase order.', 'error');
                    }
                } catch (err) {
                    toast('Network error while creating purchase order.', 'error');
                } finally {
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = origText;
                    finishProgress();
                }
            });
        }

        // Render 14-day Forecast Sparkline
        if (f.values && f.values.length) {
            ensureChartJs().then((Chart) => {
                const canvas = document.getElementById('is-drawer-forecast-chart');
                if (!canvas) return;
                if (drawerChartInstance) {
                    drawerChartInstance.destroy();
                }
                drawerChartInstance = new Chart(canvas.getContext('2d'), {
                    type: 'line',
                    data: {
                        labels: f.labels || [],
                        datasets: [{
                            label: 'Predicted Demand',
                            data: f.values,
                            borderColor: '#2563eb',
                            backgroundColor: 'rgba(37, 99, 235, 0.12)',
                            fill: true,
                            tension: 0.35,
                            pointRadius: 2.5,
                            pointHoverRadius: 5,
                            borderWidth: 2,
                        }],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { display: false } },
                        scales: {
                            x: { grid: { display: false }, ticks: { font: { size: 10 }, maxTicksLimit: 7 } },
                            y: { beginAtZero: true, grid: { color: '#f1f5f9' }, ticks: { font: { size: 10 }, maxTicksLimit: 4 } },
                        },
                    },
                });
            }).catch(() => {});
        }
    }

    function initProductDrawer() {
        const closeBtn = document.getElementById('is-drawer-close');
        const backdrop = document.getElementById('is-drawer-backdrop');
        if (closeBtn) closeBtn.addEventListener('click', closeProductDrawer);
        if (backdrop) backdrop.addEventListener('click', closeProductDrawer);

        // Global delegated click listener for any [data-product-drawer] trigger
        document.addEventListener('click', (e) => {
            const trigger = e.target.closest('[data-product-drawer]');
            if (!trigger) return;
            const productId = trigger.getAttribute('data-product-drawer');
            if (!productId) return;
            e.preventDefault();
            const branchId = trigger.getAttribute('data-branch-id') || null;
            openProductDrawer(productId, branchId);
        });

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                const drawer = document.getElementById('is-product-drawer');
                if (drawer && drawer.classList.contains('is-open')) {
                    closeProductDrawer();
                }
            }
        });
    }

    /* ------------------------------------------------------------------
     * 8. Global Spotlight Quick Search (Ctrl+K / Cmd+K)
     * ------------------------------------------------------------------ */
    let spotlightController = null;

    function openSpotlight() {
        const backdrop = document.getElementById('is-spotlight-backdrop');
        const input = document.getElementById('is-spotlight-input');
        if (!backdrop || !input) return;
        backdrop.classList.add('is-open');
        backdrop.setAttribute('aria-hidden', 'false');
        input.value = '';
        input.focus();
        runSpotlightQuery('');
    }

    function closeSpotlight() {
        const backdrop = document.getElementById('is-spotlight-backdrop');
        if (!backdrop) return;
        backdrop.classList.remove('is-open');
        backdrop.setAttribute('aria-hidden', 'true');
    }

    async function runSpotlightQuery(q) {
        const resultsEl = document.getElementById('is-spotlight-results');
        const routes = window.IntelliShopRoutes || {};
        if (!resultsEl || !routes.quickSearch) return;

        if (spotlightController) spotlightController.abort();
        spotlightController = new AbortController();

        const url = new URL(routes.quickSearch, window.location.origin);
        if (q) url.searchParams.set('q', q);

        try {
            const res = await fetch(url.toString(), {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                signal: spotlightController.signal,
            });
            if (!res.ok) return;
            const json = await res.json();
            renderSpotlightResults(json.data || {}, q);
        } catch (err) {
            if (err.name !== 'AbortError') {
                resultsEl.innerHTML = `<div style="padding:18px;text-align:center;color:var(--is-muted);font-size:13px;">Search unavailable right now.</div>`;
            }
        }
    }

    function renderSpotlightResults(data, q) {
        const resultsEl = document.getElementById('is-spotlight-results');
        if (!resultsEl) return;

        const sections = [];

        if (data.products && data.products.length) {
            sections.push(`
                <div class="is-spotlight-group">Products (Opens 360° Drawer)</div>
                ${data.products.map((p) => `
                    <button type="button" class="is-spotlight-item" data-product-drawer="${p.id}" data-branch-id="${p.branch_id || ''}">
                        <div>
                            <div class="is-spotlight-item-title">${escapeHtml(p.name)}</div>
                            <div class="is-spotlight-item-sub">SKU: ${escapeHtml(p.sku || 'N/A')} &bull; ${formatBdt(p.selling_price)}</div>
                        </div>
                        <span class="is-spotlight-badge">Stock: ${p.on_hand}</span>
                    </button>
                `).join('')}
            `);
        }

        if (data.suppliers && data.suppliers.length) {
            sections.push(`
                <div class="is-spotlight-group">Suppliers</div>
                ${data.suppliers.map((s) => `
                    <a href="${escapeHtml(s.href)}" class="is-spotlight-item">
                        <div class="is-spotlight-item-title">${escapeHtml(s.name)}</div>
                        <span class="is-spotlight-badge">${s.rating !== null ? `★ ${s.rating}` : 'Supplier'}</span>
                    </a>
                `).join('')}
            `);
        }

        if (data.customers && data.customers.length) {
            sections.push(`
                <div class="is-spotlight-group">Customers</div>
                ${data.customers.map((c) => `
                    <a href="${escapeHtml(c.href)}" class="is-spotlight-item">
                        <div class="is-spotlight-item-title">${escapeHtml(c.name)}</div>
                        <span class="is-spotlight-badge">${escapeHtml(c.segment || 'Customer')}</span>
                    </a>
                `).join('')}
            `);
        }

        if (data.modules && data.modules.length) {
            sections.push(`
                <div class="is-spotlight-group">Jump to Module</div>
                ${data.modules.map((m) => `
                    <a href="${escapeHtml(m.href)}" class="is-spotlight-item">
                        <div>
                            <div class="is-spotlight-item-title">${escapeHtml(m.label)}</div>
                            <div class="is-spotlight-item-sub">${escapeHtml(m.group)}</div>
                        </div>
                        <span class="is-spotlight-badge">Page &rarr;</span>
                    </a>
                `).join('')}
            `);
        }

        if (!sections.length) {
            resultsEl.innerHTML = `<div style="padding:24px;text-align:center;color:var(--is-muted);font-size:13px;">No matches found for "${escapeHtml(q)}".</div>`;
        } else {
            resultsEl.innerHTML = sections.join('');
        }
    }

    function initSpotlight() {
        const trigger = document.getElementById('is-spotlight-trigger');
        const backdrop = document.getElementById('is-spotlight-backdrop');
        const input = document.getElementById('is-spotlight-input');
        if (!backdrop || !input) return;

        if (trigger) {
            trigger.addEventListener('click', openSpotlight);
        }

        backdrop.addEventListener('click', (e) => {
            if (e.target === backdrop) closeSpotlight();
        });

        const debouncedSearch = debounce(() => runSpotlightQuery(input.value.trim()), 180);
        input.addEventListener('input', debouncedSearch);

        document.addEventListener('keydown', (e) => {
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
                e.preventDefault();
                if (backdrop.classList.contains('is-open')) {
                    closeSpotlight();
                } else {
                    openSpotlight();
                }
            } else if (e.key === 'Escape' && backdrop.classList.contains('is-open')) {
                closeSpotlight();
            }
        });
    }

    /* ------------------------------------------------------------------
     * 8.5. Reusable Async Searchable Combobox ([data-combobox])
     * ------------------------------------------------------------------ */
    function initAsyncComboboxes(root = document) {
        const routes = window.IntelliShopRoutes || {};
        if (!routes.quickSearch) return;

        root.querySelectorAll('[data-combobox]').forEach((wrap) => {
            if (wrap.dataset.isBound === '1') return;
            wrap.dataset.isBound = '1';

            const type = wrap.getAttribute('data-combobox'); // 'customers' | 'products'
            const autosubmit = wrap.getAttribute('data-autosubmit') === '1';
            const supplierId = wrap.getAttribute('data-supplier-id') || '';
            const input = wrap.querySelector('.is-combobox-input');
            const hidden = wrap.querySelector('input[type="hidden"]');
            const menu = wrap.querySelector('.is-combobox-menu');
            if (!input || !hidden || !menu) return;

            let controller = null;
            let items = [];
            let activeIdx = -1;

            const closeMenu = () => {
                menu.classList.remove('is-open');
                activeIdx = -1;
            };

            const selectItem = (item) => {
                hidden.value = String(item.id);
                if (type === 'customers') {
                    input.value = `${item.name}${item.email ? ' (' + item.email + ')' : ''}`;
                } else {
                    input.value = `${item.name}${item.sku ? ' (' + item.sku + ')' : ''}`;
                }
                closeMenu();

                // Dispatch custom detail + standard change event so dependent forms (e.g. PO terms) react
                hidden.dispatchEvent(new CustomEvent('combobox:select', { bubbles: true, detail: item }));
                hidden.dispatchEvent(new Event('change', { bubbles: true }));

                if (autosubmit) {
                    const form = wrap.closest('form');
                    if (form) {
                        if (form.hasAttribute('data-async-form')) {
                            form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
                        } else {
                            form.submit();
                        }
                    }
                }
            };

            const renderMenu = () => {
                if (!items.length) {
                    menu.innerHTML = `<div class="is-combobox-empty">No matching ${escapeHtml(type)} found.</div>`;
                    menu.classList.add('is-open');
                    return;
                }
                menu.innerHTML = items.map((item, idx) => {
                    if (type === 'customers') {
                        const sub = item.email || item.phone || `ID #${item.id}`;
                        return `
                            <button type="button" class="is-combobox-option ${idx === activeIdx ? 'is-active' : ''}" data-cb-idx="${idx}">
                                <span><strong>${escapeHtml(item.name)}</strong></span>
                                <span class="is-combobox-opt-sub">${escapeHtml(sub)}</span>
                            </button>
                        `;
                    }
                    const star = item.contracted ? '★ ' : '';
                    const price = item.supply_price !== undefined ? formatBdt(item.supply_price) : formatBdt(item.selling_price);
                    return `
                        <button type="button" class="is-combobox-option ${idx === activeIdx ? 'is-active' : ''}" data-cb-idx="${idx}">
                            <span>${star}<strong>${escapeHtml(item.name)}</strong> <span class="is-combobox-opt-sub">${escapeHtml(item.sku || '')}</span></span>
                            <span class="is-combobox-opt-sub">${price}</span>
                        </button>
                    `;
                }).join('');
                menu.classList.add('is-open');
            };

            const fetchItems = async (q) => {
                if (controller) controller.abort();
                controller = new AbortController();
                const url = new URL(routes.quickSearch, window.location.origin);
                url.searchParams.set('type', type);
                if (q) url.searchParams.set('q', q);
                if (supplierId) url.searchParams.set('supplier_id', supplierId);

                try {
                    const res = await fetch(url.toString(), {
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        credentials: 'same-origin',
                        signal: controller.signal,
                    });
                    if (!res.ok) return;
                    const json = await res.json();
                    items = (json.data && json.data[type]) ? json.data[type] : [];
                    activeIdx = items.length ? 0 : -1;
                    renderMenu();
                } catch (err) {
                    if (err.name !== 'AbortError') closeMenu();
                }
            };

            const debouncedFetch = debounce(() => fetchItems(input.value.trim()), 180);

            input.addEventListener('focus', () => {
                input.select();
                fetchItems('');
            });
            input.addEventListener('input', debouncedFetch);
            input.addEventListener('keydown', (e) => {
                if (!menu.classList.contains('is-open')) return;
                if (e.key === 'ArrowDown') {
                    e.preventDefault();
                    activeIdx = Math.min(items.length - 1, activeIdx + 1);
                    renderMenu();
                } else if (e.key === 'ArrowUp') {
                    e.preventDefault();
                    activeIdx = Math.max(0, activeIdx - 1);
                    renderMenu();
                } else if (e.key === 'Enter') {
                    if (activeIdx >= 0 && items[activeIdx]) {
                        e.preventDefault();
                        selectItem(items[activeIdx]);
                    }
                } else if (e.key === 'Escape') {
                    closeMenu();
                }
            });

            menu.addEventListener('mousedown', (e) => {
                const btn = e.target.closest('[data-cb-idx]');
                if (!btn) return;
                e.preventDefault();
                const idx = Number(btn.getAttribute('data-cb-idx'));
                if (items[idx]) selectItem(items[idx]);
            });

            document.addEventListener('click', (e) => {
                if (!wrap.contains(e.target)) closeMenu();
            });
        });
    }

    /* ------------------------------------------------------------------
     * 9. Boot
     * ------------------------------------------------------------------ */
    document.addEventListener('DOMContentLoaded', () => {
        initSidebar();
        initUserMenu();
        ensureResponsiveTables();
        bindAsyncForms();
        bindAsyncPagination();
        bindAsyncActions();
        initPopstate();
        initProductDrawer();
        initSpotlight();
        initAsyncComboboxes();
    });

    window.IntelliShopUX = {
        toast,
        fetchAndSwap,
        startProgress,
        finishProgress,
        openProductDrawer,
        closeProductDrawer,
        openSpotlight,
    };
})();
