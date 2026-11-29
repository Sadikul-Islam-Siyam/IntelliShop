<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Reports &amp; Charts — IntelliShop</title>
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <link rel="stylesheet" href="{{ asset('css/dashboard.css') }}">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
</head>
<body>
    @include('partials.navbar')

    <main class="main-content" style="padding: 1.5rem 1.5rem 2.5rem;">
        {{-- Header & Export Toolbar --}}
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:0.75rem;margin-bottom:1rem;">
            <div>
                <h1 style="margin:0;">Reports &amp; Charts</h1>
            </div>
            <div class="is-no-print" style="display:flex;flex-wrap:wrap;gap:0.5rem;align-items:center;">
                <button type="button" class="is-btn" id="btn-export-sales">Export Sales CSV</button>
                <button type="button" class="is-btn" id="btn-export-inventory">Export Inventory CSV</button>
                <button type="button" class="is-btn is-btn-primary" onclick="window.print()">Print / PDF</button>
            </div>
        </div>

        {{-- Compact Filter Card with 1-Click Date Presets --}}
        <div class="card is-no-print" style="margin-bottom: 1.25rem; padding: 0.95rem 1.15rem;">
            <form method="GET" action="{{ route('reports.index') }}" id="reportsFilterForm" data-async-form data-async-target="#reports-results" style="display:flex;gap:0.75rem;flex-wrap:wrap;align-items:flex-end;justify-content:space-between;">
                <div style="display:flex;gap:0.75rem;flex-wrap:wrap;align-items:flex-end;">
                    <div>
                        <label style="display:block;font-size:0.72rem;font-weight:700;text-transform:uppercase;letter-spacing:0.04em;color:#64748b;margin-bottom:4px;">Quick Range</label>
                        <div class="is-preset-group" role="group" aria-label="Date range presets">
                            <button type="button" class="is-preset-btn" data-preset="7">7D</button>
                            <button type="button" class="is-preset-btn" data-preset="30">30D</button>
                            <button type="button" class="is-preset-btn" data-preset="90">90D</button>
                            <button type="button" class="is-preset-btn" data-preset="month">This Month</button>
                            <a href="{{ route('reports.index', ['range' => 'all', 'branch_id' => $filters['branch_id'] ?? null]) }}" class="is-preset-btn" style="text-decoration:none;">All Time</a>
                        </div>
                    </div>

                    <div>
                        <label for="branch_id" style="display:block;font-size:0.72rem;font-weight:700;text-transform:uppercase;letter-spacing:0.04em;color:#64748b;margin-bottom:4px;">Branch</label>
                        <select name="branch_id" id="branch_id">
                            <option value="">All Branches</option>
                            @foreach($branches as $branch)
                                <option value="{{ $branch->id }}" @selected(($filters['branch_id'] ?? null) == $branch->id)>{{ $branch->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="category_id" style="display:block;font-size:0.72rem;font-weight:700;text-transform:uppercase;letter-spacing:0.04em;color:#64748b;margin-bottom:4px;">Category</label>
                        <select name="category_id" id="category_id">
                            <option value="">All Categories</option>
                            @foreach($categories as $category)
                                <option value="{{ $category->id }}" @selected(($filters['category_id'] ?? null) == $category->id)>{{ $category->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="start_date" style="display:block;font-size:0.72rem;font-weight:700;text-transform:uppercase;letter-spacing:0.04em;color:#64748b;margin-bottom:4px;">From</label>
                        <input type="date" name="start_date" id="start_date" value="{{ $filters['start_date'] ?? '' }}">
                    </div>

                    <div>
                        <label for="end_date" style="display:block;font-size:0.72rem;font-weight:700;text-transform:uppercase;letter-spacing:0.04em;color:#64748b;margin-bottom:4px;">To</label>
                        <input type="date" name="end_date" id="end_date" value="{{ $filters['end_date'] ?? '' }}">
                    </div>

                    <label style="display:inline-flex;align-items:center;gap:6px;font-size:0.8rem;font-weight:600;color:#334155;height:36px;cursor:pointer;padding:0 4px;">
                        <input type="checkbox" name="low_stock_only" value="1" @checked(!empty($filters['low_stock_only']))>
                        Low Stock Only
                    </label>
                </div>

                <div style="display:flex;gap:0.5rem;align-items:center;">
                    <a href="{{ route('reports.index') }}" class="is-btn">Reset</a>
                    <button type="submit" class="is-btn is-btn-primary">Apply</button>
                </div>
            </form>
        </div>

        <div id="reports-results" data-async-target>
            @php
                $costVal = (float) ($inventoryReport['summary']['total_cost_valuation'] ?? 0);
                $retailVal = (float) ($inventoryReport['summary']['total_retail_valuation'] ?? 0);
                $potentialMargin = max(0.0, $retailVal - $costVal);
                $marginPct = $retailVal > 0 ? round(($potentialMargin / $retailVal) * 100, 1) : 0.0;
            @endphp

            {{-- Executive KPI Cards --}}
            <div class="is-kpi-grid">
                <div class="is-kpi-card" data-tone="blue">
                    <div class="is-kpi-label">Net Sales Revenue</div>
                    <div class="is-kpi-value">৳{{ number_format($salesReport['summary']['net_revenue'] ?? 0, 2) }}</div>
                </div>
                <div class="is-kpi-card" data-tone="emerald">
                    <div class="is-kpi-label">Completed Sales</div>
                    <div class="is-kpi-value">{{ number_format($salesReport['summary']['total_sales_count'] ?? 0) }}</div>
                </div>
                <div class="is-kpi-card" data-tone="indigo">
                    <div class="is-kpi-label">Units On Hand</div>
                    <div class="is-kpi-value">{{ number_format($inventoryReport['summary']['total_units_on_hand'] ?? 0) }}</div>
                </div>
                <div class="is-kpi-card" data-tone="amber">
                    <div class="is-kpi-label">Retail Valuation ({{ $marginPct }}% Margin)</div>
                    <div class="is-kpi-value">৳{{ number_format($retailVal, 2) }}</div>
                </div>
            </div>

            {{-- 2x2 Executive Chart.js Grid --}}
            <div class="is-report-grid">
                <div class="is-chart-card">
                    <div class="is-chart-head">
                        <div>
                            <div class="is-chart-title">Sales Revenue (৳) vs Units Sold</div>
                            <div class="is-chart-sub">Dual-axis daily performance</div>
                        </div>
                    </div>
                    <div class="is-chart-canvas-wrap" style="height:245px;">
                        <canvas id="salesTrendChart"></canvas>
                    </div>
                </div>

                <div class="is-chart-card">
                    <div class="is-chart-head">
                        <div>
                            <div class="is-chart-title">Stock-Out Risk Mix</div>
                            <div class="is-chart-sub">SKU risk distribution across branch</div>
                        </div>
                        <a href="{{ route('stock-risk.index') }}" class="is-btn is-no-print" style="padding:3px 9px;font-size:11.5px;">Details &rarr;</a>
                    </div>
                    <div class="is-chart-canvas-wrap" style="height:245px;">
                        <canvas id="riskDistributionChart"></canvas>
                    </div>
                </div>

                <div class="is-chart-card">
                    <div class="is-chart-head">
                        <div>
                            <div class="is-chart-title">Inventory Stock vs Reorder Points</div>
                            <div class="is-chart-sub">Top SKUs on-hand vs ROP threshold</div>
                        </div>
                    </div>
                    <div class="is-chart-canvas-wrap" style="height:245px;">
                        <canvas id="inventoryChart"></canvas>
                    </div>
                </div>

                <div class="is-chart-card">
                    <div class="is-chart-head">
                        <div>
                            <div class="is-chart-title">Demand Forecast Projection</div>
                            <div class="is-chart-sub">Upcoming daily projected demand units</div>
                        </div>
                        <a href="{{ route('forecasts.index') }}" class="is-btn is-no-print" style="padding:3px 9px;font-size:11.5px;">Forecasts &rarr;</a>
                    </div>
                    <div class="is-chart-canvas-wrap" style="height:245px;">
                        <canvas id="forecastProjectionChart"></canvas>
                    </div>
                </div>
            </div>

            {{-- Tabbed Financial & Inventory Tables --}}
            <div class="card" style="padding:0;overflow:hidden;">
                <div class="is-tabs-bar is-no-print">
                    <div class="is-tabs-list" role="tablist">
                        <button type="button" class="is-tab-btn is-active" role="tab" data-report-tab="sales" aria-selected="true">
                            Sales Breakdown
                            <span class="is-tab-count">{{ count($salesReport['daily_breakdown'] ?? []) }}</span>
                        </button>
                        <button type="button" class="is-tab-btn" role="tab" data-report-tab="inventory" aria-selected="false">
                            Inventory Valuation
                            <span class="is-tab-count">{{ count($inventoryReport['items'] ?? []) }}</span>
                        </button>
                    </div>
                    <div style="padding:6px 0;">
                        <input type="search" id="report-table-search" placeholder="Filter rows..." style="height:32px;min-width:190px;font-size:0.8rem;">
                    </div>
                </div>

                {{-- Tab 1: Sales Daily Breakdown --}}
                <div class="is-tab-panel is-active" data-report-panel="sales">
                    <div class="is-table-wrap">
                        <table id="sales-breakdown-table">
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Sales</th>
                                    <th>Units</th>
                                    <th>Gross</th>
                                    <th>Discounts</th>
                                    <th>Net Revenue</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($salesReport['daily_breakdown'] as $row)
                                    <tr>
                                        <td style="font-weight:600;font-family:var(--is-mono);">{{ $row['date'] }}</td>
                                        <td>{{ number_format((int) $row['transactions']) }}</td>
                                        <td>{{ number_format((int) $row['units_sold']) }}</td>
                                        <td>৳{{ number_format((float) $row['subtotal'], 2) }}</td>
                                        <td>৳{{ number_format((float) $row['discount_amount'], 2) }}</td>
                                        <td style="font-weight:700;color:#2563eb;">৳{{ number_format((float) $row['total_revenue'], 2) }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" class="is-empty-state">
                                            <div class="is-empty-state-title">No sales records found</div>
                                            <p class="is-empty-state-desc">Try widening the date range or selecting a different branch.</p>
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                {{-- Tab 2: Inventory Valuation (Wired to Product 360° Drawer) --}}
                <div class="is-tab-panel" data-report-panel="inventory">
                    <div class="is-table-wrap">
                        <table id="inventory-valuation-table">
                            <thead>
                                <tr>
                                    <th>Product</th>
                                    <th>Branch</th>
                                    <th>Stock vs ROP</th>
                                    <th>Cost Value</th>
                                    <th>Retail Value</th>
                                    <th>Margin</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($inventoryReport['items'] as $item)
                                    @php
                                        $qty = (int) $item['quantity_available'];
                                        $rop = max(1, (int) $item['reorder_point']);
                                        $pct = min(100, max(4, (int) round(($qty / ($rop * 1.5)) * 100)));
                                        $meterTone = $qty <= $rop ? 'is-high' : ($qty <= ($rop * 1.35) ? 'is-med' : 'is-low');
                                        $itemCost = (float) $item['cost_valuation'];
                                        $itemRetail = (float) $item['retail_valuation'];
                                        $itemMargin = max(0.0, $itemRetail - $itemCost);
                                        $itemMarginPct = $itemRetail > 0 ? round(($itemMargin / $itemRetail) * 100, 1) : 0.0;
                                    @endphp
                                    <tr>
                                        <td>
                                            <button type="button" class="is-product-link" data-product-drawer="{{ $item['product_id'] }}" data-branch-id="{{ $item['branch_id'] }}">
                                                {{ $item['product_name'] }}
                                            </button>
                                            <div class="sku-subtext">{{ $item['sku'] }}</div>
                                        </td>
                                        <td>{{ $item['branch_name'] }}</td>
                                        <td>
                                            <div class="is-meter">
                                                <div class="is-meter-label">
                                                    <span>{{ number_format($qty) }} u</span>
                                                    <span style="color:#64748b;font-weight:500;">ROP {{ number_format((int) $item['reorder_point']) }}</span>
                                                </div>
                                                <div class="is-meter-track">
                                                    <div class="is-meter-fill {{ $meterTone }}" style="width:{{ $pct }}%;"></div>
                                                </div>
                                            </div>
                                        </td>
                                        <td>৳{{ number_format($itemCost, 2) }}</td>
                                        <td style="font-weight:700;">৳{{ number_format($itemRetail, 2) }}</td>
                                        <td>
                                            <span style="font-weight:600;color:#059669;">৳{{ number_format($itemMargin, 2) }}</span>
                                            <span style="font-size:0.74rem;color:#64748b;">({{ $itemMarginPct }}%)</span>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" class="is-empty-state">
                                            <div class="is-empty-state-title">No inventory records found</div>
                                            <p class="is-empty-state-desc">No inventory items matched the selected filter criteria.</p>
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            @php
                $chartPayload = [
                    'sales_trend' => $charts['sales_trend'] ?? ['labels' => [], 'datasets' => []],
                    'inventory_valuation' => $charts['inventory_valuation'] ?? ['labels' => [], 'datasets' => []],
                    'stock_risk_distribution' => $charts['stock_risk_distribution'] ?? ['labels' => [], 'datasets' => []],
                    'forecast_projection' => $charts['forecast_projection'] ?? ['labels' => [], 'datasets' => []],
                ];
            @endphp
            <script type="application/json" id="reports-chart-data">{!! json_encode($chartPayload, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!}</script>
        </div>
    </main>

    @include('partials.footer')

    <script>
        (function () {
            const chartInstances = {};

            function destroyChart(key) {
                if (chartInstances[key]) {
                    chartInstances[key].destroy();
                    delete chartInstances[key];
                }
            }

            function renderReportCharts() {
                if (typeof Chart === 'undefined') return;
                const dataEl = document.getElementById('reports-chart-data');
                if (!dataEl) return;

                let payload = {};
                try { payload = JSON.parse(dataEl.textContent || '{}'); } catch (e) { return; }

                // 1. Dual-Axis Sales Revenue (৳) vs Units Sold
                destroyChart('sales');
                const ctxSales = document.getElementById('salesTrendChart');
                if (ctxSales && payload.sales_trend) {
                    const st = payload.sales_trend;
                    const rawDs = st.datasets || [];
                    const revData = rawDs[0] ? (rawDs[0].data || []) : [];
                    const unitsData = rawDs[1] ? (rawDs[1].data || []) : [];

                    chartInstances.sales = new Chart(ctxSales, {
                        type: 'line',
                        data: {
                            labels: st.labels || [],
                            datasets: [
                                {
                                    label: 'Revenue (৳)',
                                    data: revData,
                                    yAxisID: 'y',
                                    borderColor: '#2563eb',
                                    backgroundColor: 'rgba(37, 99, 235, 0.10)',
                                    fill: true,
                                    tension: 0.32,
                                    borderWidth: 2.2,
                                    pointRadius: 2.5,
                                },
                                {
                                    label: 'Units Sold',
                                    data: unitsData,
                                    yAxisID: 'y1',
                                    type: 'bar',
                                    backgroundColor: 'rgba(16, 185, 129, 0.32)',
                                    borderColor: '#10b981',
                                    borderWidth: 1,
                                    borderRadius: 4,
                                    maxBarThickness: 18,
                                }
                            ]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            interaction: { mode: 'index', intersect: false },
                            plugins: {
                                legend: { position: 'bottom', labels: { usePointStyle: true, font: { size: 11 } } },
                                tooltip: {
                                    callbacks: {
                                        label: (ctx) => ctx.dataset.yAxisID === 'y'
                                            ? ` Revenue: ৳${Number(ctx.parsed.y || 0).toLocaleString('en-US', { minimumFractionDigits: 2 })}`
                                            : ` Units: ${Number(ctx.parsed.y || 0).toLocaleString('en-US')}`
                                    }
                                }
                            },
                            scales: {
                                x: { grid: { display: false }, ticks: { font: { size: 10 }, maxTicksLimit: 8 } },
                                y: {
                                    type: 'linear',
                                    position: 'left',
                                    beginAtZero: true,
                                    grid: { color: '#f1f5f9' },
                                    ticks: { font: { size: 10 }, callback: (v) => '৳' + Number(v).toLocaleString('en-US') }
                                },
                                y1: {
                                    type: 'linear',
                                    position: 'right',
                                    beginAtZero: true,
                                    grid: { drawOnChartArea: false },
                                    ticks: { font: { size: 10 } }
                                }
                            }
                        }
                    });
                }

                // 2. Stock-Out Risk Doughnut
                destroyChart('risk');
                const ctxRisk = document.getElementById('riskDistributionChart');
                if (ctxRisk && payload.stock_risk_distribution) {
                    const sr = payload.stock_risk_distribution;
                    const ds0 = (sr.datasets && sr.datasets[0]) ? sr.datasets[0] : { data: [0, 0, 0] };
                    chartInstances.risk = new Chart(ctxRisk, {
                        type: 'doughnut',
                        data: {
                            labels: sr.labels || ['HIGH', 'MEDIUM', 'LOW'],
                            datasets: [{
                                data: ds0.data || [0, 0, 0],
                                backgroundColor: ['#ef4444', '#f59e0b', '#10b981'],
                                borderColor: '#ffffff',
                                borderWidth: 2,
                            }]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            cutout: '64%',
                            plugins: {
                                legend: { position: 'bottom', labels: { usePointStyle: true, padding: 14, font: { size: 11.5 } } }
                            }
                        }
                    });
                }

                // 3. Inventory Stock vs Reorder Point
                destroyChart('inventory');
                const ctxInv = document.getElementById('inventoryChart');
                if (ctxInv && payload.inventory_valuation) {
                    const iv = payload.inventory_valuation;
                    const rawDs = iv.datasets || [];
                    const datasets = rawDs.map((d, idx) => ({
                        ...d,
                        backgroundColor: idx === 0 ? 'rgba(37, 99, 235, 0.82)' : 'rgba(245, 158, 11, 0.82)',
                        borderRadius: 4,
                        maxBarThickness: 22,
                    }));
                    chartInstances.inventory = new Chart(ctxInv, {
                        type: 'bar',
                        data: { labels: iv.labels || [], datasets },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            plugins: {
                                legend: { position: 'bottom', labels: { usePointStyle: true, font: { size: 11 } } }
                            },
                            scales: {
                                x: { grid: { display: false }, ticks: { font: { size: 10 }, maxRotation: 25 } },
                                y: { beginAtZero: true, grid: { color: '#f1f5f9' }, ticks: { font: { size: 10 } } }
                            }
                        }
                    });
                }

                // 4. Demand Forecast Projection Area Chart
                destroyChart('forecast');
                const ctxFc = document.getElementById('forecastProjectionChart');
                if (ctxFc && payload.forecast_projection) {
                    const fp = payload.forecast_projection;
                    const ds0 = (fp.datasets && fp.datasets[0]) ? fp.datasets[0] : { label: 'Projected Demand', data: [] };
                    chartInstances.forecast = new Chart(ctxFc, {
                        type: 'line',
                        data: {
                            labels: fp.labels || [],
                            datasets: [{
                                label: ds0.label || 'Projected Units',
                                data: ds0.data || [],
                                borderColor: '#4f46e5',
                                backgroundColor: 'rgba(79, 70, 229, 0.12)',
                                fill: true,
                                tension: 0.35,
                                borderWidth: 2.2,
                                pointRadius: 2.5,
                            }]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            plugins: { legend: { display: false } },
                            scales: {
                                x: { grid: { display: false }, ticks: { font: { size: 10 }, maxTicksLimit: 8 } },
                                y: { beginAtZero: true, grid: { color: '#f1f5f9' }, ticks: { font: { size: 10 } } }
                            }
                        }
                    });
                }
            }

            // Tab switching & client-side row search
            function bindReportTabsAndSearch() {
                const tabs = document.querySelectorAll('[data-report-tab]');
                const panels = document.querySelectorAll('[data-report-panel]');
                tabs.forEach((btn) => {
                    btn.addEventListener('click', () => {
                        const target = btn.getAttribute('data-report-tab');
                        tabs.forEach((t) => {
                            const active = t === btn;
                            t.classList.toggle('is-active', active);
                            t.setAttribute('aria-selected', active ? 'true' : 'false');
                        });
                        panels.forEach((p) => {
                            p.classList.toggle('is-active', p.getAttribute('data-report-panel') === target);
                        });
                    });
                });

                const searchInput = document.getElementById('report-table-search');
                if (searchInput) {
                    searchInput.addEventListener('input', () => {
                        const q = searchInput.value.trim().toLowerCase();
                        document.querySelectorAll('[data-report-panel] tbody tr').forEach((tr) => {
                            if (tr.querySelector('.is-empty-state')) return;
                            const text = tr.textContent.toLowerCase();
                            tr.style.display = (q === '' || text.includes(q)) ? '' : 'none';
                        });
                    });
                }
            }

            // 1-Click Date Range Presets
            function bindDatePresets() {
                const form = document.getElementById('reportsFilterForm');
                const startIn = document.getElementById('start_date');
                const endIn = document.getElementById('end_date');
                if (!form || !startIn || !endIn) return;

                const fmt = (d) => d.toISOString().slice(0, 10);
                document.querySelectorAll('[data-preset]').forEach((btn) => {
                    btn.addEventListener('click', () => {
                        const preset = btn.getAttribute('data-preset');
                        const today = new Date();
                        let start = new Date(today);
                        if (preset === 'month') {
                            start = new Date(today.getFullYear(), today.getMonth(), 1);
                        } else {
                            start.setDate(today.getDate() - Number(preset));
                        }
                        startIn.value = fmt(start);
                        endIn.value = fmt(today);
                        document.querySelectorAll('[data-preset]').forEach((b) => b.classList.toggle('is-active', b === btn));
                        form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
                    });
                });
            }

            // Client-side UTF-8 CSV Export
            function exportTableToCsv(tableId, filename) {
                const table = document.getElementById(tableId);
                if (!table) return;
                const rows = [];
                table.querySelectorAll('tr').forEach((tr) => {
                    if (tr.style.display === 'none' || tr.querySelector('.is-empty-state')) return;
                    const cols = Array.from(tr.querySelectorAll('th, td')).map((cell) => {
                        const clean = cell.textContent.replace(/\s+/g, ' ').trim();
                        return '"' + clean.replace(/"/g, '""') + '"';
                    });
                    if (cols.length) rows.push(cols.join(','));
                });
                const blob = new Blob(['\uFEFF' + rows.join('\n')], { type: 'text/csv;charset=utf-8;' });
                const url = URL.createObjectURL(blob);
                const a = document.createElement('a');
                a.href = url;
                a.download = filename;
                document.body.appendChild(a);
                a.click();
                a.remove();
                URL.revokeObjectURL(url);
                if (window.IntelliShopUX) {
                    window.IntelliShopUX.toast(`Downloaded ${filename}`, 'success');
                }
            }

            document.addEventListener('DOMContentLoaded', () => {
                renderReportCharts();
                bindReportTabsAndSearch();
                bindDatePresets();
                const btnSales = document.getElementById('btn-export-sales');
                const btnInv = document.getElementById('btn-export-inventory');
                if (btnSales) btnSales.addEventListener('click', () => exportTableToCsv('sales-breakdown-table', 'intellishop-sales-report.csv'));
                if (btnInv) btnInv.addEventListener('click', () => exportTableToCsv('inventory-valuation-table', 'intellishop-inventory-report.csv'));
            });

            document.addEventListener('intellishop:swapped', () => {
                renderReportCharts();
                bindReportTabsAndSearch();
            });
        })();
    </script>
</body>
</html>
