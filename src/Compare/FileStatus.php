<?php

declare(strict_types=1);

namespace App\Compare;

enum FileStatus: string
{
    /** Same content in MASTER and CUSTOMER. */
    case Same = 'same';
    /** Present on both sides with different content. */
    case Different = 'different';
    /** Only in MASTER. */
    case Missing = 'missing';
    /** Only in CUSTOMER. */
    case Extra = 'extra';
    /** Content still in the cloud (Dropbox/OneDrive online-only), cannot be compared yet. */
    case Offline = 'offline';

    /** Can MASTER be copied over CUSTOMER for this status? */
    public function isCopyable(): bool
    {
        return $this === self::Missing || $this === self::Different;
    }
}
