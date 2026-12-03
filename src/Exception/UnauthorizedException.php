<?php

declare(strict_types=1);

namespace Despacho\Exception;

/**
 * API error `unauthorized` (HTTP 401): Não autenticado.
 */
final class UnauthorizedException extends ApiException
{
    public const ERROR_CODE = 'unauthorized';
}
