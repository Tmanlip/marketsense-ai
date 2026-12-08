<?php

namespace App\Services\MarketData\Providers\Moomoo;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

class MoomooTokenStore
{
    private const STATE_PREFIX = 'moomoo.oauth.state.';
    private const TOKEN_PREFIX = 'moomoo.oauth.tokens.';
    private const REGISTRATION_PREFIX = 'moomoo.oauth.registration.';
    private const CALLBACK_STATUS_PREFIX = 'moomoo.oauth.callback_status.';

    public function createStateRecord(string $userId): array
    {
        $state = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $verifier = rtrim(strtr(base64_encode(random_bytes(64)), '+/', '-_'), '=');

        $payload = Crypt::encryptString(json_encode([
            'verifier' => $verifier,
            'user_id' => $userId,
            'redirect_uri' => (string) config('services.moomoo.redirect_uri'),
        ], JSON_THROW_ON_ERROR));

        Cache::put(self::STATE_PREFIX . $state, $payload, now()->addMinutes(10));

        return [
            'state' => $state,
            'verifier' => $verifier,
        ];
    }

    public function consumeStateRecord(string $state): ?array
    {
        $cacheKey = self::STATE_PREFIX . $state;
        $encrypted = Cache::pull($cacheKey);
        if (!is_string($encrypted) || $encrypted === '') {
            return null;
        }

        try {
            $payload = json_decode(
                Crypt::decryptString($encrypted),
                true,
                512,
                JSON_THROW_ON_ERROR,
            );
        } catch (\Throwable) {
            return null;
        }

        return is_array($payload) ? $payload : null;
    }

    public function storeTokens(string $userId, array $tokens): void
    {
        $allowedKeys = [
            'access_token',
            'refresh_token',
            'expires_at',
            'token_type',
            'scope',
        ];

        $safeTokens = array_intersect_key($tokens, array_flip($allowedKeys));
        $encrypted = Crypt::encryptString(json_encode(
            $safeTokens,
            JSON_THROW_ON_ERROR,
        ));

        Cache::forever(self::TOKEN_PREFIX . $userId, $encrypted);
    }

    public function getTokens(string $userId): ?array
    {
        $encrypted = Cache::get(self::TOKEN_PREFIX . $userId);
        if (!is_string($encrypted) || $encrypted === '') {
            return null;
        }

        try {
            $tokens = json_decode(
                Crypt::decryptString($encrypted),
                true,
                512,
                JSON_THROW_ON_ERROR,
            );

            return is_array($tokens) ? $tokens : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public function hasUsableAccessToken(string $userId): bool
    {
        $tokens = $this->getTokens($userId);
        if (!is_array($tokens)
            || !is_string($tokens['access_token'] ?? null)
            || $tokens['access_token'] === ''
        ) {
            return false;
        }

        $expiresAt = $tokens['expires_at'] ?? null;
        return !is_int($expiresAt) || $expiresAt > time() + 30;
    }

    public function getAccessToken(string $userId): ?string
    {
        $tokens = $this->getTokens($userId);
        if (!$this->hasUsableAccessToken($userId)) {
            return null;
        }

        return $tokens['access_token'] ?? null;
    }

    public function forgetTokens(string $userId): void
    {
        Cache::forget(self::TOKEN_PREFIX . $userId);
    }

    public function storeRegistration(array $registration): void
    {
        $safeRegistration = array_intersect_key($registration, array_flip([
            'client_id',
            'registration_access_token',
            'registration_client_uri',
            'client_name',
            'redirect_uris',
            'grant_types',
            'response_types',
            'token_endpoint_auth_method',
            'scope',
            'pkce_required',
        ]));

        Cache::forever(
            self::REGISTRATION_PREFIX . 'current',
            Crypt::encryptString(json_encode($safeRegistration, JSON_THROW_ON_ERROR)),
        );
    }

    public function getRegistration(): ?array
    {
        $encrypted = Cache::get(self::REGISTRATION_PREFIX . 'current');
        if (!is_string($encrypted) || $encrypted === '') {
            return null;
        }

        try {
            $registration = json_decode(
                Crypt::decryptString($encrypted),
                true,
                512,
                JSON_THROW_ON_ERROR,
            );

            return is_array($registration) ? $registration : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public function getClientId(): ?string
    {
        $configured = config('services.moomoo.client_id');
        if (is_string($configured) && $configured !== '') {
            return $configured;
        }

        $registration = $this->getRegistration();
        $clientId = $registration['client_id'] ?? null;

        return is_string($clientId) && $clientId !== ''
            ? $clientId
            : null;
    }

    public function storeCallbackStatus(string $status): void
    {
        Cache::put(
            self::CALLBACK_STATUS_PREFIX . 'default',
            $status,
            now()->addMinutes(30),
        );
    }

    public function getCallbackStatus(): ?string
    {
        $status = Cache::get(self::CALLBACK_STATUS_PREFIX . 'default');
        return is_string($status) ? $status : null;
    }
}
