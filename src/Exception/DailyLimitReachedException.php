<?php

declare(strict_types=1);

namespace Despacho\Exception;

/**
 * API error `daily_limit_reached` (HTTP 429): Limite diário atingido.
 */
final class DailyLimitReachedException extends ApiException
{
    public const ERROR_CODE = 'daily_limit_reached';
}
