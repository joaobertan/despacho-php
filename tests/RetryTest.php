<?php

declare(strict_types=1);

namespace Despacho\Tests;

use Despacho\Exception\ApiException;
use Despacho\Exception\InternalErrorException;
use Despacho\Exception\NetworkException;
use Despacho\Exception\NotFoundException;
use Despacho\Exception\QuotaExceededException;
use Despacho\Exception\RateLimitedException;
use Despacho\Http\Response;
use PHPUnit\Framework\Attributes\DataProvider;

final class RetryTest extends TestCase
{
    private const QUEUED = ['id' => 'msg_1', 'status' => 'queued', 'suppressed' => []];

    public function testRetriesOn429HonouringRetryAfter(): void
    {
        $this->http->pushJson(429, self::errorBody('rate_limited', 429), ['Retry-After' => '2']);
        $this->http->pushJson(202, self::QUEUED);

        $result = $this->despacho()->emails->send(self::sendParams());

        self::assertSame('msg_1', $result['id']);
        self::assertCount(2, $this->http->requests);
        self::assertSame([2.0], $this->sleeps);
    }

    public function testRetriesOn500WithExponentialBackoffAndJitter(): void
    {
        $this->http->pushJson(500, self::errorBody('internal_error', 500));
        $this->http->pushJson(503, null);
        $this->http->push(new Response(502, ['Content-Type' => 'text/html'], '<html>Bad Gateway</html>'));
        $this->http->pushJson(202, self::QUEUED);

        $result = $this->despacho()->emails->send(self::sendParams());

        self::assertSame('msg_1', $result['id']);
        self::assertCount(4, $this->http->requests);
        self::assertCount(3, $this->sleeps);
        // 50–100% of 0.5s, 1s and 2s.
        foreach ([0.5, 1.0, 2.0] as $i => $ceiling) {
            self::assertGreaterThanOrEqual($ceiling / 2, $this->sleeps[$i]);
            self::assertLessThanOrEqual($ceiling, $this->sleeps[$i]);
        }
    }

    public function testRetriesReuseTheSameIdempotencyKeyAndBody(): void
    {
        $this->http->pushJson(500, self::errorBody('internal_error', 500));
        $this->http->push(new NetworkException('Connection reset by peer', 56));
        $this->http->pushJson(429, self::errorBody('rate_limited', 429), ['Retry-After' => '1']);
        $this->http->pushJson(202, self::QUEUED);

        $this->despacho()->emails->send(self::sendParams(), ['idempotency_key' => 'signup-7f3a']);

        self::assertCount(4, $this->http->requests);
        foreach ($this->http->requests as $request) {
            self::assertSame('signup-7f3a', $request['headers']['Idempotency-Key']);
            self::assertSame($this->http->requests[0]['body'], $request['body']);
        }
    }

    public function testRetriesReuseTheGeneratedIdempotencyKey(): void
    {
        $this->http->pushJson(500, self::errorBody('internal_error', 500));
        $this->http->push(new NetworkException('Operation timed out', 28));
        $this->http->pushJson(202, self::QUEUED);

        $this->despacho()->emails->send(self::sendParams());

        self::assertCount(3, $this->http->requests);
        $key = $this->http->requests[0]['headers']['Idempotency-Key'];
        self::assertNotSame('', $key);
        self::assertSame($key, $this->http->requests[1]['headers']['Idempotency-Key']);
        self::assertSame($key, $this->http->requests[2]['headers']['Idempotency-Key']);
    }

    public function testGivesUpAfterThreeRetriesAndThrowsTheLastError(): void
    {
        for ($i = 0; $i < 4; $i++) {
            $this->http->pushJson(500, self::errorBody('internal_error', 500));
        }

        try {
            $this->despacho()->emails->send(self::sendParams());
            self::fail('Expected InternalErrorException');
        } catch (InternalErrorException $e) {
            self::assertSame(500, $e->getStatus());
        }

        self::assertCount(4, $this->http->requests);
        self::assertCount(3, $this->sleeps);
    }

    public function testNetworkErrorIsRetriedAndThenThrown(): void
    {
        for ($i = 0; $i < 4; $i++) {
            $this->http->push(new NetworkException('Could not resolve host', 6));
        }

        try {
            $this->despacho()->emails->get('msg_1');
            self::fail('Expected NetworkException');
        } catch (NetworkException $e) {
            self::assertSame('Could not resolve host', $e->getMessage());
            self::assertSame(6, $e->getCode());
        }

        self::assertCount(4, $this->http->requests);
        self::assertCount(3, $this->sleeps);
    }

    public function testMaxRetriesOptionIsHonoured(): void
    {
        $this->http->pushJson(500, self::errorBody('internal_error', 500));

        try {
            $this->despacho(['max_retries' => 0])->emails->get('msg_1');
            self::fail('Expected InternalErrorException');
        } catch (InternalErrorException) {
        }

        self::assertCount(1, $this->http->requests);
        self::assertSame([], $this->sleeps);
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function clientErrors(): iterable
    {
        yield '400' => [400, 'invalid_request'];
        yield '401' => [401, 'unauthorized'];
        yield '403' => [403, 'domain_not_verified'];
        yield '404' => [404, 'not_found'];
        yield '409' => [409, 'idempotency_conflict'];
        yield '413' => [413, 'payload_too_large'];
        yield '422' => [422, 'all_recipients_suppressed'];
    }

    #[DataProvider('clientErrors')]
    public function testDoesNotRetryOn4xx(int $status, string $code): void
    {
        $this->http->pushJson($status, self::errorBody($code, $status));

        try {
            $this->despacho()->emails->send(self::sendParams());
            self::fail('Expected ApiException');
        } catch (ApiException $e) {
            self::assertSame($status, $e->getStatus());
            self::assertSame($code, $e->getErrorCode());
        }

        self::assertCount(1, $this->http->requests);
        self::assertSame([], $this->sleeps);
    }

    public function testDoesNotRetry429WhenRetryAfterIsLongerThanMaxRetryDelay(): void
    {
        $this->http->pushJson(429, self::errorBody('rate_limited', 429), ['Retry-After' => '900']);

        try {
            $this->despacho()->emails->send(self::sendParams());
            self::fail('Expected RateLimitedException');
        } catch (RateLimitedException $e) {
            self::assertSame(900, $e->getRetryAfter());
        }

        self::assertCount(1, $this->http->requests);
        self::assertSame([], $this->sleeps);
    }

    public function testDoesNotRetryQuotaErrorsEvenThoughTheyAre429(): void
    {
        $this->http->pushJson(429, self::errorBody('quota_exceeded', 429));

        $this->expectException(QuotaExceededException::class);

        try {
            $this->despacho()->emails->send(self::sendParams());
        } finally {
            self::assertCount(1, $this->http->requests);
            self::assertSame([], $this->sleeps);
        }
    }

    public function testRetryAfterAsHttpDateIsUnderstood(): void
    {
        $this->http->pushJson(429, self::errorBody('rate_limited', 429), ['retry-after' => gmdate('D, d M Y H:i:s', time() + 5) . ' GMT']);
        $this->http->pushJson(200, ['data' => [], 'next_cursor' => null]);

        $this->despacho()->emails->list();

        self::assertCount(1, $this->sleeps);
        self::assertGreaterThanOrEqual(3.0, $this->sleeps[0]);
        self::assertLessThanOrEqual(5.0, $this->sleeps[0]);
    }

    public function testCreatingAWebhookIsNotRepeatedAfterA5xxOrANetworkError(): void
    {
        $params = ['url' => 'https://exemplo.com.br/webhooks/despacho', 'events' => ['email.bounced']];

        $this->http->pushJson(500, self::errorBody('internal_error', 500));
        try {
            $this->despacho()->webhooks->create($params);
            self::fail('Expected InternalErrorException');
        } catch (InternalErrorException) {
        }
        self::assertCount(1, $this->http->requests);

        $this->http->push(new NetworkException('Operation timed out', 28));
        try {
            $this->despacho()->webhooks->create($params);
            self::fail('Expected NetworkException');
        } catch (NetworkException) {
        }
        self::assertCount(2, $this->http->requests);
        self::assertSame([], $this->sleeps);
    }

    public function testCreatingAWebhookIsRetriedOn429(): void
    {
        $this->http->pushJson(429, self::errorBody('rate_limited', 429), ['Retry-After' => '1']);
        $this->http->pushJson(201, ['id' => 'wh_1', 'secret' => 'whsec_abc']);

        $webhook = $this->despacho()->webhooks->create(['url' => 'https://exemplo.com.br/hook', 'events' => ['email.bounced']]);

        self::assertSame('wh_1', $webhook['id']);
        self::assertSame([1.0], $this->sleeps);
    }

    public function testNotFoundOnGetIsNotRetried(): void
    {
        $this->http->pushJson(404, self::errorBody('not_found', 404, 'E-mail não encontrado.'));

        $this->expectException(NotFoundException::class);
        $this->expectExceptionMessage('E-mail não encontrado.');

        $this->despacho()->emails->get('msg_nope');
    }
}
