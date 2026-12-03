<?php

declare(strict_types=1);

namespace Despacho\Exception;

/**
 * A webhook delivery could not be verified. Respond with HTTP 400 and do not process the payload.
 */
class WebhookVerificationException extends DespachoException
{
    public const MISSING_HEADERS = 'missing_headers';
    public const TIMESTAMP_OUT_OF_TOLERANCE = 'timestamp_out_of_tolerance';
    public const SIGNATURE_MISMATCH = 'signature_mismatch';
    public const INVALID_SECRET = 'invalid_secret';
    public const INVALID_PAYLOAD = 'invalid_payload';

    public function __construct(private readonly string $reason, string $message)
    {
        parent::__construct($message);
    }

    /** One of the class constants; stable, safe to branch on or log. */
    public function getReason(): string
    {
        return $this->reason;
    }
}
