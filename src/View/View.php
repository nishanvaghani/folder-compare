<?php

declare(strict_types=1);

namespace App\View;

/**
 * Minimal PHP template renderer. Templates live in /templates and use e() for escaping.
 */
final class View
{
    private const TEMPLATE_DIR = __DIR__ . '/../../templates';

    /**
     * @param array<string, mixed> $data Variables available inside the template.
     */
    public static function render(string $template, array $data = []): void
    {
        $file = self::TEMPLATE_DIR . '/' . $template . '.php';
        if (!is_file($file)) {
            throw new \RuntimeException("Template not found: $template");
        }
        (static function (string $__file, array $__data): void {
            extract($__data, EXTR_SKIP);
            require $__file;
        })($file, $data);
    }

    /** JSON for embedding in <script type="application/json"> safely. */
    public static function json(mixed $data): string
    {
        return (string) json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
