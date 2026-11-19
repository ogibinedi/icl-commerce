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

function createEl(tag, className = '', text = null) {
    const el = document.createElement(tag);
    if (className) {
        el.className = className;
    }
    if (text !== null) {
        el.textContent = String(text);
    }

    return el;
}

function createIcon(className) {
    const icon = createEl('i', className);
    icon.setAttribute('aria-hidden', 'true');

    return icon;
}

function createCartItemElement(item) {
    const itemId = Number(item.id);
    const currentQty = Math.max(1, Number(item.qty || 1));
    const availableStock = Number(item.available_stock || 0);
    const productName = item.product_name || 'Produk';

    const card = createEl('div', 'p-2 p-sm-3 border rounded-3 bg-white');
    const topRow = createEl('div', 'd-flex align-items-start justify-content-between gap-2');
    const details = createEl('div', 'icl-wrap-anywhere flex-grow-1');

    const titleLink = createEl('a', 'fw-semibold small text-dark text-decoration-none d-block text-break', productName);
    titleLink.setAttribute('href', `/products/${encodeURIComponent(item.product_slug || '')}`);
    details.appendChild(titleLink);

    const skuLine = createEl('div', 'text-secondary text-break', `SKU: ${item.sku || '-'}`);
    skuLine.style.fontSize = '0.75rem';
    details.appendChild(skuLine);

    if (Array.isArray(item.addons) && item.addons.length > 0) {
        const addonsWrap = createEl('div', 'd-flex flex-wrap gap-1 mt-1');
        item.addons.forEach((addon) => {
            const badge = createEl(
                'span',
                'badge icl-badge-wrap text-bg-light border text-secondary fw-normal',
                `+${addon.label || ''}`,
            );
            badge.style.fontSize = '0.7rem';
            addonsWrap.appendChild(badge);
        });
        details.appendChild(addonsWrap);
    }

    if (!item.in_stock) {
        const stockWarn = createEl('div', 'small text-danger fw-semibold mt-1');
        stockWarn.appendChild(createIcon('fa-solid fa-triangle-exclamation me-1'));
        stockWarn.appendChild(document.createTextNode(`Stok tersedia: ${availableStock}`));
        details.appendChild(stockWarn);
    }

    const removeBtn = createEl('button', 'btn btn-sm btn-outline-secondary border-0 icl-touch-btn flex-shrink-0');
    removeBtn.type = 'button';
    removeBtn.dataset.cartRemoveId = String(itemId);
    removeBtn.setAttribute('aria-label', `Hapus ${productName} dari keranjang`);
    removeBtn.disabled = cartBusy;
    removeBtn.appendChild(createIcon('fa-solid fa-trash-can'));

    topRow.append(details, removeBtn);

    const bottomRow = createEl('div', 'd-flex flex-wrap align-items-center justify-content-between gap-2 mt-2 pt-2 border-top');
    const qtyGroup = createEl('div', 'btn-group btn-group-sm');
    qtyGroup.setAttribute('role', 'group');
    qtyGroup.setAttribute('aria-label', 'Atur jumlah item');

    const decBtn = createEl('button', 'btn btn-outline-secondary px-2');
    decBtn.type = 'button';
    decBtn.style.minWidth = '36px';
    decBtn.style.minHeight = '36px';
    decBtn.dataset.cartQtyId = String(itemId);
    decBtn.dataset.cartQtyNext = String(Math.max(0, currentQty - 1));
    decBtn.setAttribute('aria-label', 'Kurangi jumlah');
    decBtn.disabled = cartBusy;
    decBtn.appendChild(createIcon('fa-solid fa-minus'));

    const qtyValue = createEl('span', 'btn btn-light border-top border-bottom px-3 fw-semibold tabular-nums', String(currentQty));
    qtyValue.style.pointerEvents = 'none';

    const incBtn = createEl('button', 'btn btn-outline-secondary px-2');
    incBtn.type = 'button';
    incBtn.style.minWidth = '36px';
    incBtn.style.minHeight = '36px';
    incBtn.dataset.cartQtyId = String(itemId);
    incBtn.dataset.cartQtyNext = String(currentQty + 1);
    incBtn.setAttribute('aria-label', 'Tambah jumlah');
    incBtn.disabled = cartBusy || currentQty >= availableStock;
    incBtn.appendChild(createIcon('fa-solid fa-plus'));

    qtyGroup.append(decBtn, qtyValue, incBtn);

    const subtotal = createEl('div', 'fw-bold text-primary small tabular-nums ms-auto', formatIdr(Number(item.subtotal || 0)));
    bottomRow.append(qtyGroup, subtotal);

    card.append(topRow, bottomRow);

    return card;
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
        listEl.replaceChildren();
        summaryEl.classList.add('d-none');
        return;
    }

    const items = Array.isArray(cart?.items) ? cart.items : [];
    if (items.length === 0) {
        listEl.replaceChildren();
        emptyEl.classList.remove('d-none');
        summaryEl.classList.add('d-none');
        return;
    }

    emptyEl.classList.add('d-none');
    summaryEl.classList.remove('d-none');
    subtotalEl.textContent = formatIdr(Number(cart?.subtotal || 0));

    listEl.replaceChildren(...items.map(createCartItemElement));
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
    const safeItemId = Number(cartItemId);
    if (cartBusy || !Number.isInteger(safeItemId) || safeItemId <= 0) {
        return;
    }

    cartBusy = true;
    renderCartDrawer({ loading: false, error: '', cart: currentCart });

    try {
        const res = nextQty <= 0
            ? await apiClient.delete(`/api/v1/cart/items/${safeItemId}`)
            : await apiClient.patch(`/api/v1/cart/items/${safeItemId}`, { qty: nextQty });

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
