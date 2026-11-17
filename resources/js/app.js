import 'bootstrap';
import '@fortawesome/fontawesome-free/css/all.min.css';

import { createApp } from 'vue';
import StoreStatusChip from './components/StoreStatusChip.vue';

const islandComponents = {
    'store-status-chip': StoreStatusChip,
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
