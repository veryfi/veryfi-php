<?php
namespace veryfi\client;

use InvalidArgumentException;

trait BearerRouteGuard
{
    /**
     * Routes that reject client-scoped (`vrfk_`) Bearer keys, as "<METHOD> <path template>" with
     * path params like `{id}` and no trailing slash. The value is the reason given in the error;
     * an empty string uses the default (username + API key auth only).
     */
    public const BEARER_BLOCKED_ROUTES = [
        'GET /api/v1/release-notifications' => '',
        'GET /api/v8/partner/ocr-counts' => '',
        'GET /api/v8/partner/client-keys' => '',
        'POST /api/v8/partner/client-keys' => '',
        'POST /api/v8/partner/client-keys/reset' => '',
        'DELETE /api/v8/partner/client-keys/{id}' => '',
        'GET /api/v8/partner/settings/tls-certificate' => '',
        'POST /api/v8/partner/settings/tls-certificate' => '',
        'DELETE /api/v8/partner/settings/tls-certificate/{certificate_id}' => '',
        'GET /api/v8/partner/tags' => 'this endpoint only exists on API v7, which client-scoped keys cannot use',
        'DELETE /api/v8/partner/tags/{tag_id}' => 'this endpoint only exists on API v7, which client-scoped keys cannot use',
    ];

    /**
     * Version rule for client-scoped (`vrfk_`) keys: they work on partner API v8, and on other
     * versions only under these path prefixes (the v1 API-key settings routes). Anything else,
     * such as every v7 route, fails before sending.
     */
    public const BEARER_NON_V8_ALLOWED_PREFIXES = [
        '/api/v1/partner/settings/api-keys',
    ];

    /**
     * Fails before sending when a client-scoped (`vrfk_`) key calls a route that rejects Bearer keys
     * (BEARER_BLOCKED_ROUTES) or a route outside API v8 that isn't allowed by BEARER_NON_V8_ALLOWED_PREFIXES.
     *
     * @param string $http_verb Upper-case HTTP method.
     * @param string $route_path Resolved path below the API root, e.g. `/api/v8/partner/client-keys/12/`.
     * @throws InvalidArgumentException If the route rejects client-scoped keys.
     */
    private function assert_route_accepts_api_key(string $http_verb, string $route_path): void
    {
        if (!str_starts_with($this->api_key, 'vrfk_')) {
            return;
        }
        $route_path = rtrim($route_path, '/');
        foreach (self::BEARER_BLOCKED_ROUTES as $route => $reason) {
            [$method, $template] = explode(' ', $route, 2);
            $pattern = '#^' . preg_replace('#\\\\\{[^/]+?\\\\\}#', '[^/]+', preg_quote($template, '#')) . '$#';
            if ($method === $http_verb && preg_match($pattern, $route_path)) {
                $reason = $reason ?: 'this endpoint only accepts username + API key auth';
                throw new InvalidArgumentException(
                    "Client-scoped (vrfk_) API keys can't call $http_verb $route_path; $reason."
                );
            }
        }
        if (str_starts_with($route_path, '/api/v8/')) {
            return;
        }
        foreach (self::BEARER_NON_V8_ALLOWED_PREFIXES as $prefix) {
            if ($route_path === $prefix || str_starts_with($route_path, "$prefix/")) {
                return;
            }
        }
        throw new InvalidArgumentException(
            "Client-scoped (vrfk_) API keys can't call $http_verb $route_path; they only work with API v8 "
            . "(plus the v1 API-key settings routes)."
        );
    }
}
