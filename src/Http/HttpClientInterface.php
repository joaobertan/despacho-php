<?php

declare(strict_types=1);

namespace Despacho\Http;

use Despacho\Exception\NetworkException;

/**
 * Transport used by the SDK. The default implementation is CurlHttpClient; pass another one in
 * the `http_client` option of \Despacho\Despacho to swap it (tests, PSR-18 adapters, proxies...).
 *
 * Implementations perform exactly ONE attempt: no retries and no redirects — the SDK handles
 * retries itself. Any HTTP status (including 4xx/5xx) is returned as a Response, never thrown.
 */
interface HttpClientInterface
{
    /**
     * @param string                $method  HTTP method in upper case
     * @param string                $url     absolute URL, query string included
     * @param array<string, string> $headers header name => value
     * @param string|null           $body    raw request body, or null for none
     * @param float                 $timeout total timeout for the attempt, in seconds
     *
     * @throws NetworkException when no HTTP response was obtained (connection error, timeout...)
     */
    public function send(string $method, string $url, array $headers, ?string $body, float $timeout): Response;
}
