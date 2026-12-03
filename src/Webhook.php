<?php

declare(strict_types=1);

namespace Despacho;

use Despacho\Exception\WebhookVerificationException;

/**
 * Verification of webhook deliveries, following the Standard Webhooks specification
 * (https://www.standardwebhooks.com):
 *
 *   webhook-id:        id of the event (the same on every redelivery — use it to deduplicate)
 *   webhook-timestamp: seconds since 1970
 *   webhook-signature: "v1,<base64 of HMAC-SHA256(secret, "{id}.{timestamp}.{body}")>"
 *
 * The secret has the form `whsec_<base64>`; the HMAC key is the decoded bytes.
 */
final class Webhook
{
    public const DEFAULT_TOLERANCE_SECONDS = 300;

    private const SECRET_PREFIX = 'whsec_';

    /**
     * Verifies a delivery and returns the decoded event (`id`, `type`, `created_at`, `data`).
     *
     * @param string               $payload          the RAW request body, byte for byte as received
     *                                               (never a re-encoded version of the parsed JSON)
     * @param array<mixed>         $headers          request headers; names are matched case-insensitively,
     *                                               values may be strings or lists of strings, and
     *                                               `$_SERVER` (HTTP_WEBHOOK_ID...) works as well
     * @param string               $secret           signing secret of the endpoint (`whsec_...`)
     * @param int                  $toleranceSeconds accepted distance between the signed timestamp and now
     * @param int|null             $now              current Unix time; only for tests
     *
     * @return array<string, mixed>
     *
     * @throws WebhookVerificationException when the delivery is not authentic, is too old or is malformed
     */
    public static function verify(
        string $payload,
        array $headers,
        string $secret,
        int $toleranceSeconds = self::DEFAULT_TOLERANCE_SECONDS,
        ?int $now = null,
    ): array {
        $key = self::secretBytes($secret);

        $headers = self::normalizeHeaders($headers);
        $id = $headers['webhook-id'] ?? '';
        $timestamp = $headers['webhook-timestamp'] ?? '';
        $signatures = $headers['webhook-signature'] ?? '';
        if ($id === '' || $timestamp === '' || $signatures === '') {
            throw new WebhookVerificationException(
                WebhookVerificationException::MISSING_HEADERS,
                'Cabeçalhos webhook-id, webhook-timestamp e webhook-signature são obrigatórios.',
            );
        }

        if (!ctype_digit($timestamp) || strlen($timestamp) > 12 || abs(($now ?? time()) - (int) $timestamp) > $toleranceSeconds) {
            throw new WebhookVerificationException(
                WebhookVerificationException::TIMESTAMP_OUT_OF_TOLERANCE,
                'O timestamp do webhook está fora da tolerância (entrega antiga demais ou relógio fora de hora).',
            );
        }

        $expected = hash_hmac('sha256', $id . '.' . (int) $timestamp . '.' . $payload, $key, true);

        // The header may carry several signatures separated by spaces (secret rotation).
        $valid = false;
        foreach (explode(' ', $signatures) as $part) {
            $pieces = explode(',', $part);
            if (count($pieces) < 2 || $pieces[0] !== 'v1' || $pieces[1] === '') {
                continue;
            }
            $given = base64_decode($pieces[1], true);
            if ($given !== false && hash_equals($expected, $given)) {
                $valid = true;
            }
        }
        if (!$valid) {
            throw new WebhookVerificationException(
                WebhookVerificationException::SIGNATURE_MISMATCH,
                'A assinatura do webhook não confere.',
            );
        }

        $event = json_decode($payload, true);
        if (!is_array($event)) {
            throw new WebhookVerificationException(
                WebhookVerificationException::INVALID_PAYLOAD,
                'O corpo do webhook não é um objeto JSON.',
            );
        }

        return $event;
    }

    /**
     * Computes the `webhook-signature` value ("v1,<base64>") for a payload. Useful for
     * testing your own webhook handler with deliveries you sign yourself.
     */
    public static function sign(string $payload, string $id, int $timestamp, string $secret): string
    {
        return 'v1,' . base64_encode(hash_hmac('sha256', $id . '.' . $timestamp . '.' . $payload, self::secretBytes($secret), true));
    }

    private static function secretBytes(string $secret): string
    {
        $encoded = str_starts_with($secret, self::SECRET_PREFIX) ? substr($secret, strlen(self::SECRET_PREFIX)) : $secret;
        $key = base64_decode($encoded, false);
        if ($key === false || $key === '') {
            throw new WebhookVerificationException(
                WebhookVerificationException::INVALID_SECRET,
                'O segredo do webhook é inválido; use o valor whsec_... devolvido na criação do endpoint.',
            );
        }

        return $key;
    }

    /**
     * @param array<mixed> $headers
     *
     * @return array<string, string>
     */
    private static function normalizeHeaders(array $headers): array
    {
        $normalized = [];
        foreach ($headers as $name => $value) {
            $name = str_replace('_', '-', strtolower((string) $name));
            if (str_starts_with($name, 'http-')) {
                $name = substr($name, 5);
            }
            if (!str_starts_with($name, 'webhook-')) {
                continue;
            }
            if (is_array($value)) {
                $value = reset($value);
            }
            if (is_scalar($value)) {
                $normalized[$name] = trim((string) $value);
            }
        }

        return $normalized;
    }
}
