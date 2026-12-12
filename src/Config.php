<?php

declare(strict_types=1);

namespace App;

/**
 * Typed, read-only view of config/config.php.
 */
final class Config
{
    /**
     * @param list<string> $ignoredFileNames
     */
    public function __construct(
        public readonly string $sourceFolder,
        public readonly string $destinationFolder,
        public readonly bool $allowServerPaths,
        public readonly bool $allowPrivateUrls,
        public readonly array $ignoredFileNames,
        public readonly string $workspaceDir,
        public readonly int $workspaceTtl,
        public readonly int $maxFileSize,
        public readonly int $maxCopyFiles,
        public readonly int $maxTextDiffSize,
        public readonly int $maxSourceBytes,
        public readonly int $maxSourceFiles,
        public readonly int $excelMaxBytes,
        public readonly int $excelMaxCells,
        public readonly int $excelMaxChanges,
        public readonly string $historyDir = '',
        public readonly int $historyMaxEntries = 1000,
        public readonly int $historyMaxDays = 365,
        public readonly int $historyMaxResultBytes = 5 * 1024 * 1024,
    ) {
    }

    public static function load(string $file): self
    {
        $settings = require $file;
        if (!is_array($settings)) {
            throw new \RuntimeException("Config file must return an array: $file");
        }
        return self::fromArray($settings);
    }

    /**
     * @param array<string, mixed> $c
     */
    public static function fromArray(array $c): self
    {
        $limits = $c['limits'] ?? [];
        $workspace = $c['workspace'] ?? [];
        $history = $c['history'] ?? [];

        return new self(
            sourceFolder: (string) $c['source_folder'],
            destinationFolder: (string) $c['destination_folder'],
            allowServerPaths: (bool) ($c['allow_server_paths'] ?? false),
            allowPrivateUrls: (bool) ($c['allow_private_urls'] ?? false),
            ignoredFileNames: array_values($c['ignored_file_names'] ?? []),
            workspaceDir: (string) ($workspace['dir'] ?? sys_get_temp_dir() . '/folder-compare-workspaces'),
            workspaceTtl: (int) ($workspace['ttl'] ?? 86400),
            maxFileSize: (int) ($limits['max_file_size'] ?? 500 * 1024 * 1024),
            maxCopyFiles: (int) ($limits['max_copy_files'] ?? 1000),
            maxTextDiffSize: (int) ($limits['max_text_diff_size'] ?? 1024 * 1024),
            maxSourceBytes: (int) ($limits['max_source_bytes'] ?? 2 * 1024 ** 3),
            maxSourceFiles: (int) ($limits['max_source_files'] ?? 20000),
            excelMaxBytes: (int) ($limits['excel_max_bytes'] ?? 25_000_000),
            excelMaxCells: (int) ($limits['excel_max_cells'] ?? 150_000),
            excelMaxChanges: (int) ($limits['excel_max_changes'] ?? 2000),
            historyDir: (string) ($history['dir'] ?? dirname(__DIR__) . '/storage/history'),
            historyMaxEntries: (int) ($history['max_entries'] ?? 1000),
            historyMaxDays: (int) ($history['max_days'] ?? 365),
            historyMaxResultBytes: (int) ($history['max_result_bytes'] ?? 5 * 1024 * 1024),
        );
    }
}
