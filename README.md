# Sistema Assíncrono de Cancelamento de Eventos (Queue-Based Load Leveling)

Serviço de back-end desenvolvido para lidar com picos extremos de cancelamento de eventos — como o cancelamento repentino de um show com **30.000 ingressos vendidos** — sem derrubar ou sobrecarregar o provedor externo de e-mail.

> **Nota:** Este é o meu primeiro projeto em PHP, construído com foco em aplicar na prática a concorrência segura em banco de dados e mensageria assíncrona usando **Queue-Based Load Leveling**.

---

## O Problema e a Solução

Imagine que um show com 30 mil pessoas precisou ser cancelado e todos os compradores devem ser avisados por e-mail. Se a API tentasse disparar 30.000 chamadas HTTP síncronas durante a requisição do administrador:

1. A requisição daria _timeout_ muito antes de terminar.
2. O provedor externo de e-mail sofreria um pico abrupto de requisições, retornando erros `429 Too Many Requests` ou `503 Service Unavailable` e perdendo notificações.

**Como este projeto resolve isso:** aplicando o padrão **Queue-Based Load Leveling** (Nivelamento de Carga Baseado em Fila). A API HTTP recebe o cancelamento, marca o evento no banco, enfileira as 30.000 notificações em lotes no **RabbitMQ** e devolve **`202 Accepted`** imediatamente. Do outro lado, workers isolados consomem a fila em ritmo controlado (`prefetch`), protegendo o serviço de e-mail, garantindo entrega idempotente e tratando falhas automaticamente com **Retry** e **DLQ (Dead Letter Queue)**.

> Fazer o fluxo dessa arquiteura num diagrama(esse pode ser mais simples) - mesma coisa do fluxo de dados

---

## Arquitetura do Sistema

O projeto segue uma **arquitetura em camadas desacoplada** (`Application`, `Infrastructure` e `Presentation`):

- **`Application`**: concentra DTOs, interfaces (contratos) e casos de uso (`CancelEventUseCase` e `ProcessCancellationNotificationUseCase`). Não conhece PDO, cURL nem RabbitMQ.
- **`Infrastructure`**: implementa os contratos usando PostgreSQL (`PDO`), RabbitMQ (`php-amqplib`) e HTTP (`cURL`).
- **`Presentation`**: entrypoints da aplicação (`CancelEventController` / `public/index.php` para HTTP e `CancellationQueueConsumer` / `bin/worker.php` para CLI).

### Fluxo de Dados

![Fluxo api e worker](./.github/assets/fluxo-api-e-worker.png)

---

## Topologia de Mensageria (RabbitMQ)

- `notifications.main.ex` -> `notifications.main`: fila principal que recebe os lotes de notificação.
- `notifications.retry.ex` -> `notifications.retry`: fila de espera com TTL de 15 segundos; após expirar, a mensagem volta automaticamente para a fila principal.
- `notifications.dlq:` fila de quarentena para mensagens que falharam 3 vezes (contadas através do cabeçalho AMQP `x-death`).

---

## Stack de Tecnologias

- **Linguagem & Runtime:** PHP 8.4 (FPM + CLI) sem frameworks, com injeção de dependências manual e tipagem estrita (`declare(strict_types=1)`).
- **Mensageria:** RabbitMQ 3.13 (`management-alpine`) com `php-amqplib` (publicação em lote, `basic_qos` prefetch, Retry TTL e DLQ).
- **Banco de Dados:** PostgreSQL 16 (`alpine`) via `PDO`, paginação por cursor, índice parcial e travas atômicas de idempotência (`INSERT ... ON CONFLICT DO NOTHING`).
- **Servidor Web:** Nginx (alpine) atuando como proxy reverso FastCGI para o PHP-FPM.
- **Simulação de Provedor HTTP:** WireMock 3.9.1 (simula a API externa de envio de e-mail via `cURL` nativo com latência controlada).
- **Infraestrutura:** Docker e Docker Compose.

## Estrutura de Contêineres (Docker)

| Serviço  | Imagem / Origem                      | Função                                                    | Porta Host   |
| -------- | ------------------------------------ | --------------------------------------------------------- | ------------ |
| nginx    | nginx:alpine                         | Roteia requisições HTTP para public/index.php             | 8000         |
| php      | cancelamento-php:latest (Dockerfile) | Executa a API HTTP via PHP-FPM                            | —            |
| worker   | cancelamento-php:latest (Dockerfile) | Consome a fila em loop (4 réplicas com prefetch 10)       | —            |
| postgres | postgres:16-alpine                   | Armazena eventos, ingressos e notification_logs           | 5432         |
| rabbitmq | rabbitmq:3.13-management-alpine      | Gerencia exchanges, filas, retry e DLQ                    | 5672 / 15672 |
| wiremock | wiremock/wiremock:3.9.1              | Simula a API externa de e-mail (POST /cancellation-email) | 8089         |

> Você pode ver tudo isso no arquivo do **docker-compose.yml**

---

## Como Rodar o Projeto

**1. Subir os contêineres**

```bash
   docker compose up --build -d
```

**2. Instalar dependências**

```bash
   docker compose exec php composer install
```

**3. Acompanhar os logs dos workers**

```bash
   docker compose logs -f worker
```

**4. Disparar o cancelamento de um evento**

```bash
   curl -i -X POST http://localhost:8000/events/{id}/cancel
```

> O evento com id 334 já ta seedado com 30 mil tickets ativos - dá uma olhada no arquivo database/init.sql

**Resposta esperada:**

```json
HTTP/1.1 202 Accepted
{
  "status": "accepted",
  "event_id": 1,
  "queued": 30000
}
```

---

## Inspeção do Banco de Dados e das Filas

**Verificar eventos ativos e contagem de ingressos no PostgreSQL**

```bash
docker compose exec postgres psql -U postgres -d events_db -c "SELECT id, status FROM events; SELECT status, COUNT(*) FROM tickets GROUP BY status;"
```

**Contar notificações por status (SENT, PROCESSING, etc.)**

```bash
docker compose exec postgres psql -U postgres -d events_db -c "SELECT status, COUNT(*) FROM notification_logs GROUP BY status;"
```

**Acompanhar as filas do RabbitMQ**

- **Painel Web:** http://localhost:15672

  > **usuário:** guest / **senha:** guest

- **Via terminal:**
  ```bash
  docker compose exec rabbitmq rabbitmqctl list_queues name messages_ready messages_unacknowledged
  ```

---

## Configuração e Uso do WireMock

O stub fica em `wiremock/mappings/send-cancellation-email.json` e responde `202 Accepted` com 50ms de latência simulada (`fixedDelayMilliseconds`) para emular uma API real na rede:

```json
{
  "request": {
    "method": "POST",
    "urlPath": "/cancellation-email"
  },
  "response": {
    "status": 202,
    "fixedDelayMilliseconds": 50,
    "headers": {
      "Content-Type": "application/json"
    },
    "jsonBody": {
      "status": "queued",
      "message": "E-mail aceito para processamento"
    }
  }
}
```

### Comandos úteis do WireMock

**Contar quantos `POST /cancellation-email` chegaram:**

```bash
   curl -s -X POST http://localhost:8089/__admin/requests/count \
   -H "Content-Type: application/json" \
   -d '{"method":"POST","urlPath":"/cancellation-email"}'
```

**Limpar o histórico de requisições (antes de um novo teste):**

```bash
   curl -X DELETE http://localhost:8089/__admin/requests
```

**Ver logs no terminal:**

```bash
   docker compose logs -f wiremock
```

> pode ver no próprio docker se quiser - também se quiser ver todos logs (até os que dão certo), ativa o verbose no arquivo do wiremock.

---

## Cenários de Teste

**1. Teste de Idempotência na API (concorrência HTTP)**

Dispara 10 requisições simultâneas para o mesmo evento — apenas a primeira deve retornar `202` (se estiver `ACTIVE`) e as demais `409 Conflict`, sem duplicar registros no banco:

```bash
seq 1 10 | xargs -n1 -P10 -I{} curl -s -o /dev/null -w "%{http_code}\n" -X POST http://localhost:8000/events/1/cancel
```

**2. Teste de Falha (503), Retry com TTL e Quarentena (DLQ)**

- Limpe o histórico do WireMock (`curl -X DELETE http://localhost:8089/__admin/requests`).
- Em `wiremock/mappings/send-cancellation-email.json`, altere `"status": 202` para `"status": 503`.
- Recrie o contêiner para aplicar o stub:
  ```bash
     docker compose up -d --force-recreate wiremock
  ```
- Ao disparar um cancelamento, o worker falhará no `HttpNotifierGateway`, removerá a trava `PROCESSING` no PostgreSQL, enviará `NACK` e a mensagem passará 3 vezes pela fila `notifications.retry` (15s de espera por tentativa) antes de cair definitivamente na `notifications.dlq`.

**3. Resetar o ambiente completo (banco e filas):**

```bash
docker compose down -v && docker compose up -d
```
