<?php

declare(strict_types=1);

namespace Kariz;

final class SendResult
{
    public function __construct(
        public readonly string $messageId,
        public readonly bool $duplicate,
    ) {
    }

    public function getMessageId(): string
    {
        return $this->messageId;
    }

    public function getDuplicate(): bool
    {
        return $this->duplicate;
    }
}
