<?php

declare(strict_types=1);

namespace Despacho\Resources;

use Despacho\Client;

final class Suppressions
{
    /** @internal */
    public function __construct(private readonly Client $client)
    {
    }

    /**
     * Lists suppressed addresses, paginated by cursor (GET /suppressions).
     *
     * @param array{email?: string, reason?: string, cursor?: string, limit?: int} $filters
     *
     * @return array{data: list<array<string, mixed>>, next_cursor: string|null}
     */
    public function list(array $filters = []): array
    {
        return $this->client->request('GET', '/suppressions', $filters) ?? [];
    }

    /**
     * Adds an address to the suppression list by hand (POST /suppressions).
     *
     * @param array{email: string} $params
     *
     * @return array<string, mixed>
     */
    public function create(array $params): array
    {
        return $this->client->request('POST', '/suppressions', [], $params) ?? [];
    }

    /**
     * Removes an address from the suppression list (DELETE /suppressions/:email).
     * Removing a suppression created by a spam complaint requires `confirm: true`;
     * without it the API answers with a `conflict` error.
     */
    public function delete(string $email, bool $confirm = false): void
    {
        $this->client->request('DELETE', '/suppressions/' . rawurlencode($email), $confirm ? ['confirm' => true] : []);
    }
}
