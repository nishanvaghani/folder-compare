<?php

declare(strict_types=1);

namespace App\Tests\Archive;

use App\AppException;
use App\Archive\ZipExtractor;
use App\Tests\TestCase;
use ZipArchive;

final class ZipExtractorTest extends TestCase
{
    /**
     * @param array<string, string> $entries
     */
    private function makeZip(array $entries): string
    {
        $path = $this->tempDir() . DIRECTORY_SEPARATOR . 'test.zip';
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE);
        foreach ($entries as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();
        return $path;
    }

    public function testExtractsFilesAndSkipsJunk(): void
    {
        $zip = $this->makeZip([
            'MASTER/a.txt' => 'a',
            'MASTER/sub/b.txt' => 'b',
            'MASTER/desktop.ini' => 'x',
            '__MACOSX/MASTER/._a.txt' => 'x',
        ]);
        $target = $this->tempDir();

        (new ZipExtractor($this->config(), $this->ignoreRules()))->extract($zip, $target);

        self::assertFileExists("$target/MASTER/a.txt");
        self::assertFileExists("$target/MASTER/sub/b.txt");
        self::assertFileDoesNotExist("$target/MASTER/desktop.ini");
        self::assertDirectoryDoesNotExist("$target/__MACOSX");
    }

    public function testRejectsPathTraversal(): void
    {
        $zip = $this->makeZip(['../evil.txt' => 'x']);

        $this->expectException(AppException::class);
        $this->expectExceptionMessage('unsafe path');
        (new ZipExtractor($this->config(), $this->ignoreRules()))->extract($zip, $this->tempDir());
    }

    public function testEnforcesSizeLimit(): void
    {
        $zip = $this->makeZip(['big.txt' => str_repeat('x', 5000)]);
        $config = $this->config(['limits' => ['max_source_bytes' => 1000]]);

        $this->expectException(AppException::class);
        (new ZipExtractor($config, $this->ignoreRules()))->extract($zip, $this->tempDir());
    }

    public function testDetectsZipFiles(): void
    {
        self::assertTrue(ZipExtractor::isZip($this->makeZip(['a.txt' => 'a'])));
        $notZip = $this->makeFolder(['a.txt' => 'hello']) . DIRECTORY_SEPARATOR . 'a.txt';
        self::assertFalse(ZipExtractor::isZip($notZip));
    }
}
