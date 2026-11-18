const GUEST_TOKEN_KEY = 'icl_guest_token';
const UUID_RE = /^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i;

function generateUuidV4() {
    if (typeof window !== 'undefined' && window.crypto?.randomUUID) {
        return window.crypto.randomUUID();
    }

    const bytes = new Uint8Array(16);
    if (typeof window !== 'undefined' && window.crypto?.getRandomValues) {
        window.crypto.getRandomValues(bytes);
    } else {
        for (let i = 0; i < 16; i += 1) {
            bytes[i] = Math.floor(Math.random() * 256);
        }
    }

    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;

    const hex = Array.from(bytes, (b) => b.toString(16).padStart(2, '0'));
    return [
        hex.slice(0, 4).join(''),
        hex.slice(4, 6).join(''),
        hex.slice(6, 8).join(''),
        hex.slice(8, 10).join(''),
        hex.slice(10, 16).join(''),
    ].join('-');
}

function readCookie(name) {
    if (typeof document === 'undefined') {
        return null;
    }

    const parts = document.cookie.split(';').map((item) => item.trim());
    for (const part of parts) {
        if (part.startsWith(`${name}=`)) {
            return decodeURIComponent(part.slice(name.length + 1));
        }
    }

    return null;
}

function writeCookie(name, value) {
    if (typeof document === 'undefined') {
        return;
    }

    const maxAgeSeconds = 60 * 60 * 24 * 30;
    document.cookie = `${name}=${encodeURIComponent(value)}; path=/; max-age=${maxAgeSeconds}; SameSite=Lax`;
}

export function getOrCreateGuestToken() {
    if (typeof window === 'undefined') {
        return '';
    }

    let token = readCookie(GUEST_TOKEN_KEY);

    if (!token || !UUID_RE.test(token)) {
        try {
            const stored = window.localStorage.getItem(GUEST_TOKEN_KEY);
            if (stored && UUID_RE.test(stored)) {
                token = stored;
            }
        } catch {
            // Storage may be unavailable in strict privacy contexts.
        }
    }

    if (!token || !UUID_RE.test(token)) {
        token = generateUuidV4();
    }

    try {
        window.localStorage.setItem(GUEST_TOKEN_KEY, token);
    } catch {
        // Ignore storage quota / privacy mode failures.
    }

    writeCookie(GUEST_TOKEN_KEY, token);

    return token;
}

export function generateIdempotencyKey(prefix = 'chk') {
    return `${prefix}-${generateUuidV4()}`;
}
