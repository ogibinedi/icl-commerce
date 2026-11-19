<?php

namespace App\Support;

final class SafeUrl
{
    /**
     * Allow only safe local paths (single leading '/') or HTTP/HTTPS URLs.
     */
    public static function sanitize(?string $url, ?string $fallback = null): ?string
    {
        if (! is_string($url)) {
            return $fallback;
        }

        $trimmed = trim($url);
        if ($trimmed === '') {
            return $fallback;
        }

        if (str_starts_with($trimmed, '/') && ! str_starts_with($trimmed, '//') && ! str_starts_with($trimmed, '/\\')) {
            return $trimmed;
        }

        if (preg_match('/^https?:\/\/[^\/\s]+/i', $trimmed) === 1 && filter_var($trimmed, FILTER_VALIDATE_URL) !== false) {
            $scheme = strtolower((string) parse_url($trimmed, PHP_URL_SCHEME));
            if (in_array($scheme, ['http', 'https'], true)) {
                return $trimmed;
            }
        }

        return $fallback;
    }

    public static function isValid(?string $url): bool
    {
        return self::sanitize($url) !== null;
    }
}
