<?php

namespace App\Services\MarketData\Providers\Moomoo;

use App\Services\MarketData\Exceptions\ProviderAuthenticationException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;

class MoomooAuthService
{
    public function __construct(
        private readonly MoomooTokenStore $tokenStore,
    ) {
    }

    public function createAuthorizationRedirect(string $userId): string
    {
        $clientId = $this->tokenStore->getClientId();
        $redirectUri = config('services.moomoo.redirect_uri');

        if (!is_string($clientId) || $clientId === '') {
            throw new ProviderAuthenticationException(
                'Moomoo OAuth client ID is not configured locally.'
            );
        }

        if (!is_string($redirectUri) || $redirectUri === '') {
            throw new ProviderAuthenticationException(
                'Moomoo OAuth callback URI is not configured locally.'
            );
        }

        $record = $this->tokenStore->createStateRecord($userId);
        $challenge = rtrim(strtr(
            base64_encode(hash('sha256', $record['verifier'], true)),
            '+/',
            '-_',
        ), '=');

        $parameters = [
            'response_type' => 'code',
            'client_id' => $clientId,
            'redirect_uri' => $redirectUri,
            'state' => $record['state'],
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
        ];

        $authorizationUrl = rtrim(
            (string) config(
                'services.moomoo.authorization_url',
                'https://webapi.moomoo.com/oauth2/authorize/confirm',
            ),
            '?',
        );

        return $authorizationUrl . '?' . http_build_query(
            $parameters,
            '',
            '&',
            PHP_QUERY_RFC3986,
        );
    }

    public function exchangeAuthorizationCode(string $state, string $code): array
    {
        $record = $this->tokenStore->consumeStateRecord($state);
        if ($record === null) {
            throw new ProviderAuthenticationException(
                'Moomoo OAuth state is missing, expired, reused or invalid.',
                409,
            );
        }

        $clientId = $this->tokenStore->getClientId();
        $configuredRedirect = config('services.moomoo.redirect_uri');

        if (!is_string($clientId) || $clientId === ''
            || !is_string($configuredRedirect) || $configuredRedirect === ''
        ) {
            throw new ProviderAuthenticationException(
                'Moomoo OAuth client configuration is incomplete.'
            );
        }

        if (!is_string($record['redirect_uri'] ?? null)
            || $record['redirect_uri'] !== $configuredRedirect
        ) {
            throw new ProviderAuthenticationException(
                'Moomoo OAuth callback URI does not match the authorized redirect URI.',
                400,
            );
        }

        $response = Http::acceptJson()
            ->asForm()
            ->connectTimeout((int) config('services.moomoo.connect_timeout', 5))
            ->timeout((int) config('services.moomoo.timeout', 15))
            ->post((string) config(
                'services.moomoo.token_url',
                'https://webapi.moomoo.com/oauth2/token',
            ), [
                'grant_type' => 'authorization_code',
                'code' => $code,
                'redirect_uri' => $configuredRedirect,
                'client_id' => $clientId,
                'code_verifier' => $record['verifier'],
            ]);

        $tokens = $this->parseTokenResponse($response);
        $userId = (string) ($record['user_id'] ?? '');
        if ($userId !== '') {
            $this->tokenStore->storeTokens($userId, $tokens);
            $this->tokenStore->storeTokens('default', $tokens);
        }

        return $tokens;
    }

    public function getValidAccessToken(string $userId = 'default'): string
    {
        return Cache::lock(
            'moomoo.oauth.refresh.' . $userId,
            30
        )->block(20, function () use ($userId): string {
            // Recheck after acquiring the lock. Another request may
            // already have refreshed the token while this request waited.
            $accessToken = $this->tokenStore->getAccessToken($userId);

            if ($accessToken !== null) {
                return $accessToken;
            }

            $tokens = $this->tokenStore->getTokens($userId);

            if ($tokens === null) {
                throw new ProviderAuthenticationException(
                    'Moomoo authorization is unavailable. Reauthorization is required.'
                );
            }

            $refreshedTokens = $this->refreshAccessToken($userId);

            $accessToken = $refreshedTokens['access_token'] ?? null;

            if (!is_string($accessToken) || $accessToken === '') {
                throw new ProviderAuthenticationException(
                    'Moomoo access token refresh did not produce a valid token.'
                );
            }

            return $accessToken;
        });
    }

    public function refreshAccessTokenAfterUnauthorized(
        string $userId = 'default',
        ?string $rejectedAccessToken = null,
    ): string {
        return Cache::lock(
            'moomoo.oauth.refresh.' . $userId,
            30
        )->block(20, function () use (
            $userId,
            $rejectedAccessToken
        ): string {
            // Another request may already have replaced the rejected token.
            $currentToken = $this->tokenStore->getAccessToken($userId);

            if (
                $currentToken !== null
                && $rejectedAccessToken !== null
                && !hash_equals($rejectedAccessToken, $currentToken)
            ) {
                return $currentToken;
            }

            $tokens = $this->tokenStore->getTokens($userId);

            if ($tokens === null) {
                throw new ProviderAuthenticationException(
                    'Moomoo authorization is unavailable. Reauthorization is required.'
                );
            }

            $refreshedTokens = $this->refreshAccessToken($userId);

            $accessToken = $refreshedTokens['access_token'] ?? null;

            if (!is_string($accessToken) || $accessToken === '') {
                throw new ProviderAuthenticationException(
                    'Moomoo access token refresh did not produce a valid token.'
                );
            }

            return $accessToken;
        });
    }
    
    public function refreshAccessToken(string $userId = 'default'): array
    {
        $tokens = $this->tokenStore->getTokens($userId);
        $refreshToken = $tokens['refresh_token'] ?? null;

        if (!is_string($refreshToken) || $refreshToken === '') {
            throw new ProviderAuthenticationException(
                'Moomoo reauthorization is required because no refresh token is available.'
            );
        }

        $clientId = $this->tokenStore->getClientId();
        if (!is_string($clientId) || $clientId === '') {
            throw new ProviderAuthenticationException(
                'Moomoo OAuth client ID is not configured locally.'
            );
        }

        $response = Http::acceptJson()
            ->asForm()
            ->connectTimeout((int) config('services.moomoo.connect_timeout', 5))
            ->timeout((int) config('services.moomoo.timeout', 15))
            ->post((string) config(
                'services.moomoo.token_url',
                'https://webapi.moomoo.com/oauth2/token',
            ), [
                'grant_type' => 'refresh_token',
                'refresh_token' => $refreshToken,
                'client_id' => $clientId,
            ]);

        $newTokens = $this->parseTokenResponse($response);
        $newTokens['refresh_token'] = $newTokens['refresh_token'] ?? $refreshToken;

        $this->tokenStore->storeTokens($userId, $newTokens);
        if ($userId !== 'default') {
            $this->tokenStore->storeTokens('default', $newTokens);
        }

        return $newTokens;
    }

    public function getStatus(string $userId = 'default'): array
    {
        $tokens = $this->tokenStore->getTokens($userId);
        $clientId = $this->tokenStore->getClientId();
        $redirectUri = config('services.moomoo.redirect_uri');

        $configured = is_string($clientId)
            && $clientId !== ''
            && is_string($redirectUri)
            && $redirectUri !== '';

        return [
            'configured' => $configured,
            'authorized' => $tokens !== null
                && is_string($tokens['access_token'] ?? null)
                && $tokens['access_token'] !== '',
            'access_token_valid' => $this->tokenStore->hasUsableAccessToken($userId),
            'refresh_available' => is_string($tokens['refresh_token'] ?? null)
                && $tokens['refresh_token'] !== '',
            'scope' => 'quote:read',
            'callback_status' => $this->tokenStore->getCallbackStatus(),
        ];
    }

    private function parseTokenResponse(Response $response): array
    {
        if ($response->status() === 400 || $response->status() === 401) {
            throw new ProviderAuthenticationException(
                'Moomoo rejected the OAuth authorization or refresh request.',
                $response->status(),
            );
        }

        if ($response->status() === 429) {
            throw new \App\Services\MarketData\Exceptions\ProviderRateLimitException(
                'Moomoo OAuth rate limit reached.'
            );
        }

        if (!$response->successful()) {
            throw new ProviderAuthenticationException(
                'Moomoo token endpoint is unavailable.',
                502,
            );
        }

        $payload = $response->json();
        if (!is_array($payload)
            || !is_string($payload['access_token'] ?? null)
            || $payload['access_token'] === ''
        ) {
            throw new ProviderAuthenticationException(
                'Moomoo token response did not contain a valid access token.',
                502,
            );
        }

        $expiresIn = $payload['expires_in'] ?? null;
        $expiresAt = is_int($expiresIn)
            ? time() + $expiresIn
            : (is_string($expiresIn) && ctype_digit($expiresIn)
                ? time() + (int) $expiresIn
                : null);

        $scope = $payload['scope'] ?? 'quote:read';
        if (is_string($scope) && $scope !== ''
            && preg_match('/(?:^|\s)(trade:write|trade:read|quote:write|accid:[*])(?:\s|$)/', $scope)
        ) {
            throw new ProviderAuthenticationException(
                'Moomoo OAuth response included an unauthorized scope.',
                403,
            );
        }

        return [
            'access_token' => $payload['access_token'],
            'refresh_token' => is_string($payload['refresh_token'] ?? null)
                ? $payload['refresh_token']
                : null,
            'expires_at' => $expiresAt,
            'token_type' => is_string($payload['token_type'] ?? null)
                ? $payload['token_type']
                : null,
            'scope' => is_string($scope) ? $scope : 'quote:read',
        ];
    }
}
