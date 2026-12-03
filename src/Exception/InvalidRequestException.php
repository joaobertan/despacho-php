<?php

declare(strict_types=1);

namespace Despacho\Exception;

/**
 * API error `invalid_request` (HTTP 400): Requisição inválida.
 */
final class InvalidRequestException extends ApiException
{
    public const ERROR_CODE = 'invalid_request';
}
