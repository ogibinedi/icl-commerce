<script setup>
import { computed, reactive, ref } from 'vue';
import apiClient from '../lib/apiClient';

const props = defineProps({
    initialData: {
        type: Object,
        required: true,
    },
    apiBaseUrl: {
        type: String,
        required: true,
    },
});

const activeTab = ref('settings');
const settingsList = ref(Array.isArray(props.initialData?.settings) ? [...props.initialData.settings] : []);
const pagesList = ref(Array.isArray(props.initialData?.pages) ? [...props.initialData.pages] : []);
const menusList = ref(Array.isArray(props.initialData?.menus) ? [...props.initialData.menus] : []);

// Settings form map
const settingsForm = reactive(
    Object.fromEntries(
        settingsList.value.map((s) => [s.key, s.type === 'boolean' ? s.value === '1' : String(s.value ?? '')]),
    ),
);
const savingSettings = ref(false);
const settingsSuccess = ref('');
const settingsError = ref('');

// Pages CRUD state
const editingPageId = ref(null);
const savingPage = ref(false);
const pageSuccess = ref('');
const pageError = ref('');
const pageForm = reactive({
    title: '',
    slug: '',
    excerpt: '',
    content: '',
    is_published: true,
    sort_order: 10,
});

// Menus CRUD state
const selectedLocation = ref('storefront_header');
const editingMenuId = ref(null);
const editingIsSystem = ref(false);
const editingHardCeiling = ref(null);
const savingMenu = ref(false);
const menuSuccess = ref('');
const menuError = ref('');
const menuForm = reactive({
    location: 'storefront_header',
    label: '',
    icon: '',
    url: '',
    allowed_roles: ['owner', 'admin', 'staff'],
    open_in_new_tab: false,
    sort_order: 50,
    is_active: true,
});

const locationOptions = [
    { value: 'storefront_header', label: 'Header Storefront' },
    { value: 'storefront_footer', label: 'Footer Storefront' },
    { value: 'admin_sidebar_platform', label: 'Sidebar Super Admin' },
    { value: 'admin_sidebar_store', label: 'Sidebar Admin Toko' },
];

const storeRoleOptions = [
    { value: 'owner', label: 'Owner Toko' },
    { value: 'admin', label: 'Admin Toko' },
    { value: 'staff', label: 'Staf Toko' },
];

const filteredMenus = computed(() =>
    menusList.value
        .filter((m) => m.location === selectedLocation.value)
        .sort((a, b) => Number(a.sort_order || 0) - Number(b.sort_order || 0)),
);

async function reloadOverview() {
    const res = await apiClient.get(`${props.apiBaseUrl}/overview`);
    const data = res.data?.data || {};
    if (Array.isArray(data.settings)) {
        settingsList.value = data.settings;
        for (const s of data.settings) {
            settingsForm[s.key] = s.type === 'boolean' ? s.value === '1' : String(s.value ?? '');
        }
    }
    if (Array.isArray(data.pages)) {
        pagesList.value = data.pages;
    }
    if (Array.isArray(data.menus)) {
        menusList.value = data.menus;
    }
}

async function saveSettings() {
    savingSettings.value = true;
    settingsSuccess.value = '';
    settingsError.value = '';

    try {
        const res = await apiClient.put(`${props.apiBaseUrl}/settings`, settingsForm);
        if (Array.isArray(res.data?.data?.settings)) {
            settingsList.value = res.data.data.settings;
        }
        settingsSuccess.value = res.data?.message || 'Pengaturan situs berhasil disimpan.';
    } catch (err) {
        settingsError.value = err?.message || 'Gagal menyimpan pengaturan situs.';
    } finally {
        savingSettings.value = false;
    }
}

function resetPageForm() {
    editingPageId.value = null;
    pageForm.title = '';
    pageForm.slug = '';
    pageForm.excerpt = '';
    pageForm.content = '';
    pageForm.is_published = true;
    pageForm.sort_order = 10;
    pageError.value = '';
}

function startEditPage(page) {
    editingPageId.value = page.id;
    pageForm.title = page.title || '';
    pageForm.slug = page.slug || '';
    pageForm.excerpt = page.excerpt || '';
    pageForm.content = page.content || '';
    pageForm.is_published = Boolean(page.is_published);
    pageForm.sort_order = Number(page.sort_order ?? 0);
    pageError.value = '';
    pageSuccess.value = '';
}

async function submitPage() {
    savingPage.value = true;
    pageError.value = '';
    pageSuccess.value = '';

    try {
        const payload = {
            title: pageForm.title,
            slug: pageForm.slug,
            excerpt: pageForm.excerpt,
            content: pageForm.content,
            is_published: Boolean(pageForm.is_published),
            sort_order: Number(pageForm.sort_order || 0),
        };

        if (editingPageId.value) {
            const res = await apiClient.patch(`${props.apiBaseUrl}/pages/${editingPageId.value}`, payload);
            pageSuccess.value = res.data?.message || 'Halaman statis diperbarui.';
        } else {
            const res = await apiClient.post(`${props.apiBaseUrl}/pages`, payload);
            pageSuccess.value = res.data?.message || 'Halaman statis ditambahkan.';
        }

        resetPageForm();
        await reloadOverview();
    } catch (err) {
        pageError.value = err?.message || 'Gagal menyimpan halaman.';
    } finally {
        savingPage.value = false;
    }
}

async function deletePage(page) {
    pageError.value = '';
    pageSuccess.value = '';
    try {
        await apiClient.delete(`${props.apiBaseUrl}/pages/${page.id}`);
        if (editingPageId.value === page.id) {
            resetPageForm();
        }
        pageSuccess.value = 'Halaman berhasil dihapus.';
        await reloadOverview();
    } catch (err) {
        pageError.value = err?.message || 'Gagal menghapus halaman.';
    }
}

function selectLocation(location) {
    selectedLocation.value = location;
    resetMenuForm();
}

function resetMenuForm() {
    editingMenuId.value = null;
    editingIsSystem.value = false;
    editingHardCeiling.value = null;
    menuForm.location = selectedLocation.value;
    menuForm.label = '';
    menuForm.icon = '';
    menuForm.url = '';
    menuForm.allowed_roles = selectedLocation.value === 'admin_sidebar_store' ? ['owner', 'admin', 'staff'] : [];
    menuForm.open_in_new_tab = false;
    menuForm.sort_order = 50;
    menuForm.is_active = true;
    menuError.value = '';
}

function startEditMenu(menu) {
    editingMenuId.value = menu.id;
    editingIsSystem.value = Boolean(menu.is_system);
    editingHardCeiling.value = Array.isArray(menu.hard_role_ceiling) ? [...menu.hard_role_ceiling] : null;
    menuForm.location = menu.location;
    menuForm.label = menu.label || '';
    menuForm.icon = menu.icon || '';
    menuForm.url = menu.url || '';
    menuForm.allowed_roles = Array.isArray(menu.allowed_roles) ? [...menu.allowed_roles] : [];
    menuForm.open_in_new_tab = Boolean(menu.open_in_new_tab);
    menuForm.sort_order = Number(menu.sort_order ?? 0);
    menuForm.is_active = Boolean(menu.is_active);
    menuError.value = '';
    menuSuccess.value = '';
}

async function submitMenu() {
    savingMenu.value = true;
    menuError.value = '';
    menuSuccess.value = '';

    try {
        const payload = {
            label: menuForm.label,
            icon: menuForm.icon || null,
            sort_order: Number(menuForm.sort_order || 0),
            open_in_new_tab: Boolean(menuForm.open_in_new_tab),
            is_active: Boolean(menuForm.is_active),
        };

        if (!editingIsSystem.value) {
            payload.url = menuForm.url;
        }
        if (menuForm.location === 'admin_sidebar_store') {
            payload.allowed_roles = [...menuForm.allowed_roles];
        }

        if (editingMenuId.value) {
            const res = await apiClient.patch(`${props.apiBaseUrl}/menus/${editingMenuId.value}`, payload);
            menuSuccess.value = res.data?.message || 'Menu berhasil diperbarui.';
        } else {
            payload.location = menuForm.location;
            const res = await apiClient.post(`${props.apiBaseUrl}/menus`, payload);
            menuSuccess.value = res.data?.message || 'Menu berhasil ditambahkan.';
        }

        resetMenuForm();
        await reloadOverview();
    } catch (err) {
        menuError.value = err?.message || 'Gagal menyimpan menu navigasi.';
    } finally {
        savingMenu.value = false;
    }
}

async function deleteMenu(menu) {
    menuError.value = '';
    menuSuccess.value = '';
    try {
        await apiClient.delete(`${props.apiBaseUrl}/menus/${menu.id}`);
        if (editingMenuId.value === menu.id) {
            resetMenuForm();
        }
        menuSuccess.value = 'Menu kustom berhasil dihapus.';
        await reloadOverview();
    } catch (err) {
        menuError.value = err?.message || 'Gagal menghapus menu.';
    }
}
</script>

<template>
    <div class="d-flex flex-column gap-3">
        <div class="icl-dash-card p-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div>
                <h1 class="h5 fw-bold mb-1">Pengaturan Halaman, Situs &amp; Menu Dinamis</h1>
                <p class="small text-secondary mb-0">
                    Kelola identitas storefront, halaman informasi publik, serta susunan menu navigasi toko dan sidebar admin.
                </p>
            </div>

            <div class="btn-group btn-group-sm" role="tablist" aria-label="Kategori Pengaturan CMS">
                <button
                    type="button"
                    role="tab"
                    class="btn icl-touch-btn px-3"
                    :class="activeTab === 'settings' ? 'btn-primary' : 'btn-outline-secondary'"
                    @click="activeTab = 'settings'"
                >
                    <i class="fa-solid fa-gear me-1" aria-hidden="true"></i>Pengaturan Situs
                </button>
                <button
                    type="button"
                    role="tab"
                    class="btn icl-touch-btn px-3"
                    :class="activeTab === 'pages' ? 'btn-primary' : 'btn-outline-secondary'"
                    @click="activeTab = 'pages'"
                >
                    <i class="fa-regular fa-file-lines me-1" aria-hidden="true"></i>Halaman Statis
                </button>
                <button
                    type="button"
                    role="tab"
                    class="btn icl-touch-btn px-3"
                    :class="activeTab === 'menus' ? 'btn-primary' : 'btn-outline-secondary'"
                    @click="activeTab = 'menus'"
                >
                    <i class="fa-solid fa-bars-staggered me-1" aria-hidden="true"></i>Menu Dinamis
                </button>
            </div>
        </div>

        <!-- TAB 1: SITE SETTINGS -->
        <form v-if="activeTab === 'settings'" class="icl-dash-card p-4" @submit.prevent="saveSettings">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pb-3 mb-3 border-bottom">
                <h2 class="h6 fw-bold mb-0">Identitas Storefront, Banner Pengumuman &amp; Footer</h2>
                <button type="submit" class="btn btn-primary btn-sm rounded-3 px-3 icl-touch-btn fw-semibold" :disabled="savingSettings">
                    <i class="fa-solid fa-floppy-disk me-1" aria-hidden="true"></i>
                    {{ savingSettings ? 'Menyimpan...' : 'Simpan Pengaturan' }}
                </button>
            </div>

            <div v-if="settingsError" class="alert alert-danger small py-2 px-3 rounded-3 mb-3" role="alert">{{ settingsError }}</div>
            <div v-if="settingsSuccess" class="alert alert-success small py-2 px-3 rounded-3 mb-3" role="status">{{ settingsSuccess }}</div>

            <div class="row g-3">
                <div
                    v-for="item in settingsList"
                    :key="item.key"
                    class="col-12"
                    :class="item.type === 'textarea' ? 'col-md-12' : 'col-md-6'"
                >
                    <div v-if="item.type === 'boolean'" class="border rounded-3 p-3 bg-light-subtle h-100 d-flex align-items-center">
                        <div class="form-check form-switch mb-0">
                            <input
                                :id="`set_${item.key}`"
                                v-model="settingsForm[item.key]"
                                type="checkbox"
                                class="form-check-input"
                            />
                            <label :for="`set_${item.key}`" class="form-check-label small fw-semibold text-dark">
                                {{ item.label }}
                            </label>
                        </div>
                    </div>

                    <div v-else-if="item.type === 'textarea'">
                        <label :for="`set_${item.key}`" class="form-label small fw-semibold text-dark mb-1">{{ item.label }}</label>
                        <textarea
                            :id="`set_${item.key}`"
                            v-model="settingsForm[item.key]"
                            rows="3"
                            class="form-control form-control-sm"
                        ></textarea>
                    </div>

                    <div v-else>
                        <label :for="`set_${item.key}`" class="form-label small fw-semibold text-dark mb-1">{{ item.label }}</label>
                        <input
                            :id="`set_${item.key}`"
                            v-model="settingsForm[item.key]"
                            type="text"
                            class="form-control form-control-sm"
                        />
                    </div>
                </div>
            </div>
        </form>

        <!-- TAB 2: CMS STATIC PAGES -->
        <div v-else-if="activeTab === 'pages'" class="row g-3">
            <div class="col-12 col-lg-5">
                <div class="icl-dash-card p-4">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h2 class="h6 fw-bold mb-0">{{ editingPageId ? 'Ubah Halaman Statis' : 'Buat Halaman Baru' }}</h2>
                        <button v-if="editingPageId" type="button" class="btn btn-sm btn-outline-secondary rounded-3" @click="resetPageForm">Batal</button>
                    </div>

                    <div v-if="pageError" class="alert alert-danger small py-2 px-3 rounded-3 mb-2">{{ pageError }}</div>
                    <div v-if="pageSuccess" class="alert alert-success small py-2 px-3 rounded-3 mb-2">{{ pageSuccess }}</div>

                    <form class="d-flex flex-column gap-2" @submit.prevent="submitPage">
                        <div>
                            <label for="cmsPageTitle" class="form-label small fw-semibold mb-1">Judul Halaman</label>
                            <input id="cmsPageTitle" v-model="pageForm.title" type="text" class="form-control form-control-sm" required />
                        </div>
                        <div>
                            <label for="cmsPageSlug" class="form-label small fw-semibold mb-1">Slug URL (/pages/slug)</label>
                            <input id="cmsPageSlug" v-model="pageForm.slug" type="text" class="form-control form-control-sm" placeholder="contoh: cara-belanja" />
                        </div>
                        <div>
                            <label for="cmsPageExcerpt" class="form-label small fw-semibold mb-1">Ringkasan Singkat</label>
                            <input id="cmsPageExcerpt" v-model="pageForm.excerpt" type="text" class="form-control form-control-sm" />
                        </div>
                        <div>
                            <label for="cmsPageContent" class="form-label small fw-semibold mb-1">Isi Halaman (Gunakan ## Judul, ### Subjudul, - Daftar)</label>
                            <textarea id="cmsPageContent" v-model="pageForm.content" rows="7" class="form-control form-control-sm" required></textarea>
                        </div>
                        <div class="row g-2">
                            <div class="col-6">
                                <label for="cmsPageSort" class="form-label small fw-semibold mb-1">Urutan</label>
                                <input id="cmsPageSort" v-model.number="pageForm.sort_order" type="number" min="0" class="form-control form-control-sm" />
                            </div>
                            <div class="col-6 d-flex align-items-end">
                                <div class="form-check mb-1">
                                    <input id="cmsPagePub" v-model="pageForm.is_published" type="checkbox" class="form-check-input" />
                                    <label for="cmsPagePub" class="form-check-label small fw-semibold">Terbitkan Halaman</label>
                                </div>
                            </div>
                        </div>

                        <button type="submit" class="btn btn-primary btn-sm rounded-3 icl-touch-btn fw-semibold mt-2" :disabled="savingPage">
                            {{ savingPage ? 'Menyimpan...' : (editingPageId ? 'Simpan Perubahan' : 'Buat Halaman') }}
                        </button>
                    </form>
                </div>
            </div>

            <div class="col-12 col-lg-7">
                <div class="icl-dash-card p-4">
                    <h2 class="h6 fw-bold mb-3">Daftar Halaman Publik ({{ pagesList.length }})</h2>

                    <div v-if="pagesList.length === 0" class="rounded-3 bg-light p-4 text-center small text-secondary">
                        Belum ada halaman statis yang dibuat.
                    </div>

                    <div v-else class="d-flex flex-column gap-2">
                        <div v-for="pg in pagesList" :key="pg.id" class="border rounded-3 p-3 small">
                            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                                <div class="min-w-0">
                                    <div class="fw-bold text-dark">{{ pg.title }}</div>
                                    <div class="text-secondary icl-wrap-anywhere">/pages/{{ pg.slug }} &bull; Urutan: {{ pg.sort_order }}</div>
                                </div>
                                <div class="d-flex flex-wrap align-items-center gap-2">
                                    <span class="badge rounded-pill" :class="pg.is_published ? 'bg-success-subtle text-primary' : 'bg-secondary-subtle text-secondary'">
                                        {{ pg.is_published ? 'Terbit' : 'Draf' }}
                                    </span>
                                    <a v-if="pg.is_published" :href="pg.public_url" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-primary rounded-3">
                                        Lihat
                                    </a>
                                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-3" @click="startEditPage(pg)">Ubah</button>
                                    <button type="button" class="btn btn-sm btn-outline-danger rounded-3" @click="deletePage(pg)">Hapus</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- TAB 3: DYNAMIC NAVIGATION MENUS -->
        <div v-else class="d-flex flex-column gap-3">
            <div class="icl-dash-card p-3 d-flex flex-wrap gap-2">
                <button
                    v-for="loc in locationOptions"
                    :key="loc.value"
                    type="button"
                    class="btn btn-sm rounded-3 icl-touch-btn px-3"
                    :class="selectedLocation === loc.value ? 'btn-primary' : 'btn-outline-secondary'"
                    @click="selectLocation(loc.value)"
                >
                    {{ loc.label }}
                </button>
            </div>

            <div class="row g-3">
                <div class="col-12 col-lg-5">
                    <div class="icl-dash-card p-4">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h2 class="h6 fw-bold mb-0">{{ editingMenuId ? 'Ubah Item Menu' : 'Tambah Item Menu' }}</h2>
                            <button v-if="editingMenuId" type="button" class="btn btn-sm btn-outline-secondary rounded-3" @click="resetMenuForm">Batal</button>
                        </div>

                        <div v-if="menuError" class="alert alert-danger small py-2 px-3 rounded-3 mb-2">{{ menuError }}</div>
                        <div v-if="menuSuccess" class="alert alert-success small py-2 px-3 rounded-3 mb-2">{{ menuSuccess }}</div>

                        <form class="d-flex flex-column gap-2" @submit.prevent="submitMenu">
                            <div>
                                <label for="menuLabel" class="form-label small fw-semibold mb-1">Label Menu</label>
                                <input id="menuLabel" v-model="menuForm.label" type="text" class="form-control form-control-sm" required />
                            </div>
                            <div>
                                <label for="menuIcon" class="form-label small fw-semibold mb-1">Ikon Font Awesome (Opsional)</label>
                                <input id="menuIcon" v-model="menuForm.icon" type="text" class="form-control form-control-sm" placeholder="fa-solid fa-tag" />
                            </div>
                            <div v-if="!editingIsSystem">
                                <label for="menuUrl" class="form-label small fw-semibold mb-1">URL Tujuan (Path Lokal / HTTPS)</label>
                                <input id="menuUrl" v-model="menuForm.url" type="text" class="form-control form-control-sm" placeholder="/pages/tentang-kami" required />
                            </div>
                            <div v-else class="rounded-3 bg-light p-2 small text-secondary">
                                Menu inti sistem menjaga rute tujuannya secara otomatis.
                            </div>

                            <div v-if="menuForm.location === 'admin_sidebar_store'" class="border rounded-3 p-2 bg-light-subtle">
                                <div class="small fw-semibold mb-1">Peran Toko yang Diizinkan</div>
                                <div class="d-flex flex-wrap gap-3">
                                    <div v-for="roleOpt in storeRoleOptions" :key="roleOpt.value" class="form-check mb-0">
                                        <input
                                            :id="`role_${roleOpt.value}`"
                                            v-model="menuForm.allowed_roles"
                                            :value="roleOpt.value"
                                            type="checkbox"
                                            class="form-check-input"
                                            :disabled="editingHardCeiling !== null && !editingHardCeiling.includes(roleOpt.value)"
                                        />
                                        <label :for="`role_${roleOpt.value}`" class="form-check-label small">{{ roleOpt.label }}</label>
                                    </div>
                                </div>
                            </div>

                            <div class="row g-2">
                                <div class="col-6">
                                    <label for="menuSort" class="form-label small fw-semibold mb-1">Urutan</label>
                                    <input id="menuSort" v-model.number="menuForm.sort_order" type="number" min="0" class="form-control form-control-sm" />
                                </div>
                                <div class="col-6 d-flex flex-column justify-content-end gap-1">
                                    <div class="form-check mb-0">
                                        <input id="menuActive" v-model="menuForm.is_active" type="checkbox" class="form-check-input" />
                                        <label for="menuActive" class="form-check-label small fw-semibold">Aktif</label>
                                    </div>
                                    <div class="form-check mb-0">
                                        <input id="menuBlank" v-model="menuForm.open_in_new_tab" type="checkbox" class="form-check-input" />
                                        <label for="menuBlank" class="form-check-label small">Tab Baru</label>
                                    </div>
                                </div>
                            </div>

                            <button type="submit" class="btn btn-primary btn-sm rounded-3 icl-touch-btn fw-semibold mt-2" :disabled="savingMenu">
                                {{ savingMenu ? 'Menyimpan...' : (editingMenuId ? 'Simpan Menu' : 'Tambah Menu') }}
                            </button>
                        </form>
                    </div>
                </div>

                <div class="col-12 col-lg-7">
                    <div class="icl-dash-card p-4">
                        <h2 class="h6 fw-bold mb-3">Daftar Item Menu ({{ filteredMenus.length }})</h2>

                        <div v-if="filteredMenus.length === 0" class="rounded-3 bg-light p-4 text-center small text-secondary">
                            Belum ada item menu pada lokasi ini.
                        </div>

                        <div v-else class="d-flex flex-column gap-2">
                            <div v-for="menu in filteredMenus" :key="menu.id" class="border rounded-3 p-3 small">
                                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                                    <div class="min-w-0">
                                        <div class="fw-bold text-dark d-flex align-items-center gap-2">
                                            <i v-if="menu.icon" :class="menu.icon" class="text-primary" aria-hidden="true"></i>
                                            <span>{{ menu.label }}</span>
                                            <span v-if="menu.is_system" class="badge bg-light border text-secondary">Sistem</span>
                                        </div>
                                        <div class="text-secondary icl-wrap-anywhere mt-1">
                                            URL: {{ menu.url || '-' }} &bull; Urutan: {{ menu.sort_order }}
                                        </div>
                                        <div v-if="menu.allowed_roles && menu.allowed_roles.length" class="text-secondary mt-1">
                                            Akses Peran: {{ menu.allowed_roles.join(', ') }}
                                        </div>
                                    </div>

                                    <div class="d-flex flex-wrap align-items-center gap-2">
                                        <span class="badge rounded-pill" :class="menu.is_active ? 'bg-success-subtle text-primary' : 'bg-secondary-subtle text-secondary'">
                                            {{ menu.is_active ? 'Aktif' : 'Nonaktif' }}
                                        </span>
                                        <button type="button" class="btn btn-sm btn-outline-secondary rounded-3" @click="startEditMenu(menu)">Ubah</button>
                                        <button v-if="!menu.is_system" type="button" class="btn btn-sm btn-outline-danger rounded-3" @click="deleteMenu(menu)">Hapus</button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
