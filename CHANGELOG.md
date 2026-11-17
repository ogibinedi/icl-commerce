# Changelog

Semua perubahan penting pada proyek **ICL Commerce** dicatat di dokumen ini. Format mengacu pada [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [Unreleased]

### Added

- **Inisialisasi Proyek & Stack (Fase 1A - `87877d8`):**
  - Kerangka Laravel 13 (`laravel/laravel` `v13.11.0`, `laravel/framework` `v13.42.0`) dengan Laravel Sanctum (`v4.4.0`).
  - Konfigurasi database MariaDB (`icl_commerce`, `icl_commerce_test`) pada `phpunit.xml` (menghilangkan ketergantungan SQLite in-memory) serta suite `tests/Concurrency`.
  - Stack frontend Vite 8 dengan Vue 3.5, Bootstrap 5.3, Font Awesome 7.3.1 (`@fortawesome/fontawesome-free`), dan Sass (menggantikan Tailwind).
  - Rute prefix `/api/v1` (`routes/api.php`, `routes/api_v1.php`) dan endpoint `/api/v1/health`.

- **Fondasi Arsitektur, Domain Enums & Standar API (Fase 1B - `2030d25`):**
  - Pusat konfigurasi bisnis di `config/commerce.php` (TTL checkout, SLA pengemasan/auto-complete, pembagi volumetrik, batas katalog/upload, identitas guest, dan rate limits).
  - PHP Enums terpusat di `app/Enums/` (`OrderStatus` beserta matriks transisi & aturan pelepasan/pengurangan stok, `PaymentStatus`, `PaymentProvider`, `ProductType`, `StoreRole`, `StoreStatus`, `FulfillmentType`, `AttributeInputType`, `ApiErrorCode`).
  - Helper `Money`, `GuestToken`, dan `StoreContext` di `app/Support/`.
  - Domain exceptions (`InsufficientStockException`, `IdempotencyConflictException`, `InvalidStateTransitionException`, `ExternalGatewayException`), `ApiResponse`, dan handler exception global `/api/*` di `bootstrap/app.php`.
  - Delapan interface repository di `app/Repositories/Contracts/` + `RepositoryServiceProvider`, rate limiters di `AppServiceProvider`, serta middleware `ResolveGuestToken`, `ResolveStoreContext`, dan `EnsureStoreMember`.
  - Unit & Feature tests untuk state machine `OrderStatus`, `Money`/`GuestToken`, error JSON standar, dan isolasi middleware toko/tamu.

- **Skema Inti Database, Models, Seeders & Auth Terpadu (Fase 1C - `51e98a9`):**
  - Migrasi lengkap skema inti di `database/migrations/`: `users` (`phone`, `is_super_admin`), `addresses`, `stores`, `store_members`, `categories`, `attributes`, `attribute_options`, `category_attributes`, `products`, `product_attribute_values`, `product_variants`, `variant_option_values`, `product_images`, `inventories` (dengan `CHECK (qty_reserved >= 0 AND qty_reserved <= qty_on_hand)`), `carts`, `cart_items`, `checkouts`, `orders`, `order_items` (`FK RESTRICT`), `payments`, `payment_events` (dedup unik), `shipments`, `order_status_histories`, dan `stock_movements`.
  - 23 Eloquent models dengan `$fillable` eksplisit dan casts terstruktur, `EloquentStoreRepository`, serta `StorePolicy`.
  - Seeder idempoten `StoreAndUserSeeder` dan `CatalogTaxonomySeeder`.
  - `AuthService`, `PhoneNormalizer`, FormRequests (`RegisterRequest`, `LoginRequest`, `UpdateProfileRequest`), `UserResource`, serta endpoint Auth Web (`/login`, `/register`, `/logout`, `/account`) dan REST API (`/api/v1/auth/register`, `/api/v1/auth/login`, `/api/v1/auth/logout`, `/api/v1/me`).
  - Feature tests untuk integritas skema/seeder, `CHECK` constraint MariaDB, `StorePolicy`, Web Auth, dan API Auth (Bearer Token & stateful session).

- **Dokumentasi Awal & CI:**
  - `README.md`, `PROGRESS.md`, `CHANGELOG.md`, dan workflow GitHub Actions `.github/workflows/ci.yml` dengan layanan MariaDB `12.3`, PHP `8.5`, Node `22`, Pint, PHPUnit, audit dependensi, Vite build, dan pemindaian rahasia `gitleaks`.
