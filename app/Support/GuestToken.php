<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class GuestToken
{
    public const REQUEST_RAW_KEY = 'icl.guest_token';

    public const REQUEST_HASH_KEY = 'icl.guest_token_hash';

    public static function generate(): string
    {
        return (string) Str::uuid();
    }

    public static function isValid(?string $token): bool
    {
        if (! is_string($token) || $token === '') {
            return false;
        }

        return Str::isUuid($token);
    }

    public static function hash(string $rawToken): string
    {
        return hash('sha256', $rawToken);
    }

    public static function rawFromRequest(Request $request): ?string
    {
        $value = $request->attributes->get(self::REQUEST_RAW_KEY);

        return is_string($value) ? $value : null;
    }

    public static function hashFromRequest(Request $request): ?string
    {
        $value = $request->attributes->get(self::REQUEST_HASH_KEY);

        return is_string($value) ? $value : null;
    }

    public static function accessTokenFromRequest(Request $request): ?string
    {
        $headerToken = $request->header('X-Guest-Access-Token');
        if (is_string($headerToken) && trim($headerToken) !== '') {
            return trim($headerToken);
        }

        $queryToken = $request->query('access_token');

        return is_string($queryToken) && trim($queryToken) !== '' ? trim($queryToken) : null;
    }
}
