<?php

declare(strict_types=1);

namespace Kariz;

class Message
{
    private bool $settled = false;

    public function __construct(
        private readonly Queue $queue,
        public readonly string $id,
        public readonly int $attempt,
        public readonly string $groupId,
        public readonly array $headers,
        public readonly mixed $data,
        public readonly string $body = '',
        public readonly string $contentType = '',
    ) {
    }

    public function getBody(): string
    {
        return $this->body;
    }

    public function getContentType(): string
    {
        return $this->contentType;
    }

    public function ack(): void
    {
        if (!$this->settled) {
            $this->queue->ack($this->id);
            $this->settled = true;
        }
    }

    public function nack(bool $retryable = true, string $errorCode = '', string $errorMessage = ''): void
    {
        if (!$this->settled) {
            if (!$this->queue->nack($this->id, $retryable, $errorCode, $errorMessage)) {
                throw new KarizException('failed_precondition', 'the message is not in flight');
            }
            $this->settled = true;
        }
    }

    /** PHP has no background threads: call this during long work. */
    public function extendLease(): void
    {
        if (!$this->settled) {
            $lease = $this->queue->extendLease($this->id);
            if (!$lease->accepted) {
                throw new KarizException('failed_precondition', 'the message is not in flight or its lease has expired');
            }
        }
    }
}
