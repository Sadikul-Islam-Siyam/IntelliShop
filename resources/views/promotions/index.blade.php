<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Promotions — IntelliShop</title>

    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <link rel="stylesheet" href="{{ asset('css/forecasts.css') }}">
    <style>
        .badge { display: inline-block; padding: 4px 10px; font-size: 11px; font-weight: 700; border-radius: 9999px; text-transform: uppercase; letter-spacing: 0.05em; }
        .badge-success { background: #dcfce7; color: #15803d; }
        .badge-warning { background: #fef3c7; color: #b45309; }
        .badge-info { background: #e0f2fe; color: #0369a1; }
        .stat-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; margin-bottom: 20px; }
        .stat-card { background: #ffffff; border: 1px solid #e2e8f0; border-top: 3px solid #2563eb; border-radius: 12px; padding: 18px 20px; box-shadow: 0 1px 2px rgba(15, 23, 42, 0.05); }
        .stat-label { font-size: 12px; font-weight: 700; color: #64748b; text-transform: uppercase; letter-spacing: 0.05em; }
        .stat-val { font-size: 24px; font-weight: 800; color: #0f172a; margin-top: 6px; font-variant-numeric: tabular-nums; }
        .action-banner { background: #ffffff; border: 1px solid #e2e8f0; border-left: 4px solid #2563eb; border-radius: 12px; padding: 18px 22px; color: #0f172a; display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; margin-bottom: 20px; box-shadow: 0 1px 2px rgba(15, 23, 42, 0.05); }
    </style>
</head>
<body>
    @include('partials.navbar')

    <main class="container" style="max-width: 1440px; margin: 20px auto; padding: 0 20px;">
        <div style="margin-bottom: 18px;">
            <h1 style="margin: 0;">Promotions</h1>
        </div>

        @if(session('success'))
            <div style="background: #f0fdf4; border: 1px solid #86efac; color: #166534; padding: 14px 18px; border-radius: 8px; margin-bottom: 20px; font-weight: 600;">
                {{ session('success') }}
            </div>
        @endif
        @if($errors->has('promotion_run'))
            <div role="alert" style="background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; padding: 14px 18px; border-radius: 8px; margin-bottom: 20px; font-weight: 600;">
                Promotion run failed: {{ $errors->first('promotion_run') }}
            </div>
        @endif

        <div class="stat-grid">
            <div class="stat-card">
                <div class="stat-label">Total Promoted Sent</div>
                <div class="stat-val">{{ number_format($totalSent) }}</div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Opened / Engaged</div>
                <div class="stat-val">{{ number_format($totalOpened) }}</div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Targetable Customers</div>
                <div class="stat-val">{{ number_format($totalCustomers) }}</div>
            </div>
        </div>

        <div class="card" style="padding: 1.1rem 1.35rem; margin-bottom: 20px;">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem;">
                <h3 style="margin: 0;">AI Campaign Writer</h3>
                <div style="display: flex; gap: 0.5rem; align-items: center; flex-wrap: wrap;">
                    <select id="ai-promo-segment" style="padding: 0.45rem 0.75rem; border-radius: 7px; border: 1px solid #cbd5e1;">
                        <option value="VIP">VIP Customers</option>
                        <option value="Regular">Regular Shoppers</option>
                        <option value="At-Risk">At-Risk Customers</option>
                        <option value="New">New Members</option>
                    </select>
                    <button type="button" id="btn-ai-promo-draft" class="is-btn is-btn-primary">Draft with Gemini AI</button>
                </div>
            </div>
            <div id="ai-promo-preview" style="display: none; margin-top: 0.85rem; background: #f8fafc; border: 1px solid #e2e8f0; border-left: 4px solid #2563eb; border-radius: 8px; padding: 1rem 1.25rem;">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.5rem; flex-wrap: wrap; gap: 0.5rem;">
                    <strong id="ai-draft-subject" style="color: #0f172a; font-size: 0.95rem;"></strong>
                    <div style="display: flex; align-items: center; gap: 6px;">
                        <span id="ai-draft-engine" class="is-badge is-badge-info"></span>
                        <button type="button" id="btn-ai-promo-copy" class="is-btn" style="padding: 3px 9px; font-size: 0.75rem;">Copy Draft</button>
                    </div>
                </div>
                <p id="ai-draft-body" style="margin: 0 0 0.5rem 0; color: #334155; font-size: 0.9rem; line-height: 1.55;"></p>
                <div style="font-size: 0.8rem; color: #64748b;">
                    <strong>CTA:</strong> <span id="ai-draft-cta"></span> &bull;
                    <strong>Context:</strong> <span id="ai-draft-context"></span>
                </div>
            </div>
        </div>

        <div class="action-banner">
            <div>
                <h3 style="margin: 0;">Dispatch Campaign</h3>
            </div>
            <form id="promotion-run-form" action="{{ route('promotions.send') }}" method="POST">
                @csrf
                <button id="promotion-run-button" type="submit" class="is-btn is-btn-primary">Run Promotion Engine</button>
            </form>
        </div>

        <div style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 12px; overflow: hidden; box-shadow: 0 1px 2px rgba(15, 23, 42, 0.05);">
            <div style="padding: 14px 20px; border-bottom: 1px solid #e2e8f0; display: flex; justify-content: space-between; align-items: center;">
                <h2 style="font-size: 15px; font-weight: 700; color: #0f172a; margin: 0;">Recent Dispatches</h2>
                <span style="font-size: 12.5px; color: #64748b;">Latest {{ $promotions->count() }}</span>
            </div>

            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse; text-align: left; font-size: 14px;">
                    <thead>
                        <tr style="background: #f8fafc; border-bottom: 1px solid #e2e8f0; color: #475569; font-size: 12px; text-transform: uppercase;">
                            <th style="padding: 12px 20px;">Customer</th>
                            <th style="padding: 12px 20px;">Target Product</th>
                            <th style="padding: 12px 20px;">Type</th>
                            <th style="padding: 12px 20px;">Message Preview</th>
                            <th style="padding: 12px 20px;">Status</th>
                            <th style="padding: 12px 20px;">Sent Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($promotions as $promo)
                            <tr style="border-bottom: 1px solid #f1f5f9;">
                                <td style="padding: 14px 20px; font-weight: 600; color: #1e293b;">
                                    {{ $promo->customer->name ?? 'Customer #' . $promo->customer_id }}
                                    <div style="font-size: 12px; color: #64748b; font-weight: normal;">{{ $promo->customer->email ?? '-' }}</div>
                                </td>
                                <td style="padding: 14px 20px;">
                                    <span style="font-weight: 600; color: #0284c7;">{{ $promo->product->name ?? 'Product #' . $promo->product_id }}</span>
                                    <div style="font-size: 12px; color: #64748b;">SKU: {{ $promo->product->sku ?? '-' }}</div>
                                </td>
                                <td style="padding: 14px 20px;">
                                    <span class="badge badge-info">{{ $promo->promotion_type }}</span>
                                </td>
                                <td style="padding: 14px 20px; color: #475569; max-width: 320px;">
                                    {{ $promo->message }}
                                </td>
                                <td style="padding: 14px 20px;">
                                    <span class="badge {{ $promo->status === 'sent' ? 'badge-success' : 'badge-warning' }}">
                                        {{ $promo->status }}
                                    </span>
                                </td>
                                <td style="padding: 14px 20px; color: #64748b; font-size: 13px;">
                                    {{ $promo->sent_at ? $promo->sent_at->format('M d, Y H:i') : $promo->created_at->format('M d, Y H:i') }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" style="padding: 36px 20px; text-align: center; color: #94a3b8;">
                                    No promotions have been dispatched yet. Click "Run Promotion Engine" above to match eligible customers.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($promotions->hasPages())
                <div style="padding: 16px 24px; border-top: 1px solid #e2e8f0;">
                    {{ $promotions->links() }}
                </div>
            @endif
        </div>
    </main>

    @include('partials.footer')
    <script>
        document.getElementById('promotion-run-form')?.addEventListener('submit', function () {
            const button = document.getElementById('promotion-run-button');
            if (!button) return;
            button.disabled = true;
            button.textContent = 'Running Promotion Engine...';
            button.style.cursor = 'wait';
        });

        (function () {
            const btn = document.getElementById('btn-ai-promo-draft');
            const seg = document.getElementById('ai-promo-segment');
            const box = document.getElementById('ai-promo-preview');
            if (!btn || !seg || !box) return;

            btn.addEventListener('click', async () => {
                const orig = btn.innerHTML;
                btn.disabled = true;
                btn.innerHTML = '<span class="is-spinner"></span>Drafting...';
                try {
                    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                    const res = await fetch('{{ route('api.intellishop.promotions.ai-draft') }}', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrf,
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        body: JSON.stringify({ segment: seg.value }),
                    });
                    const json = await res.json();
                    const d = json.data || {};
                    document.getElementById('ai-draft-subject').textContent = d.subject || '';
                    document.getElementById('ai-draft-body').textContent = d.body || '';
                    document.getElementById('ai-draft-cta').textContent = d.call_to_action || '';
                    document.getElementById('ai-draft-context').textContent = d.context_summary || '';
                    const badge = document.getElementById('ai-draft-engine');
                    badge.textContent = d.engine === 'gemini' ? 'Gemini AI' : 'Smart Template';
                    badge.className = 'is-badge ' + (d.engine === 'gemini' ? 'is-badge-success' : 'is-badge-info');
                    box.style.display = 'block';
                } catch (e) {
                    if (window.IntelliShopUX) window.IntelliShopUX.toast('Could not generate campaign draft.', 'error');
                } finally {
                    btn.disabled = false;
                    btn.innerHTML = orig;
                }
            });
            const copyBtn = document.getElementById('btn-ai-promo-copy');
            copyBtn?.addEventListener('click', async () => {
                const subject = document.getElementById('ai-draft-subject')?.textContent || '';
                const body = document.getElementById('ai-draft-body')?.textContent || '';
                const cta = document.getElementById('ai-draft-cta')?.textContent || '';
                const text = `${subject}\n\n${body}\n\n${cta}`.trim();
                try {
                    await navigator.clipboard.writeText(text);
                    window.IntelliShopUX?.toast('Campaign draft copied to clipboard!', 'success');
                } catch (_) {
                    window.IntelliShopUX?.toast('Copy failed — please select and copy manually.', 'error');
                }
            });
        })();
    </script>
</body>
</html>
