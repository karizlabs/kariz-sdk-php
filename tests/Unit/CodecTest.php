<?php

declare(strict_types=1);

namespace Kariz\Tests\Unit;

use Kariz\Codec;
use Kariz\KarizException;
use PHPUnit\Framework\TestCase;

final class CodecTest extends TestCase
{
    public function testEncodesJsonTextAndBytes(): void
    {
        [$payload, $type] = Codec::encode(['to' => 'a@b.c']);
        $this->assertSame('application/json', $type);
        $this->assertSame(['to' => 'a@b.c'], Codec::decode($payload, $type));

        [$payload, $type] = Codec::encode('hello');
        $this->assertSame('text/plain; charset=utf-8', $type);
        $this->assertSame('hello', Codec::decode($payload, $type));
    }

    public function testDecodesTextAndBinaryPayloads(): void
    {
        $this->assertSame('plain', Codec::decode('plain', 'text/plain'));
        $this->assertSame('{"n":1}', Codec::decode('{"n":1}', 'application/octet-stream'));
    }

    public function testRejectsNonJsonDataAndOversizedPayload(): void
    {
        $this->expectException(KarizException::class);
        Codec::encode(NAN);
    }

    public function testRejectsOversizedPayload(): void
    {
        try {
            Codec::encode(str_repeat('a', Codec::MAX_PAYLOAD_BYTES + 1));
            $this->fail('expected exception');
        } catch (KarizException $e) {
            $this->assertSame('payload_too_large', $e->errorCode);
        }
    }

    public function testValidatesMessageId(): void
    {
        Codec::requireMessageId('ok');
        $this->expectException(KarizException::class);
        Codec::requireMessageId('');
    }
}
