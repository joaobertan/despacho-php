<?php

declare(strict_types=1);

namespace Despacho\Tests;

use Despacho\Despacho;
use Despacho\Exception\InvalidRequestException;

final class EmailsTest extends TestCase
{
    public function testSendPostsJsonAndReturnsTheDecodedResponse(): void
    {
        $this->http->pushJson(202, ['id' => 'msg_01JD', 'status' => 'queued', 'suppressed' => []]);

        $result = $this->despacho()->emails->send(self::sendParams() + ['tags' => ['tipo' => 'otp'], 'priority' => 'high']);

        self::assertSame(['id' => 'msg_01JD', 'status' => 'queued', 'suppressed' => []], $result);
        self::assertCount(1, $this->http->requests);

        $request = $this->http->requests[0];
        self::assertSame('POST', $request['method']);
        self::assertSame(Despacho::DEFAULT_BASE_URL . '/emails', $request['url']);
        self::assertSame('https://api.despacho.dev.br/v1/emails', $request['url']);
        self::assertSame('Bearer ' . self::API_KEY, $request['headers']['Authorization']);
        self::assertSame('application/json', $request['headers']['Content-Type']);
        self::assertStringStartsWith('despacho-php/' . Despacho::VERSION, $request['headers']['User-Agent']);
        self::assertSame(
            self::sendParams() + ['tags' => ['tipo' => 'otp'], 'priority' => 'high'],
            json_decode((string) $request['body'], true),
        );
        // Sent as readable UTF-8, not \u escapes.
        self::assertStringContainsString('Seu código é', (string) $request['body']);
    }

    public function testSendUsesTheIdempotencyKeyGivenByTheCaller(): void
    {
        $this->http->pushJson(202, ['id' => 'msg_1', 'status' => 'queued', 'suppressed' => []]);

        $this->despacho()->emails->send(self::sendParams(), ['idempotency_key' => 'signup-7f3a']);

        self::assertSame('signup-7f3a', $this->http->requests[0]['headers']['Idempotency-Key']);
    }

    public function testSendGeneratesADifferentIdempotencyKeyForEachCall(): void
    {
        $this->http->pushJson(202, ['id' => 'msg_1', 'status' => 'queued', 'suppressed' => []]);
        $this->http->pushJson(202, ['id' => 'msg_2', 'status' => 'queued', 'suppressed' => []]);

        $despacho = $this->despacho();
        $despacho->emails->send(self::sendParams());
        $despacho->emails->send(self::sendParams());

        $first = $this->http->requests[0]['headers']['Idempotency-Key'];
        $second = $this->http->requests[1]['headers']['Idempotency-Key'];
        self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $first);
        self::assertNotSame($first, $second);
    }

    public function testSendRejectsAnIdempotencyKeyThatCannotTravelInAHeader(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        try {
            $this->despacho()->emails->send(self::sendParams(), ['idempotency_key' => "a\r\nX-Injected: 1"]);
        } finally {
            self::assertCount(0, $this->http->requests);
        }
    }

    public function testSendEncodesEmptyMapsAsJsonObjects(): void
    {
        $this->http->pushJson(202, ['id' => 'msg_1', 'status' => 'queued', 'suppressed' => []]);

        $this->despacho()->emails->send(self::sendParams() + ['tags' => [], 'headers' => []]);

        $body = (string) $this->http->requests[0]['body'];
        self::assertStringContainsString('"tags":{}', $body);
        self::assertStringContainsString('"headers":{}', $body);
    }

    public function testSendReturnsSuppressedRecipients(): void
    {
        $this->http->pushJson(202, ['id' => 'msg_1', 'status' => 'queued', 'suppressed' => ['bloqueado@exemplo.com.br']]);

        $result = $this->despacho()->emails->send(self::sendParams());

        self::assertSame(['bloqueado@exemplo.com.br'], $result['suppressed']);
    }

    public function testGetFetchesOneEmail(): void
    {
        $this->http->pushJson(200, ['id' => 'msg_01JD', 'status' => 'delivered', 'recipients' => [], 'events' => []]);

        $email = $this->despacho()->emails->get('msg_01JD');

        self::assertSame('delivered', $email['status']);
        self::assertSame('GET', $this->http->requests[0]['method']);
        self::assertSame('https://api.despacho.dev.br/v1/emails/msg_01JD', $this->http->requests[0]['url']);
        self::assertNull($this->http->requests[0]['body']);
        self::assertArrayNotHasKey('Content-Type', $this->http->requests[0]['headers']);
        self::assertArrayNotHasKey('Idempotency-Key', $this->http->requests[0]['headers']);
    }

    public function testListSendsFiltersAsQueryString(): void
    {
        $this->http->pushJson(200, ['data' => [['id' => 'msg_1']], 'next_cursor' => 'abc']);

        $page = $this->despacho()->emails->list([
            'status' => 'bounced',
            'to' => 'joao+teste@exemplo.com.br',
            'tag' => 'tipo:otp',
            'after' => new \DateTimeImmutable('2026-12-01T00:00:00-03:00'),
            'cursor' => null,
            'limit' => 50,
        ]);

        self::assertSame('abc', $page['next_cursor']);
        self::assertSame(
            'https://api.despacho.dev.br/v1/emails?status=bounced&to=joao%2Bteste%40exemplo.com.br&tag=tipo%3Aotp&after=2026-12-01T00%3A00%3A00-03%3A00&limit=50',
            $this->http->requests[0]['url'],
        );
    }

    public function testListWithoutFiltersHasNoQueryString(): void
    {
        $this->http->pushJson(200, ['data' => [], 'next_cursor' => null]);

        $page = $this->despacho()->emails->list();

        self::assertSame(['data' => [], 'next_cursor' => null], $page);
        self::assertSame('https://api.despacho.dev.br/v1/emails', $this->http->requests[0]['url']);
    }

    public function testBaseUrlOptionOverridesTheDefault(): void
    {
        $this->http->pushJson(200, ['data' => [], 'next_cursor' => null]);

        $this->despacho(['base_url' => 'http://localhost:3000/v1/'])->emails->list();

        self::assertSame('http://localhost:3000/v1/emails', $this->http->requests[0]['url']);
    }

    public function testValidationErrorIsNotRetried(): void
    {
        $this->http->pushJson(400, self::errorBody('invalid_request', 400, 'Informe html ou text.'));

        try {
            $this->despacho()->emails->send(self::sendParams());
            self::fail('Expected InvalidRequestException');
        } catch (InvalidRequestException $e) {
            self::assertSame('Informe html ou text.', $e->getMessage());
        }

        self::assertCount(1, $this->http->requests);
        self::assertSame([], $this->sleeps);
    }

    public function testEmptyApiKeyIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Despacho('  ');
    }

    public function testInvalidBaseUrlIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Despacho(self::API_KEY, ['base_url' => 'api.despacho.dev.br']);
    }
}
