<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Supplier Evaluation &amp; SAW Ranking - IntelliShop</title>
    <link rel="stylesheet" href="{{ asset('css/navbar-footer.css') }}">
    <link rel="stylesheet" href="{{ asset('css/supplier-evaluation.css') }}?v={{ filemtime(public_path('css/supplier-evaluation.css')) }}">
</head>
<body>
    @include('partials.navbar')

    <main class="main-container">
        <div class="page-header">
            <div>
                <h1 class="page-title">Supplier SAW Ranking</h1>
                <p class="page-subtitle">Context-aware Simple Additive Weighting across unit price, lead time, and fulfillment reliability.</p>
            </div>
            <div>
                <a href="{{ route('suppliers.index') }}" class="btn btn-secondary">&larr; Suppliers</a>
            </div>
        </div>

        <form method="GET" action="{{ route('suppliers.evaluate') }}" class="filter-bar" data-async-form data-async-target="#evaluation-results">
            <div class="filter-field">
                <label for="branch_id" class="filter-label">Branch</label>
                <select name="branch_id" id="branch_id" class="filter-select">
                    @foreach($branches as $b)
                        <option value="{{ $b->id }}" {{ (int) $selectedBranchId === (int) $b->id ? 'selected' : '' }}>
                            {{ $b->name }}@if(!empty($b->code)) ({{ $b->code }})@endif
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="filter-field">
                <label for="product_search" class="filter-label">Product</label>
                <div class="is-combobox" data-combobox="products" data-autosubmit="1">
                    <input type="hidden" name="product_id" id="product_id" value="{{ $selectedProductId }}">
                    <input
                        type="text"
                        id="product_search"
                        class="is-combobox-input"
                        value="{{ $selectedProduct ? ($selectedProduct->name . (!empty($selectedProduct->sku) ? ' (' . $selectedProduct->sku . ')' : '')) : '' }}"
                        placeholder="Search product or SKU..."
                        autocomplete="off"
                    >
                    <span class="is-combobox-caret">&#9662;</span>
                    <div class="is-combobox-menu"></div>
                </div>
            </div>

            <div class="filter-field">
                <label for="required_quantity" class="filter-label">Required Qty</label>
                <input type="number" name="required_quantity" id="required_quantity" class="filter-input"
                       value="{{ request('required_quantity', (int) ($evaluation['required_quantity'] ?? 10)) }}" min="1">
            </div>

            <div class="filter-actions">
                <button type="submit" class="btn btn-primary">Evaluate Suppliers</button>
            </div>
        </form>

        <div id="evaluation-results" data-async-target>
        @if(!empty($evaluation['alert']))
            <div class="alert-banner" role="alert">
                <span class="alert-banner-dot" aria-hidden="true"></span>
                <div>
                    <strong>Procurement Alert:</strong> {{ $evaluation['alert']['message'] ?? 'No eligible suppliers found.' }}
                </div>
            </div>
        @endif

        @php
            $mode = strtoupper((string) ($evaluation['mode'] ?? 'NORMAL'));
            $weights = $evaluation['weights'] ?? ['price' => 0.70, 'speed' => 0.10, 'reliability' => 0.20];
            $modeBadgeClass = match($mode) {
                'PANIC' => 'badge-panic',
                'WARNING' => 'badge-warning',
                default => 'badge-normal',
            };
            $modeCardTone = match($mode) {
                'PANIC' => 'tone-panic',
                'WARNING' => 'tone-warning',
                default => 'tone-normal',
            };
            $rankingRows = $evaluation['ranking'] ?? [];
            $ineligibleRows = $evaluation['ineligible'] ?? [];
            $hasWinner = !empty($evaluation['recommended_supplier']);
        @endphp

        <div class="summary-strip">
            <div class="summary-card {{ $modeCardTone }}">
                <div class="summary-label">Context-Aware Weight Mode</div>
                <div class="summary-value">
                    <span class="badge {{ $modeBadgeClass }}">{{ $mode }}</span>
                </div>
                <div class="summary-subtext">
                    Stock: <strong>{{ number_format((float) ($evaluation['stock'] ?? 0), 0) }}</strong> vs ROP: <strong>{{ number_format((float) ($evaluation['rop'] ?? 0), 1) }}</strong>
                </div>
            </div>

            <div class="summary-card tone-accent">
                <div class="summary-label">Active SAW Weights</div>
                <div class="weight-chips">
                    <span class="weight-chip"><span>Price</span> {{ number_format(($weights['price'] ?? 0.7) * 100, 0) }}%</span>
                    <span class="weight-chip"><span>Speed</span> {{ number_format(($weights['speed'] ?? 0.1) * 100, 0) }}%</span>
                    <span class="weight-chip"><span>Reliability</span> {{ number_format(($weights['reliability'] ?? 0.2) * 100, 0) }}%</span>
                </div>
                <div class="summary-subtext">Price / Lead Time / Fulfillment</div>
            </div>

            <div class="summary-card {{ $hasWinner ? 'tone-normal' : 'tone-muted' }}">
                <div class="summary-label">Recommended Supplier</div>
                <div class="summary-value {{ $hasWinner ? '' : 'is-empty-value' }}">
                    {{ $evaluation['recommended_supplier']['supplier_name'] ?? 'None Eligible' }}
                </div>
                <div class="summary-subtext">
                    @if($hasWinner)
                        SAW Score: <strong>{{ number_format((float) $evaluation['recommended_supplier']['score'], 3) }}</strong>
                    @else
                        0 of {{ $evaluation['candidates_count'] ?? 0 }} candidates eligible
                    @endif
                </div>
            </div>
        </div>

        <div class="card">
            <div class="section-header">
                <span class="section-title">Eligible Suppliers</span>
                <span class="section-count">{{ count($rankingRows) }} {{ count($rankingRows) === 1 ? 'supplier' : 'suppliers' }}</span>
            </div>
            <div class="table-scroll">
                <table>
                    <thead>
                        <tr>
                            <th>Rank</th>
                            <th>Supplier</th>
                            <th title="Unit Price (Cost criterion)">Unit Price</th>
                            <th title="Lead Time (Cost criterion)">Lead Time</th>
                            <th title="Fulfillment Rate (Benefit criterion)">Fulfillment</th>
                            <th>MOQ / Mult</th>
                            <th title="Normalized scores: Price / Lead Time / Fulfillment">Normalized (P / L / R)</th>
                            <th title="Simple Additive Weighting Composite Score (S_i)">SAW Score</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($rankingRows as $row)
                            <tr>
                                <td>
                                    <span class="rank-cell">
                                        <span class="rank-number">#{{ $row['rank'] }}</span>
                                        @if(!empty($row['is_recommended']))
                                            <span class="badge badge-normal">Recommended</span>
                                        @endif
                                    </span>
                                </td>
                                <td class="supplier-name">{{ $row['supplier_name'] ?? $row['name'] ?? ('Supplier #' . ($row['supplier_id'] ?? '')) }}</td>
                                <td class="cell-numeric">৳{{ number_format((float) ($row['price'] ?? 0), 2) }}</td>
                                <td class="cell-numeric">{{ (int) ($row['lead_time_days'] ?? 0) }} days</td>
                                <td class="cell-numeric">{{ number_format(((float) ($row['fulfillment_rate'] ?? 0)) * 100, 1) }}%</td>
                                <td class="cell-numeric">MOQ {{ (int) ($row['moq'] ?? 0) }} (×{{ (int) ($row['order_multiple'] ?? 1) }})</td>
                                <td class="cell-mono">
                                    {{ number_format((float) ($row['normalized']['r_price'] ?? 0), 3) }} /
                                    {{ number_format((float) ($row['normalized']['r_leadtime'] ?? 0), 3) }} /
                                    {{ number_format((float) ($row['normalized']['r_fulfillment'] ?? 0), 3) }}
                                </td>
                                <td>
                                    @php
                                        $sawScore = (float) ($row['score'] ?? 0);
                                        $sawPct = min(100, max(4, (int) round($sawScore * 100)));
                                    @endphp
                                    <div class="is-meter">
                                        <div class="is-meter-label">
                                            <span class="score-pill">{{ number_format($sawScore, 3) }}</span>
                                        </div>
                                        <div class="is-meter-track">
                                            <div class="is-meter-fill is-info" style="width: {{ $sawPct }}%;"></div>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="empty-state">No eligible suppliers passed Stage 1 filtering for this product and required quantity.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @if(!empty($ineligibleRows))
            <div class="card">
                <div class="section-header">
                    <span class="section-title">Stage 1: Filtered Out (Ineligible) Suppliers</span>
                    <span class="section-count">{{ count($ineligibleRows) }} filtered out</span>
                </div>
                <div class="table-scroll">
                    <table>
                        <thead>
                            <tr>
                                <th>Supplier</th>
                                <th>Status</th>
                                <th>Unit Price</th>
                                <th>Lead Time</th>
                                <th>MOQ</th>
                                <th>Disqualification Reasons</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($ineligibleRows as $inel)
                                @php
                                    $inelStatus = strtoupper((string) ($inel['status'] ?? 'inactive'));
                                    $inelReasons = $inel['ineligible_reasons'] ?? $inel['exclusion_reasons'] ?? $inel['reasons'] ?? [];
                                    $inelMoq = (int) ($inel['moq'] ?? 0);
                                @endphp
                                <tr>
                                    <td class="supplier-name">{{ $inel['supplier_name'] ?? $inel['name'] ?? ('Supplier #' . ($inel['supplier_id'] ?? '')) }}</td>
                                    <td>
                                        <span class="badge {{ $inelStatus === 'ACTIVE' ? 'badge-normal' : 'badge-neutral' }}">{{ $inelStatus }}</span>
                                    </td>
                                    <td class="cell-numeric">৳{{ number_format((float) ($inel['price'] ?? 0), 2) }}</td>
                                    <td class="cell-numeric">{{ (int) ($inel['lead_time_days'] ?? 0) }} days</td>
                                    <td class="cell-numeric">{{ $inelMoq }}</td>
                                    <td>
                                        <div class="reason-list">
                                            @forelse($inelReasons as $reason)
                                                @php
                                                    $reasonLabel = match((string) $reason) {
                                                        'moq_exceeded' => "Below MOQ (min {$inelMoq})",
                                                        'inactive_supplier' => 'Inactive supplier',
                                                        'lead_time_exceeded' => 'Lead time exceeded',
                                                        'invalid_lead_time' => 'Invalid lead time',
                                                        'invalid_price' => 'Invalid price',
                                                        default => ucfirst(str_replace('_', ' ', (string) $reason)),
                                                    };
                                                @endphp
                                                <span class="badge badge-panic reason-badge">{{ $reasonLabel }}</span>
                                            @empty
                                                <span class="text-muted">—</span>
                                            @endforelse
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
        </div>
    </main>

    @include('partials.footer')
</body>
</html>
