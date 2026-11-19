import 'bootstrap';
import '@fortawesome/fontawesome-free/css/all.min.css';

import { createApp } from 'vue';
import apiClient from './lib/apiClient';
import { initStorefrontUi } from './lib/storefrontUi';
import AccountPortal from './components/AccountPortal.vue';
import CheckoutWorkbench from './components/CheckoutWorkbench.vue';
import GuestOrderLookup from './components/GuestOrderLookup.vue';
import ProductDetailWorkbench from './components/ProductDetailWorkbench.vue';
import StoreMemberManager from './components/StoreMemberManager.vue';
import StoreOrderManager from './components/StoreOrderManager.vue';
import StoreProductManager from './components/StoreProductManager.vue';
import StoreSettingsManager from './components/StoreSettingsManager.vue';
import StoreDashboardPanel from './components/StoreDashboardPanel.vue';
import SuperAdminCmsManager from './components/SuperAdminCmsManager.vue';
import SuperAdminPanel from './components/SuperAdminPanel.vue';
import WishlistWorkbench from './components/WishlistWorkbench.vue';

window.axios = apiClient;

const islandComponents = {
    'account-portal': AccountPortal,
    'checkout-workbench': CheckoutWorkbench,
    'guest-order-lookup': GuestOrderLookup,
    'product-detail-workbench': ProductDetailWorkbench,
    'store-dashboard-panel': StoreDashboardPanel,
    'store-member-manager': StoreMemberManager,
    'store-order-manager': StoreOrderManager,
    'store-product-manager': StoreProductManager,
    'store-settings-manager': StoreSettingsManager,
    'super-admin-cms-manager': SuperAdminCmsManager,
    'super-admin-panel': SuperAdminPanel,
    'wishlist-workbench': WishlistWorkbench,
};

document.querySelectorAll('[data-vue-component]').forEach((el) => {
    const name = el.dataset.vueComponent;
    const component = islandComponents[name];
    if (!component) {
        return;
    }

    let props = {};
    if (el.dataset.vueProps) {
        try {
            props = JSON.parse(el.dataset.vueProps);
        } catch {
            props = {};
        }
    }

    createApp(component, props).mount(el);
});

initStorefrontUi();
