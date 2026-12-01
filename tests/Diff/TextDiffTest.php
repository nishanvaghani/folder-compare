<?php

declare(strict_types=1);

namespace App\Tests\Diff;

use App\Diff\TextDiff;
use App\Tests\TestCase;

final class TextDiffTest extends TestCase
{
    public function testProducesUnifiedDiffWithContext(): void
    {
        $lines = array_map(fn ($i) => "line $i", range(1, 20));
        $changed = $lines;
        $changed[9] = 'line 10 EDITED';
        $root = $this->makeFolder(['m.txt' => implode("\n", $lines), 'c.txt' => implode("\n", $changed)]);

        $result = (new TextDiff($this->config()))->compare('x.txt', "$root/m.txt", "$root/c.txt");

        self::assertStringContainsString("-line 10\n", $result['diff']);
        self::assertStringContainsString("+line 10 EDITED\n", $result['diff']);
        self::assertStringNotContainsString('line 1' . "\n", $result['diff'], 'Only 3 lines of context are shown');
    }

    public function testIgnoresLineEndingOnlyDifferences(): void
    {
        $root = $this->makeFolder(['m.txt' => "a\r\nb\r\n", 'c.txt' => "a\nb\n"]);

        $result = (new TextDiff($this->config()))->compare('x.txt', "$root/m.txt", "$root/c.txt");

        self::assertSame('', $result['diff']);
        self::assertTrue($result['line_endings_differ']);
    }

    public function testReturnsNullForBinaryContent(): void
    {
        $root = $this->makeFolder(['m.bin' => "a\0b", 'c.bin' => "a\0c"]);
        self::assertNull((new TextDiff($this->config()))->compare('x.bin', "$root/m.bin", "$root/c.bin"));
    }
}
