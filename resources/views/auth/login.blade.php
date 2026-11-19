@extends('layouts.app')

@section('title', 'Masuk - '.config('app.name', 'ICL Commerce'))

@section('content')
    <div class="row justify-content-center py-2 py-md-4">
        <div class="col-12 col-lg-9 col-xl-8">
            <div class="icl-auth-shell">
                <div class="row g-0">
                    <div class="col-12 col-md-5 icl-auth-aside p-3 p-sm-4 p-lg-5 d-flex flex-column justify-content-between">
                        <div>
                            <span class="badge bg-white text-primary rounded-pill px-3 py-1 mb-3 fw-semibold">
                                <i class="fa-solid fa-leaf me-1"></i>ICL Commerce
                            </span>
                            <h1 class="h4 fw-bold mb-2">Selamat Datang Kembali</h1>
                            <p class="small opacity-75 mb-4">
                                Masuk untuk melanjutkan belanja, pantau status pesanan, atau kelola etalase toko Anda.
                            </p>
                        </div>

                        <div class="d-flex flex-column gap-2 small opacity-90">
                            <div class="d-flex align-items-center gap-2">
                                <i class="fa-solid fa-circle-check"></i>
                                <span>Kelola alamat &amp; lacak pengiriman</span>
                            </div>
                            <div class="d-flex align-items-center gap-2">
                                <i class="fa-solid fa-circle-check"></i>
                                <span>Stok &amp; varian produk real-time</span>
                            </div>
                            <div class="d-flex align-items-center gap-2">
                                <i class="fa-solid fa-circle-check"></i>
                                <span>Dasbor admin toko terintegrasi</span>
                            </div>
                        </div>
                    </div>

                    <div class="col-12 col-md-7 p-3 p-sm-4 p-lg-5">
                        <h2 class="h5 fw-bold mb-1">Masuk ke Akun</h2>
                        <p class="text-secondary small mb-4">Gunakan email dan kata sandi terdaftar.</p>

                        <form method="POST" action="{{ route('login.store') }}" novalidate>
                            @csrf

                            <div class="mb-3">
                                <label for="email" class="form-label small fw-semibold">Email</label>
                                <input
                                    id="email"
                                    type="email"
                                    name="email"
                                    value="{{ old('email') }}"
                                    class="form-control @error('email') is-invalid @enderror"
                                    placeholder="nama@email.com"
                                    required
                                    autofocus
                                >
                                @error('email')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="mb-3">
                                <label for="password" class="form-label small fw-semibold">Kata Sandi</label>
                                <input
                                    id="password"
                                    type="password"
                                    name="password"
                                    class="form-control @error('password') is-invalid @enderror"
                                    placeholder="Masukkan kata sandi"
                                    required
                                >
                                @error('password')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="form-check mb-4">
                                <input
                                    id="remember"
                                    type="checkbox"
                                    name="remember"
                                    value="1"
                                    class="form-check-input"
                                    @checked(old('remember'))
                                >
                                <label for="remember" class="form-check-label small">Ingat sesi saya</label>
                            </div>

                            <button type="submit" class="btn btn-primary w-100 rounded-3 py-2 fw-semibold">
                                <i class="fa-solid fa-right-to-bracket me-1"></i>
                                Masuk
                            </button>
                        </form>

                        <div class="border-top mt-4 pt-3 text-center small text-secondary">
                            Belum punya akun?
                            <a href="{{ route('register') }}" class="text-decoration-none fw-semibold text-primary">Daftar sekarang</a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
