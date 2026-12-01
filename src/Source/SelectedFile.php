<?php

declare(strict_types=1);

namespace App\Source;

/**
 * One file chosen for single-file comparison.
 *
 * Types: path (a file on this computer), upload (uploaded from the browser),
 * url (downloaded). Uploaded/downloaded files live in a workspace container.
 */
final class SelectedFile
{
    public const PATH = 'path';
    public const UPLOAD = 'upload';
    public const URL = 'url';

    public function __construct(
        public readonly string $type,
        public readonly string $path,
        public readonly string $label,
        public readonly ?string $container = null,
    ) {
    }

    public function isTemporary(): bool
    {
        return $this->container !== null;
    }

    /**
     * @return array{type: string, path: string, label: string, container: string|null}
     */
    public function toArray(): array
    {
        return ['type' => $this->type, 'path' => $this->path, 'label' => $this->label, 'container' => $this->container];
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): ?self
    {
        if (!isset($data['type'], $data['path'], $data['label'])) {
            return null;
        }
        return new self((string) $data['type'], (string) $data['path'], (string) $data['label'], $data['container'] ?? null);
    }
}
