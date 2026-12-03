<?php

declare(strict_types=1);

namespace Despacho\Tests;

final class ResourcesTest extends TestCase
{
    private const BASE = 'https://api.despacho.dev.br/v1';

    private function assertRequest(string $method, string $path, ?array $body = null, int $index = 0): void
    {
        $request = $this->http->requests[$index];
        self::assertSame($method, $request['method']);
        self::assertSame(self::BASE . $path, $request['url']);
        if ($body === null) {
            self::assertNull($request['body']);
        } else {
            self::assertSame($body, json_decode((string) $request['body'], true));
        }
    }

    public function testDomains(): void
    {
        $domain = ['id' => 'dom_1', 'domain' => 'zarpa.app', 'status' => 'pending', 'records' => []];
        $this->http->pushJson(201, $domain);
        $this->http->pushJson(200, ['data' => [$domain]]);
        $this->http->pushJson(200, $domain);
        $this->http->pushJson(200, ['status' => 'verified'] + $domain);
        $this->http->pushJson(204, null);

        $despacho = $this->despacho();

        self::assertSame($domain, $despacho->domains->create(['domain' => 'zarpa.app', 'mail_from_subdomain' => 'envio']));
        $this->assertRequest('POST', '/domains', ['domain' => 'zarpa.app', 'mail_from_subdomain' => 'envio'], 0);

        self::assertSame(['data' => [$domain]], $despacho->domains->list());
        $this->assertRequest('GET', '/domains', null, 1);

        self::assertSame($domain, $despacho->domains->get('dom_1'));
        $this->assertRequest('GET', '/domains/dom_1', null, 2);

        self::assertSame('verified', $despacho->domains->verify('dom_1')['status']);
        $this->assertRequest('POST', '/domains/dom_1/verify', null, 3);
        self::assertArrayNotHasKey('Content-Type', $this->http->requests[3]['headers']);

        $despacho->domains->delete('dom_1');
        $this->assertRequest('DELETE', '/domains/dom_1', null, 4);
    }

    public function testSuppressions(): void
    {
        $suppression = ['email' => 'joao@exemplo.com.br', 'reason' => 'manual', 'source_email_id' => null, 'expires_at' => null, 'created_at' => '2026-12-01T22:10:00.000Z'];
        $this->http->pushJson(200, ['data' => [$suppression], 'next_cursor' => null]);
        $this->http->pushJson(201, $suppression);
        $this->http->pushJson(204, null);
        $this->http->pushJson(204, null);

        $despacho = $this->despacho();

        self::assertSame([$suppression], $despacho->suppressions->list(['reason' => 'manual', 'limit' => 10])['data']);
        $this->assertRequest('GET', '/suppressions?reason=manual&limit=10', null, 0);

        self::assertSame($suppression, $despacho->suppressions->create(['email' => 'joao@exemplo.com.br']));
        $this->assertRequest('POST', '/suppressions', ['email' => 'joao@exemplo.com.br'], 1);

        $despacho->suppressions->delete('joao+tag@exemplo.com.br');
        $this->assertRequest('DELETE', '/suppressions/joao%2Btag%40exemplo.com.br', null, 2);

        $despacho->suppressions->delete('joao@exemplo.com.br', confirm: true);
        $this->assertRequest('DELETE', '/suppressions/joao%40exemplo.com.br?confirm=true', null, 3);
    }

    public function testWebhooks(): void
    {
        $webhook = ['id' => 'wh_1', 'url' => 'https://exemplo.com.br/hook', 'events' => ['email.bounced'], 'active' => true, 'disabled_reason' => null, 'created_at' => '2026-12-01T22:10:00.000Z'];
        $this->http->pushJson(201, $webhook + ['secret' => 'whsec_abc']);
        $this->http->pushJson(200, ['data' => [$webhook]]);
        $this->http->pushJson(200, ['active' => false] + $webhook);
        $this->http->pushJson(204, null);

        $despacho = $this->despacho();

        $created = $despacho->webhooks->create(['url' => 'https://exemplo.com.br/hook', 'events' => ['email.bounced']]);
        self::assertSame('whsec_abc', $created['secret']);
        $this->assertRequest('POST', '/webhooks', ['url' => 'https://exemplo.com.br/hook', 'events' => ['email.bounced']], 0);
        // URLs go out unescaped.
        self::assertStringContainsString('"https://exemplo.com.br/hook"', (string) $this->http->requests[0]['body']);

        self::assertSame(['data' => [$webhook]], $despacho->webhooks->list());
        $this->assertRequest('GET', '/webhooks', null, 1);

        self::assertFalse($despacho->webhooks->update('wh_1', ['active' => false])['active']);
        $this->assertRequest('PATCH', '/webhooks/wh_1', ['active' => false], 2);

        $despacho->webhooks->delete('wh_1');
        $this->assertRequest('DELETE', '/webhooks/wh_1', null, 3);
    }

    public function testEmptyUpdateBodyIsAJsonObject(): void
    {
        $this->http->pushJson(200, ['id' => 'wh_1']);

        $this->despacho()->webhooks->update('wh_1', []);

        self::assertSame('{}', $this->http->requests[0]['body']);
    }
}
