@extends('layouts.app')

@section('title', 'Masuk - '.config('app.name', 'ICL Commerce'))

@section('content')
    <div class="row justify-content-center">
        <div class="col-12 col-sm-10 col-md-7 col-lg-5">
            <div class="bg-white border rounded p-4">
                <h1 class="h5 fw-semibold mb-1">Masuk ke Akun</h1>
                <p class="text-secondary small mb-4">Gunakan email dan kata sandi terdaftar.</p>

                <form method="POST" action="{{ route('login.store') }}" novalidate>
                    @csrf

                    <div class="mb-3">
                        <label for="email" class="form-label small fw-medium">Email</label>
                        <input
                            id="email"
                            type="email"
                            name="email"
                            value="{{ old('email') }}"
                            class="form-control @error('email') is-invalid @enderror"
                            required
                            autofocus
                        >
                        @error('email')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="mb-3">
                        <label for="password" class="form-label small fw-medium">Kata Sandi</label>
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

                    <button type="submit" class="btn btn-primary w-100">
                        <i class="fa-solid fa-right-to-bracket me-1"></i>
                        Masuk
                    </button>
                </form>

                <div class="border-top mt-4 pt-3 text-center small text-secondary">
                    Belum punya akun?
                    <a href="{{ route('register') }}" class="text-decoration-none fw-medium">Daftar sekarang</a>
                </div>
            </div>
        </div>
    </div>
@endsection
