<?php

declare(strict_types=1);

namespace App\Tests\History;

use App\Application;
use App\History\HistoryRecorder;
use App\History\HistoryStore;
use App\Http\Session;
use App\Tests\TestCase;

final class HistoryTest extends TestCase
{
    public function testCreateGetListAndSearch(): void
    {
        $store = new HistoryStore($this->config());
        $a = $store->create(['type' => 'folders', 'title' => 'Board A', 'user' => 'Asha', 'summary' => ['same' => 3]]);
        $b = $store->create(['type' => 'files', 'title' => 'bom.xlsx', 'user' => 'Ravi', 'note' => 'ECO 42 approved']);

        self::assertSame('Board A', $store->get($a)['title']);

        $all = $store->list();
        self::assertSame(2, $all['total']);
        self::assertArrayNotHasKey('search', $all['items'][0]);

        self::assertSame([$b], array_column($store->list('eco 42')['items'], 'id'), 'note is searchable, case-insensitive');
        self::assertSame([$a], array_column($store->list('asha')['items'], 'id'), 'user is searchable');
        self::assertSame([$a], array_column($store->list('', 'folders')['items'], 'id'));
    }

    public function testUpdateNoteAndDelete(): void
    {
        $store = new HistoryStore($this->config());
        $id = $store->create(['type' => 'files', 'title' => 'x']);
        $store->update($id, function (array $e) {
            $e['note'] = 'checked';
            return $e;
        });
        self::assertSame('checked', $store->get($id)['note']);
        self::assertSame('checked', $store->list('checked')['items'][0]['note']);

        $store->delete($id);
        self::assertNull($store->get($id));
        self::assertSame(0, $store->list()['total']);
    }

    public function testPruneKeepsNewestEntries(): void
    {
        $store = new HistoryStore($this->config(['history' => ['max_entries' => 2]]));
        $ids = [];
        for ($i = 0; $i < 4; $i++) {
            $ids[] = $store->create(['type' => 'files', 'title' => "t$i"]);
        }
        rsort($ids);
        self::assertSame(array_slice($ids, 0, 2), array_column($store->list()['items'], 'id'));
    }

    public function testRejectsInvalidIds(): void
    {
        $store = new HistoryStore($this->config());
        self::assertFalse($store->isValidId('../../etc/passwd'));
        self::assertFalse($store->isValidId('20260101-120000-zzzzzz'));
        $this->expectException(\App\AppException::class);
        $store->get('..\\secret');
    }

    public function testRecorderLinksViewsAndCopiesToTheFolderComparison(): void
    {
        $_SERVER['HTTP_X_USER_NAME'] = rawurlencode('Asha Patel');
        try {
            $app = new Application($this->config(), Session::inMemory());
            $recorder = $app->historyRecorder();

            $result = ['summary' => ['same' => 1, 'different' => 1, 'missing' => 0, 'extra' => 0, 'offline' => 0],
                'stats' => ['elapsed_ms' => 5], 'folders' => ['missing' => [], 'extra' => []],
                'files' => [['path' => 'a.txt', 'status' => 'different']]];
            $id = $recorder->folderComparison($result);
            self::assertNotNull($id);

            $recorder->folderFileViewed('a.txt', ['type' => 'text', 'file' => 'a.txt', 'diff' => "@@\n-old\n+new\n+more\n"]);
            $recorder->folderFileViewed('a.txt', ['type' => 'text', 'file' => 'a.txt', 'diff' => "-x\n+y\n"]);
            $recorder->copied(['copied' => ['a.txt'], 'failed' => [], 'message' => '']);

            $entry = $app->history()->get($id);
            self::assertSame('Asha Patel', $entry['user']);
            self::assertSame($result, $entry['result']);
            self::assertCount(1, $entry['files'], 'opening a file again replaces the earlier view');
            self::assertSame(['type' => 'text', 'added' => 1, 'removed' => 1], $entry['files'][0]['summary']);
            self::assertSame(['a.txt'], $entry['copies'][0]['copied']);

            $meta = $app->history()->list()['items'][0];
            self::assertSame(1, $meta['files_viewed']);
            self::assertSame(1, $meta['files_copied']);
        } finally {
            unset($_SERVER['HTTP_X_USER_NAME']);
        }
    }

    public function testLargeResultsKeepOnlyTheSummary(): void
    {
        $app = new Application($this->config(['history' => ['max_result_bytes' => 100]]), Session::inMemory());
        $result = ['type' => 'text', 'file' => 'big.txt', 'diff' => str_repeat("+line\n", 100)];
        $id = $app->historyRecorder()->fileComparison($result);

        $entry = $app->history()->get($id);
        self::assertNull($entry['result']);
        self::assertSame(100, $entry['summary']['added']);
        self::assertFalse($app->history()->list()['items'][0]['result_stored']);
    }

    public function testExcelSummaryCountsLevels(): void
    {
        $summary = HistoryRecorder::resultSummary(['type' => 'excel', 'sheets' => [
            ['counts' => ['added' => 1, 'removed' => 0, 'changed' => 3, 'same' => 9], 'change_levels' => ['high' => 2, 'medium' => 1, 'low' => 1]],
            ['counts' => ['added' => 0, 'removed' => 1, 'changed' => 0, 'same' => 2], 'change_levels' => ['high' => 1]],
        ]]);
        self::assertSame(['added' => 1, 'removed' => 1, 'changed' => 3, 'same' => 11], $summary['rows']);
        self::assertSame(['high' => 3, 'medium' => 1, 'low' => 1], $summary['levels']);
    }

    public function testTitleNamesBothFoldersAndDisambiguatesSameNames(): void
    {
        $title = new \ReflectionMethod(HistoryRecorder::class, 'title');
        self::assertSame('REV A ↔ REV B', $title->invoke(null, ['path' => 'D:\\Jobs\\REV A'], ['path' => 'D:\\Jobs\\REV B']));
        self::assertSame('Local\\REV A ↔ Dropbox\\REV A',
            $title->invoke(null, ['path' => 'D:\\Local\\REV A'], ['path' => 'C:/Dropbox/REV A/']));
        self::assertSame('Uploaded ZIP · job.zip ↔ B', $title->invoke(null, ['path' => null, 'label' => 'Uploaded ZIP · job.zip'], ['path' => '/x/B']));
    }
}
