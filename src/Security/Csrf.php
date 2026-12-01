<?php

declare(strict_types=1);

namespace App\Security;

use App\AppException;
use App\Http\Session;

final class Csrf
{
    public function __construct(private readonly Session $session)
    {
    }

    public function token(): string
    {
        return $this->session->csrfToken();
    }

    public function verify(string $token): void
    {
        if ($token === '' || !hash_equals($this->token(), $token)) {
            throw new AppException('Invalid security token. Refresh the page and try again.');
        }
    }
}
