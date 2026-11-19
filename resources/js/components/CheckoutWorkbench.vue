<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue';
import apiClient from '../lib/apiClient';
import { generateIdempotencyKey } from '../lib/guestToken';
import { formatIdr } from '../lib/money';

const props = defineProps({
    mode: {
        type: String,
        default: 'cart',
    },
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
    accountUrl: {
        type: String,
        default: '/account',
    },
    user: {
        type: Object,
        default: null,
    },
    addresses: {
        type: Array,
        default: () => [],
    },
    manualTransferBanks: {
        type: Array,
        default: () => [],
    },
});

const isLoading = ref(true);
const loadError = ref('');
const actionError = ref('');
const fieldErrors = ref({});
const cart = ref(null);
const mutatingItemId = ref(null);
const isClearing = ref(false);
const isSubmittingCheckout = ref(false);
const cancellingOrderCode = ref('');
const copiedGuestToken = ref(false);

const idempotencyKey = ref(generateIdempotencyKey('chk'));
const checkoutReceipt = ref(null);

const paymentMethodTab = ref('midtrans');
const isInitiatingMidtrans = ref(false);
const midtransPayment = ref(null);
const paymentNotice = ref('');
const paymentError = ref('');
const isRefreshingCheckout = ref(false);
const isUploadingProof = ref(false);
const proofFile = ref(null);
const manualForm = reactive({
    bank_name: '',
    sender_name: props.user?.name || '',
    transfer_note: '',
});

const defaultAddress = props.addresses.find((a) => a.is_default) || props.addresses[0] || null;
const selectedAddressId = ref(defaultAddress ? String(defaultAddress.id) : 'new');

const form = reactive({
    fulfillment_type: 'delivery',
    customer: {
        name: props.user?.name || '',
        email: props.user?.email || '',
        phone: props.user?.phone || '',
    },
    address: {
        recipient_name: props.user?.name || '',
        phone: props.user?.phone || '',
        address_line: '',
        province: '',
        city: '',
        district: '',
        postal_code: '',
        destination_code: '',
    },
    store_notes: {},
});

// Regenerate Idempotency-Key only when the buyer edits form values, preserving replay safety on retry.
watch(
    [() => form.fulfillment_type, () => form.customer, () => form.address, () => form.store_notes, selectedAddressId],
    () => {
        if (!isSubmittingCheckout.value) {
            idempotencyKey.value = generateIdempotencyKey('chk');
        }
    },
    { deep: true },
);

const items = computed(() => (Array.isArray(cart.value?.items) ? cart.value.items : []));
const storeGroups = computed(() => (Array.isArray(cart.value?.stores) ? cart.value.stores : []));
const hasItems = computed(() => items.value.length > 0);
const allStoresSupportPickup = computed(
    () =>
        storeGroups.value.length > 0
        && storeGroups.value.every((group) => Boolean(group.store?.supports_pickup)),
);
const canProceedCheckout = computed(() => hasItems.value && Boolean(cart.value?.is_checkout_ready));
const hasPendingReceiptOrders = computed(() => {
    const orders = checkoutReceipt.value?.checkout?.orders;
    return Array.isArray(orders) && orders.some((order) => order.status === 'pending');
});
const hasAwaitingVerificationOrders = computed(() => {
    const orders = checkoutReceipt.value?.checkout?.orders;
    return Array.isArray(orders) && orders.some((order) => order.status === 'awaiting_verification');
});
const allReceiptOrdersPaid = computed(() => {
    const orders = checkoutReceipt.value?.checkout?.orders;
    return Array.isArray(orders) && orders.length > 0 && orders.every((order) => order.status === 'paid');
});

function fieldError(path) {
    const val = fieldErrors.value?.[path];
    return Array.isArray(val) ? val[0] : '';
}

function broadcastCartUpdate(nextCart) {
    window.dispatchEvent(new CustomEvent('icl:cart-updated', { detail: nextCart }));
}

async function fetchCart() {
    isLoading.value = true;
    loadError.value = '';
    try {
        const res = await apiClient.get('/api/v1/cart');
        cart.value = res.data?.data ?? null;
        broadcastCartUpdate(cart.value);
    } catch (err) {
        loadError.value = err?.message || 'Gagal memuat keranjang belanja.';
    } finally {
        isLoading.value = false;
    }
}

async function updateQty(item, nextQty) {
    if (mutatingItemId.value !== null) {
        return;
    }

    mutatingItemId.value = item.id;
    actionError.value = '';

    try {
        const res = nextQty <= 0
            ? await apiClient.delete(`/api/v1/cart/items/${item.id}`)
            : await apiClient.patch(`/api/v1/cart/items/${item.id}`, { qty: nextQty });

        cart.value = res.data?.data ?? null;
        broadcastCartUpdate(cart.value);
    } catch (err) {
        actionError.value = err?.message || 'Gagal memperbarui jumlah item.';
    } finally {
        mutatingItemId.value = null;
    }
}

async function clearCart() {
    if (isClearing.value || !hasItems.value) {
        return;
    }

    isClearing.value = true;
    actionError.value = '';
    try {
        const res = await apiClient.delete('/api/v1/cart');
        cart.value = res.data?.data ?? null;
        broadcastCartUpdate(cart.value);
    } catch (err) {
        actionError.value = err?.message || 'Gagal mengosongkan keranjang.';
    } finally {
        isClearing.value = false;
    }
}

async function submitCheckout() {
    if (isSubmittingCheckout.value || !canProceedCheckout.value) {
        return;
    }

    isSubmittingCheckout.value = true;
    actionError.value = '';
    fieldErrors.value = {};

    const payload = {
        fulfillment_type: form.fulfillment_type,
        customer: {
            name: form.customer.name,
            email: form.customer.email,
            phone: form.customer.phone,
        },
        store_notes: form.store_notes,
    };

    if (form.fulfillment_type === 'delivery') {
        if (props.user && selectedAddressId.value !== 'new') {
            payload.address_id = Number(selectedAddressId.value);
        } else {
            payload.address = {
                recipient_name: form.address.recipient_name || form.customer.name,
                phone: form.address.phone || form.customer.phone,
                address_line: form.address.address_line,
                province: form.address.province,
                city: form.address.city,
                district: form.address.district || null,
                postal_code: form.address.postal_code,
                destination_code: form.address.destination_code || null,
            };
        }
    }

    try {
        const res = await apiClient.post('/api/v1/checkout', payload, {
            headers: {
                'Idempotency-Key': idempotencyKey.value,
            },
        });

        checkoutReceipt.value = res.data?.data ?? null;
        await fetchCart();
    } catch (err) {
        actionError.value = err?.message || 'Checkout gagal diproses.';
        if (err?.details && typeof err.details === 'object' && !Array.isArray(err.details)) {
            fieldErrors.value = err.details;
        }
    } finally {
        isSubmittingCheckout.value = false;
    }
}

function buildReceiptHeaders() {
    const headers = {};
    if (checkoutReceipt.value?.guest_access_token) {
        headers['X-Guest-Access-Token'] = checkoutReceipt.value.guest_access_token;
    }

    return headers;
}

async function initiateMidtransPayment(retry = false) {
    const code = checkoutReceipt.value?.checkout?.code;
    if (!code || isInitiatingMidtrans.value) {
        return;
    }

    isInitiatingMidtrans.value = true;
    paymentError.value = '';
    paymentNotice.value = '';

    try {
        const res = await apiClient.post(
            `/api/v1/checkouts/${encodeURIComponent(code)}/payments/midtrans`,
            { retry },
            { headers: buildReceiptHeaders() },
        );

        midtransPayment.value = res.data?.data?.payment ?? null;
        paymentNotice.value = retry
            ? 'Tautan pembayaran Midtrans baru berhasil dibuat.'
            : 'Sesi pembayaran Midtrans siap digunakan.';
    } catch (err) {
        paymentError.value = err?.message || 'Gagal menyiapkan pembayaran Midtrans.';
    } finally {
        isInitiatingMidtrans.value = false;
    }
}

function handleProofFileChange(event) {
    const files = event.target?.files;
    proofFile.value = files && files.length > 0 ? files[0] : null;
}

async function uploadManualTransferProof() {
    const code = checkoutReceipt.value?.checkout?.code;
    if (!code || !proofFile.value || isUploadingProof.value) {
        return;
    }

    isUploadingProof.value = true;
    paymentError.value = '';
    paymentNotice.value = '';

    const body = new FormData();
    body.append('proof', proofFile.value);
    if (manualForm.bank_name.trim() !== '') {
        body.append('bank_name', manualForm.bank_name.trim());
    }
    if (manualForm.sender_name.trim() !== '') {
        body.append('sender_name', manualForm.sender_name.trim());
    }
    if (manualForm.transfer_note.trim() !== '') {
        body.append('transfer_note', manualForm.transfer_note.trim());
    }

    try {
        const res = await apiClient.post(
            `/api/v1/checkouts/${encodeURIComponent(code)}/payments/manual/proof`,
            body,
            {
                headers: {
                    ...buildReceiptHeaders(),
                    'Content-Type': 'multipart/form-data',
                },
            },
        );

        if (res.data?.data?.checkout) {
            checkoutReceipt.value.checkout = res.data.data.checkout;
        }
        proofFile.value = null;
        paymentNotice.value = 'Bukti transfer berhasil diunggah. Pesanan sekarang menunggu verifikasi admin.';
    } catch (err) {
        paymentError.value = err?.message || 'Gagal mengunggah bukti transfer.';
    } finally {
        isUploadingProof.value = false;
    }
}

async function refreshCheckoutStatus() {
    const code = checkoutReceipt.value?.checkout?.code;
    if (!code || isRefreshingCheckout.value) {
        return;
    }

    isRefreshingCheckout.value = true;
    paymentError.value = '';
    try {
        const res = await apiClient.get(
            `/api/v1/checkouts/${encodeURIComponent(code)}`,
            { headers: buildReceiptHeaders() },
        );
        if (res.data?.data) {
            checkoutReceipt.value.checkout = res.data.data;
        }
    } catch (err) {
        paymentError.value = err?.message || 'Gagal memperbarui status pembayaran.';
    } finally {
        isRefreshingCheckout.value = false;
    }
}

async function cancelOrder(order) {
    if (cancellingOrderCode.value !== '' || order.status !== 'pending') {
        return;
    }

    cancellingOrderCode.value = order.code;
    actionError.value = '';

    try {
        const headers = {};
        if (checkoutReceipt.value?.guest_access_token) {
            headers['X-Guest-Access-Token'] = checkoutReceipt.value.guest_access_token;
        }

        const res = await apiClient.post(
            `/api/v1/orders/${encodeURIComponent(order.code)}/cancel`,
            { reason: 'Dibatalkan oleh pembeli melalui halaman checkout.' },
            { headers },
        );

        const updatedOrder = res.data?.data;
        if (updatedOrder && checkoutReceipt.value?.checkout?.orders) {
            checkoutReceipt.value.checkout.orders = checkoutReceipt.value.checkout.orders.map((ord) =>
                ord.code === updatedOrder.code ? updatedOrder : ord,
            );
        }
    } catch (err) {
        actionError.value = err?.message || 'Gagal membatalkan pesanan.';
    } finally {
        cancellingOrderCode.value = '';
    }
}

async function copyGuestAccessToken() {
    const token = checkoutReceipt.value?.guest_access_token;
    if (!token || !navigator.clipboard) {
        return;
    }

    try {
        await navigator.clipboard.writeText(token);
        copiedGuestToken.value = true;
        window.setTimeout(() => {
            copiedGuestToken.value = false;
        }, 2500);
    } catch {
        copiedGuestToken.value = false;
    }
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

onMounted(() => {
    fetchCart();
});
</script>

<template>
    <div>
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
            <div>
                <h1 class="h4 fw-bold text-dark mb-1">
                    {{ checkoutReceipt ? 'Pesanan Berhasil Dibuat' : (mode === 'checkout' ? 'Checkout Pesanan' : 'Keranjang Belanja') }}
                </h1>
                <p class="small text-secondary mb-0">
                    <template v-if="checkoutReceipt">
                        Stok telah dikunci untuk pesanan Anda. Simpan kode transaksi berikut untuk pelacakan.
                    </template>
                    <template v-else-if="mode === 'checkout'">
                        Periksa detail pengiriman dan ringkasan item sebelum mengunci stok pesanan.
                    </template>
                    <template v-else>
                        Atur jumlah varian atau komponen tambahan sebelum melanjutkan ke checkout.
                    </template>
                </p>
            </div>

            <div v-if="!checkoutReceipt && mode === 'cart' && hasItems" class="d-flex align-items-center gap-2">
                <button
                    type="button"
                    class="btn btn-sm btn-outline-danger rounded-3 px-3 py-2"
                    :disabled="isClearing"
                    @click="clearCart"
                >
                    <i class="fa-solid fa-trash-can me-1" aria-hidden="true"></i>
                    {{ isClearing ? 'Mengosongkan...' : 'Kosongkan Keranjang' }}
                </button>
            </div>

            <div v-if="!checkoutReceipt && mode === 'checkout'" class="d-flex align-items-center gap-2">
                <a :href="cartUrl" class="btn btn-sm btn-outline-secondary rounded-3 px-3 py-2">
                    <i class="fa-solid fa-arrow-left me-1" aria-hidden="true"></i>
                    Kembali ke Keranjang
                </a>
            </div>
        </div>

        <div v-if="actionError" class="alert alert-danger d-flex align-items-start gap-2 rounded-3 mb-4" role="alert">
            <i class="fa-solid fa-triangle-exclamation mt-1" aria-hidden="true"></i>
            <div>{{ actionError }}</div>
        </div>

        <!-- Loading State -->
        <div v-if="isLoading" class="icl-surface-card p-5 text-center" role="status">
            <div class="spinner-border text-primary mb-3" aria-hidden="true"></div>
            <p class="text-secondary small mb-0">Memuat data keranjang dari server...</p>
        </div>

        <!-- Error State -->
        <div v-else-if="loadError" class="icl-surface-card p-5 text-center" role="alert">
            <div class="rounded-circle bg-danger-subtle text-danger d-inline-flex align-items-center justify-content-center mb-3" style="width: 56px; height: 56px;" aria-hidden="true">
                <i class="fa-solid fa-circle-exclamation fa-lg"></i>
            </div>
            <h2 class="h6 fw-bold text-dark mb-1">Keranjang tidak dapat dimuat</h2>
            <p class="small text-secondary mb-3">{{ loadError }}</p>
            <button type="button" class="btn btn-primary rounded-3 px-4 py-2 fw-semibold" @click="fetchCart">
                Muat Ulang Keranjang
            </button>
        </div>

        <!-- Checkout Confirmation Receipt -->
        <div v-else-if="checkoutReceipt" class="row g-4">
            <div class="col-12 col-lg-8">
                <div class="icl-surface-card p-3 p-sm-4 mb-4">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 pb-3 mb-3 border-bottom">
                        <div class="icl-wrap-anywhere">
                            <div class="small text-secondary">Kode Checkout</div>
                            <div class="fs-5 fw-bold text-primary tabular-nums text-break">{{ checkoutReceipt.checkout.code }}</div>
                        </div>
                        <div class="text-md-end">
                            <div class="small text-secondary">Batas Reservasi Stok</div>
                            <div class="fw-semibold text-dark tabular-nums">{{ formatDateTime(checkoutReceipt.checkout.expires_at) }}</div>
                        </div>
                    </div>

                    <div v-if="checkoutReceipt.guest_access_token" class="alert alert-warning border rounded-3 mb-4">
                        <div class="fw-bold small mb-1">
                            <i class="fa-solid fa-key me-1" aria-hidden="true"></i>
                            Simpan Kode Akses Tamu Anda (Ditampilkan Sekali)
                        </div>
                        <p class="small mb-2">
                            Gunakan kode akses ini untuk memeriksa status pesanan atau membatalkan pesanan sebelum pembayaran.
                        </p>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <code class="px-2 py-1 bg-white border rounded small text-dark text-break">{{ checkoutReceipt.guest_access_token }}</code>
                            <button type="button" class="btn btn-sm btn-dark rounded-3" @click="copyGuestAccessToken">
                                <i class="fa-regular fa-copy me-1" aria-hidden="true"></i>
                                {{ copiedGuestToken ? 'Tersalin' : 'Salin Kode' }}
                            </button>
                        </div>
                    </div>

                    <div
                        v-for="order in checkoutReceipt.checkout.orders"
                        :key="order.code"
                        class="border rounded-3 p-3 mb-3"
                    >
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 pb-2 mb-3 border-bottom">
                            <div class="icl-wrap-anywhere">
                                <div class="fw-bold text-dark text-break">
                                    <i class="fa-solid fa-store text-primary me-1" aria-hidden="true"></i>
                                    {{ order.store?.name || 'Toko' }}
                                </div>
                                <div class="small text-secondary tabular-nums text-break">No. Pesanan: {{ order.code }}</div>
                            </div>
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <span
                                    class="badge rounded-pill px-3 py-2"
                                    :class="order.status === 'cancelled' ? 'bg-danger-subtle text-danger' : 'bg-success-subtle text-primary'"
                                >
                                    {{ order.status_label }}
                                </span>
                                <button
                                    v-if="order.status === 'pending'"
                                    type="button"
                                    class="btn btn-sm btn-outline-danger rounded-3"
                                    :disabled="cancellingOrderCode === order.code"
                                    @click="cancelOrder(order)"
                                >
                                    {{ cancellingOrderCode === order.code ? 'Membatalkan...' : 'Batalkan Pesanan' }}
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

                        <div class="d-flex flex-wrap justify-content-between align-items-baseline gap-2 pt-2 fw-bold">
                            <span>Total Toko</span>
                            <span class="text-primary tabular-nums ms-auto">{{ formatIdr(order.total) }}</span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12 col-lg-4">
                <div class="icl-surface-card p-3 p-sm-4">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                        <h2 class="h6 fw-bold mb-0">Pembayaran Pesanan</h2>
                        <button
                            type="button"
                            class="btn btn-sm btn-outline-secondary rounded-3"
                            :disabled="isRefreshingCheckout"
                            @click="refreshCheckoutStatus"
                        >
                            <i class="fa-solid fa-arrows-rotate me-1" aria-hidden="true"></i>
                            {{ isRefreshingCheckout ? 'Memuat...' : 'Cek Status' }}
                        </button>
                    </div>

                    <div class="d-flex flex-wrap justify-content-between align-items-baseline gap-2 pb-3 mb-3 border-bottom">
                        <span class="small text-secondary">Total Tagihan</span>
                        <strong class="fs-5 text-primary tabular-nums ms-auto">{{ formatIdr(checkoutReceipt.checkout.grand_total) }}</strong>
                    </div>

                    <div v-if="paymentError" class="alert alert-danger small py-2 px-3 rounded-3 mb-3" role="alert">
                        <i class="fa-solid fa-triangle-exclamation me-1" aria-hidden="true"></i>
                        {{ paymentError }}
                    </div>

                    <div v-if="paymentNotice" class="alert alert-success small py-2 px-3 rounded-3 mb-3" role="status">
                        <i class="fa-solid fa-circle-check me-1" aria-hidden="true"></i>
                        {{ paymentNotice }}
                    </div>

                    <div v-if="allReceiptOrdersPaid" class="alert alert-success small rounded-3 mb-3">
                        <i class="fa-solid fa-circle-check me-1" aria-hidden="true"></i>
                        Seluruh pesanan pada transaksi ini sudah berstatus lunas.
                    </div>

                    <div v-else-if="hasAwaitingVerificationOrders" class="alert alert-info small rounded-3 mb-3">
                        <i class="fa-solid fa-hourglass-half me-1" aria-hidden="true"></i>
                        Bukti transfer bank manual sudah diterima dan sedang diverifikasi oleh admin toko.
                    </div>

                    <div v-if="hasPendingReceiptOrders" class="mb-3">
                        <div class="btn-group w-100 mb-3" role="group" aria-label="Pilih metode pembayaran">
                            <button
                                type="button"
                                class="btn btn-sm py-2 fw-semibold"
                                :class="paymentMethodTab === 'midtrans' ? 'btn-primary' : 'btn-outline-secondary'"
                                @click="paymentMethodTab = 'midtrans'"
                            >
                                Midtrans Snap
                            </button>
                            <button
                                type="button"
                                class="btn btn-sm py-2 fw-semibold"
                                :class="paymentMethodTab === 'manual' ? 'btn-primary' : 'btn-outline-secondary'"
                                @click="paymentMethodTab = 'manual'"
                            >
                                Transfer Manual
                            </button>
                        </div>

                        <div v-if="paymentMethodTab === 'midtrans'">
                            <p class="small text-secondary mb-3">
                                Bayar instan dengan Virtual Account, QRIS, e-wallet, atau kartu melalui sesi pembayaran Midtrans Snap.
                            </p>

                            <div v-if="midtransPayment && midtransPayment.redirect_url" class="border rounded-3 p-3 bg-light-subtle mb-3">
                                <div class="small text-secondary mb-1">ID Transaksi Gateway</div>
                                <div class="small fw-semibold text-dark tabular-nums text-break mb-2">{{ midtransPayment.external_order_id }}</div>
                                <div class="d-grid gap-2">
                                    <a
                                        :href="midtransPayment.redirect_url"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="btn btn-primary rounded-3 py-2 fw-semibold"
                                    >
                                        Buka Halaman Pembayaran Midtrans
                                    </a>
                                    <button
                                        type="button"
                                        class="btn btn-sm btn-outline-secondary rounded-3"
                                        :disabled="isInitiatingMidtrans"
                                        @click="initiateMidtransPayment(true)"
                                    >
                                        Buat Ulang Tautan Pembayaran
                                    </button>
                                </div>
                            </div>

                            <button
                                v-else
                                type="button"
                                class="btn btn-primary w-100 rounded-3 py-2 fw-semibold"
                                :disabled="isInitiatingMidtrans"
                                @click="initiateMidtransPayment(false)"
                            >
                                <span v-if="isInitiatingMidtrans" class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>
                                {{ isInitiatingMidtrans ? 'Menyiapkan Midtrans...' : 'Bayar via Midtrans Snap' }}
                            </button>
                        </div>

                        <form v-else class="d-flex flex-column gap-3" @submit.prevent="uploadManualTransferProof">
                            <div class="border rounded-3 p-3 bg-light-subtle small icl-last-mb-0">
                                <div class="fw-semibold text-dark mb-2">Rekening Tujuan Transfer</div>
                                <div
                                    v-for="bank in manualTransferBanks"
                                    :key="bank.bank_code"
                                    class="pb-2 mb-2 border-bottom text-break"
                                >
                                    <div class="fw-semibold text-primary">{{ bank.bank_name }}</div>
                                    <div class="fw-bold text-dark tabular-nums">{{ bank.account_number }}</div>
                                    <div class="text-secondary">a.n. {{ bank.account_holder }}</div>
                                </div>
                            </div>

                            <div>
                                <label for="manualBankName" class="form-label small fw-semibold mb-1">Bank Pengirim</label>
                                <input
                                    id="manualBankName"
                                    v-model="manualForm.bank_name"
                                    type="text"
                                    maxlength="80"
                                    class="form-control form-control-sm"
                                    placeholder="Contoh: BCA / Mandiri / BRI"
                                />
                            </div>

                            <div>
                                <label for="manualSenderName" class="form-label small fw-semibold mb-1">Nama Pemilik Rekening</label>
                                <input
                                    id="manualSenderName"
                                    v-model="manualForm.sender_name"
                                    type="text"
                                    maxlength="120"
                                    class="form-control form-control-sm"
                                    placeholder="Nama pada rekening pengirim"
                                />
                            </div>

                            <div>
                                <label for="manualProofFile" class="form-label small fw-semibold mb-1">Unggah Bukti Transfer (JPG, PNG, WebP, atau PDF maks. 5MB)</label>
                                <input
                                    id="manualProofFile"
                                    type="file"
                                    accept="image/jpeg,image/png,image/webp,application/pdf"
                                    class="form-control form-control-sm"
                                    required
                                    @change="handleProofFileChange"
                                />
                            </div>

                            <div>
                                <label for="manualTransferNote" class="form-label small fw-semibold mb-1">Catatan (Opsional)</label>
                                <input
                                    id="manualTransferNote"
                                    v-model="manualForm.transfer_note"
                                    type="text"
                                    maxlength="255"
                                    class="form-control form-control-sm"
                                    placeholder="Nomor referensi atau catatan transfer"
                                />
                            </div>

                            <button
                                type="submit"
                                class="btn btn-primary w-100 rounded-3 py-2 fw-semibold"
                                :disabled="isUploadingProof || !proofFile"
                            >
                                <span v-if="isUploadingProof" class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>
                                {{ isUploadingProof ? 'Mengunggah Bukti...' : 'Kirim Bukti Transfer' }}
                            </button>
                        </form>
                    </div>

                    <div class="d-grid gap-2 pt-3 border-top">
                        <a :href="catalogUrl" class="btn btn-outline-primary rounded-3 py-2 fw-semibold">
                            Lanjut Belanja di Katalog
                        </a>
                        <a v-if="user" :href="accountUrl" class="btn btn-outline-secondary btn-sm rounded-3 py-2">
                            Buka Halaman Akun
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Empty Cart State -->
        <div v-else-if="!hasItems" class="icl-surface-card p-5 text-center">
            <div class="rounded-circle bg-light d-inline-flex align-items-center justify-content-center mb-3" style="width: 68px; height: 68px;" aria-hidden="true">
                <i class="fa-solid fa-cart-shopping fa-xl text-primary"></i>
            </div>
            <h2 class="h5 fw-bold text-dark mb-1">Keranjang belanja masih kosong</h2>
            <p class="small text-secondary mb-4">
                Tambahkan produk beserta varian atau komponen tambahan dari katalog untuk mulai membuat pesanan.
            </p>
            <a :href="catalogUrl" class="btn btn-primary rounded-3 px-4 py-2 fw-semibold">
                Jelajahi Katalog Produk
            </a>
        </div>

        <!-- Cart Mode -->
        <div v-else-if="mode === 'cart'" class="row g-4 align-items-start">
            <div class="col-12 col-lg-8 col-xl-9">
                <div
                    v-for="group in storeGroups"
                    :key="group.store?.id || 0"
                    class="icl-surface-card p-3 p-md-4 mb-3"
                >
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 pb-3 mb-3 border-bottom">
                        <div class="fw-bold text-dark d-flex align-items-center gap-2 icl-wrap-anywhere">
                            <i class="fa-solid fa-store text-primary flex-shrink-0" aria-hidden="true"></i>
                            <span>{{ group.store?.name || 'Toko' }}</span>
                        </div>
                        <span class="small text-secondary tabular-nums">
                            {{ group.total_qty }} item &bull; {{ group.total_weight_grams }} g
                        </span>
                    </div>

                    <div
                        v-for="item in group.items"
                        :key="item.id"
                        class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 py-3 border-bottom"
                    >
                        <div class="d-flex align-items-start gap-3 flex-grow-1 min-w-0">
                            <img
                                v-if="item.thumbnail_url"
                                :src="item.thumbnail_url"
                                :alt="item.product_name"
                                width="72"
                                height="72"
                                class="rounded-3 border object-fit-cover flex-shrink-0"
                            />
                            <div
                                v-else
                                class="rounded-3 border bg-light d-flex align-items-center justify-content-center text-secondary flex-shrink-0"
                                style="width: 72px; height: 72px;"
                                aria-hidden="true"
                            >
                                <i class="fa-regular fa-image"></i>
                            </div>

                            <div class="icl-wrap-anywhere flex-grow-1">
                                <a :href="`/products/${item.product_slug}`" class="fw-semibold text-dark text-decoration-none d-block text-break">
                                    {{ item.product_name }}
                                </a>
                                <div class="small text-secondary tabular-nums text-break">
                                    SKU: {{ item.sku }} &bull; {{ formatIdr(item.effective_unit_price) }}/unit
                                </div>
                                <div v-if="item.addons && item.addons.length > 0" class="d-flex flex-wrap gap-1 mt-1">
                                    <span
                                        v-for="addon in item.addons"
                                        :key="addon.id"
                                        class="badge icl-badge-wrap text-bg-light border text-secondary fw-normal"
                                    >
                                        + {{ addon.label }} ({{ formatIdr(addon.price) }})
                                    </span>
                                </div>
                                <div v-if="!item.in_stock" class="small text-danger fw-semibold mt-1">
                                    <i class="fa-solid fa-triangle-exclamation me-1" aria-hidden="true"></i>
                                    Stok tersedia saat ini: {{ item.available_stock }}. Sesuaikan jumlah agar dapat checkout.
                                </div>
                            </div>
                        </div>

                        <div class="d-flex flex-wrap align-items-center justify-content-between justify-content-md-end gap-2 gap-sm-3 flex-shrink-0">
                            <div class="btn-group" role="group" :aria-label="`Atur jumlah ${item.product_name}`">
                                <button
                                    type="button"
                                    class="btn btn-outline-secondary icl-touch-btn"
                                    aria-label="Kurangi jumlah"
                                    :disabled="mutatingItemId === item.id"
                                    @click="updateQty(item, item.qty - 1)"
                                >
                                    <i class="fa-solid fa-minus" aria-hidden="true"></i>
                                </button>
                                <span class="btn btn-light border-top border-bottom px-3 d-inline-flex align-items-center fw-semibold tabular-nums" style="pointer-events: none;">
                                    {{ item.qty }}
                                </span>
                                <button
                                    type="button"
                                    class="btn btn-outline-secondary icl-touch-btn"
                                    aria-label="Tambah jumlah"
                                    :disabled="mutatingItemId === item.id || item.qty >= item.available_stock"
                                    @click="updateQty(item, item.qty + 1)"
                                >
                                    <i class="fa-solid fa-plus" aria-hidden="true"></i>
                                </button>
                            </div>

                            <div class="text-end ms-auto ms-md-0">
                                <div class="fw-bold text-primary tabular-nums">{{ formatIdr(item.subtotal) }}</div>
                                <div class="small text-secondary tabular-nums">{{ item.total_weight_grams }} g</div>
                            </div>

                            <button
                                type="button"
                                class="btn btn-outline-danger icl-touch-btn rounded-3"
                                :aria-label="`Hapus ${item.product_name}`"
                                :disabled="mutatingItemId === item.id"
                                @click="updateQty(item, 0)"
                            >
                                <i class="fa-solid fa-trash-can" aria-hidden="true"></i>
                            </button>
                        </div>
                    </div>

                    <div class="d-flex flex-wrap justify-content-between align-items-baseline gap-2 pt-3 small">
                        <span class="text-secondary">Subtotal Toko</span>
                        <strong class="text-dark tabular-nums ms-auto">{{ formatIdr(group.subtotal) }}</strong>
                    </div>
                </div>
            </div>

            <aside class="col-12 col-lg-4 col-xl-3">
                <div class="icl-filter-card p-3 p-sm-4">
                    <h2 class="h6 fw-bold mb-3">Ringkasan Belanja</h2>
                    <div class="d-flex flex-wrap justify-content-between align-items-baseline gap-2 small text-secondary mb-2">
                        <span>Total Item</span>
                        <span class="text-dark fw-semibold tabular-nums ms-auto">{{ cart.total_qty }} unit</span>
                    </div>
                    <div class="d-flex flex-wrap justify-content-between align-items-baseline gap-2 small text-secondary mb-3 pb-3 border-bottom">
                        <span>Total Berat Kirim</span>
                        <span class="text-dark fw-semibold tabular-nums ms-auto">{{ cart.total_weight_grams }} g</span>
                    </div>
                    <div class="d-flex flex-wrap justify-content-between align-items-baseline gap-2 mb-3">
                        <span class="fw-semibold">Subtotal</span>
                        <strong class="fs-5 text-primary tabular-nums ms-auto">{{ formatIdr(cart.subtotal) }}</strong>
                    </div>

                    <div v-if="!canProceedCheckout" class="alert alert-warning small py-2 px-3 mb-3">
                        <i class="fa-solid fa-triangle-exclamation me-1" aria-hidden="true"></i>
                        Sesuaikan jumlah item yang melebihi stok sebelum melanjutkan ke checkout.
                    </div>

                    <div class="d-grid gap-2">
                        <a
                            v-if="canProceedCheckout"
                            :href="checkoutUrl"
                            class="btn btn-primary rounded-3 py-2 fw-semibold"
                        >
                            Lanjut ke Checkout
                        </a>
                        <button
                            v-else
                            type="button"
                            class="btn btn-primary rounded-3 py-2 fw-semibold"
                            disabled
                        >
                            Lanjut ke Checkout
                        </button>
                        <a :href="catalogUrl" class="btn btn-outline-secondary btn-sm rounded-3 py-2">
                            Tambah Produk Lain
                        </a>
                    </div>
                </div>
            </aside>
        </div>

        <!-- Checkout Mode -->
        <form v-else class="row g-4 align-items-start" novalidate @submit.prevent="submitCheckout">
            <div class="col-12 col-lg-7 col-xl-8">
                <div v-if="!user" class="alert alert-light border rounded-3 d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4 small">
                    <span>
                        <i class="fa-regular fa-user text-primary me-1" aria-hidden="true"></i>
                        Sudah punya akun? Masuk agar pesanan dan keranjang Anda tersimpan otomatis.
                    </span>
                    <a :href="loginUrl" class="btn btn-sm btn-outline-primary rounded-3 fw-semibold">
                        Masuk Akun
                    </a>
                </div>

                <!-- Buyer Details -->
                <div class="icl-surface-card p-3 p-sm-4 mb-4">
                    <h2 class="h6 fw-bold mb-3">1. Data Pemesan</h2>
                    <div class="row g-3">
                        <div class="col-12 col-md-4">
                            <label for="chkCustomerName" class="form-label small fw-semibold">Nama Lengkap</label>
                            <input
                                id="chkCustomerName"
                                v-model="form.customer.name"
                                type="text"
                                class="form-control"
                                :class="{ 'is-invalid': fieldError('customer.name') }"
                                placeholder="Nama lengkap pemesan"
                                required
                            />
                            <div v-if="fieldError('customer.name')" class="invalid-feedback">{{ fieldError('customer.name') }}</div>
                        </div>

                        <div class="col-12 col-md-4">
                            <label for="chkCustomerEmail" class="form-label small fw-semibold">Email</label>
                            <input
                                id="chkCustomerEmail"
                                v-model="form.customer.email"
                                type="email"
                                class="form-control"
                                :class="{ 'is-invalid': fieldError('customer.email') }"
                                placeholder="email@contoh.com"
                                required
                            />
                            <div v-if="fieldError('customer.email')" class="invalid-feedback">{{ fieldError('customer.email') }}</div>
                        </div>

                        <div class="col-12 col-md-4">
                            <label for="chkCustomerPhone" class="form-label small fw-semibold">Nomor WhatsApp / HP</label>
                            <input
                                id="chkCustomerPhone"
                                v-model="form.customer.phone"
                                type="tel"
                                class="form-control tabular-nums"
                                :class="{ 'is-invalid': fieldError('customer.phone') }"
                                placeholder="0812xxxxxxxx"
                                required
                            />
                            <div v-if="fieldError('customer.phone')" class="invalid-feedback">{{ fieldError('customer.phone') }}</div>
                        </div>
                    </div>
                </div>

                <!-- Fulfillment & Address -->
                <div class="icl-surface-card p-3 p-sm-4 mb-4">
                    <h2 class="h6 fw-bold mb-3">2. Metode Pemenuhan &amp; Alamat</h2>

                    <div class="d-flex flex-wrap gap-2 mb-3" role="radiogroup" aria-label="Pilih metode pemenuhan">
                        <label
                            class="border rounded-3 px-3 py-2 d-inline-flex align-items-center gap-2 small fw-semibold"
                            :class="form.fulfillment_type === 'delivery' ? 'border-primary bg-success-subtle text-primary' : 'bg-white'"
                        >
                            <input
                                v-model="form.fulfillment_type"
                                type="radio"
                                value="delivery"
                                class="form-check-input mt-0"
                            />
                            <span>Kirim Ekspedisi</span>
                        </label>

                        <label
                            v-if="allStoresSupportPickup"
                            class="border rounded-3 px-3 py-2 d-inline-flex align-items-center gap-2 small fw-semibold"
                            :class="form.fulfillment_type === 'pickup' ? 'border-primary bg-success-subtle text-primary' : 'bg-white'"
                        >
                            <input
                                v-model="form.fulfillment_type"
                                type="radio"
                                value="pickup"
                                class="form-check-input mt-0"
                            />
                            <span>Ambil di Toko</span>
                        </label>
                    </div>

                    <div v-if="form.fulfillment_type === 'delivery'">
                        <div v-if="addresses.length > 0" class="mb-3">
                            <label for="chkSavedAddress" class="form-label small fw-semibold">Pilih Alamat Tersimpan</label>
                            <select id="chkSavedAddress" v-model="selectedAddressId" class="form-select">
                                <option v-for="addr in addresses" :key="addr.id" :value="String(addr.id)">
                                    {{ addr.label }} - {{ addr.recipient_name }} ({{ addr.city }}, {{ addr.postal_code }})
                                </option>
                                <option value="new">Gunakan Alamat Pengiriman Baru</option>
                            </select>
                        </div>

                        <div v-if="selectedAddressId === 'new'" class="row g-3">
                            <div class="col-12 col-md-6">
                                <label for="chkRecipientName" class="form-label small fw-semibold">Nama Penerima</label>
                                <input
                                    id="chkRecipientName"
                                    v-model="form.address.recipient_name"
                                    type="text"
                                    class="form-control"
                                    :class="{ 'is-invalid': fieldError('address.recipient_name') }"
                                    placeholder="Nama penerima paket"
                                    required
                                />
                                <div v-if="fieldError('address.recipient_name')" class="invalid-feedback">{{ fieldError('address.recipient_name') }}</div>
                            </div>

                            <div class="col-12 col-md-6">
                                <label for="chkRecipientPhone" class="form-label small fw-semibold">Nomor HP Penerima</label>
                                <input
                                    id="chkRecipientPhone"
                                    v-model="form.address.phone"
                                    type="tel"
                                    class="form-control tabular-nums"
                                    :class="{ 'is-invalid': fieldError('address.phone') }"
                                    placeholder="0812xxxxxxxx"
                                    required
                                />
                                <div v-if="fieldError('address.phone')" class="invalid-feedback">{{ fieldError('address.phone') }}</div>
                            </div>

                            <div class="col-12">
                                <label for="chkAddressLine" class="form-label small fw-semibold">Alamat Lengkap</label>
                                <textarea
                                    id="chkAddressLine"
                                    v-model="form.address.address_line"
                                    rows="2"
                                    class="form-control"
                                    :class="{ 'is-invalid': fieldError('address.address_line') }"
                                    placeholder="Nama jalan, nomor rumah, RT/RW, patokan"
                                    required
                                ></textarea>
                                <div v-if="fieldError('address.address_line')" class="invalid-feedback">{{ fieldError('address.address_line') }}</div>
                            </div>

                            <div class="col-12 col-md-4">
                                <label for="chkProvince" class="form-label small fw-semibold">Provinsi</label>
                                <input
                                    id="chkProvince"
                                    v-model="form.address.province"
                                    type="text"
                                    class="form-control"
                                    :class="{ 'is-invalid': fieldError('address.province') }"
                                    placeholder="Contoh: Jawa Barat"
                                    required
                                />
                                <div v-if="fieldError('address.province')" class="invalid-feedback">{{ fieldError('address.province') }}</div>
                            </div>

                            <div class="col-12 col-md-4">
                                <label for="chkCity" class="form-label small fw-semibold">Kota / Kabupaten</label>
                                <input
                                    id="chkCity"
                                    v-model="form.address.city"
                                    type="text"
                                    class="form-control"
                                    :class="{ 'is-invalid': fieldError('address.city') }"
                                    placeholder="Contoh: Bandung"
                                    required
                                />
                                <div v-if="fieldError('address.city')" class="invalid-feedback">{{ fieldError('address.city') }}</div>
                            </div>

                            <div class="col-12 col-md-4">
                                <label for="chkDistrict" class="form-label small fw-semibold">Kecamatan</label>
                                <input
                                    id="chkDistrict"
                                    v-model="form.address.district"
                                    type="text"
                                    class="form-control"
                                    placeholder="Opsional"
                                />
                            </div>

                            <div class="col-12 col-md-4">
                                <label for="chkPostalCode" class="form-label small fw-semibold">Kode Pos</label>
                                <input
                                    id="chkPostalCode"
                                    v-model="form.address.postal_code"
                                    type="text"
                                    class="form-control tabular-nums"
                                    :class="{ 'is-invalid': fieldError('address.postal_code') }"
                                    placeholder="Contoh: 40111"
                                    required
                                />
                                <div v-if="fieldError('address.postal_code')" class="invalid-feedback">{{ fieldError('address.postal_code') }}</div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Per-Store Notes -->
                <div class="icl-surface-card p-3 p-sm-4 icl-last-mb-0">
                    <h2 class="h6 fw-bold mb-3">3. Catatan untuk Toko (Opsional)</h2>
                    <div v-for="group in storeGroups" :key="group.store?.id || 0" class="mb-3">
                        <label :for="`storeNote-${group.store?.id}`" class="form-label small fw-semibold">
                            Catatan untuk {{ group.store?.name }}
                        </label>
                        <input
                            :id="`storeNote-${group.store?.id}`"
                            v-model="form.store_notes[group.store.id]"
                            type="text"
                            maxlength="255"
                            class="form-control form-control-sm"
                            placeholder="Contoh: Mohon pasang RAM sekalian sebelum dikirim"
                        />
                    </div>
                </div>
            </div>

            <!-- Sticky Checkout Summary -->
            <aside class="col-12 col-lg-5 col-xl-4">
                <div class="icl-filter-card p-3 p-sm-4">
                    <h2 class="h6 fw-bold mb-3">Ringkasan Pesanan</h2>

                    <div
                        v-for="group in storeGroups"
                        :key="group.store?.id || 0"
                        class="mb-3 pb-2 border-bottom"
                    >
                        <div class="small fw-bold text-dark mb-2 d-flex align-items-center gap-1 icl-wrap-anywhere">
                            <i class="fa-solid fa-store text-primary flex-shrink-0" aria-hidden="true"></i>
                            <span>{{ group.store?.name }}</span>
                        </div>
                        <div
                            v-for="item in group.items"
                            :key="item.id"
                            class="d-flex flex-wrap justify-content-between align-items-start gap-2 small py-2 border-top border-light-subtle"
                        >
                            <div class="icl-wrap-anywhere flex-grow-1">
                                <div class="text-dark fw-semibold text-break lh-sm">{{ item.product_name }}</div>
                                <div class="text-secondary tabular-nums mt-1" style="font-size: 0.78rem;">
                                    {{ item.qty }}x {{ formatIdr(item.effective_unit_price) }}
                                </div>
                                <div v-if="item.addons && item.addons.length > 0" class="d-flex flex-wrap gap-1 mt-1">
                                    <span
                                        v-for="addon in item.addons"
                                        :key="addon.id"
                                        class="badge icl-badge-wrap text-bg-light border text-secondary fw-normal"
                                        style="font-size: 0.72rem;"
                                    >
                                        + {{ addon.label }}
                                    </span>
                                </div>
                            </div>
                            <span class="fw-bold text-dark tabular-nums flex-shrink-0 ms-auto text-end">
                                {{ formatIdr(item.subtotal) }}
                            </span>
                        </div>
                    </div>

                    <div class="d-flex flex-wrap justify-content-between align-items-baseline gap-2 small text-secondary mb-2">
                        <span>Total Item ({{ cart.total_qty }} unit)</span>
                        <span class="tabular-nums text-dark fw-medium ms-auto">{{ formatIdr(cart.subtotal) }}</span>
                    </div>
                    <div class="d-flex flex-wrap justify-content-between align-items-baseline gap-2 small text-secondary mb-3 pb-3 border-bottom">
                        <span>Estimasi Ongkir</span>
                        <span class="tabular-nums ms-auto">Rp 0 (Fase 5)</span>
                    </div>
                    <div class="d-flex flex-wrap justify-content-between align-items-baseline gap-2 mb-3">
                        <span class="fw-bold">Total Pembayaran</span>
                        <strong class="fs-5 text-primary tabular-nums ms-auto">{{ formatIdr(cart.subtotal) }}</strong>
                    </div>

                    <button
                        type="submit"
                        class="btn btn-primary w-100 rounded-3 py-2 fw-semibold"
                        :disabled="isSubmittingCheckout || !canProceedCheckout"
                    >
                        <span v-if="isSubmittingCheckout" class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>
                        <i v-else class="fa-solid fa-lock me-2" aria-hidden="true"></i>
                        {{ isSubmittingCheckout ? 'Mengunci Stok & Membuat Pesanan...' : 'Buat Pesanan & Kunci Stok' }}
                    </button>
                </div>
            </aside>
        </form>
    </div>
</template>
