<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>IntelliShop — {{ $roleConfig['title'] ?? 'Dashboard' }}</title>
    <!-- Favicon -->
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('images/favicon-32x32.png') }}">
    <link rel="icon" type="image/png" sizes="192x192" href="{{ asset('images/favicon-192x192.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('images/favicon-192x192.png') }}">

    <!-- Stylesheet -->
    <link rel="stylesheet" href="{{ asset('css/dashboard.css') }}">
</head>
<body>
    @include('partials.navbar')
    <main class="main-content">
        <div class="card">
            <div class="workspace-header">
                <div>
                    <h2>Welcome back, {{ $user->name ?? 'User' }}</h2>
                    <p class="welcome-subtitle">
                        {{ $user->role->name ?? 'User' }} Workspace &bull; Status: <span class="status-active">{{ ucfirst($user->status ?? 'active') }}</span>
                    </p>
                </div>
                <span class="workspace-badge">{{ $roleConfig['badge'] ?? ($user->role->name ?? 'Workspace') }}</span>
            </div>
        </div>

        @if(!empty($briefing))
            <div class="card" style="margin-bottom: 1.5rem; border-left: 4px solid #2563eb !important;">
                <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 1rem; flex-wrap: wrap; margin-bottom: 0.75rem;">
                    <div>
                        <div style="display: flex; align-items: center; gap: 0.5rem; margin-bottom: 0.25rem;">
                            <strong style="font-size: 0.95rem; color: #0f172a;">Today's Action Plan</strong>
                            <span class="is-badge {{ ($briefing['engine'] ?? '') === 'gemini' ? 'is-badge-success' : 'is-badge-info' }}">
                                {{ ($briefing['engine'] ?? '') === 'gemini' ? 'Gemini AI Briefing' : 'Smart Briefing' }}
                            </span>
                        </div>
                        <p style="margin: 0; font-size: 0.9rem; color: #334155;">{{ $briefing['headline'] }}</p>
                    </div>
                    <a href="{{ request()->fullUrlWithQuery(['refresh_briefing' => 1]) }}" class="is-btn is-btn-sm is-btn-secondary">Refresh Briefing</a>
                </div>
                <ul style="margin: 0; padding-left: 1.25rem; color: #475569; font-size: 0.875rem; display: flex; flex-direction: column; gap: 0.35rem;">
                    @foreach($briefing['bullets'] ?? [] as $bullet)
                        <li>{{ $bullet }}</li>
                    @endforeach
                </ul>
                <div style="display:flex;flex-wrap:wrap;gap:8px;margin-top:0.9rem;padding-top:0.75rem;border-top:1px solid #f1f5f9;">
                    <button type="button" class="is-btn is-btn-sm is-btn-primary" onclick="window.IntelliShopUX && window.IntelliShopUX.openSpotlight()">Quick Product Search (Ctrl+K)</button>
                    <a href="{{ route('stock-risk.index') }}" class="is-btn is-btn-sm">Review Stock Risk &rarr;</a>
                    <a href="{{ route('reorder.index') }}" class="is-btn is-btn-sm">Open Replenishment &rarr;</a>
                    <a href="{{ route('nlq.index') }}" class="is-btn is-btn-sm">Ask AI Copilot &rarr;</a>
                </div>
            </div>
        @endif

        @if(!empty($widgets))
            @php $tones = ['blue', 'emerald', 'indigo', 'amber']; @endphp
            <div class="is-kpi-grid">
                @foreach($widgets as $idx => $widget)
                    <div class="is-kpi-card" data-tone="{{ $tones[$idx % count($tones)] }}">
                        <div class="is-kpi-label">{{ $widget['label'] }}</div>
                        <div class="is-kpi-value">
                            @if(($widget['format'] ?? '') === 'currency')
                                ৳{{ number_format($widget['value'], 2) }}
                            @else
                                {{ number_format($widget['value']) }}
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @endif

        @if(!empty($dashboardCharts))
            <div class="is-charts-grid">
                <div class="is-chart-card">
                    <div class="is-chart-head">
                        <div>
                            <div class="is-chart-title">Sales Revenue Trend (Last 30 Days)</div>
                            <div class="is-chart-sub">Daily completed sales revenue in BDT (৳)</div>
                        </div>
                        <a href="{{ route('reports.index') }}" class="is-btn" style="padding:4px 10px;font-size:12px;">Full Reports &rarr;</a>
                    </div>
                    <div class="is-chart-canvas-wrap">
                        <canvas id="is-dash-sales-chart"></canvas>
                    </div>
                </div>

                <div class="is-chart-card">
                    <div class="is-chart-head">
                        <div>
                            <div class="is-chart-title">Stock-Out Risk Distribution</div>
                            <div class="is-chart-sub">Live SKU risk classification across branch inventory</div>
                        </div>
                        <a href="{{ route('stock-risk.index') }}" class="is-btn" style="padding:4px 10px;font-size:12px;">Inspect &rarr;</a>
                    </div>
                    <div class="is-chart-canvas-wrap">
                        <canvas id="is-dash-risk-chart"></canvas>
                    </div>
                </div>
            </div>
        @endif

        @if(isset($roleConfig))
            <div class="card">
                <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;">
                    <h3 style="margin:0;">Quick Jump</h3>
                    <span style="font-size:12px;color:#64748b;">{{ $roleConfig['title'] }}</span>
                </div>
                <div class="is-quick-strip">
                    @foreach($roleConfig['modules'] as $module)
                        <a href="{{ $module['route'] ?? '#' }}" class="is-quick-chip" title="{{ $module['description'] ?? '' }}">
                            {{ $module['name'] }} &rarr;
                        </a>
                    @endforeach
                </div>
            </div>
        @else
            <div class="card">
                <h3 style="margin:0;">Quick Jump</h3>
                <div class="is-quick-strip">
                    <a href="{{ route('suppliers.index') }}" class="is-quick-chip">Suppliers &rarr;</a>
                    <a href="{{ route('reorder.index') }}" class="is-quick-chip">Replenishment &rarr;</a>
                    <a href="{{ route('stock-risk.index') }}" class="is-quick-chip">Stock-Out Risk &rarr;</a>
                    <a href="{{ route('forecasts.index') }}" class="is-quick-chip">Demand Forecasting &rarr;</a>
                </div>
            </div>
        @endif
    </main>
    @include('partials.footer')

    <!-- Axios, Chart.js and dashboard JavaScript module -->
    <script src="https://cdn.jsdelivr.net/npm/axios/dist/axios.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
    <script src="{{ asset('js/dashboard.js') }}"></script>
    @if(!empty($dashboardCharts))
    <script>
        (function () {
            if (typeof Chart === 'undefined') return;
            const charts = @json($dashboardCharts);

            const salesCanvas = document.getElementById('is-dash-sales-chart');
            if (salesCanvas && charts.sales_trend) {
                const st = charts.sales_trend;
                const ds0 = (st.datasets && st.datasets[0]) ? st.datasets[0] : { label: 'Revenue (৳)', data: [] };
                new Chart(salesCanvas.getContext('2d'), {
                    type: 'line',
                    data: {
                        labels: st.labels || [],
                        datasets: [{
                            label: 'Revenue (৳)',
                            data: ds0.data || [],
                            borderColor: '#2563eb',
                            backgroundColor: 'rgba(37, 99, 235, 0.10)',
                            fill: true,
                            tension: 0.32,
                            borderWidth: 2.2,
                            pointRadius: 2.5,
                            pointHoverRadius: 5,
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                callbacks: {
                                    label: (ctx) => ' ৳' + Number(ctx.parsed.y || 0).toLocaleString('en-US', { minimumFractionDigits: 2 })
                                }
                            }
                        },
                        scales: {
                            x: { grid: { display: false }, ticks: { font: { size: 11 }, maxTicksLimit: 8 } },
                            y: {
                                beginAtZero: true,
                                grid: { color: '#f1f5f9' },
                                ticks: {
                                    font: { size: 11 },
                                    callback: (val) => '৳' + Number(val).toLocaleString('en-US')
                                }
                            }
                        }
                    }
                });
            }

            const riskCanvas = document.getElementById('is-dash-risk-chart');
            if (riskCanvas && charts.stock_risk) {
                const sr = charts.stock_risk;
                const ds0 = (sr.datasets && sr.datasets[0]) ? sr.datasets[0] : { data: [0, 0, 0] };
                new Chart(riskCanvas.getContext('2d'), {
                    type: 'doughnut',
                    data: {
                        labels: sr.labels || ['HIGH', 'MEDIUM', 'LOW'],
                        datasets: [{
                            data: ds0.data || [0, 0, 0],
                            backgroundColor: ['#ef4444', '#f59e0b', '#10b981'],
                            borderWidth: 2,
                            borderColor: '#ffffff',
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        cutout: '64%',
                        plugins: {
                            legend: { position: 'bottom', labels: { usePointStyle: true, padding: 14, font: { size: 12 } } }
                        }
                    }
                });
            }
        })();
    </script>
    @endif
</body>
</html>
