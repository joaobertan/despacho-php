<?php

declare(strict_types=1);

namespace Despacho\Http;

use Despacho\Exception\NetworkException;

/**
 * Default transport, on top of ext-curl. The cURL handle is reused across requests so that
 * consecutive calls share the same connection (keep-alive).
 */
final class CurlHttpClient implements HttpClientInterface
{
    private ?\CurlHandle $handle = null;

    /**
     * @param float $connectTimeout seconds allowed for establishing the connection
     */
    public function __construct(private readonly float $connectTimeout = 10.0)
    {
    }

    public function send(string $method, string $url, array $headers, ?string $body, float $timeout): Response
    {
        if ($this->handle === null) {
            $handle = curl_init();
            if ($handle === false) {
                throw new NetworkException('Não foi possível inicializar o cURL.');
            }
            $this->handle = $handle;
        } else {
            curl_reset($this->handle);
        }
        $handle = $this->handle;

        $headerLines = [];
        foreach ($headers as $name => $value) {
            $headerLines[] = $name . ': ' . $value;
        }
        // Stops cURL from adding "Expect: 100-continue" on larger bodies (attachments).
        $headerLines[] = 'Expect:';

        $responseHeaders = [];
        curl_setopt_array($handle, [
            CURLOPT_URL => $url,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headerLines,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT_MS => (int) max(1, round($this->connectTimeout * 1000)),
            CURLOPT_TIMEOUT_MS => (int) max(1, round($timeout * 1000)),
            CURLOPT_NOSIGNAL => true,
            CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$responseHeaders): int {
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) {
                    $responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
                } elseif (str_starts_with($line, 'HTTP/')) {
                    // New status line (e.g. after "100 Continue"): drop headers of the previous block.
                    $responseHeaders = [];
                }

                return strlen($line);
            },
        ]);

        if ($body !== null) {
            curl_setopt($handle, CURLOPT_POSTFIELDS, $body);
        } elseif ($method !== 'GET' && $method !== 'HEAD') {
            // Sends "Content-Length: 0" on body-less POST/PATCH/DELETE. cURL would then add a
            // form Content-Type of its own, which the API rejects; "Content-Type:" removes it.
            curl_setopt($handle, CURLOPT_POSTFIELDS, '');
            if (!isset(array_change_key_case($headers)['content-type'])) {
                $headerLines[] = 'Content-Type:';
                curl_setopt($handle, CURLOPT_HTTPHEADER, $headerLines);
            }
        }

        $result = curl_exec($handle);
        if (!is_string($result)) {
            $errno = curl_errno($handle);
            $error = curl_error($handle);
            // A failed handle may hold a broken connection; start clean next time.
            $this->handle = null;

            throw new NetworkException(
                sprintf('Falha de rede ao chamar a API (%s %s): %s', $method, self::withoutQuery($url), $error !== '' ? $error : 'erro cURL ' . $errno),
                $errno,
            );
        }

        return new Response((int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE), $responseHeaders, $result);
    }

    private static function withoutQuery(string $url): string
    {
        $pos = strpos($url, '?');

        return $pos === false ? $url : substr($url, 0, $pos);
    }
}
