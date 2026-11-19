@extends('layouts.app')

@section('title', 'Akun Saya - '.config('app.name', 'ICL Commerce'))

@section('content')
    @php
        $initials = collect(explode(' ', trim((string) $user->name)))
            ->filter()
            ->take(2)
            ->map(fn (string $part): string => mb_strtoupper(mb_substr($part, 0, 1)))
            ->implode('') ?: 'U';
    @endphp

    <div class="icl-surface-card p-3 p-sm-4 mb-4 d-flex flex-wrap align-items-center justify-content-between gap-3" style="background: linear-gradient(125deg, #ffffff 0%, #eef5ee 100%);">
        <div class="d-flex align-items-center gap-3 min-w-0">
            <div class="rounded-circle bg-primary text-white fw-bold d-inline-flex align-items-center justify-content-center flex-shrink-0" style="width: 56px; height: 56px; font-size: 1.15rem;">
                {{ $initials }}
            </div>
            <div class="min-w-0">
                <h1 class="h5 fw-bold mb-1 text-break">Halo, {{ $user->name }}</h1>
                <div class="small text-secondary d-flex flex-wrap align-items-center gap-2">
                    <span class="text-break">{{ $user->email }}</span>
                    <span>&bull;</span>
                    <span class="badge bg-success-subtle text-primary rounded-pill fw-semibold">
                        {{ $user->is_super_admin ? 'Super Admin' : 'Pengguna' }}
                    </span>
                </div>
            </div>
        </div>

        <div class="d-flex flex-wrap gap-2">
            @if ($user->is_super_admin)
                <a href="{{ route('admin.dashboard') }}" class="btn btn-outline-dark btn-sm rounded-3 px-3 py-2 fw-semibold">
                    <i class="fa-solid fa-shield-halved me-1" aria-hidden="true"></i>
                    Panel Pusat
                </a>
            @endif
            <a href="{{ route('catalog') }}" class="btn btn-primary btn-sm rounded-3 px-3 py-2 fw-semibold">
                <i class="fa-solid fa-bag-shopping me-1" aria-hidden="true"></i>
                Lanjut Belanja
            </a>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-12 col-lg-5">
            <div class="icl-surface-card p-4 h-100">
                <h2 class="h6 fw-bold mb-3 d-flex align-items-center gap-2">
                    <i class="fa-regular fa-id-card text-primary"></i>
                    <span>Profil Akun</span>
                </h2>
                <dl class="row mb-0 small g-2">
                    <dt class="col-12 col-sm-4 text-secondary">Nama</dt>
                    <dd class="col-12 col-sm-8 fw-medium text-dark text-break">{{ $user->name }}</dd>

                    <dt class="col-12 col-sm-4 text-secondary">Email</dt>
                    <dd class="col-12 col-sm-8 text-dark text-break">{{ $user->email }}</dd>

                    <dt class="col-12 col-sm-4 text-secondary">Telepon</dt>
                    <dd class="col-12 col-sm-8 tabular-nums text-dark text-break">{{ $user->phone ?? '-' }}</dd>

                    <dt class="col-12 col-sm-4 text-secondary">Peran Platform</dt>
                    <dd class="col-12 col-sm-8">
                        <span class="badge bg-light border text-dark">
                            {{ $user->is_super_admin ? 'Super Admin' : 'Pengguna' }}
                        </span>
                    </dd>
                </dl>
            </div>
        </div>

        <div class="col-12 col-lg-7">
            <div class="icl-surface-card p-4 h-100">
                <h2 class="h6 fw-bold mb-3 d-flex align-items-center gap-2">
                    <i class="fa-solid fa-store text-primary"></i>
                    <span>Akses Toko</span>
                </h2>
                @if ($user->storeMemberships->isEmpty())
                    <div class="rounded-3 bg-light p-3 small text-secondary">
                        <i class="fa-solid fa-circle-info text-primary me-1"></i>
                        Akun ini terdaftar sebagai pembeli tanpa keanggotaan toko.
                    </div>
                @else
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="small text-secondary">
                                <tr>
                                    <th>Toko</th>
                                    <th>Peran</th>
                                    <th>Status</th>
                                    <th class="text-end">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="small">
                                @foreach ($user->storeMemberships as $membership)
                                    <tr>
                                        <td class="fw-semibold text-dark">{{ $membership->store?->name }}</td>
                                        <td>{{ $membership->role->label() }}</td>
                                        <td>
                                            <span class="badge rounded-pill {{ $membership->is_active ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' }}">
                                                {{ $membership->is_active ? 'Aktif' : 'Nonaktif' }}
                                            </span>
                                        </td>
                                        <td class="text-end">
                                            @if ($membership->is_active && $membership->store)
                                                <div class="d-inline-flex flex-wrap justify-content-end gap-1">
                                                    <a href="{{ route('store.admin.dashboard', $membership->store->slug) }}" class="btn btn-sm btn-primary rounded-3">
                                                        <i class="fa-solid fa-chart-line me-1" aria-hidden="true"></i>
                                                        Dashboard
                                                    </a>
                                                    <a href="{{ route('store.admin.products.index', $membership->store->slug) }}" class="btn btn-sm btn-outline-primary rounded-3">
                                                        <i class="fa-solid fa-sliders me-1" aria-hidden="true"></i>
                                                        Kelola Produk
                                                    </a>
                                                    <a href="{{ route('store.admin.orders.index', $membership->store->slug) }}" class="btn btn-sm btn-outline-secondary rounded-3">
                                                        <i class="fa-solid fa-receipt me-1" aria-hidden="true"></i>
                                                        Pesanan
                                                    </a>
                                                    @if ($membership->role->canManageMembers())
                                                        <a href="{{ route('store.admin.members.index', $membership->store->slug) }}" class="btn btn-sm btn-outline-secondary rounded-3">
                                                            <i class="fa-solid fa-users-gear me-1" aria-hidden="true"></i>
                                                            Tim
                                                        </a>
                                                        <a href="{{ route('store.admin.settings', $membership->store->slug) }}" class="btn btn-sm btn-outline-secondary rounded-3">
                                                            <i class="fa-solid fa-gear me-1" aria-hidden="true"></i>
                                                            Pengaturan
                                                        </a>
                                                    @endif
                                                </div>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>

    <div
        class="mt-4"
        data-vue-component="account-portal"
        data-vue-props="{{ json_encode($accountPortalProps) }}"
    ></div>
@endsection
