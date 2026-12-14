<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use veryfi\Client;

/**
 * Verifies Authorization header selection: legacy `apikey` vs client-scoped (`vrfk_`) Bearer keys.
 */
class ClientAuthTest extends TestCase
{
    private function headers_of(Client $client): array
    {
        $property = new ReflectionProperty(Client::class, 'headers');
        return $property->getValue($client);
    }

    private function authorization_header(string $username, string $api_key): string
    {
        return $this->headers_of(new Client('cid', 'secret', $username, $api_key))['Authorization'];
    }

    public function test_legacy_key_uses_apikey_header(): void
    {
        $this->assertSame('apikey user:legacykey', $this->authorization_header('user', 'legacykey'));
    }

    public function test_client_scoped_key_uses_bearer_header_without_username(): void
    {
        $this->assertSame('Bearer vrfk_abc123', $this->authorization_header('', 'vrfk_abc123'));
    }

    public function test_client_scoped_key_ignores_username(): void
    {
        $this->assertSame('Bearer vrfk_xyz', $this->authorization_header('user', 'vrfk_xyz'));
    }

    public function test_client_scoped_key_needs_no_username_argument(): void
    {
        $client = new Client(client_id: 'cid', client_secret: 'secret', api_key: 'vrfk_named');
        $this->assertSame('Bearer vrfk_named', $this->headers_of($client)['Authorization']);
    }

    public function test_vrfk_must_be_an_exact_prefix(): void
    {
        $this->assertSame('apikey user:xvrfk_abc', $this->authorization_header('user', 'xvrfk_abc'));
        $this->assertSame('apikey user:VRFK_abc', $this->authorization_header('user', 'VRFK_abc'));
        $this->assertSame('apikey user:key_vrfk_abc', $this->authorization_header('user', 'key_vrfk_abc'));
        $this->assertSame('apikey user:vrfk', $this->authorization_header('user', 'vrfk'));
    }

    public function test_client_scoped_key_still_sends_client_id_and_signature(): void
    {
        $client = $this->getMockBuilder(Client::class)
            ->onlyMethods(['exec_curl'])
            ->setConstructorArgs(['cid', 'secret', '', 'vrfk_abc123'])
            ->getMock();
        $client->expects($this->once())
            ->method('exec_curl')
            ->willReturn('{}');

        $client->get_documents();

        $headers = $this->headers_of($client);
        $this->assertSame('cid', $headers['Client-ID']);
        $this->assertSame('Bearer vrfk_abc123', $headers['Authorization']);
        $this->assertNotSame('', $headers['X-Veryfi-Request-Timestamp']);
        $expected = base64_encode(hash_hmac(
            'sha256',
            'timestamp:' . $headers['X-Veryfi-Request-Timestamp'],
            'secret',
            true
        ));
        $this->assertSame($expected, $headers['X-Veryfi-Request-Signature']);
    }

    public function test_client_scoped_key_rejects_non_v8_api_version(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Client-scoped (vrfk_) API keys only work with API v8');
        new Client('cid', 'secret', '', 'vrfk_abc123', 'https://api.veryfi.com/api/', 'v7');
    }

    public function test_client_scoped_key_accepts_explicit_v8(): void
    {
        $client = new Client('cid', 'secret', '', 'vrfk_abc123', 'https://api.veryfi.com/api/', 'v8');
        $this->assertSame('Bearer vrfk_abc123', $this->headers_of($client)['Authorization']);
        $this->assertSame('v8', $client->api_version);
    }

    public function test_legacy_key_still_works_with_v7(): void
    {
        $client = new Client('cid', 'secret', 'user', 'legacykey', 'https://api.veryfi.com/api/', 'v7');
        $this->assertSame('apikey user:legacykey', $this->headers_of($client)['Authorization']);
        $this->assertSame('v7', $client->api_version);
    }

    private function recording_client(string $username, string $api_key, int $expected_sends): Client
    {
        $client = $this->getMockBuilder(Client::class)
            ->onlyMethods(['exec_curl'])
            ->setConstructorArgs(['cid', 'secret', $username, $api_key])
            ->getMock();
        $client->expects($this->exactly($expected_sends))
            ->method('exec_curl')
            ->willReturn('{}');
        return $client;
    }

    public static function bearerBlockedCallProvider(): iterable
    {
        yield 'release notifications' => ['get_release_notifications', [], 'GET /api/v1/release-notifications'];
        yield 'ocr counts' => ['get_ocr_counts', [], 'GET /api/v8/partner/ocr-counts'];
        yield 'list client keys' => ['get_client_keys', [], 'GET /api/v8/partner/client-keys'];
        yield 'create client keys' => ['create_client_keys', [], 'POST /api/v8/partner/client-keys'];
        yield 'reset client keys' => ['reset_client_keys', [], 'POST /api/v8/partner/client-keys/reset'];
        yield 'delete client key' => ['delete_client_key', [12], 'DELETE /api/v8/partner/client-keys/12'];
        yield 'list tls certificates' => ['get_tls_certificates', [], 'GET /api/v8/partner/settings/tls-certificate'];
        yield 'create tls certificate' => ['create_tls_certificate', [['certificate' => 'pem']], 'POST /api/v8/partner/settings/tls-certificate'];
        yield 'delete tls certificate' => ['delete_tls_certificate', [34], 'DELETE /api/v8/partner/settings/tls-certificate/34'];
        yield 'tags (v7 only)' => ['get_tags', [], 'GET /api/v8/partner/tags'];
    }

    #[DataProvider('bearerBlockedCallProvider')]
    public function test_client_scoped_key_fails_early_on_routes_that_reject_bearer(
        string $method,
        array $arguments,
        string $route
    ): void {
        $client = $this->recording_client('', 'vrfk_abc123', 0);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("Client-scoped (vrfk_) API keys can't call $route;");
        $client->$method(...$arguments);
    }

    public function test_blocked_route_messages_explain_the_reason(): void
    {
        try {
            $this->recording_client('', 'vrfk_abc123', 0)->get_ocr_counts();
            $this->fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $e) {
            $this->assertStringEndsWith('this endpoint only accepts username + API key auth.', $e->getMessage());
        }
        try {
            $this->recording_client('', 'vrfk_abc123', 0)->get_tags();
            $this->fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('only exists on API v7', $e->getMessage());
        }
    }

    #[DataProvider('bearerBlockedCallProvider')]
    public function test_legacy_key_is_not_affected_by_bearer_route_guard(
        string $method,
        array $arguments,
        string $route
    ): void {
        $this->assertSame('{}', $this->recording_client('user', 'legacykey', 1)->$method(...$arguments));
    }

    public static function bearerAllowedCallProvider(): iterable
    {
        yield 'v1 api keys list' => ['get_api_keys', []];
        yield 'v1 api key verify' => ['verify_api_key', []];
        yield 'v1 api key rotate' => ['rotate_api_key', [5]];
        yield 'v1 api key permissions' => ['get_api_key_permissions', []];
        yield 'documents' => ['get_documents', []];
        yield 'blueprints (PLAT-9702)' => ['get_blueprints', []];
        yield 'tax lines (PLAT-9702)' => ['get_tax_lines', [1]];
        yield 'openapi schema (PLAT-9702)' => ['get_openapi_schema', []];
        yield 'document tags' => ['get_document_tags', [1]];
    }

    #[DataProvider('bearerAllowedCallProvider')]
    public function test_client_scoped_key_still_sends_allowed_routes(string $method, array $arguments): void
    {
        $this->assertSame('{}', $this->recording_client('', 'vrfk_abc123', 1)->$method(...$arguments));
    }

    public function test_client_scoped_key_fails_early_when_api_version_is_changed_to_v7(): void
    {
        $client = $this->recording_client('', 'vrfk_abc123', 0);
        $client->api_version = 'v7';
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(
            "Client-scoped (vrfk_) API keys can't call GET /api/v7/partner/documents; they only work with API v8"
        );
        $client->get_documents();
    }

    public function test_legacy_key_still_sends_when_api_version_is_changed_to_v7(): void
    {
        $client = $this->recording_client('user', 'legacykey', 1);
        $client->api_version = 'v7';
        $this->assertSame('{}', $client->get_documents());
    }

    public function test_bearer_route_guard_is_by_route_not_only_version(): void
    {
        $guard = new ReflectionMethod(Client::class, 'assert_route_accepts_api_key');
        $client = new Client('cid', 'secret', '', 'vrfk_abc123');

        // Allowed: v8 routes PLAT-9702 opens up, and the v1 API-key settings routes.
        foreach ([
            ['GET', '/api/v8/partner/blueprints/'],
            ['GET', '/api/v8/partner/bank-statements/schema/'],
            ['POST', '/api/v8/partner/parse/mcp/'],
            ['DELETE', '/api/v8/partner/documents/1/tax-lines/2/'],
            ['DELETE', '/api/v8/partner/documents/1/tags/2/'],
            ['GET', '/api/v1/partner/settings/api-keys/'],
            ['POST', '/api/v1/partner/settings/api-keys/5/rotate/'],
        ] as [$verb, $path]) {
            $guard->invoke($client, $verb, $path);
        }

        // Refused: listed routes, v7, and v1 outside the API-key settings routes.
        foreach ([
            ['DELETE', '/api/v8/partner/tags/3/'],
            ['GET', '/api/v7/partner/documents/'],
            ['GET', '/api/v1/partner/settings/api-keys-other/'],
            ['GET', '/api/v1/partner/documents/'],
        ] as [$verb, $path]) {
            try {
                $guard->invoke($client, $verb, $path);
                $this->fail("Expected $verb $path to be refused");
            } catch (InvalidArgumentException $e) {
                $this->assertStringStartsWith("Client-scoped (vrfk_) API keys can't call $verb ", $e->getMessage());
            }
        }
    }
}
