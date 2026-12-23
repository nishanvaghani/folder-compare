<?php

declare(strict_types=1);

namespace App\Source;

use App\AppException;
use App\Config;
use App\Http\Session;
use App\Workspace\Workspace;

/**
 * Keeps track (in the session) of which folder each side is compared from,
 * and of uploads that are in progress.
 */
final class SourceManager
{
    private const SOURCES_KEY = 'sources';
    private const UPLOADS_KEY = 'uploads';

    public function __construct(
        private readonly Config $config,
        private readonly Session $session,
        private readonly Workspace $workspace,
    ) {
    }

    public function default(Side $side): FolderSource
    {
        $path = $side === Side::Master ? $this->config->sourceFolder : $this->config->destinationFolder;
        $real = realpath($path);
        return new FolderSource(FolderSource::DEFAULT, $real !== false ? $real : $path, 'Configured folder');
    }

    public function active(Side $side): FolderSource
    {
        $source = $this->stored($side);
        return $source !== null && is_dir($source->root) ? $source : $this->default($side);
    }

    /** Fingerprint of the compared folders; copy.php refuses to write when the folders changed since. */
    public static function rootsId(array $roots): string
    {
        return hash('sha256', implode("\0", $roots));
    }

    private function stored(Side $side): ?FolderSource
    {
        $stored = $this->session->get(self::SOURCES_KEY, [])[$side->value] ?? null;
        return is_array($stored) ? FolderSource::fromArray($stored) : null;
    }

    /** Make $source the active source of $side; deletes the previous temporary copy. */
    public function activate(Side $side, FolderSource $source): void
    {
        $previous = $this->session->update(function (array &$session) use ($side, $source) {
            $previous = $session[self::SOURCES_KEY][$side->value]['container'] ?? null;
            $session[self::SOURCES_KEY][$side->value] = $source->toArray();
            return $previous;
        });
        if ($previous !== null && $previous !== $source->container) {
            $this->workspace->remove($previous);
        }
    }

    public function reset(Side $side): void
    {
        $previous = $this->session->update(function (array &$session) use ($side) {
            $previous = $session[self::SOURCES_KEY][$side->value]['container'] ?? null;
            unset($session[self::SOURCES_KEY][$side->value]);
            return $previous;
        });
        $this->workspace->remove($previous);
    }

    /**
     * Both active folders, validated.
     *
     * @return array{0: string, 1: string} [MASTER root, CUSTOMER root]
     */
    public function roots(bool $requireWritableDestination = false): array
    {
        foreach (Side::cases() as $side) {
            $stored = $this->stored($side);
            if ($stored === null) {
                continue;
            }
            // A chosen source that is gone (e.g. an expired upload) must not silently become the configured folder.
            if (!is_dir($stored->root)) {
                throw new AppException(strtoupper($side->value) . ' source "' . $stored->label . '" is no longer available '
                    . '(uploads and downloads are removed after 24 hours without use). Choose the ' . strtoupper($side->value) . ' source again.');
            }
            if ($stored->container !== null) {
                @touch($stored->container); // in use: postpone expiry
            }
        }

        $source = realpath($this->active(Side::Master)->root);
        $destination = realpath($this->active(Side::Customer)->root);

        if ($source === false || !is_dir($source)) {
            throw new AppException('MASTER folder not found. Choose a MASTER source or check config/config.php.');
        }
        if ($destination === false || !is_dir($destination)) {
            throw new AppException('CUSTOMER folder not found. Choose a CUSTOMER source or check config/config.php.');
        }

        $sep = DIRECTORY_SEPARATOR;
        if (strcasecmp($source, $destination) === 0 ||
            str_starts_with($destination . $sep, $source . $sep) ||
            str_starts_with($source . $sep, $destination . $sep)) {
            throw new AppException('MASTER and CUSTOMER must be separate, non-nested folders.');
        }
        if (!is_readable($source) || !is_readable($destination)) {
            throw new AppException('Folder permissions are insufficient (folders must be readable).');
        }
        if ($requireWritableDestination && !is_writable($destination)) {
            throw new AppException('The CUSTOMER folder is not writable, so files cannot be copied into it.');
        }

        return [$source, $destination];
    }

    /**
     * Source information that is safe to send to the browser.
     *
     * @return array<string, array{type: string, label: string, path: string|null, temporary: bool, exists: bool}>
     */
    public function describe(): array
    {
        $result = [];
        foreach (Side::cases() as $side) {
            $source = $this->active($side);
            $result[$side->value] = [
                'type' => $source->type,
                'label' => $source->label,
                'path' => $source->isTemporary() ? null : $source->root,
                'temporary' => $source->isTemporary(),
                'exists' => is_dir($source->root),
            ];
        }
        return $result;
    }

    /* ----- uploads in progress ----- */

    /**
     * Register a new upload for $side, discarding older unfinished uploads of the same side and target.
     *
     * @param string $target "folder" (folder comparison) or "file" (single-file comparison)
     */
    public function startUpload(Side $side, string $container, string $target = 'folder'): string
    {
        $id = bin2hex(random_bytes(12));
        $abandoned = $this->session->update(function (array &$session) use ($id, $side, $container, $target) {
            $abandoned = [];
            foreach ($session[self::UPLOADS_KEY] ?? [] as $oldId => $upload) {
                if (($upload['side'] ?? '') === $side->value && ($upload['target'] ?? 'folder') === $target) {
                    $abandoned[] = $upload['container'];
                    unset($session[self::UPLOADS_KEY][$oldId]);
                }
            }
            $session[self::UPLOADS_KEY][$id] = ['side' => $side->value, 'container' => $container, 'target' => $target];
            return $abandoned;
        });
        array_walk($abandoned, fn (string $dir) => $this->workspace->remove($dir));

        return $id;
    }

    /**
     * @return array{side: Side, container: string, target: string}
     */
    public function upload(mixed $id): array
    {
        if (!is_string($id) || !preg_match('/^[0-9a-f]{24}$/', $id)) {
            throw new AppException('Invalid upload id.');
        }
        $upload = $this->session->get(self::UPLOADS_KEY, [])[$id] ?? null;
        if (!is_array($upload) || !is_dir($upload['container'])) {
            throw new AppException('Upload session expired. Please start the upload again.');
        }
        return [
            'side' => Side::from($upload['side']),
            'container' => $upload['container'],
            'target' => $upload['target'] ?? 'folder',
        ];
    }

    public function finishUpload(string $id): void
    {
        $this->session->update(function (array &$session) use ($id) {
            unset($session[self::UPLOADS_KEY][$id]);
        });
    }
}
