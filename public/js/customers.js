(function () {
    const backdrop = document.getElementById('cust-prem-backdrop');
    if (!backdrop) return;

    const titleEl = document.getElementById('cust-prem-title');
    const subEl = document.getElementById('cust-prem-sub');
    const plansWrap = document.getElementById('cust-prem-plans');
    const daysIn = document.getElementById('cust-prem-days');
    const feeIn = document.getElementById('cust-prem-fee');
    const paySel = document.getElementById('cust-prem-payment');
    const errEl = document.getElementById('cust-prem-error');
    const saveBtn = document.getElementById('cust-prem-save');
    const closeBtn = document.getElementById('cust-prem-close');
    const cancelBtn = document.getElementById('cust-prem-cancel');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    let activeCustomerId = null;
    let activePlanCode = 'monthly';

    const payBox = window.IntelliShopPaymentBox?.bind({
        paymentSelect: paySel,
        totalEl: document.getElementById('cust-prem-pay-total'),
        cashBox: document.getElementById('cust-prem-cash-box'),
        cashInput: document.getElementById('cust-prem-cash-received'),
        changeLine: document.getElementById('cust-prem-change-line'),
        changeAmountEl: document.getElementById('cust-prem-change-amount'),
        submitBtn: saveBtn,
        getTotal: () => Number(feeIn?.value || 0),
        isBaseReady: () => Boolean(activeCustomerId) && parseInt(daysIn?.value || '0', 10) >= 1 && Number(feeIn?.value || 0) > 0,
        readyTitle: 'Collect fee and activate Premium membership',
        emptyTitle: 'Enter a valid duration and membership fee.',
    });

    function closeModal() {
        backdrop.classList.remove('is-open');
        activeCustomerId = null;
        payBox?.reset();
        if (errEl) {
            errEl.style.display = 'none';
            errEl.textContent = '';
        }
    }

    document.addEventListener('click', (e) => {
        const trigger = e.target.closest('.js-open-premium-modal');
        if (!trigger) return;

        activeCustomerId = trigger.getAttribute('data-customer-id');
        const name = trigger.getAttribute('data-customer-name') || 'Customer';
        const isPrem = trigger.getAttribute('data-is-premium') === '1';
        const expiresAt = trigger.getAttribute('data-expires-at') || '';

        if (titleEl) {
            titleEl.innerHTML = isPrem
                ? '&#9733; Renew Premium Membership'
                : '&#9733; Register Premium Member';
        }
        if (subEl) {
            subEl.textContent = isPrem && expiresAt
                ? `${name} — currently active until ${expiresAt} (renewal extends from expiry)`
                : `${name} — activate Premium status upon payment collection`;
        }
        if (errEl) errEl.style.display = 'none';
        backdrop.classList.add('is-open');
        payBox?.reset();
        document.getElementById('cust-prem-cash-received')?.focus();
    });

    plansWrap?.querySelectorAll('.cust-prem-plan').forEach((btn) => {
        btn.addEventListener('click', () => {
            plansWrap.querySelectorAll('.cust-prem-plan').forEach((b) => b.classList.remove('is-active'));
            btn.classList.add('is-active');
            activePlanCode = btn.getAttribute('data-plan-code') || 'custom';
            if (daysIn) daysIn.value = btn.getAttribute('data-plan-days') || '30';
            if (feeIn) feeIn.value = btn.getAttribute('data-plan-fee') || '500';
            payBox?.update();
        });
    });

    daysIn?.addEventListener('input', () => payBox?.update());
    feeIn?.addEventListener('input', () => payBox?.update());

    closeBtn?.addEventListener('click', closeModal);
    cancelBtn?.addEventListener('click', closeModal);
    backdrop.addEventListener('click', (e) => {
        if (e.target === backdrop) closeModal();
    });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && backdrop.classList.contains('is-open')) closeModal();
    });

    saveBtn?.addEventListener('click', async () => {
        if (!activeCustomerId) return;
        if (payBox && !payBox.canSubmit()) return;

        const durationDays = parseInt(daysIn?.value || '0', 10);
        const feePaid = Number(feeIn?.value || '0');
        const cashSummary = payBox?.getCashSummary();

        if (!durationDays || durationDays < 1 || !feePaid || feePaid <= 0) {
            if (errEl) {
                errEl.textContent = 'Enter a valid duration (days) and positive membership fee.';
                errEl.style.display = 'block';
            }
            return;
        }

        if (errEl) errEl.style.display = 'none';
        const orig = saveBtn.textContent;
        saveBtn.disabled = true;
        saveBtn.textContent = 'Activating...';

        try {
            const res = await fetch(`/api/intellishop/customers/${activeCustomerId}/premium`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({
                    plan_code: activePlanCode,
                    duration_days: durationDays,
                    fee_paid: feePaid,
                    payment_method: paySel?.value || 'cash',
                }),
                credentials: 'same-origin',
            });
            const json = await res.json();
            if (!res.ok) {
                const firstErr = json.errors
                    ? Object.values(json.errors).flat()[0]
                    : (json.error?.message || json.message);
                if (errEl) {
                    errEl.textContent = firstErr || 'Could not activate Premium membership.';
                    errEl.style.display = 'block';
                }
                return;
            }

            closeModal();
            const fmt = window.IntelliShopPaymentBox?.formatCurrency || ((n) => `৳${Number(n).toFixed(2)}`);
            const changeNote = cashSummary?.isCash && cashSummary.change > 0
                ? ` Change Due: ${fmt(cashSummary.change)}.`
                : '';
            window.IntelliShopUX?.toast((json.message || 'Premium membership activated!') + changeNote, 'success', 3200);
            setTimeout(() => window.location.reload(), 450);
        } catch (_) {
            if (errEl) {
                errEl.textContent = 'Network error activating Premium membership.';
                errEl.style.display = 'block';
            }
        } finally {
            saveBtn.textContent = orig;
            payBox?.update();
        }
    });
})();
