<?php

declare(strict_types=1);

namespace App\Tests\Source;

use App\AppException;
use App\Source\InputResolver;
use App\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class InputResolverTest extends TestCase
{
    #[DataProvider('localInputs')]
    public function testRecognisesLocalPaths(string $input, string $expected): void
    {
        self::assertSame($expected, InputResolver::localPath($input));
    }

    public static function localInputs(): array
    {
        return [
            'windows path' => ['D:\Jobs\Customer\Board-1234 REV A', 'D:\Jobs\Customer\Board-1234 REV A'],
            'quoted (Copy as path)' => ['"C:\Users\me\Dropbox\Job 12"', 'C:\Users\me\Dropbox\Job 12'],
            'forward slashes' => ['D:/Jobs/Job 12/', 'D:/Jobs/Job 12/'],
            'UNC share' => ['\\\\server\share\Job', '\\\\server\share\Job'],
            'file URL' => ['file:///D:/Jobs/Job%2012', 'D:/Jobs/Job 12'],
            'file URL to share' => ['file://server/share/Job', '\\\\server\share\Job'],
            'unix path' => ['/home/user/jobs', '/home/user/jobs'],
        ];
    }

    #[DataProvider('webInputs')]
    public function testWebUrlsAreNotLocalPaths(string $input): void
    {
        self::assertNull(InputResolver::localPath($input));
    }

    public static function webInputs(): array
    {
        return [
            ['https://www.dropbox.com/scl/fo/abc/def?dl=0'],
            ['http://example.com/file.zip'],
            ['www.example.com/file.zip'],
        ];
    }

    public function testDropboxLinksBecomeDirectDownloads(): void
    {
        self::assertSame(
            'https://www.dropbox.com/scl/fo/abc/def?rlkey=xyz&dl=1',
            InputResolver::webUrl('https://www.dropbox.com/scl/fo/abc/def?rlkey=xyz&dl=0'),
        );
    }

    public function testGoogleDriveFileLinksBecomeDirectDownloads(): void
    {
        self::assertSame(
            'https://drive.google.com/uc?export=download&id=1AbC_d',
            InputResolver::webUrl('https://drive.google.com/file/d/1AbC_d/view?usp=sharing'),
        );
    }

    public function testGoogleDriveFolderLinksAreRejected(): void
    {
        $this->expectException(AppException::class);
        InputResolver::webUrl('https://drive.google.com/drive/folders/abc');
    }

    public function testSchemeIsAddedWhenMissing(): void
    {
        self::assertSame('https://example.com/a.zip', InputResolver::webUrl('example.com/a.zip'));
    }
}
