<?php

declare(strict_types=1);

namespace Despacho\Http;

/**
 * A raw HTTP response as returned by an HttpClientInterface implementation.
 */
final class Response
{
    /** @var array<string, string> header name in lower case => value */
    public readonly array $headers;

    /**
     * @param array<string, string> $headers names are matched case-insensitively
     */
    public function __construct(
        public readonly int $status,
        array $headers = [],
        public readonly string $body = '',
    ) {
        $normalized = [];
        foreach ($headers as $name => $value) {
            $normalized[strtolower((string) $name)] = (string) $value;
        }
        $this->headers = $normalized;
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }
}
