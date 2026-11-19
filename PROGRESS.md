# Progress & Milestone ICL Commerce

Pelacakan status implementasi per fase pengembangan. Setiap fase hanya ditandai selesai setelah kriteria pengujian dan audit terpenuhi.

## Ringkasan Fase

| Fase | Judul | Status | Catatan |
| --- | --- | --- | --- |
| Fase 1 | Fondasi, Arsitektur, Skema Inti, Auth & CI | **Selesai** | Commit `87877d8`, `2030d25`, `51e98a9`, `085ddf1` |
| Fase 2 | Katalog Dinamis, Media WebP & SEO Storefront | **Selesai** | Commit `612cbac`, `c7293f4` + Storefront SSR & Admin UI |
| Fase 3 | Keranjang, Stok Atomik & Checkout (Gerbang Utama) | **Selesai** | Cart/Checkout API, Cart Merge, Add-on Stock Reservation, 7 Tes Konkurensi MariaDB & UI Full-Width |
| Fase 4 | Pembayaran (Midtrans Snap & Transfer Manual) | **Selesai** | Midtrans Snap + SHA-512 Webhook + Dedup + Transfer Manual Private Disk & Admin Verify |
| Fase 5 | Ongkir & Pengiriman (RajaOngkir Komerce) | Belum dimulai | - |
| Fase 6 | Admin Toko, Audit Trail & Notifikasi Queue | Belum dimulai | - |
| Fase 7 | Pengerasan, Audit Keamanan & Verifikasi Mobile-Ready | Belum dimulai | - |

---

## Detail Progress

### Fase 1 — Fondasi, API Scaffolding & CI (`Selesai`)

- [x] **1A — Inisialisasi Proyek & Stack:** Laravel 13 (`laravel/laravel` `v13.11.0`, `laravel/framework` `v13.42.0`), Laravel Sanctum (`v4.4.0`), koneksi MariaDB (`icl_commerce` & `icl_commerce_test`) + Redis, `phpunit.xml` terkonfigurasi untuk MariaDB + suite `Concurrency`, serta aset Vite (Vue `3.5`, Bootstrap `5.3`, Font Awesome `7.3.1`, Sass).
- [x] **1B — Kerangka Arsitektur & DRY:** `config/commerce.php`, seluruh PHP Enum inti (termasuk state machine `OrderStatus`), `Money`/`GuestToken`/`StoreContext`, `DomainException`, `ApiResponse` + global API exception handler, rate limiters, kontrak 8 repository, dan middleware `ResolveGuestToken`, `ResolveStoreContext`, `EnsureStoreMember`.
- [x] **1C — Skema Database, Seeders & Auth Terpadu:** Migrasi seluruh tabel inti (termasuk `CHECK` constraint pada `inventories` dan `FK RESTRICT` pada `order_items`), 23 Eloquent models dengan `$fillable` eksplisit, `EloquentStoreRepository`, `StorePolicy`, seeder idempoten (`StoreAndUserSeeder`, `CatalogTaxonomySeeder`), serta Auth Web + API `/api/v1/auth/*` & `/api/v1/me`.
- [x] **Dokumentasi Awal & CI:** `README.md`, `PROGRESS.md`, `CHANGELOG.md`, dan workflow GitHub Actions `.github/workflows/ci.yml`.

### Fase 2 — Katalog Dinamis, Media WebP & SEO Storefront (`Selesai`)

- [x] **2A — Admin API & Pipeline Media WebP:** `EloquentProductRepository`, `EloquentInventoryRepository` (query atomik stok), `ProductPolicy`, `EnsureSuperAdmin`, `CategoryTaxonomyService`, `CatalogService`, `WebpImageProcessor` + `ProcessProductImageJob` + `ProductMediaService`, serta API `/api/v1/admin/*` dan `/api/v1/stores/{store}/admin/*`.
- [x] **2B — REST API Publik Katalog:** `PublicCatalogService`, `PublicCatalogFilterRequest`, DTO ringan `PublicProductSummaryResource`, `PublicProductDetailResource` (`variant_axes`, `specifications`, `available_stock`), serta endpoint `/api/v1/categories`, `/api/v1/categories/{slug}/attributes`, `/api/v1/stores/{slug}`, `/api/v1/products`, dan `/api/v1/products/{slug}`.
- [x] **2C — Storefront Blade SSR, Vue 3, SEO & Web Admin Produk:** `StorefrontController`, `SitemapController`, `StoreAdmin\ProductPageController`, komponen `x-product-card`, `ProductDetailWorkbench.vue` (pemilih varian mix-and-match, grup add-on komponen berdiri sendiri, galeri WebP, sticky mobile CTA), `StoreProductManager.vue` (generator kombinasi harga, penambahan opsi atribut custom, builder add-on tertaut stok SKU, upload WebP), meta OpenGraph, Schema.org JSON-LD, `/sitemap.xml`, dan `DemoProductSeeder`.

### Fase 3 — Keranjang, Stok Atomik & Checkout — Gerbang Utama (`Selesai`)

- [x] Keranjang tamu (`X-Guest-Token` / cookie `icl_guest_token`) + user login (Bearer Token & Session) + *cart merge* otomatis saat login/register Web & API (termasuk `configuration_hash`, snapshot & tautan `linked_variant_id` untuk add-on modular di `cart_item_addons` & `order_item_addons`).
- [x] `InventoryRepository` atomik (`reserveStock`, `releaseReservedStock`, `deductShippedStock`, `adjustOnHandStock`) dengan canonical ordering `variant_id ASC` untuk varian utama maupun komponen add-on tertaut.
- [x] `CheckoutService` dengan `Idempotency-Key` + `request_hash` (replay 200 & conflict 409 bebas gap-lock deadlock), pemisahan `checkouts -> orders` per toko, `guest_access_token` sekali tampil, `stock_movements`, `order_status_histories`, `OrderLifecycleService` (`lockForUpdate()`), `ReleaseExpiredReservationsJob`, dan perintah terjadwal `commerce:release-expired-reservations`.
- [x] 7 tes wajib konkurensi paralel multi-proses, idempotency, deadlock, kedaluwarsa, race payment-vs-expiry, dan state transition hijau pada MariaDB (`tests/Concurrency/StockAndCheckoutConcurrencyTest.php`), plus integrasi UI Storefront full-width (`/cart`, `/checkout`, drawer keranjang live, dan PDP).

### Fase 4 — Pembayaran (`Selesai`)

- [x] `PaymentGatewayInterface` + implementasi `MidtransSnapGateway` (`snap_token` + `redirect_url`) dan reuse/retry pembayaran per checkout (`POST /api/v1/checkouts/{code}/payments/midtrans`).
- [x] Webhook Midtrans (`POST /api/v1/webhooks/midtrans`) terverifikasi SHA-512 constant-time, `lockForUpdate()`, dedup `payment_events` (termasuk tes konkurensi paralel), validasi nominal presisi `Money::matchesGatewayAmount()`, serta pengaman late settlement pada pesanan yang sudah kedaluwarsa/dibatalkan.
- [x] Alur Transfer Bank Manual (validasi biner JPG/PNG/WebP/PDF, simpan bukti ke disk private `local`, transisi `PENDING -> AWAITING_VERIFICATION`, daftar/unduh bukti private & verifikasi approve/reject oleh `owner`/`admin` toko, serta integrasi UI pembayaran pada `CheckoutWorkbench.vue`).

### Fase 5 — Ongkir & Pengiriman (`Belum dimulai`)

- [ ] `ShippingGatewayInterface` (RajaOngkir Komerce API) berbasis `stores.origin_destination_code` dengan cache destinasi/tarif & kalkulasi berat aktual vs volumetrik.
- [ ] Input resi admin toko (`PACKED -> SHIPPED` yang memotong `qty_on_hand` & `qty_reserved` secara atomik), pelacakan resi, dan job auto-complete `SHIPPED -> COMPLETED`.

### Fase 6 — Admin Toko, Audit Trail & Notifikasi Queue (`Belum dimulai`)

- [ ] Dashboard pesanan admin toko terisolasi `StorePolicy` & `store_members`.
- [ ] Pengelolaan retur/refund, tampilan riwayat `order_status_histories`, serta email konfirmasi dan pembaruan status lewat queue worker.

### Fase 7 — Pengerasan, Audit Keamanan & Verifikasi Mobile-Ready (`Belum dimulai`)

- [ ] Review manual seluruh kode bagian kritis (stok, checkout, webhook, otorisasi toko).
- [ ] Uji beban/konkurensi ulang, simulasi end-to-end klien mobile dengan Bearer Token, backup/log check, `composer audit`, `npm audit`, dan pemindaian rahasia riwayat git.
