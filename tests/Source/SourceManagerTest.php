<?php

declare(strict_types=1);

namespace App\Tests\Source;

use App\AppException;
use App\Application;
use App\Http\Session;
use App\Source\FolderSource;
use App\Source\Side;
use App\Source\SourceManager;
use App\Tests\TestCase;

final class SourceManagerTest extends TestCase
{
    public function testExpiredUploadDoesNotFallBackToTheConfiguredFolder(): void
    {
        $app = new Application($this->config(), Session::inMemory());
        $gone = $this->tempDir() . DIRECTORY_SEPARATOR . 'expired-upload';
        $app->sources()->activate(Side::Customer, new FolderSource(FolderSource::UPLOAD, $gone, 'Uploaded ZIP · job.zip'));

        $this->expectException(AppException::class);
        $this->expectExceptionMessageMatches('/CUSTOMER source "Uploaded ZIP · job.zip" is no longer available/');
        $app->sources()->roots(requireWritableDestination: true);
    }

    public function testRootsIdChangesWhenAFolderChanges(): void
    {
        self::assertSame(SourceManager::rootsId(['A', 'B']), SourceManager::rootsId(['A', 'B']));
        self::assertNotSame(SourceManager::rootsId(['A', 'B']), SourceManager::rootsId(['A', 'C']));
    }
}
