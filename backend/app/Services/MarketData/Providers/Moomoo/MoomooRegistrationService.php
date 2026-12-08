<?php

namespace App\Services\MarketData\Providers\Moomoo;

use App\Services\MarketData\Exceptions\ProviderAuthenticationException;
use App\Services\MarketData\Exceptions\ProviderRateLimitException;
use App\Services\MarketData\Exceptions\ProviderUnavailableException;
use Illuminate\Support\Facades\Http;

class MoomooRegistrationService
{
    public function __construct(
        private readonly MoomooTokenStore $tokenStore,
    ) {
    }

    public function register(): array
    {
        $existing = $this->tokenStore->getRegistration();
        if (is_array($existing)
            && is_string($existing['client_id'] ?? null)
            && $existing['client_id'] !== ''
        ) {
            throw new ProviderAuthenticationException(
                'Moomoo OAuth client is already registered locally.'
            );
        }

        $redirectUri = config('services.moomoo.redirect_uri');
        if (!is_string($redirectUri) || $redirectUri === '') {
            throw new ProviderAuthenticationException(
                'Moomoo OAuth callback URI is not configured locally.'
            );
        }

        $response = Http::acceptJson()
            ->asJson()
            ->connectTimeout((int) config('services.moomoo.connect_timeout', 5))
            ->timeout((int) config('services.moomoo.timeout', 15))
            ->post((string) config(
                'services.moomoo.registration_url',
                'https://webapi.moomoo.com/oauth2/register',
            ), [
                'redirect_uris' => [$redirectUri],
                'token_endpoint_auth_method' => 'none',
                'grant_types' => ['authorization_code', 'refresh_token'],
                'response_types' => ['code'],
                'client_name' => 'MarketSense AI',
            ]);

        if ($response->status() === 429) {
            throw new ProviderRateLimitException(
                'Moomoo OAuth registration rate limit reached.'
            );
        }

        if (!$response->successful()) {
            throw new ProviderUnavailableException(
                'Moomoo OAuth client registration failed.'
            );
        }

        $payload = $response->json();
        if (!is_array($payload)
            || !is_string($payload['client_id'] ?? null)
            || $payload['client_id'] === ''
        ) {
            throw new ProviderUnavailableException(
                'Moomoo OAuth registration returned an invalid response.'
            );
        }

        $this->tokenStore->storeRegistration([
            'client_id' => $payload['client_id'],
            'registration_access_token' => is_string($payload['registration_access_token'] ?? null)
                ? $payload['registration_access_token']
                : null,
            'registration_client_uri' => is_string($payload['registration_client_uri'] ?? null)
                ? $payload['registration_client_uri']
                : null,
            'client_name' => $payload['client_name'] ?? null,
            'redirect_uris' => $payload['redirect_uris'] ?? null,
            'grant_types' => $payload['grant_types'] ?? null,
            'response_types' => $payload['response_types'] ?? null,
            'token_endpoint_auth_method' => $payload['token_endpoint_auth_method'] ?? null,
            'scope' => $payload['scope'] ?? null,
            'pkce_required' => $payload['pkce_required'] ?? null,
        ]);

        return [
            'registered' => true,
            'pkce_required' => $payload['pkce_required'] ?? true,
            'redirect_uri' => $redirectUri,
        ];
    }
}
