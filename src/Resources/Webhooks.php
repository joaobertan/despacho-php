<?php

declare(strict_types=1);

namespace Despacho\Resources;

use Despacho\Client;

/**
 * Management of webhook endpoints. To verify a delivery received by your application,
 * use \Despacho\Webhook::verify().
 */
final class Webhooks
{
    /** @internal */
    public function __construct(private readonly Client $client)
    {
    }

    /**
     * Creates a webhook endpoint (POST /webhooks). The response carries the signing `secret`
     * (`whsec_...`) — it is returned only this once, so store it.
     *
     * Not repeated automatically after a 5xx or a network error (it could create a second
     * endpoint and lose the secret of the first); only a 429 is retried.
     *
     * @param array{url: string, events: list<string>} $params
     *
     * @return array<string, mixed>
     */
    public function create(array $params): array
    {
        return $this->client->request('POST', '/webhooks', [], $params, [], Client::RETRY_RATE_LIMIT_ONLY) ?? [];
    }

    /**
     * Lists the webhook endpoints of the project (GET /webhooks).
     *
     * @return array{data: list<array<string, mixed>>}
     */
    public function list(): array
    {
        return $this->client->request('GET', '/webhooks') ?? [];
    }

    /**
     * Changes an endpoint (PATCH /webhooks/:id). Sending `active: true` re-enables an
     * endpoint that was disabled after repeated failures.
     *
     * @param array{url?: string, events?: list<string>, active?: bool} $params
     *
     * @return array<string, mixed>
     */
    public function update(string $id, array $params): array
    {
        return $this->client->request('PATCH', '/webhooks/' . rawurlencode($id), [], $params) ?? [];
    }

    /**
     * Removes an endpoint (DELETE /webhooks/:id).
     */
    public function delete(string $id): void
    {
        $this->client->request('DELETE', '/webhooks/' . rawurlencode($id));
    }
}
