<?php

namespace App\Jobs;

use App\Google\Analytics;
use App\Google\Sheets;
use App\Models\Crawl;
use App\Models\GoogleConnection;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** One step of a Google Sheets export: create the spreadsheet, or append the next rows; then queues the next step. */
class ExportCrawlToSheets implements ShouldQueue
{
    use Queueable;

    public int $timeout = 55;

    public int $tries = 2;

    public function __construct(public int $crawlId, public int $connectionId, public ?string $spreadsheetId = null, public string $tab = 'pages', public int $afterId = 0) {}

    public function handle(): void
    {
        $crawl = Crawl::with('project')->find($this->crawlId);
        $connection = GoogleConnection::find($this->connectionId);
        if ($crawl === null || $connection === null) {
            return;
        }

        try {
            if ($this->spreadsheetId === null) {
                self::dispatch($this->crawlId, $this->connectionId, Sheets::create($connection, $crawl));

                return;
            }
            $last = Sheets::appendStep($connection, $crawl, $this->spreadsheetId, $this->tab, $this->afterId);
        } catch (\Throwable $e) {
            $crawl->update(['sheet_state' => 'error', 'sheet_error' => mb_substr(Analytics::explain($e), 0, 500)]);

            return;
        }

        if ($last !== null) {
            self::dispatch($this->crawlId, $this->connectionId, $this->spreadsheetId, $this->tab, $last);
        } elseif ($this->tab === 'pages') {
            self::dispatch($this->crawlId, $this->connectionId, $this->spreadsheetId, 'issues');
        } else {
            $crawl->update(['sheet_state' => 'done', 'sheet_error' => null]);
        }
    }
}
