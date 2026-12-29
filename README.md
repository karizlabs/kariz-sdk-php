# `karizlabs/kariz-sdk-php`

The official KARIZ Queue client for PHP. Publish messages, run workers, manage queues, and inspect or redrive dead letters.

- **PHP:** 8.1 or newer
- **Extensions:** `grpc`
- **Transport:** gRPC with TLS; local endpoints use insecure gRPC
- **Delivery:** at least once, with retries and dead-letter support

## Install

```bash
pecl install grpc   # then add "extension=grpc" to php.ini
composer require karizlabs/kariz-sdk-php
```

## Quick start

Create a queue in KARIZ or with `$queue->create()` (requires the `queue:create` scope), then publish and consume:

```php
<?php

require 'vendor/autoload.php';

use Kariz\Kariz;

$kariz = new Kariz('YOUR_KARIZ_API_KEY'); // or set KARIZ_API_KEY
$queue = $kariz->queue('welcome-emails');

$queue->send(['to' => 'user@example.com', 'template' => 'welcome']);

$queue->consume(function ($message) {
    sendEmail($message->data); // your application code
});
```

Replace the placeholder with your API key; never commit a real key to source control. The queue must exist before publishing or consuming. `consume()` runs until stopped (Ctrl+C / SIGTERM) and is meant for command line workers, not web requests.

## Authentication

Create an API key and configure its permissions in the KARIZ platform, then pass that key to the SDK. The SDK does not create API keys or configure permissions. Assign the scopes your application needs:

| Operation | Scope |
| --- | --- |
| Publish messages | `queue:publish` |
| Consume messages and settle by ID | `queue:consume` |
| Create a queue | `queue:create` |
| Manage queues and dead letters | `queue:manage` |

```php
// Explicit key:
$kariz = new Kariz('YOUR_KARIZ_API_KEY');

// Or from environment (KARIZ_API_KEY), with optional endpoint override
// (KARIZ_URL, then KARIZ_QUEUE_URL, then kariz.net:443):
$kariz = new Kariz();
```

## Publishing messages

`send()` accepts arrays/objects (encoded as JSON) or strings (text):

```php
$result = $queue->send(
    ['orderId' => 'order-42'],
    [
        'messageId' => 'order-42',       // Stable ID makes retries idempotent
        'groupId' => 'customer-7',       // Messages in a group are delivered one at a time, in order
        'delaySeconds' => 60,            // Or use scheduledAt: new DateTimeImmutable(...)
        'maxAttempts' => 5,
        'headers' => ['source' => 'web'],
    ],
);

echo $result->messageId;
var_dump($result->duplicate);
```

If omitted, `messageId` is generated. Reusing the same `messageId` with the same content is a no-op (`duplicate` is true); reusing it with different content is rejected.

## Consuming messages

Returning from a handler acknowledges the message. Throwing retries it; after the queue's maximum attempts, it moves to dead letters. Throw `Kariz\NonRetryableException` to skip retries:

```php
use Kariz\NonRetryableException;

$queue->consume(function ($message) {
    if (empty($message->data['email'])) {
        throw new NonRetryableException('email is required');
    }

    sendEmail($message->data);
}, [
    'onError' => fn (\Throwable $e) => error_log($e->getMessage()),
]);
```

Delivery is **at least once**: a message can be delivered more than once, so make handlers safe to repeat. Use `$message->id` and `$message->attempt` to identify deliveries.

`consume()` options: `autoAck` (default `true`), `maxMessages`, `maxSeconds`, `pollSeconds`, `onError`, `shouldStop`.

### Manual acknowledgement

Set `autoAck => false` to settle messages yourself:

```php
$queue->consume(function ($message) {
    doWork($message->data);
    $message->ack();
    // Or: $message->nack(retryable: false, errorCode: 'bad_input', errorMessage: '...');
}, ['autoAck' => false]);
```

For long-running handlers, call `$message->extendLease()` while working to extend the lease. PHP workers run one message at a time and cannot renew leases in the background, so renew from inside the handler for jobs that may exceed the queue's visibility timeout.

To settle from another process, use the message ID:

```php
$queue->ack($messageId);
$queue->nack($messageId, retryable: false, errorCode: 'invalid_message');
$queue->extendLease($messageId);
```

Acknowledging by ID can settle a message even after its lease expires and it is delivered elsewhere. Make processing idempotent.

## Queue management

Queue information, updates, pause/resume, deletion, and dead-letter operations require `queue:manage`. Creating a queue requires `queue:create`.

```php
$queue = $kariz->queue('welcome-emails');

$queue->create(); // Fails with already_exists if the queue exists
$stats = $queue->info();
echo $stats->ready, ' ', $stats->inFlight, PHP_EOL;

$queue->update(maxAttempts: 5, visibilityTimeoutSeconds: 120);
$queue->pause();
$queue->resume();
$queue->delete(); // Deletion completes in the background

foreach ($kariz->queues() as $item) {
    echo $item->name, ' ', $item->status, PHP_EOL;
}
```

`maxAttempts` (1–50) is the number of delivery attempts before a message moves to dead letters. `visibilityTimeoutSeconds` (1–43200) is how long a delivered message is hidden from other workers. Updates apply to messages and deliveries made after the change.

### Dead letters

Inspect dead-lettered messages and redrive them for another set of attempts:

```php
foreach ($queue->deadLetters() as $dead) {
    echo $dead->messageId, ' ', $dead->lastErrorMessage, PHP_EOL;
}

$dead = $queue->deadLetter('order-42'); // Includes decoded data and raw body
print_r($dead->data);
echo $dead->body;

$queue->redrive(['order-42']); // Or: $queue->redrive(['all' => true]); / $queue->redriveAll();
```

## Result types

Public results are plain PHP objects (not protobuf classes), with `public readonly` properties and matching getters. Timestamps (`createdAt`, `deadLetteredAt`, `leaseUntil`) are `DateTimeImmutable` in UTC.

| Method | Returns |
| --- | --- |
| `send()` | `Kariz\SendResult` (`messageId`, `duplicate`) |
| `info()` | `Kariz\QueueStats` (`name`, `status`, `maxAttempts`, `visibilityTimeoutSeconds`, `createdAt`, `ready`, `delayed`, `inFlight`, `deadLettered`) |
| `update()` / `queues()` | `Kariz\QueueInfo` (`name`, `status`, `maxAttempts`, `visibilityTimeoutSeconds`, `createdAt`) |
| `deadLetters()` | `Kariz\DeadLetter` |
| `deadLetter()` | `Kariz\DeadLetterWithData` (extends `Kariz\DeadLetter`, adds `data`, `body`) |
| `extendLease()` | `Kariz\LeaseResult` (`accepted`, `leaseUntil`) |
| `ack()` / `nack()` / `redrive()` | `string` / `bool` / `int` |

`Message` in a consumer exposes `id`, `data`, `body`, `contentType`, `headers`, `attempt`, and `groupId`.

## Errors

Errors throw `Kariz\KarizException` with an `errorCode`, such as `permission_denied`, `invalid_argument`, `already_exists`, `payload_too_large`, `unavailable`, or `timeout`.

```php
use Kariz\KarizException;

try {
    $queue->send(['id' => 1]);
} catch (KarizException $e) {
    echo $e->errorCode, ': ', $e->getMessage(), PHP_EOL;
}
```

## Development

```bash
composer install
composer run lint
composer test
```

The integration test requires a running KARIZ Queue endpoint and an API key:

```bash
KARIZ_TEST_URL=localhost:3002 KARIZ_TEST_KEY=your-key php tests/integration.php
```

## License

This package is licensed under the [Apache License, Version 2.0](./LICENSE).

## Links

- [KARIZ](https://kariz.net)
- [Source code](https://github.com/karizlabs/kariz-sdk-php)
