<?php

declare(strict_types=1);

namespace App\Tests\Http;

use App\Http\Request;
use App\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class RequestTest extends TestCase
{
    #[DataProvider('hosts')]
    public function testOnlyLocalhostAndIpAddressesAreTrusted(string $host, bool $trusted): void
    {
        self::assertSame($trusted, Request::isTrustedHost($host));
    }

    public static function hosts(): array
    {
        return [
            'localhost' => ['localhost:8000', true],
            'loopback' => ['127.0.0.1:47815', true],
            'ipv6 loopback' => ['[::1]:8000', true],
            'LAN address' => ['192.168.1.20:8000', true],
            'no port' => ['127.0.0.1', true],
            'rebinding domain' => ['evil.example:8000', false],
            'localhost lookalike' => ['localhost.evil.example:8000', false],
            'empty' => ['', false],
        ];
    }
}
