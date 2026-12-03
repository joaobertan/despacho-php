<?php

declare(strict_types=1);

namespace Despacho\Exception;

/**
 * API error `not_found` (HTTP 404): Recurso não encontrado.
 */
final class NotFoundException extends ApiException
{
    public const ERROR_CODE = 'not_found';
}
