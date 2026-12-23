<?php

declare(strict_types=1);

namespace App\Source;

use App\AppException;
use App\Application;
use App\Archive\ZipExtractor;
use App\Security\PathGuard;
use App\Support\Format;
use App\Workspace\Workspace;
use Throwable;

/**
 * Use cases behind public/api/source.php: choose a folder by path or URL,
 * receive browser uploads, reset, and download online-only cloud files.
 */
final class SourceController
{
    private const MAX_CHUNK_BYTES = 4 * 1024 * 1024;

    public function __construct(private readonly Application $app)
    {
    }

    /** A local path, local ZIP or web URL typed into the "Folder path / URL" box. */
    public function useInput(Side $side, string $input): void
    {
        if (trim($input) === '' || strlen($input) > 4000) {
            throw new AppException('Enter a folder path or URL.');
        }
        $localPath = InputResolver::localPath($input);
        if ($localPath !== null) {
            $this->useLocalPath($side, $localPath);
        } else {
            $this->useUrl($side, InputResolver::webUrl($input));
        }
    }

    public function useLocalPath(Side $side, string $path): void
    {
        if (!$this->app->config->allowServerPaths) {
            throw new AppException('Local folder paths are disabled (allow_server_paths in config/config.php).');
        }
        $path = InputResolver::expandPath($path);
        $real = realpath($path);
        if ($real === false) {
            throw new AppException("Path not found on this computer: $path — check the spelling, and that the PHP server " .
                'can see this drive (cloud-only Dropbox folders must be synced to this PC).');
        }
        if (!is_readable($real)) {
            throw new AppException("PHP does not have permission to read: $real");
        }

        if (is_file($real)) {
            if (!ZipExtractor::isZip($real)) {
                throw new AppException('That path is a file. Enter a folder path, or the path of a .zip file.');
            }
            $label = 'Local ZIP · ' . basename($real);
            $this->importIntoWorkspace($side, $label, FolderSource::UPLOAD,
                fn (string $files) => $this->app->zipExtractor()->extract($real, $files));
            return;
        }

        $otherRoot = realpath($this->app->sources()->active($side->other())->root);
        if ($otherRoot !== false && strcasecmp($otherRoot, $real) === 0) {
            throw new AppException('MASTER and CUSTOMER cannot be the same folder.');
        }
        $this->app->sources()->activate($side, new FolderSource(FolderSource::PATH, $real, 'Local folder'));
    }

    public function useUrl(Side $side, string $url): void
    {
        $label = 'Downloaded from ' . parse_url($url, PHP_URL_HOST);
        $this->importIntoWorkspace($side, $label, FolderSource::URL, function (string $files, string $container) use ($url, &$label) {
            $download = $container . DIRECTORY_SEPARATOR . 'download.bin';
            $result = $this->app->downloader()->download($url, $download);
            $label .= ' · ' . $result['name'];

            if (ZipExtractor::isZip($download)) {
                $this->app->zipExtractor()->extract($download, $files);
                @unlink($download);
            } elseif (!rename($download, $files . DIRECTORY_SEPARATOR . $result['name'])) {
                throw new AppException('Could not store the downloaded file.');
            }
        });
    }

    /* ----- browser uploads: begin -> chunk* -> finish ----- */

    /**
     * @param string $target "folder" or "file" (single-file comparison)
     * @return array{upload_id: string, chunk_size: int}
     */
    public function beginUpload(Side $side, string $target = 'folder'): array
    {
        if (!in_array($target, ['folder', 'file'], true)) {
            throw new AppException('Invalid upload target.');
        }
        $container = $this->app->workspace()->createContainer();
        return [
            'upload_id' => $this->app->sources()->startUpload($side, $container, $target),
            'chunk_size' => $this->chunkSize(),
        ];
    }

    /** Append one chunk of a file. Chunks of a file must arrive in order. */
    public function receiveChunk(mixed $uploadId, mixed $path, mixed $offset, string $data): void
    {
        $upload = $this->app->sources()->upload($uploadId);
        $relative = PathGuard::relative($path);
        $offset = filter_var($offset, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($offset === false) {
            throw new AppException('Invalid offset.');
        }
        if ($this->app->ignoreRules()->isIgnored(basename($relative))) {
            return;
        }
        if ($offset + strlen($data) > $this->app->config->maxFileSize) {
            throw new AppException('File exceeds the maximum size of ' . Format::bytes($this->app->config->maxFileSize) . '.');
        }

        $root = Workspace::filesDir($upload['container']);
        PathGuard::ensureParent($root, $relative);
        $target = $root . DIRECTORY_SEPARATOR . $relative;
        if (is_link($target) || (file_exists($target) && !is_file($target))) {
            throw new AppException('Invalid upload target.');
        }

        clearstatcache(true, $target);
        $exists = is_file($target);
        $existing = $exists ? (int) filesize($target) : 0;
        if ($offset > $existing) {
            throw new AppException('Upload out of sync for ' . basename($relative) . '. Please retry.');
        }

        // A resent chunk (the first answer was lost) overwrites from $offset; count only new bytes.
        $this->app->workspace()->recordUsage($upload['container'], max(0, $offset + strlen($data) - $existing), $exists ? 0 : 1);
        if ($existing > $offset) {
            $handle = fopen($target, 'r+');
            $ok = $handle !== false && ftruncate($handle, $offset);
            if ($handle !== false) {
                fclose($handle);
            }
            if (!$ok) {
                throw new AppException('Could not write uploaded data.');
            }
        }
        if (file_put_contents($target, $data, $offset === 0 ? 0 : FILE_APPEND) === false) {
            throw new AppException('Could not write uploaded data.');
        }
    }

    /** Complete an upload; with $isZip the single uploaded .zip is extracted. */
    public function finishUpload(mixed $uploadId, bool $isZip, string $name): void
    {
        $upload = $this->app->sources()->upload($uploadId);
        $this->app->sources()->finishUpload((string) $uploadId);
        $container = $upload['container'];
        $workspace = $this->app->workspace();
        $name = Format::fileName($name);

        if ($upload['target'] === 'file') {
            $this->selectUploadedFile($upload['side'], $container);
            return;
        }

        try {
            $root = Workspace::filesDir($container);
            if ($isZip) {
                $zips = glob($root . DIRECTORY_SEPARATOR . '*.zip') ?: [];
                if (count($zips) !== 1) {
                    throw new AppException('Upload exactly one .zip file.');
                }
                $extracted = $container . DIRECTORY_SEPARATOR . 'extracted';
                mkdir($extracted, 0700);
                $this->app->zipExtractor()->extract($zips[0], $extracted);
                $workspace->remove($root);
                $root = $workspace->unwrapSingleFolder($extracted);
            }
            $count = $this->countFiles($root, 'No files were uploaded (system files such as desktop.ini are ignored).');
        } catch (Throwable $e) {
            $workspace->remove($container);
            throw $e;
        }

        $label = ($isZip ? 'Uploaded ZIP · ' : 'Uploaded folder · ') . "$name · $count file(s)";
        $this->app->sources()->activate($upload['side'], new FolderSource(FolderSource::UPLOAD, $root, $label, $container));
    }

    /* ----- single-file comparison ----- */

    /** A local file path or web URL chosen as File A / File B. */
    public function useFileInput(Side $side, string $input): void
    {
        if (trim($input) === '' || strlen($input) > 4000) {
            throw new AppException('Enter a file path or URL.');
        }
        $localPath = InputResolver::localPath($input);
        if ($localPath !== null) {
            $this->useLocalFile($side, InputResolver::expandPath($localPath));
        } else {
            $this->useFileUrl($side, InputResolver::webUrl($input));
        }
    }

    private function useLocalFile(Side $side, string $path): void
    {
        if (!$this->app->config->allowServerPaths) {
            throw new AppException('Local file paths are disabled (allow_server_paths in config/config.php).');
        }
        $real = realpath($path);
        if ($real !== false && is_dir($real)) {
            throw new AppException('That is a folder. Enter the path of a file, or use “Compare folders”.');
        }
        if ($real === false || !is_file($real)) {
            throw new AppException("File not found on this computer: $path — if it is a Dropbox/OneDrive " .
                'online-only file, open it once or make it “Available offline” first.');
        }
        if (!is_readable($real)) {
            throw new AppException("PHP does not have permission to read: $real");
        }
        $this->app->fileSelection()->set($side, new SelectedFile(SelectedFile::PATH, $real, 'Local file'));
    }

    private function useFileUrl(Side $side, string $url): void
    {
        $workspace = $this->app->workspace();
        $container = $workspace->createContainer();
        try {
            $download = $container . DIRECTORY_SEPARATOR . 'download.bin';
            $result = $this->app->downloader()->download($url, $download);
            $target = Workspace::filesDir($container) . DIRECTORY_SEPARATOR . $result['name'];
            if (!rename($download, $target)) {
                throw new AppException('Could not store the downloaded file.');
            }
        } catch (Throwable $e) {
            $workspace->remove($container);
            throw $e;
        }
        $label = 'Downloaded from ' . parse_url($url, PHP_URL_HOST);
        $this->app->fileSelection()->set($side, new SelectedFile(SelectedFile::URL, $target, $label, $container));
    }

    private function selectUploadedFile(Side $side, string $container): void
    {
        $dir = Workspace::filesDir($container);
        $files = array_map(fn ($n) => $dir . DIRECTORY_SEPARATOR . $n, array_diff(scandir($dir) ?: [], ['.', '..'])); // glob('*') skips dotfiles
        $files = array_values(array_filter($files, 'is_file'));
        if (count($files) !== 1) {
            $this->app->workspace()->remove($container);
            throw new AppException('Upload exactly one file.');
        }
        $this->app->fileSelection()->set($side, new SelectedFile(SelectedFile::UPLOAD, $files[0], 'Uploaded file', $container));
    }

    public function resetFile(Side $side): void
    {
        $this->app->fileSelection()->reset($side);
    }

    /* ----- other actions ----- */

    public function reset(Side $side): void
    {
        $this->app->sources()->reset($side);
    }

    /**
     * Download Dropbox/OneDrive online-only files in both active folders.
     *
     * @return array{requested: int, downloaded: int, failed: list<array{file: string, error: string}>}
     */
    public function hydrateCloudFiles(): array
    {
        $roots = [];
        foreach (Side::cases() as $side) {
            $root = realpath($this->app->sources()->active($side)->root);
            if ($root !== false) {
                $roots[] = $root;
            }
        }
        $hydrator = $this->app->cloudHydrator();
        return $hydrator->hydrate($hydrator->findPlaceholders($roots));
    }

    /** Upload chunk size: 4 MB, but always well below PHP's post_max_size. */
    public function chunkSize(): int
    {
        $value = trim((string) ini_get('post_max_size'));
        $number = (int) $value;
        $bytes = match (strtolower(substr($value, -1))) {
            'g' => $number * 1024 ** 3,
            'm' => $number * 1024 ** 2,
            'k' => $number * 1024,
            default => $number,
        };
        return $bytes > 0 ? max(64 * 1024, min(self::MAX_CHUNK_BYTES, intdiv($bytes, 2))) : self::MAX_CHUNK_BYTES;
    }

    /* ----- helpers ----- */

    /**
     * Fill a new workspace container via $fill(filesDir, container), then activate it.
     *
     * @param callable(string, string): void $fill
     */
    private function importIntoWorkspace(Side $side, string &$label, string $type, callable $fill): void
    {
        $workspace = $this->app->workspace();
        $container = $workspace->createContainer();
        try {
            $files = Workspace::filesDir($container);
            $fill($files, $container);
            $root = $workspace->unwrapSingleFolder($files);
            $count = $this->countFiles($root, 'The source did not contain any files.');
        } catch (Throwable $e) {
            $workspace->remove($container);
            throw $e;
        }
        $this->app->sources()->activate($side, new FolderSource($type, $root, "$label · $count file(s)", $container));
    }

    private function countFiles(string $root, string $emptyMessage): int
    {
        $count = count($this->app->scanner()->scan($root)['files']);
        if ($count === 0) {
            throw new AppException($emptyMessage);
        }
        return $count;
    }
}
