<script setup>
import { ref } from 'vue';

const props = defineProps({
    apiHealthUrl: {
        type: String,
        required: true,
    },
});

const statusText = ref('Siap');
const checking = ref(false);

async function checkApi() {
    checking.value = true;
    try {
        const res = await fetch(props.apiHealthUrl, {
            headers: { Accept: 'application/json' },
        });
        const payload = await res.json();
        statusText.value = payload.success ? `API ${payload.version} Aktif` : 'Gangguan';
    } catch {
        statusText.value = 'Tidak Terjangkau';
    } finally {
        checking.value = false;
    }
}
</script>

<template>
    <div class="d-inline-flex align-items-center gap-2 border rounded bg-white px-3 py-2">
        <i class="fa-solid fa-circle-check text-success"></i>
        <span class="small fw-medium">{{ statusText }}</span>
        <button
            type="button"
            class="btn btn-sm btn-outline-secondary ms-2"
            :disabled="checking"
            @click="checkApi"
        >
            <i class="fa-solid fa-rotate me-1" :class="{ 'fa-spin': checking }"></i>
            Cek API
        </button>
    </div>
</template>
