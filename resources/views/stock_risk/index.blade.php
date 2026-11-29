<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Stock-Out Risk Classification — IntelliShop</title>

    <!-- Favicon -->
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('images/favicon-32x32.png') }}">
    <link rel="icon" type="image/png" sizes="192x192" href="{{ asset('images/favicon-192x192.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('images/favicon-192x192.png') }}">

    <!-- Stylesheet -->
    <link rel="stylesheet" href="{{ asset('css/stock-risk.css') }}">
</head>
<body>
    @include('partials.navbar')

    <div class="container">
        <div id="statusAlert" class="alert-box"></div>

        <div class="page-header">
            <div>
                <h1 class="page-title">
                    Stock-Out Risk
                    <span class="tag-badge">{{ $branch?->name ?? 'Main Branch' }}</span>
                </h1>
            </div>
        </div>

        <div class="filter-card">
            <form method="GET" action="{{ route('stock-risk.index') }}" class="filter-group" data-async-form data-async-target="#stock-risk-results">
                <span class="filter-label">Branch:</span>
                <select name="branch_id" class="select-input">
                    @foreach($branches as $b)
                        <option value="{{ $b->id }}" {{ $b->id == $selectedBranchId ? 'selected' : '' }}>
                            {{ $b->name }}
                        </option>
                    @endforeach
                </select>

                <span class="filter-label" style="margin-left: 0.5rem;">Risk Filter:</span>
                <select name="risk_level" class="select-input">
                    <option value="">All Risk Levels</option>
                    <option value="HIGH" {{ $selectedRisk == 'HIGH' ? 'selected' : '' }}>High Risk</option>
                    <option value="MEDIUM" {{ $selectedRisk == 'MEDIUM' ? 'selected' : '' }}>Medium Risk</option>
                    <option value="LOW" {{ $selectedRisk == 'LOW' ? 'selected' : '' }}>Low Risk</option>
                </select>
            </form>

            <div class="filter-group">
                <span style="font-size: 0.8rem; color: var(--success); font-weight: 700; display: flex; align-items: center; gap: 0.35rem;">
                    <span style="width: 8px; height: 8px; border-radius: 50%; background: var(--success); display: inline-block;"></span>
                    Automatic Sync: Active
                </span>
                <a href="{{ route('reorder.index', ['branch_id' => $selectedBranchId]) }}" class="btn-action">
                    View Full ROP &amp; Constraint Breakdown &rarr;
                </a>
            </div>
        </div>

        <div class="data-table-card" id="stock-risk-results" data-async-target>
            <table>
                <thead>
                    <tr>
                        <th>Product</th>
                        <th>SKU</th>
                        <th>Stock vs ROP</th>
                        <th title="Supplier Lead Time (L)">Lead Time</th>
                        <th title="Safety Stock (SS)">Safety Stock</th>
                        <th title="Reorder Point (ROP)">ROP</th>
                        <th title="Expected Stock-Out Date (ESD)">Stockout Est.</th>
                        <th>Demand</th>
                        <th>Reorder Qty</th>
                        <th>Risk</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($predictions as $pred)
                        @php
                            $stockVal = (float) $pred->current_stock;
                            $ropVal = max(1.0, (float) ($pred->reorder_point ?? 20));
                            $stockPct = min(100, (int) round(($stockVal / ($ropVal * 1.5)) * 100));
                            $meterClass = $pred->risk_level === 'HIGH' ? 'is-high' : ($pred->risk_level === 'MEDIUM' ? 'is-med' : 'is-low');
                        @endphp
                        <tr>
                            <td>
                                <button type="button" class="is-product-link" data-product-drawer="{{ $pred->product_id }}" data-branch-id="{{ $selectedBranchId ?? $pred->branch_id }}">
                                    {{ $pred->product?->name ?? 'Unknown' }}
                                </button>
                            </td>
                            <td><code>{{ $pred->product?->sku ?? '—' }}</code></td>
                            <td>
                                <div class="is-meter">
                                    <div class="is-meter-label">
                                        <span>{{ number_format($stockVal, 0) }} u</span>
                                        <span style="color:#64748b;font-weight:500;">ROP {{ number_format($ropVal, 0) }}</span>
                                    </div>
                                    <div class="is-meter-track">
                                        <div class="is-meter-fill {{ $meterClass }}" style="width: {{ max(4, $stockPct) }}%;"></div>
                                    </div>
                                </div>
                            </td>
                            <td>{{ $pred->lead_time_days ?? 7 }} days</td>
                            <td>{{ $pred->safety_stock !== null ? number_format((float) $pred->safety_stock, 2) : '—' }}</td>
                            <td>{{ $pred->reorder_point !== null ? number_format((float) $pred->reorder_point, 2) : '—' }}</td>
                            <td>
                                @if($pred->predicted_stockout_date)
                                    <strong>{{ \Carbon\Carbon::parse($pred->predicted_stockout_date)->format('M d, Y') }}</strong>
                                @else
                                    <span style="color: var(--text-muted);">Safe</span>
                                @endif
                            </td>
                            <td>{{ number_format((float) $pred->predicted_demand, 1) }}</td>
                            <td><strong>{{ number_format((int) ($pred->recommended_reorder_qty ?? 0)) }} units</strong></td>
                            <td>
                                <span class="badge-risk badge-{{ $pred->risk_level }}">
                                    {{ $pred->risk_level }}
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" style="text-align: center; padding: 2.5rem; color: var(--text-muted);">
                                No products found for this branch. Projections auto-populate automatically on catalog activity.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @include('partials.footer')

    <script>
        async function refreshAllAssessments() {
            const alertBox = document.getElementById('statusAlert');
            alertBox.style.display = 'block';
            alertBox.className = 'alert-box alert-success';
            alertBox.innerText = 'Synchronizing real-time timeline projections for all branch products...';
            setTimeout(() => window.location.reload(), 600);
        }
    </script>
</body>
</html>
