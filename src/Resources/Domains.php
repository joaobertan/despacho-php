<?php

declare(strict_types=1);

namespace Despacho\Resources;

use Despacho\Client;

final class Domains
{
    /** @internal */
    public function __construct(private readonly Client $client)
    {
    }

    /**
     * Adds a sending domain and returns the DNS records to create (POST /domains).
     *
     * Not repeated automatically after a 5xx or a network error (the domain may have been
     * created by the first attempt); only a 429 is retried.
     *
     * @param array{domain: string, mail_from_subdomain?: string} $params
     *
     * @return array<string, mixed>
     */
    public function create(array $params): array
    {
        return $this->client->request('POST', '/domains', [], $params, [], Client::RETRY_RATE_LIMIT_ONLY) ?? [];
    }

    /**
     * Lists the domains of the project (GET /domains).
     *
     * @return array{data: list<array<string, mixed>>}
     */
    public function list(): array
    {
        return $this->client->request('GET', '/domains') ?? [];
    }

    /**
     * Fetches one domain with the status of each DNS record (GET /domains/:id).
     *
     * @return array<string, mixed>
     */
    public function get(string $id): array
    {
        return $this->client->request('GET', '/domains/' . rawurlencode($id)) ?? [];
    }

    /**
     * Forces a DNS check now instead of waiting for the automatic cycle (POST /domains/:id/verify).
     *
     * @return array<string, mixed>
     */
    public function verify(string $id): array
    {
        return $this->client->request('POST', '/domains/' . rawurlencode($id) . '/verify') ?? [];
    }

    /**
     * Removes a domain (DELETE /domains/:id).
     */
    public function delete(string $id): void
    {
        $this->client->request('DELETE', '/domains/' . rawurlencode($id));
    }
}
