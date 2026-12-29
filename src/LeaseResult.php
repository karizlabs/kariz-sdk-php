<?php

declare(strict_types=1);

namespace Kariz;

final class LeaseResult
{
    public function __construct(
        public readonly bool $accepted,
        public readonly \DateTimeImmutable $leaseUntil,
    ) {
    }

    public function getAccepted(): bool
    {
        return $this->accepted;
    }

    public function getLeaseUntil(): \DateTimeImmutable
    {
        return $this->leaseUntil;
    }

    public function getLeaseUntilUnixMs(): int
    {
        return (int) $this->leaseUntil->format('Uv');
    }
}
