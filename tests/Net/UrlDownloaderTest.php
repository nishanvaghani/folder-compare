<?php

declare(strict_types=1);

namespace App\Tests\Net;

use App\Net\UrlDownloader;
use App\Tests\TestCase;

final class UrlDownloaderTest extends TestCase
{
    public function testSharedAndBenchmarkRangesAreDetected(): void
    {
        foreach (['100.64.0.1', '100.127.255.254', '198.18.0.1', '198.19.255.255'] as $ip) {
            self::assertTrue(UrlDownloader::isSharedOrBenchmark($ip), $ip);
        }
        foreach (['100.63.255.255', '100.128.0.0', '198.17.255.255', '198.20.0.0', '8.8.8.8', '::1'] as $ip) {
            self::assertFalse(UrlDownloader::isSharedOrBenchmark($ip), $ip);
        }
    }
}
