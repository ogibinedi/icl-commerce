# Changelog

Semua perubahan penting pada proyek **ICL Commerce** dicatat di dokumen ini. Format mengacu pada [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [Unreleased]

### Added / Changed

- **Manajemen Media WebP (Replace, Anti-Orphan & Placeholder), Ulasan Pembeli Terverifikasi, Upgrade PDP & Perbaikan Cache Serialisasi:**
  - Menambahkan endpoint & logika ganti/update gambar produk (`POST/PATCH /api/v1/stores/{store}/admin/products/{productId}/images/{imageId}`, `UpdateProductImageRequest`, `ProductMediaService::replace()`): membuat berkas WebP ber-UUID baru (URL *immutable* agar browser/CDN tidak menyajikan cache lama), menghapus permanen 3 berkas lama (`orig`/`medium`/`thumb`) setelah transaksi DB commit, serta mendukung pembaruan `is_primary`, `variant_id`, dan `sort_order`.
  - Memperkeras `ProductMediaService::delete()` (lock transaksi + pembersihan jalur derivatif `-medium.webp`/`-thumb.webp`) dan `ProcessProductImageJob` (`expectedOriginalPath` + atomic conditional update) agar tidak menyisakan *orphan file* saat foto dihapus atau diganti di tengah proses queue.
  - Memperbarui galeri foto `StoreProductManager.vue` (pilihan tautan varian, reset input file, *Jadikan Utama*, *Ganti Foto*, dan konfirmasi inline *Hapus Permanen*) serta menambahkan fallback placeholder CSP-safe saat foto kosong atau gagal dimuat di `product-card.blade.php`, `storefrontUi.js`, `ProductDetailWorkbench.vue`, `WishlistWorkbench.vue`, dan `CheckoutWorkbench.vue`.
  - Membangun sistem ulasan pembeli terverifikasi (`create_product_reviews_table`, model `ProductReview`, `ProductReviewService`, `ProductReviewResource`, endpoint publik `GET /api/v1/products/{productId}/reviews`, endpoint akun `/api/v1/me/products/{productId}/review` `GET`/`PUT`/`DELETE` khusus order berstatus `COMPLETED`), serta mengekspos agregat asli `rating_avg` dan `reviews_count` pada katalog, detail produk, dan Schema.org `aggregateRating` (hanya ketika ulasan tersedia).
  - Menambahkan mesin rekomendasi anti-duplikat (`findRecommendedProducts`, `findMoreFromStore`, `GET /api/v1/products/{productId}/recommendations`) dan merombak layout PDP (`ProductDetailWorkbench.vue`, `product-detail.blade.php`, `app.scss`) dengan menghapus sisa teks dummy `4.8 • Ulasan pembeli (Preview)`, galeri `sticky` + salin tautan, kartu profil toko, tab aksesibel ARIA (`Deskripsi`, `Spesifikasi` + dimensi varian, `Ulasan`, `Pengiriman & Kebijakan` dengan kalkulator estimasi ongkir & tautan CMS terpublikasi), strip *Terakhir Anda Lihat* (`localStorage`), serta section SSR *Produk yang Mungkin Anda Suka* dan *Lainnya dari Toko Ini*.
  - Memperbaiki `SiteConfigService::listPublishedPages()` agar men-cache array atribut skalar dan me-rehydrate via `CmsPage::hydrate()` sehingga aman di Redis/file/database cache dengan `'serializable_classes' => false` (menghilangkan `TypeError` `__PHP_Incomplete_Class`), lengkap dengan tes regresi `CmsAndAdminLayoutTest`, `ProductReviewAndRecommendationApiTest`, dan `StoreAdminProductApiTest`.

- **Pemisahan UI Panel Admin, CMS Halaman/Situs, Pengaturan Toko & Menu Dinamis:**
  - Memisahkan layout backoffice (`resources/views/layouts/admin.blade.php` & `admin-sidebar-content.blade.php`) sepenuhnya dari storefront (`resources/views/layouts/app.blade.php`) untuk seluruh halaman `/admin*` dan `/stores/{store}/admin*` dengan sidebar desktop persisten, drawer Offcanvas mobile, dan penghapusan `<x-store-admin-nav>` usang.
  - Menambahkan migrasi `site_settings`, `cms_pages`, `navigation_menus`, dan profil/banner `stores` (`description`, `announcement_text`, `contact_email`), model `SiteSetting`/`CmsPage`/`NavigationMenu`, utilitas `SafeUrl` & `SafeCmsText`, `SiteConfigService`, `SiteConfigSeeder`, serta view composer `AdminLayoutComposer` & `StorefrontNavigationComposer`.
  - Menambahkan halaman statis publik `/pages/{slug}` (`Web\CmsPageController`, `storefront/page.blade.php`, dan integrasi `/sitemap.xml`), panel Super Admin `/admin/cms` (`SuperAdminCmsManager.vue`, endpoint `/api/v1/admin/cms/*`) untuk pengaturan situs, halaman statis, dan menu dinamis storefront/sidebar dengan proteksi *hard role ceiling*, serta halaman & API Pengaturan Profil Toko khusus Owner (`/stores/{store}/admin/settings`, `StoreSettingsManager.vue`, `/api/v1/stores/{store}/admin/settings`).

- **Dashboard Panel Analitik Toko & Super Admin (Tema Hijau):**
  - Menambahkan `DashboardAnalyticsService` untuk menghitung metrik real-time (KPI pendapatan, jumlah order, pelanggan unik lintas tamu/member, AOV, delta perbandingan periode, sparkline SVG, seri grafik pendapatan harian/mingguan, donat breakdown status, pipeline pemenuhan, komposisi kategori, top 5 produk terlaris, pesanan terbaru, dan antrean alert yang difilter berdasarkan peran agar `staff` tidak melihat antrean verifikasi pembayaran/late settlement).
  - Menambahkan endpoint `GET /api/v1/stores/{store}/admin/dashboard` (`StoreAdmin\DashboardController`) dan `GET /api/v1/admin/dashboard` (`Admin\DashboardController`), halaman Web `/stores/{store}/admin` (`StoreAdmin\DashboardPageController`, `dashboard.blade.php`, `StoreDashboardPanel.vue`), komponen bersama `AnalyticsDashboardView.vue`, serta tab `Ringkasan` + `Pembayaran` di `SuperAdminPanel.vue` (dan mengganti tautan 403 non-member toko di Panel Pusat menjadi tautan `Etalase Toko`).

- **Akun Dummy Per Level, Halaman Cek Pesanan Tamu & Fitur Wishlist Penuh:**
  - Menambahkan akun demo `admin@icl-commerce.local` (`StoreRole::ADMIN`) dan `staff@icl-commerce.local` (`StoreRole::STAFF`) pada `StoreAndUserSeeder` (hanya pada env `local`/`testing`) beserta pembaruan `README.md`.
  - Menambahkan halaman `/cek-pesanan` (`CheckoutPageController::guestLookup`, `GuestOrderLookup.vue`) dan tautan navigasi (header, footer, serta struk checkout) agar guest dapat mengecek hasil checkout/order (`CHK-*`/`ORD-*`) memakai sesi `icl_guest_token` maupun header `X-Guest-Access-Token`, melanjutkan pembayaran Midtrans/manual, membatalkan order pending, mengonfirmasi selesai, dan melacak resi.
  - Membangun sistem wishlist terhubung database (`create_wishlist_items_table`, `WishlistItem`, `WishlistService`, `WishlistProductResource`, `WishlistController`, endpoint `/api/v1/wishlist*`), penggabungan otomatis wishlist tamu ke akun saat login/register Web & API, sinkronisasi tombol hati di katalog & PDP lewat `storefrontUi.js`, badge header `[data-wishlist-count]`, dan halaman `/wishlist` (`WishlistWorkbench.vue`) lengkap dengan `Cache-Control: no-store, private`.

- **Perbaikan Temuan Audit Storefront, Atomicity `IpShield` & Security Hygiene:**
  - Menghapus generasi rating/ulasan/diskon/harga coret pseudo-random pada `StorefrontShowcase::productCardMeta()`, kode voucher fiktif (`WELCOME20`, `TECHDEAL`), klaim promo `"50%"`/`"Deal Of The Day"` statis, serta testimoni hardcode `'Pembeli Terverifikasi'` dari seluruh tampilan storefront & halaman auth.
  - Mengubah penghitung strike `IpShield::recordStrike()` menjadi atomik berbasis `Cache::add()` + `Cache::increment()`.
  - Memperketat `Checkout::resolveActorScope()` agar melempar `InvalidArgumentException` bila tidak ada identitas pengguna maupun guest token (menghapus fallback `'guest:anonymous'`), dan menghapus fallback `Math.random()` di `resources/js/lib/guestToken.js`.
  - Menghapus query string `?access_token` di `GuestToken::accessTokenFromRequest()` serta mengonsolidasikan `CheckoutController`, `OrderController`, dan `PaymentController` agar hanya membaca header `X-Guest-Access-Token`.
  - Menambahkan guard duplikasi pada `down()` migrasi P8.1, komentar peringatan produksi `APP_DEBUG` di `.env.example`, dan menyelaraskan struktur folder di `README.md`.

- **Peningkatan Arsitektural Lanjutan (P8.1 & P8.3):**
  - **P8.1 (Idempotency Key Terisolasi Per Aktor):** Menambahkan migrasi `2026_11_19_121020_add_actor_scope_to_checkouts_table.php` yang menambahkan kolom `actor_scope` (termasuk backfill baris lama) dan mengganti indeks unik global `idempotency_key` menjadi unik komposit `(actor_scope, idempotency_key)`, beserta `Checkout::resolveActorScope()` serta pembaruan `CheckoutRepositoryContract`, `EloquentCheckoutRepository`, dan `CheckoutService`.
  - **P8.3 (Pemisahan Strike 429 `IpShield` untuk Jaringan CGNAT):** Menambahkan `IpShield::recordRateLimitStrike()`, bobot konfigurasi `commerce.security.ip_shield.rate_limit_public_weight` (`1`) dan `rate_limit_auth_webhook_weight` (`2`) di `config/commerce.php` & `.env.example`, serta pemisahan penanganan `ThrottleRequestsException` di `bootstrap/app.php` (429 user terautentikasi pada rute non-auth/non-webhook tidak menambah strike ban IP kolektif, bobot publik diturunkan menjadi `1`, sedangkan rute auth/`/api/v1/me/password`/webhook tetap ketat).

- **Hardening Transaksional, Concurrency & Review Late Settlement (P1–P7):**
  - **P1 (`AWAITING_VERIFICATION` Grace Sweep):** Menambahkan `findTimedOutVerificationOrderIds()` pada `OrderRepositoryContract`/`EloquentOrderRepository` dan `OrderLifecycleService::cancelTimedOutVerificationOrder()` yang dirangkai ke `releaseExpiredOrders()` (`ReleaseExpiredReservationsJob` / `commerce:release-expired-reservations`) untuk membatalkan pesanan `AWAITING_VERIFICATION` yang melampaui `commerce.checkout.manual_proof_grace_hours` dan kedaluwarsakan payment `MANUAL_TRANSFER` tersisa bila tidak ada order terbuka.
  - **P2 (Zero External Calls Inside DB Transaction):** Menambahkan `ShippingQuoteChangedException` (`ApiErrorCode::INVALID_STATE_TRANSITION`, HTTP `409`) dan menghapus fallback gateway ongkir di dalam `DB::transaction` pada `CheckoutService::checkout()` saat terjadi drift berat atau ketiadaan pre-quote.
  - **P3 (Late Settlement Review & Admin Visibility):** Menambahkan migrasi `2026_11_19_111922_add_review_columns_to_payments_table.php` (`needs_review`, `review_reason`), mengekspos keduanya pada `Payment` & `PaymentResource`, menangani mixed-order late settlement pada `PaymentService::handleMidtransWebhook()`, serta menambahkan `GET /api/v1/admin/payments`, `GET /api/v1/stores/{store}/admin/payments`, dan filter `?needs_review`.
  - **P4 (Canonical Lock Ordering):** Menyeragamkan urutan penguncian `checkouts -> orders (id ASC) -> payments (id ASC) -> inventories (variant_id ASC)` di `PaymentService` (`initiateMidtransPayment`, `initiateManualTransfer`, `handleMidtransWebhook`, `uploadManualProof`, `verifyManualPayment`) dan `OrderLifecycleService` (`transition`, `refundOrder`, `expireIfStillPending`, `cancelTimedOutVerificationOrder`).
  - **P5 & P6 (Environment Safety & `.env.example`):** Menjaga `StoreAndUserSeeder` agar akun demo hanya dibuat pada environment `local`/`testing` dan memperbarui `.env.example` ke `CACHE_STORE=database` beserta komentar `COMMERCE_TRUSTED_PROXIES` dan `COMMERCE_IP_STRIKE_THRESHOLD`.
  - **P7 (Clean Expiry Rollback):** Menghapus panggilan `expireIfStillPending()` di dalam `DB::transaction` sebelum melempar `InvalidStateTransitionException` pada `PaymentService::uploadManualProof()`.
  - **Verifikasi Tambahan:** Menambahkan `tests/Feature/Api/V1/HardeningImprovementsTest.php` serta skenario worker paralel (`sweep_expired`, `verify_manual_payment`, `upload_manual_proof`, `initiate_midtrans`) pada `tests/Concurrency/worker.php` dan `tests/Concurrency/StockAndCheckoutConcurrencyTest.php` (total 11 tes konkurensi MariaDB).

- **Pengerasan Keamanan, Audit Modul Kritis & Verifikasi Mobile-Ready (Fase 7):**
  - Middleware global `SecurityHeaders` pada `bootstrap/app.php` (`X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy: camera=(), microphone=(), geolocation=()`, `X-Permitted-Cross-Domain-Policies: none`, dan `Strict-Transport-Security` kondisional untuk request HTTPS).
  - Pengetatan middleware `ResolveGuestToken` agar menolak user/token/sesi dengan `is_active = false` (`403 FORBIDDEN`) pada rute `guest.token:required` dan `guest.token:optional` (`/api/v1/cart*`, `/api/v1/checkout`, `/api/v1/orders/*`, `/api/v1/checkouts/*`).
  - Pencabutan otomatis Sanctum personal access tokens perangkat lain saat pengguna mengganti kata sandi di `AuthService::updatePassword()`, serta pembatasan `throttle:auth` pada endpoint `PUT /api/v1/me/password`.
  - Penambahan sistem pertahanan siber menyeluruh (`IpShield`, middleware global `EnforceIpShield`, CIDR blocklist/webhook allowlist, auto-ban IP berbasis strike untuk hit-attack/rate-limit/webhook palsu/brute-force login, `TrustProxies`/`TrustHosts`, multi-layer rate limit user+IP burst + `throttle:web-public`/`web-search`, cache `/sitemap.xml` dengan invalidasi otomatis, konfigurasi ketat `config/cors.php`, serta header `Content-Security-Policy`, `Cross-Origin-Opener-Policy`, `Cross-Origin-Resource-Policy`, dan `Cache-Control: no-store, private` pada rute sensitif).
  - Pengerasan backend & frontend anti SQLi/LIKE-DoS/XSS (`addcslashes` wildcard LIKE dan batas filter dinamis di `EloquentProductRepository`, validasi parameter lokasi di `ShippingController`, validasi filter di `StoreAdmin\ProductController`, validasi tipe payload di `MidtransWebhookController`, penghapusan total `innerHTML` di `resources/js/lib/storefrontUi.js`, sanitasi URL `resources/js/lib/urlSafety.js` pada komponen Vue, serta `tests/Feature/Api/V1/CyberSecurityHardeningTest.php`).
  - Suite end-to-end klien mobile native `tests/Feature/Api/V1/MobileClientEndToEndTest.php` yang menguji alur penuh `Bearer` token dari registrasi, keranjang modular add-on, cek ongkir bertingkat `api.co.id`, isolasi kepemilikan `address_id`, checkout atomik, pembayaran Midtrans Snap + webhook SHA-512, fulfillment toko (`pack`/`ship`), pelacakan resi, konfirmasi `complete`, hingga pencabutan token `logout` serta skenario hardening keamanan.

- **Portal Customer, Backoffice Toko/RBAC, Panel Super Admin & Notifikasi Email Queue (Fase 6A, 6B, 6C):**
  - **6A (Customer Portal):** `AddressService`, `AddressResource`, endpoint `/api/v1/me/password` & `/api/v1/me/addresses*` (CRUD buku alamat + rotasi alamat utama terisolasi pemilik), konfirmasi penerimaan pesanan `POST /api/v1/orders/{code}/complete`, serta komponen `AccountPortal.vue` pada `/account`.
  - **6B (Operasional Toko & RBAC Tim):** `StoreMemberService`, `StoreMemberResource`, endpoint `/api/v1/stores/{store}/admin/members*` (khusus `owner` dengan proteksi pemilik aktif terakhir), pencarian & detail order toko `/orders/{orderId}`, alur retur/refund (`POST .../orders/{orderId}/refund` khusus `owner`/`admin` dengan restok opsional `order_returned_restock`), serta halaman Web & Vue `StoreOrderManager.vue` + `StoreMemberManager.vue`.
  - **6C (Panel Super Admin & Queue Mail):** Migrasi `users.is_active`, middleware `EnsureActiveUser` (`active.user`), `SuperAdminService`, endpoint `/api/v1/admin/stores*` & `/api/v1/admin/users*`, panel Web `/admin` (`SuperAdminPanel.vue`), serta Mailables antrean `OrderCreatedMail`, `OrderPaidMail`, dan `OrderShippedMail` (`ShouldQueue`, `afterCommit()`).

- **Ongkir & Pengiriman (`api.co.id` & RajaOngkir Komerce — Fase 5):**
  - Integrasi `ShippingGatewayInterface` dengan driver default `ApiCoIdGateway` (`api.co.id`: `GET /courier/v1/locations/*` untuk provinsi/kota/kecamatan bertingkat, `GET /regional/indonesia/districts` + fallback `regencies`, `GET /courier/v2/rates`, `GET /courier/v1/orders/track/{resi}`, header `x-api-co-id`) serta `RajaOngkirGateway` yang dapat ditukar melalui `SHIPPING_GATEWAY`, lengkap dengan caching destinasi & cache tarif lintas-kurir hemat kuota serta penanganan `ExternalGatewayException`.
  - Perhitungan berat kirim `chargeableWeightGrams` (maksimum berat aktual vs volumetrik `(P x L x T) / 6000`) termasuk bobot opsi add-on produk, serta integrasi pemilihan kurir per toko ke `CheckoutService` & `CheckoutWorkbench.vue` dengan validasi tarif otoritatif sisi server dan pencatatan `shipments`.
  - Endpoint fulfillment toko untuk `owner`, `admin`, dan `staff` (`/api/v1/stores/{store}/admin/orders`, `/pack`, `/ship`, `/sync-tracking`) beserta pengurangan stok fisik (`qty_on_hand` & `qty_reserved`) secara atomik saat pengiriman `PACKED -> SHIPPED`.
  - Endpoint pelacakan resi pembeli (`GET /api/v1/orders/{code}/tracking`) serta `AutoCompleteDeliveredOrdersJob` dan command terjadwal `commerce:auto-complete-orders` untuk penyelesaian otomatis pesanan `SHIPPED -> COMPLETED` setelah batas hari penerimaan.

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

- **Dokumentasi Awal & CI (`085ddf1`):**
  - `README.md`, `PROGRESS.md`, `CHANGELOG.md`, dan workflow GitHub Actions `.github/workflows/ci.yml` dengan layanan MariaDB `12.3`, PHP `8.5`, Node `22`, Pint, PHPUnit, audit dependensi, Vite build, dan pemindaian rahasia `gitleaks`.

- **Katalog Dinamis, Media WebP & Admin API (Fase 2A - `612cbac`):**
  - `EloquentProductRepository` dan `EloquentInventoryRepository` (termasuk operasi atomik `reserveStock`, `releaseReservedStock`, `deductShippedStock`, dan `adjustOnHandStock` yang melindungi stok ter-reservasi).
  - Middleware `EnsureSuperAdmin` (`super.admin`), `ProductPolicy`, `CategoryTaxonomyService`, dan `CatalogService` untuk validasi spesifikasi & varian produk secara dinamis per kategori serta pencatatan `stock_movements`.
  - `WebpImageProcessor`, `ProductMediaService`, dan `ProcessProductImageJob` untuk sanitasi re-encode gambar dan pembuatan variasi WebP `medium` & `thumb` via queue.
  - Endpoint REST API `/api/v1/admin/*` dan `/api/v1/stores/{store}/admin/*` beserta Unit & Feature tests.

- **REST API Publik Katalog (Fase 2B - `c7293f4`):**
  - `PublicCatalogService`, `PublicCatalogFilterRequest` (whitelist `sort` & batas `per_page`), serta filter hierarki kategori dan atribut dinamis `attrs[...]`.
  - `PublicStoreResource`, `PublicProductSummaryResource`, `PublicProductDetailResource` (`variant_axes`, `specifications`), dan `PublicProductVariantResource` (hanya mengekspos `available_stock` & `in_stock`).
  - Endpoint publik `/api/v1/categories`, `/api/v1/categories/{slug}/attributes`, `/api/v1/stores/{slug}`, `/api/v1/products`, `/api/v1/products/{slug}`, dan `/api/v1/stores/{storeSlug}/products/{productSlug}`.

- **Storefront Blade SSR, SEO & Web Admin Produk (Fase 2C):**
  - Storefront katalog (`/`, `/catalog`, `/stores/{slug}`), halaman detail produk (`/products/{slug}`, `/stores/{storeSlug}/products/{productSlug}`), dan `/sitemap.xml` dengan meta OpenGraph serta Schema.org JSON-LD.
  - Komponen Vue `ProductDetailWorkbench.vue` (galeri sinkron varian, selector varian adaptif, tabel spesifikasi, sticky mobile CTA) dan `StoreProductManager.vue` (form katalog dinamis sesuai kategori, stok, upload WebP).
  - `DemoProductSeeder` idempoten (4 contoh produk lintas kategori beserta gambar WebP) serta Feature tests storefront, SEO, dan otorisasi web admin.

### Changed

- **Standardisasi HTTP Client Frontend dengan Axios:**
  - Memasang `axios` (`^1.21.1`) dan mengonfigurasi [resources/js/lib/apiClient.js](resources/js/lib/apiClient.js) berbasis instance Axios terpusat (`withCredentials`, `withXSRFToken`, interceptor `X-CSRF-TOKEN`, serta normalisasi error `/api/v1` termasuk `error_code` dan `details`) agar konsisten dan mudah di-maintain.
  - Memperbarui [resources/js/app.js](resources/js/app.js) dan seluruh panggilan API di [StoreProductManager.vue](resources/js/components/StoreProductManager.vue) untuk menggunakan `apiClient`.

### Fixed

- **Storefront PDP Variant Selection, Media URL & SEO JSON-LD (`9352300`):**
  - Memperbaiki logika `selectOption()` dan `optionState()` di `ProductDetailWorkbench.vue` agar matriks varian sparse tidak kembali ke varian pertama saat memilih kombinasi ukuran/warna yang belum tersedia berpasangan.
  - Memperbaiki serialisasi `PublicProductDetailResource` di `StorefrontController::renderProductDetail()` sehingga `og:image` dan `image` Schema.org JSON-LD tidak bernilai `null`.
  - Menambahkan `App\Support\MediaUrl` untuk menghasilkan URL `/storage/...` mengikuti host HTTP aktif pada driver disk lokal `public` dan membedakan harga varian contoh di `DemoProductSeeder`.
- **Responsivitas Mobile & Pencegahan Tabrakan Teks Lintas Halaman:**
  - Memperbaiki layout `Ringkasan Pesanan`, baris item keranjang, kartu resi pesanan, dan chip add-on pada `CheckoutWorkbench.vue` agar bebas tabrakan dan horizontal overflow di layar sempit (`overflow-x: clip`, `.icl-wrap-anywhere`, `.icl-badge-wrap`, `flex-wrap`, `ms-auto`).
  - Memperbaiki potensi tabrakan/overflow mobile di header & drawer keranjang (`layouts/app.blade.php`, `storefrontUi.js`), hero carousel & banner landing (`hero-carousel.blade.php`, `landing-sections.blade.php`, `landing-footer-sections.blade.php`), kartu produk & katalog (`product-card.blade.php`, `catalog.blade.php`), PDP (`product-detail.blade.php`, `ProductDetailWorkbench.vue`), akun & auth (`account/index.blade.php`, `auth/login.blade.php`, `auth/register.blade.php`), serta admin produk (`StoreProductManager.vue`).

### Added (Lanjutan Fase 2)

- **Varian Mix-and-Match Penuh, Custom Opsi Atribut & Grup Add-on Komponen Modular:**
  - Migrasi tabel `product_addon_groups` dan `product_addon_options` beserta model `ProductAddonGroup` & `ProductAddonOption` yang mendukung opsi komponen berdiri sendiri (`RAM`, `SSD/HDD`, `Monitor`, jasa perakitan) dengan penanda kondisi (`Baru` / `Bekas` / `Cabutan`) dan opsional `linked_variant_id` untuk tautan stok real toko.
  - Endpoint Store Admin `POST /api/v1/stores/{store}/admin/attributes/{attributeCode}/options` agar pengelola toko dapat menambah opsi baru secara idempoten dari Kelola Produk.
  - Generator kombinasi mix-and-match otomatis (base + selisih harga/berat per opsi), input opsi custom inline, serta builder grup add-on modular di `StoreProductManager.vue` dan kalkulator total harga/berat/stok real-time di `ProductDetailWorkbench.vue`.
  - Perluasan `CatalogTaxonomySeeder` (kategori `komponen-pc`, atribut filterable `condition`, opsi `ram`/`storage` lebih lengkap) dan `DemoProductSeeder` (kombinasi penuh Laptop & Kaos tanpa dikunci berpasangan, produk komponen satuan cabutan/bekas, serta `pc-barebone-workstation-i5`).

### Added (Fase 3 — Keranjang, Stok Atomik & Checkout)

- **Skema & Model Add-on Keranjang dan Pesanan:**
  - Migrasi `2026_11_18_225302_create_cart_and_order_item_addons_tables.php` (`cart_items.configuration_hash`, `cart_item_addons`, `order_item_addons`, serta indeks komposit `orders(status, expires_at)`).
  - Model `CartItemAddon` dan `OrderItemAddon` serta relasi pada `CartItem` dan `OrderItem`.
- **Keranjang Belanja, Merge Otomatis & Validasi Stok Agregat:**
  - `EloquentCartRepository`, `CartService`, dan endpoint `/api/v1/cart` + `/api/v1/cart/items/*` untuk tamu (`X-Guest-Token` / cookie `icl_guest_token`) dan user Sanctum (Bearer Token & Session).
  - Dukungan beberapa konfigurasi add-on berbeda untuk varian sama (`configuration_hash`), validasi grup wajib/single/multiple, pengecekan stok agregat varian utama + `linked_variant_id`, dan *cart merge* otomatis saat login/register Web & API.
- **Checkout Atomik, Idempotency & Lifecycle Pesanan:**
  - `EloquentCheckoutRepository`, `EloquentOrderRepository`, `CheckoutService`, dan `OrderLifecycleService` dengan canonical locking order `variant_id ASC`, pemisahan pesanan per toko, `Idempotency-Key` + `request_hash` (replay 200 & conflict 409), `guest_access_token` sekali tampil, `stock_movements`, dan `order_status_histories`.
  - `ReleaseExpiredReservationsJob`, perintah `commerce:release-expired-reservations` terjadwal per menit (`withoutOverlapping(5)`), serta endpoint `POST /api/v1/checkout`, `GET /api/v1/checkouts/{code}`, `GET /api/v1/orders`, `GET /api/v1/orders/{code}`, dan `POST /api/v1/orders/{code}/cancel`.
  - Suite 7 tes wajib konkurensi paralel multi-proses pada MariaDB (`tests/Concurrency/StockAndCheckoutConcurrencyTest.php`) serta Feature tests `CartApiTest` dan `CheckoutAndOrderApiTest`.
- **Storefront Full-Width Desktop & Integrasi UI Keranjang/Checkout:**
  - Konversi layout storefront ke full-width fluid shell (`.icl-shell`) dengan grid katalog responsif hingga 5 kolom pada desktop lebar.
  - Halaman `/cart` dan `/checkout` (`CheckoutPageController` + `CheckoutWorkbench.vue`), upgrade drawer keranjang offcanvas & `ProductDetailWorkbench.vue` ke `/api/v1/cart` real dengan manajemen `X-Guest-Token` otomatis (`guestToken.js`).

### Added (Fase 4 — Pembayaran: Midtrans Snap & Transfer Bank Manual)

- **Gateway Midtrans Snap & Webhook Terverifikasi:**
  - Kontrak `PaymentGatewayInterface` dan implementasi `MidtransSnapGateway` (HTTP client dengan timeout eksplisit, basic auth server key, verifikasi SHA-512 `hash_equals`), konfigurasi di `config/services.php` dan `config/commerce.php`.
  - `EloquentPaymentRepository`, `PaymentService`, `PaymentResource`, serta endpoint `POST /api/v1/checkouts/{code}/payments/midtrans` (mendukung reuse sesi pending & retry dengan `external_order_id` baru).
  - Endpoint `POST /api/v1/webhooks/midtrans` (`throttle:webhooks`) dengan verifikasi SHA-512, `lockForUpdate()`, dedup `payment_events` (`uniq_payment_event_dedup`), validasi nominal presisi `Money::matchesGatewayAmount()`, serta proteksi late settlement terhadap pesanan yang sudah `EXPIRED`/`CANCELLED`.
- **Transfer Bank Manual & Verifikasi Admin Toko:**
  - Endpoint `POST /api/v1/checkouts/{code}/payments/manual` dan `POST /api/v1/checkouts/{code}/payments/manual/proof` dengan validasi biner JPG/PNG/WebP/PDF, penyimpanan bukti ke disk private `local`, dan transisi pesanan `PENDING -> AWAITING_VERIFICATION`.
  - Endpoint admin toko (`store.member:owner,admin`) `GET /api/v1/stores/{store}/admin/payments/manual`, `GET /api/v1/stores/{store}/admin/payments/{paymentId}/proof` (`X-Content-Type-Options: nosniff`), dan `POST /api/v1/stores/{store}/admin/payments/{paymentId}/verify` (`approve` -> `PAID`, `reject` -> `PENDING` + perpanjangan TTL).
  - Integrasi panel pembayaran Midtrans Snap & unggah bukti Transfer Manual langsung di `CheckoutWorkbench.vue`, disertai Feature tests (`PaymentMidtransApiTest`, `PaymentManualTransferApiTest`) dan tes konkurensi webhook paralel (`test_8`).
