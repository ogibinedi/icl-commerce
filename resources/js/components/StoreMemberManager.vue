<script setup>
import { onMounted, reactive, ref } from 'vue';
import apiClient from '../lib/apiClient';

const props = defineProps({
    store: {
        type: Object,
        required: true,
    },
    currentUserId: {
        type: Number,
        default: null,
    },
    apiBaseUrl: {
        type: String,
        required: true,
    },
});

const members = ref([]);
const loading = ref(false);
const errorMessage = ref('');
const successMessage = ref('');
const savingNew = ref(false);
const updatingMemberId = ref(null);

const inviteForm = reactive({
    email: '',
    role: 'staff',
});

async function fetchMembers() {
    loading.value = true;
    errorMessage.value = '';
    try {
        const res = await apiClient.get(`${props.apiBaseUrl}/members`);
        members.value = Array.isArray(res.data?.data) ? res.data.data : [];
    } catch (err) {
        errorMessage.value = err?.message || 'Gagal memuat daftar anggota toko.';
    } finally {
        loading.value = false;
    }
}

async function addMember() {
    if (savingNew.value) {
        return;
    }

    savingNew.value = true;
    errorMessage.value = '';
    successMessage.value = '';

    try {
        await apiClient.post(`${props.apiBaseUrl}/members`, {
            email: inviteForm.email,
            role: inviteForm.role,
        });
        inviteForm.email = '';
        inviteForm.role = 'staff';
        successMessage.value = 'Anggota tim toko berhasil ditambahkan atau diperbarui.';
        await fetchMembers();
    } catch (err) {
        errorMessage.value = err?.message || 'Gagal menambahkan anggota toko.';
    } finally {
        savingNew.value = false;
    }
}

async function updateMemberRole(member, nextRole) {
    if (updatingMemberId.value) {
        return;
    }

    updatingMemberId.value = member.id;
    errorMessage.value = '';
    successMessage.value = '';

    try {
        await apiClient.patch(`${props.apiBaseUrl}/members/${member.id}`, {
            role: nextRole,
        });
        successMessage.value = 'Peran anggota berhasil diperbarui.';
        await fetchMembers();
    } catch (err) {
        errorMessage.value = err?.message || 'Gagal memperbarui peran anggota.';
        await fetchMembers();
    } finally {
        updatingMemberId.value = null;
    }
}

async function toggleMemberActive(member) {
    if (updatingMemberId.value) {
        return;
    }

    updatingMemberId.value = member.id;
    errorMessage.value = '';
    successMessage.value = '';

    try {
        await apiClient.patch(`${props.apiBaseUrl}/members/${member.id}`, {
            is_active: !member.is_active,
        });
        successMessage.value = 'Status keanggotaan berhasil diperbarui.';
        await fetchMembers();
    } catch (err) {
        errorMessage.value = err?.message || 'Gagal memperbarui status anggota.';
    } finally {
        updatingMemberId.value = null;
    }
}

onMounted(() => {
    fetchMembers();
});
</script>

<template>
    <div class="row g-4">
        <div class="col-12 col-lg-4">
            <div class="icl-surface-card p-3 p-sm-4 h-100">
                <h1 class="h6 fw-bold mb-2">Tambah Staf / Admin Toko</h1>
                <p class="small text-secondary mb-3">
                    Masukkan email akun yang sudah terdaftar untuk memberi akses ke toko {{ store.name }}.
                </p>

                <form class="d-flex flex-column gap-3" @submit.prevent="addMember">
                    <div>
                        <label for="memberEmail" class="form-label small fw-semibold">Email Pengguna</label>
                        <input
                            id="memberEmail"
                            v-model="inviteForm.email"
                            type="email"
                            class="form-control"
                            placeholder="staf@contoh.com"
                            required
                        />
                    </div>

                    <div>
                        <label for="memberRole" class="form-label small fw-semibold">Peran di Toko</label>
                        <select id="memberRole" v-model="inviteForm.role" class="form-select">
                            <option value="staff">Staf Toko (Produk, Stok &amp; Kirim Pesanan)</option>
                            <option value="admin">Admin Toko (+ Verifikasi Transfer &amp; Refund)</option>
                            <option value="owner">Pemilik Toko (+ Kelola Anggota)</option>
                        </select>
                    </div>

                    <button type="submit" class="btn btn-primary btn-sm rounded-3 py-2 fw-semibold" :disabled="savingNew">
                        {{ savingNew ? 'Menyimpan...' : 'Simpan Akses Anggota' }}
                    </button>
                </form>
            </div>
        </div>

        <div class="col-12 col-lg-8">
            <div class="icl-surface-card p-3 p-sm-4">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                    <h2 class="h6 fw-bold mb-0">Daftar Anggota Toko</h2>
                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-3" @click="fetchMembers">
                        Muat Ulang
                    </button>
                </div>

                <div v-if="errorMessage" class="alert alert-danger small py-2 px-3 rounded-3 mb-3">{{ errorMessage }}</div>
                <div v-if="successMessage" class="alert alert-success small py-2 px-3 rounded-3 mb-3">{{ successMessage }}</div>

                <div v-if="loading" class="text-center py-4 small text-secondary">
                    <div class="spinner-border spinner-border-sm text-primary me-2" aria-hidden="true"></div>
                    Memuat anggota toko...
                </div>

                <div v-else class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="small text-secondary">
                            <tr>
                                <th>Anggota</th>
                                <th>Peran</th>
                                <th>Status</th>
                                <th class="text-end">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="small">
                            <tr v-for="member in members" :key="member.id">
                                <td class="icl-wrap-anywhere">
                                    <div class="fw-semibold text-dark">
                                        {{ member.user?.name || 'Pengguna' }}
                                        <span v-if="member.user_id === currentUserId" class="badge bg-light border text-secondary ms-1">Anda</span>
                                    </div>
                                    <div class="text-secondary">{{ member.user?.email }}</div>
                                </td>
                                <td style="min-width: 140px;">
                                    <label :for="`role-${member.id}`" class="visually-hidden">Ubah peran anggota</label>
                                    <select
                                        :id="`role-${member.id}`"
                                        :value="member.role"
                                        class="form-select form-select-sm"
                                        :disabled="updatingMemberId === member.id"
                                        @change="updateMemberRole(member, $event.target.value)"
                                    >
                                        <option value="owner">Pemilik Toko</option>
                                        <option value="admin">Admin Toko</option>
                                        <option value="staff">Staf Toko</option>
                                    </select>
                                </td>
                                <td>
                                    <span class="badge rounded-pill" :class="member.is_active ? 'bg-success-subtle text-primary' : 'bg-secondary-subtle text-secondary'">
                                        {{ member.is_active ? 'Aktif' : 'Nonaktif' }}
                                    </span>
                                </td>
                                <td class="text-end">
                                    <button
                                        type="button"
                                        class="btn btn-sm rounded-3"
                                        :class="member.is_active ? 'btn-outline-danger' : 'btn-outline-success'"
                                        :disabled="updatingMemberId === member.id || member.user_id === currentUserId"
                                        @click="toggleMemberActive(member)"
                                    >
                                        {{ member.is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</template>
