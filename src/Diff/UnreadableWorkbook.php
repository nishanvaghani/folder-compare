<?php

declare(strict_types=1);

namespace App\Diff;

use App\AppException;

/** The file has an Excel extension but is not a workbook any reader understands. */
final class UnreadableWorkbook extends AppException
{
}
