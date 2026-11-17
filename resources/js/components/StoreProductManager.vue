<script setup>
import { computed, onMounted, ref } from 'vue';
import { apiFetch } from '../lib/apiClient';
import { formatIdr } from '../lib/money';

const props = defineProps({
    store: {
        type: Object,
        required: true,
    },
    categories: {
        type: Array,
        required: true,
    },
    apiBaseUrl: {
        type: String,
        required: true,
    },
});

const products = ref([]);
const loading = ref(false);
const search = ref('');
const alertMessage = ref('');
const alertType = ref('success');

const showForm = ref(false);
const editingProductId = ref(null);
const saving = ref(false);
const formError = ref('');

const stockTarget = ref(null);
const stockDelta = ref(1);
const stockReason = ref('admin_restock');
const stockNote = ref('');
const stockSaving = ref(false);

const imageTargetProduct = ref(null);
const imageFile = ref(null);
const imageIsPrimary = ref(true);
const imageUploading = ref(false);

const flatCategories = computed(() => {
    const out = [];
    for (const root of props.categories) {
        out.push(root);
        if (Array.isArray(root.children)) {
            for (const child of root.children) {
                out.push({ ...child, name: `${root.name} / ${child.name}` });
            }
        }
    }
    return out;
});

function defaultFormState() {
    const firstCat = flatCategories.value[0];
    return {
        category_id: firstCat ? firstCat.id : '',
        product_type: 'physical',
        name: '',
        description: '',
        is_active: true,
        specifications: {},
        variants: [
            {
                id: null,
                sku: '',
                price: 0,
                weight_grams: 200,
                initial_stock: 0,
                options: {},
            },
        ],
    };
}

const form = ref(defaultFormState());

const selectedCategory = computed(
    () => flatCategories.value.find((c) => c.id === Number(form.value.category_id)) || null,
);

const specAttributes = computed(() =>
    (selectedCategory.value?.attributes || []).filter((a) => !a.is_variant),
);

const variantAttributes = computed(() =>
    (selectedCategory.value?.attributes || []).filter((a) => a.is_variant),
);

function setNotice(message, type = 'success') {
    alertMessage.value = message;
    alertType.value = type;
}

async function fetchProducts() {
    loading.value = true;
    try {
        const params = new URLSearchParams();
        if (search.value.trim()) {
            params.set('search', search.value.trim());
        }
        const res = await apiFetch(`${props.apiBaseUrl}/products?${params.toString()}`);
        products.value = res.data || [];
    } catch (err) {
        setNotice(err.message, 'danger');
    } finally {
        loading.value = false;
    }
}

function openCreateForm() {
    editingProductId.value = null;
    formError.value = '';
    form.value = defaultFormState();
    showForm.value = true;
}

async function openEditForm(productId) {
    formError.value = '';
    try {
        const res = await apiFetch(`${props.apiBaseUrl}/products/${productId}`);
        const p = res.data;
        editingProductId.value = p.id;

        const specsMap = {};
        for (const s of p.specifications || []) {
            if (s.attribute_code) {
                specsMap[s.attribute_code] = s.option_code || s.value || '';
            }
        }

        const cat = flatCategories.value.find((c) => c.id === p.category?.id);
        const varAttrs = (cat?.attributes || []).filter((a) => a.is_variant);

        const mappedVariants = (p.variants || []).map((v) => {
            const optMap = {};
            for (const va of varAttrs) {
                const snapVal = v.attributes_snapshot?.[va.name];
                const foundOpt = (va.options || []).find((o) => o.value === snapVal);
                if (foundOpt) {
                    optMap[va.code] = foundOpt.code;
                }
            }
            return {
                id: v.id,
                sku: v.sku,
                price: v.price,
                weight_grams: v.weight_grams,
                initial_stock: 0,
                options: optMap,
            };
        });

        form.value = {
            category_id: p.category?.id || '',
            product_type: p.product_type || 'physical',
            name: p.name,
            description: p.description || '',
            is_active: Boolean(p.is_active),
            specifications: specsMap,
            variants: mappedVariants.length > 0 ? mappedVariants : defaultFormState().variants,
        };
        showForm.value = true;
    } catch (err) {
        setNotice(err.message, 'danger');
    }
}

function addVariantRow() {
    form.value.variants.push({
        id: null,
        sku: '',
        price: 0,
        weight_grams: 200,
        initial_stock: 0,
        options: {},
    });
}

function removeVariantRow(idx) {
    if (form.value.variants.length <= 1) {
        return;
    }
    form.value.variants.splice(idx, 1);
}

async function submitProduct() {
    saving.value = true;
    formError.value = '';
    try {
        const url = editingProductId.value
            ? `${props.apiBaseUrl}/products/${editingProductId.value}`
            : `${props.apiBaseUrl}/products`;
        const method = editingProductId.value ? 'PATCH' : 'POST';

        const res = await apiFetch(url, {
            method,
            body: JSON.stringify(form.value),
        });

        setNotice(res.message || 'Produk disimpan.');
        showForm.value = false;
        await fetchProducts();
    } catch (err) {
        formError.value = err.message;
    } finally {
        saving.value = false;
    }
}

async function deleteProduct(product) {
    if (!window.confirm(`Hapus produk "${product.name}"?`)) {
        return;
    }
    try {
        const res = await apiFetch(`${props.apiBaseUrl}/products/${product.id}`, {
            method: 'DELETE',
        });
        setNotice(res.message || 'Produk dihapus.');
        await fetchProducts();
    } catch (err) {
        setNotice(err.message, 'danger');
    }
}

function openStockModal(variant) {
    stockTarget.value = variant;
    stockDelta.value = 1;
    stockReason.value = 'admin_restock';
    stockNote.value = '';
}

async function submitStockAdjustment() {
    if (!stockTarget.value) {
        return;
    }
    stockSaving.value = true;
    try {
        const res = await apiFetch(`${props.apiBaseUrl}/variants/${stockTarget.value.id}/stock`, {
            method: 'PATCH',
            body: JSON.stringify({
                delta: Number(stockDelta.value),
                reason: stockReason.value,
                note: stockNote.value || null,
            }),
        });
        setNotice(res.message || 'Stok diperbarui.');
        stockTarget.value = null;
        await fetchProducts();
    } catch (err) {
        setNotice(err.message, 'danger');
    } finally {
        stockSaving.value = false;
    }
}

function openImageManager(product) {
    imageTargetProduct.value = product;
    imageFile.value = null;
    imageIsPrimary.value = true;
}

function onFileChange(event) {
    imageFile.value = event.target.files?.[0] || null;
}

async function uploadImage() {
    if (!imageTargetProduct.value || !imageFile.value) {
        return;
    }
    imageUploading.value = true;
    try {
        const fd = new FormData();
        fd.append('image', imageFile.value);
        fd.append('is_primary', imageIsPrimary.value ? '1' : '0');

        const res = await apiFetch(`${props.apiBaseUrl}/products/${imageTargetProduct.value.id}/images`, {
            method: 'POST',
            body: fd,
        });
        setNotice(res.message || 'Gambar diunggah.');
        await fetchProducts();
        const refreshed = products.value.find((p) => p.id === imageTargetProduct.value.id);
        imageTargetProduct.value = refreshed || null;
        imageFile.value = null;
    } catch (err) {
        setNotice(err.message, 'danger');
    } finally {
        imageUploading.value = false;
    }
}

async function removeImage(productId, imageId) {
    try {
        await apiFetch(`${props.apiBaseUrl}/products/${productId}/images/${imageId}`, {
            method: 'DELETE',
        });
        await fetchProducts();
        imageTargetProduct.value = products.value.find((p) => p.id === productId) || null;
        setNotice('Gambar dihapus.');
    } catch (err) {
        setNotice(err.message, 'danger');
    }
}

onMounted(fetchProducts);
</script>

<template>
    <div>
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
            <div>
                <h1 class="h5 fw-bold mb-0">Kelola Produk: {{ store.name }}</h1>
                <div class="small text-secondary">Peran: {{ store.role }}</div>
            </div>
            <button type="button" class="btn btn-primary btn-sm" @click="openCreateForm">
                <i class="fa-solid fa-plus me-1"></i>
                Tambah Produk
            </button>
        </div>

        <div v-if="alertMessage" class="alert py-2 px-3 small" :class="`alert-${alertType}`">
            {{ alertMessage }}
        </div>

        <div v-if="showForm" class="bg-white border rounded p-4 mb-4">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h6 fw-bold mb-0">
                    {{ editingProductId ? 'Ubah Produk' : 'Tambah Produk Baru' }}
                </h2>
                <button type="button" class="btn btn-sm btn-outline-secondary" @click="showForm = false">
                    Tutup
                </button>
            </div>

            <div v-if="formError" class="alert alert-danger py-2 px-3 small">{{ formError }}</div>

            <form @submit.prevent="submitProduct">
                <div class="row g-3 mb-3">
                    <div class="col-12 col-md-6">
                        <label class="form-label small fw-medium">Kategori</label>
                        <select v-model="form.category_id" class="form-select form-select-sm" required>
                            <option v-for="cat in flatCategories" :key="cat.id" :value="cat.id">
                                {{ cat.name }}
                            </option>
                        </select>
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label small fw-medium">Nama Produk</label>
                        <input v-model="form.name" type="text" class="form-control form-control-sm" required />
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-medium">Deskripsi</label>
                        <textarea v-model="form.description" rows="2" class="form-control form-control-sm"></textarea>
                    </div>
                </div>

                <div v-if="specAttributes.length > 0" class="border-top pt-3 mb-3">
                    <div class="small fw-bold mb-2">Spesifikasi Kategori ({{ selectedCategory?.name }})</div>
                    <div class="row g-2">
                        <div v-for="attr in specAttributes" :key="attr.code" class="col-12 col-md-4">
                            <label class="form-label small mb-1">
                                {{ attr.name }}
                                <span v-if="attr.unit" class="text-secondary">({{ attr.unit }})</span>
                                <span v-if="attr.is_required" class="text-danger">*</span>
                            </label>
                            <select
                                v-if="attr.input_type === 'select'"
                                v-model="form.specifications[attr.code]"
                                class="form-select form-select-sm"
                                :required="attr.is_required"
                            >
                                <option value="">Pilih...</option>
                                <option v-for="opt in attr.options || []" :key="opt.code" :value="opt.code">
                                    {{ opt.value }}
                                </option>
                            </select>
                            <input
                                v-else
                                v-model="form.specifications[attr.code]"
                                :type="attr.input_type === 'number' ? 'number' : 'text'"
                                class="form-control form-control-sm"
                                :required="attr.is_required"
                            />
                        </div>
                    </div>
                </div>

                <div class="border-top pt-3 mb-3">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <div class="small fw-bold">Daftar Varian & SKU</div>
                        <button type="button" class="btn btn-outline-secondary btn-sm" @click="addVariantRow">
                            <i class="fa-solid fa-plus me-1"></i>
                            Tambah Varian
                        </button>
                    </div>

                    <div v-for="(v, idx) in form.variants" :key="idx" class="border rounded p-2 mb-2 bg-light">
                        <div class="row g-2 align-items-end">
                            <div class="col-6 col-md-2">
                                <label class="form-label small mb-1">SKU</label>
                                <input v-model="v.sku" type="text" class="form-control form-control-sm" required />
                            </div>
                            <div class="col-6 col-md-2">
                                <label class="form-label small mb-1">Harga (Rp)</label>
                                <input v-model.number="v.price" type="number" min="0" class="form-control form-control-sm tabular-nums" required />
                            </div>
                            <div class="col-6 col-md-2">
                                <label class="form-label small mb-1">Berat (g)</label>
                                <input v-model.number="v.weight_grams" type="number" min="0" class="form-control form-control-sm tabular-nums" required />
                            </div>
                            <div v-if="!v.id" class="col-6 col-md-2">
                                <label class="form-label small mb-1">Stok Awal</label>
                                <input v-model.number="v.initial_stock" type="number" min="0" class="form-control form-control-sm tabular-nums" />
                            </div>
                            <div v-for="va in variantAttributes" :key="va.code" class="col-6 col-md-2">
                                <label class="form-label small mb-1">{{ va.name }}</label>
                                <select v-model="v.options[va.code]" class="form-select form-select-sm">
                                    <option value="">-</option>
                                    <option v-for="opt in va.options || []" :key="opt.code" :value="opt.code">
                                        {{ opt.value }}
                                    </option>
                                </select>
                            </div>
                            <div class="col-12 col-md-auto">
                                <button
                                    type="button"
                                    class="btn btn-sm btn-outline-danger"
                                    :disabled="form.variants.length <= 1 || Boolean(v.id)"
                                    @click="removeVariantRow(idx)"
                                >
                                    <i class="fa-solid fa-trash"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="d-flex justify-content-end gap-2">
                    <button type="submit" class="btn btn-primary btn-sm" :disabled="saving">
                        <i class="fa-solid fa-floppy-disk me-1"></i>
                        {{ saving ? 'Menyimpan...' : 'Simpan Produk' }}
                    </button>
                </div>
            </form>
        </div>

        <div v-if="stockTarget" class="bg-white border rounded p-3 mb-3">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <strong class="small">Sesuaikan Stok SKU: {{ stockTarget.sku }}</strong>
                <button type="button" class="btn btn-sm btn-outline-secondary" @click="stockTarget = null">Tutup</button>
            </div>
            <div class="row g-2 align-items-end">
                <div class="col-6 col-md-2">
                    <label class="form-label small mb-1">Delta (+/-)</label>
                    <input v-model.number="stockDelta" type="number" class="form-control form-control-sm tabular-nums" />
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label small mb-1">Alasan</label>
                    <select v-model="stockReason" class="form-select form-select-sm">
                        <option value="admin_restock">Restok</option>
                        <option value="admin_damage">Barang Rusak</option>
                        <option value="admin_adjustment">Penyesuaian Opname</option>
                    </select>
                </div>
                <div class="col-12 col-md-5">
                    <label class="form-label small mb-1">Catatan</label>
                    <input v-model="stockNote" type="text" class="form-control form-control-sm" />
                </div>
                <div class="col-12 col-md-2">
                    <button type="button" class="btn btn-primary btn-sm w-100" :disabled="stockSaving" @click="submitStockAdjustment">
                        Simpan
                    </button>
                </div>
            </div>
        </div>

        <div v-if="imageTargetProduct" class="bg-white border rounded p-3 mb-3">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <strong class="small">Galeri Foto WebP: {{ imageTargetProduct.name }}</strong>
                <button type="button" class="btn btn-sm btn-outline-secondary" @click="imageTargetProduct = null">Tutup</button>
            </div>
            <div class="row g-2 align-items-center mb-3">
                <div class="col-12 col-md-6">
                    <input type="file" accept="image/jpeg,image/png,image/webp" class="form-control form-control-sm" @change="onFileChange" />
                </div>
                <div class="col-6 col-md-3">
                    <div class="form-check">
                        <input id="imgPrimary" v-model="imageIsPrimary" type="checkbox" class="form-check-input" />
                        <label for="imgPrimary" class="form-check-label small">Foto Utama</label>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <button type="button" class="btn btn-primary btn-sm w-100" :disabled="imageUploading || !imageFile" @click="uploadImage">
                        <i class="fa-solid fa-upload me-1"></i>
                        {{ imageUploading ? 'Mengunggah...' : 'Unggah WebP' }}
                    </button>
                </div>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <div v-for="img in imageTargetProduct.images || []" :key="img.id" class="border rounded p-1 bg-light text-center">
                    <img :src="img.url_thumb || img.url_original" width="72" height="72" class="rounded d-block mb-1" style="object-fit: cover;" />
                    <button type="button" class="btn btn-xs btn-link text-danger p-0 small" @click="removeImage(imageTargetProduct.id, img.id)">
                        Hapus
                    </button>
                </div>
            </div>
        </div>

        <div class="bg-white border rounded p-3">
            <div class="input-group input-group-sm mb-3" style="max-width: 340px;">
                <input
                    v-model="search"
                    type="search"
                    class="form-control"
                    placeholder="Cari nama produk atau SKU..."
                    @keyup.enter="fetchProducts"
                />
                <button type="button" class="btn btn-outline-secondary" @click="fetchProducts">
                    <i class="fa-solid fa-magnifying-glass"></i>
                </button>
            </div>

            <div v-if="loading" class="small text-secondary py-3">Memuat daftar produk...</div>

            <div v-else class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0 small">
                    <thead class="table-light">
                        <tr>
                            <th>Produk</th>
                            <th>Kategori</th>
                            <th>Varian & Stok</th>
                            <th class="text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="p in products" :key="p.id">
                            <td>
                                <div class="fw-semibold">{{ p.name }}</div>
                                <div class="text-secondary">{{ p.slug }}</div>
                            </td>
                            <td>{{ p.category?.name }}</td>
                            <td>
                                <div v-for="v in p.variants" :key="v.id" class="d-flex align-items-center gap-2 mb-1 tabular-nums">
                                    <span class="badge text-bg-light border text-dark">{{ v.sku }}</span>
                                    <span>{{ formatIdr(v.price) }}</span>
                                    <span class="text-secondary">
                                        (Tersedia: {{ v.inventory?.qty_available ?? 0 }})
                                    </span>
                                    <button type="button" class="btn btn-link btn-sm p-0 small" @click="openStockModal(v)">
                                        Ubah Stok
                                    </button>
                                </div>
                            </td>
                            <td class="text-end text-nowrap">
                                <button type="button" class="btn btn-sm btn-outline-secondary me-1" @click="openImageManager(p)">
                                    <i class="fa-regular fa-images"></i>
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-primary me-1" @click="openEditForm(p.id)">
                                    <i class="fa-solid fa-pen"></i>
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-danger" @click="deleteProduct(p)">
                                    <i class="fa-solid fa-trash"></i>
                                </button>
                            </td>
                        </tr>
                        <tr v-if="products.length === 0">
                            <td colspan="4" class="text-center text-secondary py-3">
                                Belum ada produk di toko ini.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>
