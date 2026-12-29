<?php

declare(strict_types=1);

namespace Kariz;

use Google\Protobuf\Timestamp;
use Kariz\Queue\V1 as V1;

class Queue
{
    private const QUEUE_NAME = '/^[A-Za-z0-9._-]{1,80}$/';

    public function __construct(private readonly Transport $transport, public readonly string $name)
    {
        if (!preg_match(self::QUEUE_NAME, $name)) {
            throw new KarizException('invalid_argument', 'queue name must be 1 to 80 characters: letters, digits, dot, underscore, hyphen');
        }
    }

    private function call(string $method, array $fields): object
    {
        $request = 'Kariz\\Queue\\V1\\' . $method . 'Request';
        $response = $method === 'UpdateQueue' ? V1\QueueInfo::class : 'Kariz\\Queue\\V1\\' . $method . 'Response';

        return $this->transport->unary($method, new $request($fields), $response);
    }

    /** Creates the queue explicitly. Fails with already_exists when the name is taken. Needs queue:create. */
    public function create(): void
    {
        $this->call('CreateQueue', ['name' => $this->name]);
    }

    /**
     * Publishes a message. Arrays/objects are encoded as JSON, strings as text.
     * Pass contentType for custom/binary payloads.
     * Options: messageId, groupId, delaySeconds, scheduledAt (\DateTimeInterface), maxAttempts, headers, contentType.
     */
    public function send(mixed $data, array $options = []): SendResult
    {
        if (isset($options['delaySeconds']) && isset($options['scheduledAt'])) {
            throw new KarizException('invalid_argument', 'use delaySeconds or scheduledAt, not both');
        }
        if (isset($options['messageId'])) {
            if (!is_string($options['messageId'])) {
                throw new KarizException('invalid_argument', 'messageId must be 1 to 255 characters');
            }
            Codec::requireMessageId($options['messageId']);
        }
        if (array_key_exists('groupId', $options) && !is_string($options['groupId'])) {
            throw new KarizException('invalid_argument', 'groupId must be a string');
        }
        if (isset($options['delaySeconds'])) {
            $delay = $options['delaySeconds'];
            if (!is_int($delay) || $delay < 0) {
                throw new KarizException('invalid_argument', 'delaySeconds must be a non-negative integer');
            }
        }
        if (isset($options['maxAttempts'])) {
            $max = $options['maxAttempts'];
            if (!is_int($max) || $max < 1 || $max > 50) {
                throw new KarizException('invalid_argument', 'maxAttempts must be an integer from 1 to 50');
            }
        }
        if (isset($options['contentType']) && !is_string($options['contentType'])) {
            throw new KarizException('invalid_argument', 'contentType must be a string');
        }
        if (isset($options['headers'])) {
            if (!is_array($options['headers'])) {
                throw new KarizException('invalid_argument', 'headers must be an array of string values');
            }
            foreach ($options['headers'] as $key => $value) {
                if (!is_string($key) || !is_string($value)) {
                    throw new KarizException('invalid_argument', 'headers must be an array of string values');
                }
            }
        }

        [$payload, $contentType] = Codec::encode($data, $options['contentType'] ?? null);
        $fields = [
            'queue' => $this->name,
            'payload' => $payload,
            'content_type' => $contentType,
            'message_id' => $options['messageId'] ?? bin2hex(random_bytes(16)),
            'group_id' => $options['groupId'] ?? '',
            'delay_seconds' => $options['delaySeconds'] ?? 0,
            'headers' => $options['headers'] ?? [],
        ];
        if (isset($options['maxAttempts'])) {
            $fields['max_attempts'] = $options['maxAttempts'];
        }
        if (isset($options['scheduledAt'])) {
            $scheduled = $options['scheduledAt'];
            if (!$scheduled instanceof \DateTimeInterface) {
                throw new KarizException('invalid_argument', 'scheduledAt must be a DateTimeInterface');
            }
            // Google\Protobuf\Timestamp::fromDateTime() is an instance method taking \DateTime.
            $timestamp = new Timestamp();
            $timestamp->fromDateTime(\DateTime::createFromInterface($scheduled));
            $fields['scheduled_at'] = $timestamp;
        }

        $response = $this->call('Publish', $fields);

        return new SendResult($response->getMessageId(), (bool) $response->getDuplicate());
    }

    /** Acknowledges a message by its ID, from any process. Needs queue:consume. */
    public function ack(string $messageId): string
    {
        Codec::requireMessageId($messageId);

        return $this->call('AckMessage', ['queue' => $this->name, 'message_id' => $messageId])->getState();
    }

    /** Returns false when the message is not in flight. */
    public function nack(string $messageId, bool $retryable = true, string $errorCode = '', string $errorMessage = ''): bool
    {
        Codec::requireMessageId($messageId);

        return (bool) $this->call('NackMessage', [
            'queue' => $this->name,
            'message_id' => $messageId,
            'retryable' => $retryable,
            'error_code' => Codec::limit($errorCode, 200),
            'error_message' => Codec::limit($errorMessage, 1000),
        ])->getAccepted();
    }

    /** Extends the lease once by the queue's visibility timeout. */
    public function extendLease(string $messageId): LeaseResult
    {
        Codec::requireMessageId($messageId);
        $response = $this->call('ExtendMessageLease', ['queue' => $this->name, 'message_id' => $messageId]);

        return new LeaseResult((bool) $response->getAccepted(), Time::fromUnixMs((int) $response->getLeaseUntilUnixMs()));
    }

    /** Needs queue:manage. */
    public function info(): QueueStats
    {
        $response = $this->call('GetQueue', ['queue' => $this->name]);
        $queue = $response->getQueue();

        return new QueueStats(
            $queue->getName(),
            $queue->getStatus(),
            (int) $queue->getMaxAttempts(),
            (int) $queue->getVisibilityTimeoutSeconds(),
            Time::fromUnixMs((int) $queue->getCreatedAtUnixMs()),
            (int) $response->getReady(),
            (int) $response->getDelayed(),
            (int) $response->getInFlight(),
            (int) $response->getDeadLettered(),
        );
    }

    public function update(?string $status = null, ?int $maxAttempts = null, ?int $visibilityTimeoutSeconds = null): QueueInfo
    {
        $fields = ['queue' => $this->name];
        if ($status !== null) {
            if (!in_array($status, ['active', 'paused'], true)) {
                throw new KarizException('invalid_argument', 'status must be "active" or "paused"');
            }
            $fields['status'] = $status;
        }
        if ($maxAttempts !== null) {
            if ($maxAttempts < 1 || $maxAttempts > 50) {
                throw new KarizException('invalid_argument', 'maxAttempts must be an integer from 1 to 50');
            }
            $fields['max_attempts'] = $maxAttempts;
        }
        if ($visibilityTimeoutSeconds !== null) {
            if ($visibilityTimeoutSeconds < 1 || $visibilityTimeoutSeconds > 43200) {
                throw new KarizException('invalid_argument', 'visibilityTimeoutSeconds must be an integer from 1 to 43200');
            }
            $fields['visibility_timeout_seconds'] = $visibilityTimeoutSeconds;
        }
        if (count($fields) === 1) {
            throw new KarizException('invalid_argument', 'update needs at least one option');
        }

        $queue = $this->call('UpdateQueue', $fields);

        return self::toQueueInfo($queue);
    }

    /** While paused, nothing is delivered and sending fails. Messages stay in the queue. */
    public function pause(): void
    {
        $this->update(status: 'paused');
    }

    public function resume(): void
    {
        $this->update(status: 'active');
    }

    /** Starts deletion of the queue and all its messages; it finishes in the background. */
    public function delete(): void
    {
        $this->call('DeleteQueue', ['queue' => $this->name]);
    }

    /** @return \Generator<DeadLetter> */
    public function deadLetters(int $pageSize = 0): \Generator
    {
        if ($pageSize < 0 || $pageSize > 100) {
            throw new KarizException('invalid_argument', 'pageSize must be an integer from 1 to 100');
        }
        $token = '';
        do {
            $page = $this->call('ListDeadLetters', ['queue' => $this->name, 'page_size' => $pageSize, 'page_token' => $token]);
            foreach ($page->getMessages() as $letter) {
                yield self::toDeadLetter($letter);
            }
            $token = $page->getNextPageToken();
        } while ($token !== '');
    }

    public function deadLetter(string $messageId): DeadLetterWithData
    {
        Codec::requireMessageId($messageId);
        $response = $this->call('GetDeadLetter', ['queue' => $this->name, 'message_id' => $messageId]);
        $letter = $response->getMessage();
        $body = $response->getPayload();
        $contentType = $letter->getContentType();
        try {
            $data = Codec::decode($body, $contentType);
        } catch (KarizException) {
            $data = $body;
        }

        return new DeadLetterWithData(
            $letter->getMessageId(),
            $letter->getGroupId(),
            $contentType,
            (int) $letter->getPayloadSize(),
            iterator_to_array($letter->getHeaders()),
            (int) $letter->getAttemptCount(),
            (int) $letter->getRedriveCount(),
            $letter->getLastErrorCode(),
            $letter->getLastErrorMessage(),
            Time::fromUnixMs((int) $letter->getDeadLetteredAtUnixMs()),
            Time::fromUnixMs((int) $letter->getCreatedAtUnixMs()),
            $data,
            $body,
        );
    }

    /**
     * Gives dead-lettered messages a new set of attempts. Returns how many were redriven.
     * @param string[]|array{all: bool} $options Message IDs, or ['all' => true].
     */
    public function redrive(array $options): int
    {
        if (($options['all'] ?? false) === true) {
            return $this->redriveAll();
        }
        $messageIds = array_is_list($options) ? $options : ($options['messageIds'] ?? $options['message_ids'] ?? null);
        if (!is_array($messageIds) || $messageIds === []) {
            throw new KarizException('invalid_argument', "redrive needs at least one message ID or ['all' => true]");
        }
        $total = 0;
        $chunk = [];
        foreach ($messageIds as $messageId) {
            if (!is_string($messageId)) {
                throw new KarizException('invalid_argument', 'messageId must be 1 to 255 characters');
            }
            Codec::requireMessageId($messageId);
            $chunk[] = $messageId;
            if (count($chunk) === 100) {
                $total += (int) $this->call('RedriveDeadLetters', ['queue' => $this->name, 'message_ids' => $chunk])->getRedriven();
                $chunk = [];
            }
        }
        if ($chunk !== []) {
            $total += (int) $this->call('RedriveDeadLetters', ['queue' => $this->name, 'message_ids' => $chunk])->getRedriven();
        }

        return $total;
    }

    public function redriveAll(): int
    {
        $total = 0;
        do {
            $response = $this->call('RedriveDeadLetters', ['queue' => $this->name, 'all' => true]);
            $total += (int) $response->getRedriven();
        } while ($response->getHasMore() && $response->getRedriven() > 0);

        return $total;
    }

    private static function toQueueInfo(V1\QueueInfo $queue): QueueInfo
    {
        return new QueueInfo(
            $queue->getName(),
            $queue->getStatus(),
            (int) $queue->getMaxAttempts(),
            (int) $queue->getVisibilityTimeoutSeconds(),
            Time::fromUnixMs((int) $queue->getCreatedAtUnixMs()),
        );
    }

    private static function toDeadLetter(V1\DeadLetter $letter): DeadLetter
    {
        return new DeadLetter(
            $letter->getMessageId(),
            $letter->getGroupId(),
            $letter->getContentType(),
            (int) $letter->getPayloadSize(),
            iterator_to_array($letter->getHeaders()),
            (int) $letter->getAttemptCount(),
            (int) $letter->getRedriveCount(),
            $letter->getLastErrorCode(),
            $letter->getLastErrorMessage(),
            Time::fromUnixMs((int) $letter->getDeadLetteredAtUnixMs()),
            Time::fromUnixMs((int) $letter->getCreatedAtUnixMs()),
        );
    }

    /**
     * Processes one message at a time and blocks. Returning acks, throwing nacks.
     * Run more processes for more throughput.
     * Options: autoAck, maxMessages, maxSeconds, pollSeconds, onError, shouldStop.
     */
    public function consume(callable $handler, array $options = []): void
    {
        Consumer::run($this->transport, $this, $this->name, $handler, $options);
    }
}
