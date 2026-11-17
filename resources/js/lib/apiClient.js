import axios from 'axios';

function readCsrfToken() {
    const meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.getAttribute('content') || '' : '';
}

const apiClient = axios.create({
    withCredentials: true,
    withXSRFToken: true,
    headers: {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    },
});

apiClient.interceptors.request.use((config) => {
    const token = readCsrfToken();
    if (token) {
        config.headers = config.headers || {};
        config.headers['X-CSRF-TOKEN'] = token;
    }

    return config;
});

apiClient.interceptors.response.use(
    (response) => response,
    (error) => {
        const status = error.response?.status ?? null;
        const payload = error.response?.data ?? null;
        const message =
            payload?.message ||
            (status ? `Permintaan gagal (${status}).` : error.message || 'Terjadi gangguan koneksi.');

        const normalized = new Error(message);
        normalized.status = status;
        normalized.code = payload?.error_code || null;
        normalized.details = payload?.details || null;
        normalized.cause = error;

        return Promise.reject(normalized);
    },
);

export { apiClient };
export default apiClient;
