<?php

declare(strict_types=1);

namespace Despacho\Exception;

/**
 * API error `quota_exceeded` (HTTP 429): Cota mensal esgotada.
 */
final class QuotaExceededException extends ApiException
{
    public const ERROR_CODE = 'quota_exceeded';
}
