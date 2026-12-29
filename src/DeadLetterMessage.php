<?php

declare(strict_types=1);

namespace Kariz;

class DeadLetterMessage extends DeadLetter
{
    /** @param array<string, string> $headers */
    public function __construct(
        string $messageId,
        string $groupId,
        string $contentType,
        int $payloadSize,
        array $headers,
        int $attemptCount,
        int $redriveCount,
        string $lastErrorCode,
        string $lastErrorMessage,
        \DateTimeImmutable $deadLetteredAt,
        \DateTimeImmutable $createdAt,
        public readonly mixed $data,
        public readonly string $body,
    ) {
        parent::__construct(
            $messageId,
            $groupId,
            $contentType,
            $payloadSize,
            $headers,
            $attemptCount,
            $redriveCount,
            $lastErrorCode,
            $lastErrorMessage,
            $deadLetteredAt,
            $createdAt,
        );
    }

    public function getData(): mixed
    {
        return $this->data;
    }

    public function getBody(): string
    {
        return $this->body;
    }

    /** @deprecated Use $message->body or getBody() */
    public function getPayload(): string
    {
        return $this->body;
    }
}
