<?php

declare(strict_types=1);

namespace Despacho;

use Despacho\Exception\ApiException;
use Despacho\Exception\NetworkException;
use Despacho\Http\CurlHttpClient;
use Despacho\Http\HttpClientInterface;
use Despacho\Http\Response;

/**
 * Request engine shared by every resource: authentication, JSON encoding, retries and error
 * mapping. Not meant to be used directly — go through \Despacho\Despacho.
 *
 * @internal
 */
final class Client
{
    /** Retry on 429, on 5xx and on network errors. For requests that are safe to repeat. */
    public const RETRY_ALL = 'all';

    /**
     * Retry on 429 only (the API rejected the request before doing anything). For requests
     * that create something and have no idempotency key: after a 5xx or a network error the
     * first attempt may have gone through, and repeating it could create a duplicate.
     */
    public const RETRY_RATE_LIMIT_ONLY = 'rate_limit_only';

    /** 429 codes that waiting a few seconds cannot fix; they are never retried. */
    private const NON_RETRYABLE_CODES = ['daily_limit_reached', 'quota_exceeded', 'spend_limit_reached'];

    private const BACKOFF_BASE_SECONDS = 0.5;
    private const BACKOFF_CAP_SECONDS = 8.0;

    private readonly string $apiKey;
    private readonly string $baseUrl;
    private readonly float $timeout;
    private readonly int $maxRetries;
    private readonly float $maxRetryDelay;
    private readonly HttpClientInterface $http;
    /** @var \Closure(float): void */
    private readonly \Closure $sleeper;

    /**
     * @param array<string, mixed> $options see \Despacho\Despacho::__construct()
     */
    public function __construct(string $apiKey, array $options = [])
    {
        $apiKey = trim($apiKey);
        if ($apiKey === '') {
            throw new \InvalidArgumentException('Informe a API key do Despacho (dp_live_... ou dp_test_...).');
        }

        $baseUrl = rtrim(trim((string) ($options['base_url'] ?? Despacho::DEFAULT_BASE_URL)), '/');
        if (!preg_match('#^https?://#i', $baseUrl)) {
            throw new \InvalidArgumentException('A opção base_url precisa ser uma URL http(s), por exemplo ' . Despacho::DEFAULT_BASE_URL);
        }

        $http = $options['http_client'] ?? null;
        if ($http !== null && !$http instanceof HttpClientInterface) {
            throw new \InvalidArgumentException('A opção http_client precisa implementar ' . HttpClientInterface::class . '.');
        }

        $sleeper = $options['sleeper'] ?? null;
        if ($sleeper !== null && !is_callable($sleeper)) {
            throw new \InvalidArgumentException('A opção sleeper precisa ser um callable que recebe os segundos de espera.');
        }

        $this->apiKey = $apiKey;
        $this->baseUrl = $baseUrl;
        $this->timeout = max(0.001, (float) ($options['timeout'] ?? 30.0));
        $this->maxRetries = max(0, (int) ($options['max_retries'] ?? 3));
        $this->maxRetryDelay = max(0.0, (float) ($options['max_retry_delay'] ?? 30.0));
        $this->http = $http ?? new CurlHttpClient((float) ($options['connect_timeout'] ?? 10.0));
        $this->sleeper = $sleeper !== null
            ? \Closure::fromCallable($sleeper)
            : static function (float $seconds): void {
                usleep((int) round($seconds * 1_000_000));
            };
    }

    /**
     * Sends a request, retrying when it is worth it, and returns the decoded JSON body
     * (null for responses without a body, such as 204).
     *
     * @param array<string, mixed>      $query   null values are dropped
     * @param array<string, mixed>|null $body    encoded as JSON once and reused on every attempt
     * @param array<string, string>     $headers extra headers (e.g. Idempotency-Key), identical on every attempt
     *
     * @return array<mixed>|null
     *
     * @throws ApiException     when the API answers with an error
     * @throws NetworkException when no response was obtained after all attempts
     */
    public function request(
        string $method,
        string $path,
        array $query = [],
        ?array $body = null,
        array $headers = [],
        string $retry = self::RETRY_ALL,
    ): ?array {
        $url = $this->baseUrl . $path . self::buildQuery($query);

        $requestHeaders = [
            'Authorization' => 'Bearer ' . $this->apiKey,
            'Accept' => 'application/json',
            'User-Agent' => 'despacho-php/' . Despacho::VERSION . ' php/' . PHP_VERSION,
        ];
        $payload = null;
        if ($body !== null) {
            $payload = self::encode($body);
            $requestHeaders['Content-Type'] = 'application/json';
        }
        $requestHeaders = array_merge($requestHeaders, $headers);

        for ($attempt = 0; ; $attempt++) {
            $canRetry = $attempt < $this->maxRetries;

            try {
                $response = $this->http->send($method, $url, $requestHeaders, $payload, $this->timeout);
            } catch (NetworkException $e) {
                if (!$canRetry || $retry !== self::RETRY_ALL) {
                    throw $e;
                }
                ($this->sleeper)($this->backoff($attempt));
                continue;
            }

            if ($response->status >= 200 && $response->status < 300) {
                return self::decode($response);
            }

            $error = ApiException::fromResponse($response);
            $delay = $canRetry ? $this->retryDelay($error, $attempt, $retry) : null;
            if ($delay === null) {
                throw $error;
            }
            ($this->sleeper)($delay);
        }
    }

    /**
     * Seconds to wait before retrying after an error response, or null when it must not be retried.
     */
    private function retryDelay(ApiException $error, int $attempt, string $retry): ?float
    {
        $status = $error->getStatus();
        $retryable = $status === 429
            ? !in_array($error->getErrorCode(), self::NON_RETRYABLE_CODES, true)
            : $status >= 500 && $retry === self::RETRY_ALL;
        if (!$retryable) {
            return null;
        }

        $retryAfter = $error->getRetryAfter();
        if ($retryAfter === null) {
            return $this->backoff($attempt);
        }

        // The server said when to come back. If that is further away than we are willing to
        // block the caller, give up now and let them decide (the exception carries getRetryAfter()).
        return $retryAfter > $this->maxRetryDelay ? null : (float) $retryAfter;
    }

    /** Exponential backoff with jitter: 50–100% of 0.5s, 1s, 2s, 4s... capped at 8s. */
    private function backoff(int $attempt): float
    {
        $ceiling = min(self::BACKOFF_CAP_SECONDS, self::BACKOFF_BASE_SECONDS * (2 ** $attempt), max($this->maxRetryDelay, 0.001));

        return $ceiling * (0.5 + 0.5 * (mt_rand() / mt_getrandmax()));
    }

    /**
     * @param array<string, mixed> $query
     */
    private static function buildQuery(array $query): string
    {
        $params = [];
        foreach ($query as $name => $value) {
            if ($value === null) {
                continue;
            }
            if (is_bool($value)) {
                $value = $value ? 'true' : 'false';
            } elseif ($value instanceof \DateTimeInterface) {
                $value = $value->format(\DateTimeInterface::RFC3339);
            }
            $params[$name] = $value;
        }

        return $params === [] ? '' : '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * @param array<string, mixed> $body
     */
    private static function encode(array $body): string
    {
        try {
            // An empty PHP array must become "{}": every request body of the API is a JSON object.
            return json_encode(
                $body === [] ? new \stdClass() : $body,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION,
            );
        } catch (\JsonException $e) {
            throw new \InvalidArgumentException('Não foi possível codificar o corpo da requisição em JSON: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * @return array<mixed>|null
     */
    private static function decode(Response $response): ?array
    {
        if ($response->status === 204 || trim($response->body) === '') {
            return null;
        }
        $data = json_decode($response->body, true);
        if (!is_array($data)) {
            throw new ApiException(
                sprintf('A API respondeu com HTTP %d, mas o corpo não é um JSON válido.', $response->status),
                ApiException::INVALID_RESPONSE_CODE,
                $response->status,
                $response->header('x-request-id'),
            );
        }

        return $data;
    }
}
