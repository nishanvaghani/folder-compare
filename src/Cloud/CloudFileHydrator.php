<?php

declare(strict_types=1);

namespace App\Cloud;

use App\AppException;
use App\Filesystem\FolderScanner;

/**
 * Downloads Dropbox / OneDrive "online-only" files on Windows.
 *
 * PHP cannot open cloud placeholder files, but a normal Windows read makes the
 * sync client download them. Each file is read once through PowerShell/.NET,
 * after which it is a regular local file.
 */
final class CloudFileHydrator
{
    public function __construct(private readonly FolderScanner $scanner)
    {
    }

    /**
     * Absolute paths of all online-only files below the given roots.
     *
     * @param list<string> $roots
     * @return list<string>
     */
    public function findPlaceholders(array $roots): array
    {
        $paths = [];
        foreach ($roots as $root) {
            foreach ($this->scanner->scan($root)['files'] as $relative => $info) {
                if ($info['offline']) {
                    $paths[] = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, (string) $relative);
                }
            }
        }
        return $paths;
    }

    /**
     * @param list<string> $paths
     * @return array{requested: int, downloaded: int, failed: list<array{file: string, error: string}>}
     */
    public function hydrate(array $paths): array
    {
        if (!$paths) {
            return ['requested' => 0, 'downloaded' => 0, 'failed' => []];
        }
        if (!FolderScanner::isWindows()) {
            throw new AppException('Online-only files can only be downloaded automatically on Windows.');
        }
        if (!function_exists('proc_open')) {
            throw new AppException('proc_open is disabled; make the folder "Available offline" in Explorer instead.');
        }

        $listFile = (string) tempnam(sys_get_temp_dir(), 'fch');
        $scriptFile = $listFile . '.ps1';
        file_put_contents($listFile, implode("\n", $paths));
        file_put_contents($scriptFile, self::POWERSHELL_SCRIPT);

        try {
            $output = $this->runPowerShell($scriptFile, $listFile);
        } finally {
            @unlink($listFile);
            @unlink($scriptFile);
        }

        return $this->parseOutput($output, $paths);
    }

    /**
     * Reads every listed file fully. Prints only line numbers so non-ASCII
     * paths are not mangled by console encodings.
     */
    private const POWERSHELL_SCRIPT = <<<'PS'
        $buffer = New-Object byte[] 1048576
        $i = 0
        foreach ($path in [IO.File]::ReadAllLines($args[0], [Text.Encoding]::UTF8)) {
            try {
                $stream = [IO.File]::OpenRead($path)
                try { while ($stream.Read($buffer, 0, $buffer.Length) -gt 0) { } } finally { $stream.Close() }
                [Console]::Out.WriteLine("OK`t$i")
            } catch {
                [Console]::Out.WriteLine("ERR`t$i`t" + ($_.Exception.Message -replace '[^\x20-\x7E]', '?'))
            }
            $i++
        }
        PS;

    private function runPowerShell(string $scriptFile, string $listFile): string
    {
        $process = proc_open(
            ['powershell.exe', '-NoProfile', '-NonInteractive', '-ExecutionPolicy', 'Bypass', '-File', $scriptFile, $listFile],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            null,
            null,
            ['bypass_shell' => true],
        );
        if (!is_resource($process)) {
            throw new AppException('Could not start PowerShell to download online-only files.');
        }
        $output = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);

        return $output;
    }

    /**
     * @param list<string> $paths
     * @return array{requested: int, downloaded: int, failed: list<array{file: string, error: string}>}
     */
    private function parseOutput(string $output, array $paths): array
    {
        $downloaded = 0;
        $failed = [];
        foreach (preg_split('/\r?\n/', $output) ?: [] as $line) {
            $parts = explode("\t", $line, 3);
            if ($parts[0] === 'OK') {
                $downloaded++;
            } elseif ($parts[0] === 'ERR' && isset($parts[1], $paths[(int) $parts[1]])) {
                $failed[] = ['file' => basename($paths[(int) $parts[1]]), 'error' => $parts[2] ?? 'Unknown error'];
            }
        }
        return ['requested' => count($paths), 'downloaded' => $downloaded, 'failed' => $failed];
    }
}
