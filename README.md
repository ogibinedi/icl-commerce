# ICL Commerce

Platform e-commerce modular monolith berbasis **Laravel 13**, **MariaDB**, **Redis**, **Blade SSR + Vue 3**, dan **RESTful API `/api/v1`** (Laravel Sanctum). Dirancang untuk ritel Indonesia (mobile-first, stok atomik anti-overselling, fondasi multi-store sejak hari ke-1, dan skema atribut produk dinamis per kategori).

Status repositori: **private (`proprietary`) — Fase 1–7 (fondasi, katalog, checkout atomik, pembayaran, ongkir, portal & RBAC, serta security hardening) telah selesai dan terverifikasi**. Rencana rilis open-source menggunakan lisensi permisif (Apache 2.0 atau MIT) saat publikasi resmi.

---

## Fitur & Prinsip Arsitektur

- **Arsitektur Berlapis Satu Arah:** `Middleware -> FormRequest -> Controller (Web / Api\V1) -> Service -> RepositoryContract -> Model`. Logika bisnis dan transaksi database (`DB::transaction`) terpusat di lapisan `Service`.
- **Unified RESTful API `/api/v1`:** Komponen interaktif Vue di web (cookie session + CSRF) dan aplikasi mobile masa depan (Bearer Token via Laravel Sanctum) memakai kontrak endpoint dan `JsonResource` yang sama.
- **Multi-Store Ready dari Hari Ke-1:** Dukungan `stores`, `store_members`, `UNIQUE(store_id, sku)`, dan pemisahan `checkouts -> orders` per toko (v1 berjalan dengan 1 toko default dari seeder).
- **Katalog Adaptif per Kategori:** Mendukung atribut varian dan spesifikasi dinamis (`categories`, `attributes`, `attribute_options`, `category_attributes`), prinsip minimal 1 varian per produk, serta slot `ProductType` (`physical`, `digital`, `preorder`).
- **Keamanan & Konsistensi Transaksi:** Pagar database `CHECK (qty_reserved >= 0 AND qty_reserved <= qty_on_hand)` pada `inventories`, `FK RESTRICT` pada `order_items`, idempotency key pada `checkouts`, audit log status (`order_status_histories`), serta buku mutasi stok *append-only* (`stock_movements`).
- **Media WebP, Ulasan Terverifikasi & PDP Interaktif:** Manajemen gambar produk WebP ber-UUID (*immutable URL*, replace dengan hapus permanen file lama, anti-orphan worker), ulasan pembeli terverifikasi berbasis pesanan selesai (`COMPLETED`), kalkulator estimasi ongkir langsung di halaman produk, serta rekomendasi produk relevan tanpa duplikasi.
- **Standar UI & Kode:** Bootstrap 5.3 + Font Awesome 7.3.1 (`@fortawesome/fontawesome-free`) lewat Vite; kebijakan nol emoji di seluruh UI, kode, maupun komentar.

---

## Prasyarat Minimum

- **PHP:** 8.3+ (dikembangkan dan diuji pada PHP `8.5.12`/`8.5.13` dan `8.6.0`) dengan ekstensi `pdo_mysql`, `mbstring`, `openssl`, `gd` (dukungan WebP), `sodium`, `bcmath`, `intl`, `zip`, `redis`
- **Composer:** 2.x (diuji pada `2.11.2`)
- **Database:** MariaDB `12.3 LTS` atau `13.0` (InnoDB)
- **Cache / Queue (opsional di lokal):** Redis `7.x+` (diuji pada `8.10.3`)
- **Node.js & npm:** Node `20+` & npm `10+`

---

## Setup Lokal

1. Salin berkas environment dan sesuaikan kredensial database MariaDB serta Redis:

```sh
cp .env.example .env
cp .env.example .env.testing
```

2. Pasang dependensi PHP dan buat `APP_KEY`:

```sh
composer install
php artisan key:generate
```

3. Siapkan database `icl_commerce` dan `icl_commerce_test` (`utf8mb4_unicode_ci`) di MariaDB, lalu jalankan migrasi dan seeder awal:

```sh
php artisan migrate --seed
```

4. Pasang dependensi frontend dan build aset Vite (Bootstrap 5.3, Font Awesome 7.3.1, Vue 3):

```sh
npm install --ignore-scripts
npm run build
```

5. Jalankan server pengembangan lokal (atau `npm run dev` di terminal terpisah):

```sh
php artisan serve
```

### Akun & Data Seeder Lokal

`DatabaseSeeder` bersifat idempoten dan membuat 1 toko default (`toko-utama`), contoh kategori beserta atribut dinamis (`Kaos & Atasan`, `Laptop & Komputer`), serta 5 akun demo lokal per level akses (kata sandi default: `password`):

- **Platform Super Admin:** `superadmin@icl-commerce.local`
- **Pemilik Toko (`toko-utama`, `owner`):** `owner@icl-commerce.local`
- **Admin Toko (`toko-utama`, `admin`):** `admin@icl-commerce.local`
- **Staf Toko (`toko-utama`, `staff`):** `staff@icl-commerce.local`
- **Pembeli Demo:** `pembeli@icl-commerce.local`

*(Hanya untuk lingkungan `local`/`testing`; ganti atau nonaktifkan seeder akun demo sebelum menuju produksi).*

---

## Pengujian & Audit Kualitas

Seluruh tes PHPUnit berjalan langsung terhadap MariaDB (`icl_commerce_test`), bukan SQLite in-memory.

```sh
# Jalankan seluruh test suite (Unit, Feature, Concurrency)
php artisan test

# Cek standar format kode (Laravel Pint)
./vendor/bin/pint --test

# Audit kerentanan dependensi
composer audit
npm audit --omit=dev

# Pindai rahasia pada riwayat git (membutuhkan gitleaks)
gitleaks git --verbose
```

---

## Struktur Ringkas Proyek

```text
app/
├── Enums/                   OrderStatus, PaymentStatus, ProductType, StoreRole, ApiErrorCode
├── Exceptions/              DomainException & error transaksi spesifik
├── Http/
│   ├── Controllers/Web/     Blade SSR controllers
│   ├── Controllers/Api/V1/  RESTful API v1 controllers
│   ├── Middleware/          EnforceIpShield, SecurityHeaders, EnsureActiveUser, ResolveGuestToken, ResolveStoreContext, EnsureStoreMember, EnsureSuperAdmin
│   ├── Requests/            FormRequest validasi Web & API
│   ├── Resources/V1/        JsonResource DTO
│   └── Responses/           ApiResponse helper terstandar
├── Mail/                    Queued Mailables (OrderCreatedMail, OrderPaidMail, OrderShippedMail)
├── Models/                  Eloquent models ($fillable eksplisit)
├── Policies/                Otorisasi kepemilikan & isolasi toko
├── Repositories/            Contracts (interface) & Eloquent implementations
├── Services/                Logika bisnis & transaksi database
└── Support/                 Money, GuestToken, StoreContext, PhoneNormalizer, IpShield, MediaUrl, WebpImageProcessor, SafeUrl, SafeCmsText, StorefrontShowcase
```

Lihat [PROGRESS.md](PROGRESS.md) untuk status milestone dan [CHANGELOG.md](CHANGELOG.md) untuk riwayat perubahan.
