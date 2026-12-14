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
    ];

    /**
     * Fails before sending when a client-scoped (`vrfk_`) key calls a route that rejects Bearer keys.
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
    }
}
