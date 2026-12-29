<?php

declare(strict_types=1);

namespace Kariz\Tests\Unit;

use Kariz\Endpoint;
use Kariz\KarizException;
use PHPUnit\Framework\TestCase;

final class EndpointTest extends TestCase
{
    public function testParsesTargetsLikeNodeSdk(): void
    {
        $this->assertSame(['target' => 'kariz.net:443', 'secure' => true], Endpoint::parse('kariz.net:443'));
        $this->assertSame(['target' => 'kariz.net:443', 'secure' => true], Endpoint::parse('kariz.net'));
        $this->assertSame(['target' => 'localhost:3002', 'secure' => false], Endpoint::parse('localhost:3002'));
        $this->assertSame(['target' => 'localhost:3002', 'secure' => true], Endpoint::parse('https://localhost:3002/'));
        $this->assertSame(['target' => 'example.com:80', 'secure' => false], Endpoint::parse('http://example.com'));
    }

    public function testRejectsEmptyUrl(): void
    {
        $this->expectException(KarizException::class);
        Endpoint::parse('   ');
    }
}
