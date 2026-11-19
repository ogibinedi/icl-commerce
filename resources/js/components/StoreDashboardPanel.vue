<script setup>
import { computed, ref } from 'vue';
import AnalyticsDashboardView from './AnalyticsDashboardView.vue';

const props = defineProps({
    store: {
        type: Object,
        required: true,
    },
    userSummary: {
        type: Object,
        default: () => ({ name: 'Admin Toko', email: '', is_super_admin: false }),
    },
    apiBaseUrl: {
        type: String,
        required: true,
    },
});

const searchQuery = ref('');
const showNotifications = ref(false);
const alerts = ref({
    pending_manual_verifications: 0,
    needs_review_payments: 0,
    pending_fulfillment: 0,
    low_stock_variants: 0,
});

const storeSlug = computed(() => props.store?.slug || 'toko-utama');
const canVerifyPayments = computed(() => ['owner', 'admin'].includes(props.store?.role));
const totalAlertCount = computed(() => {
    const baseAlerts = Number(alerts.value.pending_fulfillment || 0);
    if (!canVerifyPayments.value) {
        return baseAlerts;
    }

    return (
        baseAlerts +
        Number(alerts.value.pending_manual_verifications || 0) +
        Number(alerts.value.needs_review_payments || 0)
    );
});

function handleAlertsLoaded(nextAlerts) {
    alerts.value = { ...alerts.value, ...nextAlerts };
}
</script>

<template>
    <div class="d-flex flex-column gap-3">
        <div class="icl-dash-card p-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div class="input-group input-group-sm flex-grow-1" style="max-width: 440px;">
                <span class="input-group-text bg-light border-end-0 text-secondary">
                    <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                </span>
                <label for="storeDashSearch" class="visually-hidden">Cari pesanan atau produk terlaris</label>
                <input
                    id="storeDashSearch"
                    v-model="searchQuery"
                    type="search"
                    class="form-control bg-light border-start-0"
                    placeholder="Cari no. order, pelanggan, atau SKU..."
                />
            </div>

            <div class="d-flex align-items-center gap-2 position-relative ms-auto">
                <span class="badge bg-success-subtle text-primary rounded-pill px-3 py-2 fw-semibold">
                    {{ store.role_label || store.role }}
                </span>

                <button
                    type="button"
                    class="btn btn-sm btn-light border rounded-3 position-relative icl-touch-btn px-3"
                    aria-label="Notifikasi antrean toko"
                    :aria-expanded="showNotifications ? 'true' : 'false'"
                    @click="showNotifications = !showNotifications"
                >
                    <i class="fa-regular fa-bell text-dark me-1" aria-hidden="true"></i>
                    <span class="small fw-semibold">Antrean</span>
                    <span
                        v-if="totalAlertCount > 0"
                        class="ms-2 badge rounded-pill bg-danger tabular-nums"
                    >
                        {{ totalAlertCount }}
                    </span>
                </button>

                <div
                    v-if="showNotifications"
                    class="position-absolute end-0 top-100 mt-2 bg-white border rounded-3 shadow p-3 small"
                    style="width: 265px; z-index: 30;"
                >
                    <div class="fw-bold text-dark mb-2">Ringkasan Antrean Toko</div>
                    <ul class="list-unstyled mb-2 d-flex flex-column gap-1 text-secondary">
                        <li v-if="canVerifyPayments">Verifikasi Transfer: <strong class="text-dark tabular-nums">{{ alerts.pending_manual_verifications }}</strong></li>
                        <li>Siap Kemas / Kirim: <strong class="text-dark tabular-nums">{{ alerts.pending_fulfillment }}</strong></li>
                        <li v-if="canVerifyPayments">Perlu Tinjau Review: <strong class="text-danger tabular-nums">{{ alerts.needs_review_payments }}</strong></li>
                        <li>Stok Varian &le; 5: <strong class="text-dark tabular-nums">{{ alerts.low_stock_variants }}</strong></li>
                    </ul>
                    <a :href="`/stores/${storeSlug}/admin/orders`" class="btn btn-sm btn-primary rounded-3 w-100 fw-semibold">
                        Buka Halaman Pesanan
                    </a>
                </div>
            </div>
        </div>

        <AnalyticsDashboardView
            :endpoint-url="`${apiBaseUrl}/dashboard`"
            :title="`Dashboard ${store.name}`"
            subtitle="Pantau pendapatan, status pesanan, produk terlaris, dan antrean pemenuhan toko."
            :orders-url="`/stores/${storeSlug}/admin/orders`"
            :products-url="`/stores/${storeSlug}/admin/products`"
            banner-cta-label="Kelola Pesanan & Pengiriman"
            :search-query="searchQuery"
            :can-view-payments="canVerifyPayments"
            @alerts-loaded="handleAlertsLoaded"
        />
    </div>
</template>
