<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import apiClient from '../lib/apiClient';
import { formatIdr } from '../lib/money';
import { safeHttpUrl } from '../lib/urlSafety';

const props = defineProps({
    user: {
        type: Object,
        required: true,
    },
    addresses: {
        type: Array,
        default: () => [],
    },
    manualTransferBanks: {
        type: Array,
        default: () => [],
    },
    catalogUrl: {
        type: String,
        default: '/catalog',
    },
});

const activeTab = ref('orders');

// Orders state
const orders = ref([]);
const ordersMeta = ref(null);
const orderFilterStatus = ref('');
const loadingOrders = ref(false);
const orderError = ref('');
const orderNotice = ref('');
const mutatingOrderCode = ref('');
const expandedHistoryOrderCode = ref('');
const trackingByOrderCode = reactive({});
const trackingLoadingCode = ref('');
const trackingErrorByOrderCode = reactive({});

// Inline payment continuation state for pending orders
const activePaymentOrder = ref(null);
const paymentTab = ref('midtrans');
const isPayingMidtrans = ref(false);
const midtransSession = ref(null);
const proofFile = ref(null);
const isUploadingProof = ref(false);
const manualPaymentForm = reactive({
    bank_name: '',
    sender_name: props.user?.name || '',
    transfer_note: '',
});
const paymentActionError = ref('');
const paymentActionSuccess = ref('');

// Addresses state
const addressList = ref(Array.isArray(props.addresses) ? [...props.addresses] : []);
const showAddressForm = ref(false);
const editingAddressId = ref(null);
const savingAddress = ref(false);
const addressError = ref('');
const addressSuccess = ref('');
const addressFieldErrors = ref({});
const addressForm = reactive({
    label: 'Rumah',
    recipient_name: props.user?.name || '',
    phone: props.user?.phone || '',
    address_line: '',
    province: '',
    city: '',
    district: '',
    postal_code: '',
    destination_code: '',
    is_default: false,
});

const provinces = ref([]);
const cities = ref([]);
const districts = ref([]);
const selectedProvinceCode = ref('');
const selectedCityCode = ref('');
const selectedDistrictCode = ref('');
const loadingCities = ref(false);
const loadingDistricts = ref(false);

// Profile & password state
const profileForm = reactive({
    name: props.user?.name || '',
    phone: props.user?.phone || '',
});
const savingProfile = ref(false);
const profileMessage = ref('');
const profileError = ref('');
const profileFieldErrors = ref({});

const passwordForm = reactive({
    current_password: '',
    password: '',
    password_confirmation: '',
});
const savingPassword = ref(false);
const passwordMessage = ref('');
const passwordError = ref('');
const passwordFieldErrors = ref({});

const orderStatusOptions = [
    { value: '', label: 'Semua Status' },
    { value: 'pending', label: 'Menunggu Pembayaran' },
    { value: 'awaiting_verification', label: 'Menunggu Verifikasi' },
    { value: 'paid', label: 'Sudah Dibayar' },
    { value: 'packed', label: 'Sedang Dikemas' },
    { value: 'shipped', label: 'Dikirim' },
    { value: 'completed', label: 'Selesai' },
    { value: 'cancelled', label: 'Dibatalkan' },
    { value: 'refunded', label: 'Dana Dikembalikan' },
];

const hasPagination = computed(() => (ordersMeta.value?.last_page || 1) > 1);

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
    orderError.value = '';

    try {
        const params = { page, per_page: 10 };
        if (orderFilterStatus.value) {
            params.status = orderFilterStatus.value;
        }
        const res = await apiClient.get('/api/v1/orders', { params });
        orders.value = Array.isArray(res.data?.data) ? res.data.data : [];
        ordersMeta.value = res.data?.meta ?? null;
    } catch (err) {
        orderError.value = err?.message || 'Gagal memuat daftar pesanan Anda.';
    } finally {
        loadingOrders.value = false;
    }
}

async function cancelPendingOrder(order) {
    if (mutatingOrderCode.value) {
        return;
    }

    mutatingOrderCode.value = order.code;
    orderError.value = '';
    orderNotice.value = '';

    try {
        await apiClient.post(`/api/v1/orders/${encodeURIComponent(order.code)}/cancel`, {
            reason: 'Dibatalkan oleh pelanggan melalui halaman akun.',
        });
        orderNotice.value = `Pesanan ${order.code} berhasil dibatalkan.`;
        await fetchOrders(ordersMeta.value?.current_page || 1);
    } catch (err) {
        orderError.value = err?.message || 'Gagal membatalkan pesanan.';
    } finally {
        mutatingOrderCode.value = '';
    }
}

async function confirmCompletedOrder(order) {
    if (mutatingOrderCode.value) {
        return;
    }

    mutatingOrderCode.value = order.code;
    orderError.value = '';
    orderNotice.value = '';

    try {
        await apiClient.post(`/api/v1/orders/${encodeURIComponent(order.code)}/complete`);
        orderNotice.value = `Pesanan ${order.code} dikonfirmasi selesai diterima.`;
        await fetchOrders(ordersMeta.value?.current_page || 1);
    } catch (err) {
        orderError.value = err?.message || 'Gagal mengonfirmasi penerimaan pesanan.';
    } finally {
        mutatingOrderCode.value = '';
    }
}

async function trackOrder(orderCode) {
    if (!orderCode || trackingLoadingCode.value === orderCode) {
        return;
    }

    trackingLoadingCode.value = orderCode;
    trackingErrorByOrderCode[orderCode] = '';

    try {
        const res = await apiClient.get(`/api/v1/orders/${encodeURIComponent(orderCode)}/tracking`);
        trackingByOrderCode[orderCode] = res.data?.data ?? null;
    } catch (err) {
        trackingErrorByOrderCode[orderCode] = err?.message || 'Gagal melacak nomor resi.';
    } finally {
        trackingLoadingCode.value = '';
    }
}

function openPaymentPanel(order) {
    activePaymentOrder.value = activePaymentOrder.value?.code === order.code ? null : order;
    midtransSession.value = null;
    paymentActionError.value = '';
    paymentActionSuccess.value = '';
    proofFile.value = null;
}

async function startMidtransPayment() {
    const code = activePaymentOrder.value?.checkout_code;
    if (!code || isPayingMidtrans.value) {
        return;
    }

    isPayingMidtrans.value = true;
    paymentActionError.value = '';
    paymentActionSuccess.value = '';

    try {
        const res = await apiClient.post(`/api/v1/checkouts/${encodeURIComponent(code)}/payments/midtrans`, {
            retry: false,
        });
        midtransSession.value = res.data?.data?.payment ?? null;
        paymentActionSuccess.value = 'Tautan pembayaran Midtrans siap digunakan.';
    } catch (err) {
        paymentActionError.value = err?.message || 'Gagal membuat sesi pembayaran Midtrans.';
    } finally {
        isPayingMidtrans.value = false;
    }
}

function handleProofSelection(event) {
    const files = event.target?.files;
    proofFile.value = files && files.length > 0 ? files[0] : null;
}

async function submitManualProof() {
    const code = activePaymentOrder.value?.checkout_code;
    if (!code || !proofFile.value || isUploadingProof.value) {
        return;
    }

    isUploadingProof.value = true;
    paymentActionError.value = '';
    paymentActionSuccess.value = '';

    const body = new FormData();
    body.append('proof', proofFile.value);
    if (manualPaymentForm.bank_name.trim()) {
        body.append('bank_name', manualPaymentForm.bank_name.trim());
    }
    if (manualPaymentForm.sender_name.trim()) {
        body.append('sender_name', manualPaymentForm.sender_name.trim());
    }
    if (manualPaymentForm.transfer_note.trim()) {
        body.append('transfer_note', manualPaymentForm.transfer_note.trim());
    }

    try {
        await apiClient.post(`/api/v1/checkouts/${encodeURIComponent(code)}/payments/manual/proof`, body, {
            headers: { 'Content-Type': 'multipart/form-data' },
        });
        paymentActionSuccess.value = 'Bukti transfer berhasil diunggah dan sedang menunggu verifikasi admin.';
        activePaymentOrder.value = null;
        await fetchOrders(ordersMeta.value?.current_page || 1);
    } catch (err) {
        paymentActionError.value = err?.message || 'Gagal mengunggah bukti transfer.';
    } finally {
        isUploadingProof.value = false;
    }
}

async function loadLocationProvinces() {
    if (provinces.value.length > 0) {
        return;
    }

    try {
        const res = await apiClient.get('/api/v1/shipping/locations/provinces');
        provinces.value = Array.isArray(res.data?.data?.provinces) ? res.data.data.provinces : [];
    } catch {
        provinces.value = [];
    }
}

async function onProvinceSelected() {
    selectedCityCode.value = '';
    selectedDistrictCode.value = '';
    cities.value = [];
    districts.value = [];

    const found = provinces.value.find((p) => p.code === selectedProvinceCode.value);
    if (!found) {
        return;
    }

    addressForm.province = found.name;
    loadingCities.value = true;
    try {
        const res = await apiClient.get('/api/v1/shipping/locations/cities', {
            params: { province_code: found.code },
        });
        cities.value = Array.isArray(res.data?.data?.cities) ? res.data.data.cities : [];
    } finally {
        loadingCities.value = false;
    }
}

async function onCitySelected() {
    selectedDistrictCode.value = '';
    districts.value = [];

    const found = cities.value.find((c) => c.code === selectedCityCode.value);
    if (!found) {
        return;
    }

    addressForm.city = found.name;
    loadingDistricts.value = true;
    try {
        const res = await apiClient.get('/api/v1/shipping/locations/districts', {
            params: { city_code: found.code },
        });
        districts.value = Array.isArray(res.data?.data?.districts) ? res.data.data.districts : [];
    } finally {
        loadingDistricts.value = false;
    }
}

function onDistrictSelected() {
    const found = districts.value.find((d) => d.code === selectedDistrictCode.value);
    if (!found) {
        return;
    }

    addressForm.district = found.name;
    addressForm.destination_code = found.code;
}

function startCreateAddress() {
    editingAddressId.value = null;
    addressError.value = '';
    addressSuccess.value = '';
    addressFieldErrors.value = {};
    addressForm.label = 'Rumah';
    addressForm.recipient_name = profileForm.name || props.user?.name || '';
    addressForm.phone = profileForm.phone || props.user?.phone || '';
    addressForm.address_line = '';
    addressForm.province = '';
    addressForm.city = '';
    addressForm.district = '';
    addressForm.postal_code = '';
    addressForm.destination_code = '';
    addressForm.is_default = addressList.value.length === 0;
    selectedProvinceCode.value = '';
    selectedCityCode.value = '';
    selectedDistrictCode.value = '';
    showAddressForm.value = true;
    loadLocationProvinces();
}

function startEditAddress(addr) {
    editingAddressId.value = addr.id;
    addressError.value = '';
    addressSuccess.value = '';
    addressFieldErrors.value = {};
    addressForm.label = addr.label;
    addressForm.recipient_name = addr.recipient_name;
    addressForm.phone = addr.phone;
    addressForm.address_line = addr.address_line;
    addressForm.province = addr.province;
    addressForm.city = addr.city;
    addressForm.district = addr.district;
    addressForm.postal_code = addr.postal_code;
    addressForm.destination_code = addr.destination_code;
    addressForm.is_default = Boolean(addr.is_default);
    showAddressForm.value = true;
    loadLocationProvinces();
}

async function fetchAddresses() {
    const res = await apiClient.get('/api/v1/me/addresses');
    addressList.value = Array.isArray(res.data?.data) ? res.data.data : [];
}

async function submitAddressForm() {
    if (savingAddress.value) {
        return;
    }

    savingAddress.value = true;
    addressError.value = '';
    addressSuccess.value = '';
    addressFieldErrors.value = {};

    const payload = {
        label: addressForm.label,
        recipient_name: addressForm.recipient_name,
        phone: addressForm.phone,
        address_line: addressForm.address_line,
        province: addressForm.province,
        city: addressForm.city,
        district: addressForm.district,
        postal_code: addressForm.postal_code,
        destination_code: addressForm.destination_code,
        is_default: Boolean(addressForm.is_default),
    };

    try {
        if (editingAddressId.value) {
            await apiClient.patch(`/api/v1/me/addresses/${editingAddressId.value}`, payload);
            addressSuccess.value = 'Alamat berhasil diperbarui.';
        } else {
            await apiClient.post('/api/v1/me/addresses', payload);
            addressSuccess.value = 'Alamat baru berhasil ditambahkan.';
        }
        showAddressForm.value = false;
        await fetchAddresses();
    } catch (err) {
        addressError.value = err?.message || 'Gagal menyimpan alamat.';
        if (err?.details && typeof err.details === 'object') {
            addressFieldErrors.value = err.details;
        }
    } finally {
        savingAddress.value = false;
    }
}

async function makeDefaultAddress(addressId) {
    addressError.value = '';
    try {
        await apiClient.post(`/api/v1/me/addresses/${addressId}/default`);
        addressSuccess.value = 'Alamat utama diperbarui.';
        await fetchAddresses();
    } catch (err) {
        addressError.value = err?.message || 'Gagal memperbarui alamat utama.';
    }
}

async function removeAddress(addressId) {
    addressError.value = '';
    try {
        await apiClient.delete(`/api/v1/me/addresses/${addressId}`);
        addressSuccess.value = 'Alamat dihapus.';
        await fetchAddresses();
    } catch (err) {
        addressError.value = err?.message || 'Gagal menghapus alamat.';
    }
}

async function saveProfile() {
    if (savingProfile.value) {
        return;
    }

    savingProfile.value = true;
    profileMessage.value = '';
    profileError.value = '';
    profileFieldErrors.value = {};

    try {
        const res = await apiClient.put('/api/v1/me', {
            name: profileForm.name,
            phone: profileForm.phone || null,
        });
        const updated = res.data?.data;
        if (updated) {
            profileForm.name = updated.name || '';
            profileForm.phone = updated.phone || '';
        }
        profileMessage.value = 'Profil berhasil diperbarui.';
    } catch (err) {
        profileError.value = err?.message || 'Gagal memperbarui profil.';
        if (err?.details && typeof err.details === 'object') {
            profileFieldErrors.value = err.details;
        }
    } finally {
        savingProfile.value = false;
    }
}

async function changePassword() {
    if (savingPassword.value) {
        return;
    }

    savingPassword.value = true;
    passwordMessage.value = '';
    passwordError.value = '';
    passwordFieldErrors.value = {};

    try {
        await apiClient.put('/api/v1/me/password', {
            current_password: passwordForm.current_password,
            password: passwordForm.password,
            password_confirmation: passwordForm.password_confirmation,
        });
        passwordForm.current_password = '';
        passwordForm.password = '';
        passwordForm.password_confirmation = '';
        passwordMessage.value = 'Kata sandi berhasil diperbarui.';
    } catch (err) {
        passwordError.value = err?.message || 'Gagal mengganti kata sandi.';
        if (err?.details && typeof err.details === 'object') {
            passwordFieldErrors.value = err.details;
        }
    } finally {
        savingPassword.value = false;
    }
}

onMounted(() => {
    fetchOrders();
});
</script>

<template>
    <section aria-label="Portal Akun Pelanggan">
        <div class="icl-surface-card p-3 p-sm-4">
            <div class="d-flex flex-wrap gap-2 pb-3 mb-3 border-bottom" role="tablist">
                <button
                    type="button"
                    role="tab"
                    class="btn btn-sm rounded-3 fw-semibold"
                    :class="activeTab === 'orders' ? 'btn-primary' : 'btn-outline-secondary'"
                    @click="activeTab = 'orders'"
                >
                    <i class="fa-solid fa-box me-1" aria-hidden="true"></i>
                    Pesanan Saya
                </button>
                <button
                    type="button"
                    role="tab"
                    class="btn btn-sm rounded-3 fw-semibold"
                    :class="activeTab === 'addresses' ? 'btn-primary' : 'btn-outline-secondary'"
                    @click="activeTab = 'addresses'"
                >
                    <i class="fa-solid fa-location-dot me-1" aria-hidden="true"></i>
                    Buku Alamat ({{ addressList.length }})
                </button>
                <button
                    type="button"
                    role="tab"
                    class="btn btn-sm rounded-3 fw-semibold"
                    :class="activeTab === 'profile' ? 'btn-primary' : 'btn-outline-secondary'"
                    @click="activeTab = 'profile'"
                >
                    <i class="fa-solid fa-user-pen me-1" aria-hidden="true"></i>
                    Edit Profil &amp; Kata Sandi
                </button>
            </div>

            <!-- TAB 1: ORDERS -->
            <div v-if="activeTab === 'orders'">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                    <h2 class="h6 fw-bold mb-0">Riwayat Pesanan Saya</h2>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <label for="accOrderFilterStatus" class="visually-hidden">Filter status pesanan</label>
                        <select
                            id="accOrderFilterStatus"
                            v-model="orderFilterStatus"
                            class="form-select form-select-sm"
                            style="min-width: 190px;"
                            @change="fetchOrders(1)"
                        >
                            <option v-for="opt in orderStatusOptions" :key="opt.value" :value="opt.value">
                                {{ opt.label }}
                            </option>
                        </select>
                        <button type="button" class="btn btn-sm btn-outline-secondary rounded-3" @click="fetchOrders(ordersMeta?.current_page || 1)">
                            Muat Ulang
                        </button>
                    </div>
                </div>

                <div v-if="orderError" class="alert alert-danger small py-2 px-3 rounded-3 mb-3">{{ orderError }}</div>
                <div v-if="orderNotice" class="alert alert-success small py-2 px-3 rounded-3 mb-3">{{ orderNotice }}</div>

                <div v-if="loadingOrders" class="text-center py-4 small text-secondary">
                    <div class="spinner-border spinner-border-sm text-primary me-2" aria-hidden="true"></div>
                    Memuat pesanan Anda...
                </div>

                <div v-else-if="orders.length === 0" class="rounded-3 bg-light p-4 text-center">
                    <p class="small text-secondary mb-3">Belum ada pesanan dengan filter ini.</p>
                    <a :href="catalogUrl" class="btn btn-sm btn-primary rounded-3">Mulai Belanja</a>
                </div>

                <div v-else class="d-flex flex-column gap-3">
                    <article
                        v-for="order in orders"
                        :key="order.code"
                        class="border rounded-3 p-3"
                    >
                        <div class="d-flex flex-wrap align-items-start justify-content-between gap-2 pb-2 mb-2 border-bottom">
                            <div class="icl-wrap-anywhere">
                                <div class="fw-bold text-dark">{{ order.store?.name || 'Toko' }}</div>
                                <div class="small text-secondary tabular-nums">
                                    No. Order: {{ order.code }} &bull; {{ formatDateTime(order.created_at) }}
                                </div>
                            </div>
                            <span class="badge icl-badge-wrap rounded-pill px-3 py-2" :class="badgeClassForStatus(order.status)">
                                {{ order.status_label }}
                            </span>
                        </div>

                        <div v-for="line in order.items" :key="line.id" class="d-flex flex-wrap justify-content-between align-items-start gap-2 py-2 border-bottom small">
                            <div class="icl-wrap-anywhere flex-grow-1">
                                <div class="fw-semibold text-dark">{{ line.product_name }}</div>
                                <div class="text-secondary tabular-nums">SKU: {{ line.sku }} &bull; {{ line.qty }} unit</div>
                                <div v-if="line.addons && line.addons.length > 0" class="d-flex flex-wrap gap-1 mt-1">
                                    <span
                                        v-for="addon in line.addons"
                                        :key="addon.id"
                                        class="badge icl-badge-wrap bg-light border text-secondary fw-normal"
                                    >
                                        + {{ addon.label }} ({{ formatIdr(addon.unit_price) }})
                                    </span>
                                </div>
                            </div>
                            <span class="fw-semibold text-dark tabular-nums ms-auto">{{ formatIdr(line.subtotal) }}</span>
                        </div>

                        <div class="d-flex flex-wrap justify-content-between align-items-baseline gap-2 pt-2 small">
                            <span class="text-secondary icl-wrap-anywhere">
                                Ongkir
                                <template v-if="order.courier_snapshot?.courier">
                                    ({{ String(order.courier_snapshot.courier).toUpperCase() }} {{ order.courier_snapshot.service }})
                                </template>
                            </span>
                            <span class="tabular-nums text-dark ms-auto">{{ formatIdr(order.shipping_cost || 0) }}</span>
                        </div>

                        <div class="d-flex flex-wrap justify-content-between align-items-baseline gap-2 pt-1 fw-bold">
                            <span>Total Pesanan</span>
                            <span class="text-primary tabular-nums ms-auto">{{ formatIdr(order.total) }}</span>
                        </div>

                        <div v-if="order.shipment?.tracking_number" class="small text-secondary mt-2 pt-2 border-top icl-wrap-anywhere">
                            Resi: <strong class="text-dark tabular-nums">{{ order.shipment.tracking_number }}</strong>
                            <span class="text-uppercase ms-1">({{ order.shipment.courier }})</span>
                        </div>

                        <div class="d-flex flex-wrap gap-2 mt-3">
                            <button
                                v-if="order.status === 'pending' && order.checkout_code"
                                type="button"
                                class="btn btn-sm btn-primary rounded-3"
                                @click="openPaymentPanel(order)"
                            >
                                {{ activePaymentOrder?.code === order.code ? 'Tutup Pembayaran' : 'Bayar Sekarang' }}
                            </button>

                            <button
                                v-if="order.status === 'pending'"
                                type="button"
                                class="btn btn-sm btn-outline-danger rounded-3"
                                :disabled="mutatingOrderCode === order.code"
                                @click="cancelPendingOrder(order)"
                            >
                                Batalkan
                            </button>

                            <button
                                v-if="order.shipment?.tracking_number"
                                type="button"
                                class="btn btn-sm btn-outline-primary rounded-3"
                                :disabled="trackingLoadingCode === order.code"
                                @click="trackOrder(order.code)"
                            >
                                {{ trackingLoadingCode === order.code ? 'Melacak...' : 'Lacak Resi' }}
                            </button>

                            <button
                                v-if="order.status === 'shipped'"
                                type="button"
                                class="btn btn-sm btn-success rounded-3"
                                :disabled="mutatingOrderCode === order.code"
                                @click="confirmCompletedOrder(order)"
                            >
                                Konfirmasi Diterima
                            </button>

                            <button
                                type="button"
                                class="btn btn-sm btn-outline-secondary rounded-3 ms-auto"
                                @click="expandedHistoryOrderCode = expandedHistoryOrderCode === order.code ? '' : order.code"
                            >
                                Riwayat Status
                            </button>
                        </div>

                        <!-- Inline payment continuation -->
                        <div v-if="activePaymentOrder?.code === order.code" class="mt-3 p-3 bg-light border rounded-3">
                            <div class="btn-group w-100 mb-3" role="group">
                                <button
                                    type="button"
                                    class="btn btn-sm fw-semibold"
                                    :class="paymentTab === 'midtrans' ? 'btn-primary' : 'btn-outline-secondary'"
                                    @click="paymentTab = 'midtrans'"
                                >
                                    Midtrans Snap
                                </button>
                                <button
                                    type="button"
                                    class="btn btn-sm fw-semibold"
                                    :class="paymentTab === 'manual' ? 'btn-primary' : 'btn-outline-secondary'"
                                    @click="paymentTab = 'manual'"
                                >
                                    Transfer Bank Manual
                                </button>
                            </div>

                            <div v-if="paymentActionError" class="alert alert-danger small py-2 px-3 rounded-3 mb-2">{{ paymentActionError }}</div>
                            <div v-if="paymentActionSuccess" class="alert alert-success small py-2 px-3 rounded-3 mb-2">{{ paymentActionSuccess }}</div>

                            <div v-if="paymentTab === 'midtrans'">
                                <button
                                    type="button"
                                    class="btn btn-sm btn-primary rounded-3 fw-semibold"
                                    :disabled="isPayingMidtrans"
                                    @click="startMidtransPayment"
                                >
                                    {{ isPayingMidtrans ? 'Menyiapkan...' : 'Siapkan Sesi Midtrans Snap' }}
                                </button>
                                <div v-if="safeHttpUrl(midtransSession?.redirect_url)" class="mt-2 small">
                                    <a :href="safeHttpUrl(midtransSession.redirect_url)" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-success rounded-3">
                                        Lanjutkan ke Halaman Midtrans
                                    </a>
                                </div>
                            </div>

                            <div v-else>
                                <div v-if="manualTransferBanks.length > 0" class="small mb-2">
                                    <div v-for="bank in manualTransferBanks" :key="bank.bank_code" class="text-secondary">
                                        <strong>{{ bank.bank_name }}</strong>: <span class="tabular-nums text-dark">{{ bank.account_number }}</span> (a.n. {{ bank.account_holder }})
                                    </div>
                                </div>
                                <form class="row g-2" @submit.prevent="submitManualProof">
                                    <div class="col-12 col-md-4">
                                        <label :for="`accProof-${order.code}`" class="form-label small fw-semibold mb-1">Bukti (JPG/PNG/PDF)</label>
                                        <input :id="`accProof-${order.code}`" type="file" class="form-control form-control-sm" accept=".jpg,.jpeg,.png,.webp,.pdf" required @change="handleProofSelection" />
                                    </div>
                                    <div class="col-12 col-md-4">
                                        <label :for="`accBank-${order.code}`" class="form-label small fw-semibold mb-1">Bank Pengirim</label>
                                        <input :id="`accBank-${order.code}`" v-model="manualPaymentForm.bank_name" type="text" class="form-control form-control-sm" placeholder="Contoh: BCA" />
                                    </div>
                                    <div class="col-12 col-md-4">
                                        <label :for="`accSender-${order.code}`" class="form-label small fw-semibold mb-1">Nama Pengirim</label>
                                        <input :id="`accSender-${order.code}`" v-model="manualPaymentForm.sender_name" type="text" class="form-control form-control-sm" />
                                    </div>
                                    <div class="col-12">
                                        <button type="submit" class="btn btn-sm btn-primary rounded-3" :disabled="isUploadingProof || !proofFile">
                                            {{ isUploadingProof ? 'Mengunggah...' : 'Kirim Bukti Transfer' }}
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>

                        <!-- Tracking feedback -->
                        <div v-if="trackingErrorByOrderCode[order.code]" class="alert alert-warning small py-2 px-3 rounded-3 mt-2 mb-0">
                            {{ trackingErrorByOrderCode[order.code] }}
                        </div>
                        <div v-if="trackingByOrderCode[order.code]?.tracking" class="mt-2 p-2 bg-light border rounded-3 small">
                            <div class="fw-semibold text-dark mb-1">Status Kurir: {{ trackingByOrderCode[order.code].tracking.status }}</div>
                            <div
                                v-for="(item, idx) in trackingByOrderCode[order.code].tracking.manifests || []"
                                :key="idx"
                                class="text-secondary py-1 border-top icl-wrap-anywhere"
                            >
                                <span class="tabular-nums">{{ item.manifest_date }} {{ item.manifest_time }}</span>
                                <span v-if="item.city_name"> ({{ item.city_name }})</span>: {{ item.manifest_description }}
                            </div>
                        </div>

                        <!-- Order status history timeline -->
                        <div v-if="expandedHistoryOrderCode === order.code" class="mt-2 p-2 bg-light border rounded-3 small">
                            <div class="fw-semibold text-dark mb-1">Riwayat Status Pesanan</div>
                            <div
                                v-for="hist in order.status_histories || []"
                                :key="hist.id"
                                class="py-1 border-top icl-wrap-anywhere"
                            >
                                <span class="fw-semibold text-dark">{{ hist.to_status }}</span>
                                <span class="text-secondary"> ({{ hist.actor_type }}) &bull; {{ formatDateTime(hist.created_at) }}</span>
                                <div v-if="hist.note" class="text-secondary">{{ hist.note }}</div>
                            </div>
                        </div>
                    </article>
                </div>

                <div v-if="hasPagination" class="d-flex justify-content-between align-items-center mt-3 small">
                    <span class="text-secondary tabular-nums">Halaman {{ ordersMeta.current_page }} dari {{ ordersMeta.last_page }}</span>
                    <div class="d-flex gap-2">
                        <button
                            type="button"
                            class="btn btn-sm btn-outline-secondary rounded-3"
                            :disabled="ordersMeta.current_page <= 1"
                            @click="fetchOrders(ordersMeta.current_page - 1)"
                        >
                            Sebelumnya
                        </button>
                        <button
                            type="button"
                            class="btn btn-sm btn-outline-secondary rounded-3"
                            :disabled="ordersMeta.current_page >= ordersMeta.last_page"
                            @click="fetchOrders(ordersMeta.current_page + 1)"
                        >
                            Berikutnya
                        </button>
                    </div>
                </div>
            </div>

            <!-- TAB 2: ADDRESS BOOK -->
            <div v-else-if="activeTab === 'addresses'">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                    <h2 class="h6 fw-bold mb-0">Buku Alamat Pengiriman</h2>
                    <button type="button" class="btn btn-sm btn-primary rounded-3" @click="startCreateAddress">
                        <i class="fa-solid fa-plus me-1" aria-hidden="true"></i>
                        Tambah Alamat Baru
                    </button>
                </div>

                <div v-if="addressError" class="alert alert-danger small py-2 px-3 rounded-3 mb-3">{{ addressError }}</div>
                <div v-if="addressSuccess" class="alert alert-success small py-2 px-3 rounded-3 mb-3">{{ addressSuccess }}</div>

                <form v-if="showAddressForm" class="border rounded-3 p-3 mb-3 bg-light-subtle" @submit.prevent="submitAddressForm">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                        <h3 class="h6 fw-bold mb-0">{{ editingAddressId ? 'Edit Alamat' : 'Tambah Alamat Baru' }}</h3>
                        <button type="button" class="btn btn-sm btn-outline-secondary rounded-3" @click="showAddressForm = false">Batal</button>
                    </div>

                    <div class="row g-3">
                        <div class="col-12 col-md-4">
                            <label for="addrLabel" class="form-label small fw-semibold">Label Alamat</label>
                            <input id="addrLabel" v-model="addressForm.label" type="text" class="form-control form-control-sm" placeholder="Rumah / Kantor" required />
                        </div>
                        <div class="col-12 col-md-4">
                            <label for="addrRecipient" class="form-label small fw-semibold">Nama Penerima</label>
                            <input id="addrRecipient" v-model="addressForm.recipient_name" type="text" class="form-control form-control-sm" required />
                        </div>
                        <div class="col-12 col-md-4">
                            <label for="addrPhone" class="form-label small fw-semibold">Nomor HP</label>
                            <input id="addrPhone" v-model="addressForm.phone" type="tel" class="form-control form-control-sm tabular-nums" placeholder="0812xxxxxxxx" required />
                            <div v-if="addressFieldErrors.phone" class="small text-danger mt-1">{{ addressFieldErrors.phone[0] }}</div>
                        </div>

                        <div v-if="provinces.length > 0" class="col-12">
                            <div class="row g-2">
                                <div class="col-12 col-md-4">
                                    <label for="addrLocProv" class="form-label small text-secondary mb-1">Pilih Provinsi</label>
                                    <select id="addrLocProv" v-model="selectedProvinceCode" class="form-select form-select-sm" @change="onProvinceSelected">
                                        <option value="">-- Pilih Provinsi --</option>
                                        <option v-for="p in provinces" :key="p.code" :value="p.code">{{ p.name }}</option>
                                    </select>
                                </div>
                                <div class="col-12 col-md-4">
                                    <label for="addrLocCity" class="form-label small text-secondary mb-1">Pilih Kota/Kabupaten</label>
                                    <select id="addrLocCity" v-model="selectedCityCode" class="form-select form-select-sm" :disabled="!selectedProvinceCode || loadingCities" @change="onCitySelected">
                                        <option value="">{{ loadingCities ? 'Memuat...' : '-- Pilih Kota --' }}</option>
                                        <option v-for="c in cities" :key="c.code" :value="c.code">{{ c.name }}</option>
                                    </select>
                                </div>
                                <div class="col-12 col-md-4">
                                    <label for="addrLocDist" class="form-label small text-secondary mb-1">Pilih Kecamatan</label>
                                    <select id="addrLocDist" v-model="selectedDistrictCode" class="form-select form-select-sm" :disabled="!selectedCityCode || loadingDistricts" @change="onDistrictSelected">
                                        <option value="">{{ loadingDistricts ? 'Memuat...' : '-- Pilih Kecamatan --' }}</option>
                                        <option v-for="d in districts" :key="d.code" :value="d.code">{{ d.name }}</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <div class="col-12">
                            <label for="addrLine" class="form-label small fw-semibold">Alamat Lengkap</label>
                            <textarea id="addrLine" v-model="addressForm.address_line" rows="2" class="form-control form-control-sm" required></textarea>
                        </div>

                        <div class="col-12 col-md-3">
                            <label for="addrProvince" class="form-label small fw-semibold">Provinsi</label>
                            <input id="addrProvince" v-model="addressForm.province" type="text" class="form-control form-control-sm" required />
                        </div>
                        <div class="col-12 col-md-3">
                            <label for="addrCity" class="form-label small fw-semibold">Kota / Kabupaten</label>
                            <input id="addrCity" v-model="addressForm.city" type="text" class="form-control form-control-sm" required />
                        </div>
                        <div class="col-12 col-md-3">
                            <label for="addrDistrict" class="form-label small fw-semibold">Kecamatan</label>
                            <input id="addrDistrict" v-model="addressForm.district" type="text" class="form-control form-control-sm" required />
                        </div>
                        <div class="col-12 col-md-3">
                            <label for="addrPostal" class="form-label small fw-semibold">Kode Pos</label>
                            <input id="addrPostal" v-model="addressForm.postal_code" type="text" class="form-control form-control-sm tabular-nums" required />
                        </div>
                        <div class="col-12 col-md-4">
                            <label for="addrDestCode" class="form-label small fw-semibold">Kode Kecamatan Ongkir</label>
                            <input id="addrDestCode" v-model="addressForm.destination_code" type="text" class="form-control form-control-sm tabular-nums" placeholder="Contoh: 327302" required />
                        </div>
                        <div class="col-12 col-md-8 d-flex align-items-end">
                            <div class="form-check">
                                <input id="addrDefaultCheck" v-model="addressForm.is_default" type="checkbox" class="form-check-input" />
                                <label for="addrDefaultCheck" class="form-check-label small">Jadikan alamat utama saat checkout</label>
                            </div>
                        </div>

                        <div class="col-12">
                            <button type="submit" class="btn btn-sm btn-primary rounded-3 px-3" :disabled="savingAddress">
                                {{ savingAddress ? 'Menyimpan...' : 'Simpan Alamat' }}
                            </button>
                        </div>
                    </div>
                </form>

                <div v-if="addressList.length === 0" class="rounded-3 bg-light p-3 small text-secondary">
                    Belum ada alamat tersimpan. Tambahkan alamat untuk mempermudah checkout berikutnya.
                </div>

                <div v-else class="row g-3">
                    <div v-for="addr in addressList" :key="addr.id" class="col-12 col-md-6">
                        <div class="border rounded-3 p-3 h-100 d-flex flex-column justify-content-between gap-2">
                            <div class="icl-wrap-anywhere small">
                                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-1">
                                    <strong class="text-dark">{{ addr.label }}</strong>
                                    <span v-if="addr.is_default" class="badge bg-success-subtle text-primary rounded-pill">Alamat Utama</span>
                                </div>
                                <div class="fw-semibold text-dark">{{ addr.recipient_name }} &bull; <span class="tabular-nums">{{ addr.phone }}</span></div>
                                <div class="text-secondary mt-1">{{ addr.address_line }}</div>
                                <div class="text-secondary">
                                    {{ addr.district }}, {{ addr.city }}, {{ addr.province }} {{ addr.postal_code }}
                                </div>
                                <div class="text-secondary tabular-nums mt-1">Kode Tujuan: {{ addr.destination_code }}</div>
                            </div>

                            <div class="d-flex flex-wrap gap-2 pt-2 border-top">
                                <button v-if="!addr.is_default" type="button" class="btn btn-sm btn-outline-primary rounded-3" @click="makeDefaultAddress(addr.id)">
                                    Jadikan Utama
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-secondary rounded-3" @click="startEditAddress(addr)">
                                    Edit
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-danger rounded-3 ms-auto" @click="removeAddress(addr.id)">
                                    Hapus
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- TAB 3: PROFILE & PASSWORD -->
            <div v-else>
                <div class="row g-4">
                    <div class="col-12 col-lg-6">
                        <h2 class="h6 fw-bold mb-3">Perbarui Profil Akun</h2>
                        <div v-if="profileError" class="alert alert-danger small py-2 px-3 rounded-3 mb-3">{{ profileError }}</div>
                        <div v-if="profileMessage" class="alert alert-success small py-2 px-3 rounded-3 mb-3">{{ profileMessage }}</div>

                        <form class="d-flex flex-column gap-3" @submit.prevent="saveProfile">
                            <div>
                                <label for="profName" class="form-label small fw-semibold">Nama Lengkap</label>
                                <input id="profName" v-model="profileForm.name" type="text" class="form-control" required />
                                <div v-if="profileFieldErrors.name" class="small text-danger mt-1">{{ profileFieldErrors.name[0] }}</div>
                            </div>
                            <div>
                                <label for="profPhone" class="form-label small fw-semibold">Nomor HP</label>
                                <input id="profPhone" v-model="profileForm.phone" type="tel" class="form-control tabular-nums" placeholder="0812xxxxxxxx" />
                                <div v-if="profileFieldErrors.phone" class="small text-danger mt-1">{{ profileFieldErrors.phone[0] }}</div>
                            </div>
                            <div>
                                <button type="submit" class="btn btn-primary btn-sm rounded-3 px-3 fw-semibold" :disabled="savingProfile">
                                    {{ savingProfile ? 'Menyimpan...' : 'Simpan Profil' }}
                                </button>
                            </div>
                        </form>
                    </div>

                    <div class="col-12 col-lg-6">
                        <h2 class="h6 fw-bold mb-3">Ganti Kata Sandi</h2>
                        <div v-if="passwordError" class="alert alert-danger small py-2 px-3 rounded-3 mb-3">{{ passwordError }}</div>
                        <div v-if="passwordMessage" class="alert alert-success small py-2 px-3 rounded-3 mb-3">{{ passwordMessage }}</div>

                        <form class="d-flex flex-column gap-3" @submit.prevent="changePassword">
                            <div>
                                <label for="passCurrent" class="form-label small fw-semibold">Kata Sandi Saat Ini</label>
                                <input id="passCurrent" v-model="passwordForm.current_password" type="password" class="form-control" required />
                                <div v-if="passwordFieldErrors.current_password" class="small text-danger mt-1">{{ passwordFieldErrors.current_password[0] }}</div>
                            </div>
                            <div>
                                <label for="passNew" class="form-label small fw-semibold">Kata Sandi Baru</label>
                                <input id="passNew" v-model="passwordForm.password" type="password" class="form-control" minlength="8" required />
                                <div v-if="passwordFieldErrors.password" class="small text-danger mt-1">{{ passwordFieldErrors.password[0] }}</div>
                            </div>
                            <div>
                                <label for="passConfirm" class="form-label small fw-semibold">Konfirmasi Kata Sandi Baru</label>
                                <input id="passConfirm" v-model="passwordForm.password_confirmation" type="password" class="form-control" minlength="8" required />
                            </div>
                            <div>
                                <button type="submit" class="btn btn-outline-primary btn-sm rounded-3 px-3 fw-semibold" :disabled="savingPassword">
                                    {{ savingPassword ? 'Memperbarui...' : 'Perbarui Kata Sandi' }}
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </section>
</template>
