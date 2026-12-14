<?php
namespace veryfi\client;
trait GetHeaders
{
    /**
     * Prepares the headers needed for a request.
     * @return array Associative array with headers.
     */
    private function get_headers(): array
    {
        return array(
            'User-Agent' => 'php veryfi-php/1.2.0',
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
            'Client-ID' => $this->client_id,
            'Authorization' => $this->authorization_header(),
            'X-Veryfi-Request-Timestamp' => '',
            'X-Veryfi-Request-Signature' => ''
        );
    }

    /**
     * Builds the Authorization header value. Client-scoped keys (prefixed with "vrfk_") are sent
     * as `Bearer <key>` and need no username; all other keys use the legacy
     * `apikey <username>:<key>` format.
     * @return string Authorization header value.
     */
    private function authorization_header(): string
    {
        if (str_starts_with($this->api_key, 'vrfk_')) {
            return "Bearer $this->api_key";
        }
        return "apikey $this->username:$this->api_key";
    }
}
