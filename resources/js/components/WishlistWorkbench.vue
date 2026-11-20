<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import apiClient from '../lib/apiClient';
import { formatIdr } from '../lib/money';
import { safeMediaUrl } from '../lib/urlSafety';

const props = defineProps({
    catalogUrl: {
        type: String,
        default: '/catalog',
    },
    cartUrl: {
        type: String,
        default: '/cart',
    },
    checkoutUrl: {
        type: String,
        default: '/checkout',
    },
    loginUrl: {
        type: String,
        default: '/login',
    },
    isAuthenticated: {
        type: Boolean,
        default: false,
    },
});

const items = ref([]);
const isLoading = ref(true);
const loadError = ref('');
const actionError = ref('');
const actionNotice = ref('');
const removingId = ref(null);
const addingId = ref(null);
const brokenImageUrls = ref({});

function markImageBroken(url) {
    if (!url) {
        return;
    }
    brokenImageUrls.value = {
        ...brokenImageUrls.value,
        [url]: true,
    };
}

async function fetchWishlist() {
    isLoading.value = true;
    loadError.value = '';

    try {
        const res = await apiClient.get('/api/v1/wishlist');
        const payload = res.data?.data ?? {};
        items.value = Array.isArray(payload.items) ? payload.items : [];
    } catch (err) {
        loadError.value = err?.message || 'Gagal memuat daftar wishlist.';
    } finally {
        isLoading.value = false;
    }
}

async function removeItem(item) {
    if (!item?.id || removingId.value === item.id) {
        return;
    }

    removingId.value = item.id;
    actionError.value = '';
    actionNotice.value = '';

    try {
        const res = await apiClient.delete(`/api/v1/wishlist/items/${item.id}`);
        const productIds = res.data?.data?.product_ids ?? [];
        items.value = items.value.filter((entry) => entry.id !== item.id);
        actionNotice.value = `${item.name} dihapus dari wishlist.`;

        window.dispatchEvent(
            new CustomEvent('icl:wishlist-updated', {
                detail: { product_ids: productIds },
            }),
        );
    } catch (err) {
        actionError.value = err?.message || 'Gagal menghapus item wishlist.';
    } finally {
        removingId.value = null;
    }
}

async function addDefaultVariantToCart(item) {
    if (!item?.default_variant_id || addingId.value === item.id) {
        return;
    }

    addingId.value = item.id;
    actionError.value = '';
    actionNotice.value = '';

    try {
        const res = await apiClient.post('/api/v1/cart/items', {
            variant_id: item.default_variant_id,
            qty: 1,
        });
        actionNotice.value = `${item.name} ditambahkan ke keranjang belanja.`;

        window.dispatchEvent(
            new CustomEvent('icl:cart-updated', {
                detail: res.data?.data ?? null,
            }),
        );
    } catch (err) {
        actionError.value = err?.message || 'Gagal menambahkan produk ke keranjang.';
    } finally {
        addingId.value = null;
    }
}

function handleExternalWishlistUpdate() {
    fetchWishlist();
}

onMounted(() => {
    fetchWishlist();
    window.addEventListener('icl:wishlist-updated', handleExternalWishlistUpdate);
});

onBeforeUnmount(() => {
    window.removeEventListener('icl:wishlist-updated', handleExternalWishlistUpdate);
});
</script>

<template>
    <div>
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
            <div>
                <h1 class="h4 fw-bold text-dark mb-1">Wishlist Favorit Saya</h1>
                <p class="small text-secondary mb-0">
                    <template v-if="isAuthenticated">
                        Tersimpan di akun Anda dan tetap terhubung lintas perangkat.
                    </template>
                    <template v-else>
                        Tersimpan untuk sesi tamu ini dan otomatis digabungkan ke akun Anda saat masuk atau mendaftar.
                    </template>
                </p>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <a v-if="!isAuthenticated" :href="loginUrl" class="btn btn-outline-primary btn-sm rounded-3 px-3">
                    Masuk untuk Sinkronisasi Akun
                </a>
                <a :href="catalogUrl" class="btn btn-primary btn-sm rounded-3 px-3 fw-semibold">
                    Jelajahi Katalog
                </a>
            </div>
        </div>

        <div v-if="actionError" class="alert alert-danger small rounded-3 mb-3" role="alert">
            <i class="fa-solid fa-triangle-exclamation me-1" aria-hidden="true"></i>
            {{ actionError }}
        </div>

        <div v-if="actionNotice" class="alert alert-success small rounded-3 mb-3 d-flex flex-wrap align-items-center justify-content-between gap-2" role="status">
            <span>
                <i class="fa-solid fa-circle-check me-1" aria-hidden="true"></i>
                {{ actionNotice }}
            </span>
            <a :href="cartUrl" class="btn btn-sm btn-outline-success rounded-3 py-1 px-2 fw-semibold">Lihat Keranjang</a>
        </div>

        <div v-if="isLoading" class="icl-surface-card p-5 text-center" role="status">
            <div class="spinner-border text-primary mb-2" aria-hidden="true"></div>
            <p class="small text-secondary mb-0">Memuat daftar wishlist Anda...</p>
        </div>

        <div v-else-if="loadError" class="alert alert-danger rounded-3" role="alert">
            <div class="mb-2">{{ loadError }}</div>
            <button type="button" class="btn btn-sm btn-outline-danger rounded-3" @click="fetchWishlist">Coba Lagi</button>
        </div>

        <div v-else-if="items.length === 0" class="icl-surface-card p-5 text-center">
            <div class="rounded-circle bg-light d-inline-flex align-items-center justify-content-center mb-3" style="width: 68px; height: 68px;" aria-hidden="true">
                <i class="fa-regular fa-heart fa-lg text-primary"></i>
            </div>
            <h2 class="h5 fw-bold text-dark mb-1">Belum ada produk favorit</h2>
            <p class="small text-secondary mb-3" style="max-width: 440px; margin-inline: auto;">
                Tekan ikon hati pada produk di katalog atau halaman detail produk untuk menyimpannya di sini.
            </p>
            <a :href="catalogUrl" class="btn btn-primary rounded-3 px-4 py-2 fw-semibold">
                Temukan Produk
            </a>
        </div>

        <div v-else class="row row-cols-1 row-cols-sm-2 row-cols-lg-3 row-cols-xl-4 g-3">
            <div v-for="item in items" :key="item.id" class="col">
                <article class="card h-100 product-card">
                    <div class="product-card-img-wrap border-bottom">
                        <a :href="item.detail_url || `/products/${item.slug}`" class="d-flex align-items-center justify-content-center w-100 h-100 text-decoration-none">
                            <img
                                v-if="safeMediaUrl(item.thumbnail_url) && !brokenImageUrls[safeMediaUrl(item.thumbnail_url)]"
                                :src="safeMediaUrl(item.thumbnail_url)"
                                :alt="item.name"
                                class="product-card-img"
                                width="300"
                                height="300"
                                loading="lazy"
                                @error="markImageBroken(safeMediaUrl(item.thumbnail_url))"
                            />
                            <div v-else class="text-secondary small text-center p-3">
                                <i class="fa-regular fa-image fa-lg d-block mb-1" aria-hidden="true"></i>
                                <span>Tanpa Foto</span>
                            </div>
                        </a>
                    </div>

                    <div class="card-body p-3 d-flex flex-column flex-grow-1 min-w-0">
                        <div class="d-flex align-items-center justify-content-between gap-2 mb-1 small">
                            <span class="text-secondary text-truncate min-w-0">{{ item.category?.name || 'Katalog' }}</span>
                            <span
                                class="badge rounded-pill flex-shrink-0 fw-semibold"
                                :class="item.in_stock ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger'"
                            >
                                {{ item.in_stock ? 'Tersedia' : 'Habis' }}
                            </span>
                        </div>

                        <a :href="item.detail_url || `/products/${item.slug}`" class="h6 fw-semibold mb-2 text-decoration-none text-dark text-break line-clamp-2">
                            {{ item.name }}
                        </a>

                        <div class="mt-auto">
                            <div class="d-flex flex-wrap align-items-baseline gap-1 mb-2">
                                <span class="fw-bold text-primary tabular-nums fs-6">
                                    {{ formatIdr(item.price_min) }}
                                </span>
                                <span v-if="(item.price_max || 0) > (item.price_min || 0)" class="small text-secondary tabular-nums">
                                    - {{ formatIdr(item.price_max) }}
                                </span>
                            </div>

                            <div class="small text-secondary text-truncate mb-3">
                                <i class="fa-solid fa-store me-1 text-primary" aria-hidden="true"></i>
                                {{ item.store?.name || '-' }}
                            </div>

                            <div class="d-flex gap-2">
                                <button
                                    v-if="!item.requires_selection && item.default_variant_id && item.in_stock"
                                    type="button"
                                    class="btn btn-primary btn-sm rounded-3 flex-grow-1 fw-semibold"
                                    :disabled="addingId === item.id"
                                    @click="addDefaultVariantToCart(item)"
                                >
                                    {{ addingId === item.id ? 'Menambah...' : 'Tambah ke Keranjang' }}
                                </button>
                                <a
                                    v-else
                                    :href="item.detail_url || `/products/${item.slug}`"
                                    class="btn btn-outline-primary btn-sm rounded-3 flex-grow-1 fw-semibold text-center"
                                >
                                    {{ item.in_stock ? 'Pilih Varian' : 'Lihat Detail' }}
                                </a>

                                <button
                                    type="button"
                                    class="btn btn-outline-danger btn-sm rounded-3 flex-shrink-0"
                                    :disabled="removingId === item.id"
                                    aria-label="Hapus dari wishlist"
                                    title="Hapus dari wishlist"
                                    @click="removeItem(item)"
                                >
                                    <i class="fa-solid fa-trash-can" aria-hidden="true"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                </article>
            </div>
        </div>
    </div>
</template>
