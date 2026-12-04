<div class="is-pay-summary-total">
    <span>{{ $totalLabel ?? 'Total' }}</span>
    <span id="{{ $prefix }}-pay-total" class="is-pay-mono">৳0.00</span>
</div>
<div id="{{ $prefix }}-cash-box" class="is-pay-cash-box">
    <div class="is-pay-cash-row">
        <label for="{{ $prefix }}-cash-received" class="is-pay-cash-label">Cash Received (৳)</label>
        <input
            type="number"
            id="{{ $prefix }}-cash-received"
            class="is-pay-cash-input"
            min="0"
            step="0.01"
            placeholder="0"
            autocomplete="off"
        >
    </div>
    <div id="{{ $prefix }}-change-line" class="is-pay-change-line is-ok">
        <span>Change Due</span>
        <span id="{{ $prefix }}-change-amount" class="is-pay-mono">৳0.00</span>
    </div>
</div>
