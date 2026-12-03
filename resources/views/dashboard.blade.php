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
            <div class="card" style="margin-bottom: 1.25rem; border-left: 4px solid #2563eb !important;">
                <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 1rem; flex-wrap: wrap; margin-bottom: 0.6rem;">
                    <div>
                        <div style="display: flex; align-items: center; gap: 0.5rem; margin-bottom: 0.2rem;">
                            <strong style="font-size: 0.92rem; color: #0f172a;">Today's Action Plan</strong>
                            <span class="is-badge {{ ($briefing['engine'] ?? '') === 'gemini' ? 'is-badge-success' : 'is-badge-info' }}">
                                {{ ($briefing['engine'] ?? '') === 'gemini' ? 'Gemini AI Briefing' : 'Smart Briefing' }}
                            </span>
                        </div>
                        <p style="margin: 0; font-size: 0.87rem; color: #334155;">{{ $briefing['headline'] }}</p>
                    </div>
                    <a href="{{ request()->fullUrlWithQuery(['refresh_briefing' => 1]) }}" class="is-btn is-btn-sm is-btn-secondary">Refresh</a>
                </div>
                @if(!empty($briefing['bullets']))
                    <ul style="margin: 0; padding-left: 1.25rem; color: #475569; font-size: 0.84rem; display: flex; flex-direction: column; gap: 0.28rem;">
                        @foreach($briefing['bullets'] as $bullet)
                            <li>{{ $bullet }}</li>
                        @endforeach
                    </ul>
                @endif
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
            <div class="is-charts-grid" style="grid-template-columns: 1fr;">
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

        })();
    </script>
    @endif
</body>
</html>
