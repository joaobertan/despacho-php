<?php

declare(strict_types=1);

namespace Despacho\Exception;

/**
 * API error `rate_limited` (HTTP 429): Muitas requisições.
 */
final class RateLimitedException extends ApiException
{
    public const ERROR_CODE = 'rate_limited';
}
