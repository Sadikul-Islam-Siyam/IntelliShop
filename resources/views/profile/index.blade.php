<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>My Profile — IntelliShop</title>
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <link rel="stylesheet" href="{{ asset('css/dashboard.css') }}">
    <style>
        .prof-grid {
            display: grid;
            grid-template-columns: minmax(0, 1.2fr) minmax(0, 1fr);
            gap: 1.25rem;
            align-items: start;
        }
        @media (max-width: 900px) {
            .prof-grid { grid-template-columns: 1fr; }
        }
        .prof-field {
            margin-bottom: 0.85rem;
        }
        .prof-field label {
            display: block;
            font-size: 0.76rem;
            font-weight: 600;
            color: #475569;
            margin-bottom: 4px;
        }
        .prof-field input {
            width: 100%;
            height: 36px;
            border: 1px solid #cbd5e1;
            border-radius: 7px;
            padding: 0 10px;
            font-size: 0.85rem;
            background: #fff;
        }
        .prof-field input[readonly] {
            background: #f8fafc;
            color: #64748b;
        }
        .prof-perm-chip {
            display: inline-block;
            padding: 3px 8px;
            border-radius: 6px;
            background: #f1f5f9;
            border: 1px solid #e2e8f0;
            color: #334155;
            font-size: 0.72rem;
            font-family: var(--is-mono);
        }
    </style>
</head>
<body>
    @include('partials.navbar')

    <main class="main-content" style="padding: 1.5rem 1.5rem 2.5rem;">
        @if(session('success'))
            <div class="alert-success" style="margin-bottom:1rem;padding:0.75rem 1rem;border-radius:8px;background:#ecfdf5;border:1px solid #a7f3d0;color:#065f46;font-size:0.85rem;font-weight:600;">
                ✓ {{ session('success') }}
            </div>
        @endif

        @if($errors->any())
            <div style="margin-bottom:1rem;padding:0.75rem 1rem;border-radius:8px;background:#fef2f2;border:1px solid #fecaca;color:#b91c1c;font-size:0.84rem;">
                @foreach($errors->all() as $err)
                    <div>{{ $err }}</div>
                @endforeach
            </div>
        @endif

        {{-- Profile Summary Header --}}
        <div class="card" style="margin-bottom:1.25rem;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:1rem;">
            <div style="display:flex;align-items:center;gap:0.9rem;">
                <div style="width:48px;height:48px;border-radius:12px;background:#eff6ff;border:1px solid #bfdbfe;color:#2563eb;font-size:1.25rem;font-weight:800;display:flex;align-items:center;justify-content:center;">
                    {{ strtoupper(substr((string) $user->name, 0, 1)) }}
                </div>
                <div>
                    <h1 style="margin:0;">{{ $user->name }}</h1>
                    <div style="font-size:0.82rem;color:#64748b;margin-top:2px;">
                        {{ $user->email }} &bull; {{ $branch ? $branch->name : 'All Branches (HQ)' }}
                    </div>
                </div>
            </div>
            <div style="display:flex;gap:8px;align-items:center;">
                <span class="is-badge is-badge-info" style="text-transform:capitalize;">{{ str_replace('-', ' ', (string) ($user->role?->name ?? 'User')) }}</span>
                <span class="is-badge {{ $user->status === 'active' ? 'is-badge-success' : 'is-badge-danger' }}">{{ ucfirst((string) $user->status) }}</span>
            </div>
        </div>

        <div class="prof-grid">
            {{-- Left Column: Update Profile & Change Password --}}
            <div style="display:flex;flex-direction:column;gap:1.15rem;">
                <div class="card">
                    <h3 style="margin:0 0 0.85rem 0;">Account Details</h3>
                    <form method="POST" action="{{ route('profile.update') }}">
                        @csrf
                        @method('PUT')
                        <div class="prof-field">
                            <label for="prof-name">Full Name</label>
                            <input type="text" id="prof-name" name="name" value="{{ old('name', $user->name) }}" required maxlength="100">
                        </div>
                        <div class="prof-field">
                            <label for="prof-email">Email Address</label>
                            <input type="email" id="prof-email" value="{{ $user->email }}" readonly>
                        </div>
                        <div class="prof-field">
                            <label for="prof-phone">Phone</label>
                            <input type="text" id="prof-phone" name="phone" value="{{ old('phone', $user->phone) }}" maxlength="20" placeholder="+880...">
                        </div>
                        <button type="submit" class="is-btn is-btn-primary">Save Changes</button>
                    </form>
                </div>

                <div class="card">
                    <h3 style="margin:0 0 0.85rem 0;">Change Password</h3>
                    <form method="POST" action="{{ route('profile.password') }}">
                        @csrf
                        @method('PUT')
                        <div class="prof-field">
                            <label for="current_password">Current Password</label>
                            <input type="password" id="current_password" name="current_password" required>
                        </div>
                        <div class="prof-field">
                            <label for="new_password">New Password (min 8 chars)</label>
                            <input type="password" id="new_password" name="password" required minlength="8">
                        </div>
                        <div class="prof-field">
                            <label for="password_confirmation">Confirm New Password</label>
                            <input type="password" id="password_confirmation" name="password_confirmation" required minlength="8">
                        </div>
                        <button type="submit" class="is-btn is-btn-primary">Update Password</button>
                    </form>
                </div>
            </div>

            {{-- Right Column: Role Access Summary --}}
            <div class="card">
                <h3 style="margin:0 0 0.75rem 0;">Role Access</h3>
                <div style="display:flex;flex-wrap:wrap;gap:6px;">
                    @foreach($navGroups as $grp)
                        @foreach($grp['items'] as $item)
                            <a href="{{ $item['href'] }}" class="is-quick-chip" style="padding:6px 11px;font-size:0.8rem;">
                                {{ $item['label'] }} &rarr;
                            </a>
                        @endforeach
                    @endforeach
                </div>
            </div>
        </div>
    </main>

    @include('partials.footer')
</body>
</html>
