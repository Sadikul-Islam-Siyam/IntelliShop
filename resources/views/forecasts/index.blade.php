<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Upcoming Demand Forecast — IntelliShop</title>

    <!-- Favicon -->
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('images/favicon-32x32.png') }}">

    <!-- Stylesheet -->
    <link rel="stylesheet" href="{{ asset('css/forecasts.css') }}">
</head>
<body>
    @include('partials.navbar')

    <main class="page-container">
        <div class="page-header">
            <div>
                <h1>
                    Demand Forecast
                    <span class="tag-badge">{{ $branch?->name ?? 'Main Branch' }}</span>
                </h1>
            </div>
        </div>

        <!-- Product Summary Table -->
        <section class="card-panel">
            <div class="card-panel-header" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">
                <div class="card-panel-title">{{ $horizonDays }}-Day Projected Units</div>
                <form method="GET" action="{{ route('forecasts.index') }}" data-async-form data-async-target="#forecasts-results" style="display:flex;gap:8px;align-items:center;">
                    <input type="search" name="search" value="{{ $search ?? '' }}" placeholder="Search product or SKU..." style="min-width:220px;">
                    @if(!empty($search))
                        <a href="{{ route('forecasts.index') }}" class="is-btn">Reset</a>
                    @endif
                </form>
            </div>
            <div id="forecasts-results" data-async-target style="overflow-x: auto;">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th>SKU</th>
                            <th>Tomorrow</th>
                            <th>7-Day</th>
                            <th>{{ $horizonDays }}-Day Total</th>
                            <th>Daily Avg</th>
                            <th style="text-align:right;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($productForecasts as $item)
                            <tr>
                                <td>
                                    <button type="button" class="is-product-link" data-product-drawer="{{ $item['product_id'] }}" data-branch-id="{{ $branch?->id ?? 1 }}">
                                        {{ $item['product_name'] }}
                                    </button>
                                </td>
                                <td><span class="pill pill-baseline" style="font-family:var(--is-mono);">{{ $item['sku'] }}</span></td>
                                <td style="font-weight: 600; font-family:var(--is-mono);">{{ $item['next_day_units'] }} u</td>
                                <td style="font-weight: 700; color: var(--accent); font-family:var(--is-mono);">{{ $item['next_7_days_units'] }} u</td>
                                <td style="font-weight: 800; color: var(--success); font-family:var(--is-mono);">{{ $item['total_horizon_units'] }} u</td>
                                <td style="font-family:var(--is-mono);">{{ $item['avg_daily_units'] }} / day</td>
                                <td style="text-align:right;">
                                    <button type="button" class="is-btn" style="padding:4px 10px;font-size:12px;" data-product-drawer="{{ $item['product_id'] }}" data-branch-id="{{ $branch?->id ?? 1 }}">
                                        Inspect &amp; Order
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" style="text-align: center; color: #64748b; padding: 28px;">No products matched your search.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </main>

    @include('partials.footer')
</body>
</html>
