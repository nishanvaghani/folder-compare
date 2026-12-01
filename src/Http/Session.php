<?php

declare(strict_types=1);

namespace App\Http;

/**
 * PHP session wrapper.
 *
 * The session is read once and the lock released immediately, so parallel
 * requests (e.g. a diff while a compare is running) are not serialized.
 * Writes re-open the session briefly via update().
 */
final class Session
{
    private const CSRF_KEY = 'folder_csrf';

    private function __construct(private readonly bool $persistent)
    {
    }

    public static function start(): self
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        if (empty($_SESSION[self::CSRF_KEY])) {
            $_SESSION[self::CSRF_KEY] = bin2hex(random_bytes(32));
        }
        session_write_close();

        return new self(true);
    }

    /** Session that only lives in memory (CLI tools and tests). */
    public static function inMemory(): self
    {
        $_SESSION ??= [];
        $_SESSION[self::CSRF_KEY] ??= bin2hex(random_bytes(32));

        return new self(false);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    /**
     * Modify session data. The callback receives the session array by reference.
     *
     * @template T
     * @param callable(array<string, mixed>&): T $change
     * @return T
     */
    public function update(callable $change): mixed
    {
        if ($this->persistent) {
            session_start();
        }
        try {
            return $change($_SESSION);
        } finally {
            if ($this->persistent) {
                session_write_close();
            }
        }
    }

    public function csrfToken(): string
    {
        return (string) $_SESSION[self::CSRF_KEY];
    }
}
