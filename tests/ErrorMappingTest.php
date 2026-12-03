<?php

declare(strict_types=1);

namespace Despacho\Tests;

use Despacho\Exception\AccountPausedException;
use Despacho\Exception\AllRecipientsSuppressedException;
use Despacho\Exception\ApiException;
use Despacho\Exception\ConflictException;
use Despacho\Exception\DailyLimitReachedException;
use Despacho\Exception\DespachoException;
use Despacho\Exception\DomainNotVerifiedException;
use Despacho\Exception\ForbiddenScopeException;
use Despacho\Exception\IdempotencyConflictException;
use Despacho\Exception\InternalErrorException;
use Despacho\Exception\InvalidRequestException;
use Despacho\Exception\NotFoundException;
use Despacho\Exception\PayloadTooLargeException;
use Despacho\Exception\PlanRequiredException;
use Despacho\Exception\QuotaExceededException;
use Despacho\Exception\RateLimitedException;
use Despacho\Exception\SpendLimitReachedException;
use Despacho\Exception\UnauthorizedException;
use Despacho\Http\Response;
use PHPUnit\Framework\Attributes\DataProvider;

final class ErrorMappingTest extends TestCase
{
    /**
     * The whole catalogue of packages/core/src/errors.ts.
     *
     * @return iterable<string, array{string, int, class-string<ApiException>}>
     */
    public static function catalogue(): iterable
    {
        yield 'invalid_request' => ['invalid_request', 400, InvalidRequestException::class];
        yield 'unauthorized' => ['unauthorized', 401, UnauthorizedException::class];
        yield 'forbidden_scope' => ['forbidden_scope', 403, ForbiddenScopeException::class];
        yield 'domain_not_verified' => ['domain_not_verified', 403, DomainNotVerifiedException::class];
        yield 'account_paused' => ['account_paused', 403, AccountPausedException::class];
        yield 'plan_required' => ['plan_required', 403, PlanRequiredException::class];
        yield 'not_found' => ['not_found', 404, NotFoundException::class];
        yield 'idempotency_conflict' => ['idempotency_conflict', 409, IdempotencyConflictException::class];
        yield 'conflict' => ['conflict', 409, ConflictException::class];
        yield 'payload_too_large' => ['payload_too_large', 413, PayloadTooLargeException::class];
        yield 'all_recipients_suppressed' => ['all_recipients_suppressed', 422, AllRecipientsSuppressedException::class];
        yield 'rate_limited' => ['rate_limited', 429, RateLimitedException::class];
        yield 'daily_limit_reached' => ['daily_limit_reached', 429, DailyLimitReachedException::class];
        yield 'quota_exceeded' => ['quota_exceeded', 429, QuotaExceededException::class];
        yield 'spend_limit_reached' => ['spend_limit_reached', 429, SpendLimitReachedException::class];
        yield 'internal_error' => ['internal_error', 500, InternalErrorException::class];
    }

    /**
     * @param class-string<ApiException> $class
     */
    #[DataProvider('catalogue')]
    public function testEachCodeMapsToItsOwnException(string $code, int $status, string $class): void
    {
        $body = self::errorBody($code, $status, 'O domínio zarpa.app ainda não foi verificado.') + ['details' => ['campo' => 'from']];
        $this->http->pushJson($status, $body, ['X-Request-Id' => 'req_header']);

        try {
            $this->despacho(['max_retries' => 0])->emails->send(self::sendParams());
            self::fail('Expected ' . $class);
        } catch (ApiException $e) {
            self::assertSame($class, $e::class);
            self::assertInstanceOf(DespachoException::class, $e);
            self::assertSame($code, $e->getErrorCode());
            self::assertSame($code, $class::ERROR_CODE);
            self::assertSame($status, $e->getStatus());
            self::assertSame('O domínio zarpa.app ainda não foi verificado.', $e->getMessage());
            self::assertSame('req_01TEST', $e->getRequestId());
            self::assertSame(['campo' => 'from'], $e->getDetails());
            self::assertSame('https://despacho.dev.br/docs/erros/' . $code, $e->getType());
            self::assertNull($e->getRetryAfter());
        }
    }

    public function testCodeMapCoversExactlyTheCatalogue(): void
    {
        $codes = array_map(static fn (array $row): string => $row[0], iterator_to_array(self::catalogue(), false));

        self::assertSame($codes, array_keys(ApiException::CODE_MAP));
    }

    public function testRetryAfterHeaderIsExposed(): void
    {
        $this->http->pushJson(429, self::errorBody('daily_limit_reached', 429), ['Retry-After' => '3600']);

        try {
            $this->despacho()->emails->send(self::sendParams());
            self::fail('Expected DailyLimitReachedException');
        } catch (DailyLimitReachedException $e) {
            self::assertSame(3600, $e->getRetryAfter());
        }
    }

    public function testUnknownCodeFallsBackToTheGenericException(): void
    {
        $this->http->pushJson(418, self::errorBody('codigo_do_futuro', 418, 'Erro novo.'));

        try {
            $this->despacho()->domains->list();
            self::fail('Expected ApiException');
        } catch (ApiException $e) {
            self::assertSame(ApiException::class, $e::class);
            self::assertSame('codigo_do_futuro', $e->getErrorCode());
            self::assertSame(418, $e->getStatus());
            self::assertSame('Erro novo.', $e->getMessage());
        }
    }

    public function testNonJsonErrorBodyFallsBackToTheGenericException(): void
    {
        $this->http->push(new Response(502, ['X-Request-Id' => 'req_proxy'], '<html>Bad Gateway</html>'));

        try {
            $this->despacho(['max_retries' => 0])->domains->list();
            self::fail('Expected ApiException');
        } catch (ApiException $e) {
            self::assertSame(ApiException::class, $e::class);
            self::assertSame(ApiException::UNKNOWN_CODE, $e->getErrorCode());
            self::assertSame(502, $e->getStatus());
            self::assertSame('req_proxy', $e->getRequestId());
            self::assertNull($e->getDetails());
        }
    }

    public function testInvalidJsonOnSuccessIsReportedAsAnError(): void
    {
        $this->http->push(new Response(200, [], 'not json'));

        try {
            $this->despacho()->domains->list();
            self::fail('Expected ApiException');
        } catch (ApiException $e) {
            self::assertSame(ApiException::INVALID_RESPONSE_CODE, $e->getErrorCode());
        }
    }
}
