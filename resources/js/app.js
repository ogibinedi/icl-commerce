import 'bootstrap';
import '@fortawesome/fontawesome-free/css/all.min.css';

import { createApp } from 'vue';
import apiClient from './lib/apiClient';
import { initStorefrontUi } from './lib/storefrontUi';
import CheckoutWorkbench from './components/CheckoutWorkbench.vue';
import ProductDetailWorkbench from './components/ProductDetailWorkbench.vue';
import StoreProductManager from './components/StoreProductManager.vue';

window.axios = apiClient;

const islandComponents = {
    'checkout-workbench': CheckoutWorkbench,
    'product-detail-workbench': ProductDetailWorkbench,
    'store-product-manager': StoreProductManager,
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
