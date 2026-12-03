<?php

declare(strict_types=1);

namespace Despacho\Exception;

/**
 * The request never produced an HTTP response (DNS failure, connection refused, timeout, TLS error...).
 * Thrown by HTTP clients; the SDK retries it before letting it reach the caller.
 * getCode() carries the transport error number (the cURL errno for the default client).
 */
class NetworkException extends DespachoException
{
}
