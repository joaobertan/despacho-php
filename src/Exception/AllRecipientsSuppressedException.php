<?php

declare(strict_types=1);

namespace Despacho\Exception;

/**
 * API error `all_recipients_suppressed` (HTTP 422): Todos os destinatários estão suprimidos.
 */
final class AllRecipientsSuppressedException extends ApiException
{
    public const ERROR_CODE = 'all_recipients_suppressed';
}
