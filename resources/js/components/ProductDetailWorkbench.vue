<script setup>
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import apiClient from '../lib/apiClient';
import { formatIdr } from '../lib/money';
import { safeHttpUrl, safeMediaUrl } from '../lib/urlSafety';

const RECENTLY_VIEWED_KEY = 'icl_recently_viewed_v1';

const props = defineProps({
    product: {
        type: Object,
        required: true,
    },
    reviewsSummary: {
        type: Object,
        default: () => ({
            rating_avg: null,
            reviews_count: 0,
            distribution: { 5: 0, 4: 0, 3: 0, 2: 0, 1: 0 },
        }),
    },
    policyPages: {
        type: Array,
        default: () => [],
    },
    isAuthenticated: {
        type: Boolean,
        default: false,
    },
    loginUrl: {
        type: String,
        default: '/login',
    },
});

const selectedOptions = ref({});
const selectedSingleAddons = ref({});
const selectedMultiAddons = ref({});
const activeImageIndex = ref(0);
const brokenImageUrls = ref({});
const qty = ref(1);
const isSubmittingCart = ref(false);
const cartFeedback = ref('');
const cartError = ref('');
const linkCopied = ref(false);
const linkCopyError = ref('');

const activeTab = ref('description');
const tabButtonRefs = ref([]);

const liveSummary = ref(normalizeSummary(props.reviewsSummary));
const reviews = ref([]);
const reviewsMeta = ref({ current_page: 1, last_page: 1, per_page: 10, total: 0 });
const reviewsLoading = ref(false);
const reviewsError = ref('');
const reviewsLoadedOnce = ref(false);
const reviewRatingFilter = ref(null);
const reviewSort = ref('newest');

const viewerLoading = ref(false);
const viewerError = ref('');
const viewerLoadedOnce = ref(false);
const viewerState = ref({
    can_review: false,
    has_completed_order: false,
    eligible_order_id: null,
    review: null,
});
const reviewForm = ref({
    rating: 5,
    title: '',
    comment: '',
});
const reviewSaving = ref(false);
const reviewDeleting = ref(false);
const confirmDeleteOwnReview = ref(false);
const reviewSubmitError = ref('');
const reviewSubmitSuccess = ref('');

const shippingProvinces = ref([]);
const shippingCities = ref([]);
const shippingDistricts = ref([]);
const provincesLoading = ref(false);
const provincesError = ref('');
const provincesLoadedOnce = ref(false);
const citiesLoading = ref(false);
const districtsLoading = ref(false);
const selectedProvinceCode = ref('');
const selectedCityCode = ref('');
const selectedDistrictCode = ref('');
const shippingRates = ref([]);
const shippingRatesLoading = ref(false);
const shippingRatesError = ref('');
const shippingRatesQueried = ref(false);

const recentlyViewed = ref([]);

function normalizeSummary(raw) {
    const dist = raw?.distribution || {};
    return {
        rating_avg: raw?.rating_avg !== null && raw?.rating_avg !== undefined ? Number(raw.rating_avg) : null,
        reviews_count: Number(raw?.reviews_count || 0),
        distribution: {
            5: Number(dist[5] || 0),
            4: Number(dist[4] || 0),
            3: Number(dist[3] || 0),
            2: Number(dist[2] || 0),
            1: Number(dist[1] || 0),
        },
    };
}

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

const safeQty = computed(() => Math.max(1, Number(qty.value || 1)));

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

const variantDimensionsLabel = computed(() => {
    const v = selectedVariant.value;
    if (!v || !v.length_cm || !v.width_cm || !v.height_cm) {
        return '-';
    }
    return `${v.length_cm} x ${v.width_cm} x ${v.height_cm} cm`;
});

const productTypeLabel = computed(() => {
    if (props.product.product_type === 'preorder') {
        return `Pre-Order (estimasi kirim ${props.product.preorder_days || 7} hari)`;
    }
    if (props.product.product_type === 'digital') {
        return 'Produk Digital';
    }
    return 'Produk Fisik (Siap Kirim)';
});

const tabs = computed(() => [
    { id: 'description', label: 'Deskripsi' },
    { id: 'specs', label: 'Spesifikasi' },
    {
        id: 'reviews',
        label: liveSummary.value.reviews_count > 0
            ? `Ulasan (${liveSummary.value.reviews_count})`
            : 'Ulasan',
    },
    {
        id: 'shipping',
        label: props.product.requires_shipping ? 'Pengiriman & Kebijakan' : 'Pembayaran & Kebijakan',
    },
]);

const validPolicyPages = computed(() =>
    (props.policyPages || []).filter((page) => safeHttpUrl(page?.url) !== null),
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
const activeImageUrl = computed(() =>
    safeMediaUrl(activeImage.value?.url_medium || activeImage.value?.url_original || ''),
);

function markImageBroken(url) {
    if (!url) {
        return;
    }
    brokenImageUrls.value = {
        ...brokenImageUrls.value,
        [url]: true,
    };
}

function isImageRenderable(url) {
    return Boolean(url && !brokenImageUrls.value[url]);
}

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

async function copyProductLink() {
    linkCopyError.value = '';
    const href = window.location.href;
    try {
        if (navigator.clipboard?.writeText) {
            await navigator.clipboard.writeText(href);
        } else {
            const temp = document.createElement('textarea');
            temp.value = href;
            temp.setAttribute('readonly', '');
            temp.style.position = 'fixed';
            temp.style.opacity = '0';
            document.body.appendChild(temp);
            temp.select();
            document.execCommand('copy');
            document.body.removeChild(temp);
        }
        linkCopied.value = true;
        setTimeout(() => {
            linkCopied.value = false;
        }, 2500);
    } catch {
        linkCopyError.value = 'Salin tautan otomatis tidak didukung browser ini.';
    }
}

async function handleAddToCart() {
    if (!canPurchase.value || !selectedVariant.value || isSubmittingCart.value) {
        return;
    }

    isSubmittingCart.value = true;
    cartFeedback.value = '';
    cartError.value = '';

    try {
        const orderQty = Math.max(1, Math.min(Number(qty.value || 1), maxOrderQty.value || 1));
        const addonOptionIds = selectedAddonOptions.value.map((opt) => Number(opt.id));

        const res = await apiClient.post('/api/v1/cart/items', {
            variant_id: Number(selectedVariant.value.id),
            qty: orderQty,
            addon_option_ids: addonOptionIds,
        });

        const updatedCart = res.data?.data ?? null;
        window.dispatchEvent(new CustomEvent('icl:cart-updated', { detail: updatedCart }));

        const addonSummary = selectedAddonOptions.value.length > 0
            ? ` + ${selectedAddonOptions.value.map((o) => o.label).join(', ')}`
            : '';

        cartFeedback.value = `${selectedVariant.value.sku}${addonSummary} (${orderQty} unit) berhasil ditambahkan ke keranjang.`;
    } catch (err) {
        cartError.value = err?.message || 'Gagal menambahkan produk ke keranjang.';
    } finally {
        isSubmittingCart.value = false;
    }
}

function selectTab(tabId, scrollIntoView = false) {
    activeTab.value = tabId;
    if (tabId === 'reviews') {
        ensureReviewsTabData();
    } else if (tabId === 'shipping') {
        ensureShippingProvinces();
    }

    if (scrollIntoView) {
        nextTick(() => {
            const target = document.getElementById('pdp-detail-tabs');
            if (target) {
                target.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        });
    }
}

function onTabKeydown(event, index) {
    const list = tabs.value;
    let nextIndex = null;
    if (event.key === 'ArrowRight') {
        nextIndex = (index + 1) % list.length;
    } else if (event.key === 'ArrowLeft') {
        nextIndex = (index - 1 + list.length) % list.length;
    } else if (event.key === 'Home') {
        nextIndex = 0;
    } else if (event.key === 'End') {
        nextIndex = list.length - 1;
    }

    if (nextIndex === null) {
        return;
    }

    event.preventDefault();
    const targetTab = list[nextIndex];
    if (targetTab) {
        selectTab(targetTab.id);
        nextTick(() => {
            tabButtonRefs.value[nextIndex]?.focus();
        });
    }
}

function ensureReviewsTabData() {
    if (!reviewsLoadedOnce.value) {
        fetchReviews(1);
    }
    if (props.isAuthenticated && !viewerLoadedOnce.value) {
        fetchViewerReviewState();
    }
}

async function fetchReviews(page = 1) {
    if (!props.product?.id) {
        return;
    }

    reviewsLoading.value = true;
    reviewsError.value = '';

    try {
        const params = {
            page,
            sort: reviewSort.value,
            per_page: 8,
        };
        if (reviewRatingFilter.value !== null) {
            params.rating = reviewRatingFilter.value;
        }

        const res = await apiClient.get(`/api/v1/products/${props.product.id}/reviews`, { params });
        const payload = res.data?.data ?? {};
        if (payload.summary) {
            liveSummary.value = normalizeSummary(payload.summary);
        }
        reviews.value = Array.isArray(payload.reviews) ? payload.reviews : [];
        reviewsMeta.value = payload.meta || { current_page: 1, last_page: 1, per_page: 8, total: 0 };
        reviewsLoadedOnce.value = true;
    } catch (err) {
        reviewsError.value = err?.message || 'Gagal memuat ulasan pembeli.';
    } finally {
        reviewsLoading.value = false;
    }
}

async function fetchViewerReviewState() {
    if (!props.isAuthenticated || !props.product?.id) {
        return;
    }

    viewerLoading.value = true;
    viewerError.value = '';

    try {
        const res = await apiClient.get(`/api/v1/me/products/${props.product.id}/review`);
        const payload = res.data?.data ?? {};
        viewerState.value = {
            can_review: Boolean(payload.can_review),
            has_completed_order: Boolean(payload.has_completed_order),
            eligible_order_id: payload.eligible_order_id || null,
            review: payload.review || null,
        };
        if (payload.summary) {
            liveSummary.value = normalizeSummary(payload.summary);
        }
        if (payload.review) {
            reviewForm.value = {
                rating: Number(payload.review.rating || 5),
                title: payload.review.title || '',
                comment: payload.review.comment || '',
            };
        }
        viewerLoadedOnce.value = true;
    } catch (err) {
        viewerError.value = err?.message || 'Gagal memeriksa status ulasan Anda.';
    } finally {
        viewerLoading.value = false;
    }
}

function applyRatingFilter(star) {
    reviewRatingFilter.value = reviewRatingFilter.value === star ? null : star;
    fetchReviews(1);
}

function distributionPercent(star) {
    const total = liveSummary.value.reviews_count;
    if (total <= 0) {
        return 0;
    }
    const count = Number(liveSummary.value.distribution?.[star] || 0);
    return Math.round((count / total) * 100);
}

async function submitOwnReview() {
    if (!props.isAuthenticated || reviewSaving.value) {
        return;
    }

    reviewSaving.value = true;
    reviewSubmitError.value = '';
    reviewSubmitSuccess.value = '';

    try {
        const res = await apiClient.put(`/api/v1/me/products/${props.product.id}/review`, {
            rating: Number(reviewForm.value.rating),
            title: reviewForm.value.title ? reviewForm.value.title.trim() : null,
            comment: reviewForm.value.comment,
        });

        const payload = res.data?.data ?? {};
        if (payload.summary) {
            liveSummary.value = normalizeSummary(payload.summary);
        }
        viewerState.value = {
            ...viewerState.value,
            review: payload.review || null,
        };
        reviewSubmitSuccess.value = res.data?.message || 'Ulasan produk berhasil disimpan.';
        confirmDeleteOwnReview.value = false;
        await fetchReviews(1);
    } catch (err) {
        reviewSubmitError.value = err?.message || 'Gagal menyimpan ulasan.';
    } finally {
        reviewSaving.value = false;
    }
}

async function deleteOwnReview() {
    if (!props.isAuthenticated || reviewDeleting.value) {
        return;
    }

    reviewDeleting.value = true;
    reviewSubmitError.value = '';
    reviewSubmitSuccess.value = '';

    try {
        const res = await apiClient.delete(`/api/v1/me/products/${props.product.id}/review`);
        const payload = res.data?.data ?? {};
        if (payload.summary) {
            liveSummary.value = normalizeSummary(payload.summary);
        }
        viewerState.value = {
            ...viewerState.value,
            review: null,
        };
        reviewForm.value = {
            rating: 5,
            title: '',
            comment: '',
        };
        confirmDeleteOwnReview.value = false;
        reviewSubmitSuccess.value = res.data?.message || 'Ulasan Anda dihapus.';
        await fetchReviews(1);
    } catch (err) {
        reviewSubmitError.value = err?.message || 'Gagal menghapus ulasan.';
    } finally {
        reviewDeleting.value = false;
    }
}

async function ensureShippingProvinces() {
    if (!props.product.requires_shipping || provincesLoadedOnce.value) {
        return;
    }

    provincesLoading.value = true;
    provincesError.value = '';

    try {
        const res = await apiClient.get('/api/v1/shipping/locations/provinces');
        shippingProvinces.value = res.data?.data?.provinces || [];
        provincesLoadedOnce.value = true;
    } catch (err) {
        provincesError.value = err?.message || 'Gagal memuat daftar provinsi tujuan.';
    } finally {
        provincesLoading.value = false;
    }
}

async function onProvinceChange() {
    selectedCityCode.value = '';
    selectedDistrictCode.value = '';
    shippingCities.value = [];
    shippingDistricts.value = [];
    shippingRates.value = [];
    shippingRatesError.value = '';
    shippingRatesQueried.value = false;

    if (!selectedProvinceCode.value) {
        return;
    }

    citiesLoading.value = true;
    try {
        const res = await apiClient.get('/api/v1/shipping/locations/cities', {
            params: { province_code: selectedProvinceCode.value },
        });
        shippingCities.value = res.data?.data?.cities || [];
    } catch (err) {
        shippingRatesError.value = err?.message || 'Gagal memuat kota/kabupaten.';
    } finally {
        citiesLoading.value = false;
    }
}

async function onCityChange() {
    selectedDistrictCode.value = '';
    shippingDistricts.value = [];
    shippingRates.value = [];
    shippingRatesError.value = '';
    shippingRatesQueried.value = false;

    if (!selectedCityCode.value) {
        return;
    }

    districtsLoading.value = true;
    try {
        const res = await apiClient.get('/api/v1/shipping/locations/districts', {
            params: { city_code: selectedCityCode.value },
        });
        shippingDistricts.value = res.data?.data?.districts || [];
    } catch (err) {
        shippingRatesError.value = err?.message || 'Gagal memuat kecamatan tujuan.';
    } finally {
        districtsLoading.value = false;
    }
}

async function calculateShippingEstimate() {
    if (!props.product?.store?.id || !selectedDistrictCode.value || shippingRatesLoading.value) {
        return;
    }

    shippingRatesLoading.value = true;
    shippingRatesError.value = '';
    shippingRatesQueried.value = false;

    try {
        const res = await apiClient.post('/api/v1/shipping/rates', {
            store_id: Number(props.product.store.id),
            destination_code: String(selectedDistrictCode.value),
            weight_grams: Math.max(1, totalWeightGrams.value * safeQty.value),
        });

        const stores = res.data?.data?.stores || [];
        shippingRates.value = stores[0]?.options || [];
        shippingRatesQueried.value = true;
    } catch (err) {
        shippingRatesError.value = err?.message || 'Gagal menghitung estimasi ongkir.';
    } finally {
        shippingRatesLoading.value = false;
    }
}

function formatDateId(iso) {
    if (!iso) {
        return '-';
    }
    try {
        return new Date(iso).toLocaleDateString('id-ID', {
            day: 'numeric',
            month: 'short',
            year: 'numeric',
        });
    } catch {
        return iso;
    }
}

function syncRecentlyViewed() {
    try {
        const raw = window.localStorage.getItem(RECENTLY_VIEWED_KEY);
        const parsed = raw ? JSON.parse(raw) : [];
        const existing = Array.isArray(parsed) ? parsed : [];

        recentlyViewed.value = existing
            .filter((item) => item && Number(item.id) !== Number(props.product.id) && safeHttpUrl(item.detail_url))
            .slice(0, 4);

        const primaryImg = (props.product.images || []).find((i) => i.is_primary) || (props.product.images || [])[0];
        const detailUrl = props.product.store?.slug
            ? `/stores/${encodeURIComponent(props.product.store.slug)}/products/${encodeURIComponent(props.product.slug)}`
            : `/products/${encodeURIComponent(props.product.slug)}`;

        const currentEntry = {
            id: props.product.id,
            name: props.product.name,
            slug: props.product.slug,
            detail_url: detailUrl,
            thumbnail_url: primaryImg?.url_thumb || primaryImg?.url_medium || primaryImg?.url_original || null,
            price_min: Number(props.product.price_min || 0),
            price_max: Number(props.product.price_max || 0),
            in_stock: Boolean(props.product.in_stock),
            category_name: props.product.category?.name || 'Katalog',
            store_name: props.product.store?.name || '-',
        };

        const updated = [
            currentEntry,
            ...existing.filter((item) => item && Number(item.id) !== Number(props.product.id)),
        ].slice(0, 8);

        window.localStorage.setItem(RECENTLY_VIEWED_KEY, JSON.stringify(updated));
    } catch {
        recentlyViewed.value = [];
    }
}

onMounted(() => {
    syncRecentlyViewed();
});
</script>

<template>
    <div>
        <div class="row g-4 align-items-start mb-4">
            <div class="col-12 col-lg-5">
                <div class="icl-surface-card p-3 p-lg-4 pdp-gallery-sticky">
                    <div class="pdp-gallery-main border mb-3 d-flex align-items-center justify-content-center position-relative">
                        <span
                            v-if="maxOrderQty > 0"
                            class="badge bg-success-subtle text-primary rounded-pill position-absolute top-0 start-0 m-3 px-3 py-2 fw-semibold"
                        >
                            <i class="fa-solid fa-circle-check me-1" aria-hidden="true"></i>Stok Ready
                        </span>
                        <img
                            v-if="isImageRenderable(activeImageUrl)"
                            :src="activeImageUrl"
                            :alt="product.name"
                            fetchpriority="high"
                            width="800"
                            height="800"
                            @error="markImageBroken(activeImageUrl)"
                        />
                        <div v-else class="text-secondary small text-center p-4">
                            <i class="fa-regular fa-image fa-2x d-block mb-2" aria-hidden="true"></i>
                            <span>Foto belum tersedia</span>
                        </div>
                    </div>

                    <div v-if="displayedImages.length > 1" class="d-flex flex-wrap gap-2 mb-3">
                        <button
                            v-for="(img, idx) in displayedImages"
                            :key="img.id"
                            type="button"
                            class="btn btn-light border pdp-thumb-btn"
                            :class="{ 'is-active': idx === activeImageIndex }"
                            :aria-label="`Tampilkan foto ${idx + 1}`"
                            @click="activeImageIndex = idx"
                        >
                            <img
                                v-if="isImageRenderable(safeMediaUrl(img.url_thumb || img.url_medium || img.url_original))"
                                :src="safeMediaUrl(img.url_thumb || img.url_medium || img.url_original)"
                                :alt="`${product.name} thumbnail ${idx + 1}`"
                                loading="lazy"
                                width="64"
                                height="64"
                                @error="markImageBroken(safeMediaUrl(img.url_thumb || img.url_medium || img.url_original))"
                            />
                            <i v-else class="fa-regular fa-image text-secondary" aria-hidden="true"></i>
                        </button>
                    </div>

                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 pt-2 border-top">
                        <button
                            type="button"
                            class="btn btn-sm btn-outline-secondary rounded-3 icl-touch-btn px-3"
                            @click="copyProductLink"
                        >
                            <i class="fa-solid me-2" :class="linkCopied ? 'fa-check text-success' : 'fa-link'" aria-hidden="true"></i>
                            {{ linkCopied ? 'Tautan disalin' : 'Salin Tautan Produk' }}
                        </button>
                        <span v-if="linkCopyError" class="small text-danger">{{ linkCopyError }}</span>
                    </div>
                </div>
            </div>

            <div class="col-12 col-lg-7">
                <div class="icl-surface-card p-3 p-sm-4">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <a
                                v-if="product.category?.slug"
                                :href="`/catalog?category=${encodeURIComponent(product.category.slug)}`"
                                class="badge icl-badge-wrap bg-success-subtle text-primary rounded-pill px-3 py-1 fw-semibold text-decoration-none"
                            >
                                {{ product.category.name }}
                            </a>
                            <span
                                v-else-if="product.category?.name"
                                class="badge icl-badge-wrap bg-success-subtle text-primary rounded-pill px-3 py-1 fw-semibold"
                            >
                                {{ product.category.name }}
                            </span>

                            <span
                                v-if="product.product_type === 'preorder'"
                                class="badge icl-badge-wrap bg-warning-subtle text-dark border rounded-pill px-3 py-1 fw-semibold"
                            >
                                Pre-Order: estimasi kirim {{ product.preorder_days || 7 }} hari
                            </span>
                            <span
                                v-else-if="product.product_type === 'digital'"
                                class="badge icl-badge-wrap bg-info-subtle text-dark border rounded-pill px-3 py-1 fw-semibold"
                            >
                                Produk Digital
                            </span>
                        </div>

                        <a
                            v-if="product.store"
                            :href="`/stores/${encodeURIComponent(product.store.slug || '')}`"
                            class="badge icl-badge-wrap bg-light text-dark border rounded-pill text-decoration-none px-3 py-2 fw-medium"
                        >
                            <i class="fa-solid fa-store text-primary me-1" aria-hidden="true"></i>
                            {{ product.store.name }}
                        </a>
                    </div>

                    <h1 class="h4 fw-bold mb-2 text-dark text-break">{{ product.name }}</h1>

                    <div class="d-flex flex-wrap align-items-center gap-2 mb-3 small">
                        <template v-if="liveSummary.reviews_count > 0 && liveSummary.rating_avg !== null">
                            <span class="icl-rating-stars" aria-hidden="true">
                                <i
                                    v-for="star in 5"
                                    :key="star"
                                    :class="star <= Math.round(liveSummary.rating_avg) ? 'fa-solid fa-star' : 'fa-regular fa-star'"
                                ></i>
                            </span>
                            <button
                                type="button"
                                class="btn btn-link btn-sm p-0 text-decoration-none fw-semibold text-dark"
                                @click="selectTab('reviews', true)"
                            >
                                <span class="tabular-nums">{{ liveSummary.rating_avg.toFixed(1) }}</span>
                                <span class="text-secondary fw-normal ms-1">({{ liveSummary.reviews_count }} ulasan terverifikasi)</span>
                            </button>
                        </template>
                        <template v-else>
                            <span class="text-secondary">Belum ada ulasan pembeli</span>
                            <button
                                type="button"
                                class="btn btn-link btn-sm p-0 text-decoration-none text-primary fw-semibold"
                                @click="selectTab('reviews', true)"
                            >
                                Lihat tab ulasan
                            </button>
                        </template>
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
                            <i class="fa-solid fa-barcode text-primary me-1" aria-hidden="true"></i>
                            SKU: <strong class="text-dark">{{ selectedVariant.sku }}</strong>
                        </span>
                        <span>
                            <i class="fa-solid fa-boxes-stacked text-primary me-1" aria-hidden="true"></i>
                            Stok:
                            <strong :class="maxOrderQty > 0 ? 'text-success' : 'text-danger'">
                                {{ maxOrderQty > 0 ? `${maxOrderQty} tersedia` : 'Habis' }}
                            </strong>
                        </span>
                        <span v-if="product.requires_shipping">
                            <i class="fa-solid fa-weight-hanging text-primary me-1" aria-hidden="true"></i>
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
                                    class="btn btn-sm rounded-3 px-3 py-2 text-wrap text-start mw-100"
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
                                    class="btn btn-sm rounded-3 py-2"
                                    :class="selectedSingleAddons[group.id] === null ? 'btn-primary fw-semibold' : 'btn-outline-secondary bg-white'"
                                    @click="selectSingleAddon(group.id, null)"
                                >
                                    Tanpa Tambahan (+Rp 0)
                                </button>

                                <button
                                    v-for="opt in group.options"
                                    :key="opt.id"
                                    type="button"
                                    class="btn btn-sm rounded-3 py-2 text-start text-wrap mw-100"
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
                        <div class="input-group" style="width: 146px;">
                            <button
                                type="button"
                                class="btn btn-outline-secondary icl-touch-btn"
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
                                class="btn btn-outline-secondary icl-touch-btn"
                                aria-label="Tambah jumlah"
                                :disabled="!canPurchase || qty >= maxOrderQty || isSubmittingCart"
                                @click="qty += 1"
                            >
                                <i class="fa-solid fa-plus" aria-hidden="true"></i>
                            </button>
                        </div>

                        <button
                            type="button"
                            class="btn btn-primary rounded-3 px-4 py-2 fw-semibold icl-touch-btn"
                            :disabled="!canPurchase || isSubmittingCart"
                            @click="handleAddToCart"
                        >
                            <span v-if="isSubmittingCart" class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>
                            <i v-else class="fa-solid fa-cart-plus me-2" aria-hidden="true"></i>
                            {{ isSubmittingCart ? 'Menambahkan...' : (canPurchase ? 'Tambah ke Keranjang' : 'Stok Habis') }}
                        </button>

                        <button
                            type="button"
                            class="btn btn-outline-secondary rounded-3 icl-touch-btn"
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
                        <span><i class="fa-solid fa-shield-halved text-primary me-1" aria-hidden="true"></i> Stok terpantau otomatis</span>
                        <span v-if="product.requires_shipping"><i class="fa-solid fa-truck-fast text-primary me-1" aria-hidden="true"></i> Hitung ongkir sebelum bayar</span>
                        <span v-else><i class="fa-solid fa-bolt text-primary me-1" aria-hidden="true"></i> Produk digital non-fisik</span>
                        <span><i class="fa-solid fa-lock text-primary me-1" aria-hidden="true"></i> Midtrans &amp; Transfer Manual</span>
                    </div>
                </div>
            </div>
        </div>

        <section v-if="product.store" class="icl-surface-card p-3 p-sm-4 mb-4" aria-label="Informasi Toko Penjual">
            <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3">
                <div class="d-flex align-items-start gap-3 min-w-0">
                    <div class="pdp-store-avatar" aria-hidden="true">
                        <i class="fa-solid fa-store"></i>
                    </div>
                    <div class="min-w-0">
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                            <h2 class="h6 fw-bold text-dark mb-0">{{ product.store.name }}</h2>
                            <span
                                v-if="product.store.supports_pickup"
                                class="badge bg-success-subtle text-primary rounded-pill fw-semibold"
                            >
                                Mendukung Ambil di Toko
                            </span>
                        </div>
                        <div class="d-flex flex-wrap gap-3 small text-secondary">
                            <span v-if="product.store.address_line">
                                <i class="fa-solid fa-location-dot text-primary me-1" aria-hidden="true"></i>
                                {{ product.store.address_line }}
                            </span>
                            <span v-if="product.store.active_products_count !== null && product.store.active_products_count !== undefined">
                                <i class="fa-solid fa-boxes-stacked text-primary me-1" aria-hidden="true"></i>
                                <strong class="text-dark tabular-nums">{{ product.store.active_products_count }}</strong> produk aktif
                            </span>
                        </div>
                        <p v-if="product.store.description" class="small text-secondary mt-2 mb-0 text-break">
                            {{ product.store.description }}
                        </p>
                        <div
                            v-if="product.store.announcement_text"
                            class="small bg-success-subtle text-primary rounded-3 px-3 py-2 mt-2 d-inline-block text-break"
                        >
                            <i class="fa-solid fa-bullhorn me-1" aria-hidden="true"></i>
                            {{ product.store.announcement_text }}
                        </div>
                    </div>
                </div>

                <div class="flex-shrink-0">
                    <a
                        :href="`/stores/${encodeURIComponent(product.store.slug || '')}`"
                        class="btn btn-outline-primary rounded-3 px-3 fw-semibold icl-touch-btn"
                    >
                        Kunjungi Toko
                    </a>
                </div>
            </div>
        </section>

        <section id="pdp-detail-tabs" class="icl-surface-card mb-4 overflow-hidden" aria-label="Detail Lengkap Produk">
            <div class="pdp-tab-list px-2 px-sm-3" role="tablist" aria-label="Bagian Informasi Produk">
                <button
                    v-for="(tab, idx) in tabs"
                    :id="`pdp-tab-${tab.id}`"
                    :key="tab.id"
                    ref="tabButtonRefs"
                    type="button"
                    role="tab"
                    class="pdp-tab-btn"
                    :class="{ 'is-active': activeTab === tab.id }"
                    :aria-selected="activeTab === tab.id ? 'true' : 'false'"
                    :aria-controls="`pdp-panel-${tab.id}`"
                    :tabindex="activeTab === tab.id ? 0 : -1"
                    @click="selectTab(tab.id)"
                    @keydown="onTabKeydown($event, idx)"
                >
                    {{ tab.label }}
                </button>
            </div>

            <div class="p-3 p-sm-4">
                <div
                    v-show="activeTab === 'description'"
                    id="pdp-panel-description"
                    role="tabpanel"
                    aria-labelledby="pdp-tab-description"
                >
                    <h2 class="h6 fw-bold text-dark mb-3">Deskripsi Produk</h2>
                    <p
                        v-if="product.description"
                        class="text-secondary text-break mb-4"
                        style="white-space: pre-line; line-height: 1.7;"
                    >
                        {{ product.description }}
                    </p>
                    <p v-else class="text-secondary mb-4">
                        Penjual belum menambahkan deskripsi tertulis untuk produk ini.
                    </p>

                    <div class="row g-3 border-top pt-3 small">
                        <div class="col-6 col-md-3">
                            <div class="text-secondary">Kategori</div>
                            <div class="fw-semibold text-dark">{{ product.category?.name || '-' }}</div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="text-secondary">Tipe Produk</div>
                            <div class="fw-semibold text-dark">{{ productTypeLabel }}</div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="text-secondary">Berat Pengiriman</div>
                            <div class="fw-semibold text-dark tabular-nums">
                                {{ product.requires_shipping ? `${totalWeightGrams} gram` : 'Tidak perlu kirim fisik' }}
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="text-secondary">Dikirim Dari</div>
                            <div class="fw-semibold text-dark">{{ product.store?.address_line || product.store?.name || '-' }}</div>
                        </div>
                    </div>
                </div>

                <div
                    v-show="activeTab === 'specs'"
                    id="pdp-panel-specs"
                    role="tabpanel"
                    aria-labelledby="pdp-tab-specs"
                >
                    <div class="row g-4">
                        <div class="col-12 col-lg-7">
                            <h2 class="h6 fw-bold text-dark mb-3">Spesifikasi Kategori</h2>
                            <div v-if="product.specifications && product.specifications.length > 0" class="table-responsive">
                                <table class="table table-sm table-bordered mb-0 small">
                                    <tbody>
                                        <tr v-for="spec in product.specifications" :key="spec.code">
                                            <th class="bg-light text-secondary fw-medium" style="width: 40%;">
                                                {{ spec.name }}
                                            </th>
                                            <td class="tabular-nums text-dark">
                                                {{ spec.value }}{{ spec.unit ? ` ${spec.unit}` : '' }}
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                            <p v-else class="small text-secondary mb-0">
                                Belum ada rincian spesifikasi kategori untuk produk ini.
                            </p>
                        </div>

                        <div class="col-12 col-lg-5">
                            <h3 class="h6 fw-bold text-dark mb-3">Detail &amp; Dimensi Varian Terpilih</h3>
                            <div v-if="selectedVariant" class="table-responsive">
                                <table class="table table-sm table-bordered mb-0 small">
                                    <tbody>
                                        <tr>
                                            <th class="bg-light text-secondary fw-medium" style="width: 44%;">SKU</th>
                                            <td class="tabular-nums fw-semibold text-dark">{{ selectedVariant.sku }}</td>
                                        </tr>
                                        <tr>
                                            <th class="bg-light text-secondary fw-medium">Berat Aktual</th>
                                            <td class="tabular-nums text-dark">{{ selectedVariant.weight_grams }} g</td>
                                        </tr>
                                        <tr>
                                            <th class="bg-light text-secondary fw-medium">Berat Kirim</th>
                                            <td class="tabular-nums text-dark">{{ totalWeightGrams }} g</td>
                                        </tr>
                                        <tr>
                                            <th class="bg-light text-secondary fw-medium">Dimensi Paket</th>
                                            <td class="tabular-nums text-dark">{{ variantDimensionsLabel }}</td>
                                        </tr>
                                        <tr v-for="(val, label) in selectedVariant.attributes_snapshot || {}" :key="label">
                                            <th class="bg-light text-secondary fw-medium">{{ label }}</th>
                                            <td class="text-dark">{{ val }}</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <div
                    v-show="activeTab === 'reviews'"
                    id="pdp-panel-reviews"
                    role="tabpanel"
                    aria-labelledby="pdp-tab-reviews"
                >
                    <div class="row g-4">
                        <div class="col-12 col-lg-4">
                            <div class="border rounded-3 p-3 bg-light">
                                <h2 class="h6 fw-bold text-dark mb-3">Ringkasan Rating Pembeli</h2>
                                <div class="d-flex align-items-baseline gap-2 mb-1">
                                    <span class="fs-2 fw-bold text-dark tabular-nums">
                                        {{ liveSummary.rating_avg !== null ? liveSummary.rating_avg.toFixed(1) : '0.0' }}
                                    </span>
                                    <span class="small text-secondary">/ 5.0</span>
                                </div>
                                <div class="small text-secondary mb-3">
                                    {{ liveSummary.reviews_count > 0 ? `Berdasarkan ${liveSummary.reviews_count} ulasan terverifikasi` : 'Belum ada ulasan terverifikasi' }}
                                </div>

                                <div class="d-flex flex-column gap-2">
                                    <button
                                        v-for="star in [5, 4, 3, 2, 1]"
                                        :key="star"
                                        type="button"
                                        class="btn btn-sm d-flex align-items-center gap-2 text-start px-2 py-1 rounded-2"
                                        :class="reviewRatingFilter === star ? 'btn-primary text-white' : 'btn-outline-secondary bg-white text-dark'"
                                        :aria-pressed="reviewRatingFilter === star ? 'true' : 'false'"
                                        @click="applyRatingFilter(star)"
                                    >
                                        <span class="tabular-nums fw-semibold" style="width: 34px;">{{ star }} <i class="fa-solid fa-star text-warning" aria-hidden="true"></i></span>
                                        <span class="pdp-rating-bar-track">
                                            <span class="pdp-rating-bar-fill d-block" :style="{ width: `${distributionPercent(star)}%` }"></span>
                                        </span>
                                        <span class="tabular-nums small" style="width: 28px; text-align: right;">
                                            {{ liveSummary.distribution?.[star] || 0 }}
                                        </span>
                                    </button>
                                </div>

                                <button
                                    v-if="reviewRatingFilter !== null"
                                    type="button"
                                    class="btn btn-sm btn-link px-0 mt-2 text-decoration-none"
                                    @click="applyRatingFilter(reviewRatingFilter)"
                                >
                                    Reset filter bintang
                                </button>
                            </div>

                            <div class="border rounded-3 p-3 mt-3">
                                <h3 class="h6 fw-bold text-dark mb-2">Tulis Ulasan Anda</h3>

                                <div v-if="!isAuthenticated">
                                    <p class="small text-secondary mb-3">
                                        Ulasan hanya terbuka untuk pembeli yang sudah menyelesaikan pesanan produk ini.
                                    </p>
                                    <a :href="loginUrl" class="btn btn-outline-primary btn-sm rounded-3 px-3 icl-touch-btn">
                                        Masuk untuk Mengulas
                                    </a>
                                </div>

                                <div v-else-if="viewerLoading" class="small text-secondary d-flex align-items-center gap-2" role="status">
                                    <span class="spinner-border spinner-border-sm text-primary" aria-hidden="true"></span>
                                    <span>Memeriksa riwayat pesanan...</span>
                                </div>

                                <div v-else-if="viewerError" class="alert alert-danger small py-2 mb-0" role="alert">
                                    <div class="mb-2">{{ viewerError }}</div>
                                    <button type="button" class="btn btn-sm btn-outline-danger" @click="fetchViewerReviewState">
                                        Coba Lagi
                                    </button>
                                </div>

                                <form v-else-if="viewerState.can_review" @submit.prevent="submitOwnReview">
                                    <div class="mb-2">
                                        <span class="form-label small fw-semibold d-block mb-1">Pilih Rating</span>
                                        <div class="d-flex flex-wrap gap-1">
                                            <button
                                                v-for="star in [1, 2, 3, 4, 5]"
                                                :key="star"
                                                type="button"
                                                class="pdp-star-btn"
                                                :class="{ 'is-filled': star <= reviewForm.rating }"
                                                :aria-label="`Beri ${star} bintang`"
                                                :aria-pressed="reviewForm.rating === star ? 'true' : 'false'"
                                                @click="reviewForm.rating = star"
                                            >
                                                <i class="fa-solid fa-star" aria-hidden="true"></i>
                                            </button>
                                        </div>
                                    </div>

                                    <div class="mb-2">
                                        <label for="pdpReviewTitle" class="form-label small fw-semibold mb-1">Judul Singkat (Opsional)</label>
                                        <input
                                            id="pdpReviewTitle"
                                            v-model="reviewForm.title"
                                            type="text"
                                            maxlength="120"
                                            class="form-control form-control-sm"
                                            placeholder="Contoh: Bahan adem dan pas dipakai"
                                        />
                                    </div>

                                    <div class="mb-3">
                                        <label for="pdpReviewComment" class="form-label small fw-semibold mb-1">Ulasan Pengalaman Anda</label>
                                        <textarea
                                            id="pdpReviewComment"
                                            v-model="reviewForm.comment"
                                            rows="3"
                                            minlength="5"
                                            maxlength="2000"
                                            required
                                            class="form-control form-control-sm"
                                            placeholder="Ceritakan kualitas produk, kesesuaian ukuran/spesifikasi, dan pengemasan..."
                                        ></textarea>
                                    </div>

                                    <div v-if="reviewSubmitError" class="alert alert-danger small py-2 mb-2" role="alert">
                                        {{ reviewSubmitError }}
                                    </div>
                                    <div v-if="reviewSubmitSuccess" class="alert alert-success small py-2 mb-2" role="status">
                                        {{ reviewSubmitSuccess }}
                                    </div>

                                    <div class="d-flex flex-wrap gap-2">
                                        <button
                                            type="submit"
                                            class="btn btn-primary btn-sm rounded-3 px-3 icl-touch-btn fw-semibold flex-grow-1"
                                            :disabled="reviewSaving"
                                        >
                                            {{ reviewSaving ? 'Menyimpan...' : (viewerState.review ? 'Perbarui Ulasan' : 'Kirim Ulasan') }}
                                        </button>

                                        <button
                                            v-if="viewerState.review && !confirmDeleteOwnReview"
                                            type="button"
                                            class="btn btn-outline-danger btn-sm rounded-3 px-3 icl-touch-btn"
                                            :disabled="reviewDeleting"
                                            @click="confirmDeleteOwnReview = true"
                                        >
                                            Hapus
                                        </button>
                                    </div>

                                    <div v-if="confirmDeleteOwnReview" class="border border-danger-subtle rounded-3 p-2 mt-2 bg-light">
                                        <div class="small text-danger fw-semibold mb-2">Hapus ulasan Anda untuk produk ini?</div>
                                        <div class="d-flex gap-2">
                                            <button
                                                type="button"
                                                class="btn btn-danger btn-sm rounded-3"
                                                :disabled="reviewDeleting"
                                                @click="deleteOwnReview"
                                            >
                                                {{ reviewDeleting ? 'Menghapus...' : 'Ya, Hapus' }}
                                            </button>
                                            <button
                                                type="button"
                                                class="btn btn-outline-secondary btn-sm rounded-3"
                                                :disabled="reviewDeleting"
                                                @click="confirmDeleteOwnReview = false"
                                            >
                                                Batal
                                            </button>
                                        </div>
                                    </div>
                                </form>

                                <p v-else class="small text-secondary mb-0">
                                    Ulasan hanya dapat dikirim setelah Anda memiliki pesanan berstatus <strong>Selesai</strong> untuk produk ini.
                                </p>
                            </div>
                        </div>

                        <div class="col-12 col-lg-8">
                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                                <h3 class="h6 fw-bold text-dark mb-0">Daftar Ulasan Pembeli</h3>
                                <div class="d-flex align-items-center gap-2">
                                    <label for="pdpReviewSort" class="small text-secondary mb-0">Urutkan:</label>
                                    <select
                                        id="pdpReviewSort"
                                        v-model="reviewSort"
                                        class="form-select form-select-sm"
                                        style="width: auto;"
                                        @change="fetchReviews(1)"
                                    >
                                        <option value="newest">Terbaru</option>
                                        <option value="highest">Rating Tertinggi</option>
                                        <option value="lowest">Rating Terendah</option>
                                    </select>
                                </div>
                            </div>

                            <div v-if="reviewsLoading" class="border rounded-3 p-4 text-center small text-secondary" role="status">
                                <span class="spinner-border spinner-border-sm text-primary me-2" aria-hidden="true"></span>
                                Memuat ulasan pembeli...
                            </div>

                            <div v-else-if="reviewsError" class="alert alert-danger rounded-3 small" role="alert">
                                <div class="mb-2">{{ reviewsError }}</div>
                                <button type="button" class="btn btn-sm btn-outline-danger" @click="fetchReviews(1)">
                                    Coba Lagi
                                </button>
                            </div>

                            <div v-else-if="reviews.length === 0" class="border rounded-3 p-4 text-center">
                                <i class="fa-regular fa-comment-dots fa-lg text-secondary d-block mb-2" aria-hidden="true"></i>
                                <div class="fw-semibold text-dark small mb-1">
                                    {{ reviewRatingFilter !== null ? `Belum ada ulasan dengan rating ${reviewRatingFilter} bintang` : 'Belum ada ulasan untuk produk ini' }}
                                </div>
                                <p class="small text-secondary mb-0">
                                    {{ reviewRatingFilter !== null ? 'Coba tampilkan semua rating untuk melihat ulasan lainnya.' : 'Ulasan pembeli terverifikasi akan tampil di sini setelah pesanan selesai.' }}
                                </p>
                                <button
                                    v-if="reviewRatingFilter !== null"
                                    type="button"
                                    class="btn btn-sm btn-outline-primary rounded-3 mt-3"
                                    @click="applyRatingFilter(reviewRatingFilter)"
                                >
                                    Tampilkan Semua Rating
                                </button>
                            </div>

                            <div v-else class="d-flex flex-column gap-3">
                                <article
                                    v-for="rev in reviews"
                                    :key="rev.id"
                                    class="border rounded-3 p-3 bg-white"
                                >
                                    <div class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-2">
                                        <div class="d-flex align-items-center gap-2 min-w-0">
                                            <div class="pdp-reviewer-avatar small" aria-hidden="true">
                                                {{ rev.reviewer_initials }}
                                            </div>
                                            <div class="min-w-0">
                                                <div class="d-flex flex-wrap align-items-center gap-2">
                                                    <span class="fw-semibold small text-dark">{{ rev.reviewer_name }}</span>
                                                    <span class="badge bg-success-subtle text-primary rounded-pill">
                                                        Pembelian Terverifikasi
                                                    </span>
                                                </div>
                                                <div class="small text-secondary">
                                                    {{ formatDateId(rev.created_at) }}
                                                    <span v-if="rev.variant_label"> &bull; Varian: {{ rev.variant_label }}</span>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="icl-rating-stars small" :aria-label="`Rating ${rev.rating} dari 5`">
                                            <i
                                                v-for="s in 5"
                                                :key="s"
                                                :class="s <= rev.rating ? 'fa-solid fa-star' : 'fa-regular fa-star'"
                                                aria-hidden="true"
                                            ></i>
                                        </div>
                                    </div>

                                    <h4 v-if="rev.title" class="h6 fw-bold text-dark mb-1 text-break">{{ rev.title }}</h4>
                                    <p class="small text-secondary mb-0 text-break" style="white-space: pre-line;">{{ rev.comment }}</p>
                                </article>

                                <div v-if="reviewsMeta.last_page > 1" class="d-flex align-items-center justify-content-between pt-2">
                                    <button
                                        type="button"
                                        class="btn btn-sm btn-outline-secondary rounded-3 icl-touch-btn px-3"
                                        :disabled="reviewsMeta.current_page <= 1"
                                        @click="fetchReviews(reviewsMeta.current_page - 1)"
                                    >
                                        Sebelumnya
                                    </button>
                                    <span class="small text-secondary tabular-nums">
                                        Halaman {{ reviewsMeta.current_page }} dari {{ reviewsMeta.last_page }}
                                    </span>
                                    <button
                                        type="button"
                                        class="btn btn-sm btn-outline-secondary rounded-3 icl-touch-btn px-3"
                                        :disabled="reviewsMeta.current_page >= reviewsMeta.last_page"
                                        @click="fetchReviews(reviewsMeta.current_page + 1)"
                                    >
                                        Berikutnya
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div
                    v-show="activeTab === 'shipping'"
                    id="pdp-panel-shipping"
                    role="tabpanel"
                    aria-labelledby="pdp-tab-shipping"
                >
                    <div class="row g-4">
                        <div class="col-12 col-lg-7">
                            <h2 class="h6 fw-bold text-dark mb-2">Estimasi Ongkos Kirim</h2>

                            <div v-if="!product.requires_shipping" class="border rounded-3 p-3 bg-light small text-secondary">
                                Produk ini bertipe digital sehingga tidak memerlukan pengiriman kurir fisik maupun ongkos kirim.
                            </div>

                            <div v-else class="border rounded-3 p-3 bg-light">
                                <div class="small text-secondary mb-3">
                                    Dikirim dari <strong class="text-dark">{{ product.store?.address_line || product.store?.name || 'Gudang Toko' }}</strong>
                                    &bull; Berat terhitung <strong class="text-dark tabular-nums">{{ totalWeightGrams * safeQty }} g</strong> ({{ safeQty }} unit).
                                </div>

                                <div v-if="provincesLoading" class="small text-secondary mb-2" role="status">
                                    <span class="spinner-border spinner-border-sm text-primary me-1" aria-hidden="true"></span>
                                    Memuat data wilayah pengiriman...
                                </div>

                                <div v-else-if="provincesError" class="alert alert-danger small py-2 mb-3" role="alert">
                                    <div class="mb-2">{{ provincesError }}</div>
                                    <button type="button" class="btn btn-sm btn-outline-danger" @click="provincesLoadedOnce = false; ensureShippingProvinces()">
                                        Muat Ulang Provinsi
                                    </button>
                                </div>

                                <div class="row g-2 mb-3">
                                    <div class="col-12 col-sm-4">
                                        <label for="pdpShipProvince" class="form-label small fw-semibold mb-1">Provinsi Tujuan</label>
                                        <select
                                            id="pdpShipProvince"
                                            v-model="selectedProvinceCode"
                                            class="form-select form-select-sm"
                                            :disabled="provincesLoading"
                                            @change="onProvinceChange"
                                        >
                                            <option value="">Pilih Provinsi</option>
                                            <option v-for="prov in shippingProvinces" :key="prov.code" :value="prov.code">
                                                {{ prov.name }}
                                            </option>
                                        </select>
                                    </div>
                                    <div class="col-12 col-sm-4">
                                        <label for="pdpShipCity" class="form-label small fw-semibold mb-1">Kota/Kabupaten</label>
                                        <select
                                            id="pdpShipCity"
                                            v-model="selectedCityCode"
                                            class="form-select form-select-sm"
                                            :disabled="!selectedProvinceCode || citiesLoading"
                                            @change="onCityChange"
                                        >
                                            <option value="">{{ citiesLoading ? 'Memuat...' : 'Pilih Kota/Kab' }}</option>
                                            <option v-for="city in shippingCities" :key="city.code" :value="city.code">
                                                {{ city.name }}
                                            </option>
                                        </select>
                                    </div>
                                    <div class="col-12 col-sm-4">
                                        <label for="pdpShipDistrict" class="form-label small fw-semibold mb-1">Kecamatan</label>
                                        <select
                                            id="pdpShipDistrict"
                                            v-model="selectedDistrictCode"
                                            class="form-select form-select-sm"
                                            :disabled="!selectedCityCode || districtsLoading"
                                        >
                                            <option value="">{{ districtsLoading ? 'Memuat...' : 'Pilih Kecamatan' }}</option>
                                            <option v-for="dist in shippingDistricts" :key="dist.code" :value="dist.code">
                                                {{ dist.name }}
                                            </option>
                                        </select>
                                    </div>
                                </div>

                                <button
                                    type="button"
                                    class="btn btn-primary btn-sm rounded-3 px-3 icl-touch-btn fw-semibold"
                                    :disabled="!selectedDistrictCode || shippingRatesLoading"
                                    @click="calculateShippingEstimate"
                                >
                                    <span v-if="shippingRatesLoading" class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>
                                    {{ shippingRatesLoading ? 'Menghitung Tarif...' : 'Cek Estimasi Ongkir' }}
                                </button>

                                <div v-if="shippingRatesError" class="alert alert-danger small py-2 mt-3 mb-0" role="alert">
                                    {{ shippingRatesError }}
                                </div>

                                <div v-else-if="shippingRatesQueried && shippingRates.length === 0" class="small text-secondary mt-3">
                                    Belum ada layanan kurir tersedia untuk tujuan kecamatan ini.
                                </div>

                                <div v-else-if="shippingRates.length > 0" class="table-responsive mt-3">
                                    <table class="table table-sm bg-white border mb-0 small">
                                        <thead class="table-light">
                                            <tr>
                                                <th>Kurir &amp; Layanan</th>
                                                <th>Estimasi</th>
                                                <th class="text-end">Tarif</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr v-for="(rate, idx) in shippingRates" :key="`${rate.courier}-${rate.service}-${idx}`">
                                                <td>
                                                    <div class="fw-semibold text-dark">{{ rate.courier_name || rate.courier }} - {{ rate.service }}</div>
                                                    <div v-if="rate.description" class="text-secondary">{{ rate.description }}</div>
                                                </td>
                                                <td class="tabular-nums text-secondary">{{ rate.etd_days ? `${rate.etd_days} hari` : '-' }}</td>
                                                <td class="text-end fw-bold text-primary tabular-nums">{{ formatIdr(rate.cost) }}</td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>

                        <div class="col-12 col-lg-5">
                            <h3 class="h6 fw-bold text-dark mb-2">Pembayaran &amp; Informasi Kebijakan</h3>
                            <ul class="list-group list-group-flush border rounded-3 small mb-3">
                                <li class="list-group-item">
                                    <div class="fw-semibold text-dark">Midtrans Snap Otomatis</div>
                                    <div class="text-secondary">Virtual Account bank, QRIS, e-wallet, dan kartu dengan verifikasi otomatis.</div>
                                </li>
                                <li class="list-group-item">
                                    <div class="fw-semibold text-dark">Transfer Bank Manual</div>
                                    <div class="text-secondary">Unggah bukti transfer untuk diverifikasi oleh tim admin toko.</div>
                                </li>
                                <li v-if="product.store?.supports_pickup" class="list-group-item">
                                    <div class="fw-semibold text-dark">Ambil di Toko</div>
                                    <div class="text-secondary">Tersedia opsi pengambilan langsung saat checkout.</div>
                                </li>
                            </ul>

                            <div v-if="validPolicyPages.length > 0">
                                <div class="small fw-semibold text-dark mb-2">Halaman Informasi &amp; Kebijakan</div>
                                <div class="d-flex flex-wrap gap-2">
                                    <a
                                        v-for="page in validPolicyPages"
                                        :key="page.slug"
                                        :href="safeHttpUrl(page.url)"
                                        class="btn btn-sm btn-outline-secondary rounded-3"
                                    >
                                        {{ page.title }}
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section v-if="recentlyViewed.length > 0" class="mb-4" aria-label="Terakhir Anda Lihat">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                <div>
                    <h2 class="h5 fw-bold text-dark mb-0">Terakhir Anda Lihat</h2>
                    <p class="small text-secondary mb-0">Riwayat produk yang baru saja Anda buka di browser ini</p>
                </div>
            </div>

            <div class="row row-cols-2 row-cols-md-4 g-3">
                <div v-for="item in recentlyViewed" :key="item.id" class="col">
                    <article class="card h-100 product-card">
                        <div class="pdp-recent-thumb border-bottom">
                            <a :href="safeHttpUrl(item.detail_url)" class="d-flex align-items-center justify-content-center w-100 h-100 text-decoration-none">
                                <img
                                    v-if="isImageRenderable(safeMediaUrl(item.thumbnail_url))"
                                    :src="safeMediaUrl(item.thumbnail_url)"
                                    :alt="item.name"
                                    width="300"
                                    height="300"
                                    loading="lazy"
                                    @error="markImageBroken(safeMediaUrl(item.thumbnail_url))"
                                />
                                <div v-else class="text-secondary small text-center p-3">
                                    <i class="fa-regular fa-image fa-lg d-block mb-1" aria-hidden="true"></i>
                                    <span>Tanpa Foto</span>
                                </div>
                            </a>
                        </div>
                        <a :href="safeHttpUrl(item.detail_url)" class="card-body p-2 p-sm-3 d-flex flex-column text-decoration-none text-dark min-w-0">
                            <div class="small text-secondary text-truncate mb-1">{{ item.category_name }}</div>
                            <h3 class="h6 fw-semibold mb-2 line-clamp-2 text-break">{{ item.name }}</h3>
                            <div class="mt-auto fw-bold text-primary tabular-nums">
                                {{ formatIdr(item.price_min) }}
                            </div>
                        </a>
                    </article>
                </div>
            </div>
        </section>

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
    </div>
</template>
