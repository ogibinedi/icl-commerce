<script setup>
import { reactive, ref } from 'vue';
import apiClient from '../lib/apiClient';

const props = defineProps({
    initialStore: {
        type: Object,
        required: true,
    },
    apiBaseUrl: {
        type: String,
        required: true,
    },
});

const saving = ref(false);
const errorMessage = ref('');
const successMessage = ref('');

const form = reactive({
    name: props.initialStore?.name || '',
    origin_destination_code: props.initialStore?.origin_destination_code || '',
    address_line: props.initialStore?.address_line || '',
    description: props.initialStore?.description || '',
    announcement_text: props.initialStore?.announcement_text || '',
    phone: props.initialStore?.phone || '',
    contact_email: props.initialStore?.contact_email || '',
    supports_pickup: Boolean(props.initialStore?.supports_pickup),
});

async function submitSettings() {
    saving.value = true;
    errorMessage.value = '';
    successMessage.value = '';

    try {
        const res = await apiClient.put(`${props.apiBaseUrl}/settings`, {
            name: form.name,
            origin_destination_code: form.origin_destination_code,
            address_line: form.address_line || null,
            description: form.description || null,
            announcement_text: form.announcement_text || null,
            phone: form.phone || null,
            contact_email: form.contact_email || null,
            supports_pickup: Boolean(form.supports_pickup),
        });
        successMessage.value = res.data?.message || 'Profil toko berhasil diperbarui.';
    } catch (err) {
        errorMessage.value = err?.message || 'Gagal memperbarui pengaturan toko.';
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <div class="icl-dash-card p-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pb-3 mb-3 border-bottom">
            <div>
                <h1 class="h5 fw-bold mb-1">Pengaturan Profil &amp; Etalase Toko</h1>
                <p class="small text-secondary mb-0">
                    Sesuaikan deskripsi etalase publik, info pengumuman toko, serta kode asal pengiriman.
                </p>
            </div>
            <a :href="initialStore.public_url || `/stores/${initialStore.slug}`" class="btn btn-sm btn-outline-primary rounded-3 icl-touch-btn px-3 fw-semibold">
                <i class="fa-solid fa-store me-1" aria-hidden="true"></i>
                Lihat Etalase Toko
            </a>
        </div>

        <div v-if="errorMessage" class="alert alert-danger small py-2 px-3 rounded-3 mb-3" role="alert">{{ errorMessage }}</div>
        <div v-if="successMessage" class="alert alert-success small py-2 px-3 rounded-3 mb-3" role="status">{{ successMessage }}</div>

        <form class="row g-3" @submit.prevent="submitSettings">
            <div class="col-12 col-md-6">
                <label for="stName" class="form-label small fw-semibold mb-1">Nama Toko</label>
                <input id="stName" v-model="form.name" type="text" class="form-control form-control-sm" required />
            </div>

            <div class="col-12 col-md-6">
                <label for="stOrigin" class="form-label small fw-semibold mb-1">Kode Asal Pengiriman (Origin Code)</label>
                <input id="stOrigin" v-model="form.origin_destination_code" type="text" class="form-control form-control-sm" required />
            </div>

            <div class="col-12 col-md-6">
                <label for="stPhone" class="form-label small fw-semibold mb-1">Telepon / WhatsApp Toko</label>
                <input id="stPhone" v-model="form.phone" type="text" class="form-control form-control-sm" />
            </div>

            <div class="col-12 col-md-6">
                <label for="stEmail" class="form-label small fw-semibold mb-1">Email Kontak Toko</label>
                <input id="stEmail" v-model="form.contact_email" type="email" class="form-control form-control-sm" />
            </div>

            <div class="col-12">
                <label for="stAddress" class="form-label small fw-semibold mb-1">Alamat Lengkap Toko</label>
                <textarea id="stAddress" v-model="form.address_line" rows="2" class="form-control form-control-sm"></textarea>
            </div>

            <div class="col-12">
                <label for="stAnnouncement" class="form-label small fw-semibold mb-1">Banner Info di Halaman Etalase Toko (Opsional)</label>
                <input
                    id="stAnnouncement"
                    v-model="form.announcement_text"
                    type="text"
                    class="form-control form-control-sm"
                    placeholder="Contoh: Pengiriman hari yang sama untuk pembayaran sebelum pukul 15.00 WIB"
                />
            </div>

            <div class="col-12">
                <label for="stDesc" class="form-label small fw-semibold mb-1">Deskripsi Profil Toko</label>
                <textarea id="stDesc" v-model="form.description" rows="3" class="form-control form-control-sm"></textarea>
            </div>

            <div class="col-12">
                <div class="form-check">
                    <input id="stPickup" v-model="form.supports_pickup" type="checkbox" class="form-check-input" />
                    <label for="stPickup" class="form-check-label small fw-semibold">Aktifkan Opsi Ambil di Toko (Pickup)</label>
                </div>
            </div>

            <div class="col-12 pt-2">
                <button type="submit" class="btn btn-primary btn-sm rounded-3 px-4 icl-touch-btn fw-semibold" :disabled="saving">
                    <i class="fa-solid fa-floppy-disk me-1" aria-hidden="true"></i>
                    {{ saving ? 'Menyimpan...' : 'Simpan Pengaturan Toko' }}
                </button>
            </div>
        </form>
    </div>
</template>
