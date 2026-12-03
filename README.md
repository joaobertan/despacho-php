# Despacho — SDK PHP

SDK oficial em PHP para a API do Despacho, o serviço brasileiro de e-mail transacional.

- PHP 8.1 ou superior; depende apenas das extensões `curl` e `json` (sem Guzzle).
- Arrays na entrada, arrays na saída, com os mesmos nomes de campo da API (`snake_case`).
- Retentativa automática com idempotência: uma retentativa nunca envia o mesmo e-mail duas vezes.
- Erros tipados: uma exceção para cada `code` da API.
- Verificação de assinatura de webhooks (padrão [Standard Webhooks](https://www.standardwebhooks.com)).

## Sumário

- [Instalação](#instalação)
- [Início rápido](#início-rápido)
- [Configuração](#configuração)
- [E-mails](#e-mails)
- [Domínios](#domínios)
- [Supressões](#supressões)
- [Webhooks (endpoints)](#webhooks-endpoints)
- [Tratamento de erros](#tratamento-de-erros)
- [Retentativas e idempotência](#retentativas-e-idempotência)
- [Verificação de webhooks](#verificação-de-webhooks)
- [Laravel](#laravel)
- [Testes na sua aplicação](#testes-na-sua-aplicação)
- [Desenvolvimento do SDK](#desenvolvimento-do-sdk)
- [Publicação](#publicação)

## Instalação

```bash
composer require despacho/despacho-php
```

## Início rápido

```php
<?php

require __DIR__ . '/vendor/autoload.php';

$despacho = new \Despacho\Despacho(getenv('DESPACHO_API_KEY'));

$email = $despacho->emails->send([
    'from' => 'Zarpa <no-reply@zarpa.app>',
    'to' => ['joao@exemplo.com.br'],
    'subject' => 'Confirme seu cadastro',
    'html' => '<p>Seu código é <b>482913</b></p>',
    'priority' => 'high',
], ['idempotency_key' => 'signup-7f3a']);

echo $email['id'];     // msg_01JD...
echo $email['status']; // queued
```

Chaves `dp_live_...` enviam de verdade. Chaves `dp_test_...` validam tudo, mas nada é enviado: use-as em
desenvolvimento e nos testes automatizados.

## Configuração

```php
$despacho = new \Despacho\Despacho('dp_live_...', [
    'base_url' => 'https://api.despacho.dev.br/v1', // padrão: \Despacho\Despacho::DEFAULT_BASE_URL
    'timeout' => 30,          // segundos por tentativa (padrão: 30)
    'connect_timeout' => 10,  // segundos para conectar (padrão: 10)
    'max_retries' => 3,       // retentativas além da primeira tentativa (padrão: 3; 0 desliga)
    'max_retry_delay' => 30,  // espera máxima, em segundos, entre tentativas (padrão: 30)
]);
```

| Opção             | Padrão                           | Para que serve                                                                                   |
| ----------------- | -------------------------------- | ------------------------------------------------------------------------------------------------ |
| `base_url`        | `https://api.despacho.dev.br/v1` | Endereço da API, já com o prefixo da versão. Troque para apontar para outro ambiente ou domínio. |
| `timeout`         | `30`                             | Tempo máximo de cada tentativa, em segundos.                                                     |
| `connect_timeout` | `10`                             | Tempo máximo para abrir a conexão (só no cliente cURL padrão).                                   |
| `max_retries`     | `3`                              | Quantas vezes repetir depois de uma falha temporária.                                            |
| `max_retry_delay` | `30`                             | Se a API pedir (em `Retry-After`) uma espera maior que esta, o erro é lançado na hora.           |
| `http_client`     | `CurlHttpClient`                 | Transporte próprio: qualquer objeto que implemente `\Despacho\Http\HttpClientInterface`.         |
| `sleeper`         | `usleep`                         | Função que recebe os segundos de espera entre tentativas. Serve para testes.                     |

## E-mails

### Enviar

```php
$email = $despacho->emails->send([
    'from' => 'Zarpa <no-reply@zarpa.app>',
    'to' => ['joao@exemplo.com.br'],          // string ou lista; até 50 somando to, cc e bcc
    'cc' => ['financeiro@exemplo.com.br'],
    'bcc' => [],
    'reply_to' => 'suporte@zarpa.app',
    'subject' => 'Sua nota fiscal',
    'html' => '<p>Segue a nota em anexo.</p>',
    'text' => 'Segue a nota em anexo.',       // opcional: se vier só html, o texto é gerado
    'headers' => ['X-Entity-Ref-ID' => 'abc'],
    'attachments' => [[
        'filename' => 'nota.pdf',
        'content' => base64_encode(file_get_contents('/caminho/nota.pdf')),
        'content_type' => 'application/pdf',
    ]],
    'tags' => ['tipo' => 'nota-fiscal'],
    'priority' => 'normal',                   // "high" passa na frente na fila
], ['idempotency_key' => 'nf-2026-000123']);

// ['id' => 'msg_01JD...', 'status' => 'queued', 'suppressed' => []]
```

Destinatários que estão na lista de supressão são retirados do envio e devolvidos em `suppressed`. Se não
sobrar nenhum, a API responde com o erro `all_recipients_suppressed`.

### Consultar

```php
$email = $despacho->emails->get('msg_01JD...');

$email['status'];     // queued | sending | sent | delivered | bounced | complained | failed
$email['recipients']; // status de cada destinatário
$email['events'];     // linha do tempo de eventos
```

### Listar

```php
$page = $despacho->emails->list([
    'status' => 'bounced',
    'to' => 'joao@exemplo.com.br',         // busca parcial
    'from' => 'no-reply@zarpa.app',
    'tag' => 'tipo:otp',                   // "chave:valor" ou só "chave"
    'after' => '2026-12-01T00:00:00-03:00', // ISO 8601 ou um DateTimeInterface
    'before' => new DateTimeImmutable('now'),
    'limit' => 50,                         // 1 a 100; padrão 20
]);

foreach ($page['data'] as $email) {
    // ...
}

// Próxima página: repita os filtros com o cursor devolvido.
if ($page['next_cursor'] !== null) {
    $next = $despacho->emails->list(['status' => 'bounced', 'cursor' => $page['next_cursor']]);
}
```

## Domínios

```php
// Adiciona o domínio e devolve os registros DNS a criar.
$domain = $despacho->domains->create(['domain' => 'zarpa.app']);
// Opcional: 'mail_from_subdomain' => 'envio'

foreach ($domain['records'] as $record) {
    echo "{$record['type']} {$record['name']} {$record['value']}\n";
}

$despacho->domains->list();               // ['data' => [...]]
$despacho->domains->get($domain['id']);   // status de cada registro, com diagnóstico
$despacho->domains->verify($domain['id']); // força uma verificação agora
$despacho->domains->delete($domain['id']);
```

A verificação é automática; `verify()` só serve para não esperar o próximo ciclo.

## Supressões

```php
$page = $despacho->suppressions->list([
    'email' => 'joao@exemplo.com.br',
    'reason' => 'hard_bounce', // hard_bounce | soft_bounce | complaint | manual
    'limit' => 50,             // 1 a 100; padrão 50
]);

$despacho->suppressions->create(['email' => 'joao@exemplo.com.br']);

$despacho->suppressions->delete('joao@exemplo.com.br');

// Supressão criada por reclamação de spam só sai com confirmação explícita;
// sem ela, a API responde com o erro "conflict".
$despacho->suppressions->delete('joao@exemplo.com.br', confirm: true);
```

Toda remoção fica registrada em auditoria.

## Webhooks (endpoints)

```php
$webhook = $despacho->webhooks->create([
    'url' => 'https://suaapp.com.br/webhooks/despacho',
    'events' => ['email.delivered', 'email.bounced', 'email.complained'],
]);

// O segredo de assinatura só é devolvido aqui, uma única vez. Guarde-o.
$secret = $webhook['secret']; // whsec_...

$despacho->webhooks->list(); // ['data' => [...]]
$despacho->webhooks->update($webhook['id'], ['events' => ['email.bounced']]);
$despacho->webhooks->update($webhook['id'], ['active' => true]); // reativa um endpoint desativado por falhas
$despacho->webhooks->delete($webhook['id']);
```

Eventos disponíveis: `email.sent`, `email.delivered`, `email.delivery_delayed`, `email.bounced`,
`email.complained`, `email.opened`, `email.clicked` e `email.failed`.

## Tratamento de erros

Toda exceção do SDK estende `\Despacho\Exception\DespachoException`.

- `\Despacho\Exception\ApiException`: a API respondeu com erro. Há uma subclasse para cada `code`.
- `\Despacho\Exception\NetworkException`: não houve resposta (DNS, conexão, timeout), mesmo depois das retentativas.
- `\Despacho\Exception\WebhookVerificationException`: a assinatura de um webhook não pôde ser verificada.

```php
use Despacho\Exception\ApiException;
use Despacho\Exception\DomainNotVerifiedException;
use Despacho\Exception\NetworkException;
use Despacho\Exception\RateLimitedException;

try {
    $despacho->emails->send([...]);
} catch (DomainNotVerifiedException $e) {
    // O domínio do "from" ainda não foi verificado.
} catch (RateLimitedException $e) {
    $e->getRetryAfter(); // segundos até poder tentar de novo (ou null)
} catch (ApiException $e) {
    $e->getErrorCode();  // "invalid_request", "quota_exceeded"...
    $e->getStatus();     // status HTTP
    $e->getMessage();    // explicação em português, como veio da API
    $e->getRequestId();  // "req_..."; informe ao suporte
    $e->getRetryAfter(); // segundos do cabeçalho Retry-After, ou null
    $e->getDetails();    // dados extras do erro (campo "details"), ou null
    $e->getType();       // URL da página de documentação do erro, ou null
} catch (NetworkException $e) {
    // A API não respondeu. O e-mail pode ou não ter sido aceito: repita com a MESMA idempotency_key.
}
```

| `code`                      | HTTP | Exceção                            |
| --------------------------- | ---- | ---------------------------------- |
| `invalid_request`           | 400  | `InvalidRequestException`          |
| `unauthorized`              | 401  | `UnauthorizedException`            |
| `forbidden_scope`           | 403  | `ForbiddenScopeException`          |
| `domain_not_verified`       | 403  | `DomainNotVerifiedException`       |
| `account_paused`            | 403  | `AccountPausedException`           |
| `plan_required`             | 403  | `PlanRequiredException`            |
| `not_found`                 | 404  | `NotFoundException`                |
| `idempotency_conflict`      | 409  | `IdempotencyConflictException`     |
| `conflict`                  | 409  | `ConflictException`                |
| `payload_too_large`         | 413  | `PayloadTooLargeException`         |
| `all_recipients_suppressed` | 422  | `AllRecipientsSuppressedException` |
| `rate_limited`              | 429  | `RateLimitedException`             |
| `daily_limit_reached`       | 429  | `DailyLimitReachedException`       |
| `quota_exceeded`            | 429  | `QuotaExceededException`           |
| `spend_limit_reached`       | 429  | `SpendLimitReachedException`       |
| `internal_error`            | 500  | `InternalErrorException`           |

Todas ficam no namespace `Despacho\Exception`. Um `code` que esta versão do SDK ainda não conhece chega como
`ApiException` pura, com o código original em `getErrorCode()`. Se a resposta de erro não vier no formato da
API (por exemplo, um 502 de um proxy no caminho), o código é `unknown_error`; se uma resposta de sucesso
vier com um corpo que não é JSON, o código é `invalid_response`.

## Retentativas e idempotência

O SDK repete a requisição sozinho, até 3 vezes além da primeira tentativa (`max_retries`), quando:

- a API responde `429` com o código `rate_limited`;
- a API responde `5xx`;
- não há resposta (erro de rede ou timeout).

A espera entre tentativas é exponencial com variação aleatória (até 0,5 s, 1 s, 2 s, no máximo 8 s). Se a
resposta trouxer `Retry-After`, vale o que a API pediu. Erros `4xx` (fora o 429) nunca são repetidos: repetir
não muda o resultado.

Três detalhes de comportamento:

- **Espera longa não trava o seu processo.** Se o `Retry-After` for maior que `max_retry_delay` (30 s por
  padrão), o SDK lança a exceção na hora; o valor fica em `getRetryAfter()` para você reagendar.
- **Limites de plano não são repetidos.** `daily_limit_reached`, `quota_exceeded` e `spend_limit_reached`
  também são `429`, mas esperar alguns segundos não resolve; a exceção sai na primeira resposta.
- **Criações sem chave de idempotência só são repetidas em `429`.** `domains->create()` e
  `webhooks->create()` não são repetidas depois de um `5xx` ou de um erro de rede, porque a primeira
  tentativa pode ter dado certo e a repetição criaria um registro duplicado (no caso do webhook, um segundo
  endpoint, com outro segredo).

### Idempotência no envio

Todo `emails->send()` vai com o cabeçalho `Idempotency-Key`, e as retentativas automáticas reutilizam a mesma
chave e o mesmo corpo. Assim, se a primeira tentativa chegou à API mas a resposta se perdeu, a retentativa
recebe a mesma resposta e **nenhum e-mail é enviado duas vezes**.

- Sem `idempotency_key`, o SDK gera uma chave aleatória por chamada. Isso protege as retentativas do
  próprio SDK.
- Com a sua chave (`['idempotency_key' => 'signup-7f3a']`), você também fica protegido quando o **seu**
  código repete a chamada: um job que roda de novo, um clique duplo, um deploy no meio do envio. Use um
  valor que identifique o evento de negócio (`"pedido-123-confirmacao"`), com até 255 caracteres ASCII.
- A chave vale por 24 horas. Mesma chave com o mesmo corpo devolve a mesma resposta; mesma chave com corpo
  diferente lança `IdempotencyConflictException`.

## Verificação de webhooks

Cada entrega chega com três cabeçalhos: `webhook-id`, `webhook-timestamp` e `webhook-signature`. Verifique a
assinatura antes de confiar no conteúdo:

```php
use Despacho\Exception\WebhookVerificationException;
use Despacho\Webhook;

$payload = file_get_contents('php://input'); // o corpo BRUTO, exatamente como chegou
$headers = getallheaders();                   // ou $_SERVER

try {
    $event = Webhook::verify($payload, $headers, getenv('DESPACHO_WEBHOOK_SECRET'));
} catch (WebhookVerificationException $e) {
    http_response_code(400);
    exit;
}

switch ($event['type']) {
    case 'email.bounced':
        $event['data']['email_id'];
        $event['data']['to'];
        $event['data']['bounce']['type']; // ex.: "hard"
        break;
    case 'email.complained':
        // ...
        break;
}

http_response_code(204);
```

Assinatura completa: `Webhook::verify(string $payload, array $headers, string $secret, int $toleranceSeconds = 300): array`.
Devolve o evento decodificado ou lança `WebhookVerificationException`; `getReason()` diz o motivo
(`missing_headers`, `timestamp_out_of_tolerance`, `signature_mismatch`, `invalid_secret` ou `invalid_payload`).

O que você precisa saber:

- **Use o corpo bruto.** A assinatura cobre os bytes recebidos. Se você decodificar o JSON e codificar de
  novo, a verificação falha.
- **Tolerância de 5 minutos.** Entregas com timestamp mais antigo (ou mais adiantado) que isso são
  recusadas, o que impede que alguém capture uma entrega e a repita depois. Mantenha o relógio do servidor
  sincronizado.
- **Deduplique pelo `webhook-id`.** Ele é o mesmo em todas as retentativas de um evento. Guarde os ids já
  processados e ignore os repetidos.
- **Responda rápido.** Sucesso é qualquer `2xx` em até 10 segundos; trabalho pesado vai para uma fila. Se a
  entrega falhar, o Despacho tenta de novo em 1 min, 5 min, 30 min, 2 h e 12 h.
- Os nomes dos cabeçalhos são comparados sem diferenciar maiúsculas de minúsculas, os valores podem ser
  strings ou listas (formato do Symfony e do Laravel), e a comparação da assinatura é em tempo constante.
  Quando o cabeçalho traz várias assinaturas separadas por espaço, basta uma conferir.

Para testar o seu handler, `Webhook::sign($payload, $id, $timestamp, $secret)` gera o valor do cabeçalho
`webhook-signature`.

## Laravel

O SDK não depende do Laravel, mas se encaixa nele em poucos passos.

### 1. Configuração

`.env`:

```dotenv
DESPACHO_API_KEY=dp_live_...
DESPACHO_WEBHOOK_SECRET=whsec_...
```

`config/services.php`:

```php
'despacho' => [
    'key' => env('DESPACHO_API_KEY'),
    'webhook_secret' => env('DESPACHO_WEBHOOK_SECRET'),
    'base_url' => env('DESPACHO_BASE_URL'), // opcional
],
```

### 2. Service provider

`app/Providers/DespachoServiceProvider.php`:

```php
<?php

namespace App\Providers;

use Despacho\Despacho;
use Illuminate\Support\ServiceProvider;

class DespachoServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Despacho::class, function () {
            return new Despacho(
                (string) config('services.despacho.key'),
                array_filter(['base_url' => config('services.despacho.base_url')]),
            );
        });
    }
}
```

Registre o provider em `bootstrap/providers.php` (Laravel 11 ou superior) ou no array `providers` de
`config/app.php` (Laravel 10). A partir daí, peça `Despacho` por injeção de dependência em qualquer lugar.

### 3. Enviar sem Mailable

Você não precisa de `Mailable` nem do driver de e-mail do Laravel: renderize a view e chame a API. Faça isso
dentro de um job em fila, para a requisição do usuário não esperar a chamada HTTP:

```php
<?php

namespace App\Jobs;

use App\Models\User;
use Despacho\Despacho;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SendWelcomeEmail implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(public User $user)
    {
    }

    public function handle(Despacho $despacho): void
    {
        $despacho->emails->send([
            'from' => 'Zarpa <no-reply@zarpa.app>',
            'to' => [$this->user->email],
            'subject' => 'Bem-vindo à Zarpa',
            'html' => view('emails.welcome', ['user' => $this->user])->render(),
            'tags' => ['tipo' => 'boas-vindas'],
        ], [
            // A mesma chave em todas as tentativas do job: se o job rodar de novo, o e-mail não sai duas vezes.
            'idempotency_key' => 'welcome-' . $this->user->id,
        ]);
    }
}
```

```php
SendWelcomeEmail::dispatch($user);
```

Observações sobre esse fluxo:

- O SDK já repete falhas temporárias dentro do `handle()`. Se ainda assim sair uma exceção, a fila do
  Laravel roda o job de novo, e a `idempotency_key` fixa garante um único envio (a chave vale 24 horas).
- Erros definitivos (`InvalidRequestException`, `DomainNotVerifiedException`, `AllRecipientsSuppressedException`)
  não melhoram com repetição. Capture-os e chame `$this->fail($e)` para não gastar tentativas.
- Este pacote não registra um driver para `Mail::to(...)->send(...)`: `Mailable`, `Notification` por e-mail e
  `Mail::fake()` continuam passando pelo mailer configurado no Laravel, não por este SDK.

### 4. Receber webhooks

`routes/api.php`:

```php
use App\Http\Controllers\DespachoWebhookController;

Route::post('/webhooks/despacho', DespachoWebhookController::class);
```

Rotas em `routes/api.php` ganham o prefixo `/api` (a URL fica `https://suaapp.com.br/api/webhooks/despacho`) e
não passam pela verificação de CSRF. No Laravel 11 ou superior, esse arquivo é criado com
`php artisan install:api`. Se preferir `routes/web.php`, exclua a rota da verificação de CSRF.

`app/Http/Controllers/DespachoWebhookController.php`:

```php
<?php

namespace App\Http\Controllers;

use Despacho\Exception\WebhookVerificationException;
use Despacho\Webhook;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

class DespachoWebhookController extends Controller
{
    public function __invoke(Request $request): Response
    {
        try {
            $event = Webhook::verify(
                $request->getContent(),      // corpo bruto; não use $request->all()
                $request->headers->all(),
                (string) config('services.despacho.webhook_secret'),
            );
        } catch (WebhookVerificationException $e) {
            return response('Assinatura inválida.', 400);
        }

        // O webhook-id é o mesmo em todas as retentativas: processe cada evento uma vez só.
        $firstTime = Cache::add('despacho:webhook:' . $request->header('webhook-id'), true, now()->addDays(2));
        if (! $firstTime) {
            return response()->noContent();
        }

        match ($event['type']) {
            'email.bounced' => $this->handleBounce($event['data']),
            'email.complained' => $this->handleComplaint($event['data']),
            default => null,
        };

        return response()->noContent();
    }

    private function handleBounce(array $data): void
    {
        // Ex.: marcar $data['to'] como e-mail inválido no cadastro.
    }

    private function handleComplaint(array $data): void
    {
        // Ex.: parar de enviar para $data['to'].
    }
}
```

## Testes na sua aplicação

Para testar o seu código sem chamar a API, injete um transporte falso pela opção `http_client`:

```php
use Despacho\Despacho;
use Despacho\Http\HttpClientInterface;
use Despacho\Http\Response;

$fake = new class implements HttpClientInterface {
    public array $requests = [];

    public function send(string $method, string $url, array $headers, ?string $body, float $timeout): Response
    {
        $this->requests[] = compact('method', 'url', 'headers', 'body');

        return new Response(202, [], '{"id":"msg_teste","status":"queued","suppressed":[]}');
    }
};

$despacho = new Despacho('dp_test_qualquer', ['http_client' => $fake]);
```

Uma implementação de `HttpClientInterface` faz **uma** tentativa por chamada, devolve qualquer status HTTP
como `Response` (sem lançar exceção em 4xx/5xx) e lança `NetworkException` quando não há resposta. As
retentativas ficam por conta do SDK.

## Desenvolvimento do SDK

```bash
composer install
composer test
```

Sem PHP na máquina, use Docker:

```bash
docker run --rm -u "$(id -u):$(id -g)" -e COMPOSER_HOME=/tmp/composer -v "$PWD":/app -w /app composer:2 composer install
docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/app -w /app php:8.1-cli vendor/bin/phpunit
docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/app -w /app php:8.3-cli vendor/bin/phpunit
```

Os testes usam um transporte falso e não acessam a rede. O verificador de webhooks é testado contra o vetor
público da especificação Standard Webhooks.

## Publicação

O SDK é desenvolvido no repositório principal do serviço e chega ao Packagist por um repositório espelho
público, que recebe uma cópia desta pasta a cada versão. O espelho não aceita pull requests: relate
problemas e sugestões em <suporte@despacho.dev.br>.

Para publicar uma versão (ação do dono do projeto, no repositório principal):

1. Atualize `Despacho::VERSION` em `src/Despacho.php` e faça o commit.
2. Rode `composer validate --strict` e os testes.
3. Rode `scripts/publica-sdk-php.sh USUARIO/despacho-php`. O roteiro copia a pasta para o espelho, cria a
   tag `vX.Y.Z` e envia. O Packagist lê as tags; não coloque o campo `version` no `composer.json`.

Versionamento semântico: enquanto estiver em `0.x`, mudanças incompatíveis sobem o número do meio.

## Licença

MIT. Veja [LICENSE](LICENSE).
