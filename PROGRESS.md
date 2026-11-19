# Progress & Milestone ICL Commerce

Pelacakan status implementasi per fase pengembangan. Setiap fase hanya ditandai selesai setelah kriteria pengujian dan audit terpenuhi.

## Ringkasan Fase

| Fase | Judul | Status | Catatan |
| --- | --- | --- | --- |
| Fase 1 | Fondasi, Arsitektur, Skema Inti, Auth & CI | **Selesai** | Commit `87877d8`, `2030d25`, `51e98a9`, `085ddf1` |
| Fase 2 | Katalog Dinamis, Media WebP & SEO Storefront | **Selesai** | Commit `612cbac`, `c7293f4` + Storefront SSR & Admin UI |
| Fase 3 | Keranjang, Stok Atomik & Checkout (Gerbang Utama) | **Selesai** | Cart/Checkout API, Cart Merge, Add-on Stock Reservation, 7 Tes Konkurensi MariaDB & UI Full-Width |
| Fase 4 | Pembayaran (Midtrans Snap & Transfer Manual) | **Selesai** | Midtrans Snap + SHA-512 Webhook + Dedup + Transfer Manual Private Disk & Admin Verify |
| Fase 5 | Ongkir & Pengiriman (`api.co.id` & RajaOngkir Komerce) | **Selesai** | Driver Default `api.co.id` (Cek Ongkir V2 & Wilayah) + Adapter RajaOngkir + Fulfillment Resi + Auto-Complete |
| Fase 6 | Admin Toko, Customer Portal, RBAC & Notifikasi Queue | **Selesai** | 6A Portal Pelanggan (`/account`, Alamat & Order), 6B Order/Refund/Transfer & Tim Toko, 6C Panel Super Admin (`/admin`) & Email Queue |
| Fase 7 | Pengerasan, Audit Keamanan & Verifikasi Mobile-Ready | **Selesai** | `IpShield` & `EnforceIpShield` DDoS/Hit Shield, `SecurityHeaders` CSP/`no-store`, CORS/Proxy/Host Lock, Escaping SQL `LIKE`, Zero-`innerHTML` & `urlSafety.js`, E2E Mobile Bearer & Cyber Hardening Tests, serta Hardening Transaksional P1–P7 |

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

### Fase 5 — Ongkir & Pengiriman (`Selesai`)

- [x] `ShippingGatewayInterface` dengan adapter default `ApiCoIdGateway` (`api.co.id` lokasi `/courier/v1/locations/*`, Cek Ongkir V2 `/courier/v2/rates`, Wilayah `/regional/indonesia/districts`, tracking `/courier/v1/orders/track/{resi}`, header `x-api-co-id`) dan adapter `RajaOngkirGateway` (swappable via `SHIPPING_GATEWAY`), berbasis `stores.origin_destination_code` dengan Redis/cache TTL hemat kuota & kalkulasi berat aktual vs volumetrik + bobot add-on (`Money::chargeableWeightGrams`), terintegrasi otoritatif di `CheckoutService` dan `CheckoutWorkbench.vue`.
- [x] Fulfillment admin toko (`GET /api/v1/stores/{store}/admin/orders`, `/pack`, `/ship`, `/sync-tracking`) dengan pengurangan stok `qty_on_hand` & `qty_reserved` atomik pada transisi `PACKED -> SHIPPED`, pelacakan resi pembeli (`GET /api/v1/orders/{code}/tracking`), serta `AutoCompleteDeliveredOrdersJob` + command `commerce:auto-complete-orders` terjadwal per jam (`SHIPPED -> COMPLETED`).

### Fase 6 — Admin Toko, Customer Portal, RBAC & Notifikasi Queue (`Selesai`)

- [x] **6A — Portal Pelanggan (`/account`):** Edit profil & ganti kata sandi (`PUT /api/v1/me`, `PUT /api/v1/me/password`), CRUD Buku Alamat (`AddressService`, `/api/v1/me/addresses*` dengan dropdown provinsi/kota/kecamatan & `destination_code`), serta tab Riwayat Pesanan Saya (`AccountPortal.vue` — bayar ulang pending, lacak resi, riwayat status, konfirmasi selesai `POST /api/v1/orders/{code}/complete`).
- [x] **6B — Backoffice Order, Retur/Refund & Tim Toko:** Dashboard pesanan & pengiriman (`/stores/{store}/admin/orders`, `StoreOrderManager.vue`), verifikasi bukti transfer manual dengan blob preview private disk (`owner`/`admin`), alur retur/refund (`POST .../refund`, pelepasan/restok atomik `order_returned_restock` & sinkronisasi status payment multi-store), audit `status_histories`, serta manajemen anggota/staf toko (`/stores/{store}/admin/members`, `StoreMemberService`, `StoreMemberManager.vue`) yang melindungi pemilik aktif terakhir.
- [x] **6C — Panel Super Admin & Notifikasi Email Queue:** Migrasi `users.is_active` + middleware `EnsureActiveUser` (`active.user`), panel `/admin` (`SuperAdminPanel.vue`, manajemen Toko/Cabang `/api/v1/admin/stores*`, Manajemen User & suspend `/api/v1/admin/users*`, Kategori & Atribut Global), serta Mailables antrean `OrderCreatedMail`, `OrderPaidMail`, dan `OrderShippedMail` (`ShouldQueue`, `afterCommit()`).

### Fase 7 — Pengerasan, Audit Keamanan & Verifikasi Mobile-Ready (`Selesai`)

- [x] **Audit Modul Kritis & Pengerasan Middleware/Autentikasi:** Audit manual query inventori atomik (`EloquentInventoryRepository`), kepemilikan `address_id` pada `CheckoutService`, sanitasi re-encode WebP (`WebpImageProcessor`) & validasi biner bukti transfer private disk (`PaymentService`), verifikasi SHA-512 constant-time Midtrans + nominal Rupiah + dedup webhook, serta isolasi tenant/role (`ResolveStoreContext`, `EnsureStoreMember`). Penambahan middleware global `SecurityHeaders` (termasuk `Content-Security-Policy` tanpa `'unsafe-inline'`/`'unsafe-eval'` pada `script-src`, `Cross-Origin-Opener-Policy`, `Cross-Origin-Resource-Policy`, dan `Cache-Control: no-store, private` pada rute sensitif), proteksi DDoS & hit-attack via `IpShield` + `EnforceIpShield` (CIDR blocklist, ban sementara otomatis akibat pelanggaran rate-limit/webhook/brute-force login, pembatasan CIDR webhook Midtrans, multi-layer rate limit user+IP burst cap, rate-limit rute Web `web-public`/`web-search`, cache `/sitemap.xml`, `TrustProxies`/`TrustHosts`, CORS origin eksplisit tanpa `*`), escaping wildcard `LIKE` & validasi tipe di katalog/shipping/webhook, penghapusan sink `innerHTML` di `storefrontUi.js` + guard protokol URL `urlSafety.js` lintas komponen Vue, penjagaan `is_active` pada `ResolveGuestToken`, pencabutan token perangkat lain saat ganti kata sandi di `AuthService::updatePassword()`, dan pembatasan `throttle:auth` pada `PUT /api/v1/me/password`.
- [x] **Verifikasi End-to-End Klien Mobile, Cyber Hardening, Audit Dependensi & Secret Scan:** Penambahan `tests/Feature/Api/V1/MobileClientEndToEndTest.php` (alur penuh Bearer Token + hardening) dan `tests/Feature/Api/V1/CyberSecurityHardeningTest.php` (CIDR IP blocklist, auto-ban strike hit/webhook/login, anti-spoofing proxy, anti-LIKE DoS/SQLi, validasi input shipping/admin/webhook, strict CSP/CORS/`no-store`, XSS escaping HTML & JSON-LD, cache `/sitemap.xml`), verifikasi 8 tes konkurensi paralel MariaDB (`tests/Concurrency/StockAndCheckoutConcurrencyTest.php`), serta kelulusan `composer audit`, `npm audit --omit=dev`, `npm run build`, `./vendor/bin/pint --test`, dan pemindaian rahasia riwayat git.
- [x] **Hardening Transaksional & Konkurensi Lanjutan (P1–P7):**
  - **P1:** Sweep kedaluwarsa `AWAITING_VERIFICATION` melampaui masa tenggang (`commerce.checkout.manual_proof_grace_hours`) pada `OrderRepositoryContract::findTimedOutVerificationOrderIds()` & `OrderLifecycleService::cancelTimedOutVerificationOrder()` yang dipicu oleh `OrderLifecycleService::releaseExpiredOrders()`.
  - **P2:** Nol panggilan gateway eksternal di dalam `DB::transaction`; drift berat/missing pre-quote di `CheckoutService::checkout()` menggagalkan transaksi dengan `ShippingQuoteChangedException` (`409`).
  - **P3:** Kolom `needs_review` & `review_reason` pada `payments`, penanganan mixed-order late settlement pada `PaymentService::handleMidtransWebhook()`, filter `?needs_review`, serta endpoint `GET /api/v1/admin/payments` dan `GET /api/v1/stores/{store}/admin/payments`.
  - **P4:** Penyatuan urutan kunci kanonis (`checkouts -> orders ASC -> payments ASC -> inventories ASC`) di `PaymentService` dan `OrderLifecycleService`.
  - **P5 & P6:** Penjagaan seeder demo `StoreAndUserSeeder` untuk non-`local`/`testing`, serta pembaruan `.env.example` (`CACHE_STORE=database` dan dokumentasi proxy/CGNAT).
  - **P7:** Penghapusan anti-pattern `expireIfStillPending()` di dalam transaksi rollback pada `PaymentService::uploadManualProof()`.
  - **Verifikasi:** Penambahan `tests/Feature/Api/V1/HardeningImprovementsTest.php` dan perluasan `tests/Concurrency/StockAndCheckoutConcurrencyTest.php` (11 tes konkurensi paralel OS worker MariaDB).
- [x] **Keputusan Arsitektural P8 (P8.1–P8.3):**
  - **P8.1 (Idempotency Per Aktor):** Migrasi `2026_11_19_121020_add_actor_scope_to_checkouts_table.php` (`actor_scope` dengan indeks unik komposit `checkouts_actor_scope_idempotency_key_unique`), `Checkout::resolveActorScope()`, serta pembaruan `CheckoutRepositoryContract`/`EloquentCheckoutRepository` dan `CheckoutService` sehingga kunci idempotency terisolasi per aktor (`user:{id}` / `guest:{hash}`).
  - **P8.2 (CORP `same-origin`):** Diputuskan mempertahankan `Cross-Origin-Resource-Policy: same-origin` pada `SecurityHeaders` (aset tetap disajikan lewat origin yang sama).
  - **P8.3 (Pemisahan Strike `IpShield` 429 Ramah CGNAT):** Penambahan `IpShield::recordRateLimitStrike()` + klasifikasi rute di `bootstrap/app.php` dan `config/commerce.php` (`rate_limit_public_weight = 1`, `rate_limit_auth_webhook_weight = 2`); error `429` user terautentikasi pada rute non-auth/non-webhook tidak memicu ban IP CGNAT kolektif, sedangkan rute auth/password/webhook tetap ketat.
- [x] **Perbaikan Temuan Audit Storefront, Atomicity & Hygiene Lanjutan:**
  - Penghapusan data fiktif storefront di `StorefrontShowcase`, `product-card.blade.php`, `hero-carousel.blade.php`, `landing-sections.blade.php`, `landing-footer-sections.blade.php`, `layouts/app.blade.php`, `auth/login.blade.php`, `auth/register.blade.php`, dan `storefrontUi.js` (hilangkan rating/ulasan/diskon/harga coret pseudo-random, kode promo `WELCOME20`/`TECHDEAL`, testimoni `'Pembeli Terverifikasi'`, serta timer countdown statis).
  - Perubahan penghitung strike `IpShield::recordStrike()` menjadi atomik (`Cache::add()` + `Cache::increment()`).
  - Pengetatan `Checkout::resolveActorScope()` (melempar `InvalidArgumentException` tanpa fallback `guest:anonymous`) dan `guestToken.js` (wajibkan CSPRNG `window.crypto`).
  - Penghapusan fallback query string `?access_token` dan duplikasi controller ke `GuestToken::accessTokenFromRequest()` (hanya header `X-Guest-Access-Token`), pengaman `RuntimeException` pada `down()` migrasi P8.1, komentar peringatan `APP_DEBUG` di `.env.example`, serta penyelarasan struktur folder di `README.md`.
- [x] **Dummy Role Lengkap, Halaman Cek Pesanan Tamu & Fitur Wishlist Penuh:**
  - Penambahan akun dummy level `StoreRole::ADMIN` (`admin@icl-commerce.local`) dan `StoreRole::STAFF` (`staff@icl-commerce.local`) pada `StoreAndUserSeeder` (di bawah penjagaan environment `local`/`testing`).
  - Penambahan halaman Web publik `/cek-pesanan` (`CheckoutPageController::guestLookup`, komponen Vue `GuestOrderLookup.vue`) + tautan dari header/footer/struk checkout untuk mengecek `CHK-*`/`ORD-*` tamu via cookie `X-Guest-Token` atau header `X-Guest-Access-Token`, bayar ulang Midtrans/Transfer Manual, batal pending, konfirmasi selesai, dan lacak resi kurir.
  - Implementasi fitur & halaman `/wishlist` (`create_wishlist_items_table`, `WishlistItem`, `WishlistService`, `WishlistProductResource`, `WishlistController`, endpoint `/api/v1/wishlist*`, merge wishlist tamu otomatis saat login/register Web & API, badge live `[data-wishlist-count]` di header, sinkronisasi `storefrontUi.js`, serta `WishlistWorkbench.vue`).
- [x] **Panel Dashboard Analitik Toko & Super Admin (Tema Hijau ICL Commerce):**
  - Penambahan `DashboardAnalyticsService` dengan metrik real-time berbasis agregasi SQL (KPI pendapatan/pesanan/pelanggan/AOV beserta delta periode & mini sparkline SVG, grafik area pendapatan harian/mingguan, donat ringkasan status pesanan, alur pemenuhan, komposisi kategori, produk terlaris, pesanan terbaru, dan antrean operasional yang disaring sesuai hak akses pembayaran per level peran).
  - Penambahan endpoint `GET /api/v1/stores/{store}/admin/dashboard` (`StoreAdmin\DashboardController`) dan `GET /api/v1/admin/dashboard` (`Admin\DashboardController`), serta halaman Web `GET /stores/{store}/admin` (`DashboardPageController`, `store-admin/dashboard.blade.php`, `StoreDashboardPanel.vue`).
  - Pembaruan `SuperAdminPanel.vue` dengan `AnalyticsDashboardView.vue` sebagai tab `Ringkasan` utama serta tab `Pembayaran` untuk audit `needs_review` late settlement (`/api/v1/admin/payments`).
- [x] **Pemisahan UI Panel Admin, CMS Halaman/Situs, Pengaturan Toko & Menu Dinamis:**
  - Pemisahan penuh kerangka backoffice [layouts/admin.blade.php](resources/views/layouts/admin.blade.php) (+ `layouts/partials/admin-sidebar-content.blade.php`) dari storefront pembeli (`layouts/app.blade.php`), sehingga seluruh rute `/admin*` dan `/stores/{store}/admin*` memakai sidebar persisten desktop & drawer mobile terfilter per peran (`super_admin`, `owner`, `admin`, `staff`) tanpa elemen belanja/newsletter.
  - Penambahan skema & fitur CMS (`site_settings`, `cms_pages`, `navigation_menus`, kolom profil/banner `stores`), `SiteConfigService` (cache + invalidasi + *hard role ceiling* & validasi `SafeUrl`/`SafeCmsText`), `SiteConfigSeeder`, `AdminLayoutComposer`, dan `StorefrontNavigationComposer`.
  - Penambahan halaman publik `/pages/{slug}` (`CmsPageController`, `storefront/page.blade.php`, integrasi `/sitemap.xml`), manajemen CMS & menu dinamis Super Admin (`/admin/cms`, `SuperAdminCmsManager.vue`, `/api/v1/admin/cms/*`), pengaturan profil & banner etalase toko khusus Owner (`/stores/{store}/admin/settings`, `StoreSettingsManager.vue`, `/api/v1/stores/{store}/admin/settings`), serta pengujian lengkap `DashboardAnalyticsTest` dan `CmsAndAdminLayoutTest`.
