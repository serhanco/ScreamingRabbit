<?php

namespace App\Ai;

use App\Jobs\CheckAiVisibility;
use App\Models\AiQuery;
use App\Models\AiQueryCheck;
use App\Models\AiRequest;
use App\Models\Project;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * AI visibility (docs/09 Faz 7, AEO-2): for questions the client cares about, is the site cited when an AI answers them,
 * is the brand named, and which competitors are cited instead. Two free engines:
 *  - google: Gemini answering with Google Search grounding, the retrieval behind AI Overviews / AI Mode; its answer lists
 *    the web pages it used, so a citation is measured exactly;
 *  - model: the configured AI model answering from what it learned, without searching (how ChatGPT or Claude answer
 *    when they do not browse); only brand and domain mentions can be measured.
 * ChatGPT, Perplexity and Claude with web search need paid APIs and are left out until Serhan approves one.
 */
class Visibility
{
    public const ENGINES = [
        'google' => 'Google arama destekli AI (Gemini)',
        'model' => 'AI model bilgisi (aramasız)',
    ];

    /** Gemini model used with Google Search; on the free tier only some models may search. */
    public const DEFAULT_SEARCH_MODEL = 'gemini-2.5-flash';

    public const DEFAULT_DAYS = 7;

    /** Questions sent for checking in one scheduler run, so the free per-day quota is never used up at once. */
    private const PER_RUN = 20;

    private const SOURCES = 12;

    private const SYSTEM = <<<'TXT'
        You are a general AI assistant answering a user's question, the way ChatGPT or Claude would without browsing.
        Answer in the language of the question, helpfully and concretely, in at most 200 words. Where a real assistant would
        recommend or mention specific businesses, brands, products or websites, name them.
        TXT;

    /** @return array<string, string> engines that can run with the keys entered now */
    public static function engines(): array
    {
        $any = collect(array_keys(Ai::PROVIDERS))->contains(fn (string $provider) => Ai::configured($provider));

        return array_filter(self::ENGINES, fn (string $engine) => $engine === 'google' ? filled(Setting::get('ai_key_gemini')) : $any, ARRAY_FILTER_USE_KEY);
    }

    /** @return array{brands: list<string>, competitors: list<string>, days: int} */
    public static function settings(Project $project): array
    {
        $saved = $project->ai_visibility ?? [];
        $brands = array_values(array_filter(array_map('trim', (array) ($saved['brands'] ?? []))));

        return [
            'brands' => $brands,
            'competitors' => array_values(array_filter(array_map(fn ($domain) => self::host((string) $domain), (array) ($saved['competitors'] ?? [])))),
            'days' => max(1, (int) ($saved['days'] ?? self::DEFAULT_DAYS)),
        ];
    }

    public static function searchModel(): string
    {
        return (string) (Setting::get('ai_visibility_model') ?: self::DEFAULT_SEARCH_MODEL);
    }

    /**
     * Asks one engine the question and records what the answer says about the site.
     *
     * @throws AiException only when $throwWhenRateLimited and the provider said "too many requests"
     */
    public static function check(AiQuery $query, string $engine, bool $throwWhenRateLimited = false): AiQueryCheck
    {
        $project = $query->project;
        $settings = self::settings($project);
        $own = self::host($project->base_url);

        try {
            if ($engine === 'google') {
                $driver = Ai::driver('gemini');
                $model = self::searchModel();
                $answer = $driver->search($model, $query->query);
                AiRequest::create(['task' => 'visibility', 'provider' => 'gemini', 'model' => $model, 'project_id' => $project->id, 'cache_key' => hash('sha256', $model."\n".$query->query.now()),
                    'input_tokens' => $answer['input_tokens'], 'output_tokens' => $answer['output_tokens'], 'cost_usd' => 0, 'status' => 'ok', 'created_at' => now()]);
                $sources = self::domains($answer['sources']);
                $text = $answer['text'];
            } else {
                // The date keeps each period's answer fresh instead of reusing last week's cached one.
                $result = Ai::ask('visibility', self::SYSTEM."\nToday is ".now()->toDateString().'.', $query->query, $project->id, 900);
                $model = $result->model;
                $sources = [];
                $text = $result->text;
            }
        } catch (AiException $e) {
            if ($throwWhenRateLimited && $e->rateLimited) {
                throw $e;
            }
            $query->update(['checked_at' => now()]);

            return AiQueryCheck::create(['ai_query_id' => $query->id, 'project_id' => $project->id, 'engine' => $engine, 'error' => mb_substr($e->getMessage(), 0, 500), 'checked_at' => now()]);
        }

        $position = null;
        foreach ($sources as $index => $source) {
            if (self::sameSite($source['domain'], $own)) {
                $position = $index + 1;
                break;
            }
        }
        $lower = mb_strtolower($text);
        $mentioned = str_contains($lower, $own) || collect($settings['brands'])->contains(fn (string $brand) => mb_strlen($brand) >= 3 && str_contains($lower, mb_strtolower($brand)));
        $competitors = array_values(array_filter($settings['competitors'], fn (string $domain) => collect($sources)->contains(fn ($s) => self::sameSite($s['domain'], $domain)) || str_contains($lower, $domain)));

        $query->update(['checked_at' => now()]);

        return AiQueryCheck::create([
            'ai_query_id' => $query->id, 'project_id' => $project->id, 'engine' => $engine, 'model' => mb_substr($model, 0, 100),
            'cited' => $position !== null || ($engine === 'model' && str_contains($lower, $own)), 'mentioned' => $mentioned, 'position' => $position,
            'sources' => $sources, 'competitors' => $competitors, 'answer' => mb_substr($text, 0, 4000), 'checked_at' => now(),
        ]);
    }

    /** Puts the questions that are due on the queue, one job per question and engine. */
    public static function runDue(): int
    {
        $engines = array_keys(self::engines());
        if ($engines === []) {
            return 0;
        }
        $sent = 0;
        foreach (Project::whereHas('aiQueries', fn ($q) => $q->where('active', true))->get() as $project) {
            $days = self::settings($project)['days'];
            $due = $project->aiQueries()->where('active', true)
                ->where(fn ($q) => $q->whereNull('checked_at')->orWhere('checked_at', '<', now()->subDays($days)->addHour()))
                ->orderByRaw('checked_at IS NOT NULL')->orderBy('checked_at')->limit(self::PER_RUN - $sent)->get();
            foreach ($due as $query) {
                self::queue($query, $engines);
                $sent++;
            }
            if ($sent >= self::PER_RUN) {
                break;
            }
        }

        return $sent;
    }

    /** @param  list<string>|null  $engines */
    public static function queue(AiQuery $query, ?array $engines = null): void
    {
        $query->update(['checked_at' => now()]);
        foreach ($engines ?? array_keys(self::engines()) as $engine) {
            CheckAiVisibility::dispatch($query->id, $engine);
        }
    }

    /**
     * Search Console queries worth watching: questions and longer queries first, then the most seen ones.
     *
     * @return list<string>
     */
    public static function suggestions(Project $project, int $limit = 20): array
    {
        $existing = $project->aiQueries()->pluck('query')->map(fn ($q) => mb_strtolower($q))->all();

        return DB::table('gsc_queries')->where('project_id', $project->id)
            ->selectRaw('query, SUM(impressions) as impressions')->groupBy('query')->orderByDesc('impressions')->limit(300)->get()
            ->reject(fn ($row) => in_array(mb_strtolower($row->query), $existing, true))
            ->sortByDesc(fn ($row) => [(int) (bool) preg_match('/\b(nasıl|nedir|ne|neden|nerede|hangi|kaç|mı|mi|mu|mü|en iyi|how|what|why|best|which)\b/u', mb_strtolower($row->query)) + (int) (str_word_count($row->query) >= 3 || mb_substr_count($row->query, ' ') >= 2), $row->impressions])
            ->take($limit)->pluck('query')->values()->all();
    }

    /**
     * Latest answer per question and engine, and the same figures one period earlier, for the page and the report.
     *
     * @return array<string, mixed>|null
     */
    public static function summary(Project $project): ?array
    {
        $settings = self::settings($project);
        $ids = AiQueryCheck::where('project_id', $project->id)->whereNull('error')->groupBy('ai_query_id', 'engine')->selectRaw('MAX(id) as id')->pluck('id');
        $latest = AiQueryCheck::whereIn('id', $ids)->whereHas('aiQuery', fn ($q) => $q->where('active', true))->get();
        if ($latest->isEmpty()) {
            return null;
        }

        $engines = [];
        foreach ($latest->groupBy('engine') as $engine => $checks) {
            $before = AiQueryCheck::where('project_id', $project->id)->where('engine', $engine)->whereNull('error')
                ->where('checked_at', '<', $checks->min('checked_at')->copy()->subDays(max(1, $settings['days'] - 1)))
                ->where('checked_at', '>=', $checks->min('checked_at')->copy()->subDays($settings['days'] * 2 + 1))->get()
                ->groupBy('ai_query_id')->map->sortByDesc('id')->map->first();
            $engines[$engine] = [
                'label' => self::ENGINES[$engine] ?? $engine,
                'total' => $checks->count(),
                'cited' => $checks->where('cited', true)->count(),
                'mentioned' => $checks->where('mentioned', true)->count(),
                'cited_before' => $before->isEmpty() ? null : (int) round($before->where('cited', true)->count() / $before->count() * 100),
                'competitors' => collect($settings['competitors'])->mapWithKeys(fn (string $domain) => [$domain => $checks->filter(fn ($c) => in_array($domain, $c->competitors ?? [], true))->count()])->all(),
                'top_domains' => $checks->flatMap(fn ($c) => collect($c->sources ?? [])->pluck('domain')->unique())->countBy()->sortDesc()->take(8)->all(),
                'checked_at' => $checks->max('checked_at'),
            ];
        }

        return ['engines' => $engines, 'own' => self::host($project->base_url), 'brands' => $settings['brands']];
    }

    /**
     * @param  list<array{uri: string, title: string}>  $sources
     * @return list<array{domain: string, title: string, uri: string}>
     */
    private static function domains(array $sources): array
    {
        $out = [];
        foreach (array_slice($sources, 0, self::SOURCES) as $source) {
            // Gemini gives a redirect link and, as the title, usually the cited site's domain.
            $domain = preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/i', trim($source['title'])) ? strtolower(trim($source['title'])) : null;
            if ($domain === null) {
                try {
                    $location = Http::timeout(8)->withoutRedirecting()->head($source['uri'])->header('Location');
                    $domain = $location !== '' ? self::host($location) : self::host($source['uri']);
                } catch (\Throwable) {
                    $domain = self::host($source['uri']);
                }
            }
            $out[] = ['domain' => preg_replace('/^www\./', '', $domain), 'title' => mb_substr($source['title'], 0, 200), 'uri' => mb_substr($source['uri'], 0, 1000)];
        }

        return $out;
    }

    public static function host(string $url): string
    {
        $host = parse_url(str_contains($url, '//') ? $url : 'https://'.$url, PHP_URL_HOST) ?: $url;

        return preg_replace('/^www\./', '', strtolower(trim((string) $host)));
    }

    /** example.com matches example.com, www.example.com and blog.example.com. */
    private static function sameSite(string $domain, string $site): bool
    {
        return $site !== '' && ($domain === $site || str_ends_with($domain, '.'.$site));
    }
}
