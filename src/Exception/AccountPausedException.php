<?php

declare(strict_types=1);

namespace Despacho\Exception;

/**
 * API error `account_paused` (HTTP 403): Conta pausada.
 */
final class AccountPausedException extends ApiException
{
    public const ERROR_CODE = 'account_paused';
}
