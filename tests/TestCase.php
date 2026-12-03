<?php

declare(strict_types=1);

namespace Despacho\Tests;

use Despacho\Despacho;

abstract class TestCase extends \PHPUnit\Framework\TestCase
{
    protected const API_KEY = 'dp_test_0123456789abcdef0123456789abcdef';

    protected FakeHttpClient $http;

    /** @var list<float> seconds the SDK asked to wait between attempts */
    protected array $sleeps = [];

    protected function setUp(): void
    {
        $this->http = new FakeHttpClient();
        $this->sleeps = [];
    }

    /**
     * @param array<string, mixed> $options
     */
    protected function despacho(array $options = []): Despacho
    {
        return new Despacho(self::API_KEY, $options + [
            'http_client' => $this->http,
            'sleeper' => function (float $seconds): void {
                $this->sleeps[] = $seconds;
            },
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected static function errorBody(string $code, int $status, string $message = 'Mensagem de erro.'): array
    {
        return [
            'type' => 'https://despacho.dev.br/docs/erros/' . $code,
            'code' => $code,
            'message' => $message,
            'status' => $status,
            'request_id' => 'req_01TEST',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected static function sendParams(): array
    {
        return [
            'from' => 'Zarpa <no-reply@zarpa.app>',
            'to' => ['joao@exemplo.com.br'],
            'subject' => 'Confirme seu cadastro',
            'html' => '<p>Seu código é <b>482913</b></p>',
        ];
    }
}
