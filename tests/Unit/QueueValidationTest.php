<?php

declare(strict_types=1);

namespace Kariz\Tests\Unit;

use Kariz\Codec;
use Kariz\Endpoint;
use Kariz\Kariz;
use Kariz\KarizException;
use Kariz\Errors;
use PHPUnit\Framework\TestCase;

final class QueueValidationTest extends TestCase
{
    public function testRequiresApiKey(): void
    {
        $saved = getenv('KARIZ_API_KEY');
        putenv('KARIZ_API_KEY');
        try {
            new Kariz();
            $this->fail('expected exception');
        } catch (KarizException $e) {
            $this->assertSame('unauthenticated', $e->errorCode);
        } finally {
            if ($saved !== false && $saved !== '') {
                putenv('KARIZ_API_KEY=' . $saved);
            } else {
                putenv('KARIZ_API_KEY');
            }
        }
    }

    public function testMessageIdValidation(): void
    {
        Codec::requireMessageId('order-42');
        $this->expectException(KarizException::class);
        Codec::requireMessageId('');
    }

    public function testMessageIdTooLong(): void
    {
        $this->expectException(KarizException::class);
        Codec::requireMessageId(str_repeat('x', 256));
    }

    public function testEndpointValidation(): void
    {
        $this->expectException(KarizException::class);
        Endpoint::parse('');
    }

    public function testGrpcErrorMapping(): void
    {
        $status = (object) ['code' => 7, 'details' => 'denied'];
        $e = Errors::fromStatus($status);
        $this->assertSame('permission_denied', $e->errorCode);
        $this->assertSame('denied', $e->getMessage());

        $this->assertSame('timeout', Errors::fromStatus((object) ['code' => 4, 'details' => 'late'])->errorCode);
        $this->assertSame('unavailable', Errors::fromStatus((object) ['code' => 14, 'details' => 'down'])->errorCode);
        $unknown = Errors::fromStatus((object) ['code' => 999, 'details' => '']);
        $this->assertSame('unknown', $unknown->errorCode);
    }
}
