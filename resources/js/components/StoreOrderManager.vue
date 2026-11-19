<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import apiClient from '../lib/apiClient';
import { formatIdr } from '../lib/money';
import { safeMediaUrl } from '../lib/urlSafety';

const props = defineProps({
    store: {
        type: Object,
        required: true,
    },
    apiBaseUrl: {
        type: String,
        required: true,
    },
});

const canVerifyAndRefund = computed(() => ['owner', 'admin'].includes(props.store?.role));
const activeTab = ref('orders');

// Store orders state
const orders = ref([]);
const ordersMeta = ref(null);
const loadingOrders = ref(false);
const orderFilterStatus = ref('');
const orderSearchQuery = ref('');
const selectedOrder = ref(null);
const loadingDetail = ref(false);
const actionError = ref('');
const actionSuccess = ref('');
const mutatingAction = ref(false);

const packNote = ref('');
const shipForm = reactive({
    courier: 'jne',
    service: 'REG',
    tracking_number: '',
    note: '',
});
const refundForm = reactive({
    reason: '',
    restock_items: false,
});

// Manual payments verification state (owner & admin only)
const manualPayments = ref([]);
const paymentsMeta = ref(null);
const paymentStatusFilter = ref('pending');
const loadingPayments = ref(false);
const paymentError = ref('');
const paymentSuccess = ref('');
const verifyNoteById = reactive({});
const verifyingPaymentId = ref(null);
const proofPreviewUrl = ref('');
const proofPreviewPaymentId = ref(null);

const statusOptions = [
    { value: '', label: 'Semua Status' },
    { value: 'pending', label: 'Menunggu Pembayaran' },
    { value: 'awaiting_verification', label: 'Menunggu Verifikasi' },
    { value: 'paid', label: 'Sudah Dibayar' },
    { value: 'packed', label: 'Sedang Dikemas' },
    { value: 'shipped', label: 'Dikirim' },
    { value: 'completed', label: 'Selesai' },
    { value: 'refunded', label: 'Dana Dikembalikan' },
    { value: 'cancelled', label: 'Dibatalkan' },
];

function badgeClassForStatus(status) {
    if (status === 'paid' || status === 'completed') {
        return 'bg-success-subtle text-primary';
    }
    if (status === 'packed' || status === 'shipped' || status === 'awaiting_verification') {
        return 'bg-warning-subtle text-warning-emphasis';
    }
    if (status === 'cancelled' || status === 'expired' || status === 'refunded') {
        return 'bg-danger-subtle text-danger';
    }

    return 'bg-light border text-dark';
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

async function fetchOrders(page = 1) {
    loadingOrders.value = true;
    actionError.value = '';

    try {
        const params = { page, per_page: 12 };
        if (orderFilterStatus.value) {
            params.status = orderFilterStatus.value;
        }
        if (orderSearchQuery.value.trim()) {
            params.q = orderSearchQuery.value.trim();
        }
        const res = await apiClient.get(`${props.apiBaseUrl}/orders`, { params });
        orders.value = Array.isArray(res.data?.data) ? res.data.data : [];
        ordersMeta.value = res.data?.meta ?? null;
    } catch (err) {
        actionError.value = err?.message || 'Gagal memuat pesanan toko.';
    } finally {
        loadingOrders.value = false;
    }
}

async function selectOrder(order) {
    selectedOrder.value = order;
    packNote.value = '';
    refundForm.reason = '';
    refundForm.restock_items = order.status === 'shipped';
    shipForm.courier = order.courier_snapshot?.courier || order.shipment?.courier || 'jne';
    shipForm.service = order.courier_snapshot?.service || order.shipment?.service || 'REG';
    shipForm.tracking_number = order.shipment?.tracking_number || '';
    shipForm.note = '';
    actionError.value = '';
    actionSuccess.value = '';

    loadingDetail.value = true;
    try {
        const res = await apiClient.get(`${props.apiBaseUrl}/orders/${order.id}`);
        if (res.data?.data) {
            selectedOrder.value = res.data.data;
        }
    } catch (err) {
        actionError.value = err?.message || 'Gagal memuat detail pesanan.';
    } finally {
        loadingDetail.value = false;
    }
}

async function markPacked() {
    if (!selectedOrder.value || mutatingAction.value) {
        return;
    }

    mutatingAction.value = true;
    actionError.value = '';
    actionSuccess.value = '';

    try {
        const res = await apiClient.post(`${props.apiBaseUrl}/orders/${selectedOrder.value.id}/pack`, {
            note: packNote.value.trim() || null,
        });
        selectedOrder.value = res.data?.data ?? selectedOrder.value;
        actionSuccess.value = 'Status pesanan diperbarui menjadi Sedang Dikemas.';
        await fetchOrders(ordersMeta.value?.current_page || 1);
    } catch (err) {
        actionError.value = err?.message || 'Gagal memperbarui status pengemasan.';
    } finally {
        mutatingAction.value = false;
    }
}

async function shipSelectedOrder() {
    if (!selectedOrder.value || mutatingAction.value) {
        return;
    }

    mutatingAction.value = true;
    actionError.value = '';
    actionSuccess.value = '';

    try {
        const res = await apiClient.post(`${props.apiBaseUrl}/orders/${selectedOrder.value.id}/ship`, {
            courier: shipForm.courier,
            service: shipForm.service || null,
            tracking_number: shipForm.tracking_number,
            note: shipForm.note.trim() || null,
        });
        selectedOrder.value = res.data?.data ?? selectedOrder.value;
        actionSuccess.value = 'Nomor resi berhasil disimpan dan stok fisik telah dikurangi atomik.';
        await fetchOrders(ordersMeta.value?.current_page || 1);
    } catch (err) {
        actionError.value = err?.message || 'Gagal mengirim pesanan.';
    } finally {
        mutatingAction.value = false;
    }
}

async function syncOrderTracking() {
    if (!selectedOrder.value || mutatingAction.value) {
        return;
    }

    mutatingAction.value = true;
    actionError.value = '';
    actionSuccess.value = '';

    try {
        const res = await apiClient.post(`${props.apiBaseUrl}/orders/${selectedOrder.value.id}/sync-tracking`);
        if (res.data?.data?.order) {
            selectedOrder.value = res.data.data.order;
        }
        actionSuccess.value = `Status tracking disinkronkan (${res.data?.data?.tracking?.status || 'OK'}).`;
        await fetchOrders(ordersMeta.value?.current_page || 1);
    } catch (err) {
        actionError.value = err?.message || 'Gagal menyinkronkan tracking pengiriman.';
    } finally {
        mutatingAction.value = false;
    }
}

async function submitRefund() {
    if (!selectedOrder.value || mutatingAction.value || !canVerifyAndRefund.value) {
        return;
    }

    mutatingAction.value = true;
    actionError.value = '';
    actionSuccess.value = '';

    try {
        const res = await apiClient.post(`${props.apiBaseUrl}/orders/${selectedOrder.value.id}/refund`, {
            reason: refundForm.reason,
            restock_items: selectedOrder.value.status === 'shipped' ? Boolean(refundForm.restock_items) : false,
        });
        selectedOrder.value = res.data?.data ?? selectedOrder.value;
        actionSuccess.value = 'Pesanan berhasil diproses sebagai Dana Dikembalikan (Refund).';
        await fetchOrders(ordersMeta.value?.current_page || 1);
    } catch (err) {
        actionError.value = err?.message || 'Gagal memproses refund pesanan.';
    } finally {
        mutatingAction.value = false;
    }
}

async function fetchManualPayments(page = 1) {
    if (!canVerifyAndRefund.value) {
        return;
    }

    loadingPayments.value = true;
    paymentError.value = '';
    try {
        const params = { page, per_page: 12 };
        if (paymentStatusFilter.value) {
            params.status = paymentStatusFilter.value;
        }
        const res = await apiClient.get(`${props.apiBaseUrl}/payments/manual`, { params });
        manualPayments.value = Array.isArray(res.data?.data) ? res.data.data : [];
        paymentsMeta.value = res.data?.meta ?? null;
    } catch (err) {
        paymentError.value = err?.message || 'Gagal memuat daftar pembayaran manual.';
    } finally {
        loadingPayments.value = false;
    }
}

async function openProofPreview(payment) {
    closeProofPreview();
    paymentError.value = '';

    try {
        const res = await apiClient.get(`${props.apiBaseUrl}/payments/${payment.id}/proof`, {
            responseType: 'blob',
        });
        const blobUrl = URL.createObjectURL(res.data);
        proofPreviewUrl.value = blobUrl;
        proofPreviewPaymentId.value = payment.id;
    } catch (err) {
        paymentError.value = err?.message || 'Gagal mengunduh file bukti transfer.';
    }
}

function closeProofPreview() {
    if (proofPreviewUrl.value) {
        URL.revokeObjectURL(proofPreviewUrl.value);
    }
    proofPreviewUrl.value = '';
    proofPreviewPaymentId.value = null;
}

async function verifyPayment(payment, decision) {
    if (!canVerifyAndRefund.value || verifyingPaymentId.value) {
        return;
    }

    verifyingPaymentId.value = payment.id;
    paymentError.value = '';
    paymentSuccess.value = '';

    try {
        await apiClient.post(`${props.apiBaseUrl}/payments/${payment.id}/verify`, {
            decision,
            note: (verifyNoteById[payment.id] || '').trim() || null,
        });
        paymentSuccess.value = decision === 'approve'
            ? 'Transfer manual disetujui dan status pesanan menjadi Sudah Dibayar.'
            : 'Transfer manual ditolak dan pembeli dapat mengunggah ulang bukti.';
        await fetchManualPayments(paymentsMeta.value?.current_page || 1);
        await fetchOrders(ordersMeta.value?.current_page || 1);
    } catch (err) {
        paymentError.value = err?.message || 'Gagal memverifikasi pembayaran.';
    } finally {
        verifyingPaymentId.value = null;
    }
}

onMounted(() => {
    fetchOrders();
});
</script>

<template>
    <div class="icl-surface-card p-3 p-sm-4">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 pb-3 mb-3 border-bottom">
            <div class="d-flex flex-wrap gap-2" role="tablist">
                <button
                    type="button"
                    role="tab"
                    class="btn btn-sm rounded-3 fw-semibold"
                    :class="activeTab === 'orders' ? 'btn-primary' : 'btn-outline-secondary'"
                    @click="activeTab = 'orders'"
                >
                    <i class="fa-solid fa-box-open me-1" aria-hidden="true"></i>
                    Pesanan &amp; Pengiriman
                </button>
                <button
                    v-if="canVerifyAndRefund"
                    type="button"
                    role="tab"
                    class="btn btn-sm rounded-3 fw-semibold"
                    :class="activeTab === 'manual-payments' ? 'btn-primary' : 'btn-outline-secondary'"
                    @click="activeTab = 'manual-payments'; fetchManualPayments(1);"
                >
                    <i class="fa-solid fa-money-check-dollar me-1" aria-hidden="true"></i>
                    Verifikasi Transfer Manual
                </button>
            </div>
        </div>

        <!-- TAB 1: ORDERS & FULFILLMENT -->
        <div v-if="activeTab === 'orders'" class="row g-4">
            <div class="col-12 col-xl-7">
                <form class="row g-2 mb-3" @submit.prevent="fetchOrders(1)">
                    <div class="col-12 col-sm-5">
                        <label for="storeOrderSearch" class="visually-hidden">Cari order atau pelanggan</label>
                        <input
                            id="storeOrderSearch"
                            v-model="orderSearchQuery"
                            type="search"
                            class="form-control form-control-sm"
                            placeholder="Cari No. Order / Checkout / Nama..."
                        />
                    </div>
                    <div class="col-12 col-sm-4">
                        <label for="storeOrderFilter" class="visually-hidden">Filter status</label>
                        <select
                            id="storeOrderFilter"
                            v-model="orderFilterStatus"
                            class="form-select form-select-sm"
                            @change="fetchOrders(1)"
                        >
                            <option v-for="opt in statusOptions" :key="opt.value" :value="opt.value">{{ opt.label }}</option>
                        </select>
                    </div>
                    <div class="col-12 col-sm-3 d-grid">
                        <button type="submit" class="btn btn-sm btn-outline-primary rounded-3 fw-semibold">Cari</button>
                    </div>
                </form>

                <div v-if="loadingOrders" class="text-center py-4 small text-secondary">
                    <div class="spinner-border spinner-border-sm text-primary me-2" aria-hidden="true"></div>
                    Memuat daftar pesanan...
                </div>

                <div v-else-if="orders.length === 0" class="rounded-3 bg-light p-4 text-center small text-secondary">
                    Belum ada pesanan untuk filter ini.
                </div>

                <div v-else class="d-flex flex-column gap-2">
                    <button
                        v-for="ord in orders"
                        :key="ord.id"
                        type="button"
                        class="text-start border rounded-3 p-3 bg-white w-100"
                        :class="selectedOrder?.id === ord.id ? 'border-primary bg-success-subtle' : ''"
                        @click="selectOrder(ord)"
                    >
                        <div class="d-flex flex-wrap align-items-start justify-content-between gap-2">
                            <div class="icl-wrap-anywhere">
                                <div class="fw-bold text-dark tabular-nums">{{ ord.code }}</div>
                                <div class="small text-secondary">
                                    {{ ord.customer?.name || 'Pelanggan' }} &bull; {{ formatDateTime(ord.created_at) }}
                                </div>
                            </div>
                            <span class="badge icl-badge-wrap rounded-pill px-2 py-1" :class="badgeClassForStatus(ord.status)">
                                {{ ord.status_label }}
                            </span>
                        </div>
                        <div class="d-flex flex-wrap justify-content-between align-items-baseline gap-2 mt-2 small">
                            <span class="text-secondary">
                                {{ ord.fulfillment_label }}
                                <template v-if="ord.shipment?.tracking_number"> &bull; Resi: {{ ord.shipment.tracking_number }}</template>
                            </span>
                            <strong class="text-primary tabular-nums ms-auto">{{ formatIdr(ord.total) }}</strong>
                        </div>
                    </button>
                </div>

                <div v-if="(ordersMeta?.last_page || 1) > 1" class="d-flex justify-content-between align-items-center mt-3 small">
                    <span class="text-secondary tabular-nums">Halaman {{ ordersMeta.current_page }} dari {{ ordersMeta.last_page }}</span>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-sm btn-outline-secondary rounded-3" :disabled="ordersMeta.current_page <= 1" @click="fetchOrders(ordersMeta.current_page - 1)">Sebelumnya</button>
                        <button type="button" class="btn btn-sm btn-outline-secondary rounded-3" :disabled="ordersMeta.current_page >= ordersMeta.last_page" @click="fetchOrders(ordersMeta.current_page + 1)">Berikutnya</button>
                    </div>
                </div>
            </div>

            <div class="col-12 col-xl-5">
                <div v-if="!selectedOrder" class="border rounded-3 p-4 text-center small text-secondary">
                    Pilih salah satu pesanan untuk melihat rincian item, proses pengemasan, input resi, atau riwayat status.
                </div>

                <div v-else class="border rounded-3 p-3 bg-light-subtle">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 pb-2 mb-3 border-bottom">
                        <div class="icl-wrap-anywhere">
                            <div class="fw-bold text-dark tabular-nums">{{ selectedOrder.code }}</div>
                            <div class="small text-secondary">Checkout: {{ selectedOrder.checkout_code || '-' }}</div>
                        </div>
                        <span class="badge rounded-pill px-3 py-2" :class="badgeClassForStatus(selectedOrder.status)">
                            {{ selectedOrder.status_label }}
                        </span>
                    </div>

                    <div v-if="actionError" class="alert alert-danger small py-2 px-3 rounded-3 mb-2">{{ actionError }}</div>
                    <div v-if="actionSuccess" class="alert alert-success small py-2 px-3 rounded-3 mb-2">{{ actionSuccess }}</div>
                    <div v-if="loadingDetail" class="small text-secondary mb-2">Menyegarkan detail pesanan...</div>

                    <div class="small mb-3 icl-wrap-anywhere">
                        <div class="fw-semibold text-dark">Pembeli &amp; Tujuan</div>
                        <div>{{ selectedOrder.customer?.name }} ({{ selectedOrder.customer?.phone }})</div>
                        <div v-if="selectedOrder.address_snapshot" class="text-secondary mt-1">
                            {{ selectedOrder.address_snapshot.address_line }}, {{ selectedOrder.address_snapshot.district }}, {{ selectedOrder.address_snapshot.city }}, {{ selectedOrder.address_snapshot.province }} {{ selectedOrder.address_snapshot.postal_code }}
                        </div>
                    </div>

                    <div class="mb-3">
                        <div class="small fw-semibold text-dark mb-1">Item Pesanan</div>
                        <div v-for="line in selectedOrder.items || []" :key="line.id" class="border-top py-2 small">
                            <div class="d-flex flex-wrap justify-content-between gap-2">
                                <span class="fw-semibold text-dark icl-wrap-anywhere">{{ line.product_name }} ({{ line.qty }}x)</span>
                                <span class="tabular-nums fw-semibold ms-auto">{{ formatIdr(line.subtotal) }}</span>
                            </div>
                            <div class="text-secondary">SKU: {{ line.sku }}</div>
                            <div v-if="line.addons && line.addons.length > 0" class="d-flex flex-wrap gap-1 mt-1">
                                <span v-for="addon in line.addons" :key="addon.id" class="badge icl-badge-wrap bg-white border text-secondary fw-normal">
                                    + {{ addon.label }}
                                </span>
                            </div>
                        </div>
                    </div>

                    <!-- PACK ACTION (PAID -> PACKED) -->
                    <form v-if="selectedOrder.status === 'paid'" class="border-top pt-3 mb-3" @submit.prevent="markPacked">
                        <div class="small fw-bold text-dark mb-2">1. Kemas Pesanan</div>
                        <label for="ordPackNote" class="form-label small text-secondary mb-1">Catatan Pengemasan (Opsional)</label>
                        <input id="ordPackNote" v-model="packNote" type="text" class="form-control form-control-sm mb-2" placeholder="Contoh: Lolos QC dan bubble wrap tebal" />
                        <button type="submit" class="btn btn-primary btn-sm rounded-3 w-100 fw-semibold" :disabled="mutatingAction">
                            {{ mutatingAction ? 'Memproses...' : 'Tandai Sedang Dikemas (PACKED)' }}
                        </button>
                    </form>

                    <!-- SHIP ACTION (PACKED -> SHIPPED) -->
                    <form v-if="selectedOrder.status === 'packed'" class="border-top pt-3 mb-3" @submit.prevent="shipSelectedOrder">
                        <div class="small fw-bold text-dark mb-1">2. Kirim &amp; Input Resi</div>
                        <p class="small text-secondary mb-2">Konfirmasi pengiriman otomatis memotong stok fisik gudang (`qty_on_hand` &amp; `qty_reserved`).</p>
                        <div class="row g-2 mb-2">
                            <div class="col-6">
                                <label for="ordShipCourier" class="form-label small text-secondary mb-1">Kurir</label>
                                <input id="ordShipCourier" v-model="shipForm.courier" type="text" class="form-control form-control-sm" required />
                            </div>
                            <div class="col-6">
                                <label for="ordShipService" class="form-label small text-secondary mb-1">Layanan</label>
                                <input id="ordShipService" v-model="shipForm.service" type="text" class="form-control form-control-sm" />
                            </div>
                            <div class="col-12">
                                <label for="ordShipTracking" class="form-label small text-secondary mb-1">Nomor Resi (AWB)</label>
                                <input id="ordShipTracking" v-model="shipForm.tracking_number" type="text" class="form-control form-control-sm tabular-nums" required />
                            </div>
                            <div class="col-12">
                                <label for="ordShipNote" class="form-label small text-secondary mb-1">Catatan</label>
                                <input id="ordShipNote" v-model="shipForm.note" type="text" class="form-control form-control-sm" />
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm rounded-3 w-100 fw-semibold" :disabled="mutatingAction">
                            {{ mutatingAction ? 'Menyimpan Resi...' : 'Simpan Resi & Kirim Pesanan (SHIPPED)' }}
                        </button>
                    </form>

                    <!-- TRACKING SYNC FOR SHIPPED -->
                    <div v-if="selectedOrder.status === 'shipped' && selectedOrder.shipment?.tracking_number" class="border-top pt-3 mb-3">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2 small">
                            <div>
                                <strong>Resi:</strong> <span class="tabular-nums">{{ selectedOrder.shipment.tracking_number }}</span>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-primary rounded-3" :disabled="mutatingAction" @click="syncOrderTracking">
                                Sinkronkan Tracking Kurir
                            </button>
                        </div>
                    </div>

                    <!-- REFUND ACTION (OWNER & ADMIN ONLY) -->
                    <form
                        v-if="canVerifyAndRefund && ['paid', 'packed', 'shipped'].includes(selectedOrder.status)"
                        class="border-top pt-3 mb-3"
                        @submit.prevent="submitRefund"
                    >
                        <div class="small fw-bold text-danger mb-2">Retur / Refund Dana</div>
                        <label for="ordRefundReason" class="form-label small text-secondary mb-1">Alasan Refund</label>
                        <input
                            id="ordRefundReason"
                            v-model="refundForm.reason"
                            type="text"
                            minlength="5"
                            class="form-control form-control-sm mb-2"
                            placeholder="Contoh: Paket retur diterima kembali atau batal stok"
                            required
                        />
                        <div v-if="selectedOrder.status === 'shipped'" class="form-check mb-2">
                            <input id="ordRefundRestock" v-model="refundForm.restock_items" type="checkbox" class="form-check-input" />
                            <label for="ordRefundRestock" class="form-check-label small">Kembalikan item retur ke stok tersedia (`qty_on_hand`)</label>
                        </div>
                        <button type="submit" class="btn btn-outline-danger btn-sm rounded-3 w-100 fw-semibold" :disabled="mutatingAction">
                            Proses Refund Pesanan
                        </button>
                    </form>

                    <!-- TIMELINE -->
                    <div class="border-top pt-3 small">
                        <div class="fw-semibold text-dark mb-1">Audit Riwayat Status</div>
                        <div v-for="hist in selectedOrder.status_histories || []" :key="hist.id" class="py-1 border-top icl-wrap-anywhere">
                            <span class="fw-semibold text-dark">{{ hist.to_status }}</span>
                            <span class="text-secondary"> ({{ hist.actor_type }}) &bull; {{ formatDateTime(hist.created_at) }}</span>
                            <div v-if="hist.note" class="text-secondary">{{ hist.note }}</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- TAB 2: MANUAL PAYMENTS (OWNER & ADMIN ONLY) -->
        <div v-else>
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                <h2 class="h6 fw-bold mb-0">Daftar Bukti Transfer Bank Manual</h2>
                <div class="d-flex gap-2">
                    <label for="manualPayFilter" class="visually-hidden">Filter status pembayaran</label>
                    <select id="manualPayFilter" v-model="paymentStatusFilter" class="form-select form-select-sm" @change="fetchManualPayments(1)">
                        <option value="pending">Menunggu Verifikasi</option>
                        <option value="paid">Disetujui</option>
                        <option value="failed">Ditolak</option>
                    </select>
                </div>
            </div>

            <div v-if="paymentError" class="alert alert-danger small py-2 px-3 rounded-3 mb-3">{{ paymentError }}</div>
            <div v-if="paymentSuccess" class="alert alert-success small py-2 px-3 rounded-3 mb-3">{{ paymentSuccess }}</div>

            <div v-if="safeMediaUrl(proofPreviewUrl)" class="border rounded-3 p-3 mb-3 bg-light">
                <div class="d-flex justify-content-between align-items-center mb-2 small">
                    <strong>Pratinjau Bukti Transfer (#{{ proofPreviewPaymentId }})</strong>
                    <div class="d-flex gap-2">
                        <a :href="safeMediaUrl(proofPreviewUrl)" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-primary rounded-3">Buka Tab Baru</a>
                        <button type="button" class="btn btn-sm btn-outline-secondary rounded-3" @click="closeProofPreview">Tutup</button>
                    </div>
                </div>
                <img :src="safeMediaUrl(proofPreviewUrl)" alt="Bukti transfer pelanggan" class="img-fluid rounded-3 border" style="max-height: 360px;" />
            </div>

            <div v-if="loadingPayments" class="text-center py-4 small text-secondary">
                <div class="spinner-border spinner-border-sm text-primary me-2" aria-hidden="true"></div>
                Memuat daftar transfer manual...
            </div>

            <div v-else-if="manualPayments.length === 0" class="rounded-3 bg-light p-4 text-center small text-secondary">
                Tidak ada bukti transfer manual pada status ini.
            </div>

            <div v-else class="d-flex flex-column gap-3">
                <div v-for="pay in manualPayments" :key="pay.id" class="border rounded-3 p-3 small">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 pb-2 mb-2 border-bottom">
                        <div class="icl-wrap-anywhere">
                            <div class="fw-bold text-dark tabular-nums">{{ pay.external_order_id }}</div>
                            <div class="text-secondary">
                                Pengirim: {{ pay.manual_proof?.sender_name || '-' }} ({{ pay.manual_proof?.bank_name || '-' }})
                            </div>
                        </div>
                        <div class="text-end">
                            <div class="fw-bold text-primary tabular-nums">{{ formatIdr(pay.gross_amount) }}</div>
                            <span class="badge bg-light border text-dark">{{ pay.status }}</span>
                        </div>
                    </div>

                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <button v-if="pay.has_proof" type="button" class="btn btn-sm btn-outline-primary rounded-3" @click="openProofPreview(pay)">
                            Lihat Bukti Transfer
                        </button>
                        <template v-if="pay.status === 'pending' && pay.has_proof">
                            <label :for="`payNote-${pay.id}`" class="visually-hidden">Catatan verifikasi</label>
                            <input
                                :id="`payNote-${pay.id}`"
                                v-model="verifyNoteById[pay.id]"
                                type="text"
                                class="form-control form-control-sm flex-grow-1"
                                style="min-width: 180px;"
                                placeholder="Catatan mutasi / alasan penolakan"
                            />
                            <button
                                type="button"
                                class="btn btn-sm btn-success rounded-3"
                                :disabled="verifyingPaymentId === pay.id"
                                @click="verifyPayment(pay, 'approve')"
                            >
                                Setujui (PAID)
                            </button>
                            <button
                                type="button"
                                class="btn btn-sm btn-outline-danger rounded-3"
                                :disabled="verifyingPaymentId === pay.id"
                                @click="verifyPayment(pay, 'reject')"
                            >
                                Tolak
                            </button>
                        </template>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
