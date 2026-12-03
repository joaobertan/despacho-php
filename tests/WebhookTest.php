<?php

declare(strict_types=1);

namespace Despacho\Tests;

use Despacho\Exception\DespachoException;
use Despacho\Exception\WebhookVerificationException;
use Despacho\Webhook;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class WebhookTest extends TestCase
{
    // Public test vector of the Standard Webhooks specification.
    private const SPEC_SECRET = 'whsec_MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw';
    private const SPEC_ID = 'msg_p5jXN8AQM9LWM0D4loKWxJek';
    private const SPEC_TIMESTAMP = 1614265330;
    private const SPEC_PAYLOAD = '{"test": 2432232314}';
    private const SPEC_SIGNATURE = 'v1,g0hM9SsE+OTPJTGt/tmIKtSyZlE3uFJELVlNIOLJ1OE=';

    private const SECRET = 'whsec_c2VncmVkby1kZS10ZXN0ZS1kby1kZXNwYWNobw==';
    private const OTHER_SECRET = 'whsec_b3V0cm8tc2VncmVkby1xdWFscXVlcg==';
    private const NOW = 1796163000;
    private const PAYLOAD = '{"id":"evt_01JD","type":"email.bounced","created_at":"2026-12-01T22:10:00Z","data":{"email_id":"msg_01JD","to":"inexistente@exemplo.com.br","bounce":{"type":"hard","detail":"550 5.1.1 user unknown"}}}';

    /**
     * @return array<string, string>
     */
    private static function headers(?string $payload = null, ?int $timestamp = null, string $secret = self::SECRET): array
    {
        $timestamp ??= self::NOW;

        return [
            'webhook-id' => 'evt_01JD',
            'webhook-timestamp' => (string) $timestamp,
            'webhook-signature' => Webhook::sign($payload ?? self::PAYLOAD, 'evt_01JD', $timestamp, $secret),
        ];
    }

    private static function assertFails(string $reason, callable $verify): void
    {
        try {
            $verify();
            self::fail('Expected WebhookVerificationException (' . $reason . ')');
        } catch (WebhookVerificationException $e) {
            self::assertSame($reason, $e->getReason());
            self::assertInstanceOf(DespachoException::class, $e);
        }
    }

    public function testStandardWebhooksSpecVectorSignature(): void
    {
        self::assertSame(
            self::SPEC_SIGNATURE,
            Webhook::sign(self::SPEC_PAYLOAD, self::SPEC_ID, self::SPEC_TIMESTAMP, self::SPEC_SECRET),
        );
    }

    public function testStandardWebhooksSpecVectorVerifies(): void
    {
        $event = Webhook::verify(
            self::SPEC_PAYLOAD,
            [
                'webhook-id' => self::SPEC_ID,
                'webhook-timestamp' => (string) self::SPEC_TIMESTAMP,
                'webhook-signature' => self::SPEC_SIGNATURE,
            ],
            self::SPEC_SECRET,
            300,
            self::SPEC_TIMESTAMP + 10,
        );

        self::assertSame(['test' => 2432232314], $event);
    }

    public function testSpecVectorIsExpiredAgainstTheRealClock(): void
    {
        self::assertFails(WebhookVerificationException::TIMESTAMP_OUT_OF_TOLERANCE, static fn () => Webhook::verify(
            self::SPEC_PAYLOAD,
            ['webhook-id' => self::SPEC_ID, 'webhook-timestamp' => (string) self::SPEC_TIMESTAMP, 'webhook-signature' => self::SPEC_SIGNATURE],
            self::SPEC_SECRET,
        ));
    }

    public function testValidSignatureReturnsTheDecodedEvent(): void
    {
        $event = Webhook::verify(self::PAYLOAD, self::headers(), self::SECRET, 300, self::NOW);

        self::assertSame('evt_01JD', $event['id']);
        self::assertSame('email.bounced', $event['type']);
        self::assertSame('hard', $event['data']['bounce']['type']);
    }

    public function testValidSignatureAgainstTheRealClock(): void
    {
        $event = Webhook::verify(self::PAYLOAD, self::headers(null, time()), self::SECRET);

        self::assertSame('email.bounced', $event['type']);
    }

    public function testSecretWithoutPrefixIsAccepted(): void
    {
        $event = Webhook::verify(self::PAYLOAD, self::headers(), substr(self::SECRET, strlen('whsec_')), 300, self::NOW);

        self::assertSame('evt_01JD', $event['id']);
    }

    public function testTamperedBodyIsRejected(): void
    {
        $tampered = str_replace('inexistente@', 'outra-pessoa@', self::PAYLOAD);

        self::assertFails(
            WebhookVerificationException::SIGNATURE_MISMATCH,
            static fn () => Webhook::verify($tampered, self::headers(), self::SECRET, 300, self::NOW),
        );
    }

    public function testReencodedBodyIsRejected(): void
    {
        // Same JSON, different bytes: the signature covers the raw body.
        self::assertFails(
            WebhookVerificationException::SIGNATURE_MISMATCH,
            static fn () => Webhook::verify(self::PAYLOAD . "\n", self::headers(), self::SECRET, 300, self::NOW),
        );
    }

    public function testTamperedIdIsRejected(): void
    {
        $headers = ['webhook-id' => 'evt_OUTRO'] + self::headers();

        self::assertFails(
            WebhookVerificationException::SIGNATURE_MISMATCH,
            static fn () => Webhook::verify(self::PAYLOAD, $headers, self::SECRET, 300, self::NOW),
        );
    }

    public function testWrongSecretIsRejected(): void
    {
        self::assertFails(
            WebhookVerificationException::SIGNATURE_MISMATCH,
            static fn () => Webhook::verify(self::PAYLOAD, self::headers(), self::OTHER_SECRET, 300, self::NOW),
        );
    }

    public function testExpiredTimestampIsRejected(): void
    {
        // Correctly signed, but 5 minutes and 1 second old.
        $headers = self::headers(null, self::NOW - 301);

        self::assertFails(
            WebhookVerificationException::TIMESTAMP_OUT_OF_TOLERANCE,
            static fn () => Webhook::verify(self::PAYLOAD, $headers, self::SECRET, 300, self::NOW),
        );
    }

    public function testTimestampAtTheEdgeOfTheToleranceIsAccepted(): void
    {
        $event = Webhook::verify(self::PAYLOAD, self::headers(null, self::NOW - 300), self::SECRET, 300, self::NOW);

        self::assertSame('evt_01JD', $event['id']);
    }

    public function testTimestampFromTheFutureIsRejected(): void
    {
        $headers = self::headers(null, self::NOW + 301);

        self::assertFails(
            WebhookVerificationException::TIMESTAMP_OUT_OF_TOLERANCE,
            static fn () => Webhook::verify(self::PAYLOAD, $headers, self::SECRET, 300, self::NOW),
        );
    }

    public function testCustomToleranceIsHonoured(): void
    {
        $headers = self::headers(null, self::NOW - 301);

        $event = Webhook::verify(self::PAYLOAD, $headers, self::SECRET, 600, self::NOW);

        self::assertSame('evt_01JD', $event['id']);
    }

    public function testNonNumericTimestampIsRejected(): void
    {
        $headers = ['webhook-timestamp' => 'agora'] + self::headers();

        self::assertFails(
            WebhookVerificationException::TIMESTAMP_OUT_OF_TOLERANCE,
            static fn () => Webhook::verify(self::PAYLOAD, $headers, self::SECRET, 300, self::NOW),
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function requiredHeaders(): iterable
    {
        yield 'webhook-id' => ['webhook-id'];
        yield 'webhook-timestamp' => ['webhook-timestamp'];
        yield 'webhook-signature' => ['webhook-signature'];
    }

    #[DataProvider('requiredHeaders')]
    public function testMissingHeaderIsRejected(string $missing): void
    {
        $headers = self::headers();
        unset($headers[$missing]);

        self::assertFails(
            WebhookVerificationException::MISSING_HEADERS,
            static fn () => Webhook::verify(self::PAYLOAD, $headers, self::SECRET, 300, self::NOW),
        );
    }

    public function testNoHeadersAtAllIsRejected(): void
    {
        self::assertFails(
            WebhookVerificationException::MISSING_HEADERS,
            static fn () => Webhook::verify(self::PAYLOAD, [], self::SECRET, 300, self::NOW),
        );
    }

    public function testHeaderLookupIsCaseInsensitive(): void
    {
        $headers = self::headers();
        $mixed = [
            'Content-Type' => 'application/json',
            'Webhook-Id' => $headers['webhook-id'],
            'WEBHOOK-TIMESTAMP' => $headers['webhook-timestamp'],
            'Webhook-Signature' => $headers['webhook-signature'],
        ];

        self::assertSame('evt_01JD', Webhook::verify(self::PAYLOAD, $mixed, self::SECRET, 300, self::NOW)['id']);
    }

    public function testHeaderValuesMayBeLists(): void
    {
        // Shape of Symfony/Laravel's $request->headers->all().
        $headers = array_map(static fn (string $value): array => [$value], self::headers());

        self::assertSame('evt_01JD', Webhook::verify(self::PAYLOAD, $headers, self::SECRET, 300, self::NOW)['id']);
    }

    public function testServerSuperglobalStyleHeadersAreAccepted(): void
    {
        $headers = self::headers();
        $server = [
            'REQUEST_METHOD' => 'POST',
            'HTTP_WEBHOOK_ID' => $headers['webhook-id'],
            'HTTP_WEBHOOK_TIMESTAMP' => $headers['webhook-timestamp'],
            'HTTP_WEBHOOK_SIGNATURE' => $headers['webhook-signature'],
        ];

        self::assertSame('evt_01JD', Webhook::verify(self::PAYLOAD, $server, self::SECRET, 300, self::NOW)['id']);
    }

    public function testAnyOfSeveralSpaceSeparatedSignaturesIsAccepted(): void
    {
        $headers = self::headers();
        $other = Webhook::sign(self::PAYLOAD, 'evt_01JD', self::NOW, self::OTHER_SECRET);

        foreach ([$other . ' ' . $headers['webhook-signature'], $headers['webhook-signature'] . ' ' . $other, 'v1a,abc v2,xyz lixo ' . $headers['webhook-signature']] as $signatures) {
            $event = Webhook::verify(self::PAYLOAD, ['webhook-signature' => $signatures] + $headers, self::SECRET, 300, self::NOW);
            self::assertSame('evt_01JD', $event['id']);
        }
    }

    public function testSeveralSignaturesNoneValidIsRejected(): void
    {
        $other = Webhook::sign(self::PAYLOAD, 'evt_01JD', self::NOW, self::OTHER_SECRET);
        $headers = ['webhook-signature' => $other . ' v1,AAAA v1, ,'] + self::headers();

        self::assertFails(
            WebhookVerificationException::SIGNATURE_MISMATCH,
            static fn () => Webhook::verify(self::PAYLOAD, $headers, self::SECRET, 300, self::NOW),
        );
    }

    public function testSignatureWithUnknownVersionIsRejected(): void
    {
        $headers = self::headers();
        $headers['webhook-signature'] = 'v2,' . substr($headers['webhook-signature'], 3);

        self::assertFails(
            WebhookVerificationException::SIGNATURE_MISMATCH,
            static fn () => Webhook::verify(self::PAYLOAD, $headers, self::SECRET, 300, self::NOW),
        );
    }

    public function testEmptySecretIsRejected(): void
    {
        self::assertFails(
            WebhookVerificationException::INVALID_SECRET,
            static fn () => Webhook::verify(self::PAYLOAD, self::headers(), 'whsec_', 300, self::NOW),
        );
    }

    public function testSignedPayloadThatIsNotJsonIsRejected(): void
    {
        self::assertFails(
            WebhookVerificationException::INVALID_PAYLOAD,
            static fn () => Webhook::verify('not json', self::headers('not json'), self::SECRET, 300, self::NOW),
        );
    }
}
