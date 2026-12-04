@php
    $navUser = $user ?? auth()->user();
    $navGroups = \App\Support\NavigationBuilder::sidebarGroups($navUser);
    $topNav = \App\Support\NavigationBuilder::topNavigation($navUser);
    $breadcrumbs = \App\Support\NavigationBuilder::breadcrumbs($navUser);
    $dashboardHref = \App\Support\NavigationBuilder::dashboardUrl($navUser);
    $userInitial = strtoupper(substr((string) ($navUser->name ?? 'U'), 0, 1));
@endphp

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=JetBrains+Mono:wght@500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="{{ asset('css/intellishop-ui.css') }}">

<div id="is-progress-bar" class="is-progress-bar" aria-hidden="true"></div>
<div id="is-sidebar-backdrop" class="is-sidebar-backdrop" aria-hidden="true"></div>

<div class="is-shell">
    {{-- InvenTree-style Slide-Out Navigation Drawer (opened by clicking the top-left Logo) --}}
    <aside id="is-sidebar" class="is-sidebar" aria-label="Primary Navigation">
        <div class="is-sidebar-brand">
            <a href="{{ $dashboardHref }}" style="display:flex;align-items:center;gap:0.65rem;text-decoration:none;color:inherit;">
                <span class="is-sidebar-logo-box">
                    <img src="{{ asset('images/logo.jpg') }}" alt="IntelliShop" class="is-sidebar-logo">
                </span>
                <span class="is-sidebar-title">IntelliShop</span>
            </a>
            <button type="button" id="is-sidebar-close" class="is-drawer-close" aria-label="Close navigation">&times;</button>
        </div>

        <nav class="is-sidebar-scroll">
            @foreach($navGroups as $group)
                <div class="is-nav-group">
                    <div class="is-nav-group-label">{{ $group['group'] }}</div>
                    @foreach($group['items'] as $item)
                        <a
                            href="{{ $item['href'] }}"
                            class="is-nav-link {{ $item['active'] ? 'is-active' : '' }}"
                            @if($item['active']) aria-current="page" @endif
                        >
                            @switch($item['icon'])
                                @case('grid')
                                    <svg class="is-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg>
                                    @break
                                @case('building')
                                    <svg class="is-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 21h18"/><path d="M5 21V7l8-4v18"/><path d="M19 21V11l-6-4"/></svg>
                                    @break
                                @case('users')
                                    <svg class="is-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                                    @break
                                @case('tag')
                                    <svg class="is-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/></svg>
                                    @break
                                @case('truck')
                                    <svg class="is-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="3" width="15" height="13"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>
                                    @break
                                @case('award')
                                    <svg class="is-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="8" r="7"/><polyline points="8.21 13.89 7 23 12 20 17 23 15.79 13.88"/></svg>
                                    @break
                                @case('trending')
                                    <svg class="is-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="23 6 13.5 15.5 8.5 10.5 1 18"/><polyline points="17 6 23 6 23 12"/></svg>
                                    @break
                                @case('alert')
                                    <svg class="is-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                                    @break
                                @case('refresh')
                                    <svg class="is-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="23 4 23 10 17 10"/><polyline points="1 20 1 14 7 14"/><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"/></svg>
                                    @break
                                @case('layers')
                                    <svg class="is-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="12 2 2 7 12 12 22 7 12 2"/><polyline points="2 17 12 22 22 17"/><polyline points="2 12 12 17 22 12"/></svg>
                                    @break
                                @case('bar-chart')
                                    <svg class="is-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>
                                    @break
                                @case('sparkles')
                                    <svg class="is-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>
                                    @break
                                @case('activity')
                                    <svg class="is-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
                                    @break
                                @case('shopping-bag')
                                    <svg class="is-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>
                                    @break
                                @case('search')
                                    <svg class="is-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                                    @break
                                @case('shield')
                                    <svg class="is-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                                    @break
                                @case('sliders')
                                    <svg class="is-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="4" y1="21" x2="4" y2="14"/><line x1="4" y1="10" x2="4" y2="3"/><line x1="12" y1="21" x2="12" y2="12"/><line x1="12" y1="8" x2="12" y2="3"/><line x1="20" y1="21" x2="20" y2="16"/><line x1="20" y1="12" x2="20" y2="3"/></svg>
                                    @break
                                @case('clipboard-check')
                                    <svg class="is-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="4" y="4" width="16" height="18" rx="2"/><path d="M9 4.5h6a1.5 1.5 0 0 0-1.5-2h-3A1.5 1.5 0 0 0 9 4.5Z"/><path d="m8 14 2.5 2.5L16 11"/></svg>
                                    @break
                                @case('file-text')
                                    <svg class="is-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
                                    @break
                                @case('package-plus')
                                    <svg class="is-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 16h6"/><path d="M19 13v6"/><path d="M21 10V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l2-1.14"/><path d="m7.5 4.27 9 5.15"/><polyline points="3.29 7 12 12 20.71 7"/><line x1="12" y1="22" x2="12" y2="12"/></svg>
                                    @break
                                @default
                                    <svg class="is-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="4"/></svg>
                            @endswitch
                            <span>{{ $item['label'] }}</span>
                        </a>
                    @endforeach
                </div>
            @endforeach
        </nav>

        <div class="is-sidebar-footer">
            <span>{{ $navUser?->role?->name ?? 'User' }}</span>
            <span style="color: #34d399; font-weight: 600;">&bull; Online</span>
        </div>
    </aside>

    <div class="is-main-wrap">
        <header class="is-topbar">
            <div class="is-topbar-left">
                {{-- Logo acts as the InvenTree-style Navigation Drawer trigger --}}
                <button
                    type="button"
                    id="is-menu-toggle"
                    class="is-logo-trigger"
                    title="Open navigation menu (Ctrl+B)"
                    aria-label="Open navigation menu"
                    aria-expanded="false"
                    aria-controls="is-sidebar"
                >
                    <img src="{{ asset('images/logo.jpg') }}" alt="IntelliShop" class="is-topbar-logo">
                    <span class="is-topbar-brand-text">IntelliShop</span>
                </button>

                {{-- InvenTree-style Horizontal Topbar Domain Tabs --}}
                <nav class="is-topnav" aria-label="Main Sections">
                    @foreach($topNav['tabs'] as $tab)
                        <a
                            href="{{ $tab['href'] }}"
                            class="is-topnav-link {{ $tab['active'] ? 'is-active' : '' }}"
                            @if($tab['active']) aria-current="page" @endif
                        >
                            {{ $tab['label'] }}
                        </a>
                    @endforeach
                </nav>
            </div>

            <div class="is-topbar-right">
                <button type="button" id="is-spotlight-trigger" class="is-search-trigger" title="Quick Search (Ctrl+K)">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                    <span>Search...</span>
                    <kbd>Ctrl K</kbd>
                </button>

                <div class="is-user-menu">
                    <button type="button" id="is-user-menu-btn" class="is-user-menu-btn" aria-expanded="false" aria-haspopup="menu" title="{{ $navUser->name ?? 'Account' }}">
                        <span class="is-user-avatar" aria-hidden="true">{{ $userInitial }}</span>
                        <span class="is-user-menu-name">{{ $navUser->name ?? 'User' }}</span>
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="6 9 12 15 18 9"/></svg>
                    </button>
                    <div id="is-user-menu-pop" class="is-user-menu-pop" role="menu">
                        <div class="is-user-menu-head">
                            <div class="is-user-menu-full">{{ $navUser->name ?? 'User' }}</div>
                            <div class="is-user-menu-role">{{ $navUser->role->name ?? 'User' }}</div>
                        </div>
                        <a href="{{ $dashboardHref }}" class="is-user-menu-item" role="menuitem">Dashboard</a>
                        <a href="{{ route('profile.show') }}" class="is-user-menu-item" role="menuitem">My Profile</a>
                        @if($navUser && $navUser->hasRole(['admin', 'super-admin']))
                            <a href="{{ route('users.index') }}" class="is-user-menu-item" role="menuitem">User Management</a>
                            <a href="{{ route('settings.index') }}" class="is-user-menu-item" role="menuitem">System Settings</a>
                        @endif
                        <form action="{{ route('logout') }}" method="POST" style="margin: 0;">
                            @csrf
                            <button type="submit" class="is-user-menu-item is-danger" role="menuitem">Logout</button>
                        </form>
                    </div>
                </div>
            </div>
        </header>

        {{-- Contextual Sub-Navigation Tabs + Compact Breadcrumb Bar --}}
        <div class="is-subbar">
            <div class="is-subnav" aria-label="Section Tabs">
                @foreach($topNav['subnav'] as $sub)
                    <a
                        href="{{ $sub['href'] }}"
                        class="is-subnav-link {{ $sub['active'] ? 'is-active' : '' }}"
                        @if($sub['active']) aria-current="page" @endif
                    >
                        {{ $sub['label'] }}
                    </a>
                @endforeach
            </div>

            <nav class="is-breadcrumbs" aria-label="Breadcrumb">
                @foreach($breadcrumbs as $idx => $crumb)
                    @if($idx > 0)
                        <span class="is-breadcrumb-sep" aria-hidden="true">/</span>
                    @endif
                    @if(!empty($crumb['href']))
                        <a href="{{ $crumb['href'] }}">{{ $crumb['label'] }}</a>
                    @else
                        <span class="{{ $idx === count($breadcrumbs) - 1 ? 'is-breadcrumb-current' : '' }}">{{ $crumb['label'] }}</span>
                    @endif
                @endforeach
            </nav>
        </div>

        <div class="is-page-body">
