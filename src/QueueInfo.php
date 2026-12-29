<?php

declare(strict_types=1);

namespace Kariz;

class QueueInfo
{
    public function __construct(
        public readonly string $name,
        public readonly string $status,
        public readonly int $maxAttempts,
        public readonly int $visibilityTimeoutSeconds,
        public readonly \DateTimeImmutable $createdAt,
    ) {
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getMaxAttempts(): int
    {
        return $this->maxAttempts;
    }

    public function getVisibilityTimeoutSeconds(): int
    {
        return $this->visibilityTimeoutSeconds;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
