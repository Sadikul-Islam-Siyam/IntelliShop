        </div>{{-- /.is-page-body --}}

        <footer class="dashboard-footer">
            <div class="footer-container">
                <div>
                    <strong>IntelliShop</strong> &mdash; Intelligent Super Shop Management &amp; Decision Support System.
                </div>
                <div>
                    <span>&copy; {{ date('Y') }} IntelliShop. All rights reserved.</span>
                </div>
            </div>
        </footer>
    </div>{{-- /.is-main-wrap --}}
</div>{{-- /.is-shell --}}

{{-- Product 360° Slide-Over Intelligence Drawer --}}
<div id="is-drawer-backdrop" class="is-drawer-backdrop" aria-hidden="true"></div>
<aside id="is-product-drawer" class="is-drawer" role="dialog" aria-modal="true" aria-labelledby="is-drawer-title">
    <div class="is-drawer-header">
        <div>
            <div class="is-drawer-kicker">Product 360° Intelligence</div>
            <h2 id="is-drawer-title" class="is-drawer-title">Loading...</h2>
            <div id="is-drawer-subtitle" class="is-drawer-sub"></div>
        </div>
        <button type="button" id="is-drawer-close" class="is-drawer-close" aria-label="Close panel">&times;</button>
    </div>
    <div id="is-drawer-body" class="is-drawer-body"></div>
</aside>

{{-- Global Spotlight Quick Search (Ctrl+K) --}}
<div id="is-spotlight-backdrop" class="is-spotlight-backdrop" aria-hidden="true">
    <div class="is-spotlight-modal" role="dialog" aria-modal="true" aria-label="Quick Search">
        <div class="is-spotlight-input-row">
            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
            <input type="text" id="is-spotlight-input" placeholder="Search products, SKUs, suppliers, customers, or jump to module..." autocomplete="off">
            <kbd>ESC</kbd>
        </div>
        <div id="is-spotlight-results" class="is-spotlight-results"></div>
    </div>
</div>

<script>
    window.IntelliShopRoutes = {
        productIntelligence: "{{ url('/api/v1/products') }}",
        quickSearch: "{{ route('api.v1.quick-search') }}",
        reorderApprove: "{{ route('reorder.approve') }}",
        nlqIndex: "{{ route('nlq.index') }}",
        supplierEvaluate: "{{ route('suppliers.evaluate') }}",
        forecastsIndex: "{{ route('forecasts.index') }}"
    };
</script>
<script src="{{ asset('js/intellishop-ux.js') }}" defer></script>
