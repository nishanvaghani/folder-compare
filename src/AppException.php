<?php

declare(strict_types=1);

namespace App;

/**
 * An expected, user-facing error (bad input, missing folder, limit exceeded).
 * Its message is shown to the user as-is.
 */
class AppException extends \RuntimeException
{
}
