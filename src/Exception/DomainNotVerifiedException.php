<?php

declare(strict_types=1);

namespace Despacho\Exception;

/**
 * API error `domain_not_verified` (HTTP 403): Domínio não verificado.
 */
final class DomainNotVerifiedException extends ApiException
{
    public const ERROR_CODE = 'domain_not_verified';
}
