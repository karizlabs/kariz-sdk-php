<?php

declare(strict_types=1);

namespace Kariz;

use Kariz\Queue\V1 as V1;

/** @internal */
final class Consumer
{
    /**
     * @param array{
     *   autoAck?: bool,
     *   maxMessages?: int,
     *   maxSeconds?: float|int,
     *   pollSeconds?: float|int,
     *   onError?: callable(\Throwable): void,
     *   shouldStop?: callable(): bool
     * } $options
     */
    public static function run(Transport $transport, Queue $queue, string $queueName, callable $handler, array $options = []): void
    {
        $autoAck = $options['autoAck'] ?? true;
        $maxMessages = (int) ($options['maxMessages'] ?? 0);
        $deadline = isset($options['maxSeconds']) ? microtime(true) + (float) $options['maxSeconds'] : INF;
        $pollSeconds = (float) ($options['pollSeconds'] ?? 30);
        $onError = $options['onError'] ?? fn (\Throwable $error) => error_log('kariz: ' . $error->getMessage());
        $shouldStop = $options['shouldStop'] ?? fn (): bool => false;
        $processed = 0;
        $stopping = false;
        $previous = [];

        if (function_exists('pcntl_signal')) {
            pcntl_async_signals(true);
            foreach ([SIGINT, SIGTERM] as $signal) {
                $previous[$signal] = pcntl_signal_get_handler($signal);
                pcntl_signal($signal, function () use (&$stopping): void {
                    $stopping = true;
                });
            }
        }

        $done = static function () use (&$processed, &$stopping, $maxMessages, $deadline, $shouldStop): bool {
            return $stopping || $shouldStop() || ($maxMessages > 0 && $processed >= $maxMessages) || microtime(true) >= $deadline;
        };

        try {
            while (!$done()) {
                $remaining = $deadline - microtime(true);
                $call = $transport->stream(max(0.5, min($pollSeconds, $remaining > 0 ? $remaining : 0.5)));
                $call->write(new V1\ConsumeRequest([
                    'subscribe' => new V1\Subscribe(['queue' => $queueName, 'prefetch' => 1]),
                ]));

                while (!$done() && ($response = $call->read()) !== null) {
                    $delivery = $response->getDelivery();
                    if ($delivery !== null) {
                        self::handle($queue, $delivery, $handler, (bool) $autoAck, $onError);
                        $processed++;
                    }
                }

                if ($done()) {
                    $call->cancel();
                    break;
                }

                $status = $call->getStatus();
                $code = $status->code ?? 0;
                if (in_array($code, [3, 5, 7, 16], true)) {
                    throw Transport::failure($status);
                }
                if (!in_array($code, [0, 4], true)) {
                    $onError(Transport::failure($status));
                    sleep(1);
                }
            }
        } finally {
            foreach ($previous as $signal => $original) {
                pcntl_signal($signal, $original);
            }
        }
    }

    /** @param callable(\Throwable): void $onError */
    private static function handle(Queue $queue, V1\Delivery $delivery, callable $handler, bool $autoAck, callable $onError): void
    {
        try {
            $body = $delivery->getPayload();
            $contentType = $delivery->getContentType();
            try {
                $data = Codec::decode($body, $contentType);
            } catch (KarizException $error) {
                $queue->nack($delivery->getMessageId(), false, 'invalid_payload', $error->getMessage());
                $onError($error);

                return;
            }

            $message = new Message(
                $queue,
                $delivery->getMessageId(),
                $delivery->getAttempt(),
                $delivery->getGroupId(),
                iterator_to_array($delivery->getHeaders()),
                $data,
                $body,
                $contentType,
            );

            try {
                $handler($message);
            } catch (\Throwable $error) {
                $message->nack(!$error instanceof NonRetryableException, 'handler_error', $error->getMessage());
                $onError($error);

                return;
            }

            if ($autoAck) {
                $message->ack();
            }
        } catch (KarizException $error) {
            $onError($error);
        }
    }
}
