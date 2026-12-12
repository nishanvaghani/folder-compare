<?php

declare(strict_types=1);

namespace App;

use App\Archive\ZipBuilder;
use App\Archive\ZipExtractor;
use App\Cloud\CloudFileHydrator;
use App\Compare\FileCopier;
use App\Compare\FolderComparator;
use App\Diff\ArchiveDiff;
use App\Diff\BinaryDiff;
use App\Diff\DiffService;
use App\Diff\ExcelDiff;
use App\Diff\Extractor\OfficeTextExtractor;
use App\Diff\Extractor\PdfTextExtractor;
use App\Diff\Extractor\RtfTextExtractor;
use App\Diff\ImageDiff;
use App\Diff\TextDiff;
use App\Filesystem\FolderScanner;
use App\Filesystem\IgnoreRules;
use App\History\HistoryRecorder;
use App\History\HistoryStore;
use App\Http\Session;
use App\Net\UrlDownloader;
use App\Security\Csrf;
use App\Source\FileSelection;
use App\Source\SourceController;
use App\Source\SourceManager;
use App\Workspace\Workspace;

/**
 * Small service container: creates each service once, on first use.
 */
final class Application
{
    /** Shown in the page and on printed reports. Keep in step with CHANGELOG.md and installer\build.ps1 -Version. */
    public const VERSION = '1.3.0';

    /** @var array<string, object> */
    private array $instances = [];

    public function __construct(
        public readonly Config $config,
        public readonly Session $session,
    ) {
    }

    public function csrf(): Csrf
    {
        return $this->shared(__FUNCTION__, fn () => new Csrf($this->session));
    }

    public function ignoreRules(): IgnoreRules
    {
        return $this->shared(__FUNCTION__, fn () => new IgnoreRules($this->config->ignoredFileNames));
    }

    public function scanner(): FolderScanner
    {
        return $this->shared(__FUNCTION__, fn () => new FolderScanner($this->ignoreRules()));
    }

    public function comparator(): FolderComparator
    {
        return $this->shared(__FUNCTION__, fn () => new FolderComparator($this->scanner()));
    }

    public function copier(): FileCopier
    {
        return $this->shared(__FUNCTION__, fn () => new FileCopier($this->config, $this->ignoreRules()));
    }

    public function diff(): DiffService
    {
        return $this->shared(__FUNCTION__, function () {
            $text = new TextDiff($this->config);
            return new DiffService(
                text: $text,
                excel: new ExcelDiff($this->config),
                archive: new ArchiveDiff(),
                image: new ImageDiff(),
                binary: new BinaryDiff($text),
                extractors: [
                    new PdfTextExtractor(),
                    new OfficeTextExtractor(),
                    new RtfTextExtractor(),
                ],
            );
        });
    }

    public function workspace(): Workspace
    {
        return $this->shared(__FUNCTION__, fn () => new Workspace($this->config, $this->ignoreRules()));
    }

    public function sources(): SourceManager
    {
        return $this->shared(__FUNCTION__, fn () => new SourceManager($this->config, $this->session, $this->workspace()));
    }

    public function history(): HistoryStore
    {
        return $this->shared(__FUNCTION__, fn () => new HistoryStore($this->config));
    }

    public function historyRecorder(): HistoryRecorder
    {
        return $this->shared(__FUNCTION__, fn () => new HistoryRecorder($this));
    }

    public function fileSelection(): FileSelection
    {
        return $this->shared(__FUNCTION__, fn () => new FileSelection($this->session, $this->workspace()));
    }

    public function sourceController(): SourceController
    {
        return $this->shared(__FUNCTION__, fn () => new SourceController($this));
    }

    public function zipExtractor(): ZipExtractor
    {
        return $this->shared(__FUNCTION__, fn () => new ZipExtractor($this->config, $this->ignoreRules()));
    }

    public function zipBuilder(): ZipBuilder
    {
        return $this->shared(__FUNCTION__, fn () => new ZipBuilder($this->scanner()));
    }

    public function downloader(): UrlDownloader
    {
        return $this->shared(__FUNCTION__, fn () => new UrlDownloader($this->config));
    }

    public function cloudHydrator(): CloudFileHydrator
    {
        return $this->shared(__FUNCTION__, fn () => new CloudFileHydrator($this->scanner()));
    }

    /**
     * @template T of object
     * @param callable(): T $factory
     * @return T
     */
    private function shared(string $id, callable $factory): object
    {
        return $this->instances[$id] ??= $factory();
    }
}
