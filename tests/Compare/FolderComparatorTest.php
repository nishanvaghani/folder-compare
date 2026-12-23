<?php

declare(strict_types=1);

namespace App\Tests\Compare;

use App\Compare\FileCopier;
use App\Compare\FolderComparator;
use App\Filesystem\FolderScanner;
use App\Tests\TestCase;

final class FolderComparatorTest extends TestCase
{
    private function comparator(): FolderComparator
    {
        return new FolderComparator(new FolderScanner($this->ignoreRules()));
    }

    public function testDetectsEveryStatus(): void
    {
        $master = $this->makeFolder([
            'same.txt' => 'abc',
            'changed.txt' => 'old',
            'resized.txt' => 'short',
            'only-master/a.txt' => 'a',
            'desktop.ini' => 'ignored',
        ]);
        $customer = $this->makeFolder([
            'same.txt' => 'abc',
            'changed.txt' => 'new',
            'resized.txt' => 'much longer',
            'only-customer.txt' => 'b',
            'desktop.ini' => 'different but ignored',
        ]);

        $result = $this->comparator()->compare($master, $customer);
        $statuses = array_column($result['files'], 'status', 'path');

        self::assertSame([
            'changed.txt' => 'different',
            'only-customer.txt' => 'extra',
            'only-master/a.txt' => 'missing',
            'resized.txt' => 'different',
            'same.txt' => 'same',
        ], $statuses);
        self::assertSame(['only-master'], $result['folders']['missing']);
        self::assertSame(1, $result['summary']['same']);
        self::assertSame(2, $result['summary']['different']);
    }

    public function testDemoDataCoversEveryStatus(): void
    {
        $root = dirname(__DIR__, 2) . '/test-data';
        $result = $this->comparator()->compare(realpath("$root/MASTER"), realpath("$root/CUSTOMER"));

        self::assertSame(
            ['same' => 2, 'different' => 10, 'missing' => 2, 'extra' => 1, 'offline' => 0],
            $result['summary'],
        );
        self::assertSame(['Kitting', 'Quality'], $result['folders']['missing']);
        self::assertSame(['Email'], $result['folders']['extra']);
        self::assertNotContains('desktop.ini', array_column($result['files'], 'path'));
    }

    public function testCopyMakesFoldersIdentical(): void
    {
        $master = $this->makeFolder(['a.txt' => 'master', 'new/b.txt' => 'b']);
        $customer = $this->makeFolder(['a.txt' => 'customer']);

        $copier = new FileCopier($this->config(), $this->ignoreRules());
        $result = $copier->copy($master, $customer, ['a.txt', 'new/b.txt', '../escape.txt']);

        self::assertSame(['a.txt', 'new/b.txt'], $result['copied']);
        self::assertCount(1, $result['failed']);
        self::assertSame(2, $this->comparator()->compare($master, $customer)['summary']['same']);
    }

    public function testNamesDifferingOnlyInCaseAreTheSameFileOnWindows(): void
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            self::markTestSkipped('Windows file names ignore case.');
        }
        $master = $this->makeFolder(['Docs/Bom.csv' => 'new']);
        $customer = $this->makeFolder(['docs/bom.csv' => 'old']);

        $result = $this->comparator()->compare($master, $customer);

        self::assertCount(1, $result['files'], 'must not show as Missing + Extra (copying would overwrite the "extra" file)');
        self::assertSame('Docs/Bom.csv', $result['files'][0]['path']);
        self::assertSame('different', $result['files'][0]['status']);
        self::assertSame([], $result['folders']['missing']);
        self::assertSame([], $result['folders']['extra']);
    }

    public function testNumericFileNamesStayStrings(): void
    {
        $master = $this->makeFolder(['2024' => 'abc', '7' => 'x']);
        $customer = $this->makeFolder(['2024' => 'abd']);

        $result = $this->comparator()->compare($master, $customer);

        self::assertSame(['7', '2024'], array_column($result['files'], 'path'), 'strings, in natural order');
        self::assertSame(['missing', 'different'], array_column($result['files'], 'status'));
    }
}
