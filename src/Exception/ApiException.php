<?php

declare(strict_types=1);

namespace Despacho\Exception;

use Despacho\Http\Response;

/**
 * The API answered with an error. Each code of the API error catalogue has its own subclass
 * (see CODE_MAP); this class itself is the fallback for codes this SDK version does not know
 * and for error responses that are not in the API format (e.g. a 502 from a proxy).
 *
 * The exception message is the `message` returned by the API (in Portuguese).
 */
class ApiException extends DespachoException
{
    /** @var array<string, class-string<ApiException>> */
    public const CODE_MAP = [
        'invalid_request' => InvalidRequestException::class,
        'unauthorized' => UnauthorizedException::class,
        'forbidden_scope' => ForbiddenScopeException::class,
        'domain_not_verified' => DomainNotVerifiedException::class,
        'account_paused' => AccountPausedException::class,
        'plan_required' => PlanRequiredException::class,
        'not_found' => NotFoundException::class,
        'idempotency_conflict' => IdempotencyConflictException::class,
        'conflict' => ConflictException::class,
        'payload_too_large' => PayloadTooLargeException::class,
        'all_recipients_suppressed' => AllRecipientsSuppressedException::class,
        'rate_limited' => RateLimitedException::class,
        'daily_limit_reached' => DailyLimitReachedException::class,
        'quota_exceeded' => QuotaExceededException::class,
        'spend_limit_reached' => SpendLimitReachedException::class,
        'internal_error' => InternalErrorException::class,
    ];

    /** Code used when the error response carries no `code` (not produced by the API itself). */
    public const UNKNOWN_CODE = 'unknown_error';

    /** Code used when a successful response has a body that is not valid JSON. */
    public const INVALID_RESPONSE_CODE = 'invalid_response';

    final public function __construct(
        string $message,
        private readonly string $errorCode,
        private readonly int $status,
        private readonly ?string $requestId = null,
        private readonly ?int $retryAfter = null,
        private readonly mixed $details = null,
        private readonly ?string $type = null,
    ) {
        parent::__construct($message, $status);
    }

    /** Builds the exception that matches the `code` of an error response. */
    public static function fromResponse(Response $response): self
    {
        $body = json_decode($response->body, true);
        if (!is_array($body)) {
            $body = [];
        }

        $code = isset($body['code']) && is_string($body['code']) && $body['code'] !== '' ? $body['code'] : self::UNKNOWN_CODE;
        $message = isset($body['message']) && is_string($body['message']) && $body['message'] !== ''
            ? $body['message']
            : sprintf('A API respondeu com HTTP %d.', $response->status);
        $requestId = isset($body['request_id']) && is_string($body['request_id']) ? $body['request_id'] : $response->header('x-request-id');
        $class = self::CODE_MAP[$code] ?? self::class;

        return new $class(
            $message,
            $code,
            $response->status,
            $requestId,
            self::parseRetryAfter($response->header('retry-after')),
            $body['details'] ?? null,
            isset($body['type']) && is_string($body['type']) ? $body['type'] : null,
        );
    }

    /**
     * Parses a Retry-After header (delta-seconds or HTTP-date) into seconds from now.
     */
    public static function parseRetryAfter(?string $value, ?int $now = null): ?int
    {
        if ($value === null) {
            return null;
        }
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (is_numeric($value)) {
            return max(0, (int) ceil((float) $value));
        }
        $date = strtotime($value);

        return $date === false ? null : max(0, $date - ($now ?? time()));
    }

    /** Stable error code from the API (`domain_not_verified`, `rate_limited`...). Branch on this, not on the message. */
    public function getErrorCode(): string
    {
        return $this->errorCode;
    }

    /** HTTP status of the response. */
    public function getStatus(): int
    {
        return $this->status;
    }

    /** Request id (`req_...`); send it to support when reporting a problem. */
    public function getRequestId(): ?string
    {
        return $this->requestId;
    }

    /** Seconds to wait before trying again, from the Retry-After header; null when the API sent none. */
    public function getRetryAfter(): ?int
    {
        return $this->retryAfter;
    }

    /** Extra data from the `details` field of the error (e.g. validation issues); null when absent. */
    public function getDetails(): mixed
    {
        return $this->details;
    }

    /** URL of the documentation page for this error (`type` field); null when absent. */
    public function getType(): ?string
    {
        return $this->type;
    }
}
