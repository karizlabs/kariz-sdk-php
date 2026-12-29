<?php

declare(strict_types=1);

namespace Kariz;

class DeadLetter
{
    /** @param array<string, string> $headers */
    public function __construct(
        public readonly string $messageId,
        public readonly string $groupId,
        public readonly string $contentType,
        public readonly int $payloadSize,
        public readonly array $headers,
        public readonly int $attemptCount,
        public readonly int $redriveCount,
        public readonly string $lastErrorCode,
        public readonly string $lastErrorMessage,
        public readonly \DateTimeImmutable $deadLetteredAt,
        public readonly \DateTimeImmutable $createdAt,
    ) {
    }

    public function getMessageId(): string
    {
        return $this->messageId;
    }

    public function getGroupId(): string
    {
        return $this->groupId;
    }

    public function getContentType(): string
    {
        return $this->contentType;
    }

    public function getPayloadSize(): int
    {
        return $this->payloadSize;
    }

    /** @return array<string, string> */
    public function getHeaders(): array
    {
        return $this->headers;
    }

    public function getAttemptCount(): int
    {
        return $this->attemptCount;
    }

    public function getRedriveCount(): int
    {
        return $this->redriveCount;
    }

    public function getLastErrorCode(): string
    {
        return $this->lastErrorCode;
    }

    public function getLastErrorMessage(): string
    {
        return $this->lastErrorMessage;
    }

    public function getDeadLetteredAt(): \DateTimeImmutable
    {
        return $this->deadLetteredAt;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
