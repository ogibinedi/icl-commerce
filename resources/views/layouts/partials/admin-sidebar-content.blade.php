@php
    $siteBrand = $siteSettings['site_name'] ?? config('app.name', 'ICL Commerce');
@endphp

<div class="d-flex flex-column h-100 gap-3">
    <div class="border-bottom pb-3">
        <a
            href="{{ $adminScope === 'platform' ? route('admin.dashboard') : ($adminSidebarMenus[0]['url'] ?? route('home')) }}"
            class="d-flex align-items-center gap-2 text-decoration-none text-dark min-w-0 mb-2"
        >
            <span class="icl-brand-mark flex-shrink-0" aria-hidden="true">
                <i class="fa-solid {{ $adminScope === 'platform' ? 'fa-shield-halved' : 'fa-store' }}"></i>
            </span>
            <span class="d-flex flex-column min-w-0 lh-sm">
                <span class="fw-bold text-truncate">{{ $siteBrand }}</span>
                <span class="text-secondary text-truncate" style="font-size: 0.72rem;">{{ $adminScopeSubtitle }}</span>
            </span>
        </a>

        <div class="rounded-3 px-2 py-2 border bg-light d-flex align-items-center justify-content-between gap-2">
            <span class="small fw-semibold text-dark text-truncate">{{ $adminScopeTitle }}</span>
            <span class="badge bg-success-subtle text-primary rounded-pill flex-shrink-0">{{ $adminRoleLabel }}</span>
        </div>
    </div>

    <div>
        <div class="icl-admin-section-label">MENU PANEL</div>
        <nav class="d-flex flex-column gap-1" aria-label="Menu Utama Panel Admin">
            @foreach ($adminSidebarMenus as $menuItem)
                <a
                    href="{{ $menuItem['url'] }}"
                    data-admin-menu-key="{{ $menuItem['menu_key'] ?? '' }}"
                    class="icl-dash-nav-item icl-admin-nav-link {{ ! empty($menuItem['is_active_route']) ? 'is-active' : '' }}"
                    @if (! empty($menuItem['open_in_new_tab'])) target="_blank" rel="noopener noreferrer" @endif
                >
                    <span class="d-inline-flex align-items-center gap-2 min-w-0">
                        @if (! empty($menuItem['icon']))
                            <i class="{{ $menuItem['icon'] }} flex-shrink-0" aria-hidden="true"></i>
                        @else
                            <i class="fa-solid fa-circle-dot flex-shrink-0" aria-hidden="true"></i>
                        @endif
                        <span class="text-truncate">{{ $menuItem['label'] }}</span>
                    </span>
                    @if (! empty($menuItem['badge']))
                        <span class="badge rounded-pill bg-danger tabular-nums">{{ $menuItem['badge'] }}</span>
                    @endif
                </a>
            @endforeach
        </nav>
    </div>

    <div class="border-top pt-3">
        <div class="icl-admin-section-label">PINTASAN CEPAT</div>
        <nav class="d-flex flex-column gap-1" aria-label="Pintasan Panel Admin">
            @foreach ($adminShortcuts as $shortcut)
                <a href="{{ $shortcut['url'] }}" class="icl-dash-nav-item">
                    <span class="d-inline-flex align-items-center gap-2 min-w-0">
                        <i class="{{ $shortcut['icon'] }} flex-shrink-0" aria-hidden="true"></i>
                        <span class="text-truncate">{{ $shortcut['label'] }}</span>
                    </span>
                </a>
            @endforeach
        </nav>
    </div>

    <div class="mt-auto border-top pt-3">
        <div class="d-flex align-items-center gap-2 px-2 mb-2 min-w-0">
            @php
                $userName = (string) ($adminUser?->name ?? 'Admin');
                $initials = collect(explode(' ', trim($userName)))
                    ->filter()
                    ->take(2)
                    ->map(static fn (string $part): string => mb_strtoupper(mb_substr($part, 0, 1)))
                    ->implode('') ?: 'AD';
            @endphp
            <span class="icl-dash-avatar" aria-hidden="true">{{ $initials }}</span>
            <div class="min-w-0 lh-sm">
                <div class="small fw-bold text-dark text-truncate">{{ $userName }}</div>
                <div class="text-secondary text-truncate" style="font-size: 0.72rem;">{{ $adminUser?->email ?? '' }}</div>
            </div>
        </div>

        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="btn btn-outline-danger btn-sm rounded-3 w-100 icl-touch-btn fw-semibold">
                <i class="fa-solid fa-right-from-bracket me-2" aria-hidden="true"></i>
                Keluar dari Panel
            </button>
        </form>
    </div>
</div>
