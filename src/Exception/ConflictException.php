<?php

declare(strict_types=1);

namespace Despacho\Exception;

/**
 * API error `conflict` (HTTP 409): Conflito.
 */
final class ConflictException extends ApiException
{
    public const ERROR_CODE = 'conflict';
}
