<?php

declare(strict_types=1);

namespace Despacho\Exception;

/**
 * API error `idempotency_conflict` (HTTP 409): Conflito de idempotência.
 */
final class IdempotencyConflictException extends ApiException
{
    public const ERROR_CODE = 'idempotency_conflict';
}
