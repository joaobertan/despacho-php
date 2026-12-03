<?php

declare(strict_types=1);

namespace Despacho\Exception;

/**
 * API error `spend_limit_reached` (HTTP 429): Limite de gasto atingido.
 */
final class SpendLimitReachedException extends ApiException
{
    public const ERROR_CODE = 'spend_limit_reached';
}
