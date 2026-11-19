<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import apiClient from '../lib/apiClient';
import { formatIdr } from '../lib/money';
import { safeHttpUrl } from '../lib/urlSafety';

const props = defineProps({
    initialCode: {
        type: String,
        default: '',
    },
    catalogUrl: {
        type: String,
        default: '/catalog',
    },
    checkoutUrl: {
        type: String,
        default: '/checkout',
    },
    loginUrl: {
        type: String,
        default: '/login',
    },
    manualTransferBanks: {
        type: Array,
        default: () => [],
    },
});

const lookupForm = reactive({
    code: props.initialCode || '',
    accessToken: '',
});

const showToken = ref(false);
const isLoading = ref(false);
const lookupError = ref('');
const actionError = ref('');
const actionSuccess = ref('');

// Either checkoutMode holds CheckoutResource (with .orders and .payments) OR singleOrder holds OrderResource.
const checkoutResult = ref(null);
const singleOrderResult = ref(null);

const paymentTab = ref('midtrans');
const isPayingMidtrans = ref(false);
const midtransPayment = ref(null);
const isInitiatingManual = ref(false);
const isUploadingProof = ref(false);
const selectedBankCode = ref(props.manualTransferBanks?.[0]?.code || '');
const proofFile = ref(null);
const manualForm = reactive({
    bank_name: '',
    sender_name: '',
    transfer_note: '',
});

const mutatingOrderCode = ref('');
const expandedHistoryOrderCode = ref('');
const trackingLoadingCode = ref('');
const trackingByOrderCode = reactive({});
const trackingErrorByOrderCode = reactive({});

const displayedOrders = computed(() => {
    if (checkoutResult.value && Array.isArray(checkoutResult.value.orders)) {
        return checkoutResult.value.orders;
    }

    if (singleOrderResult.value) {
        return [singleOrderResult.value];
    }

    return [];
});

const displayedPayments = computed(() => {
    if (checkoutResult.value && Array.isArray(checkoutResult.value.payments)) {
        return checkoutResult.value.payments;
    }

    if (singleOrderResult.value && Array.isArray(singleOrderResult.value.payments)) {
        return singleOrderResult.value.payments;
    }

    return [];
});

const activeCheckoutCode = computed(() => {
    if (checkoutResult.value?.code) {
        return checkoutResult.value.code;
    }

    if (singleOrderResult.value?.checkout_code) {
        return singleOrderResult.value.checkout_code;
    }

    return '';
});

const hasPendingPayableOrders = computed(() =>
    displayedOrders.value.some((ord) => ord.status === 'pending'),
);

function buildAccessHeaders() {
    const token = lookupForm.accessToken.trim();
    if (!token) {
        return {};
    }

    return {
        'X-Guest-Access-Token': token,
    };
}

function badgeClassForStatus(status) {
    if (status === 'completed' || status === 'paid') {
        return 'bg-success-subtle text-success';
    }
    if (status === 'cancelled' || status === 'expired' || status === 'refunded') {
        return 'bg-danger-subtle text-danger';
    }
    if (status === 'shipped' || status === 'packed') {
        return 'bg-primary-subtle text-primary';
    }
    if (status === 'awaiting_verification') {
        return 'bg-warning-subtle text-dark';
    }

    return 'bg-secondary-subtle text-dark';
}

function formatDateTime(iso) {
    if (!iso) {
        return '-';
    }

    try {
        return new Intl.DateTimeFormat('id-ID', {
            dateStyle: 'medium',
            timeStyle: 'short',
        }).format(new Date(iso));
    } catch {
        return iso;
    }
}

async function performLookup() {
    const rawCode = lookupForm.code.trim().toUpperCase();
    if (!rawCode || isLoading.value) {
        if (!rawCode) {
            lookupError.value = 'Masukkan kode checkout (CHK-...) atau nomor pesanan (ORD-...).';
        }
        return;
    }

    lookupForm.code = rawCode;
    isLoading.value = true;
    lookupError.value = '';
    actionError.value = '';
    actionSuccess.value = '';
    midtransPayment.value = null;

    try {
        if (rawCode.startsWith('ORD-')) {
            const res = await apiClient.get(`/api/v1/orders/${encodeURIComponent(rawCode)}`, {
                headers: buildAccessHeaders(),
            });
            singleOrderResult.value = res.data?.data ?? null;
            checkoutResult.value = null;

            // If this order exposes a checkout_code, attempt to load full multi-store checkout view cleanly.
            const parentCode = singleOrderResult.value?.checkout_code;
            if (parentCode) {
                try {
                    const chkRes = await apiClient.get(`/api/v1/checkouts/${encodeURIComponent(parentCode)}`, {
                        headers: buildAccessHeaders(),
                    });
                    if (chkRes.data?.data) {
                        checkoutResult.value = chkRes.data.data;
                        singleOrderResult.value = null;
                    }
                } catch {
                    // Fall back seamlessly to single order display.
                }
            }
        } else {
            const res = await apiClient.get(`/api/v1/checkouts/${encodeURIComponent(rawCode)}`, {
                headers: buildAccessHeaders(),
            });
            checkoutResult.value = res.data?.data ?? null;
            singleOrderResult.value = null;
        }
    } catch (err) {
        checkoutResult.value = null;
        singleOrderResult.value = null;
        lookupError.value =
            err?.message ||
            'Pesanan atau checkout tidak ditemukan. Pastikan kode dan Kode Akses Tamu sudah sesuai.';
    } finally {
        isLoading.value = false;
    }
}

async function startMidtransPayment(forceRetry = false) {
    const code = activeCheckoutCode.value;
    if (!code || isPayingMidtrans.value) {
        return;
    }

    isPayingMidtrans.value = true;
    actionError.value = '';
    actionSuccess.value = '';

    try {
        const res = await apiClient.post(
            `/api/v1/checkouts/${encodeURIComponent(code)}/payments/midtrans`,
            { retry: forceRetry },
            { headers: buildAccessHeaders() },
        );
        midtransPayment.value = res.data?.data?.payment ?? null;
        actionSuccess.value = 'Sesi pembayaran Midtrans siap digunakan.';
        await performLookup();
    } catch (err) {
        actionError.value = err?.message || 'Gagal menyiapkan pembayaran Midtrans.';
    } finally {
        isPayingMidtrans.value = false;
    }
}

async function initiateManualInstructions() {
    const code = activeCheckoutCode.value;
    if (!code || isInitiatingManual.value) {
        return;
    }

    isInitiatingManual.value = true;
    actionError.value = '';
    actionSuccess.value = '';

    try {
        await apiClient.post(
            `/api/v1/checkouts/${encodeURIComponent(code)}/payments/manual`,
            { bank_code: selectedBankCode.value || null },
            { headers: buildAccessHeaders() },
        );
        actionSuccess.value = 'Instruksi transfer bank manual siap. Silakan unggah bukti pembayaran Anda.';
        await performLookup();
    } catch (err) {
        actionError.value = err?.message || 'Gagal menyiapkan instruksi transfer manual.';
    } finally {
        isInitiatingManual.value = false;
    }
}

function handleProofSelection(event) {
    const files = event.target?.files;
    proofFile.value = files && files.length > 0 ? files[0] : null;
}

async function submitManualProof() {
    const code = activeCheckoutCode.value;
    if (!code || !proofFile.value || isUploadingProof.value) {
        return;
    }

    isUploadingProof.value = true;
    actionError.value = '';
    actionSuccess.value = '';

    const body = new FormData();
    body.append('proof', proofFile.value);
    if (manualForm.bank_name.trim()) {
        body.append('bank_name', manualForm.bank_name.trim());
    }
    if (manualForm.sender_name.trim()) {
        body.append('sender_name', manualForm.sender_name.trim());
    }
    if (manualForm.transfer_note.trim()) {
        body.append('transfer_note', manualForm.transfer_note.trim());
    }

    try {
        await apiClient.post(
            `/api/v1/checkouts/${encodeURIComponent(code)}/payments/manual/proof`,
            body,
            {
                headers: {
                    ...buildAccessHeaders(),
                    'Content-Type': 'multipart/form-data',
                },
            },
        );
        proofFile.value = null;
        actionSuccess.value = 'Bukti transfer berhasil diunggah dan sedang menunggu verifikasi admin.';
        await performLookup();
    } catch (err) {
        actionError.value = err?.message || 'Gagal mengunggah bukti transfer.';
    } finally {
        isUploadingProof.value = false;
    }
}

async function cancelOrder(order) {
    if (mutatingOrderCode.value || order.status !== 'pending') {
        return;
    }

    mutatingOrderCode.value = order.code;
    actionError.value = '';
    actionSuccess.value = '';

    try {
        await apiClient.post(
            `/api/v1/orders/${encodeURIComponent(order.code)}/cancel`,
            { reason: 'Dibatalkan oleh pembeli melalui halaman Cek Pesanan Tamu.' },
            { headers: buildAccessHeaders() },
        );
        actionSuccess.value = `Pesanan ${order.code} berhasil dibatalkan dan reservasi stok dilepas.`;
        await performLookup();
    } catch (err) {
        actionError.value = err?.message || 'Gagal membatalkan pesanan.';
    } finally {
        mutatingOrderCode.value = '';
    }
}

async function confirmCompletedOrder(order) {
    if (mutatingOrderCode.value || order.status !== 'shipped') {
        return;
    }

    mutatingOrderCode.value = order.code;
    actionError.value = '';
    actionSuccess.value = '';

    try {
        await apiClient.post(
            `/api/v1/orders/${encodeURIComponent(order.code)}/complete`,
            {},
            { headers: buildAccessHeaders() },
        );
        actionSuccess.value = `Pesanan ${order.code} dikonfirmasi selesai diterima.`;
        await performLookup();
    } catch (err) {
        actionError.value = err?.message || 'Gagal mengonfirmasi penerimaan pesanan.';
    } finally {
        mutatingOrderCode.value = '';
    }
}

async function fetchTracking(orderCode) {
    if (!orderCode || trackingLoadingCode.value === orderCode) {
        return;
    }

    trackingLoadingCode.value = orderCode;
    trackingErrorByOrderCode[orderCode] = '';

    try {
        const res = await apiClient.get(`/api/v1/orders/${encodeURIComponent(orderCode)}/tracking`, {
            headers: buildAccessHeaders(),
        });
        trackingByOrderCode[orderCode] = res.data?.data ?? null;
    } catch (err) {
        trackingErrorByOrderCode[orderCode] = err?.message || 'Gagal memuat status pelacakan pengiriman.';
    } finally {
        trackingLoadingCode.value = '';
    }
}

onMounted(() => {
    if (lookupForm.code.trim() !== '') {
        performLookup();
    }
});
</script>

<template>
    <div class="row g-4">
        <div class="col-12 col-lg-4">
            <div class="icl-surface-card p-3 p-sm-4 h-100">
                <span class="badge bg-success-subtle text-primary rounded-pill px-3 py-1 mb-2 fw-semibold">
                    <i class="fa-solid fa-receipt me-1" aria-hidden="true"></i>Lacak Checkout Tamu
                </span>
                <h1 class="h5 fw-bold text-dark mb-1">Cek Hasil Checkout &amp; Pesanan</h1>
                <p class="small text-secondary mb-3">
                    Masukkan kode checkout (<code>CHK-...</code>) atau nomor pesanan (<code>ORD-...</code>) untuk memantau status, mengunggah bukti transfer, atau melacak resi.
                </p>

                <form class="d-flex flex-column gap-3" @submit.prevent="performLookup">
                    <div>
                        <label for="lookupCodeInput" class="form-label small fw-semibold">Kode Checkout / No. Pesanan</label>
                        <input
                            id="lookupCodeInput"
                            v-model="lookupForm.code"
                            type="text"
                            class="form-control"
                            placeholder="Contoh: CHK-20261119-AB12CD34"
                            required
                            autocomplete="off"
                        />
                    </div>

                    <div>
                        <div class="d-flex align-items-center justify-content-between gap-2 mb-1">
                            <label for="lookupTokenInput" class="form-label small fw-semibold mb-0">
                                Kode Akses Tamu <span class="text-secondary fw-normal">(Opsional)</span>
                            </label>
                            <button
                                type="button"
                                class="btn btn-link btn-sm p-0 text-decoration-none small"
                                @click="showToken = !showToken"
                            >
                                {{ showToken ? 'Sembunyikan' : 'Tampilkan' }}
                            </button>
                        </div>
                        <input
                            id="lookupTokenInput"
                            v-model="lookupForm.accessToken"
                            :type="showToken ? 'text' : 'password'"
                            class="form-control"
                            placeholder="Tempel guest_access_token bila membuka dari perangkat lain"
                            autocomplete="off"
                        />
                        <div class="form-text small">
                            Kosongkan jika mengakses dari browser yang sama saat checkout, atau isi Kode Akses Tamu untuk akses lintas perangkat.
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary rounded-3 py-2 fw-semibold" :disabled="isLoading">
                        <span v-if="isLoading" class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>
                        <i v-else class="fa-solid fa-magnifying-glass me-2" aria-hidden="true"></i>
                        {{ isLoading ? 'Mencari...' : 'Periksa Status Pesanan' }}
                    </button>
                </form>

                <div class="border-top mt-4 pt-3 small text-secondary d-flex flex-column gap-2">
                    <div>
                        Punya akun terdaftar?
                        <a :href="loginUrl" class="fw-semibold text-primary text-decoration-none">Masuk ke Akun Saya</a>
                        untuk melihat seluruh riwayat pesanan tanpa kode token.
                    </div>
                    <div>
                        Ingin berbelanja lagi?
                        <a :href="catalogUrl" class="fw-semibold text-primary text-decoration-none">Jelajahi Katalog</a>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-8">
            <div v-if="lookupError" class="alert alert-danger rounded-3 mb-3" role="alert">
                <i class="fa-solid fa-triangle-exclamation me-2" aria-hidden="true"></i>
                {{ lookupError }}
            </div>

            <div v-if="actionError" class="alert alert-danger rounded-3 mb-3" role="alert">
                <i class="fa-solid fa-triangle-exclamation me-2" aria-hidden="true"></i>
                {{ actionError }}
            </div>

            <div v-if="actionSuccess" class="alert alert-success rounded-3 mb-3" role="status">
                <i class="fa-solid fa-circle-check me-2" aria-hidden="true"></i>
                {{ actionSuccess }}
            </div>

            <div v-if="!isLoading && displayedOrders.length === 0 && !lookupError" class="icl-surface-card p-4 p-sm-5 text-center">
                <div class="rounded-circle bg-light d-inline-flex align-items-center justify-content-center mb-3" style="width: 68px; height: 68px;" aria-hidden="true">
                    <i class="fa-solid fa-box-open fa-lg text-primary"></i>
                </div>
                <h2 class="h5 fw-bold text-dark mb-1">Masukkan Kode untuk Memeriksa Pesanan</h2>
                <p class="small text-secondary mb-3" style="max-width: 480px; margin-inline: auto;">
                    Anda dapat melihat detail transaksi multi-toko, melanjutkan pembayaran Midtrans atau Transfer Manual, serta melacak nomor resi kurir langsung dari halaman ini.
                </p>
                <a :href="catalogUrl" class="btn btn-outline-primary btn-sm rounded-3 px-3">
                    Kembali ke Katalog
                </a>
            </div>

            <div v-else-if="displayedOrders.length > 0" class="d-flex flex-column gap-4">
                <!-- Checkout Summary Card -->
                <div class="icl-surface-card p-3 p-sm-4">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 pb-3 mb-3 border-bottom">
                        <div class="icl-wrap-anywhere">
                            <div class="small text-secondary">Kode Checkout</div>
                            <div class="fs-5 fw-bold text-primary tabular-nums text-break">{{ activeCheckoutCode || '-' }}</div>
                        </div>
                        <div v-if="checkoutResult" class="text-md-end">
                            <div class="small text-secondary">Total Pembayaran</div>
                            <div class="fs-5 fw-bold text-dark tabular-nums">{{ formatIdr(checkoutResult.grand_total) }}</div>
                        </div>
                    </div>

                    <div class="row g-3 small text-secondary">
                        <div v-if="checkoutResult?.customer_snapshot || singleOrderResult?.customer" class="col-12 col-sm-6 icl-wrap-anywhere">
                            <div class="fw-semibold text-dark mb-1">Penerima</div>
                            <div class="text-break">{{ (checkoutResult?.customer_snapshot || singleOrderResult?.customer)?.name || '-' }}</div>
                            <div class="text-break">{{ (checkoutResult?.customer_snapshot || singleOrderResult?.customer)?.email || '-' }}</div>
                            <div class="tabular-nums">{{ (checkoutResult?.customer_snapshot || singleOrderResult?.customer)?.phone || '-' }}</div>
                        </div>
                        <div v-if="checkoutResult?.address_snapshot || singleOrderResult?.address_snapshot" class="col-12 col-sm-6 icl-wrap-anywhere">
                            <div class="fw-semibold text-dark mb-1">Alamat Pengiriman</div>
                            <div class="text-break">{{ (checkoutResult?.address_snapshot || singleOrderResult?.address_snapshot)?.address_line || '-' }}</div>
                            <div class="text-break">
                                {{ (checkoutResult?.address_snapshot || singleOrderResult?.address_snapshot)?.district }},
                                {{ (checkoutResult?.address_snapshot || singleOrderResult?.address_snapshot)?.city }}
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Order Cards -->
                <div v-for="order in displayedOrders" :key="order.code" class="icl-surface-card p-3 p-sm-4">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 pb-3 mb-3 border-bottom">
                        <div class="icl-wrap-anywhere">
                            <div class="fw-bold text-dark text-break">
                                <i class="fa-solid fa-store text-primary me-1" aria-hidden="true"></i>
                                {{ order.store?.name || 'Toko' }}
                            </div>
                            <div class="small text-secondary tabular-nums text-break">No. Pesanan: {{ order.code }}</div>
                            <div v-if="order.expires_at" class="small text-secondary">
                                Batas bayar/verifikasi: <strong class="text-dark tabular-nums">{{ formatDateTime(order.expires_at) }}</strong>
                            </div>
                        </div>

                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <span class="badge rounded-pill px-3 py-2 fw-semibold" :class="badgeClassForStatus(order.status)">
                                {{ order.status_label }}
                            </span>
                            <button
                                v-if="order.status === 'pending'"
                                type="button"
                                class="btn btn-sm btn-outline-danger rounded-3"
                                :disabled="mutatingOrderCode === order.code"
                                @click="cancelOrder(order)"
                            >
                                {{ mutatingOrderCode === order.code ? 'Memproses...' : 'Batalkan' }}
                            </button>
                            <button
                                v-if="order.status === 'shipped'"
                                type="button"
                                class="btn btn-sm btn-success rounded-3"
                                :disabled="mutatingOrderCode === order.code"
                                @click="confirmCompletedOrder(order)"
                            >
                                {{ mutatingOrderCode === order.code ? 'Memproses...' : 'Konfirmasi Diterima' }}
                            </button>
                        </div>
                    </div>

                    <div v-for="line in order.items" :key="line.id" class="d-flex flex-wrap justify-content-between align-items-start gap-2 py-2 border-bottom small">
                        <div class="icl-wrap-anywhere flex-grow-1">
                            <div class="fw-semibold text-dark text-break">{{ line.product_name }}</div>
                            <div class="text-secondary text-break">SKU: {{ line.sku }} &bull; {{ line.qty }} unit</div>
                            <div v-if="line.addons && line.addons.length > 0" class="d-flex flex-wrap gap-1 mt-1">
                                <span
                                    v-for="addon in line.addons"
                                    :key="addon.id"
                                    class="badge icl-badge-wrap text-bg-light border text-secondary fw-normal"
                                >
                                    + {{ addon.label }} ({{ formatIdr(addon.unit_price) }})
                                </span>
                            </div>
                        </div>
                        <div class="fw-bold text-dark tabular-nums flex-shrink-0 ms-auto text-end">
                            {{ formatIdr(line.subtotal) }}
                        </div>
                    </div>

                    <div class="d-flex flex-wrap justify-content-between align-items-baseline gap-2 pt-2 small text-secondary">
                        <span>
                            Ongkir
                            <template v-if="order.courier_snapshot?.courier">
                                ({{ String(order.courier_snapshot.courier).toUpperCase() }} {{ order.courier_snapshot.service }})
                            </template>
                        </span>
                        <span class="tabular-nums text-dark ms-auto">{{ formatIdr(order.shipping_cost || 0) }}</span>
                    </div>

                    <div class="d-flex flex-wrap justify-content-between align-items-baseline gap-2 pt-1 fw-bold">
                        <span>Total Toko</span>
                        <span class="text-primary tabular-nums ms-auto">{{ formatIdr(order.total) }}</span>
                    </div>

                    <!-- Shipping / Tracking -->
                    <div v-if="order.shipment?.tracking_number" class="mt-3 pt-3 border-top">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 small">
                            <div class="icl-wrap-anywhere">
                                <span class="text-secondary">No. Resi: </span>
                                <strong class="text-dark tabular-nums">{{ order.shipment.tracking_number }}</strong>
                            </div>
                            <button
                                type="button"
                                class="btn btn-sm btn-outline-primary rounded-3"
                                :disabled="trackingLoadingCode === order.code"
                                @click="fetchTracking(order.code)"
                            >
                                {{ trackingLoadingCode === order.code ? 'Melacak...' : 'Lacak Pengiriman' }}
                            </button>
                        </div>

                        <div v-if="trackingErrorByOrderCode[order.code]" class="alert alert-danger py-2 px-3 small mt-2 mb-0 rounded-3">
                            {{ trackingErrorByOrderCode[order.code] }}
                        </div>

                        <div v-if="trackingByOrderCode[order.code]" class="bg-light border rounded-3 p-3 mt-2 small">
                            <div class="fw-semibold text-dark mb-1">
                                Status Kurir: {{ trackingByOrderCode[order.code]?.tracking?.status || '-' }}
                            </div>
                            <div class="text-secondary mb-2">
                                {{ trackingByOrderCode[order.code]?.tracking?.summary || '' }}
                            </div>
                            <div
                                v-for="(hist, hIdx) in (trackingByOrderCode[order.code]?.tracking?.histories || [])"
                                :key="hIdx"
                                class="border-top pt-2 mt-2"
                            >
                                <div class="fw-medium text-dark text-break">{{ hist.description || '-' }}</div>
                                <div class="text-secondary" style="font-size: 0.75rem;">
                                    {{ hist.timestamp || '' }} {{ hist.location ? `(${hist.location})` : '' }}
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Status History -->
                    <div v-if="order.status_histories && order.status_histories.length > 0" class="mt-3 pt-2 border-top">
                        <button
                            type="button"
                            class="btn btn-link btn-sm p-0 text-decoration-none"
                            @click="expandedHistoryOrderCode = expandedHistoryOrderCode === order.code ? '' : order.code"
                        >
                            {{ expandedHistoryOrderCode === order.code ? 'Sembunyikan Riwayat Status' : 'Lihat Riwayat Status' }}
                        </button>
                        <div v-if="expandedHistoryOrderCode === order.code" class="mt-2 d-flex flex-column gap-2 small">
                            <div v-for="hist in order.status_histories" :key="hist.id" class="bg-light border rounded-3 p-2">
                                <div class="d-flex flex-wrap justify-content-between gap-2">
                                    <span class="fw-semibold text-dark">{{ hist.to_status_label || hist.to_status }}</span>
                                    <span class="text-secondary tabular-nums">{{ formatDateTime(hist.created_at) }}</span>
                                </div>
                                <div v-if="hist.note" class="text-secondary text-break">{{ hist.note }}</div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Payment History & Actions -->
                <div class="icl-surface-card p-3 p-sm-4">
                    <h2 class="h6 fw-bold text-dark mb-3">Status &amp; Tindak Lanjut Pembayaran</h2>

                    <div v-if="displayedPayments.length > 0" class="d-flex flex-column gap-2 mb-3">
                        <div v-for="pay in displayedPayments" :key="pay.id" class="border rounded-3 p-3 small">
                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                                <div>
                                    <div class="fw-semibold text-dark">{{ pay.provider_label }}</div>
                                    <div class="text-secondary tabular-nums">{{ pay.external_order_id }} &bull; {{ formatIdr(pay.gross_amount) }}</div>
                                </div>
                                <span class="badge rounded-pill px-3 py-1" :class="pay.status === 'paid' ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-dark'">
                                    {{ pay.status_label }}
                                </span>
                            </div>
                            <div v-if="pay.needs_review" class="alert alert-warning py-2 px-3 small mt-2 mb-0 rounded-3">
                                {{ pay.review_reason || 'Pembayaran sedang ditinjau oleh admin.' }}
                            </div>
                            <div v-if="safeHttpUrl(pay.redirect_url) && pay.status === 'pending'" class="mt-2">
                                <a
                                    :href="safeHttpUrl(pay.redirect_url)"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="btn btn-sm btn-outline-primary rounded-3"
                                >
                                    Buka Halaman Pembayaran Midtrans
                                </a>
                            </div>
                            <div v-if="pay.verification?.note" class="text-secondary mt-2">
                                Catatan Verifikasi: {{ pay.verification.note }}
                            </div>
                        </div>
                    </div>

                    <div v-if="hasPendingPayableOrders && activeCheckoutCode" class="border-top pt-3">
                        <div class="btn-group btn-group-sm mb-3" role="group" aria-label="Metode pembayaran tamu">
                            <button
                                type="button"
                                class="btn"
                                :class="paymentTab === 'midtrans' ? 'btn-primary' : 'btn-outline-secondary'"
                                @click="paymentTab = 'midtrans'"
                            >
                                Midtrans Snap
                            </button>
                            <button
                                type="button"
                                class="btn"
                                :class="paymentTab === 'manual' ? 'btn-primary' : 'btn-outline-secondary'"
                                @click="paymentTab = 'manual'"
                            >
                                Transfer Bank Manual
                            </button>
                        </div>

                        <div v-if="paymentTab === 'midtrans'" class="d-flex flex-wrap align-items-center gap-2">
                            <button
                                type="button"
                                class="btn btn-primary btn-sm rounded-3 px-3"
                                :disabled="isPayingMidtrans"
                                @click="startMidtransPayment(false)"
                            >
                                {{ isPayingMidtrans ? 'Memproses...' : 'Siapkan Sesi Midtrans' }}
                            </button>
                            <button
                                type="button"
                                class="btn btn-outline-secondary btn-sm rounded-3 px-3"
                                :disabled="isPayingMidtrans"
                                @click="startMidtransPayment(true)"
                            >
                                Buat Ulang Sesi
                            </button>
                            <a
                                v-if="safeHttpUrl(midtransPayment?.redirect_url)"
                                :href="safeHttpUrl(midtransPayment.redirect_url)"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="btn btn-success btn-sm rounded-3 px-3"
                            >
                                Bayar Sekarang
                            </a>
                        </div>

                        <div v-else class="d-flex flex-column gap-3">
                            <div v-if="manualTransferBanks.length > 0" class="d-flex flex-wrap align-items-center gap-2">
                                <select v-model="selectedBankCode" class="form-select form-select-sm" style="max-width: 280px;" aria-label="Pilih rekening tujuan">
                                    <option v-for="bank in manualTransferBanks" :key="bank.code" :value="bank.code">
                                        {{ bank.bank_name }} - {{ bank.account_number }} ({{ bank.account_holder }})
                                    </option>
                                </select>
                                <button
                                    type="button"
                                    class="btn btn-outline-primary btn-sm rounded-3"
                                    :disabled="isInitiatingManual"
                                    @click="initiateManualInstructions"
                                >
                                    {{ isInitiatingManual ? 'Menyiapkan...' : 'Pilih Rekening Tujuan' }}
                                </button>
                            </div>

                            <form class="row g-2" @submit.prevent="submitManualProof">
                                <div class="col-12 col-sm-6">
                                    <label for="lookupProofFile" class="form-label small fw-semibold">Bukti Transfer (JPG/PNG/WebP/PDF, maks 5 MB)</label>
                                    <input id="lookupProofFile" type="file" class="form-control form-control-sm" accept=".jpg,.jpeg,.png,.webp,.pdf" required @change="handleProofSelection" />
                                </div>
                                <div class="col-12 col-sm-6">
                                    <label for="lookupBankName" class="form-label small fw-semibold">Bank Pengirim (Opsional)</label>
                                    <input id="lookupBankName" v-model="manualForm.bank_name" type="text" class="form-control form-control-sm" placeholder="Contoh: BCA" />
                                </div>
                                <div class="col-12 col-sm-6">
                                    <label for="lookupSenderName" class="form-label small fw-semibold">Nama Pengirim (Opsional)</label>
                                    <input id="lookupSenderName" v-model="manualForm.sender_name" type="text" class="form-control form-control-sm" placeholder="Sesuai rekening pengirim" />
                                </div>
                                <div class="col-12 col-sm-6">
                                    <label for="lookupTransferNote" class="form-label small fw-semibold">Catatan (Opsional)</label>
                                    <input id="lookupTransferNote" v-model="manualForm.transfer_note" type="text" class="form-control form-control-sm" placeholder="Referensi transfer" />
                                </div>
                                <div class="col-12">
                                    <button type="submit" class="btn btn-primary btn-sm rounded-3 px-3" :disabled="!proofFile || isUploadingProof">
                                        {{ isUploadingProof ? 'Mengunggah...' : 'Unggah Bukti Transfer' }}
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
