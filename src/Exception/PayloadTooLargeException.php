<?php

declare(strict_types=1);

namespace Despacho\Exception;

/**
 * API error `payload_too_large` (HTTP 413): Mensagem grande demais.
 */
final class PayloadTooLargeException extends ApiException
{
    public const ERROR_CODE = 'payload_too_large';
}
