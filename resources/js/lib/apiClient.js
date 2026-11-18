import axios from 'axios';
import { getOrCreateGuestToken } from './guestToken';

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
    config.headers = config.headers || {};

    const csrfToken = readCsrfToken();
    if (csrfToken) {
        config.headers['X-CSRF-TOKEN'] = csrfToken;
    }

    const guestToken = getOrCreateGuestToken();
    if (guestToken && !config.headers['X-Guest-Token']) {
        config.headers['X-Guest-Token'] = guestToken;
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
