import { Toast } from 'bootstrap';
import { formatIdr } from './money';

const WISHLIST_STORAGE_KEY = 'icl_wishlist_preview';
const CART_STORAGE_KEY = 'icl_cart_preview';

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

function showPreviewToast(message) {
    const toastEl = document.getElementById('iclPreviewToast');
    const bodyEl = document.getElementById('iclPreviewToastBody');
    if (!toastEl || !bodyEl) {
        return;
    }

    bodyEl.textContent = message;
    Toast.getOrCreateInstance(toastEl, { delay: 2600 }).show();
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
        showPreviewToast(
            exists
                ? `${name} dihapus dari Wishlist (preview).`
                : `${name} disimpan ke Wishlist (preview).`,
        );
    });
}

function syncCartPreviewUi() {
    const items = readJsonArray(CART_STORAGE_KEY);
    const totalQty = items.reduce((sum, item) => sum + Number(item.qty || 1), 0);
    const subtotal = items.reduce(
        (sum, item) => sum + Number(item.unitPrice || 0) * Number(item.qty || 1),
        0,
    );

    document.querySelectorAll('[data-cart-count]').forEach((el) => {
        el.textContent = String(totalQty);
    });

    const listEl = document.getElementById('iclCartPreviewList');
    const emptyEl = document.getElementById('iclCartPreviewEmpty');
    const summaryEl = document.getElementById('iclCartPreviewSummary');
    const subtotalEl = document.getElementById('iclCartPreviewSubtotal');

    if (!listEl || !emptyEl || !summaryEl || !subtotalEl) {
        return;
    }

    if (items.length === 0) {
        listEl.innerHTML = '';
        emptyEl.classList.remove('d-none');
        summaryEl.classList.add('d-none');
        return;
    }

    emptyEl.classList.add('d-none');
    summaryEl.classList.remove('d-none');
    subtotalEl.textContent = formatIdr(subtotal);

    listEl.innerHTML = items
        .map(
            (item, idx) => `
            <div class="d-flex align-items-start justify-content-between gap-2 p-2 border rounded bg-light-subtle">
                <div class="min-w-0">
                    <div class="fw-semibold small text-truncate">${escapeHtml(item.name || 'Produk')}</div>
                    <div class="text-secondary" style="font-size: 0.75rem;">
                        SKU: ${escapeHtml(item.sku || '-')} &bull; ${Number(item.qty || 1)} unit
                    </div>
                    <div class="fw-bold text-primary small tabular-nums mt-1">
                        ${formatIdr(Number(item.unitPrice || 0) * Number(item.qty || 1))}
                    </div>
                </div>
                <button
                    type="button"
                    class="btn btn-sm btn-outline-secondary border-0 py-0 px-1"
                    data-cart-remove="${idx}"
                    aria-label="Hapus item preview"
                >
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>
        `,
        )
        .join('');
}

function escapeHtml(text) {
    return String(text)
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}

function initCartPreview() {
    syncCartPreviewUi();

    window.addEventListener('icl:cart-preview-add', (event) => {
        const detail = event.detail;
        if (!detail || !detail.sku) {
            return;
        }

        const items = readJsonArray(CART_STORAGE_KEY);
        const existing = items.find(
            (item) => item.sku === detail.sku && Number(item.unitPrice) === Number(detail.unitPrice),
        );

        if (existing) {
            existing.qty = Number(existing.qty || 1) + Number(detail.qty || 1);
        } else {
            items.push({
                name: detail.name,
                sku: detail.sku,
                qty: Number(detail.qty || 1),
                unitPrice: Number(detail.unitPrice || 0),
            });
        }

        writeJsonArray(CART_STORAGE_KEY, items);
        syncCartPreviewUi();
    });

    document.addEventListener('click', (event) => {
        const removeBtn = event.target.closest('[data-cart-remove]');
        if (!removeBtn) {
            return;
        }

        const idx = Number(removeBtn.dataset.cartRemove);
        const items = readJsonArray(CART_STORAGE_KEY);
        items.splice(idx, 1);
        writeJsonArray(CART_STORAGE_KEY, items);
        syncCartPreviewUi();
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

        feedback.textContent = `Terima kasih! ${email} tercatat untuk preview update promo ICL Commerce.`;
        feedback.classList.remove('d-none');
        if (input) {
            input.value = '';
        }
    });
}

export function initStorefrontUi() {
    initWishlistPreview();
    initCartPreview();
    initDealCountdown();
    initRailScrollers();
    initNewsletterPreview();
}
