<?php

namespace App\Google;

use App\Crawler\UrlNormalizer;
use App\Models\GoogleConnection;
use App\Models\Project;
use App\Models\User;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Google Analytics 4 (docs/09 Faz 7): visits, engagement and key events (conversions) per traffic source and landing
 * page, read once a day with the Google connection of the member who picked the property. Visits from AI assistants
 * (ChatGPT, Perplexity, Gemini, Copilot, Claude…) are told apart by their referral source.
 */
class Analytics
{
    private const ADMIN_API = 'https://analyticsadmin.googleapis.com/v1beta';

    private const DATA_API = 'https://analyticsdata.googleapis.com/v1beta';

    /** Referral sources of AI assistants, matched against GA4's sessionSource. */
    public const AI_SOURCES = [
        'chatgpt' => ['ChatGPT', '/(^|\.)(chatgpt\.com|chat\.openai\.com|openai\.com)$/'],
        'perplexity' => ['Perplexity', '/(^|\.)perplexity\.ai$/'],
        'gemini' => ['Gemini', '/(^|\.)(gemini\.google\.com|bard\.google\.com)$/'],
        'copilot' => ['Copilot', '/(^|\.)(copilot\.microsoft\.com|copilot\.cloud\.microsoft)$/'],
        'claude' => ['Claude', '/(^|\.)claude\.ai$/'],
        'deepseek' => ['DeepSeek', '/(^|\.)deepseek\.com$/'],
        'other' => ['Diğer AI', '/(^|\.)(you\.com|phind\.com|poe\.com|meta\.ai|grok\.com|mistral\.ai|kagi\.com)$/'],
    ];

    private const DAYS = 56;

    /** Which AI assistant a GA4 session source is, or null. */
    public static function aiSource(string $source): ?string
    {
        $host = strtolower(trim($source));
        foreach (self::AI_SOURCES as $key => [, $pattern]) {
            if (preg_match($pattern, $host)) {
                return $key;
            }
        }

        return null;
    }

    /**
     * GA4 properties the user's own connection can read. Never call this for anyone but that user.
     *
     * @return array<string, string> "properties/123" => "Account › Property"
     */
    public static function properties(?User $user): array
    {
        $connection = GoogleClient::configured() ? GoogleClient::connectionOf($user) : null;
        if ($connection === null) {
            return [];
        }

        return Cache::remember("ga4_properties:{$connection->id}", now()->addMinutes(10), function () use ($connection) {
            $out = [];
            $token = null;
            do {
                $page = Http::withToken(GoogleClient::accessToken($connection))->timeout(15)
                    ->get(self::ADMIN_API.'/accountSummaries', array_filter(['pageSize' => 200, 'pageToken' => $token]))->throw()->json();
                foreach ($page['accountSummaries'] ?? [] as $account) {
                    foreach ($account['propertySummaries'] ?? [] as $property) {
                        $out[$property['property']] = ($account['displayName'] ?? '').' › '.($property['displayName'] ?? $property['property']);
                    }
                }
                $token = $page['nextPageToken'] ?? null;
            } while ($token);
            asort($out);

            return $out;
        });
    }

    /** Why the user's GA4 list cannot be read, in plain Turkish, or null. */
    public static function problem(?User $user): ?string
    {
        if (GoogleClient::connectionOf($user) === null) {
            return null;
        }
        try {
            return self::properties($user) === [] ? 'Bağlı Google hesabının erişebildiği bir GA4 mülkü yok.' : null;
        } catch (\Throwable $e) {
            return self::explain($e);
        }
    }

    public static function explain(\Throwable $e): string
    {
        $body = $e instanceof RequestException ? (string) $e->response->body() : $e->getMessage();

        return match (true) {
            str_contains($body, 'insufficient') || str_contains($body, 'ACCESS_TOKEN_SCOPE_INSUFFICIENT') => 'Google bağlantısında Analytics izni yok. "Google bağlantısı" sayfasında yeniden bağla ve izin ekranındaki tüm kutuları (Analytics, Sheets) işaretle.',
            str_contains($body, 'sheets.googleapis') && (str_contains($body, 'SERVICE_DISABLED') || str_contains($body, 'has not been used')) => 'Google Cloud projende "Google Sheets API" kapalı: https://console.cloud.google.com/apis/library/sheets.googleapis.com adresinde "Etkinleştir"e bas.',
            str_contains($body, 'analyticsadmin') && (str_contains($body, 'SERVICE_DISABLED') || str_contains($body, 'has not been used')) => 'Google Cloud projende "Google Analytics Admin API" kapalı: https://console.cloud.google.com/apis/library/analyticsadmin.googleapis.com adresinde "Etkinleştir"e bas.',
            str_contains($body, 'SERVICE_DISABLED') || str_contains($body, 'has not been used') => 'Google Cloud projende "Google Analytics Data API" kapalı: https://console.cloud.google.com/apis/library/analyticsdata.googleapis.com adresinde "Etkinleştir"e bas.',
            str_contains($body, 'invalid_grant') => 'Google bağlantısının süresi dolmuş; "Google bağlantısı" sayfasından yeniden bağla.',
            str_contains($body, 'PERMISSION_DENIED') => 'Bu Google hesabının seçili GA4 mülküne erişimi yok.',
            default => 'GA4 verisi alınamadı: '.mb_substr(strip_tags($body), 0, 200),
        };
    }

    /** Projects with a GA4 property: refreshed once a day. */
    public static function runAll(): void
    {
        if (! GoogleClient::configured()) {
            return;
        }
        $connections = GoogleConnection::query()->get()->keyBy('user_id');
        Project::query()->whereNotNull('ga4_property')->whereIn('ga4_user_id', $connections->keys())
            ->where(fn ($q) => $q->whereNull('ga4_synced_on')->orWhere('ga4_synced_on', '<', now()->toDateString()))
            ->limit(5)->get()
            ->each(fn (Project $project) => self::sync($project, $connections[$project->ga4_user_id]));
    }

    public static function sync(Project $project, ?GoogleConnection $connection = null): bool
    {
        $connection ??= $project->ga4_user_id ? GoogleConnection::query()->where('user_id', $project->ga4_user_id)->first() : null;
        if ($connection === null || blank($project->ga4_property)) {
            return false;
        }

        try {
            $sources = self::report($connection, $project->ga4_property, [
                'dateRanges' => [['startDate' => self::DAYS.'daysAgo', 'endDate' => 'yesterday']],
                'dimensions' => [['name' => 'date'], ['name' => 'sessionSource']],
                'metrics' => [['name' => 'sessions'], ['name' => 'engagedSessions'], ['name' => 'keyEvents']],
                'limit' => 20000,
            ]);
            $pages = self::report($connection, $project->ga4_property, [
                'dateRanges' => [['startDate' => '28daysAgo', 'endDate' => 'yesterday']],
                'dimensions' => [['name' => 'landingPage'], ['name' => 'sessionSource']],
                'metrics' => [['name' => 'sessions'], ['name' => 'engagedSessions'], ['name' => 'keyEvents']],
                'orderBys' => [['metric' => ['metricName' => 'sessions'], 'desc' => true]],
                'limit' => 10000,
            ]);
        } catch (\Throwable $e) {
            $project->forceFill(['ga4_error' => mb_substr(self::explain($e), 0, 500)])->saveQuietly();
            Log::warning("GA4 senkronu başarısız ({$project->name}): ".$e->getMessage());

            return false;
        }

        $origin = rtrim(preg_replace('#^(https?://[^/]+).*$#', '$1', $project->base_url), '/');
        $byPage = [];
        foreach ($pages as $row) {
            [$path, $source] = $row['dims'];
            if ($path === '' || $path === '(not set)') {
                continue;
            }
            $url = $origin.(str_starts_with($path, '/') ? $path : '/'.$path);
            $byPage[$url] ??= ['sessions' => 0, 'engaged' => 0, 'key_events' => 0, 'ai_sessions' => 0];
            $byPage[$url]['sessions'] += $row['metrics'][0];
            $byPage[$url]['engaged'] += $row['metrics'][1];
            $byPage[$url]['key_events'] += $row['metrics'][2];
            if (self::aiSource($source) !== null) {
                $byPage[$url]['ai_sessions'] += $row['metrics'][0];
            }
        }
        uasort($byPage, fn ($a, $b) => $b['sessions'] <=> $a['sessions']);

        DB::transaction(function () use ($project, $sources, $byPage) {
            DB::table('ga4_source_days')->where('project_id', $project->id)->delete();
            foreach (array_chunk($sources, 500) as $chunk) {
                DB::table('ga4_source_days')->insert(array_map(fn ($row) => [
                    'project_id' => $project->id, 'day' => substr($row['dims'][0], 0, 4).'-'.substr($row['dims'][0], 4, 2).'-'.substr($row['dims'][0], 6, 2),
                    'source' => mb_substr($row['dims'][1], 0, 191), 'sessions' => $row['metrics'][0], 'engaged' => $row['metrics'][1], 'key_events' => $row['metrics'][2],
                ], $chunk));
            }
            DB::table('ga4_pages')->where('project_id', $project->id)->delete();
            foreach (array_chunk(array_slice($byPage, 0, 2000, true), 500, true) as $chunk) {
                DB::table('ga4_pages')->insert(array_map(fn ($url, $m) => ['project_id' => $project->id, 'page' => $url, 'page_hash' => UrlNormalizer::hash($url)] + $m, array_keys($chunk), $chunk));
            }
        });
        $project->forceFill(['ga4_synced_on' => now()->toDateString(), 'ga4_error' => null])->saveQuietly();

        return true;
    }

    /**
     * Visits and key events in the last 28 days against the 28 before, and AI assistant visits per assistant.
     *
     * @return array<string, mixed>|null
     */
    public static function summary(Project $project): ?array
    {
        $rows = DB::table('ga4_source_days')->where('project_id', $project->id)->get();
        if ($rows->isEmpty()) {
            return null;
        }
        $end = $rows->max('day');
        $split = now()->parse($end)->subDays(27)->toDateString();
        $now = $rows->where('day', '>=', $split);
        $before = $rows->where('day', '<', $split);
        $ai = fn ($set) => $set->filter(fn ($r) => self::aiSource($r->source) !== null);

        return [
            'sessions' => (int) $now->sum('sessions'), 'sessions_before' => (int) $before->sum('sessions'),
            'key_events' => (int) $now->sum('key_events'), 'key_events_before' => (int) $before->sum('key_events'),
            'engagement' => $now->sum('sessions') > 0 ? round($now->sum('engaged') / $now->sum('sessions') * 100) : null,
            'ai_sessions' => (int) $ai($now)->sum('sessions'), 'ai_sessions_before' => (int) $ai($before)->sum('sessions'),
            'ai_key_events' => (int) $ai($now)->sum('key_events'),
            'ai_by_source' => $ai($now)->groupBy(fn ($r) => self::aiSource($r->source))
                ->map(fn ($set, $key) => ['label' => self::AI_SOURCES[$key][0], 'sessions' => (int) $set->sum('sessions'), 'key_events' => (int) $set->sum('key_events')])
                ->sortByDesc('sessions')->values()->all(),
            'ai_pages' => DB::table('ga4_pages')->where('project_id', $project->id)->where('ai_sessions', '>', 0)->orderByDesc('ai_sessions')->limit(10)
                ->get(['page', 'ai_sessions', 'sessions', 'key_events'])->map(fn ($r) => (array) $r)->all(),
            'top_pages' => DB::table('ga4_pages')->where('project_id', $project->id)->orderByDesc('sessions')->limit(10)
                ->get(['page', 'sessions', 'engaged', 'key_events'])->map(fn ($r) => (array) $r)->all(),
            'until' => $end,
        ];
    }

    /**
     * One GA4 Data API report as plain rows.
     *
     * @param  array<string, mixed>  $body
     * @return list<array{dims: list<string>, metrics: list<int>}>
     */
    private static function report(GoogleConnection $connection, string $property, array $body): array
    {
        $connection->countCall();
        $json = Http::withToken(GoogleClient::accessToken($connection))->timeout(30)
            ->post(self::DATA_API.'/'.$property.':runReport', $body)->throw()->json();

        return array_map(fn ($row) => [
            'dims' => array_map(fn ($v) => (string) ($v['value'] ?? ''), $row['dimensionValues'] ?? []),
            'metrics' => array_map(fn ($v) => (int) round((float) ($v['value'] ?? 0)), $row['metricValues'] ?? []),
        ], $json['rows'] ?? []);
    }
}
