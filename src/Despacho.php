<?php

declare(strict_types=1);

namespace Despacho;

use Despacho\Resources\Domains;
use Despacho\Resources\Emails;
use Despacho\Resources\Suppressions;
use Despacho\Resources\Webhooks;

/**
 * Entry point of the SDK.
 *
 *     $despacho = new \Despacho\Despacho('dp_live_...');
 *     $despacho->emails->send([...]);
 *
 * Requests and responses are plain arrays with the same snake_case field names as the API.
 */
final class Despacho
{
    public const VERSION = '0.1.0';

    /**
     * Default API address. The brand and the domain are still provisional: this constant is
     * the single place where the address lives, and the `base_url` option overrides it.
     */
    public const DEFAULT_BASE_URL = 'https://api.despacho.dev.br/v1';

    public readonly Emails $emails;
    public readonly Domains $domains;
    public readonly Suppressions $suppressions;
    public readonly Webhooks $webhooks;

    /**
     * @param string $apiKey  API key (`dp_live_...` or `dp_test_...`)
     * @param array{
     *     base_url?: string,
     *     timeout?: float|int,
     *     connect_timeout?: float|int,
     *     max_retries?: int,
     *     max_retry_delay?: float|int,
     *     http_client?: \Despacho\Http\HttpClientInterface,
     *     sleeper?: callable(float): void,
     * } $options
     *   - base_url:        API address, version prefix included. Default: self::DEFAULT_BASE_URL
     *   - timeout:         seconds allowed for each attempt. Default: 30
     *   - connect_timeout: seconds allowed for connecting (default cURL client only). Default: 10
     *   - max_retries:     retries after the first attempt; 0 disables retrying. Default: 3
     *   - max_retry_delay: longest wait, in seconds, the SDK accepts between attempts; when the
     *                      API asks for more in Retry-After the error is thrown right away. Default: 30
     *   - http_client:     custom transport. Default: \Despacho\Http\CurlHttpClient
     *   - sleeper:         replaces the wait between attempts (receives seconds); meant for tests
     */
    public function __construct(string $apiKey, array $options = [])
    {
        $client = new Client($apiKey, $options);

        $this->emails = new Emails($client);
        $this->domains = new Domains($client);
        $this->suppressions = new Suppressions($client);
        $this->webhooks = new Webhooks($client);
    }
}
