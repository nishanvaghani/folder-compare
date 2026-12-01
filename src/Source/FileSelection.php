<?php

declare(strict_types=1);

namespace App\Source;

use App\AppException;
use App\Http\Session;
use App\Workspace\Workspace;

/**
 * Remembers (in the session) the two files chosen for single-file comparison.
 */
final class FileSelection
{
    private const KEY = 'file_sources';

    public function __construct(
        private readonly Session $session,
        private readonly Workspace $workspace,
    ) {
    }

    public function get(Side $side): ?SelectedFile
    {
        $stored = $this->session->get(self::KEY, [])[$side->value] ?? null;
        $file = is_array($stored) ? SelectedFile::fromArray($stored) : null;
        return $file !== null && is_file($file->path) ? $file : null;
    }

    /** Select $file for $side; deletes the previous temporary copy. */
    public function set(Side $side, SelectedFile $file): void
    {
        $previous = $this->session->update(function (array &$session) use ($side, $file) {
            $previous = $session[self::KEY][$side->value]['container'] ?? null;
            $session[self::KEY][$side->value] = $file->toArray();
            return $previous;
        });
        if ($previous !== null && $previous !== $file->container) {
            $this->workspace->remove($previous);
        }
    }

    public function reset(Side $side): void
    {
        $previous = $this->session->update(function (array &$session) use ($side) {
            $previous = $session[self::KEY][$side->value]['container'] ?? null;
            unset($session[self::KEY][$side->value]);
            return $previous;
        });
        $this->workspace->remove($previous);
    }

    /** Exchange File A and File B. */
    public function swap(): void
    {
        $this->session->update(function (array &$session) {
            $files = $session[self::KEY] ?? [];
            $session[self::KEY] = array_filter([
                Side::Master->value => $files[Side::Customer->value] ?? null,
                Side::Customer->value => $files[Side::Master->value] ?? null,
            ]);
        });
    }

    /**
     * Both selected files.
     *
     * @return array{0: string, 1: string} [file A (MASTER), file B (CUSTOMER)]
     */
    public function both(): array
    {
        $master = $this->get(Side::Master);
        $customer = $this->get(Side::Customer);
        if ($master === null || $customer === null) {
            throw new AppException('Choose both files first (File A and File B).');
        }
        return [$master->path, $customer->path];
    }

    /**
     * Information safe to send to the browser.
     *
     * @return array<string, array{type: string, label: string, name: string, size: int, path: string|null, temporary: bool}|null>
     */
    public function describe(): array
    {
        $result = [];
        foreach (Side::cases() as $side) {
            $file = $this->get($side);
            $result[$side->value] = $file === null ? null : [
                'type' => $file->type,
                'label' => $file->label,
                'name' => basename($file->path),
                'size' => (int) filesize($file->path),
                'path' => $file->isTemporary() ? null : $file->path,
                'temporary' => $file->isTemporary(),
            ];
        }
        return $result;
    }
}
