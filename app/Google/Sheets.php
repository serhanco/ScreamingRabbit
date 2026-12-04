<?php

namespace App\Google;

use App\Audit\RuleCatalog;
use App\Exports\CrawlCsv;
use App\Jobs\ExportCrawlToSheets;
use App\Models\Crawl;
use App\Models\GoogleConnection;
use App\Models\User;
use Illuminate\Support\Facades\Http;

/**
 * Crawl results into a Google Sheets spreadsheet (docs/09 Faz 7): a "Sayfalar" and a "Sorunlar" tab, written a few
 * thousand rows per queued step so shared hosting time limits hold. The spreadsheet is created in the Google account
 * of the member who asked (drive.file: the app only ever sees files it created).
 */
class Sheets
{
    private const API = 'https://sheets.googleapis.com/v4/spreadsheets';

    public const ROWS_PER_STEP = 2000;

    /** The connection to write with: the asking member's, else whoever linked the project's Google data, else the owner's. */
    public static function connectionFor(Crawl $crawl, ?User $user = null): ?GoogleConnection
    {
        $project = $crawl->project;
        foreach (array_filter([$user?->id, $project->ga4_user_id, $project->gsc_user_id, $project->owner_id]) as $id) {
            $connection = GoogleConnection::query()->where('user_id', $id)->first();
            if ($connection !== null && $connection->scopes !== null && str_contains($connection->scopes, 'drive.file')) {
                return $connection;
            }
        }

        return null;
    }

    /** Queues an export; returns why it cannot start, or null. */
    public static function start(Crawl $crawl, ?User $user = null): ?string
    {
        $connection = self::connectionFor($crawl, $user);
        if ($connection === null) {
            return 'Google Sheets izni olan bir Google bağlantısı yok. "Google bağlantısı" sayfasında yeniden bağlayıp izin ekranındaki tüm kutuları işaretle.';
        }
        $crawl->update(['sheet_state' => 'running', 'sheet_error' => null, 'sheet_url' => null]);
        ExportCrawlToSheets::dispatch($crawl->id, $connection->id);

        return null;
    }

    /** Creates the spreadsheet with both tabs and their header rows; returns its id. */
    public static function create(GoogleConnection $connection, Crawl $crawl): string
    {
        $header = fn (array $cells) => ['values' => array_map(fn ($c) => ['userEnteredValue' => ['stringValue' => $c], 'userEnteredFormat' => ['textFormat' => ['bold' => true]]], $cells)];
        $sheet = fn (int $id, string $title, array $cells) => [
            'properties' => ['sheetId' => $id, 'title' => $title, 'gridProperties' => ['frozenRowCount' => 1]],
            'data' => [['startRow' => 0, 'startColumn' => 0, 'rowData' => [$header($cells)]]],
        ];
        $json = Http::withToken(GoogleClient::accessToken($connection))->timeout(30)->post(self::API, [
            'properties' => ['title' => 'ScreamingRabbit · '.$crawl->project->name.' · '.($crawl->finished_at ?? now())->timezone(config('screamingrabbit.alerts.timezone'))->format('d.m.Y'), 'locale' => 'tr_TR'],
            'sheets' => [$sheet(0, 'Sayfalar', array_values(CrawlCsv::PAGE_COLUMNS)), $sheet(1, 'Sorunlar', ['Önem', 'Sorun', 'URL', 'Ayrıntı', 'Çözüm önerisi'])],
        ])->throw()->json();
        $crawl->update(['sheet_url' => $json['spreadsheetUrl'] ?? 'https://docs.google.com/spreadsheets/d/'.$json['spreadsheetId']]);

        return $json['spreadsheetId'];
    }

    /**
     * Appends the next rows of one tab; returns the last row id written, or null when the tab is complete.
     */
    public static function appendStep(GoogleConnection $connection, Crawl $crawl, string $spreadsheetId, string $tab, int $afterId): ?int
    {
        if ($tab === 'pages') {
            $rows = $crawl->pages()->where('id', '>', $afterId)->orderBy('id')->limit(self::ROWS_PER_STEP)->get();
            $values = $rows->map(fn ($page) => array_map(fn ($col) => self::cell($page->{$col}), array_keys(CrawlCsv::PAGE_COLUMNS)))->all();
            $range = 'Sayfalar!A1';
        } else {
            $catalog = RuleCatalog::all();
            $rows = $crawl->issues()->leftJoin('crawl_pages', 'crawl_pages.id', '=', 'crawl_issues.page_id')->where('crawl_issues.id', '>', $afterId)
                ->orderBy('crawl_issues.id')->limit(self::ROWS_PER_STEP)
                ->get(['crawl_issues.id', 'crawl_issues.rule', 'crawl_issues.severity', 'crawl_issues.detail', 'crawl_pages.url']);
            $values = $rows->map(fn ($issue) => [
                RuleCatalog::SEVERITIES[$issue->severity] ?? $issue->severity, $catalog[$issue->rule]['title'] ?? $issue->rule,
                (string) $issue->url, (string) $issue->detail, $catalog[$issue->rule]['fix'] ?? '',
            ])->all();
            $range = 'Sorunlar!A1';
        }
        if ($values === []) {
            return null;
        }
        // RAW: text that looks like a formula stays text.
        Http::withToken(GoogleClient::accessToken($connection))->timeout(45)
            ->post(self::API.'/'.$spreadsheetId.'/values/'.rawurlencode($range).':append?valueInputOption=RAW&insertDataOption=INSERT_ROWS', ['values' => $values])->throw();

        return $rows->count() < self::ROWS_PER_STEP ? null : (int) $rows->last()->id;
    }

    private static function cell(mixed $value): string|int|float
    {
        return match (true) {
            is_bool($value) => $value ? 'Evet' : 'Hayır',
            is_int($value), is_float($value) => $value,
            default => mb_substr((string) $value, 0, 5000),
        };
    }
}
