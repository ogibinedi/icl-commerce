import { Toast } from 'bootstrap';
import apiClient from './apiClient';
import { formatIdr } from './money';

const WISHLIST_STORAGE_KEY = 'icl_wishlist_preview';

let currentCart = null;
let cartBusy = false;

function readJsonArray(key) {
    try {
        const raw = window.localStorage.getItem(key);
        const parsed = raw ? JSON.parse(raw) : [];
        return Array.isArray(parsed) ? parsed : [];
    } catch {
        return [];
    }
}

function writeJsonArray(key, value) {
    try {
        window.localStorage.setItem(key, JSON.stringify(value));
    } catch {
        // Ignore storage quota / privacy mode failures.
    }
}

function showStatusToast(message) {
    const toastEl = document.getElementById('iclPreviewToast');
    const bodyEl = document.getElementById('iclPreviewToastBody');
    if (!toastEl || !bodyEl) {
        return;
    }

    bodyEl.textContent = message;
    Toast.getOrCreateInstance(toastEl, { delay: 2800 }).show();
}

function escapeHtml(text) {
    return String(text)
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}

function syncWishlistUi() {
    const ids = new Set(readJsonArray(WISHLIST_STORAGE_KEY).map(String));

    document.querySelectorAll('[data-wishlist-count]').forEach((el) => {
        el.textContent = String(ids.size);
    });

    document.querySelectorAll('[data-wishlist-toggle]').forEach((btn) => {
        const id = String(btn.dataset.wishlistToggle || '');
        const active = id !== '' && ids.has(id);
        btn.classList.toggle('is-wishlisted', active);
        btn.setAttribute('aria-pressed', active ? 'true' : 'false');

        const icon = btn.querySelector('i');
        if (icon) {
            icon.classList.toggle('fa-solid', active);
            icon.classList.toggle('fa-regular', !active);
        }
    });
}

function initWishlistPreview() {
    syncWishlistUi();

    document.addEventListener('click', (event) => {
        const btn = event.target.closest('[data-wishlist-toggle]');
        if (!btn) {
            return;
        }

        event.preventDefault();
        event.stopPropagation();

        const id = String(btn.dataset.wishlistToggle || '');
        if (!id) {
            return;
        }

        const list = readJsonArray(WISHLIST_STORAGE_KEY).map(String);
        const exists = list.includes(id);
        const next = exists ? list.filter((item) => item !== id) : [...list, id];
        writeJsonArray(WISHLIST_STORAGE_KEY, next);
        syncWishlistUi();

        const name = btn.dataset.wishlistName || 'Produk';
        showStatusToast(
            exists
                ? `${name} dihapus dari daftar favorit lokal.`
                : `${name} disimpan ke daftar favorit lokal.`,
        );
    });
}

function renderCartDrawer({ loading = false, error = '', cart = currentCart } = {}) {
    const totalQty = Number(cart?.total_qty || 0);
    document.querySelectorAll('[data-cart-count]').forEach((el) => {
        el.textContent = String(totalQty);
    });

    const loadingEl = document.getElementById('iclCartLoading');
    const errorEl = document.getElementById('iclCartError');
    const errorMsgEl = document.getElementById('iclCartErrorMessage');
    const emptyEl = document.getElementById('iclCartEmpty');
    const listEl = document.getElementById('iclCartList');
    const summaryEl = document.getElementById('iclCartSummary');
    const subtotalEl = document.getElementById('iclCartSubtotal');

    if (!listEl || !emptyEl || !summaryEl || !subtotalEl) {
        return;
    }

    if (loadingEl) {
        loadingEl.classList.toggle('d-none', !loading);
    }

    if (errorEl) {
        errorEl.classList.toggle('d-none', !error);
        if (errorMsgEl && error) {
            errorMsgEl.textContent = error;
        }
    }

    if (loading) {
        emptyEl.classList.add('d-none');
        listEl.innerHTML = '';
        summaryEl.classList.add('d-none');
        return;
    }

    const items = Array.isArray(cart?.items) ? cart.items : [];
    if (items.length === 0) {
        listEl.innerHTML = '';
        emptyEl.classList.remove('d-none');
        summaryEl.classList.add('d-none');
        return;
    }

    emptyEl.classList.add('d-none');
    summaryEl.classList.remove('d-none');
    subtotalEl.textContent = formatIdr(Number(cart?.subtotal || 0));

    listEl.innerHTML = items
        .map((item) => {
            const addonsHtml = Array.isArray(item.addons) && item.addons.length > 0
                ? `<div class="d-flex flex-wrap gap-1 mt-1">${item.addons
                    .map(
                        (addon) =>
                            `<span class="badge icl-badge-wrap text-bg-light border text-secondary fw-normal" style="font-size: 0.7rem;">+${escapeHtml(addon.label || '')}</span>`,
                    )
                    .join('')}</div>`
                : '';

            const stockWarnHtml = !item.in_stock
                ? `<div class="small text-danger fw-semibold mt-1"><i class="fa-solid fa-triangle-exclamation me-1" aria-hidden="true"></i>Stok tersedia: ${Number(item.available_stock || 0)}</div>`
                : '';

            return `
                <div class="p-2 p-sm-3 border rounded-3 bg-white">
                    <div class="d-flex align-items-start justify-content-between gap-2">
                        <div class="icl-wrap-anywhere flex-grow-1">
                            <a href="/products/${encodeURIComponent(item.product_slug || '')}" class="fw-semibold small text-dark text-decoration-none d-block text-break">
                                ${escapeHtml(item.product_name || 'Produk')}
                            </a>
                            <div class="text-secondary text-break" style="font-size: 0.75rem;">
                                SKU: ${escapeHtml(item.sku || '-')}
                            </div>
                            ${addonsHtml}
                            ${stockWarnHtml}
                        </div>
                        <button
                            type="button"
                            class="btn btn-sm btn-outline-secondary border-0 icl-touch-btn flex-shrink-0"
                            data-cart-remove-id="${Number(item.id)}"
                            aria-label="Hapus ${escapeHtml(item.product_name || 'item')} dari keranjang"
                            ${cartBusy ? 'disabled' : ''}
                        >
                            <i class="fa-solid fa-trash-can" aria-hidden="true"></i>
                        </button>
                    </div>
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-2 pt-2 border-top">
                        <div class="btn-group btn-group-sm" role="group" aria-label="Atur jumlah item">
                            <button
                                type="button"
                                class="btn btn-outline-secondary px-2"
                                style="min-width: 36px; min-height: 36px;"
                                data-cart-qty-id="${Number(item.id)}"
                                data-cart-qty-next="${Math.max(0, Number(item.qty || 1) - 1)}"
                                aria-label="Kurangi jumlah"
                                ${cartBusy ? 'disabled' : ''}
                            >
                                <i class="fa-solid fa-minus" aria-hidden="true"></i>
                            </button>
                            <span class="btn btn-light border-top border-bottom px-3 fw-semibold tabular-nums" style="pointer-events: none;">
                                ${Number(item.qty || 1)}
                            </span>
                            <button
                                type="button"
                                class="btn btn-outline-secondary px-2"
                                style="min-width: 36px; min-height: 36px;"
                                data-cart-qty-id="${Number(item.id)}"
                                data-cart-qty-next="${Number(item.qty || 1) + 1}"
                                aria-label="Tambah jumlah"
                                ${cartBusy || Number(item.qty || 1) >= Number(item.available_stock || 0) ? 'disabled' : ''}
                            >
                                <i class="fa-solid fa-plus" aria-hidden="true"></i>
                            </button>
                        </div>
                        <div class="fw-bold text-primary small tabular-nums ms-auto">
                            ${formatIdr(Number(item.subtotal || 0))}
                        </div>
                    </div>
                </div>
            `;
        })
        .join('');
}

async function fetchLiveCart({ showLoading = false } = {}) {
    if (showLoading) {
        renderCartDrawer({ loading: true });
    }

    try {
        const res = await apiClient.get('/api/v1/cart');
        currentCart = res.data?.data ?? null;
        renderCartDrawer({ loading: false, error: '', cart: currentCart });
    } catch (err) {
        renderCartDrawer({
            loading: false,
            error: err?.message || 'Gagal memuat keranjang belanja.',
            cart: currentCart,
        });
    }
}

async function mutateCartQty(cartItemId, nextQty) {
    if (cartBusy) {
        return;
    }

    cartBusy = true;
    renderCartDrawer({ loading: false, error: '', cart: currentCart });

    try {
        const res = nextQty <= 0
            ? await apiClient.delete(`/api/v1/cart/items/${cartItemId}`)
            : await apiClient.patch(`/api/v1/cart/items/${cartItemId}`, { qty: nextQty });

        currentCart = res.data?.data ?? null;
        window.dispatchEvent(new CustomEvent('icl:cart-updated', { detail: currentCart }));
        showStatusToast(nextQty <= 0 ? 'Item dihapus dari keranjang.' : 'Jumlah item diperbarui.');
    } catch (err) {
        renderCartDrawer({
            loading: false,
            error: err?.message || 'Gagal memperbarui keranjang.',
            cart: currentCart,
        });
        showStatusToast(err?.message || 'Gagal memperbarui keranjang.');
    } finally {
        cartBusy = false;
        renderCartDrawer({ loading: false, cart: currentCart });
    }
}

function initLiveCartDrawer() {
    fetchLiveCart({ showLoading: false });

    const offcanvasEl = document.getElementById('cartOffcanvas');
    if (offcanvasEl) {
        offcanvasEl.addEventListener('show.bs.offcanvas', () => {
            fetchLiveCart({ showLoading: currentCart === null });
        });
    }

    window.addEventListener('icl:cart-updated', (event) => {
        if (event.detail && typeof event.detail === 'object') {
            currentCart = event.detail;
            renderCartDrawer({ loading: false, error: '', cart: currentCart });
        } else {
            fetchLiveCart({ showLoading: false });
        }
    });

    document.addEventListener('click', (event) => {
        const retryBtn = event.target.closest('[data-cart-retry]');
        if (retryBtn) {
            fetchLiveCart({ showLoading: true });
            return;
        }

        const removeBtn = event.target.closest('[data-cart-remove-id]');
        if (removeBtn) {
            const id = Number(removeBtn.dataset.cartRemoveId);
            if (id > 0) {
                mutateCartQty(id, 0);
            }
            return;
        }

        const qtyBtn = event.target.closest('[data-cart-qty-id]');
        if (qtyBtn) {
            const id = Number(qtyBtn.dataset.cartQtyId);
            const nextQty = Number(qtyBtn.dataset.cartQtyNext);
            if (id > 0) {
                mutateCartQty(id, nextQty);
            }
        }
    });
}

function initDealCountdown() {
    const hoursEl = document.querySelector('[data-countdown-hours]');
    const minsEl = document.querySelector('[data-countdown-mins]');
    const secsEl = document.querySelector('[data-countdown-secs]');

    if (!hoursEl || !minsEl || !secsEl) {
        return;
    }

    const update = () => {
        const now = new Date();
        const end = new Date(now);
        end.setHours(23, 59, 59, 999);
        const diffSec = Math.max(0, Math.floor((end.getTime() - now.getTime()) / 1000));

        const h = Math.floor(diffSec / 3600);
        const m = Math.floor((diffSec % 3600) / 60);
        const s = diffSec % 60;

        hoursEl.textContent = String(h).padStart(2, '0');
        minsEl.textContent = String(m).padStart(2, '0');
        secsEl.textContent = String(s).padStart(2, '0');
    };

    update();
    window.setInterval(update, 1000);
}

function initRailScrollers() {
    document.querySelectorAll('[data-rail-dir]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const targetId = btn.dataset.railTarget;
            const rail = targetId ? document.getElementById(targetId) : null;
            if (!rail) {
                return;
            }

            const delta = Math.max(240, rail.clientWidth * 0.65);
            rail.scrollBy({
                left: btn.dataset.railDir === 'prev' ? -delta : delta,
                behavior: 'smooth',
            });
        });
    });
}

function initNewsletterPreview() {
    const form = document.querySelector('[data-newsletter-form]');
    const feedback = document.querySelector('[data-newsletter-feedback]');
    if (!form || !feedback) {
        return;
    }

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        const input = form.querySelector('input[type="email"]');
        const email = input ? input.value.trim() : '';
        if (!email) {
            return;
        }

        feedback.textContent = `Terima kasih! ${email} tercatat untuk daftar pembaruan promo ICL Commerce.`;
        feedback.classList.remove('d-none');
        if (input) {
            input.value = '';
        }
    });
}

export function initStorefrontUi() {
    initWishlistPreview();
    initLiveCartDrawer();
    initDealCountdown();
    initRailScrollers();
    initNewsletterPreview();
}
