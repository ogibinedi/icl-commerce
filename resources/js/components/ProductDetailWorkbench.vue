<script setup>
import { computed, ref, watch } from 'vue';
import { formatIdr } from '../lib/money';

const props = defineProps({
    product: {
        type: Object,
        required: true,
    },
});

const selectedOptions = ref({});
const activeImageIndex = ref(0);
const qty = ref(1);
const cartFeedback = ref('');

function initDefaultSelection() {
    const variants = props.product.variants || [];
    const preferred = variants.find((v) => v.in_stock) || variants[0];
    if (preferred && preferred.options) {
        selectedOptions.value = { ...preferred.options };
    }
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

    // Sparse variant matrix fallback: keep the user's chosen option and pick a real matching variant.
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

function handleAddToCartPreview() {
    if (!selectedVariant.value || !selectedVariant.value.in_stock) {
        return;
    }
    cartFeedback.value = `Varian ${selectedVariant.value.sku} (${qty.value} unit) siap ditambahkan saat modul keranjang diaktifkan di Fase 3.`;
}
</script>

<template>
    <div class="row g-4">
        <div class="col-12 col-md-5">
            <div class="bg-white border rounded p-3">
                <div class="pdp-gallery-main rounded border mb-2 d-flex align-items-center justify-content-center">
                    <img
                        v-if="activeImage"
                        :src="activeImage.url_medium || activeImage.url_original"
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
                        class="btn btn-light border rounded pdp-thumb-btn"
                        :class="{ 'is-active': idx === activeImageIndex }"
                        :aria-label="`Foto ${idx + 1}`"
                        @click="activeImageIndex = idx"
                    >
                        <img
                            :src="img.url_thumb || img.url_medium || img.url_original"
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
            <div class="bg-white border rounded p-4 mb-3">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                    <span class="badge text-bg-light border text-secondary">
                        {{ product.category?.name }}
                    </span>
                    <a
                        v-if="product.store"
                        :href="`/stores/${product.store.slug}`"
                        class="text-decoration-none small text-secondary"
                    >
                        <i class="fa-solid fa-store me-1"></i>
                        {{ product.store.name }}
                    </a>
                </div>

                <h1 class="h4 fw-bold mb-2">{{ product.name }}</h1>

                <div class="fs-3 fw-bold text-primary tabular-nums mb-3">
                    {{ formatIdr(selectedVariant ? selectedVariant.price : product.price_min) }}
                </div>

                <div v-if="selectedVariant" class="d-flex flex-wrap gap-3 small text-secondary mb-3 pb-3 border-bottom tabular-nums">
                    <span>
                        <i class="fa-solid fa-barcode me-1"></i>
                        SKU: <strong class="text-dark">{{ selectedVariant.sku }}</strong>
                    </span>
                    <span>
                        <i class="fa-solid fa-boxes-stacked me-1"></i>
                        Stok:
                        <strong :class="selectedVariant.in_stock ? 'text-success' : 'text-danger'">
                            {{ selectedVariant.in_stock ? `${selectedVariant.available_stock} tersedia` : 'Habis' }}
                        </strong>
                    </span>
                    <span v-if="product.requires_shipping">
                        <i class="fa-solid fa-weight-hanging me-1"></i>
                        Berat kirim: <strong class="text-dark">{{ selectedVariant.chargeable_weight_grams }} g</strong>
                    </span>
                </div>

                <div v-if="product.variant_axes && product.variant_axes.length > 0" class="mb-3">
                    <div v-for="axis in product.variant_axes" :key="axis.code" class="mb-3">
                        <div class="small text-secondary mb-2">
                            <span class="fw-semibold text-dark">{{ axis.name }}:</span>
                            <span class="ms-1">{{ selectedOptionLabel(axis) }}</span>
                        </div>
                        <div class="d-flex flex-wrap gap-2">
                            <button
                                v-for="opt in axis.options"
                                :key="opt.code"
                                type="button"
                                class="btn btn-sm"
                                :class="[
                                    selectedOptions[axis.code] === opt.code
                                        ? 'btn-primary'
                                        : optionState(axis.code, opt.code).inStock
                                            ? 'btn-outline-secondary'
                                            : 'btn-outline-secondary opacity-50',
                                ]"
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

                <div class="d-none d-md-flex align-items-center gap-2 mt-4">
                    <div class="input-group" style="width: 130px;">
                        <button
                            type="button"
                            class="btn btn-outline-secondary"
                            :disabled="qty <= 1"
                            @click="qty = Math.max(1, qty - 1)"
                        >
                            <i class="fa-solid fa-minus"></i>
                        </button>
                        <input
                            v-model.number="qty"
                            type="number"
                            min="1"
                            :max="selectedVariant?.available_stock || 1"
                            class="form-control text-center tabular-nums"
                            aria-label="Jumlah"
                        />
                        <button
                            type="button"
                            class="btn btn-outline-secondary"
                            :disabled="!selectedVariant || qty >= selectedVariant.available_stock"
                            @click="qty += 1"
                        >
                            <i class="fa-solid fa-plus"></i>
                        </button>
                    </div>

                    <button
                        type="button"
                        class="btn btn-primary px-4"
                        :disabled="!selectedVariant || !selectedVariant.in_stock"
                        @click="handleAddToCartPreview"
                    >
                        <i class="fa-solid fa-cart-plus me-2"></i>
                        {{ selectedVariant && selectedVariant.in_stock ? 'Tambah ke Keranjang' : 'Stok Habis' }}
                    </button>
                </div>

                <div v-if="cartFeedback" class="alert alert-info py-2 px-3 small mt-3 mb-0">
                    <i class="fa-solid fa-circle-info me-1"></i>
                    {{ cartFeedback }}
                </div>
            </div>

            <div class="bg-white border rounded p-4 mb-3">
                <h2 class="h6 fw-bold mb-3">Deskripsi Produk</h2>
                <p class="mb-0 text-secondary" style="white-space: pre-line;">
                    {{ product.description || 'Belum ada deskripsi produk.' }}
                </p>
            </div>

            <div v-if="product.specifications && product.specifications.length > 0" class="bg-white border rounded p-4">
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

    <div class="d-md-none fixed-bottom bg-white border-top px-3 py-2 sticky-mobile-cta">
        <div class="d-flex align-items-center justify-content-between gap-2">
            <div>
                <div class="small text-secondary">Harga</div>
                <div class="fw-bold text-primary tabular-nums">
                    {{ formatIdr(selectedVariant ? selectedVariant.price : product.price_min) }}
                </div>
            </div>
            <button
                type="button"
                class="btn btn-primary btn-sm px-3 py-2"
                :disabled="!selectedVariant || !selectedVariant.in_stock"
                @click="handleAddToCartPreview"
            >
                <i class="fa-solid fa-cart-plus me-1"></i>
                {{ selectedVariant && selectedVariant.in_stock ? 'Tambah Keranjang' : 'Stok Habis' }}
            </button>
        </div>
    </div>
</template>
