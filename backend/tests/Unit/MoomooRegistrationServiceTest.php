<?php

namespace Tests\Unit;

use App\Services\MarketData\Exceptions\ProviderAuthenticationException;
use App\Services\MarketData\Providers\Moomoo\MoomooRegistrationService;
use App\Services\MarketData\Providers\Moomoo\MoomooTokenStore;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MoomooRegistrationServiceTest extends TestCase
{
    protected function tearDown(): void
    {
        Http::preventStrayRequests();
        parent::tearDown();
    }

    public function test_it_registers_the_exact_public_client_configuration(): void
    {
        config([
            'services.moomoo.redirect_uri' => 'http://localhost:8000/api/v1/providers/moomoo/oauth/callback',
            'services.moomoo.registration_url' => 'https://webapi.moomoo.com/oauth2/register',
        ]);

        Http::fake([
            'https://webapi.moomoo.com/oauth2/register' => Http::response([
                'client_id' => 'registered-client-id',
                'client_name' => 'MarketSense AI',
                'redirect_uris' => [
                    'http://localhost:8000/api/v1/providers/moomoo/oauth/callback',
                ],
                'grant_types' => ['authorization_code', 'refresh_token'],
                'response_types' => ['code'],
                'token_endpoint_auth_method' => 'none',
                'scope' => 'quote:read',
                'pkce_required' => true,
                'registration_access_token' => 'secret-registration-token',
            ], 200),
        ]);

        $store = app(MoomooTokenStore::class);
        $service = app(MoomooRegistrationService::class);
        $result = $service->register();

        $this->assertTrue($result['registered']);
        $this->assertTrue($result['pkce_required']);
        $this->assertSame('registered-client-id', $store->getClientId());

        Http::assertSent(function ($request) {
            $payload = $request->data();

            return $request->url() === 'https://webapi.moomoo.com/oauth2/register'
                && $payload['client_name'] === 'MarketSense AI'
                && $payload['token_endpoint_auth_method'] === 'none'
                && $payload['grant_types'] === ['authorization_code', 'refresh_token']
                && $payload['response_types'] === ['code']
                && $payload['redirect_uris'] === [
                    'http://localhost:8000/api/v1/providers/moomoo/oauth/callback',
                ];
        });

        $this->assertArrayNotHasKey(
            'registration_access_token',
            $result,
        );
    }

    public function test_it_blocks_duplicate_registration(): void
    {
        config([
            'services.moomoo.redirect_uri' => 'http://localhost:8000/api/v1/providers/moomoo/oauth/callback',
        ]);

        $store = app(MoomooTokenStore::class);
        $store->storeRegistration([
            'client_id' => 'existing-client-id',
        ]);

        $this->expectException(ProviderAuthenticationException::class);
        app(MoomooRegistrationService::class)->register();
    }
}
