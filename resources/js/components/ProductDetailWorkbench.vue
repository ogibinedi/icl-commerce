<script setup>
import { computed, ref, watch } from 'vue';
import apiClient from '../lib/apiClient';
import { formatIdr } from '../lib/money';
import { safeMediaUrl } from '../lib/urlSafety';

const props = defineProps({
    product: {
        type: Object,
        required: true,
    },
});

const selectedOptions = ref({});
const selectedSingleAddons = ref({});
const selectedMultiAddons = ref({});
const activeImageIndex = ref(0);
const qty = ref(1);
const isSubmittingCart = ref(false);
const cartFeedback = ref('');
const cartError = ref('');

function initDefaultSelection() {
    const variants = props.product.variants || [];
    const preferred = variants.find((v) => v.in_stock) || variants[0];
    if (preferred && preferred.options) {
        selectedOptions.value = { ...preferred.options };
    }

    const singleMap = {};
    const multiMap = {};
    for (const group of props.product.addon_groups || []) {
        const opts = group.options || [];
        if (group.selection_mode === 'multiple') {
            multiMap[group.id] = opts
                .filter((o) => o.is_default && o.in_stock)
                .map((o) => o.id);
        } else {
            const def = opts.find((o) => o.is_default && o.in_stock);
            if (def) {
                singleMap[group.id] = def.id;
            } else if (group.is_required) {
                const firstAvail = opts.find((o) => o.in_stock);
                singleMap[group.id] = firstAvail ? firstAvail.id : null;
            } else {
                singleMap[group.id] = null;
            }
        }
    }
    selectedSingleAddons.value = singleMap;
    selectedMultiAddons.value = multiMap;
}

initDefaultSelection();

const selectedVariant = computed(() => {
    const variants = props.product.variants || [];
    if (variants.length === 0) {
        return null;
    }

    const axes = props.product.variant_axes || [];
    if (axes.length === 0) {
        return variants[0];
    }

    return (
        variants.find((variant) =>
            axes.every(
                (axis) => variant.options?.[axis.code] === selectedOptions.value[axis.code],
            ),
        ) || variants[0]
    );
});

const selectedAddonOptions = computed(() => {
    const chosen = [];
    for (const group of props.product.addon_groups || []) {
        const opts = group.options || [];
        if (group.selection_mode === 'multiple') {
            const ids = selectedMultiAddons.value[group.id] || [];
            for (const opt of opts) {
                if (ids.includes(opt.id)) {
                    chosen.push({ ...opt, groupName: group.name });
                }
            }
        } else {
            const activeId = selectedSingleAddons.value[group.id];
            const found = opts.find((o) => o.id === activeId);
            if (found) {
                chosen.push({ ...found, groupName: group.name });
            }
        }
    }
    return chosen;
});

const addonPriceDelta = computed(() =>
    selectedAddonOptions.value.reduce((sum, opt) => sum + Number(opt.price || 0), 0),
);

const addonWeightDelta = computed(() =>
    selectedAddonOptions.value.reduce((sum, opt) => sum + Number(opt.weight_grams || 0), 0),
);

const unitTotalPrice = computed(() => {
    const base = selectedVariant.value ? Number(selectedVariant.value.price) : Number(props.product.price_min || 0);
    return base + addonPriceDelta.value;
});

const totalWeightGrams = computed(() => {
    const baseWeight = Number(selectedVariant.value?.chargeable_weight_grams || 0);
    return baseWeight + addonWeightDelta.value;
});

const maxOrderQty = computed(() => {
    const limits = [];
    if (selectedVariant.value) {
        limits.push(Number(selectedVariant.value.available_stock || 0));
    }
    for (const opt of selectedAddonOptions.value) {
        if (opt.linked_variant_id !== null && opt.available_stock !== null) {
            limits.push(Number(opt.available_stock));
        }
    }
    return limits.length > 0 ? Math.max(0, Math.min(...limits)) : 0;
});

const requiredAddonsSatisfied = computed(() => {
    for (const group of props.product.addon_groups || []) {
        if (!group.is_required) {
            continue;
        }
        if (group.selection_mode === 'multiple') {
            if ((selectedMultiAddons.value[group.id] || []).length === 0) {
                return false;
            }
        } else if (!selectedSingleAddons.value[group.id]) {
            return false;
        }
    }
    return true;
});

const canPurchase = computed(
    () =>
        Boolean(selectedVariant.value && selectedVariant.value.in_stock)
        && requiredAddonsSatisfied.value
        && selectedAddonOptions.value.every((opt) => opt.in_stock)
        && maxOrderQty.value > 0,
);

watch(
    selectedVariant,
    (variant) => {
        if (!variant || !props.product.images?.length) {
            return;
        }
        const matchIdx = props.product.images.findIndex(
            (img) => img.variant_id === variant.id,
        );
        if (matchIdx >= 0) {
            activeImageIndex.value = matchIdx;
        }
        qty.value = 1;
        cartFeedback.value = '';
        cartError.value = '';
    },
    { immediate: true },
);

const displayedImages = computed(() => props.product.images || []);
const activeImage = computed(
    () => displayedImages.value[activeImageIndex.value] || displayedImages.value[0] || null,
);

function optionState(axisCode, optionCode) {
    const variants = props.product.variants || [];
    const matchingOption = variants.filter((v) => v.options?.[axisCode] === optionCode);
    if (matchingOption.length === 0) {
        return { exists: false, matchesOtherAxes: false, inStock: false };
    }

    const exactCandidates = matchingOption.filter((variant) =>
        Object.entries(selectedOptions.value).every(([k, v]) => {
            if (k === axisCode || !v) {
                return true;
            }
            return variant.options?.[k] === v;
        }),
    );

    if (exactCandidates.length > 0) {
        return {
            exists: true,
            matchesOtherAxes: true,
            inStock: exactCandidates.some((v) => v.in_stock),
        };
    }

    return {
        exists: true,
        matchesOtherAxes: false,
        inStock: matchingOption.some((v) => v.in_stock),
    };
}

function selectOption(axisCode, optionCode) {
    const variants = props.product.variants || [];
    const candidate = {
        ...selectedOptions.value,
        [axisCode]: optionCode,
    };

    const axes = props.product.variant_axes || [];
    const exactMatch = variants.find((variant) =>
        axes.every((axis) => variant.options?.[axis.code] === candidate[axis.code]),
    );

    if (exactMatch) {
        selectedOptions.value = { ...exactMatch.options };
        return;
    }

    const matchingAxisVariants = variants.filter((v) => v.options?.[axisCode] === optionCode);
    const bestMatch = matchingAxisVariants.find((v) => v.in_stock) || matchingAxisVariants[0];

    if (bestMatch && bestMatch.options) {
        selectedOptions.value = { ...bestMatch.options };
    }
}

function selectedOptionLabel(axis) {
    const code = selectedOptions.value[axis.code];
    const opt = (axis.options || []).find((o) => o.code === code);
    return opt ? opt.value : '-';
}

function selectSingleAddon(groupId, optionId) {
    selectedSingleAddons.value = {
        ...selectedSingleAddons.value,
        [groupId]: optionId,
    };
    cartFeedback.value = '';
}

function toggleMultiAddon(groupId, optionId) {
    const current = selectedMultiAddons.value[groupId] || [];
    const next = current.includes(optionId)
        ? current.filter((id) => id !== optionId)
        : [...current, optionId];
    selectedMultiAddons.value = {
        ...selectedMultiAddons.value,
        [groupId]: next,
    };
    cartFeedback.value = '';
}

async function handleAddToCart() {
    if (!canPurchase.value || !selectedVariant.value || isSubmittingCart.value) {
        return;
    }

    isSubmittingCart.value = true;
    cartFeedback.value = '';
    cartError.value = '';

    try {
        const safeQty = Math.max(1, Math.min(Number(qty.value || 1), maxOrderQty.value || 1));
        const addonOptionIds = selectedAddonOptions.value.map((opt) => Number(opt.id));

        const res = await apiClient.post('/api/v1/cart/items', {
            variant_id: Number(selectedVariant.value.id),
            qty: safeQty,
            addon_option_ids: addonOptionIds,
        });

        const updatedCart = res.data?.data ?? null;
        window.dispatchEvent(new CustomEvent('icl:cart-updated', { detail: updatedCart }));

        const addonSummary = selectedAddonOptions.value.length > 0
            ? ` + ${selectedAddonOptions.value.map((o) => o.label).join(', ')}`
            : '';

        cartFeedback.value = `${selectedVariant.value.sku}${addonSummary} (${safeQty} unit) berhasil ditambahkan ke keranjang.`;
    } catch (err) {
        cartError.value = err?.message || 'Gagal menambahkan produk ke keranjang.';
    } finally {
        isSubmittingCart.value = false;
    }
}
</script>

<template>
    <div class="row g-4">
        <div class="col-12 col-md-5">
            <div class="icl-surface-card p-3 p-lg-4">
                <div class="pdp-gallery-main border mb-3 d-flex align-items-center justify-content-center position-relative">
                    <span
                        v-if="maxOrderQty > 0"
                        class="badge bg-success-subtle text-primary rounded-pill position-absolute top-0 start-0 m-3 px-3 py-2 fw-semibold"
                    >
                        <i class="fa-solid fa-circle-check me-1"></i>Stok Ready
                    </span>
                    <img
                        v-if="activeImage && safeMediaUrl(activeImage.url_medium || activeImage.url_original)"
                        :src="safeMediaUrl(activeImage.url_medium || activeImage.url_original)"
                        :alt="product.name"
                        fetchpriority="high"
                        width="800"
                        height="800"
                    />
                    <div v-else class="text-secondary small text-center p-4">
                        <i class="fa-regular fa-image fa-2x d-block mb-2"></i>
                        Foto belum tersedia
                    </div>
                </div>

                <div v-if="displayedImages.length > 1" class="d-flex flex-wrap gap-2">
                    <button
                        v-for="(img, idx) in displayedImages"
                        :key="img.id"
                        type="button"
                        class="btn btn-light border pdp-thumb-btn"
                        :class="{ 'is-active': idx === activeImageIndex }"
                        :aria-label="`Foto ${idx + 1}`"
                        @click="activeImageIndex = idx"
                    >
                        <img
                            v-if="safeMediaUrl(img.url_thumb || img.url_medium || img.url_original)"
                            :src="safeMediaUrl(img.url_thumb || img.url_medium || img.url_original)"
                            :alt="`${product.name} thumbnail ${idx + 1}`"
                            loading="lazy"
                            width="64"
                            height="64"
                        />
                    </button>
                </div>
            </div>
        </div>

        <div class="col-12 col-md-7">
            <div class="icl-surface-card p-3 p-sm-4 mb-3">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                    <span class="badge icl-badge-wrap bg-success-subtle text-primary rounded-pill px-3 py-1 fw-semibold">
                        {{ product.category?.name }}
                    </span>
                    <a
                        v-if="product.store"
                        :href="`/stores/${encodeURIComponent(product.store.slug || '')}`"
                        class="badge icl-badge-wrap bg-light text-dark border rounded-pill text-decoration-none px-3 py-2 fw-medium"
                    >
                        <i class="fa-solid fa-store text-primary me-1"></i>
                        {{ product.store.name }}
                    </a>
                </div>

                <h1 class="h4 fw-bold mb-2 text-dark text-break">{{ product.name }}</h1>

                <div class="d-flex align-items-center gap-2 mb-3 small">
                    <span class="icl-rating-stars" aria-hidden="true">
                        <i class="fa-solid fa-star"></i>
                        <i class="fa-solid fa-star"></i>
                        <i class="fa-solid fa-star"></i>
                        <i class="fa-solid fa-star"></i>
                        <i class="fa-solid fa-star-half-stroke"></i>
                    </span>
                    <span class="text-secondary">4.8 &bull; Ulasan pembeli (Preview)</span>
                </div>

                <div class="d-flex flex-wrap align-items-baseline gap-2 mb-3 p-3 rounded-3" style="background-color: #f4f8f5;">
                    <div class="fs-3 fw-bold text-primary tabular-nums">
                        {{ formatIdr(unitTotalPrice) }}
                    </div>
                    <div v-if="addonPriceDelta > 0" class="small text-secondary tabular-nums">
                        (Unit dasar {{ formatIdr(selectedVariant ? selectedVariant.price : product.price_min) }} + tambahan {{ formatIdr(addonPriceDelta) }})
                    </div>
                </div>

                <div v-if="selectedVariant" class="d-flex flex-wrap gap-3 small text-secondary mb-3 pb-3 border-bottom tabular-nums">
                    <span>
                        <i class="fa-solid fa-barcode text-primary me-1"></i>
                        SKU: <strong class="text-dark">{{ selectedVariant.sku }}</strong>
                    </span>
                    <span>
                        <i class="fa-solid fa-boxes-stacked text-primary me-1"></i>
                        Stok:
                        <strong :class="maxOrderQty > 0 ? 'text-success' : 'text-danger'">
                            {{ maxOrderQty > 0 ? `${maxOrderQty} tersedia` : 'Habis' }}
                        </strong>
                    </span>
                    <span v-if="product.requires_shipping">
                        <i class="fa-solid fa-weight-hanging text-primary me-1"></i>
                        Berat kirim: <strong class="text-dark">{{ totalWeightGrams }} g</strong>
                    </span>
                </div>

                <div v-if="product.variant_axes && product.variant_axes.length > 0" class="mb-3">
                    <div v-for="axis in product.variant_axes" :key="axis.code" class="mb-3">
                        <div class="small text-secondary mb-2">
                            <span class="fw-semibold text-dark">{{ axis.name }}:</span>
                            <span class="ms-1 text-primary fw-semibold">{{ selectedOptionLabel(axis) }}</span>
                        </div>
                        <div class="d-flex flex-wrap gap-2">
                            <button
                                v-for="opt in axis.options"
                                :key="opt.code"
                                type="button"
                                class="btn btn-sm rounded-3 px-3 text-wrap text-start mw-100"
                                :class="[
                                    selectedOptions[axis.code] === opt.code
                                        ? 'btn-primary fw-semibold'
                                        : optionState(axis.code, opt.code).inStock
                                            ? 'btn-outline-secondary bg-white'
                                            : 'btn-outline-secondary opacity-50',
                                ]"
                                :style="!optionState(axis.code, opt.code).matchesOtherAxes && selectedOptions[axis.code] !== opt.code ? 'border-style: dashed;' : ''"
                                :title="!optionState(axis.code, opt.code).matchesOtherAxes ? 'Kombinasi berpindah ke varian tersedia yang memakai opsi ini' : ''"
                                :disabled="!optionState(axis.code, opt.code).exists"
                                @click="selectOption(axis.code, opt.code)"
                            >
                                {{ opt.value }}
                                <span
                                    v-if="!optionState(axis.code, opt.code).inStock"
                                    class="ms-1 small"
                                >(Habis)</span>
                            </button>
                        </div>
                    </div>
                </div>

                <div v-if="product.addon_groups && product.addon_groups.length > 0" class="border-top pt-3 mb-3">
                    <div
                        v-for="group in product.addon_groups"
                        :key="group.id"
                        class="mb-3"
                    >
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                            <div class="small fw-semibold text-dark text-break">
                                {{ group.name }}
                            </div>
                            <span class="badge bg-light border text-secondary rounded-pill">
                                {{ group.is_required ? 'Wajib pilih' : 'Opsional' }}
                            </span>
                        </div>

                        <div v-if="group.selection_mode !== 'multiple'" class="d-flex flex-wrap gap-2">
                            <button
                                v-if="!group.is_required"
                                type="button"
                                class="btn btn-sm rounded-3"
                                :class="selectedSingleAddons[group.id] === null ? 'btn-primary fw-semibold' : 'btn-outline-secondary bg-white'"
                                @click="selectSingleAddon(group.id, null)"
                            >
                                Tanpa Tambahan (+Rp 0)
                            </button>

                            <button
                                v-for="opt in group.options"
                                :key="opt.id"
                                type="button"
                                class="btn btn-sm rounded-3 text-start text-wrap mw-100"
                                :class="[
                                    selectedSingleAddons[group.id] === opt.id
                                        ? 'btn-primary fw-semibold'
                                        : opt.in_stock
                                            ? 'btn-outline-secondary bg-white'
                                            : 'btn-outline-secondary opacity-50',
                                ]"
                                :disabled="!opt.in_stock"
                                @click="selectSingleAddon(group.id, opt.id)"
                            >
                                <span>{{ opt.label }}</span>
                                <span
                                    v-if="opt.condition_label"
                                    class="badge ms-1"
                                    :class="selectedSingleAddons[group.id] === opt.id ? 'text-bg-light text-dark' : 'text-bg-light border text-secondary'"
                                >
                                    {{ opt.condition_label }}
                                </span>
                                <span class="ms-1 tabular-nums fw-semibold">
                                    {{ opt.price > 0 ? `+${formatIdr(opt.price)}` : '+Rp 0' }}
                                </span>
                                <span v-if="!opt.in_stock" class="ms-1 small">(Habis)</span>
                            </button>
                        </div>

                        <div v-else class="d-flex flex-column gap-2">
                            <label
                                v-for="opt in group.options"
                                :key="opt.id"
                                class="border rounded-3 px-3 py-2 d-flex flex-wrap align-items-center justify-content-between gap-2 small"
                                :class="{
                                    'border-primary bg-success-subtle': (selectedMultiAddons[group.id] || []).includes(opt.id),
                                    'opacity-50': !opt.in_stock,
                                }"
                                style="cursor: pointer;"
                            >
                                <span class="d-flex flex-wrap align-items-center gap-2 icl-wrap-anywhere flex-grow-1">
                                    <input
                                        type="checkbox"
                                        class="form-check-input mt-0 flex-shrink-0"
                                        :disabled="!opt.in_stock"
                                        :checked="(selectedMultiAddons[group.id] || []).includes(opt.id)"
                                        @change="toggleMultiAddon(group.id, opt.id)"
                                    />
                                    <span class="fw-medium text-dark text-break">{{ opt.label }}</span>
                                    <span v-if="opt.condition_label" class="badge icl-badge-wrap text-bg-light border text-secondary">
                                        {{ opt.condition_label }}
                                    </span>
                                    <span v-if="!opt.in_stock" class="text-danger">(Habis)</span>
                                </span>
                                <span class="tabular-nums fw-semibold text-primary flex-shrink-0 ms-auto">
                                    {{ opt.price > 0 ? `+${formatIdr(opt.price)}` : 'Gratis' }}
                                </span>
                            </label>
                        </div>
                    </div>
                </div>

                <div class="d-none d-md-flex align-items-center gap-2 mt-4">
                    <div class="input-group" style="width: 140px;">
                        <button
                            type="button"
                            class="btn btn-outline-secondary"
                            aria-label="Kurangi jumlah"
                            :disabled="qty <= 1 || isSubmittingCart"
                            @click="qty = Math.max(1, qty - 1)"
                        >
                            <i class="fa-solid fa-minus" aria-hidden="true"></i>
                        </button>
                        <input
                            v-model.number="qty"
                            type="number"
                            min="1"
                            :max="maxOrderQty || 1"
                            class="form-control text-center tabular-nums"
                            aria-label="Jumlah pembelian"
                            :disabled="isSubmittingCart"
                        />
                        <button
                            type="button"
                            class="btn btn-outline-secondary"
                            aria-label="Tambah jumlah"
                            :disabled="!canPurchase || qty >= maxOrderQty || isSubmittingCart"
                            @click="qty += 1"
                        >
                            <i class="fa-solid fa-plus" aria-hidden="true"></i>
                        </button>
                    </div>

                    <button
                        type="button"
                        class="btn btn-primary rounded-3 px-4 py-2 fw-semibold"
                        :disabled="!canPurchase || isSubmittingCart"
                        @click="handleAddToCart"
                    >
                        <span v-if="isSubmittingCart" class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>
                        <i v-else class="fa-solid fa-cart-plus me-2" aria-hidden="true"></i>
                        {{ isSubmittingCart ? 'Menambahkan...' : (canPurchase ? 'Tambah ke Keranjang' : 'Stok Habis') }}
                    </button>

                    <button
                        type="button"
                        class="btn btn-outline-secondary rounded-3 py-2"
                        :data-wishlist-toggle="product.id || product.slug"
                        :data-wishlist-name="product.name"
                        aria-label="Simpan produk ke favorit"
                        title="Simpan ke Favorit"
                    >
                        <i class="fa-regular fa-heart" aria-hidden="true"></i>
                    </button>
                </div>

                <div v-if="cartError" class="alert alert-danger py-2 px-3 small mt-3 mb-0 rounded-3" role="alert">
                    <i class="fa-solid fa-triangle-exclamation me-1" aria-hidden="true"></i>
                    {{ cartError }}
                </div>

                <div v-if="cartFeedback" class="alert alert-success py-2 px-3 small mt-3 mb-0 rounded-3 d-flex flex-wrap align-items-center justify-content-between gap-2" role="status">
                    <span>
                        <i class="fa-solid fa-circle-check me-1" aria-hidden="true"></i>
                        {{ cartFeedback }}
                    </span>
                    <span class="d-inline-flex gap-2">
                        <a href="/cart" class="btn btn-sm btn-outline-success rounded-3 py-1 px-2 fw-semibold">
                            Lihat Keranjang
                        </a>
                        <a href="/checkout" class="btn btn-sm btn-success rounded-3 py-1 px-2 fw-semibold">
                            Checkout
                        </a>
                    </span>
                </div>

                <div class="d-flex flex-wrap gap-3 mt-4 pt-3 border-top small text-secondary">
                    <span><i class="fa-solid fa-shield-halved text-primary me-1"></i> 100% Original</span>
                    <span><i class="fa-solid fa-truck-fast text-primary me-1"></i> Pengiriman Cepat</span>
                    <span><i class="fa-solid fa-rotate-left text-primary me-1"></i> Garansi Toko Terjaga</span>
                </div>
            </div>

            <div class="icl-surface-card p-3 p-sm-4 mb-3">
                <h2 class="h6 fw-bold mb-3">Deskripsi Produk</h2>
                <p class="mb-0 text-secondary text-break" style="white-space: pre-line;">
                    {{ product.description || 'Belum ada deskripsi produk.' }}
                </p>
            </div>

            <div v-if="product.specifications && product.specifications.length > 0" class="icl-surface-card p-3 p-sm-4">
                <h2 class="h6 fw-bold mb-3">Spesifikasi</h2>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered mb-0 small">
                        <tbody>
                            <tr v-for="spec in product.specifications" :key="spec.code">
                                <th class="bg-light text-secondary fw-medium" style="width: 38%;">
                                    {{ spec.name }}
                                </th>
                                <td class="tabular-nums">
                                    {{ spec.value }}{{ spec.unit ? ` ${spec.unit}` : '' }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="d-md-none fixed-bottom bg-white border-top shadow-sm px-3 py-2 sticky-mobile-cta">
        <div class="d-flex align-items-center justify-content-between gap-2">
            <div class="min-w-0">
                <div class="small text-secondary">Total Harga</div>
                <div class="fw-bold text-primary tabular-nums text-truncate">
                    {{ formatIdr(unitTotalPrice) }}
                </div>
            </div>
            <button
                type="button"
                class="btn btn-primary rounded-3 px-3 py-2 fw-semibold icl-touch-btn flex-shrink-0"
                :disabled="!canPurchase || isSubmittingCart"
                @click="handleAddToCart"
            >
                <span v-if="isSubmittingCart" class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>
                <i v-else class="fa-solid fa-cart-plus me-1" aria-hidden="true"></i>
                {{ isSubmittingCart ? 'Menambahkan...' : (canPurchase ? 'Tambah Keranjang' : 'Stok Habis') }}
            </button>
        </div>
    </div>
</template>
