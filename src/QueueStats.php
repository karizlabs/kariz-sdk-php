<?php

declare(strict_types=1);

namespace Kariz;

final class QueueStats extends QueueInfo
{
    public function __construct(
        string $name,
        string $status,
        int $maxAttempts,
        int $visibilityTimeoutSeconds,
        \DateTimeImmutable $createdAt,
        /** Ready to be delivered now. */
        public readonly int $ready,
        /** Waiting for a delay, a retry backoff or an earlier message of the same group. */
        public readonly int $delayed,
        public readonly int $inFlight,
        public readonly int $deadLettered,
    ) {
        parent::__construct($name, $status, $maxAttempts, $visibilityTimeoutSeconds, $createdAt);
    }

    public function getReady(): int
    {
        return $this->ready;
    }

    public function getDelayed(): int
    {
        return $this->delayed;
    }

    public function getInFlight(): int
    {
        return $this->inFlight;
    }

    public function getDeadLettered(): int
    {
        return $this->deadLettered;
    }

    /** Compatibility helper: returns queue info view of these stats. */
    public function getQueue(): QueueInfo
    {
        return new QueueInfo($this->name, $this->status, $this->maxAttempts, $this->visibilityTimeoutSeconds, $this->createdAt);
    }
}
