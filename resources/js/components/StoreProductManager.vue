<script setup>
import { computed, onMounted, ref } from 'vue';
import apiClient from '../lib/apiClient';
import { formatIdr } from '../lib/money';
import { safeMediaUrl } from '../lib/urlSafety';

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

const localCategories = ref(JSON.parse(JSON.stringify(props.categories || [])));
const products = ref([]);
const loading = ref(false);
const search = ref('');
const alertMessage = ref('');
const alertType = ref('success');

const showForm = ref(false);
const editingProductId = ref(null);
const saving = ref(false);
const formError = ref('');

const showMatrixGenerator = ref(false);
const matrixBase = ref({
    skuPrefix: '',
    basePrice: 0,
    baseWeight: 200,
    initialStock: 5,
});
const matrixSelection = ref({});
const newOptionInput = ref({});
const addingOptionCode = ref('');

const stockTarget = ref(null);
const stockDelta = ref(1);
const stockReason = ref('admin_restock');
const stockNote = ref('');
const stockSaving = ref(false);

const imageTargetProduct = ref(null);
const imageFile = ref(null);
const imageVariantId = ref('');
const imageIsPrimary = ref(true);
const imageUploading = ref(false);
const uploadFileInput = ref(null);
const replaceFileInput = ref(null);
const replacingImageId = ref(null);
const confirmDeleteImageId = ref(null);
const imageActionBusyId = ref(null);
const brokenGalleryUrls = ref({});

const flatCategories = computed(() => {
    const out = [];
    for (const root of localCategories.value) {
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
        addon_groups: [],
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

const linkableStoreVariants = computed(() => {
    const list = [];
    for (const prod of products.value) {
        if (editingProductId.value && prod.id === editingProductId.value) {
            continue;
        }
        for (const v of prod.variants || []) {
            list.push({
                id: v.id,
                sku: v.sku,
                price: v.price,
                weight_grams: v.weight_grams,
                qty_available: v.inventory?.qty_available ?? 0,
                label: `${prod.name} - ${v.sku} (${formatIdr(v.price)}, stok ${v.inventory?.qty_available ?? 0})`,
            });
        }
    }
    return list;
});

function setNotice(message, type = 'success') {
    alertMessage.value = message;
    alertType.value = type;
}

async function fetchProducts() {
    loading.value = true;
    try {
        const params = { per_page: 50 };
        if (search.value.trim()) {
            params.search = search.value.trim();
        }
        const { data: res } = await apiClient.get(`${props.apiBaseUrl}/products`, { params });
        products.value = res.data || [];
    } catch (err) {
        setNotice(err.message, 'danger');
    } finally {
        loading.value = false;
    }
}

function resetMatrixBuilder() {
    matrixSelection.value = {};
    const slugPart = (form.value.name || 'PRD')
        .toUpperCase()
        .replace(/[^A-Z0-9]+/g, '-')
        .replace(/^-|-$/g, '')
        .slice(0, 12);
    matrixBase.value = {
        skuPrefix: slugPart || 'ICL',
        basePrice: Number(form.value.variants[0]?.price || 0),
        baseWeight: Number(form.value.variants[0]?.weight_grams || 200),
        initialStock: 5,
    };
}

function openCreateForm() {
    editingProductId.value = null;
    formError.value = '';
    form.value = defaultFormState();
    showMatrixGenerator.value = false;
    resetMatrixBuilder();
    showForm.value = true;
}

async function openEditForm(productId) {
    formError.value = '';
    try {
        const { data: res } = await apiClient.get(`${props.apiBaseUrl}/products/${productId}`);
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

        const mappedAddons = (p.addon_groups || []).map((g) => ({
            name: g.name,
            is_required: Boolean(g.is_required),
            selection_mode: g.selection_mode || 'single',
            options: (g.options || []).map((o) => ({
                label: o.label,
                condition_label: o.condition_label || '',
                price: Number(o.price || 0),
                weight_grams: Number(o.weight_grams || 0),
                linked_variant_id: o.linked_variant_id || null,
            })),
        }));

        form.value = {
            category_id: p.category?.id || '',
            product_type: p.product_type || 'physical',
            name: p.name,
            description: p.description || '',
            is_active: Boolean(p.is_active),
            specifications: specsMap,
            variants: mappedVariants.length > 0 ? mappedVariants : defaultFormState().variants,
            addon_groups: mappedAddons,
        };
        showMatrixGenerator.value = false;
        resetMatrixBuilder();
        showForm.value = true;
    } catch (err) {
        setNotice(err.message, 'danger');
    }
}

function getMatrixOptionEntry(attrCode, optCode) {
    if (!matrixSelection.value[attrCode]) {
        matrixSelection.value[attrCode] = {};
    }
    if (!matrixSelection.value[attrCode][optCode]) {
        matrixSelection.value[attrCode][optCode] = {
            enabled: false,
            priceDelta: 0,
            weightDelta: 0,
        };
    }
    return matrixSelection.value[attrCode][optCode];
}

function variantSignature(optionsMap) {
    return Object.entries(optionsMap || {})
        .filter(([, val]) => val !== '' && val !== null && val !== undefined)
        .sort(([a], [b]) => a.localeCompare(b))
        .map(([k, v]) => `${k}:${v}`)
        .join('|');
}

function generateVariantMatrix() {
    formError.value = '';
    const activeAxes = [];

    for (const attr of variantAttributes.value) {
        const chosen = [];
        for (const opt of attr.options || []) {
            const entry = getMatrixOptionEntry(attr.code, opt.code);
            if (entry.enabled) {
                chosen.push({
                    attrCode: attr.code,
                    optCode: opt.code,
                    priceDelta: Number(entry.priceDelta || 0),
                    weightDelta: Number(entry.weightDelta || 0),
                });
            }
        }
        if (chosen.length > 0) {
            activeAxes.push(chosen);
        }
    }

    if (activeAxes.length === 0) {
        formError.value = 'Centang minimal satu opsi atribut pada generator untuk membuat kombinasi.';
        return;
    }

    let combos = [[]];
    for (const axisChoices of activeAxes) {
        const next = [];
        for (const prev of combos) {
            for (const choice of axisChoices) {
                next.push([...prev, choice]);
            }
        }
        combos = next;
    }

    const onlyBlankPlaceholder =
        form.value.variants.length === 1
        && !form.value.variants[0].id
        && String(form.value.variants[0].sku || '').trim() === ''
        && Number(form.value.variants[0].price || 0) === 0;

    if (onlyBlankPlaceholder) {
        form.value.variants = [];
    }

    const existingSigs = new Set(form.value.variants.map((v) => variantSignature(v.options)));
    const existingSkus = new Set(form.value.variants.map((v) => String(v.sku || '').toUpperCase()));
    const prefix = (matrixBase.value.skuPrefix || 'ICL')
        .toUpperCase()
        .replace(/[^A-Z0-9-]+/g, '-');

    let added = 0;
    for (const combo of combos) {
        const optionsMap = {};
        let price = Number(matrixBase.value.basePrice || 0);
        let weight = Number(matrixBase.value.baseWeight || 0);
        const skuParts = [prefix];

        for (const item of combo) {
            optionsMap[item.attrCode] = item.optCode;
            price += item.priceDelta;
            weight += item.weightDelta;
            skuParts.push(item.optCode.toUpperCase().replace(/[^A-Z0-9]/g, ''));
        }

        const sig = variantSignature(optionsMap);
        if (existingSigs.has(sig)) {
            continue;
        }

        let sku = skuParts.join('-');
        let suffix = 2;
        while (existingSkus.has(sku)) {
            sku = `${skuParts.join('-')}-${suffix++}`;
        }

        existingSigs.add(sig);
        existingSkus.add(sku);
        form.value.variants.push({
            id: null,
            sku,
            price: Math.max(0, price),
            weight_grams: Math.max(0, weight),
            initial_stock: Math.max(0, Number(matrixBase.value.initialStock || 0)),
            options: optionsMap,
        });
        added += 1;
    }

    setNotice(added > 0 ? `${added} kombinasi varian mix-and-match dibuat.` : 'Semua kombinasi tersebut sudah ada.');
}

async function createAttributeOption(attributeCode) {
    const rawValue = String(newOptionInput.value[attributeCode] || '').trim();
    if (!rawValue) {
        return;
    }

    addingOptionCode.value = attributeCode;
    formError.value = '';
    try {
        const { data: res } = await apiClient.post(
            `${props.apiBaseUrl}/attributes/${attributeCode}/options`,
            { value: rawValue },
        );
        const newOpt = res.data;

        // Append newly created option across all matching attributes in the local category tree.
        const attachOption = (categoriesList) => {
            for (const cat of categoriesList) {
                for (const attr of cat.attributes || []) {
                    if (attr.code === attributeCode) {
                        attr.options = attr.options || [];
                        if (!attr.options.some((o) => o.code === newOpt.code)) {
                            attr.options.push(newOpt);
                        }
                    }
                }
                if (Array.isArray(cat.children)) {
                    attachOption(cat.children);
                }
            }
        };
        attachOption(localCategories.value);
        newOptionInput.value[attributeCode] = '';
        setNotice(`Opsi "${newOpt.value}" ditambahkan ke atribut.`);
    } catch (err) {
        formError.value = err.message;
    } finally {
        addingOptionCode.value = '';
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

function addAddonGroup() {
    form.value.addon_groups.push({
        name: '',
        is_required: false,
        selection_mode: 'single',
        options: [
            {
                label: '',
                condition_label: '',
                price: 0,
                weight_grams: 0,
                linked_variant_id: null,
            },
        ],
    });
}

function removeAddonGroup(gIdx) {
    form.value.addon_groups.splice(gIdx, 1);
}

function addAddonOption(gIdx) {
    form.value.addon_groups[gIdx].options.push({
        label: '',
        condition_label: '',
        price: 0,
        weight_grams: 0,
        linked_variant_id: null,
    });
}

function removeAddonOption(gIdx, oIdx) {
    if (form.value.addon_groups[gIdx].options.length <= 1) {
        return;
    }
    form.value.addon_groups[gIdx].options.splice(oIdx, 1);
}

function onSelectLinkedVariant(option) {
    if (!option.linked_variant_id) {
        return;
    }
    const found = linkableStoreVariants.value.find((v) => v.id === Number(option.linked_variant_id));
    if (found) {
        if (!option.label) {
            option.label = found.label.split(' (')[0];
        }
        if (Number(option.price) === 0) {
            option.price = found.price;
        }
        if (Number(option.weight_grams) === 0) {
            option.weight_grams = found.weight_grams;
        }
    }
}

async function submitProduct() {
    saving.value = true;
    formError.value = '';
    try {
        const { data: res } = editingProductId.value
            ? await apiClient.patch(`${props.apiBaseUrl}/products/${editingProductId.value}`, form.value)
            : await apiClient.post(`${props.apiBaseUrl}/products`, form.value);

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
        const { data: res } = await apiClient.delete(`${props.apiBaseUrl}/products/${product.id}`);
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
        const { data: res } = await apiClient.patch(
            `${props.apiBaseUrl}/variants/${stockTarget.value.id}/stock`,
            {
                delta: Number(stockDelta.value),
                reason: stockReason.value,
                note: stockNote.value || null,
            },
        );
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
    imageVariantId.value = '';
    imageIsPrimary.value = (product.images || []).length === 0;
    replacingImageId.value = null;
    confirmDeleteImageId.value = null;
    if (uploadFileInput.value) {
        uploadFileInput.value.value = '';
    }
}

function onFileChange(event) {
    imageFile.value = event.target.files?.[0] || null;
}

function markGalleryUrlBroken(url) {
    if (!url) {
        return;
    }
    brokenGalleryUrls.value = {
        ...brokenGalleryUrls.value,
        [url]: true,
    };
}

function variantDisplayLabel(variant) {
    const snapshot = variant?.attributes_snapshot && typeof variant.attributes_snapshot === 'object'
        ? Object.values(variant.attributes_snapshot).filter(Boolean).join(' / ')
        : '';
    return snapshot ? `${variant.sku} (${snapshot})` : (variant?.sku || '');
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
        if (imageVariantId.value) {
            fd.append('variant_id', String(imageVariantId.value));
        }

        const { data: res } = await apiClient.post(
            `${props.apiBaseUrl}/products/${imageTargetProduct.value.id}/images`,
            fd,
        );
        setNotice(res.message || 'Gambar diunggah.');
        await fetchProducts();
        const refreshed = products.value.find((p) => p.id === imageTargetProduct.value.id);
        imageTargetProduct.value = refreshed || null;
        imageFile.value = null;
        imageVariantId.value = '';
        if (uploadFileInput.value) {
            uploadFileInput.value.value = '';
        }
    } catch (err) {
        setNotice(err.message, 'danger');
    } finally {
        imageUploading.value = false;
    }
}

function triggerReplaceImage(imageId) {
    replacingImageId.value = imageId;
    confirmDeleteImageId.value = null;
    if (replaceFileInput.value) {
        replaceFileInput.value.value = '';
        replaceFileInput.value.click();
    }
}

async function onReplaceFileChange(event) {
    const file = event.target.files?.[0] || null;
    const imageId = replacingImageId.value;
    const product = imageTargetProduct.value;

    if (!file || !imageId || !product) {
        replacingImageId.value = null;
        return;
    }

    imageActionBusyId.value = imageId;
    try {
        const fd = new FormData();
        fd.append('image', file);

        const { data: res } = await apiClient.post(
            `${props.apiBaseUrl}/products/${product.id}/images/${imageId}`,
            fd,
        );
        setNotice(res.message || 'Gambar lama dihapus dan diganti dengan gambar baru.');
        await fetchProducts();
        imageTargetProduct.value = products.value.find((p) => p.id === product.id) || null;
    } catch (err) {
        setNotice(err.message, 'danger');
    } finally {
        imageActionBusyId.value = null;
        replacingImageId.value = null;
        if (replaceFileInput.value) {
            replaceFileInput.value.value = '';
        }
    }
}

async function setPrimaryImage(productId, imageId) {
    imageActionBusyId.value = imageId;
    confirmDeleteImageId.value = null;
    try {
        const { data: res } = await apiClient.patch(
            `${props.apiBaseUrl}/products/${productId}/images/${imageId}`,
            { is_primary: true },
        );
        setNotice(res.message || 'Foto utama diperbarui.');
        await fetchProducts();
        imageTargetProduct.value = products.value.find((p) => p.id === productId) || null;
    } catch (err) {
        setNotice(err.message, 'danger');
    } finally {
        imageActionBusyId.value = null;
    }
}

async function removeImage(productId, imageId) {
    imageActionBusyId.value = imageId;
    try {
        await apiClient.delete(`${props.apiBaseUrl}/products/${productId}/images/${imageId}`);
        confirmDeleteImageId.value = null;
        await fetchProducts();
        imageTargetProduct.value = products.value.find((p) => p.id === productId) || null;
        setNotice('Gambar dihapus permanen.');
    } catch (err) {
        setNotice(err.message, 'danger');
    } finally {
        imageActionBusyId.value = null;
    }
}

onMounted(fetchProducts);
</script>

<template>
    <div>
        <div class="icl-surface-card p-3 p-md-4 mb-3 d-flex flex-wrap align-items-center justify-content-between gap-2" style="background: linear-gradient(125deg, #ffffff 0%, #eef5ee 100%);">
            <div class="d-flex align-items-center gap-3 min-w-0">
                <div class="icl-brand-mark">
                    <i class="fa-solid fa-boxes-stacked"></i>
                </div>
                <div class="min-w-0">
                    <h1 class="h5 fw-bold mb-0 text-break">Kelola Produk: {{ store.name }}</h1>
                    <div class="small text-secondary">Peran: <strong class="text-primary">{{ store.role }}</strong></div>
                </div>
            </div>
            <button type="button" class="btn btn-primary btn-sm rounded-3 px-3 py-2 fw-semibold" @click="openCreateForm">
                <i class="fa-solid fa-plus me-1"></i>
                Tambah Produk
            </button>
        </div>

        <div v-if="alertMessage" class="alert py-2 px-3 small rounded-3" :class="`alert-${alertType}`">
            {{ alertMessage }}
        </div>

        <div v-if="showForm" class="icl-surface-card p-4 mb-4">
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
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                        <div class="small fw-bold">Daftar Varian & SKU</div>
                        <div class="d-flex flex-wrap gap-2">
                            <button
                                v-if="variantAttributes.length > 0"
                                type="button"
                                class="btn btn-outline-primary btn-sm"
                                @click="showMatrixGenerator = !showMatrixGenerator"
                            >
                                <i class="fa-solid fa-table-cells me-1"></i>
                                {{ showMatrixGenerator ? 'Tutup Generator Kombinasi' : 'Generator Kombinasi & Custom Opsi' }}
                            </button>
                            <button type="button" class="btn btn-outline-secondary btn-sm" @click="addVariantRow">
                                <i class="fa-solid fa-plus me-1"></i>
                                Tambah Varian Manual
                            </button>
                        </div>
                    </div>

                    <div v-if="showMatrixGenerator && variantAttributes.length > 0" class="border rounded p-3 mb-3 bg-light">
                        <div class="small fw-semibold mb-2">
                            Buat Kombinasi Mix-and-Match Otomatis & Tambah Opsi Atribut Baru
                        </div>
                        <div class="row g-2 mb-3">
                            <div class="col-6 col-md-3">
                                <label class="form-label small mb-1">Prefix SKU</label>
                                <input v-model="matrixBase.skuPrefix" type="text" class="form-control form-control-sm" placeholder="ICL-PC" />
                            </div>
                            <div class="col-6 col-md-3">
                                <label class="form-label small mb-1">Harga Dasar (Rp)</label>
                                <input v-model.number="matrixBase.basePrice" type="number" min="0" class="form-control form-control-sm tabular-nums" />
                            </div>
                            <div class="col-6 col-md-3">
                                <label class="form-label small mb-1">Berat Dasar (g)</label>
                                <input v-model.number="matrixBase.baseWeight" type="number" min="0" class="form-control form-control-sm tabular-nums" />
                            </div>
                            <div class="col-6 col-md-3">
                                <label class="form-label small mb-1">Stok Awal / Varian</label>
                                <input v-model.number="matrixBase.initialStock" type="number" min="0" class="form-control form-control-sm tabular-nums" />
                            </div>
                        </div>

                        <div class="row g-3 mb-3">
                            <div v-for="va in variantAttributes" :key="va.code" class="col-12 col-md-6">
                                <div class="bg-white border rounded p-2">
                                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-1 mb-2">
                                        <span class="small fw-semibold">{{ va.name }}</span>
                                        <span class="small text-secondary">+Harga / +Berat opsional</span>
                                    </div>
                                    <div v-for="opt in va.options || []" :key="opt.code" class="d-flex flex-wrap align-items-center gap-2 mb-2">
                                        <div class="d-flex align-items-center gap-2 flex-grow-1 min-w-0">
                                            <input
                                                v-model="getMatrixOptionEntry(va.code, opt.code).enabled"
                                                type="checkbox"
                                                class="form-check-input mt-0 flex-shrink-0"
                                                :id="`mx-${va.code}-${opt.code}`"
                                            />
                                            <label class="small text-break" :for="`mx-${va.code}-${opt.code}`">{{ opt.value }}</label>
                                        </div>
                                        <div class="d-flex align-items-center gap-1 ms-auto">
                                            <input
                                                v-model.number="getMatrixOptionEntry(va.code, opt.code).priceDelta"
                                                type="number"
                                                class="form-control form-control-sm tabular-nums"
                                                style="width: 100px;"
                                                placeholder="+Rp"
                                                title="Selisih harga (Rp)"
                                            />
                                            <input
                                                v-model.number="getMatrixOptionEntry(va.code, opt.code).weightDelta"
                                                type="number"
                                                class="form-control form-control-sm tabular-nums"
                                                style="width: 72px;"
                                                placeholder="+g"
                                                title="Selisih berat (g)"
                                            />
                                        </div>
                                    </div>

                                    <div class="input-group input-group-sm mt-2">
                                        <input
                                            v-model="newOptionInput[va.code]"
                                            type="text"
                                            class="form-control"
                                            :placeholder="`Tambah opsi ${va.name} (mis. baru)...`"
                                        />
                                        <button
                                            type="button"
                                            class="btn btn-outline-secondary"
                                            :disabled="addingOptionCode === va.code || !newOptionInput[va.code]"
                                            @click="createAttributeOption(va.code)"
                                        >
                                            {{ addingOptionCode === va.code ? '...' : '+ Opsi' }}
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <button type="button" class="btn btn-primary btn-sm" @click="generateVariantMatrix">
                            <i class="fa-solid fa-wand-magic-sparkles me-1"></i>
                            Generate Kombinasi Varian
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

                <div class="border-top pt-3 mb-3">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                        <div>
                            <div class="small fw-bold">Komponen & Add-on Berdiri Sendiri (Opsional)</div>
                            <div class="small text-secondary">
                                Cocok untuk paket PC barebone / custom rakitan dengan pilihan RAM, SSD/HDD, atau Monitor terpisah.
                            </div>
                        </div>
                        <button type="button" class="btn btn-outline-secondary btn-sm" @click="addAddonGroup">
                            <i class="fa-solid fa-plus me-1"></i>
                            Tambah Grup Add-on
                        </button>
                    </div>

                    <div v-for="(group, gIdx) in form.addon_groups" :key="gIdx" class="border rounded p-3 mb-2 bg-light">
                        <div class="row g-2 align-items-end mb-2">
                            <div class="col-12 col-md-5">
                                <label class="form-label small mb-1">Nama Grup Komponen</label>
                                <input v-model="group.name" type="text" class="form-control form-control-sm" placeholder="mis. Pilih RAM Tambahan" required />
                            </div>
                            <div class="col-6 col-md-3">
                                <label class="form-label small mb-1">Mode Pilihan</label>
                                <select v-model="group.selection_mode" class="form-select form-select-sm">
                                    <option value="single">Pilih Satu (Single)</option>
                                    <option value="multiple">Pilih Banyak (Checkbox)</option>
                                </select>
                            </div>
                            <div class="col-6 col-md-2">
                                <div class="form-check">
                                    <input :id="`addon-req-${gIdx}`" v-model="group.is_required" type="checkbox" class="form-check-input" />
                                    <label :for="`addon-req-${gIdx}`" class="form-check-label small">Wajib pilih</label>
                                </div>
                            </div>
                            <div class="col-12 col-md-2 text-end">
                                <button type="button" class="btn btn-sm btn-outline-danger" @click="removeAddonGroup(gIdx)">
                                    Hapus Grup
                                </button>
                            </div>
                        </div>

                        <div v-for="(opt, oIdx) in group.options" :key="oIdx" class="row g-2 align-items-end bg-white border rounded p-2 mb-1">
                            <div class="col-12 col-md-3">
                                <label class="form-label small mb-1">Label Opsi</label>
                                <input v-model="opt.label" type="text" class="form-control form-control-sm" placeholder="mis. RAM 16GB DDR4" required />
                            </div>
                            <div class="col-6 col-md-2">
                                <label class="form-label small mb-1">Kondisi</label>
                                <select v-model="opt.condition_label" class="form-select form-select-sm">
                                    <option value="">-</option>
                                    <option value="Baru">Baru</option>
                                    <option value="Bekas">Bekas</option>
                                    <option value="Cabutan">Cabutan</option>
                                </select>
                            </div>
                            <div class="col-6 col-md-2">
                                <label class="form-label small mb-1">+Harga (Rp)</label>
                                <input v-model.number="opt.price" type="number" min="0" class="form-control form-control-sm tabular-nums" required />
                            </div>
                            <div class="col-6 col-md-1">
                                <label class="form-label small mb-1">+Berat(g)</label>
                                <input v-model.number="opt.weight_grams" type="number" min="0" class="form-control form-control-sm tabular-nums" />
                            </div>
                            <div class="col-12 col-md-3">
                                <label class="form-label small mb-1">Tautkan Stok SKU Toko (Opsional)</label>
                                <select v-model="opt.linked_variant_id" class="form-select form-select-sm" @change="onSelectLinkedVariant(opt)">
                                    <option :value="null">Mandiri (tanpa tautan SKU)</option>
                                    <option v-for="sv in linkableStoreVariants" :key="sv.id" :value="sv.id">
                                        {{ sv.label }}
                                    </option>
                                </select>
                            </div>
                            <div class="col-6 col-md-1 text-end">
                                <button
                                    type="button"
                                    class="btn btn-sm btn-outline-danger"
                                    :disabled="group.options.length <= 1"
                                    @click="removeAddonOption(gIdx, oIdx)"
                                >
                                    <i class="fa-solid fa-trash"></i>
                                </button>
                            </div>
                        </div>

                        <button type="button" class="btn btn-sm btn-outline-secondary mt-1" @click="addAddonOption(gIdx)">
                            <i class="fa-solid fa-plus me-1"></i>
                            Tambah Opsi Komponen
                        </button>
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

        <div v-if="stockTarget" class="icl-surface-card p-3 p-md-4 mb-3">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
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

        <div v-if="imageTargetProduct" class="icl-surface-card p-3 p-md-4 mb-3">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div>
                    <strong class="small d-block">Galeri Foto WebP: {{ imageTargetProduct.name }}</strong>
                    <span class="small text-secondary">Setiap unggahan dan penggantian membuat berkas WebP ber-UUID baru sehingga cache browser langsung segar dan berkas lama dihapus permanen.</span>
                </div>
                <button type="button" class="btn btn-sm btn-outline-secondary" @click="imageTargetProduct = null">Tutup</button>
            </div>

            <input
                ref="replaceFileInput"
                type="file"
                accept="image/jpeg,image/png,image/webp"
                class="d-none"
                aria-label="Pilih berkas pengganti gambar"
                @change="onReplaceFileChange"
            />

            <div class="row g-2 align-items-end mb-3">
                <div class="col-12 col-md-5">
                    <label for="imgUploadFile" class="form-label small mb-1">Tambah Foto Baru (JPG/PNG/WebP)</label>
                    <input
                        id="imgUploadFile"
                        ref="uploadFileInput"
                        type="file"
                        accept="image/jpeg,image/png,image/webp"
                        class="form-control form-control-sm"
                        @change="onFileChange"
                    />
                </div>
                <div v-if="(imageTargetProduct.variants || []).length > 1" class="col-12 col-md-3">
                    <label for="imgVariantSelect" class="form-label small mb-1">Tautkan ke Varian (Opsional)</label>
                    <select id="imgVariantSelect" v-model="imageVariantId" class="form-select form-select-sm">
                        <option value="">Semua Varian</option>
                        <option v-for="v in imageTargetProduct.variants" :key="v.id" :value="v.id">
                            {{ variantDisplayLabel(v) }}
                        </option>
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <div class="form-check mb-1">
                        <input id="imgPrimary" v-model="imageIsPrimary" type="checkbox" class="form-check-input" />
                        <label for="imgPrimary" class="form-check-label small">Foto Utama</label>
                    </div>
                </div>
                <div class="col-6 col-md-2">
                    <button type="button" class="btn btn-primary btn-sm w-100" :disabled="imageUploading || !imageFile" @click="uploadImage">
                        <i class="fa-solid fa-upload me-1" aria-hidden="true"></i>
                        {{ imageUploading ? 'Mengunggah...' : 'Unggah WebP' }}
                    </button>
                </div>
            </div>

            <div v-if="(imageTargetProduct.images || []).length === 0" class="border rounded-3 bg-light p-3 small text-secondary">
                <i class="fa-regular fa-image me-1" aria-hidden="true"></i>
                Belum ada foto produk. Katalog dan halaman detail akan otomatis menampilkan placeholder sampai foto diunggah.
            </div>

            <div v-else class="d-flex flex-wrap gap-3">
                <div
                    v-for="img in imageTargetProduct.images || []"
                    :key="img.id"
                    class="border rounded-3 p-2 bg-light d-flex flex-column align-items-center"
                    style="width: 148px;"
                >
                    <div class="w-100 d-flex align-items-center justify-content-between mb-1">
                        <span v-if="img.is_primary" class="badge bg-primary text-white">Utama</span>
                        <span v-else class="small text-secondary">Galeri</span>
                        <span v-if="img.variant_id" class="badge text-bg-light border text-dark">Varian</span>
                    </div>

                    <div
                        class="rounded border bg-white d-flex align-items-center justify-content-center overflow-hidden mb-2"
                        style="width: 112px; height: 112px;"
                    >
                        <img
                            v-if="safeMediaUrl(img.url_thumb || img.url_original) && !brokenGalleryUrls[safeMediaUrl(img.url_thumb || img.url_original)]"
                            :src="safeMediaUrl(img.url_thumb || img.url_original)"
                            :alt="`Foto produk ${imageTargetProduct.name}`"
                            width="112"
                            height="112"
                            style="width: 100%; height: 100%; object-fit: cover;"
                            @error="markGalleryUrlBroken(safeMediaUrl(img.url_thumb || img.url_original))"
                        />
                        <div v-else class="text-secondary small text-center p-2">
                            <i class="fa-regular fa-image d-block mb-1" aria-hidden="true"></i>
                            <span>Tanpa Foto</span>
                        </div>
                    </div>

                    <div class="d-flex flex-column gap-1 w-100">
                        <button
                            v-if="!img.is_primary"
                            type="button"
                            class="btn btn-outline-primary btn-sm py-1"
                            :disabled="imageActionBusyId === img.id"
                            @click="setPrimaryImage(imageTargetProduct.id, img.id)"
                        >
                            Jadikan Utama
                        </button>
                        <button
                            type="button"
                            class="btn btn-outline-secondary btn-sm py-1"
                            :disabled="imageActionBusyId === img.id"
                            @click="triggerReplaceImage(img.id)"
                        >
                            {{ imageActionBusyId === img.id && replacingImageId === img.id ? 'Mengganti...' : 'Ganti Foto' }}
                        </button>

                        <div v-if="confirmDeleteImageId === img.id" class="border rounded bg-white p-1 text-center">
                            <div class="small text-danger fw-semibold mb-1">Hapus permanen?</div>
                            <div class="d-flex gap-1">
                                <button
                                    type="button"
                                    class="btn btn-danger btn-sm py-0 flex-grow-1"
                                    :disabled="imageActionBusyId === img.id"
                                    @click="removeImage(imageTargetProduct.id, img.id)"
                                >
                                    Ya
                                </button>
                                <button
                                    type="button"
                                    class="btn btn-outline-secondary btn-sm py-0 flex-grow-1"
                                    :disabled="imageActionBusyId === img.id"
                                    @click="confirmDeleteImageId = null"
                                >
                                    Batal
                                </button>
                            </div>
                        </div>
                        <button
                            v-else
                            type="button"
                            class="btn btn-outline-danger btn-sm py-1"
                            :disabled="imageActionBusyId === img.id"
                            @click="confirmDeleteImageId = img.id"
                        >
                            Hapus Permanen
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <div class="icl-surface-card p-3 p-md-4">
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
                                <div v-for="v in p.variants" :key="v.id" class="d-flex flex-wrap align-items-center gap-2 mb-1 tabular-nums">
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
