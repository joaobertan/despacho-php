<?php

declare(strict_types=1);

namespace Despacho\Tests;

use Despacho\Http\HttpClientInterface;
use Despacho\Http\Response;

/**
 * Transport for tests: answers with queued responses (or throws queued exceptions) and
 * records every request it receives.
 */
final class FakeHttpClient implements HttpClientInterface
{
    /** @var list<array{method: string, url: string, headers: array<string, string>, body: ?string, timeout: float}> */
    public array $requests = [];

    /** @var list<Response|\Throwable> */
    private array $queue = [];

    public function push(Response|\Throwable ...$items): self
    {
        foreach ($items as $item) {
            $this->queue[] = $item;
        }

        return $this;
    }

    /**
     * @param array<mixed>|null     $body
     * @param array<string, string> $headers
     */
    public function pushJson(int $status, ?array $body, array $headers = []): self
    {
        return $this->push(new Response($status, $headers, $body === null ? '' : (string) json_encode($body)));
    }

    public function send(string $method, string $url, array $headers, ?string $body, float $timeout): Response
    {
        $this->requests[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body, 'timeout' => $timeout];

        $next = array_shift($this->queue);
        if ($next === null) {
            throw new \LogicException('FakeHttpClient: no response queued for ' . $method . ' ' . $url);
        }
        if ($next instanceof \Throwable) {
            throw $next;
        }

        return $next;
    }
}
