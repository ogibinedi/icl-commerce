@props(['store', 'active' => 'products'])

<div class="icl-surface-card p-3 mb-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
    <div class="d-flex flex-wrap align-items-center gap-2 min-w-0">
        <span class="badge bg-success-subtle text-primary rounded-pill px-3 py-2 fw-semibold">
            <i class="fa-solid fa-store me-1" aria-hidden="true"></i>
            {{ $store['name'] }}
        </span>
        <span class="small text-secondary text-uppercase fw-semibold">
            Peran: {{ $store['role'] }}
        </span>
    </div>

    <nav class="d-flex flex-wrap gap-2" aria-label="Menu Admin Toko">
        <a
            href="{{ route('store.admin.products.index', $store['slug']) }}"
            class="btn btn-sm rounded-3 {{ $active === 'products' ? 'btn-primary' : 'btn-outline-secondary' }}"
        >
            <i class="fa-solid fa-boxes-stacked me-1" aria-hidden="true"></i>
            Produk &amp; Stok
        </a>
        <a
            href="{{ route('store.admin.orders.index', $store['slug']) }}"
            class="btn btn-sm rounded-3 {{ $active === 'orders' ? 'btn-primary' : 'btn-outline-secondary' }}"
        >
            <i class="fa-solid fa-receipt me-1" aria-hidden="true"></i>
            Pesanan &amp; Pengiriman
        </a>
        @if (($store['role'] ?? '') === 'owner')
            <a
                href="{{ route('store.admin.members.index', $store['slug']) }}"
                class="btn btn-sm rounded-3 {{ $active === 'members' ? 'btn-primary' : 'btn-outline-secondary' }}"
            >
                <i class="fa-solid fa-users-gear me-1" aria-hidden="true"></i>
                Anggota Toko
            </a>
        @endif
    </nav>
</div>
