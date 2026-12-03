<?php

declare(strict_types=1);

namespace Despacho\Resources;

use Despacho\Client;

final class Emails
{
    /** Fields of the send body that are JSON objects (maps), even when empty. */
    private const MAP_FIELDS = ['headers', 'tags'];

    /** @internal */
    public function __construct(private readonly Client $client)
    {
    }

    /**
     * Sends an e-mail (POST /emails). The API accepts it and queues it for delivery.
     *
     * Every call carries an Idempotency-Key header, and automatic retries reuse it, so a retry
     * can never send the message twice. Pass your own key (up to 255 characters, valid for
     * 24 hours) to also protect against your code calling send() twice for the same event;
     * when none is given, a random one is generated for this call.
     *
     * @param array{
     *     from: string,
     *     to: string|list<string>,
     *     subject: string,
     *     cc?: string|list<string>,
     *     bcc?: string|list<string>,
     *     reply_to?: string|list<string>,
     *     html?: string,
     *     text?: string,
     *     headers?: array<string, string>,
     *     attachments?: list<array{filename: string, content: string, content_type?: string}>,
     *     tags?: array<string, string>,
     *     priority?: 'high'|'normal',
     * } $params
     * @param array{idempotency_key?: string|null} $options
     *
     * @return array{id: string, status: string, suppressed: list<string>}
     */
    public function send(array $params, array $options = []): array
    {
        $key = $options['idempotency_key'] ?? null;
        if ($key !== null && !is_string($key)) {
            throw new \InvalidArgumentException('A opção idempotency_key precisa ser uma string.');
        }
        if ($key === null || $key === '') {
            $key = self::generateIdempotencyKey();
        } elseif (!preg_match('/^[\x20-\x7E]{1,255}$/', $key)) {
            // It travels in an HTTP header: printable ASCII only, and the API caps it at 255.
            throw new \InvalidArgumentException('A opção idempotency_key aceita até 255 caracteres ASCII imprimíveis.');
        }

        foreach (self::MAP_FIELDS as $field) {
            if (array_key_exists($field, $params) && $params[$field] === []) {
                // "[]" would be rejected by the API; an empty map is "{}".
                $params[$field] = new \stdClass();
            }
        }

        return $this->client->request('POST', '/emails', [], $params, ['Idempotency-Key' => $key]) ?? [];
    }

    /**
     * Fetches one e-mail with its recipients and event timeline (GET /emails/:id).
     *
     * @return array<string, mixed>
     */
    public function get(string $id): array
    {
        return $this->client->request('GET', '/emails/' . rawurlencode($id)) ?? [];
    }

    /**
     * Lists e-mails, newest first, paginated by cursor (GET /emails).
     *
     * @param array{
     *     status?: string,
     *     to?: string,
     *     from?: string,
     *     tag?: string,
     *     after?: string|\DateTimeInterface,
     *     before?: string|\DateTimeInterface,
     *     cursor?: string,
     *     limit?: int,
     * } $filters
     *
     * @return array{data: list<array<string, mixed>>, next_cursor: string|null}
     */
    public function list(array $filters = []): array
    {
        return $this->client->request('GET', '/emails', $filters) ?? [];
    }

    private static function generateIdempotencyKey(): string
    {
        // Random UUID v4.
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
