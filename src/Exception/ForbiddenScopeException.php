<?php

declare(strict_types=1);

namespace Despacho\Exception;

/**
 * API error `forbidden_scope` (HTTP 403): Chave sem permissão para esta operação.
 */
final class ForbiddenScopeException extends ApiException
{
    public const ERROR_CODE = 'forbidden_scope';
}
