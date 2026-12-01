<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\AppException;
use App\Security\PathGuard;
use App\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class PathGuardTest extends TestCase
{
    public function testAcceptsNestedRelativePath(): void
    {
        $expected = 'BOM Drawing WI' . DIRECTORY_SEPARATOR . 'file.xlsx';
        self::assertSame($expected, PathGuard::relative('BOM Drawing WI/file.xlsx'));
    }

    #[DataProvider('unsafePaths')]
    public function testRejectsUnsafePaths(mixed $path): void
    {
        $this->expectException(AppException::class);
        PathGuard::relative($path);
    }

    public static function unsafePaths(): array
    {
        return [
            'parent directory' => ['../config.php'],
            'nested parent' => ['a/../../b'],
            'absolute unix' => ['/etc/passwd'],
            'drive letter' => ['C:/Windows/win.ini'],
            'backslash' => ['a\\b.txt'],
            'empty segment' => ['a//b'],
            'dot segment' => ['./a'],
            'null byte' => ["a\0b"],
            'empty' => [''],
            'not a string' => [['a']],
        ];
    }

    public function testExistingFileMustStayInsideRoot(): void
    {
        $root = $this->makeFolder(['inside.txt' => 'x']);
        self::assertSame($root . DIRECTORY_SEPARATOR . 'inside.txt', PathGuard::existingFile($root, 'inside.txt'));

        $this->expectException(AppException::class);
        PathGuard::existingFile($root, 'missing.txt');
    }
}
