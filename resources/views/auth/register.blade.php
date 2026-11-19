@extends('layouts.app')

@section('title', 'Daftar Akun - '.config('app.name', 'ICL Commerce'))

@section('content')
    <div class="row justify-content-center py-2 py-md-4">
        <div class="col-12 col-lg-10 col-xl-9">
            <div class="icl-auth-shell">
                <div class="row g-0">
                    <div class="col-12 col-md-5 icl-auth-aside p-3 p-sm-4 p-lg-5 d-flex flex-column justify-content-between">
                        <div>
                            <span class="badge bg-white text-primary rounded-pill px-3 py-1 mb-3 fw-semibold">
                                <i class="fa-solid fa-user-plus me-1"></i>Member Baru
                            </span>
                            <h1 class="h4 fw-bold mb-2">Gabung di {{ config('app.name', 'ICL Commerce') }}</h1>
                            <p class="small opacity-75 mb-4">
                                Buat satu akun untuk menikmati belanja produk pilihan, pengiriman terukur, dan pengelolaan toko yang rapi.
                            </p>
                        </div>

                        <div class="bg-white bg-opacity-10 rounded-3 p-3 small">
                            <div class="fw-semibold mb-1">
                                <i class="fa-solid fa-shield-halved me-1"></i>Keuntungan Akun Member
                            </div>
                            <div class="opacity-90">Simpan buku alamat, pantau status pembayaran, dan lacak resi kurir lebih cepat.</div>
                        </div>
                    </div>

                    <div class="col-12 col-md-7 p-3 p-sm-4 p-lg-5">
                        <h2 class="h5 fw-bold mb-1">Buat Akun Baru</h2>
                        <p class="text-secondary small mb-4">Lengkapi data untuk mulai berbelanja atau mengelola toko.</p>

                        <form method="POST" action="{{ route('register.store') }}" novalidate>
                            @csrf

                            <div class="mb-3">
                                <label for="name" class="form-label small fw-semibold">Nama Lengkap</label>
                                <input
                                    id="name"
                                    type="text"
                                    name="name"
                                    value="{{ old('name') }}"
                                    class="form-control @error('name') is-invalid @enderror"
                                    required
                                    autofocus
                                >
                                @error('name')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="mb-3">
                                <label for="email" class="form-label small fw-semibold">Email</label>
                                <input
                                    id="email"
                                    type="email"
                                    name="email"
                                    value="{{ old('email') }}"
                                    class="form-control @error('email') is-invalid @enderror"
                                    required
                                >
                                @error('email')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="mb-3">
                                <label for="phone" class="form-label small fw-semibold">Nomor WhatsApp / HP</label>
                                <input
                                    id="phone"
                                    type="tel"
                                    name="phone"
                                    value="{{ old('phone') }}"
                                    placeholder="081234567890"
                                    class="form-control tabular-nums @error('phone') is-invalid @enderror"
                                >
                                @error('phone')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="row g-2 mb-4">
                                <div class="col-12 col-sm-6">
                                    <label for="password" class="form-label small fw-semibold">Kata Sandi</label>
                                    <input
                                        id="password"
                                        type="password"
                                        name="password"
                                        class="form-control @error('password') is-invalid @enderror"
                                        required
                                    >
                                    @error('password')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>

                                <div class="col-12 col-sm-6">
                                    <label for="password_confirmation" class="form-label small fw-semibold">Konfirmasi Sandi</label>
                                    <input
                                        id="password_confirmation"
                                        type="password"
                                        name="password_confirmation"
                                        class="form-control"
                                        required
                                    >
                                </div>
                            </div>

                            <button type="submit" class="btn btn-primary w-100 rounded-3 py-2 fw-semibold">
                                <i class="fa-solid fa-user-plus me-1"></i>
                                Daftar
                            </button>
                        </form>

                        <div class="border-top mt-4 pt-3 text-center small text-secondary">
                            Sudah punya akun?
                            <a href="{{ route('login') }}" class="text-decoration-none fw-semibold text-primary">Masuk</a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
