(function () {
    function formatCurrency(n) {
        return '৳' + Number(n || 0).toLocaleString('en-US', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        });
    }

    /**
     * Reusable Payment Box controller:
     * Manages Total, Cash Received (shown for cash), Change Due, and submit button active/inactive state.
     */
    function bind(opts) {
        const paymentSelect = opts.paymentSelect;
        const totalEl = opts.totalEl;
        const cashBox = opts.cashBox;
        const cashInput = opts.cashInput;
        const changeLine = opts.changeLine;
        const changeAmountEl = opts.changeAmountEl;
        const submitBtn = opts.submitBtn;
        const getTotal = typeof opts.getTotal === 'function' ? opts.getTotal : () => 0;
        const isBaseReady = typeof opts.isBaseReady === 'function' ? opts.isBaseReady : () => true;
        const isPaymentRequired = typeof opts.isPaymentRequired === 'function' ? opts.isPaymentRequired : () => true;
        const readyTitle = opts.readyTitle || 'Complete payment';
        const emptyTitle = opts.emptyTitle || 'Fill required details to continue.';

        function isCashMethod() {
            return !paymentSelect || paymentSelect.value === 'cash';
        }

        function hasSufficientCash() {
            if (!isPaymentRequired()) return true;
            if (!isCashMethod()) return true;
            const total = Math.max(0, Number(getTotal() || 0));
            if (total <= 0) return true;
            const raw = String(cashInput?.value ?? '').trim();
            if (raw === '') return false;
            const received = Number(raw);
            if (!Number.isFinite(received)) return false;
            return Math.round(received * 100) >= Math.round(total * 100);
        }

        function canSubmit() {
            return Boolean(isBaseReady()) && hasSufficientCash();
        }

        function update() {
            const payRequired = Boolean(isPaymentRequired());
            const total = Math.max(0, Number(getTotal() || 0));

            if (totalEl) {
                totalEl.textContent = formatCurrency(total);
            }

            const showCash = payRequired && isCashMethod();
            if (cashBox) {
                cashBox.style.display = showCash ? 'block' : 'none';
            }

            if (showCash && changeLine && changeAmountEl) {
                const raw = String(cashInput?.value ?? '').trim();
                if (!isBaseReady() || total <= 0) {
                    changeLine.className = 'is-pay-change-line is-ok';
                    changeAmountEl.textContent = formatCurrency(0);
                } else if (raw === '') {
                    changeLine.className = 'is-pay-change-line is-short';
                    changeAmountEl.textContent = `Enter ≥ ${formatCurrency(total)}`;
                } else {
                    const received = Number(raw);
                    const diffCents = Math.round(received * 100) - Math.round(total * 100);
                    if (!Number.isFinite(received) || diffCents < 0) {
                        const shortAmt = Number.isFinite(received) ? Math.abs(diffCents) / 100 : total;
                        changeLine.className = 'is-pay-change-line is-short';
                        changeAmountEl.textContent = `Short ${formatCurrency(shortAmt)}`;
                    } else {
                        changeLine.className = 'is-pay-change-line is-ok';
                        changeAmountEl.textContent = formatCurrency(diffCents / 100);
                    }
                }
            }

            if (submitBtn) {
                const ready = canSubmit();
                submitBtn.disabled = !ready;
                if (!isBaseReady()) {
                    submitBtn.title = emptyTitle;
                } else if (payRequired && isCashMethod() && !hasSufficientCash()) {
                    submitBtn.title = `Enter at least ${formatCurrency(total)} in Cash Received.`;
                } else {
                    submitBtn.title = readyTitle;
                }
            }
        }

        function reset() {
            if (cashInput) cashInput.value = '';
            update();
        }

        function getCashSummary() {
            const total = Math.max(0, Number(getTotal() || 0));
            const received = Number(cashInput?.value || 0);
            const change = isCashMethod() && received > 0 ? Math.max(0, Math.round((received - total) * 100) / 100) : 0;
            return { total, received, change, isCash: isCashMethod() };
        }

        paymentSelect?.addEventListener('change', update);
        cashInput?.addEventListener('input', update);

        update();

        return { update, reset, canSubmit, hasSufficientCash, getCashSummary };
    }

    window.IntelliShopPaymentBox = { bind, formatCurrency };
})();
