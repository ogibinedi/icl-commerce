@extends('layouts.app')

@section('title', 'Akun Saya - '.config('app.name', 'ICL Commerce'))

@section('content')
    <div class="row g-4">
        <div class="col-12 col-lg-6">
            <div class="bg-white border rounded p-4">
                <h1 class="h5 fw-semibold mb-3">Profil Akun</h1>
                <dl class="row mb-0 small">
                    <dt class="col-4 text-secondary">Nama</dt>
                    <dd class="col-8">{{ $user->name }}</dd>

                    <dt class="col-4 text-secondary">Email</dt>
                    <dd class="col-8">{{ $user->email }}</dd>

                    <dt class="col-4 text-secondary">Telepon</dt>
                    <dd class="col-8 tabular-nums">{{ $user->phone ?? '-' }}</dd>

                    <dt class="col-4 text-secondary">Peran Platform</dt>
                    <dd class="col-8">{{ $user->is_super_admin ? 'Super Admin' : 'Pengguna' }}</dd>
                </dl>
            </div>
        </div>

        <div class="col-12 col-lg-6">
            <div class="bg-white border rounded p-4">
                <h2 class="h5 fw-semibold mb-3">Akses Toko</h2>
                @if ($user->storeMemberships->isEmpty())
                    <p class="text-secondary small mb-0">Akun ini terdaftar sebagai pembeli tanpa keanggotaan toko.</p>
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
                                        <td>{{ $membership->store?->name }}</td>
                                        <td>{{ $membership->role->label() }}</td>
                                        <td>{{ $membership->is_active ? 'Aktif' : 'Nonaktif' }}</td>
                                        <td class="text-end">
                                            @if ($membership->is_active && $membership->store)
                                                <a href="{{ route('store.admin.products.index', $membership->store->slug) }}" class="btn btn-sm btn-outline-primary">
                                                    Kelola Produk
                                                </a>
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
@endsection
