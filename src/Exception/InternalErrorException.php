<?php

declare(strict_types=1);

namespace Despacho\Exception;

/**
 * API error `internal_error` (HTTP 500): Erro interno.
 */
final class InternalErrorException extends ApiException
{
    public const ERROR_CODE = 'internal_error';
}
