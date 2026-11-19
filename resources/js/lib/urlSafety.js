const RELATIVE_PATH_RE = /^\/(?![/\\])/;
const UNSAFE_PREFIX_RE = /^(?:[/\\]{2,}|\\)/;
const CONTROL_CHAR_RE = /[\u0000-\u001F\u007F]/;

function hasUnsafeCharactersOrPrefix(trimmed) {
    return trimmed === ''
        || UNSAFE_PREFIX_RE.test(trimmed)
        || CONTROL_CHAR_RE.test(trimmed);
}

export function safeHttpUrl(rawUrl) {
    if (typeof rawUrl !== 'string') {
        return null;
    }

    const trimmed = rawUrl.trim();
    if (hasUnsafeCharactersOrPrefix(trimmed)) {
        return null;
    }

    if (RELATIVE_PATH_RE.test(trimmed)) {
        return trimmed;
    }

    try {
        const parsed = new URL(trimmed, window.location.origin);
        if (parsed.protocol === 'https:' || parsed.protocol === 'http:') {
            return parsed.href;
        }
    } catch {
        return null;
    }

    return null;
}

export function safeMediaUrl(rawUrl) {
    if (typeof rawUrl !== 'string') {
        return null;
    }

    const trimmed = rawUrl.trim();
    if (hasUnsafeCharactersOrPrefix(trimmed)) {
        return null;
    }

    if (trimmed.startsWith('blob:')) {
        return trimmed;
    }

    return safeHttpUrl(trimmed);
}
