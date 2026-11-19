<?php

namespace Database\Seeders;

use App\Models\CmsPage;
use App\Models\NavigationMenu;
use App\Models\SiteSetting;
use App\Services\SiteConfigService;
use Illuminate\Database\Seeder;

class SiteConfigSeeder extends Seeder
{
    public function run(): void
    {
        foreach (SiteConfigService::SETTING_DEFINITIONS as $key => $meta) {
            SiteSetting::query()->firstOrCreate(
                ['key' => $key],
                [
                    'group' => $meta['group'],
                    'type' => $meta['type'],
                    'label' => $meta['label'],
                    'value' => $meta['default'],
                ],
            );
        }

        $pages = [
            [
                'slug' => 'tentang-kami',
                'title' => 'Tentang ICL Commerce',
                'excerpt' => 'Platform belanja elektronik, fashion, dan rakitan komponen PC dengan stok atomik real-time.',
                'sort_order' => 10,
                'content' => <<<'TEXT'
## Tentang Platform
ICL Commerce menghubungkan pembeli langsung dengan toko dan cabang resmi dalam satu platform transaksi yang transparan.

## Keunggulan Sistem
- Reservasi stok atomik per varian dan add-on kompatibel saat checkout dibuat
- Perhitungan ongkos kirim multi-kurir otomatis berdasarkan destinasi kecamatan dan berat aktual
- Pelacakan resi pengiriman dan verifikasi transfer bank yang diawasi oleh pengelola toko berwenang

### Layanan Pelanggan
Untuk pertanyaan seputar pesanan atau kerja sama toko, hubungi email support@icl-commerce.local atau gunakan fitur Cek Pesanan pada menu navigasi.
TEXT,
            ],
            [
                'slug' => 'cara-belanja',
                'title' => 'Panduan Cara Belanja',
                'excerpt' => 'Langkah cepat memesan produk standar maupun produk kustom / rakitan komponen.',
                'sort_order' => 20,
                'content' => <<<'TEXT'
## Langkah Pemesanan
- Telusuri katalog produk berdasarkan kategori atau cari langsung berdasarkan nama dan SKU
- Pilih varian serta komponen tambahan (add-on) bila tersedia pada halaman detail produk
- Tambahkan ke keranjang lalu tentukan alamat pengiriman dan layanan kurir pada halaman checkout
- Selesaikan pembayaran melalui transfer bank manual atau gerbang pembayaran yang tersedia

## Pelacakan Tanpa Login
Jika berbelanja sebagai tamu, simpan Kode Pesanan dan Access Token yang tampil setelah checkout untuk memantau status pesanan melalui halaman Cek Pesanan.
TEXT,
            ],
            [
                'slug' => 'kebijakan-privasi',
                'title' => 'Kebijakan Privasi',
                'excerpt' => 'Ringkasan pengelolaan data pelanggan, alamat pengiriman, dan token sesi belanja.',
                'sort_order' => 30,
                'content' => <<<'TEXT'
## Data yang Dikumpulkan
Platform hanya menyimpan informasi yang diperlukan untuk memproses transaksi, pengiriman barang, serta keamanan akun seperti nama penerima, nomor kontak, alamat pengiriman, dan riwayat status pesanan.

## Keamanan Akses
Token sesi tamu dan bukti transfer bank disimpan secara terlindungi dengan otorisasi ketat agar hanya dapat diakses oleh pihak pemilik pesanan dan admin toko terkait.
TEXT,
            ],
            [
                'slug' => 'syarat-ketentuan',
                'title' => 'Syarat & Ketentuan',
                'excerpt' => 'Ketentuan transaksi, batas waktu pembayaran, dan proses pembatalan atau pengembalian dana.',
                'sort_order' => 40,
                'content' => <<<'TEXT'
## Batas Waktu Pembayaran
Pesanan yang melewati masa kedaluwarsa pembayaran sebelum pelunasan diverifikasi akan dibatalkan otomatis dan stok varian dikembalikan ke persediaan tersedia.

## Pengiriman & Retur
Nomor resi diinput oleh pengelola toko saat status pesanan beralih ke Dikirim. Permintaan pengembalian dana diproses melalui peninjauan admin toko sesuai kondisi barang dan status transaksi.
TEXT,
            ],
        ];

        foreach ($pages as $page) {
            CmsPage::query()->firstOrCreate(
                ['slug' => $page['slug']],
                [
                    'title' => $page['title'],
                    'excerpt' => $page['excerpt'],
                    'content' => $page['content'],
                    'is_published' => true,
                    'sort_order' => $page['sort_order'],
                ],
            );
        }

        $menus = [
            // Storefront header custom links (rendered alongside category nav)
            [
                'location' => NavigationMenu::LOCATION_STOREFRONT_HEADER,
                'menu_key' => null,
                'label' => 'Cara Belanja',
                'icon' => 'fa-solid fa-circle-question',
                'url' => '/pages/cara-belanja',
                'allowed_roles' => null,
                'sort_order' => 10,
            ],
            [
                'location' => NavigationMenu::LOCATION_STOREFRONT_HEADER,
                'menu_key' => null,
                'label' => 'Tentang Kami',
                'icon' => 'fa-solid fa-circle-info',
                'url' => '/pages/tentang-kami',
                'allowed_roles' => null,
                'sort_order' => 20,
            ],
            // Storefront footer links
            [
                'location' => NavigationMenu::LOCATION_STOREFRONT_FOOTER,
                'menu_key' => null,
                'label' => 'Tentang Kami',
                'icon' => null,
                'url' => '/pages/tentang-kami',
                'allowed_roles' => null,
                'sort_order' => 10,
            ],
            [
                'location' => NavigationMenu::LOCATION_STOREFRONT_FOOTER,
                'menu_key' => null,
                'label' => 'Cara Belanja',
                'icon' => null,
                'url' => '/pages/cara-belanja',
                'allowed_roles' => null,
                'sort_order' => 20,
            ],
            [
                'location' => NavigationMenu::LOCATION_STOREFRONT_FOOTER,
                'menu_key' => null,
                'label' => 'Kebijakan Privasi',
                'icon' => null,
                'url' => '/pages/kebijakan-privasi',
                'allowed_roles' => null,
                'sort_order' => 30,
            ],
            [
                'location' => NavigationMenu::LOCATION_STOREFRONT_FOOTER,
                'menu_key' => null,
                'label' => 'Syarat & Ketentuan',
                'icon' => null,
                'url' => '/pages/syarat-ketentuan',
                'allowed_roles' => null,
                'sort_order' => 40,
            ],
            // Dynamic platform admin sidebar items
            [
                'location' => NavigationMenu::LOCATION_ADMIN_SIDEBAR_PLATFORM,
                'menu_key' => 'overview',
                'label' => 'Ringkasan',
                'icon' => 'fa-solid fa-house',
                'url' => '/admin?tab=overview',
                'allowed_roles' => ['super_admin'],
                'sort_order' => 10,
            ],
            [
                'location' => NavigationMenu::LOCATION_ADMIN_SIDEBAR_PLATFORM,
                'menu_key' => 'stores',
                'label' => 'Toko & Cabang',
                'icon' => 'fa-solid fa-store',
                'url' => '/admin?tab=stores',
                'allowed_roles' => ['super_admin'],
                'sort_order' => 20,
            ],
            [
                'location' => NavigationMenu::LOCATION_ADMIN_SIDEBAR_PLATFORM,
                'menu_key' => 'users',
                'label' => 'Manajemen User',
                'icon' => 'fa-solid fa-users',
                'url' => '/admin?tab=users',
                'allowed_roles' => ['super_admin'],
                'sort_order' => 30,
            ],
            [
                'location' => NavigationMenu::LOCATION_ADMIN_SIDEBAR_PLATFORM,
                'menu_key' => 'taxonomy',
                'label' => 'Kategori & Atribut',
                'icon' => 'fa-solid fa-tags',
                'url' => '/admin?tab=taxonomy',
                'allowed_roles' => ['super_admin'],
                'sort_order' => 35,
            ],
            [
                'location' => NavigationMenu::LOCATION_ADMIN_SIDEBAR_PLATFORM,
                'menu_key' => 'payments',
                'label' => 'Pembayaran',
                'icon' => 'fa-solid fa-money-check-dollar',
                'url' => '/admin?tab=payments',
                'allowed_roles' => ['super_admin'],
                'sort_order' => 40,
            ],
            [
                'location' => NavigationMenu::LOCATION_ADMIN_SIDEBAR_PLATFORM,
                'menu_key' => 'cms_settings',
                'label' => 'Halaman & Menu',
                'icon' => 'fa-solid fa-sliders',
                'url' => '/admin/cms',
                'allowed_roles' => ['super_admin'],
                'sort_order' => 50,
            ],
            // Dynamic store admin sidebar items
            [
                'location' => NavigationMenu::LOCATION_ADMIN_SIDEBAR_STORE,
                'menu_key' => 'dashboard',
                'label' => 'Dashboard',
                'icon' => 'fa-solid fa-house',
                'url' => '/stores/{store}/admin',
                'allowed_roles' => ['owner', 'admin', 'staff'],
                'sort_order' => 10,
            ],
            [
                'location' => NavigationMenu::LOCATION_ADMIN_SIDEBAR_STORE,
                'menu_key' => 'orders',
                'label' => 'Pesanan & Kirim',
                'icon' => 'fa-solid fa-receipt',
                'url' => '/stores/{store}/admin/orders',
                'allowed_roles' => ['owner', 'admin', 'staff'],
                'sort_order' => 20,
            ],
            [
                'location' => NavigationMenu::LOCATION_ADMIN_SIDEBAR_STORE,
                'menu_key' => 'products',
                'label' => 'Produk & Stok',
                'icon' => 'fa-solid fa-boxes-stacked',
                'url' => '/stores/{store}/admin/products',
                'allowed_roles' => ['owner', 'admin', 'staff'],
                'sort_order' => 30,
            ],
            [
                'location' => NavigationMenu::LOCATION_ADMIN_SIDEBAR_STORE,
                'menu_key' => 'members',
                'label' => 'Anggota Toko',
                'icon' => 'fa-solid fa-users-gear',
                'url' => '/stores/{store}/admin/members',
                'allowed_roles' => ['owner'],
                'sort_order' => 40,
            ],
            [
                'location' => NavigationMenu::LOCATION_ADMIN_SIDEBAR_STORE,
                'menu_key' => 'settings',
                'label' => 'Pengaturan Toko',
                'icon' => 'fa-solid fa-gear',
                'url' => '/stores/{store}/admin/settings',
                'allowed_roles' => ['owner'],
                'sort_order' => 50,
            ],
        ];

        foreach ($menus as $menu) {
            if ($menu['menu_key'] !== null) {
                NavigationMenu::query()->firstOrCreate(
                    [
                        'location' => $menu['location'],
                        'menu_key' => $menu['menu_key'],
                    ],
                    [
                        'label' => $menu['label'],
                        'icon' => $menu['icon'],
                        'url' => $menu['url'],
                        'allowed_roles' => $menu['allowed_roles'],
                        'open_in_new_tab' => false,
                        'sort_order' => $menu['sort_order'],
                        'is_active' => true,
                    ],
                );
            } else {
                NavigationMenu::query()->firstOrCreate(
                    [
                        'location' => $menu['location'],
                        'url' => $menu['url'],
                    ],
                    [
                        'menu_key' => null,
                        'label' => $menu['label'],
                        'icon' => $menu['icon'],
                        'allowed_roles' => $menu['allowed_roles'],
                        'open_in_new_tab' => false,
                        'sort_order' => $menu['sort_order'],
                        'is_active' => true,
                    ],
                );
            }
        }

        app(SiteConfigService::class)->clearCache(clearSitemap: true);
    }
}
