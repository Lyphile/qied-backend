<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

class LoginThrottle
{
    private const STATE_TTL_SECONDS = 31536000;

    public function hashIp(string $ip): string
    {
        return hash_hmac('sha256', $ip, (string) config('app.key'));
    }

    public function ipDiffersFromLastLogin(?string $lastLoginIpHash, string $currentIpHash): bool
    {
        return $lastLoginIpHash !== null
            && $lastLoginIpHash !== ''
            && ! hash_equals($lastLoginIpHash, $currentIpHash);
    }

    public function secondsRemaining(string $scope, string $email, string $ip): int
    {
        $lockKey = $this->key($scope, 'lock', $email, $ip);
        $lockedUntil = Cache::get($lockKey);

        if (! is_numeric($lockedUntil)) {
            return 0;
        }

        $secondsRemaining = (int) $lockedUntil - now()->getTimestamp();
        if ($secondsRemaining <= 0) {
            Cache::forget($lockKey);

            return 0;
        }

        return $secondsRemaining;
    }

    public function recordFailedAttempt(
        string $scope,
        string $email,
        string $ip,
        bool $ipDiffersFromLastLogin,
    ): ?int {
        $attemptKey = $this->key($scope, 'attempts', $email, $ip);
        $levelKey = $this->key($scope, 'level', $email, $ip);
        $lockLevel = (int) Cache::get($levelKey, 0);
        $attempts = RateLimiter::hit($attemptKey, self::STATE_TTL_SECONDS);
        $failureLimit = $ipDiffersFromLastLogin
            ? 1
            : ($lockLevel === 0 ? 3 : 2);

        if ($attempts < $failureLimit) {
            return null;
        }

        $lockoutSeconds = 60 + 120 * $lockLevel;

        RateLimiter::clear($attemptKey);
        Cache::put($levelKey, $lockLevel + 1, self::STATE_TTL_SECONDS);
        Cache::put(
            $this->key($scope, 'lock', $email, $ip),
            now()->getTimestamp() + $lockoutSeconds,
            $lockoutSeconds,
        );

        return $lockoutSeconds;
    }

    public function clear(string $scope, string $email, string $ip): void
    {
        RateLimiter::clear($this->key($scope, 'attempts', $email, $ip));
        Cache::forget($this->key($scope, 'level', $email, $ip));
        Cache::forget($this->key($scope, 'lock', $email, $ip));
    }

    private function key(string $scope, string $purpose, string $email, string $ip): string
    {
        $identity = mb_strtolower(trim($email)).'|'.$ip;

        $prefix = $scope === 'parent' ? 'parent-login' : $scope.'-login';

        return $prefix.':'.$purpose.':'.hash_hmac(
            'sha256',
            $identity,
            (string) config('app.key'),
        );
    }
}
