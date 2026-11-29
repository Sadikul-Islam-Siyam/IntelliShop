<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>User Management — IntelliShop</title>
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <link rel="stylesheet" href="{{ asset('css/dashboard.css') }}">
    <style>
        .um-modal-backdrop {
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.48);
            backdrop-filter: blur(2px);
            z-index: 1200;
            display: none;
            align-items: center;
            justify-content: center;
            padding: 1rem;
        }
        .um-modal-backdrop.is-open { display: flex; }
        .um-modal {
            width: 100%;
            max-width: 500px;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            box-shadow: 0 20px 50px rgba(15, 23, 42, 0.22);
            overflow: hidden;
        }
        .um-modal-head {
            padding: 1rem 1.2rem;
            border-bottom: 1px solid #e2e8f0;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        .um-modal-body {
            padding: 1.1rem 1.2rem;
        }
        .um-field {
            margin-bottom: 0.78rem;
        }
        .um-field label {
            display: block;
            font-size: 0.75rem;
            font-weight: 600;
            color: #475569;
            margin-bottom: 4px;
        }
        .um-field input,
        .um-field select {
            width: 100%;
            height: 36px;
            border: 1px solid #cbd5e1;
            border-radius: 7px;
            padding: 0 10px;
            font-size: 0.84rem;
            background: #fff;
        }
        .um-row-2 {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0.75rem;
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

        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:0.75rem;margin-bottom:1rem;">
            <div>
                <h1 style="margin:0;">User Management</h1>
            </div>
            <button type="button" id="btn-open-create-user" class="is-btn is-btn-primary">+ Create User</button>
        </div>

        {{-- Async Filter Toolbar --}}
        <div class="card" style="margin-bottom:1.15rem;padding:0.9rem 1.1rem;">
            <form method="GET" action="{{ route('users.index') }}" data-async-form data-async-target="#users-results" style="display:flex;gap:0.75rem;flex-wrap:wrap;align-items:flex-end;">
                <div style="flex:1;min-width:200px;">
                    <label for="search" style="display:block;font-size:0.72rem;font-weight:700;text-transform:uppercase;color:#64748b;margin-bottom:4px;">Search</label>
                    <input type="search" name="search" id="search" value="{{ $filters['search'] ?? '' }}" placeholder="Name, email, or phone..." style="width:100%;">
                </div>
                <div>
                    <label for="role_id" style="display:block;font-size:0.72rem;font-weight:700;text-transform:uppercase;color:#64748b;margin-bottom:4px;">Role</label>
                    <select name="role_id" id="role_id">
                        <option value="">All Roles</option>
                        @foreach($roles as $r)
                            <option value="{{ $r->id }}" @selected(($filters['role_id'] ?? '') == $r->id)>{{ ucwords(str_replace('-', ' ', $r->name)) }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="status" style="display:block;font-size:0.72rem;font-weight:700;text-transform:uppercase;color:#64748b;margin-bottom:4px;">Status</label>
                    <select name="status" id="status">
                        <option value="">All Status</option>
                        <option value="active" @selected(($filters['status'] ?? '') === 'active')>Active</option>
                        <option value="inactive" @selected(($filters['status'] ?? '') === 'inactive')>Inactive</option>
                    </select>
                </div>
                <div>
                    <a href="{{ route('users.index') }}" class="is-btn">Reset</a>
                </div>
            </form>
        </div>

        {{-- Dynamic Users Table --}}
        <div class="card" id="users-results" data-async-target style="padding:0;overflow:hidden;">
            <div class="is-table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>User</th>
                            <th>Role</th>
                            <th>Branch</th>
                            <th>Phone</th>
                            <th>Status</th>
                            <th style="text-align:right;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($users as $u)
                            <tr>
                                <td>
                                    <div style="font-weight:600;color:#0f172a;">{{ $u->name }}</div>
                                    <div style="font-size:0.76rem;color:#64748b;">{{ $u->email }}</div>
                                </td>
                                <td>
                                    <span class="is-badge is-badge-info" style="text-transform:capitalize;">
                                        {{ str_replace('-', ' ', (string) ($u->role?->name ?? 'Unassigned')) }}
                                    </span>
                                </td>
                                <td>{{ $u->branch_id ? ($branchMap[$u->branch_id] ?? 'Branch #' . $u->branch_id) : 'All Branches (HQ)' }}</td>
                                <td style="font-family:var(--is-mono);font-size:0.78rem;">{{ $u->phone ?: '—' }}</td>
                                <td>
                                    <span class="is-badge {{ $u->status === 'active' ? 'is-badge-success' : 'is-badge-danger' }}">
                                        {{ ucfirst((string) $u->status) }}
                                    </span>
                                </td>
                                <td style="text-align:right;white-space:nowrap;">
                                    <button
                                        type="button"
                                        class="is-btn"
                                        style="padding:4px 10px;font-size:0.76rem;"
                                        data-edit-user="{{ json_encode([
                                            'id' => $u->id,
                                            'name' => $u->name,
                                            'email' => $u->email,
                                            'phone' => $u->phone ?? '',
                                            'role_id' => $u->role_id,
                                            'branch_id' => $u->branch_id ?? '',
                                            'status' => $u->status,
                                            'action' => route('users.update', $u->id),
                                        ]) }}"
                                    >
                                        Edit
                                    </button>
                                    @if($u->id !== $user->id)
                                        <form method="POST" action="{{ route('users.toggle-status', $u->id) }}" style="display:inline-block;" data-async-action data-refresh-target="#users-results">
                                            @csrf
                                            <button type="submit" class="is-btn" style="padding:4px 10px;font-size:0.76rem;color:{{ $u->status === 'active' ? '#b91c1c' : '#047857' }};">
                                                {{ $u->status === 'active' ? 'Deactivate' : 'Activate' }}
                                            </button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="is-empty-state">
                                    <div class="is-empty-state-title">No users matched your filters</div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($users->hasPages())
                <div style="padding:0.85rem 1.15rem;border-top:1px solid #e2e8f0;">
                    {{ $users->links() }}
                </div>
            @endif
        </div>
    </main>

    {{-- Create / Edit User Modal --}}
    <div id="um-modal-backdrop" class="um-modal-backdrop" aria-hidden="true">
        <div class="um-modal" role="dialog" aria-modal="true" aria-labelledby="um-modal-title">
            <div class="um-modal-head">
                <h3 id="um-modal-title" style="margin:0;">Create User</h3>
                <button type="button" id="um-modal-close" class="is-drawer-close" aria-label="Close">&times;</button>
            </div>
            <form id="um-user-form" method="POST" action="{{ route('users.store') }}" class="um-modal-body">
                @csrf
                <input type="hidden" name="_method" id="um-method" value="POST">

                <div class="um-row-2">
                    <div class="um-field">
                        <label for="um-name">Full Name</label>
                        <input type="text" id="um-name" name="name" required maxlength="100">
                    </div>
                    <div class="um-field">
                        <label for="um-phone">Phone</label>
                        <input type="text" id="um-phone" name="phone" maxlength="20" placeholder="+880...">
                    </div>
                </div>

                <div class="um-field">
                    <label for="um-email">Email Address</label>
                    <input type="email" id="um-email" name="email" required maxlength="100">
                </div>

                <div class="um-field">
                    <label for="um-password" id="um-password-label">Password (min 8 chars)</label>
                    <input type="password" id="um-password" name="password" minlength="8" required>
                </div>

                <div class="um-row-2">
                    <div class="um-field">
                        <label for="um-role">Role</label>
                        <select id="um-role" name="role_id" required>
                            @foreach($roles as $r)
                                <option value="{{ $r->id }}">{{ ucwords(str_replace('-', ' ', $r->name)) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="um-field">
                        <label for="um-branch">Assigned Branch</label>
                        <select id="um-branch" name="branch_id">
                            <option value="">All Branches (HQ)</option>
                            @foreach($branches as $b)
                                <option value="{{ $b->id }}">{{ $b->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="um-field">
                    <label for="um-status">Status</label>
                    <select id="um-status" name="status" required>
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                    </select>
                </div>

                <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:1rem;">
                    <button type="button" id="um-modal-cancel" class="is-btn">Cancel</button>
                    <button type="submit" id="um-modal-submit" class="is-btn is-btn-primary">Create User</button>
                </div>
            </form>
        </div>
    </div>

    @include('partials.footer')

    <script>
        (function () {
            const backdrop = document.getElementById('um-modal-backdrop');
            const form = document.getElementById('um-user-form');
            const titleEl = document.getElementById('um-modal-title');
            const submitBtn = document.getElementById('um-modal-submit');
            const methodIn = document.getElementById('um-method');
            const nameIn = document.getElementById('um-name');
            const emailIn = document.getElementById('um-email');
            const phoneIn = document.getElementById('um-phone');
            const passIn = document.getElementById('um-password');
            const passLabel = document.getElementById('um-password-label');
            const roleSel = document.getElementById('um-role');
            const branchSel = document.getElementById('um-branch');
            const statusSel = document.getElementById('um-status');

            function openModal() {
                backdrop.classList.add('is-open');
                backdrop.setAttribute('aria-hidden', 'false');
                nameIn.focus();
            }

            function closeModal() {
                backdrop.classList.remove('is-open');
                backdrop.setAttribute('aria-hidden', 'true');
            }

            document.getElementById('btn-open-create-user')?.addEventListener('click', () => {
                titleEl.textContent = 'Create New User';
                submitBtn.textContent = 'Create User';
                form.action = "{{ route('users.store') }}";
                methodIn.value = 'POST';
                nameIn.value = '';
                emailIn.value = '';
                phoneIn.value = '';
                passIn.value = '';
                passIn.required = true;
                passLabel.textContent = 'Password (min 8 chars)';
                statusSel.value = 'active';
                openModal();
            });

            document.addEventListener('click', (e) => {
                const editBtn = e.target.closest('[data-edit-user]');
                if (!editBtn) return;
                const u = JSON.parse(editBtn.getAttribute('data-edit-user'));
                titleEl.textContent = `Edit User: ${u.name}`;
                submitBtn.textContent = 'Save Changes';
                form.action = u.action;
                methodIn.value = 'PUT';
                nameIn.value = u.name || '';
                emailIn.value = u.email || '';
                phoneIn.value = u.phone || '';
                passIn.value = '';
                passIn.required = false;
                passLabel.textContent = 'New Password (leave blank to keep current)';
                if (u.role_id) roleSel.value = String(u.role_id);
                branchSel.value = u.branch_id ? String(u.branch_id) : '';
                statusSel.value = u.status || 'active';
                openModal();
            });

            document.getElementById('um-modal-close')?.addEventListener('click', closeModal);
            document.getElementById('um-modal-cancel')?.addEventListener('click', closeModal);
            backdrop?.addEventListener('click', (e) => { if (e.target === backdrop) closeModal(); });
            document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && backdrop.classList.contains('is-open')) closeModal(); });
        })();
    </script>
</body>
</html>
