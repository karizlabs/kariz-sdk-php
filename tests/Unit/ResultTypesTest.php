<?php

declare(strict_types=1);

namespace Kariz\Tests\Unit;

use Kariz\DeadLetter;
use Kariz\DeadLetterWithData;
use Kariz\LeaseResult;
use Kariz\QueueInfo;
use Kariz\QueueStats;
use Kariz\SendResult;
use Kariz\Time;
use PHPUnit\Framework\TestCase;

final class ResultTypesTest extends TestCase
{
    public function testSendResultExposesPropertiesAndGetters(): void
    {
        $result = new SendResult('order-42', true);
        $this->assertSame('order-42', $result->messageId);
        $this->assertTrue($result->duplicate);
        $this->assertSame('order-42', $result->getMessageId());
        $this->assertTrue($result->getDuplicate());
    }

    public function testQueueStatsExtendsQueueInfo(): void
    {
        $createdAt = Time::fromUnixMs(1_700_000_000_123);
        $stats = new QueueStats('welcome-emails', 'active', 5, 120, $createdAt, 3, 1, 2, 4);
        $this->assertInstanceOf(QueueInfo::class, $stats);
        $this->assertSame('welcome-emails', $stats->name);
        $this->assertSame(3, $stats->ready);
        $this->assertSame(1, $stats->delayed);
        $this->assertSame(2, $stats->inFlight);
        $this->assertSame(4, $stats->deadLettered);
        $this->assertSame('welcome-emails', $stats->getQueue()->name);
        $this->assertSame(123_000, (int) $stats->createdAt->format('u'));
    }

    public function testDeadLetterWithDataIsCompatibleWithDeadLetter(): void
    {
        $now = Time::fromUnixMs(1_700_000_000_000);
        $letter = new DeadLetterWithData(
            'order-42', '', 'application/json', 14, [], 2, 1,
            'handler_error', 'boom', $now, $now,
            ['order' => 42], '{"order":42}',
        );
        $this->assertInstanceOf(DeadLetter::class, $letter);
        $this->assertSame(['order' => 42], $letter->data);
        $this->assertSame('{"order":42}', $letter->body);
        $this->assertSame('{"order":42}', $letter->getPayload());
        $this->assertSame('boom', $letter->lastErrorMessage);
    }

    public function testLeaseResultUnixMs(): void
    {
        $lease = new LeaseResult(true, Time::fromUnixMs(1_700_000_000_456));
        $this->assertTrue($lease->accepted);
        $this->assertSame(1_700_000_000_456, $lease->getLeaseUntilUnixMs());
    }
}
