<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import apiClient from '../lib/apiClient';
import { formatIdr } from '../lib/money';
import AnalyticsDashboardView from './AnalyticsDashboardView.vue';

const props = defineProps({
    categories: {
        type: Array,
        default: () => [],
    },
    currentUserId: {
        type: Number,
        default: null,
    },
    initialTab: {
        type: String,
        default: 'overview',
    },
    userSummary: {
        type: Object,
        default: () => ({ name: 'Super Admin', email: '' }),
    },
    apiBaseUrl: {
        type: String,
        required: true,
    },
});

const allowedTabs = ['overview', 'stores', 'users', 'taxonomy', 'payments'];
const activeTab = ref(allowedTabs.includes(props.initialTab) ? props.initialTab : 'overview');
const globalSearch = ref('');
const showNotifications = ref(false);
const dashboardAlerts = ref({
    pending_manual_verifications: 0,
    needs_review_payments: 0,
    pending_fulfillment: 0,
    low_stock_variants: 0,
});

// Stores state
const stores = ref([]);
const storesMeta = ref(null);
const storeSearch = ref('');
const loadingStores = ref(false);
const storeError = ref('');
const storeSuccess = ref('');
const savingStore = ref(false);
const editingStoreId = ref(null);

const storeForm = reactive({
    name: '',
    slug: '',
    status: 'active',
    origin_destination_code: '',
    phone: '',
    address_line: '',
    supports_pickup: false,
    owner_email: '',
});

// Users state
const users = ref([]);
const usersMeta = ref(null);
const userSearch = ref('');
const userRoleFilter = ref('');
const loadingUsers = ref(false);
const userError = ref('');
const userSuccess = ref('');
const mutatingUserId = ref(null);

// Categories & Attributes state
const categoryTree = ref(Array.isArray(props.categories) ? [...props.categories] : []);
const attributes = ref([]);
const loadingTaxonomy = ref(false);
const taxonomyError = ref('');
const taxonomySuccess = ref('');
const savingTaxonomy = ref(false);

const categoryForm = reactive({
    parent_id: '',
    name: '',
    slug: '',
});

const attributeForm = reactive({
    code: '',
    name: '',
    input_type: 'text',
    unit: '',
    is_variant: false,
    is_filterable: false,
});

// Admin Payments & Late Settlement Review state
const payments = ref([]);
const loadingPayments = ref(false);
const paymentError = ref('');
const paymentNeedsReview = ref('1');
const paymentStatusFilter = ref('');
const paymentProviderFilter = ref('');

const flatCategories = computed(() => {
    const out = [];
    for (const root of categoryTree.value) {
        out.push({ id: root.id, name: root.name, slug: root.slug, depth: 0 });
        if (Array.isArray(root.children)) {
            for (const child of root.children) {
                out.push({ id: child.id, name: child.name, slug: child.slug, depth: 1 });
            }
        }
    }

    return out;
});

const totalAlertCount = computed(
    () =>
        Number(dashboardAlerts.value.needs_review_payments || 0) +
        Number(dashboardAlerts.value.pending_manual_verifications || 0) +
        Number(dashboardAlerts.value.pending_fulfillment || 0),
);

function loadTabData(tab) {
    if (tab === 'stores' && stores.value.length === 0) {
        fetchStores(1);
    } else if (tab === 'users' && users.value.length === 0) {
        fetchUsers(1);
    } else if (tab === 'taxonomy' && attributes.value.length === 0) {
        fetchTaxonomy();
    } else if (tab === 'payments') {
        fetchAdminPayments();
    }
}

function switchTab(tab) {
    const nextTab = allowedTabs.includes(tab) ? tab : 'overview';
    activeTab.value = nextTab;
    showNotifications.value = false;
    loadTabData(nextTab);

    window.dispatchEvent(new CustomEvent('icl:admin-tab-changed', { detail: { tab: nextTab } }));
    if (window.location && window.history?.replaceState) {
        const nextUrl = `/admin?tab=${encodeURIComponent(nextTab)}`;
        window.history.replaceState({}, '', nextUrl);
    }
}

function handleExternalTabEvent(event) {
    if (event?.detail?.tab) {
        const requested = String(event.detail.tab);
        const nextTab = allowedTabs.includes(requested) ? requested : 'overview';
        activeTab.value = nextTab;
        showNotifications.value = false;
        loadTabData(nextTab);
    }
}

async function fetchStores(page = 1) {
    loadingStores.value = true;
    storeError.value = '';

    try {
        const params = { page, per_page: 12 };
        if (storeSearch.value.trim()) {
            params.q = storeSearch.value.trim();
        }
        const res = await apiClient.get(`${props.apiBaseUrl}/stores`, { params });
        stores.value = Array.isArray(res.data?.data) ? res.data.data : [];
        storesMeta.value = res.data?.meta ?? null;
    } catch (err) {
        storeError.value = err?.message || 'Gagal memuat daftar toko.';
    } finally {
        loadingStores.value = false;
    }
}

function resetStoreForm() {
    editingStoreId.value = null;
    storeForm.name = '';
    storeForm.slug = '';
    storeForm.status = 'active';
    storeForm.origin_destination_code = '';
    storeForm.phone = '';
    storeForm.address_line = '';
    storeForm.supports_pickup = false;
    storeForm.owner_email = '';
}

function startEditStore(store) {
    editingStoreId.value = store.id;
    storeForm.name = store.name || '';
    storeForm.slug = store.slug || '';
    storeForm.status = store.status || 'active';
    storeForm.origin_destination_code = store.origin_destination_code || '';
    storeForm.phone = store.phone || '';
    storeForm.address_line = store.address_line || '';
    storeForm.supports_pickup = Boolean(store.supports_pickup);
    storeForm.owner_email = store.owners?.[0]?.email || '';
    storeError.value = '';
    storeSuccess.value = '';
}

async function submitStoreForm() {
    if (savingStore.value) {
        return;
    }

    savingStore.value = true;
    storeError.value = '';
    storeSuccess.value = '';

    const payload = {
        name: storeForm.name,
        status: storeForm.status,
        origin_destination_code: storeForm.origin_destination_code || null,
        phone: storeForm.phone || null,
        address_line: storeForm.address_line || null,
        supports_pickup: Boolean(storeForm.supports_pickup),
        owner_email: storeForm.owner_email || null,
    };

    if (!editingStoreId.value && storeForm.slug.trim()) {
        payload.slug = storeForm.slug.trim();
    }

    try {
        if (editingStoreId.value) {
            await apiClient.patch(`${props.apiBaseUrl}/stores/${editingStoreId.value}`, payload);
            storeSuccess.value = 'Data toko berhasil diperbarui.';
        } else {
            await apiClient.post(`${props.apiBaseUrl}/stores`, payload);
            storeSuccess.value = 'Toko baru berhasil dibuat.';
        }
        resetStoreForm();
        await fetchStores(storesMeta.value?.current_page || 1);
    } catch (err) {
        storeError.value = err?.message || 'Gagal menyimpan data toko.';
    } finally {
        savingStore.value = false;
    }
}

async function fetchUsers(page = 1) {
    loadingUsers.value = true;
    userError.value = '';

    try {
        const params = { page, per_page: 12 };
        if (userSearch.value.trim()) {
            params.q = userSearch.value.trim();
        }
        if (userRoleFilter.value) {
            params.role = userRoleFilter.value;
        }
        const res = await apiClient.get(`${props.apiBaseUrl}/users`, { params });
        users.value = Array.isArray(res.data?.data) ? res.data.data : [];
        usersMeta.value = res.data?.meta ?? null;
    } catch (err) {
        userError.value = err?.message || 'Gagal memuat daftar pengguna.';
    } finally {
        loadingUsers.value = false;
    }
}

async function toggleUserFlag(user, field) {
    if (mutatingUserId.value || user.id === props.currentUserId) {
        return;
    }

    mutatingUserId.value = user.id;
    userError.value = '';
    userSuccess.value = '';

    try {
        await apiClient.patch(`${props.apiBaseUrl}/users/${user.id}`, {
            [field]: !user[field],
        });
        userSuccess.value = `Status akun ${user.name} diperbarui.`;
        await fetchUsers(usersMeta.value?.current_page || 1);
    } catch (err) {
        userError.value = err?.message || 'Gagal memperbarui status pengguna.';
    } finally {
        mutatingUserId.value = null;
    }
}

async function fetchTaxonomy() {
    loadingTaxonomy.value = true;
    taxonomyError.value = '';
    try {
        const [catRes, attrRes] = await Promise.all([
            apiClient.get(`${props.apiBaseUrl}/categories`),
            apiClient.get(`${props.apiBaseUrl}/attributes`),
        ]);
        categoryTree.value = Array.isArray(catRes.data?.data) ? catRes.data.data : [];
        attributes.value = Array.isArray(attrRes.data?.data) ? attrRes.data.data : [];
    } catch (err) {
        taxonomyError.value = err?.message || 'Gagal memuat kategori dan atribut.';
    } finally {
        loadingTaxonomy.value = false;
    }
}

async function createCategory() {
    if (savingTaxonomy.value) {
        return;
    }

    savingTaxonomy.value = true;
    taxonomyError.value = '';
    taxonomySuccess.value = '';

    try {
        await apiClient.post(`${props.apiBaseUrl}/categories`, {
            parent_id: categoryForm.parent_id ? Number(categoryForm.parent_id) : null,
            name: categoryForm.name,
            slug: categoryForm.slug.trim() || null,
            is_active: true,
        });
        categoryForm.parent_id = '';
        categoryForm.name = '';
        categoryForm.slug = '';
        taxonomySuccess.value = 'Kategori global baru berhasil ditambahkan.';
        await fetchTaxonomy();
    } catch (err) {
        taxonomyError.value = err?.message || 'Gagal membuat kategori.';
    } finally {
        savingTaxonomy.value = false;
    }
}

async function createAttribute() {
    if (savingTaxonomy.value) {
        return;
    }

    savingTaxonomy.value = true;
    taxonomyError.value = '';
    taxonomySuccess.value = '';

    try {
        await apiClient.post(`${props.apiBaseUrl}/attributes`, {
            code: attributeForm.code.trim(),
            name: attributeForm.name.trim(),
            input_type: attributeForm.input_type,
            unit: attributeForm.unit.trim() || null,
            is_variant: Boolean(attributeForm.is_variant),
            is_filterable: Boolean(attributeForm.is_filterable),
        });
        attributeForm.code = '';
        attributeForm.name = '';
        attributeForm.input_type = 'text';
        attributeForm.unit = '';
        attributeForm.is_variant = false;
        attributeForm.is_filterable = false;
        taxonomySuccess.value = 'Atribut katalog berhasil dibuat.';
        await fetchTaxonomy();
    } catch (err) {
        taxonomyError.value = err?.message || 'Gagal membuat atribut katalog.';
    } finally {
        savingTaxonomy.value = false;
    }
}

async function fetchAdminPayments(page = 1) {
    loadingPayments.value = true;
    paymentError.value = '';

    try {
        const params = { page, per_page: 15 };
        if (paymentNeedsReview.value !== '') {
            params.needs_review = paymentNeedsReview.value === '1' ? 1 : 0;
        }
        if (paymentStatusFilter.value) {
            params.status = paymentStatusFilter.value;
        }
        if (paymentProviderFilter.value) {
            params.provider = paymentProviderFilter.value;
        }

        const res = await apiClient.get(`${props.apiBaseUrl}/payments`, { params });
        payments.value = Array.isArray(res.data?.data) ? res.data.data : [];
    } catch (err) {
        paymentError.value = err?.message || 'Gagal memuat daftar pembayaran.';
    } finally {
        loadingPayments.value = false;
    }
}

function handleAlertsLoaded(nextAlerts) {
    dashboardAlerts.value = { ...dashboardAlerts.value, ...nextAlerts };
}

onMounted(() => {
    window.addEventListener('icl:admin-select-tab', handleExternalTabEvent);
    loadTabData(activeTab.value);
    if (stores.value.length === 0) {
        fetchStores(1);
    }
});

onBeforeUnmount(() => {
    window.removeEventListener('icl:admin-select-tab', handleExternalTabEvent);
});
</script>

<template>
    <div class="d-flex flex-column gap-3">
        <div class="icl-dash-card p-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div class="input-group input-group-sm flex-grow-1" style="max-width: 440px;">
                <span class="input-group-text bg-light border-end-0 text-secondary">
                    <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                </span>
                <label for="superDashSearch" class="visually-hidden">Cari order atau produk di dashboard</label>
                <input
                    id="superDashSearch"
                    v-model="globalSearch"
                    type="search"
                    class="form-control bg-light border-start-0"
                    placeholder="Cari no. order, toko, atau SKU..."
                />
            </div>

            <div class="d-flex flex-wrap align-items-center gap-2 ms-auto position-relative">
                <a href="/admin/cms" class="btn btn-sm btn-outline-primary rounded-3 fw-semibold icl-touch-btn px-3">
                    <i class="fa-solid fa-sliders me-1" aria-hidden="true"></i>
                    Halaman &amp; Menu
                </a>

                <button
                    type="button"
                    class="btn btn-sm btn-light border rounded-3 position-relative icl-touch-btn px-3"
                    aria-label="Notifikasi antrean platform"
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
                    <div class="fw-bold text-dark mb-2">Ringkasan Antrean Platform</div>
                    <ul class="list-unstyled mb-2 d-flex flex-column gap-1 text-secondary">
                        <li>Review Late Settlement: <strong class="text-danger tabular-nums">{{ dashboardAlerts.needs_review_payments }}</strong></li>
                        <li>Verifikasi Transfer Manual: <strong class="text-dark tabular-nums">{{ dashboardAlerts.pending_manual_verifications }}</strong></li>
                        <li>Order Siap Diproses: <strong class="text-dark tabular-nums">{{ dashboardAlerts.pending_fulfillment }}</strong></li>
                        <li>SKU Stok &le; 5: <strong class="text-dark tabular-nums">{{ dashboardAlerts.low_stock_variants }}</strong></li>
                    </ul>
                    <button type="button" class="btn btn-sm btn-primary rounded-3 w-100 fw-semibold" @click="switchTab('payments')">
                        Buka Pembayaran &amp; Review
                    </button>
                </div>
            </div>
        </div>

        <!-- TAB 0: DASHBOARD ANALYTICS -->
        <AnalyticsDashboardView
            v-if="activeTab === 'overview'"
            :endpoint-url="`${apiBaseUrl}/dashboard`"
            title="Dashboard Platform Super Admin"
            subtitle="Analitik agregat pendapatan, pesanan multi-toko, performa produk, dan audit transaksi."
            banner-cta-label="Tinjau Pembayaran"
            :search-query="globalSearch"
            :show-store-column="true"
            @navigate-orders="switchTab('payments')"
            @navigate-products="switchTab('stores')"
            @alerts-loaded="handleAlertsLoaded"
        />

                <!-- TAB 1: STORES -->
                <div v-else-if="activeTab === 'stores'" class="icl-dash-card">
                    <div class="pb-3 mb-3 border-bottom">
                        <h1 class="h5 fw-bold mb-1">Toko &amp; Cabang</h1>
                        <p class="small text-secondary mb-0">Kelola etalase toko, kode asal pengiriman, dan penetapan owner.</p>
                    </div>

                    <div class="row g-4">
                        <div class="col-12 col-lg-4">
                            <div class="border rounded-3 p-3 bg-light-subtle">
                                <div class="d-flex justify-content-between align-items-center mb-3">
                                    <h2 class="h6 fw-bold mb-0">{{ editingStoreId ? 'Edit Toko / Cabang' : 'Tambah Toko / Cabang' }}</h2>
                                    <button v-if="editingStoreId" type="button" class="btn btn-sm btn-outline-secondary rounded-3" @click="resetStoreForm">Batal</button>
                                </div>

                                <div v-if="storeError" class="alert alert-danger small py-2 px-3 rounded-3 mb-2">{{ storeError }}</div>
                                <div v-if="storeSuccess" class="alert alert-success small py-2 px-3 rounded-3 mb-2">{{ storeSuccess }}</div>

                                <form class="d-flex flex-column gap-2" @submit.prevent="submitStoreForm">
                                    <div>
                                        <label for="saStoreName" class="form-label small fw-semibold mb-1">Nama Toko</label>
                                        <input id="saStoreName" v-model="storeForm.name" type="text" class="form-control form-control-sm" required />
                                    </div>
                                    <div v-if="!editingStoreId">
                                        <label for="saStoreSlug" class="form-label small fw-semibold mb-1">Slug URL (Opsional)</label>
                                        <input id="saStoreSlug" v-model="storeForm.slug" type="text" class="form-control form-control-sm" placeholder="cabang-bandung" />
                                    </div>
                                    <div>
                                        <label for="saStoreStatus" class="form-label small fw-semibold mb-1">Status</label>
                                        <select id="saStoreStatus" v-model="storeForm.status" class="form-select form-select-sm">
                                            <option value="active">Aktif</option>
                                            <option value="suspended">Dinonaktifkan</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label for="saStoreOrigin" class="form-label small fw-semibold mb-1">Kode Kecamatan Asal Pengiriman</label>
                                        <input id="saStoreOrigin" v-model="storeForm.origin_destination_code" type="text" class="form-control form-control-sm tabular-nums" placeholder="Contoh: 317405" />
                                    </div>
                                    <div>
                                        <label for="saStorePhone" class="form-label small fw-semibold mb-1">Nomor HP / Telepon Toko</label>
                                        <input id="saStorePhone" v-model="storeForm.phone" type="tel" class="form-control form-control-sm tabular-nums" placeholder="0812xxxxxxxx" />
                                    </div>
                                    <div>
                                        <label for="saStoreAddress" class="form-label small fw-semibold mb-1">Alamat Toko</label>
                                        <textarea id="saStoreAddress" v-model="storeForm.address_line" rows="2" class="form-control form-control-sm"></textarea>
                                    </div>
                                    <div>
                                        <label for="saStoreOwner" class="form-label small fw-semibold mb-1">Email Owner Toko (Opsional)</label>
                                        <input id="saStoreOwner" v-model="storeForm.owner_email" type="email" class="form-control form-control-sm" placeholder="owner@contoh.com" />
                                    </div>
                                    <div class="form-check my-1">
                                        <input id="saStorePickup" v-model="storeForm.supports_pickup" type="checkbox" class="form-check-input" />
                                        <label for="saStorePickup" class="form-check-label small">Mendukung Ambil di Toko (Pickup)</label>
                                    </div>
                                    <button type="submit" class="btn btn-primary btn-sm rounded-3 py-2 fw-semibold" :disabled="savingStore">
                                        {{ savingStore ? 'Menyimpan...' : (editingStoreId ? 'Simpan Perubahan' : 'Buat Toko Baru') }}
                                    </button>
                                </form>
                            </div>
                        </div>

                        <div class="col-12 col-lg-8">
                            <form class="d-flex flex-wrap gap-2 mb-3" @submit.prevent="fetchStores(1)">
                                <label for="saSearchStores" class="visually-hidden">Cari toko</label>
                                <input
                                    id="saSearchStores"
                                    v-model="storeSearch"
                                    type="search"
                                    class="form-control form-control-sm flex-grow-1"
                                    style="min-width: 180px;"
                                    placeholder="Cari nama toko, slug, atau kode asal..."
                                />
                                <button type="submit" class="btn btn-sm btn-outline-primary rounded-3">Cari</button>
                            </form>

                            <div v-if="loadingStores" class="text-center py-4 small text-secondary">Memuat daftar toko...</div>
                            <div v-else class="d-flex flex-column gap-2">
                                <div v-for="st in stores" :key="st.id" class="border rounded-3 p-3 small">
                                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                                        <div class="icl-wrap-anywhere">
                                            <div class="fw-bold text-dark">
                                                {{ st.name }}
                                                <span v-if="st.is_default" class="badge bg-light border text-secondary ms-1">Default</span>
                                            </div>
                                            <div class="text-secondary">
                                                /{{ st.slug }} &bull; Kode Asal: <span class="tabular-nums">{{ st.origin_destination_code || '-' }}</span>
                                            </div>
                                            <div class="text-secondary mt-1">
                                                Produk: <strong class="text-dark tabular-nums">{{ st.products_count }}</strong> &bull;
                                                Pesanan: <strong class="text-dark tabular-nums">{{ st.orders_count }}</strong> &bull;
                                                Anggota: <strong class="text-dark tabular-nums">{{ st.members_count }}</strong>
                                            </div>
                                            <div v-if="st.owners && st.owners.length > 0" class="text-secondary mt-1">
                                                Owner: {{ st.owners.map((o) => o.email).join(', ') }}
                                            </div>
                                        </div>

                                        <div class="d-flex flex-wrap align-items-center gap-2">
                                            <span class="badge rounded-pill" :class="st.status === 'active' ? 'bg-success-subtle text-primary' : 'bg-danger-subtle text-danger'">
                                                {{ st.status_label }}
                                            </span>
                                            <a :href="`/stores/${st.slug}`" class="btn btn-sm btn-outline-primary rounded-3">Etalase Toko</a>
                                            <button type="button" class="btn btn-sm btn-outline-secondary rounded-3" @click="startEditStore(st)">Edit</button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- TAB 2: USERS -->
                <div v-else-if="activeTab === 'users'" class="icl-dash-card">
                    <div class="pb-3 mb-3 border-bottom">
                        <h1 class="h5 fw-bold mb-1">Manajemen User</h1>
                        <p class="small text-secondary mb-0">Kelola status aktif pengguna dan hak akses Super Admin.</p>
                    </div>

                    <form class="row g-2 mb-3" @submit.prevent="fetchUsers(1)">
                        <div class="col-12 col-md-5">
                            <label for="saUserSearch" class="visually-hidden">Cari pengguna</label>
                            <input id="saUserSearch" v-model="userSearch" type="search" class="form-control form-control-sm" placeholder="Cari nama, email, atau nomor HP..." />
                        </div>
                        <div class="col-12 col-md-4">
                            <label for="saUserRoleFilter" class="visually-hidden">Filter peran</label>
                            <select id="saUserRoleFilter" v-model="userRoleFilter" class="form-select form-select-sm" @change="fetchUsers(1)">
                                <option value="">Semua Akun</option>
                                <option value="super_admin">Super Admin</option>
                                <option value="store_member">Anggota / Admin Toko</option>
                                <option value="customer">Pelanggan Biasa</option>
                            </select>
                        </div>
                        <div class="col-12 col-md-3 d-grid">
                            <button type="submit" class="btn btn-sm btn-outline-primary rounded-3">Cari</button>
                        </div>
                    </form>

                    <div v-if="userError" class="alert alert-danger small py-2 px-3 rounded-3 mb-3">{{ userError }}</div>
                    <div v-if="userSuccess" class="alert alert-success small py-2 px-3 rounded-3 mb-3">{{ userSuccess }}</div>

                    <div v-if="loadingUsers" class="text-center py-4 small text-secondary">Memuat daftar pengguna...</div>
                    <div v-else class="table-responsive">
                        <table class="table table-sm align-middle mb-0 small">
                            <thead class="text-secondary">
                                <tr>
                                    <th>Pengguna</th>
                                    <th>Akses Toko</th>
                                    <th>Order</th>
                                    <th>Status</th>
                                    <th class="text-end">Kontrol Akses</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="u in users" :key="u.id">
                                    <td class="icl-wrap-anywhere">
                                        <div class="fw-semibold text-dark">
                                            {{ u.name }}
                                            <span v-if="u.is_super_admin" class="badge bg-dark text-white ms-1">Super Admin</span>
                                        </div>
                                        <div class="text-secondary">{{ u.email }} &bull; <span class="tabular-nums">{{ u.phone || '-' }}</span></div>
                                    </td>
                                    <td>
                                        <div v-if="u.store_memberships && u.store_memberships.length > 0" class="d-flex flex-wrap gap-1">
                                            <span v-for="m in u.store_memberships" :key="`${u.id}-${m.store_id}`" class="badge icl-badge-wrap bg-light border text-dark fw-normal">
                                                {{ m.store_name }} ({{ m.role }})
                                            </span>
                                        </div>
                                        <span v-else class="text-secondary">Pelanggan</span>
                                    </td>
                                    <td class="tabular-nums">{{ u.orders_count ?? 0 }}</td>
                                    <td>
                                        <span class="badge rounded-pill" :class="u.is_active ? 'bg-success-subtle text-primary' : 'bg-danger-subtle text-danger'">
                                            {{ u.is_active ? 'Aktif' : 'Nonaktif' }}
                                        </span>
                                    </td>
                                    <td class="text-end">
                                        <div class="d-inline-flex flex-wrap justify-content-end gap-1">
                                            <button
                                                type="button"
                                                class="btn btn-sm rounded-3"
                                                :class="u.is_active ? 'btn-outline-danger' : 'btn-outline-success'"
                                                :disabled="mutatingUserId === u.id || u.id === currentUserId"
                                                @click="toggleUserFlag(u, 'is_active')"
                                            >
                                                {{ u.is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                            </button>
                                            <button
                                                type="button"
                                                class="btn btn-sm btn-outline-dark rounded-3"
                                                :disabled="mutatingUserId === u.id || u.id === currentUserId"
                                                @click="toggleUserFlag(u, 'is_super_admin')"
                                            >
                                                {{ u.is_super_admin ? 'Cabut Super Admin' : 'Jadikan Super Admin' }}
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- TAB 3: TAXONOMY -->
                <div v-else-if="activeTab === 'taxonomy'" class="icl-dash-card">
                    <div class="pb-3 mb-3 border-bottom">
                        <h1 class="h5 fw-bold mb-1">Kategori &amp; Atribut Global</h1>
                        <p class="small text-secondary mb-0">Kelola taksonomi katalog bersama seluruh toko.</p>
                    </div>

                    <div class="row g-4">
                        <div class="col-12 col-lg-6">
                            <h2 class="h6 fw-bold mb-2">Tambah Kategori Global</h2>
                            <div v-if="taxonomyError" class="alert alert-danger small py-2 px-3 rounded-3 mb-2">{{ taxonomyError }}</div>
                            <div v-if="taxonomySuccess" class="alert alert-success small py-2 px-3 rounded-3 mb-2">{{ taxonomySuccess }}</div>

                            <form class="border rounded-3 p-3 bg-light-subtle mb-3 d-flex flex-column gap-2" @submit.prevent="createCategory">
                                <div>
                                    <label for="taxCatParent" class="form-label small fw-semibold mb-1">Induk Kategori (Opsional)</label>
                                    <select id="taxCatParent" v-model="categoryForm.parent_id" class="form-select form-select-sm">
                                        <option value="">(Kategori Utama)</option>
                                        <option v-for="cat in flatCategories" :key="cat.id" :value="cat.id">
                                            {{ cat.depth > 0 ? '- ' : '' }}{{ cat.name }}
                                        </option>
                                    </select>
                                </div>
                                <div>
                                    <label for="taxCatName" class="form-label small fw-semibold mb-1">Nama Kategori</label>
                                    <input id="taxCatName" v-model="categoryForm.name" type="text" class="form-control form-control-sm" required />
                                </div>
                                <div>
                                    <label for="taxCatSlug" class="form-label small fw-semibold mb-1">Slug (Opsional)</label>
                                    <input id="taxCatSlug" v-model="categoryForm.slug" type="text" class="form-control form-control-sm" />
                                </div>
                                <button type="submit" class="btn btn-primary btn-sm rounded-3" :disabled="savingTaxonomy">Simpan Kategori</button>
                            </form>

                            <div class="small fw-semibold mb-2">Daftar Kategori Terdaftar</div>
                            <ul class="list-group list-group-flush border rounded-3 small">
                                <li v-for="cat in flatCategories" :key="cat.id" class="list-group-item d-flex justify-content-between align-items-center">
                                    <span>{{ cat.depth > 0 ? '-- ' : '' }}{{ cat.name }}</span>
                                    <span class="text-secondary">{{ cat.slug }}</span>
                                </li>
                            </ul>
                        </div>

                        <div class="col-12 col-lg-6">
                            <h2 class="h6 fw-bold mb-2">Tambah Atribut Katalog Global</h2>
                            <form class="border rounded-3 p-3 bg-light-subtle mb-3 d-flex flex-column gap-2" @submit.prevent="createAttribute">
                                <div class="row g-2">
                                    <div class="col-6">
                                        <label for="taxAttrCode" class="form-label small fw-semibold mb-1">Kode (snake_case)</label>
                                        <input id="taxAttrCode" v-model="attributeForm.code" type="text" class="form-control form-control-sm" placeholder="gpu_vram" required />
                                    </div>
                                    <div class="col-6">
                                        <label for="taxAttrName" class="form-label small fw-semibold mb-1">Nama Atribut</label>
                                        <input id="taxAttrName" v-model="attributeForm.name" type="text" class="form-control form-control-sm" placeholder="Kapasitas VRAM" required />
                                    </div>
                                    <div class="col-6">
                                        <label for="taxAttrType" class="form-label small fw-semibold mb-1">Tipe Input</label>
                                        <select id="taxAttrType" v-model="attributeForm.input_type" class="form-select form-select-sm">
                                            <option value="text">Text</option>
                                            <option value="select">Select</option>
                                            <option value="number">Number</option>
                                            <option value="boolean">Boolean</option>
                                        </select>
                                    </div>
                                    <div class="col-6">
                                        <label for="taxAttrUnit" class="form-label small fw-semibold mb-1">Satuan (Opsional)</label>
                                        <input id="taxAttrUnit" v-model="attributeForm.unit" type="text" class="form-control form-control-sm" placeholder="GB" />
                                    </div>
                                </div>
                                <div class="d-flex flex-wrap gap-3 my-1">
                                    <div class="form-check">
                                        <input id="taxAttrVariant" v-model="attributeForm.is_variant" type="checkbox" class="form-check-input" />
                                        <label for="taxAttrVariant" class="form-check-label small">Sumbu Varian</label>
                                    </div>
                                    <div class="form-check">
                                        <input id="taxAttrFilterable" v-model="attributeForm.is_filterable" type="checkbox" class="form-check-input" />
                                        <label for="taxAttrFilterable" class="form-check-label small">Filter Katalog</label>
                                    </div>
                                </div>
                                <button type="submit" class="btn btn-primary btn-sm rounded-3" :disabled="savingTaxonomy">Simpan Atribut</button>
                            </form>

                            <div class="small fw-semibold mb-2">Atribut Katalog ({{ attributes.length }})</div>
                            <div v-if="loadingTaxonomy" class="small text-secondary">Memuat atribut...</div>
                            <ul v-else class="list-group list-group-flush border rounded-3 small">
                                <li v-for="attr in attributes" :key="attr.id" class="list-group-item d-flex flex-wrap justify-content-between align-items-center gap-2">
                                    <span>
                                        <strong>{{ attr.name }}</strong> <span class="text-secondary">({{ attr.code }})</span>
                                    </span>
                                    <span class="badge bg-light border text-dark">{{ attr.input_type }}</span>
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>

                <!-- TAB 4: PAYMENTS & LATE SETTLEMENT REVIEW -->
                <div v-else class="icl-dash-card">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 pb-3 mb-3 border-bottom">
                        <div>
                            <h1 class="h5 fw-bold mb-1">Audit Pembayaran &amp; Late Settlement</h1>
                            <p class="small text-secondary mb-0">Pantau pembayaran yang ditandai <code>needs_review</code> atau seluruh mutasi pembayaran lintas toko.</p>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-primary rounded-3" :disabled="loadingPayments" @click="fetchAdminPayments(1)">
                            Segarkan
                        </button>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-12 col-sm-4">
                            <label for="payReviewFilter" class="form-label small fw-semibold mb-1">Status Review</label>
                            <select id="payReviewFilter" v-model="paymentNeedsReview" class="form-select form-select-sm" @change="fetchAdminPayments(1)">
                                <option value="1">Perlu Review Saja (needs_review=1)</option>
                                <option value="">Semua Pembayaran</option>
                                <option value="0">Normal (needs_review=0)</option>
                            </select>
                        </div>
                        <div class="col-12 col-sm-4">
                            <label for="payStatusFilter" class="form-label small fw-semibold mb-1">Status Transaksi</label>
                            <select id="payStatusFilter" v-model="paymentStatusFilter" class="form-select form-select-sm" @change="fetchAdminPayments(1)">
                                <option value="">Semua Status</option>
                                <option value="pending">Pending</option>
                                <option value="paid">Paid</option>
                                <option value="failed">Failed</option>
                                <option value="expired">Expired</option>
                                <option value="refunded">Refunded</option>
                            </select>
                        </div>
                        <div class="col-12 col-sm-4">
                            <label for="payProviderFilter" class="form-label small fw-semibold mb-1">Metode Pembayaran</label>
                            <select id="payProviderFilter" v-model="paymentProviderFilter" class="form-select form-select-sm" @change="fetchAdminPayments(1)">
                                <option value="">Semua Metode</option>
                                <option value="midtrans">Midtrans</option>
                                <option value="manual_transfer">Transfer Manual</option>
                            </select>
                        </div>
                    </div>

                    <div v-if="paymentError" class="alert alert-danger small rounded-3 mb-3">{{ paymentError }}</div>
                    <div v-if="loadingPayments" class="text-center py-4 small text-secondary">Memuat daftar pembayaran...</div>
                    <div v-else-if="payments.length === 0" class="text-center py-4 small text-secondary">
                        Tidak ada transaksi pembayaran yang sesuai filter saat ini.
                    </div>
                    <div v-else class="table-responsive">
                        <table class="table table-sm align-middle mb-0 small">
                            <thead class="text-secondary">
                                <tr>
                                    <th>Referensi / Checkout</th>
                                    <th>Metode</th>
                                    <th>Nominal</th>
                                    <th>Status</th>
                                    <th>Review</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="pay in payments" :key="pay.id">
                                    <td class="icl-wrap-anywhere">
                                        <div class="fw-semibold text-primary tabular-nums">{{ pay.checkout_code || `#${pay.checkout_id}` }}</div>
                                        <div class="text-secondary tabular-nums">{{ pay.external_order_id }}</div>
                                    </td>
                                    <td>{{ pay.provider_label }}</td>
                                    <td class="fw-bold tabular-nums">{{ formatIdr(pay.gross_amount) }}</td>
                                    <td>
                                        <span class="badge rounded-pill bg-success-subtle text-primary">{{ pay.status_label }}</span>
                                    </td>
                                    <td class="icl-wrap-anywhere">
                                        <span v-if="pay.needs_review" class="badge bg-danger-subtle text-danger me-1">Perlu Review</span>
                                        <span class="text-secondary">{{ pay.review_reason || '-' }}</span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
    </div>
</template>
