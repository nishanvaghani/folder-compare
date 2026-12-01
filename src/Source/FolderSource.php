<?php

declare(strict_types=1);

namespace App\Source;

/**
 * Where one side's files come from.
 *
 * Types:
 *   default - the folder from config/config.php
 *   path    - a folder on this computer typed in by the user
 *   upload  - an uploaded folder/ZIP (or local ZIP) extracted into a workspace container
 *   url     - a ZIP/file downloaded from a URL into a workspace container
 */
final class FolderSource
{
    public const DEFAULT = 'default';
    public const PATH = 'path';
    public const UPLOAD = 'upload';
    public const URL = 'url';

    public function __construct(
        public readonly string $type,
        public readonly string $root,
        public readonly string $label,
        /** Workspace container holding a temporary copy; null for real folders. */
        public readonly ?string $container = null,
    ) {
    }

    /** True when the files are a temporary copy (upload / URL), not the user's real folder. */
    public function isTemporary(): bool
    {
        return $this->container !== null;
    }

    /**
     * @return array{type: string, root: string, label: string, container: string|null}
     */
    public function toArray(): array
    {
        return ['type' => $this->type, 'root' => $this->root, 'label' => $this->label, 'container' => $this->container];
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): ?self
    {
        if (!isset($data['type'], $data['root'], $data['label'])) {
            return null;
        }
        return new self((string) $data['type'], (string) $data['root'], (string) $data['label'], $data['container'] ?? null);
    }
}
