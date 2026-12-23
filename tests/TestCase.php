<?php

declare(strict_types=1);

namespace App\Tests;

use App\Config;
use App\Filesystem\IgnoreRules;

/**
 * Base test case with helpers for temporary folders and a test configuration.
 */
abstract class TestCase extends \PHPUnit\Framework\TestCase
{
    /** @var list<string> */
    private array $tempDirs = [];

    protected function tearDown(): void
    {
        foreach ($this->tempDirs as $dir) {
            self::deleteTree($dir);
        }
        parent::tearDown();
    }

    protected function config(array $overrides = []): Config
    {
        $settings = require dirname(__DIR__) . '/config/config.php';
        $settings['workspace']['dir'] = $this->tempDir();
        $settings['history']['dir'] = $this->tempDir();
        return Config::fromArray(array_replace_recursive($settings, $overrides));
    }

    protected function ignoreRules(): IgnoreRules
    {
        return new IgnoreRules(['desktop.ini', 'thumbs.db', '.ds_store']);
    }

    /** Create an empty temporary folder that is deleted after the test. */
    protected function tempDir(): string
    {
        $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'fc-test-' . bin2hex(random_bytes(6));
        mkdir($dir, 0700, true);
        return $this->tempDirs[] = realpath($dir);
    }

    /**
     * Create files: ['a.txt' => 'content', 'sub/b.txt' => '...'].
     *
     * @param array<string, string> $files
     */
    protected function makeFolder(array $files): string
    {
        $root = $this->tempDir();
        foreach ($files as $path => $content) {
            $full = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, (string) $path);
            if (!is_dir(dirname($full))) {
                mkdir(dirname($full), 0700, true);
            }
            file_put_contents($full, $content);
        }
        return $root;
    }

    private static function deleteTree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($dir);
    }
}
