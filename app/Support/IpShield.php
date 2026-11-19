<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\IpUtils;

class IpShield
{
    public function isStaticallyBlocked(string $ip): bool
    {
        $normalized = trim($ip);
        if ($normalized === '') {
            return false;
        }

        /** @var list<string> $blockedIps */
        $blockedIps = config('commerce.security.blocked_ips', []);

        return $this->matchesCidrs($normalized, $blockedIps);
    }

    public function isTemporarilyBanned(string $ip): bool
    {
        if (! (bool) config('commerce.security.ip_shield.enabled', true)) {
            return false;
        }

        $normalized = trim($ip);
        if ($normalized === '') {
            return false;
        }

        $untilTimestamp = Cache::get($this->banCacheKey($normalized));

        return is_int($untilTimestamp) && $untilTimestamp > now()->getTimestamp();
    }

    public function remainingBanSeconds(string $ip): int
    {
        $normalized = trim($ip);
        if ($normalized === '') {
            return 0;
        }

        $untilTimestamp = Cache::get($this->banCacheKey($normalized));
        if (! is_int($untilTimestamp)) {
            return 0;
        }

        return max(0, $untilTimestamp - now()->getTimestamp());
    }

    public function isAllowedMidtransWebhookIp(string $ip): bool
    {
        /** @var list<string> $allowedCidrs */
        $allowedCidrs = config('commerce.security.midtrans_webhook_allowed_cidrs', []);
        if ($allowedCidrs === []) {
            return true;
        }

        $normalized = trim($ip);
        if ($normalized === '') {
            return false;
        }

        return $this->matchesCidrs($normalized, $allowedCidrs);
    }

    /**
     * @param  list<string>  $cidrs
     */
    public function matchesCidrs(string $ip, array $cidrs): bool
    {
        $validCidrs = array_values(array_filter(array_map('trim', $cidrs), static fn (string $c): bool => $c !== ''));
        if ($validCidrs === []) {
            return false;
        }

        return IpUtils::checkIp($ip, $validCidrs);
    }

    public function recordRateLimitStrike(
        string $ip,
        bool $isAuthenticated,
        bool $isSensitiveAuthOrWebhook,
    ): bool {
        if ($isAuthenticated && ! $isSensitiveAuthOrWebhook) {
            return false;
        }

        $weight = $isSensitiveAuthOrWebhook
            ? (int) config('commerce.security.ip_shield.rate_limit_auth_webhook_weight', 2)
            : (int) config('commerce.security.ip_shield.rate_limit_public_weight', 1);

        if ($weight <= 0) {
            return false;
        }

        return $this->recordStrike(
            $ip,
            $isSensitiveAuthOrWebhook ? 'sensitive_rate_limit_exceeded' : 'public_rate_limit_exceeded',
            $weight,
        );
    }

    public function recordStrike(string $ip, string $reason, int $weight = 1): bool
    {
        if (! (bool) config('commerce.security.ip_shield.enabled', true)) {
            return false;
        }

        $normalized = trim($ip);
        if ($normalized === '') {
            return false;
        }

        if ($this->isTemporarilyBanned($normalized)) {
            return true;
        }

        $windowSeconds = max(30, (int) config('commerce.security.ip_shield.strike_window_seconds', 300));
        $threshold = max(1, (int) config('commerce.security.ip_shield.strike_threshold', 25));
        $banMinutes = max(1, (int) config('commerce.security.ip_shield.ban_minutes', 15));

        $strikeKey = $this->strikeCacheKey($normalized);
        $delta = max(1, $weight);
        $expiresAt = now()->addSeconds($windowSeconds);

        $added = Cache::add($strikeKey, 0, $expiresAt);
        $nextCount = Cache::increment($strikeKey, $delta);
        if ($nextCount === false) {
            Cache::put($strikeKey, $delta, $expiresAt);
            $nextCount = $delta;
        } elseif (! $added && (int) $nextCount === $delta) {
            // Ensure TTL stays bounded if key expired between add() and increment().
            Cache::put($strikeKey, (int) $nextCount, $expiresAt);
        }

        if ((int) $nextCount >= $threshold) {
            $this->ban($normalized, $banMinutes, $reason);
            Cache::forget($strikeKey);

            return true;
        }

        return false;
    }

    public function ban(string $ip, int $minutes, string $reason): void
    {
        $normalized = trim($ip);
        if ($normalized === '') {
            return;
        }

        $durationSeconds = max(60, $minutes * 60);
        $untilTimestamp = now()->addSeconds($durationSeconds)->getTimestamp();

        Cache::put($this->banCacheKey($normalized), $untilTimestamp, now()->addSeconds($durationSeconds));

        Log::warning('IP temporary ban triggered by IpShield.', [
            'ip' => $normalized,
            'reason' => $reason,
            'ban_minutes' => $minutes,
        ]);
    }

    public function clear(string $ip): void
    {
        $normalized = trim($ip);
        if ($normalized === '') {
            return;
        }

        Cache::forget($this->banCacheKey($normalized));
        Cache::forget($this->strikeCacheKey($normalized));
    }

    private function banCacheKey(string $ip): string
    {
        return 'ip_shield:ban:'.sha1($ip);
    }

    private function strikeCacheKey(string $ip): string
    {
        return 'ip_shield:strikes:'.sha1($ip);
    }
}
