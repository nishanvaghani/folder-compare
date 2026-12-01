<?php

declare(strict_types=1);

namespace App\Source;

use App\AppException;

/** The two compared folders. */
enum Side: string
{
    case Master = 'master';
    case Customer = 'customer';

    public static function fromInput(mixed $value): self
    {
        $side = is_string($value) ? self::tryFrom($value) : null;
        if ($side === null) {
            throw new AppException('Invalid side: expected "master" or "customer".');
        }
        return $side;
    }

    public function label(): string
    {
        return strtoupper($this->value);
    }

    public function other(): self
    {
        return $this === self::Master ? self::Customer : self::Master;
    }
}
