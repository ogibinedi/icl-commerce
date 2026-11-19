<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <title>@yield('title', 'Panel Admin - '.($siteSettings['site_name'] ?? config('app.name', 'ICL Commerce')))</title>
        @stack('head')
        @vite(['resources/scss/app.scss', 'resources/js/app.js'])
    </head>
    <body class="icl-admin-body min-vh-100-dvh">
        <div class="icl-admin-app">
            <aside class="icl-admin-sidebar d-none d-lg-flex" aria-label="Sidebar Panel Admin">
                @include('layouts.partials.admin-sidebar-content')
            </aside>

            <div
                class="offcanvas offcanvas-start icl-admin-drawer d-lg-none"
                tabindex="-1"
                id="adminSidebarDrawer"
                aria-labelledby="adminSidebarDrawerLabel"
            >
                <div class="offcanvas-header border-bottom">
                    <h2 class="offcanvas-title h6 fw-bold mb-0" id="adminSidebarDrawerLabel">Navigasi Panel</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Tutup menu"></button>
                </div>
                <div class="offcanvas-body d-flex flex-column">
                    @include('layouts.partials.admin-sidebar-content')
                </div>
            </div>

            <div class="icl-admin-main">
                <header class="icl-admin-topbar">
                    <div class="d-flex align-items-center gap-2 min-w-0">
                        <button
                            type="button"
                            class="btn btn-outline-secondary btn-sm rounded-3 d-lg-none icl-touch-btn px-3"
                            data-bs-toggle="offcanvas"
                            data-bs-target="#adminSidebarDrawer"
                            aria-controls="adminSidebarDrawer"
                            aria-label="Buka menu navigasi panel"
                        >
                            <i class="fa-solid fa-bars me-2" aria-hidden="true"></i>
                            <span class="fw-semibold">Menu</span>
                        </button>

                        <div class="min-w-0 lh-sm">
                            <div class="fw-bold text-dark text-truncate">@yield('page_heading', $adminScopeTitle)</div>
                            <div class="text-secondary text-truncate" style="font-size: 0.74rem;">
                                {{ $adminScopeTitle }} &bull; {{ $adminRoleLabel }}
                            </div>
                        </div>
                    </div>

                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <a href="{{ $adminPublicUrl }}" class="btn btn-sm btn-outline-primary rounded-3 px-3 icl-admin-top-btn fw-semibold">
                            <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i>
                            <span>{{ $adminPublicLabel }}</span>
                        </a>
                    </div>
                </header>

                <main class="icl-admin-content flex-grow-1">
                    @yield('content')
                </main>

                <footer class="icl-admin-footer d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <span>&copy; {{ date('Y') }} {{ $siteSettings['site_name'] ?? config('app.name', 'ICL Commerce') }} &bull; Backoffice Operasional</span>
                    <span>UI Panel Admin Terpisah dari Etalase Pembeli</span>
                </footer>
            </div>
        </div>

        <script>
            document.addEventListener('DOMContentLoaded', () => {
                const links = document.querySelectorAll('.icl-admin-nav-link[data-admin-menu-key]');
                const panelMount = document.querySelector('[data-vue-component="super-admin-panel"]');

                const syncActiveMenu = (activeKey) => {
                    links.forEach((el) => {
                        el.classList.toggle('is-active', el.dataset.adminMenuKey === activeKey);
                    });
                };

                window.addEventListener('icl:admin-tab-changed', (event) => {
                    if (event.detail && typeof event.detail.tab === 'string') {
                        syncActiveMenu(event.detail.tab);
                    }
                });

                if (!panelMount) {
                    return;
                }

                const spaKeys = new Set(['overview', 'stores', 'users', 'taxonomy', 'payments']);
                links.forEach((link) => {
                    const key = link.dataset.adminMenuKey || '';
                    if (!spaKeys.has(key)) {
                        return;
                    }

                    link.addEventListener('click', (event) => {
                        event.preventDefault();
                        syncActiveMenu(key);

                        const targetUrl = new URL(link.href, window.location.origin);
                        window.history.replaceState({}, '', targetUrl.pathname + targetUrl.search);
                        window.dispatchEvent(new CustomEvent('icl:admin-select-tab', { detail: { tab: key } }));

                        const drawerEl = document.getElementById('adminSidebarDrawer');
                        if (drawerEl && window.bootstrap && window.bootstrap.Offcanvas) {
                            const instance = window.bootstrap.Offcanvas.getInstance(drawerEl);
                            if (instance) {
                                instance.hide();
                            }
                        }
                    });
                });
            });
        </script>
    </body>
</html>
