<?php

declare(strict_types=1);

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
}
