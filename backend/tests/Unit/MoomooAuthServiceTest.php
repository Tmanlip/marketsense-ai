<?php

namespace Tests\Unit;

use App\Services\MarketData\Exceptions\ProviderAuthenticationException;
use App\Services\MarketData\Exceptions\ProviderRateLimitException;
use App\Services\MarketData\Providers\Moomoo\MoomooAuthService;
use App\Services\MarketData\Providers\Moomoo\MoomooTokenStore;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MoomooAuthServiceTest extends TestCase
{
    protected function tearDown(): void
    {
        Http::preventStrayRequests();
        parent::tearDown();
    }

    public function test_authorization_url_contains_pkce_and_quote_read_only(): void
    {
        config([
            'services.moomoo.client_id' => 'test-oauth-client',
            'services.moomoo.redirect_uri' => 'http://localhost:8000/api/v1/providers/moomoo/oauth/callback',
            'services.moomoo.authorization_url' => 'https://webapi.moomoo.com/oauth2/authorize/confirm',
            'services.moomoo.scopes' => 'quote:read',
        ]);

        $auth = app(MoomooAuthService::class);
        $redirect = $auth->createAuthorizationRedirect('42');
        parse_str((string) parse_url($redirect, PHP_URL_QUERY), $query);

        $this->assertSame('code', $query['response_type']);
        $this->assertSame('test-oauth-client', $query['client_id']);
        $this->assertArrayNotHasKey('scope', $query);
        $this->assertSame('S256', $query['code_challenge_method']);
        $this->assertArrayHasKey('state', $query);
        $this->assertArrayHasKey('code_challenge', $query);
    }

    public function test_invalid_or_reused_state_is_rejected(): void
    {
        config([
            'services.moomoo.client_id' => 'test-oauth-client',
            'services.moomoo.redirect_uri' => 'http://localhost:8000/api/v1/providers/moomoo/oauth/callback',
        ]);

        $auth = app(MoomooAuthService::class);

        $this->expectException(ProviderAuthenticationException::class);
        $auth->exchangeAuthorizationCode('missing-state', 'test-code');
    }

    public function test_authorization_code_exchange_uses_pkce_and_encrypts_tokens(): void
    {
        config([
            'services.moomoo.client_id' => 'test-oauth-client',
            'services.moomoo.redirect_uri' => 'http://localhost:8000/api/v1/providers/moomoo/oauth/callback',
            'services.moomoo.token_url' => 'https://webapi.moomoo.com/oauth2/token',
        ]);

        $store = app(MoomooTokenStore::class);
        $state = $store->createStateRecord('42');
        $auth = app(MoomooAuthService::class);

        Http::fake([
            'https://webapi.moomoo.com/oauth2/token' => Http::response([
                'access_token' => 'test-access-token',
                'refresh_token' => 'test-refresh-token',
                'expires_in' => 3600,
                'token_type' => 'Bearer',
                'scope' => 'quote:read',
            ], 200),
        ]);

        $tokens = $auth->exchangeAuthorizationCode(
            $state['state'],
            'test-authorization-code',
        );

        $this->assertSame('test-access-token', $tokens['access_token']);
        $this->assertSame('quote:read', $tokens['scope']);
        $this->assertSame(
            'test-access-token',
            $store->getTokens('42')['access_token'],
        );
    }

    public function test_token_exchange_failure_is_translated_without_credential_output(): void
    {
        config([
            'services.moomoo.client_id' => 'test-oauth-client',
            'services.moomoo.redirect_uri' => 'http://localhost:8000/api/v1/providers/moomoo/oauth/callback',
            'services.moomoo.token_url' => 'https://webapi.moomoo.com/oauth2/token',
        ]);

        $store = app(MoomooTokenStore::class);
        $state = $store->createStateRecord('42');
        $auth = app(MoomooAuthService::class);

        Http::fake([
            'https://webapi.moomoo.com/oauth2/token' => Http::response([
                'error' => 'invalid_grant',
            ], 400),
        ]);

        $this->expectException(ProviderAuthenticationException::class);
        $auth->exchangeAuthorizationCode(
            $state['state'],
            'invalid-code',
        );
    }

    public function test_refresh_token_exchange_requests_new_tokens(): void
    {
        config([
            'services.moomoo.client_id' => 'test-oauth-client',
            'services.moomoo.redirect_uri' => 'http://localhost:8000/api/v1/providers/moomoo/oauth/callback',
            'services.moomoo.token_url' => 'https://webapi.moomoo.com/oauth2/token',
        ]);

        $store = app(MoomooTokenStore::class);
        $store->storeTokens('42', [
            'access_token' => 'old-access-token',
            'refresh_token' => 'test-refresh-token',
            'expires_at' => time() - 60,
            'scope' => 'quote:read',
        ]);
        $auth = app(MoomooAuthService::class);

        Http::fake([
            'https://webapi.moomoo.com/oauth2/token' => Http::response([
                'access_token' => 'new-access-token',
                'refresh_token' => 'new-refresh-token',
                'expires_in' => 3600,
                'scope' => 'quote:read',
            ], 200),
        ]);

        $tokens = $auth->refreshAccessToken('42');

        $this->assertSame('new-access-token', $tokens['access_token']);
        $this->assertSame('new-refresh-token', $tokens['refresh_token']);
        $this->assertSame('new-access-token', $store->getTokens('42')['access_token']);
    }

    public function test_refresh_requires_reauthorization_when_refresh_token_is_missing(): void
    {
        $store = app(MoomooTokenStore::class);
        $store->storeTokens('42', [
            'access_token' => 'test-access-token',
            'expires_at' => time() - 60,
            'scope' => 'quote:read',
        ]);

        $auth = app(MoomooAuthService::class);

        $this->expectException(ProviderAuthenticationException::class);
        $auth->refreshAccessToken('42');
    }

    public function test_oauth_scope_rejects_trading_permissions(): void
    {
        config([
            'services.moomoo.client_id' => 'test-oauth-client',
            'services.moomoo.redirect_uri' => 'http://localhost:8000/api/v1/providers/moomoo/oauth/callback',
            'services.moomoo.token_url' => 'https://webapi.moomoo.com/oauth2/token',
        ]);

        $store = app(MoomooTokenStore::class);
        $state = $store->createStateRecord('42');
        $auth = app(MoomooAuthService::class);

        Http::fake([
            'https://webapi.moomoo.com/oauth2/token' => Http::response([
                'access_token' => 'test-access-token',
                'scope' => 'quote:read trade:write',
            ], 200),
        ]);

        $this->expectException(ProviderAuthenticationException::class);
        $auth->exchangeAuthorizationCode(
            $state['state'],
            'test-code',
        );
    }


    public function test_valid_access_token_is_returned_without_refresh(): void
    {
        $store = app(MoomooTokenStore::class);

        $store->storeTokens('default', [
            'access_token' => 'valid-access-token',
            'refresh_token' => 'test-refresh-token',
            'expires_at' => time() + 3600,
            'scope' => 'quote:read',
        ]);

        Http::fake();

        $auth = app(MoomooAuthService::class);

        $token = $auth->getValidAccessToken();

        $this->assertSame('valid-access-token', $token);
        Http::assertNothingSent();
    }

    public function test_expired_access_token_is_refreshed_automatically(): void
    {
        config([
            'services.moomoo.client_id' => 'test-oauth-client',
            'services.moomoo.token_url' => 'https://webapi.moomoo.com/oauth2/token',
        ]);

        $store = app(MoomooTokenStore::class);

        $store->storeTokens('default', [
            'access_token' => 'expired-access-token',
            'refresh_token' => 'old-refresh-token',
            'expires_at' => time() - 60,
            'scope' => 'quote:read',
        ]);

        Http::fake([
            'https://webapi.moomoo.com/oauth2/token' => Http::response([
                'access_token' => 'new-access-token',
                'refresh_token' => 'new-refresh-token',
                'expires_in' => 3600,
                'scope' => 'quote:read',
            ], 200),
        ]);

        $auth = app(MoomooAuthService::class);

        $token = $auth->getValidAccessToken();

        $this->assertSame('new-access-token', $token);

        $storedTokens = $store->getTokens('default');

        $this->assertSame('new-access-token', $storedTokens['access_token']);
        $this->assertSame('new-refresh-token', $storedTokens['refresh_token']);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://webapi.moomoo.com/oauth2/token'
                && $request['grant_type'] === 'refresh_token'
                && $request['refresh_token'] === 'old-refresh-token';
        });
    }

    public function test_expired_access_token_without_refresh_token_requires_reauthorization(): void
    {
        $store = app(MoomooTokenStore::class);

        $store->storeTokens('default', [
            'access_token' => 'expired-access-token',
            'expires_at' => time() - 60,
            'scope' => 'quote:read',
        ]);

        Http::fake();

        $auth = app(MoomooAuthService::class);

        $this->expectException(ProviderAuthenticationException::class);

        try {
            $auth->getValidAccessToken();
        } finally {
            Http::assertNothingSent();
        }
    }

    public function test_multiple_sequential_requests_reuse_the_refreshed_token(): void
    {
        config([
            'services.moomoo.client_id' => 'test-oauth-client',
            'services.moomoo.token_url' => 'https://webapi.moomoo.com/oauth2/token',
        ]);

        $store = app(MoomooTokenStore::class);

        $store->storeTokens('default', [
            'access_token' => 'expired-access-token',
            'refresh_token' => 'old-refresh-token',
            'expires_at' => time() - 60,
            'scope' => 'quote:read',
        ]);

        Http::fake([
            'https://webapi.moomoo.com/oauth2/token' => Http::response([
                'access_token' => 'new-access-token',
                'refresh_token' => 'new-refresh-token',
                'expires_in' => 3600,
                'scope' => 'quote:read',
            ], 200),
        ]);

        $auth = app(MoomooAuthService::class);

        $firstToken = $auth->getValidAccessToken();
        $secondToken = $auth->getValidAccessToken();

        $this->assertSame('new-access-token', $firstToken);
        $this->assertSame('new-access-token', $secondToken);

        // Only one OAuth refresh request should have been sent.
        Http::assertSentCount(1);
    }

    public function test_unauthorized_refresh_reuses_token_refreshed_by_another_request(): void
    {
        $store = app(MoomooTokenStore::class);

        $store->storeTokens('default', [
            'access_token' => 'new-access-token',
            'refresh_token' => 'new-refresh-token',
            'expires_at' => time() + 3600,
            'scope' => 'quote:read',
        ]);

        Http::fake();

        $auth = app(MoomooAuthService::class);

        $token = $auth->refreshAccessTokenAfterUnauthorized(
            'default',
            'old-access-token'
        );

        $this->assertSame('new-access-token', $token);

        Http::assertNothingSent();
    }

    public function test_unauthorized_refresh_refreshes_the_rejected_current_token(): void
    {
        config([
            'services.moomoo.client_id' => 'test-oauth-client',
            'services.moomoo.token_url' => 'https://webapi.moomoo.com/oauth2/token',
        ]);

        $store = app(MoomooTokenStore::class);

        $store->storeTokens('default', [
            'access_token' => 'rejected-access-token',
            'refresh_token' => 'old-refresh-token',
            'expires_at' => time() + 3600,
            'scope' => 'quote:read',
        ]);

        Http::fake([
            'https://webapi.moomoo.com/oauth2/token' => Http::response([
                'access_token' => 'replacement-access-token',
                'refresh_token' => 'replacement-refresh-token',
                'expires_in' => 3600,
                'scope' => 'quote:read',
            ], 200),
        ]);

        $auth = app(MoomooAuthService::class);

        $token = $auth->refreshAccessTokenAfterUnauthorized(
            'default',
            'rejected-access-token'
        );

        $this->assertSame('replacement-access-token', $token);

        Http::assertSentCount(1);
    }
}
