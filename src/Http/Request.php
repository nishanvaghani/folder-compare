<?php

declare(strict_types=1);

namespace App\Http;

use App\AppException;

/**
 * Read-only helpers for the current HTTP request.
 */
final class Request
{
    /**
     * Decode a JSON request body.
     *
     * @return array<string, mixed>
     */
    public static function json(): array
    {
        $data = json_decode((string) file_get_contents('php://input'), true);
        if (!is_array($data)) {
            throw new AppException('Invalid request: expected a JSON body.');
        }
        return $data;
    }

    /** Raw request body, refusing anything larger than $maxBytes. */
    public static function rawBody(int $maxBytes): string
    {
        $data = file_get_contents('php://input', false, null, 0, $maxBytes + 1);
        if ($data === false || strlen($data) > $maxBytes) {
            throw new AppException('Request body is too large.');
        }
        return $data;
    }

    public static function query(string $name): ?string
    {
        $value = $_GET[$name] ?? null;
        return is_string($value) ? $value : null;
    }

    public static function header(string $name): string
    {
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
        $value = $_SERVER[$key] ?? '';
        return is_string($value) ? $value : '';
    }
}
