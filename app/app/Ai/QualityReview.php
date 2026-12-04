<?php

namespace App\Ai;

use App\Audit\RuleCatalog;
use App\Crawler\UrlNormalizer;
use App\Models\AiReview;
use App\Models\CrawlPage;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * AI quality review of one page (docs/09 Faz 7, AI-1). The crawl already says whether a title, a schema block or an
 * FAQ exists; this asks a model how good they are: does the title match what people search, does the schema fit the
 * content, can an AI answer engine quote the page, is the content thin or dated. Every finding comes with why it matters
 * and a concrete suggestion, in Turkish, so it can go into the client report after someone ticks it.
 */
class QualityReview
{
    public const AREAS = [
        'title_meta' => 'Title / meta',
        'content' => 'İçerik',
        'geo_aeo' => 'AI aramada alıntılanma (GEO/AEO)',
        'schema' => 'Yapısal veri (şema)',
        'eeat' => 'Güven (E-E-A-T)',
        'alt_text' => 'Görsel alt metinleri',
    ];

    public const SEVERITIES = ['high' => 'Yüksek', 'medium' => 'Orta', 'low' => 'Düşük'];

    /** Characters of page text sent to the model: enough to judge the content, small enough for free-tier limits. */
    private const TEXT_CHARS = 7000;

    private const JSONLD_CHARS = 2500;

    private const IMAGES = 15;

    private const SYSTEM = <<<'TXT'
        You are a senior SEO and content consultant reviewing one web page for an agency. Judge QUALITY, not just presence:
        - title_meta: does the title and meta description match the search intent of the queries people use, is it specific
          and clickable, is the brand/keyword balance right;
        - content: thin or padded content, duplication, readability for the audience, outdated facts or dates, missing
          sections a searcher would expect;
        - geo_aeo: can an AI answer engine (Google AI Overviews, ChatGPT, Perplexity) quote this page: direct short answers
          under question-like headings, clear definitions, lists/tables, concrete numbers and sources; for the home page also
          whether llms.txt describes the site well;
        - schema: does the structured data match the visible content, which schema types are missing but clearly fit;
        - eeat: author, dates, credentials, contact and trust signals that matter for this topic;
        - alt_text: do the image alt texts describe the images in the page's context (judge from file names and context).
        Use only what is in the page data; never invent facts about the business. Skip areas with nothing worth saying.
        Give at most 8 findings, most important first; each must be specific to this page, not generic SEO advice.
        Write every text in Turkish, in plain words a client can understand.
        Reply with only a JSON object:
        {"score": 0-100, "summary": "one or two sentences", "findings": [{"area": "title_meta|content|geo_aeo|schema|eeat|alt_text",
        "severity": "high|medium|low", "problem": "what is wrong", "why": "why it matters", "suggestion": "concrete fix, with
        example wording when useful"}]}
        TXT;

    /**
     * Reviews the page and saves the result (replacing the page's earlier review).
     *
     * @return AiReview|string the review, or why there is none
     *
     * @throws AiException only when $throwWhenRateLimited and the provider said "too many requests", so a queued job can retry later
     */
    public static function review(Project $project, string $url, ?User $user = null, bool $throwWhenRateLimited = false): AiReview|string
    {
        if (! self::sameSite($url, $project->base_url)) {
            return 'Adres bu projenin sitesinde olmalı.';
        }

        try {
            $result = Ai::ask('quality', self::SYSTEM, self::prompt($project, $url), $project->id, 2500);
        } catch (AiException $e) {
            if ($throwWhenRateLimited && $e->rateLimited) {
                throw $e;
            }

            return $e->getMessage();
        }
        $answer = self::parse($result->text);
        if ($answer === null) {
            Ai::discard($result);

            return 'AI cevabı okunamadı; tekrar deneyin.';
        }

        return AiReview::updateOrCreate(
            ['project_id' => $project->id, 'url_hash' => UrlNormalizer::hash($url)],
            ['url' => $url, 'model' => $result->model, 'user_id' => $user?->id, 'in_report' => false] + $answer,
        );
    }

    /**
     * Pages of the last crawl worth a review, those that get the most Google impressions first (then the most internal
     * links), leaving out pages reviewed in the last 30 days.
     *
     * @return list<string>
     */
    public static function candidates(Project $project, int $limit): array
    {
        $crawl = $project->crawls()->where('status', 'completed')->latest('finished_at')->first();
        if ($crawl === null) {
            return [];
        }
        $recent = AiReview::where('project_id', $project->id)->where('updated_at', '>=', now()->subDays(30))->pluck('url_hash')->all();
        $impressions = DB::table('gsc_page_days')->where('project_id', $project->id)->where('day', '>=', now()->subDays(28)->toDateString())
            ->groupBy('page_hash')->selectRaw('page_hash, SUM(impressions) as impressions');

        return DB::table('crawl_pages')
            ->where('crawl_pages.crawl_id', $crawl->id)->where('crawl_pages.status_code', 200)->where('crawl_pages.content_type', 'like', '%html%')
            ->whereNotIn('crawl_pages.url_hash', $recent)
            ->leftJoinSub($impressions, 'gsc', 'gsc.page_hash', '=', 'crawl_pages.url_hash')
            ->orderByRaw('COALESCE(gsc.impressions, 0) DESC')->orderByDesc('crawl_pages.inlinks')->orderBy('crawl_pages.id')
            ->limit($limit)->pluck('crawl_pages.url')->all();
    }

    public static function prompt(Project $project, string $url): string
    {
        $hash = UrlNormalizer::hash($url);
        $crawl = $project->crawls()->where('status', 'completed')->latest('finished_at')->first();
        /** @var CrawlPage|null $page */
        $page = $crawl?->pages()->where('url_hash', $hash)->first();

        $lines = ['URL: '.$url];
        if ($page !== null) {
            $lines[] = 'Title: '.($page->title ?? '(none)');
            $lines[] = 'Meta description: '.($page->meta_description ?? '(none)');
            $lines[] = 'H1: '.($page->h1 ?? '(none)');
            $lines[] = 'Word count: '.(int) $page->word_count.' · click depth: '.$page->depth.' · internal links in: '.$page->inlinks;
            $lines[] = 'Schema types: '.($page->schema_types ?: '(none)');
            $lines[] = 'Published: '.($page->published_at?->toDateString() ?? '?').' · modified: '.($page->modified_at?->toDateString() ?? '?').' · author shown: '.($page->has_author ? 'yes' : 'no');
            if ($page->readability !== null) {
                $lines[] = 'Turkish readability (Ateşman, 0-100): '.$page->readability;
            }
            $rules = $page->issues()->pluck('rule')->unique();
            if ($rules->isNotEmpty()) {
                $catalog = RuleCatalog::all();
                $lines[] = 'Problems the crawler already found (do not repeat them, judge quality instead): '.$rules->map(fn (string $rule) => $catalog[$rule]['title'] ?? $rule)->implode('; ');
            }
        }

        $queries = DB::table('gsc_queries')->where('project_id', $project->id)->where('page_hash', $hash)
            ->orderByDesc('impressions')->limit(15)->get(['query', 'clicks', 'impressions', 'position']);
        if ($queries->isNotEmpty()) {
            $lines[] = '';
            $lines[] = 'Google Search Console queries (query | clicks | impressions | position):';
            foreach ($queries as $query) {
                $lines[] = $query->query.' | '.$query->clicks.' | '.$query->impressions.' | '.round((float) $query->position, 1);
            }
        }

        $html = self::fetch($project, $url);
        if ($html !== null) {
            $content = self::extract($html, $url);
            $lines[] = '';
            $lines[] = 'Headings:';
            $lines[] = $content['headings'] ?: '(none)';
            $lines[] = '';
            $lines[] = 'Images (file | alt):';
            $lines[] = $content['images'] ?: '(none)';
            if ($content['jsonld'] !== '') {
                $lines[] = '';
                $lines[] = 'JSON-LD:';
                $lines[] = $content['jsonld'];
            }
            $lines[] = '';
            $lines[] = 'Main text:';
            $lines[] = $content['text'];
        } else {
            $lines[] = '';
            $lines[] = 'The page could not be fetched now; judge from the data above only.';
        }

        if (rtrim(parse_url($url, PHP_URL_PATH) ?: '/', '/') === '' && ($crawl?->llms_txt['status'] ?? null) !== null) {
            $lines[] = '';
            $lines[] = 'llms.txt: '.$crawl->llms_txt['status'];
            $llms = self::fetch($project, rtrim($project->base_url, '/').'/llms.txt');
            if ($llms !== null && $crawl->llms_txt['status'] !== 'missing') {
                $lines[] = mb_substr($llms, 0, 1500);
            }
        }

        return implode("\n", $lines);
    }

    /** @return array{headings: string, images: string, jsonld: string, text: string} */
    public static function extract(string $html, string $url): array
    {
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($dom);

        $jsonld = [];
        foreach ($xpath->query('//script[@type="application/ld+json"]') as $node) {
            $jsonld[] = trim(preg_replace('/\s+/', ' ', $node->textContent) ?? '');
        }

        $images = [];
        foreach ($xpath->query('//body//img') as $img) {
            if (count($images) >= self::IMAGES) {
                break;
            }
            /** @var \DOMElement $img */
            $src = $img->getAttribute('src') ?: $img->getAttribute('data-src');
            if ($src === '' || str_starts_with($src, 'data:')) {
                continue;
            }
            $images[] = basename((string) parse_url($src, PHP_URL_PATH)).' | '.($img->hasAttribute('alt') ? (trim($img->getAttribute('alt')) ?: '(empty)') : '(missing)');
        }

        foreach (iterator_to_array($xpath->query('//script|//style|//noscript|//nav|//header|//footer|//aside|//form|//svg|//iframe')) as $node) {
            $node->parentNode?->removeChild($node);
        }

        $headings = [];
        foreach ($xpath->query('//h1|//h2|//h3') as $node) {
            $text = trim(preg_replace('/\s+/u', ' ', $node->textContent) ?? '');
            if ($text !== '' && count($headings) < 40) {
                $headings[] = strtoupper($node->nodeName).': '.mb_substr($text, 0, 150);
            }
        }

        $root = $xpath->query('//main')->item(0) ?? $xpath->query('//article')->item(0) ?? $xpath->query('//body')->item(0);
        $text = '';
        if ($root !== null) {
            $blocks = [];
            foreach ($xpath->query('.//h1|.//h2|.//h3|.//h4|.//p|.//li|.//td|.//th|.//blockquote|.//dt|.//dd', $root) as $node) {
                $line = trim(preg_replace('/\s+/u', ' ', $node->textContent) ?? '');
                if ($line !== '' && ! in_array($line, $blocks, true)) {
                    $blocks[] = $line;
                }
            }
            $text = $blocks === [] ? trim(preg_replace('/\s+/u', ' ', $root->textContent) ?? '') : implode("\n", $blocks);
        }

        return [
            'headings' => implode("\n", $headings),
            'images' => implode("\n", $images),
            'jsonld' => mb_substr(implode("\n", $jsonld), 0, self::JSONLD_CHARS),
            'text' => mb_substr($text, 0, self::TEXT_CHARS),
        ];
    }

    /** @return array{score: int, summary: string, findings: list<array{area: string, severity: string, problem: string, why: string, suggestion: string}>}|null */
    public static function parse(string $text): ?array
    {
        if (! preg_match('/\{.*\}/s', $text, $match)) {
            return null;
        }
        $data = json_decode($match[0], true);
        if (! is_array($data) || ! is_array($data['findings'] ?? null)) {
            return null;
        }
        $findings = [];
        foreach ($data['findings'] as $finding) {
            if (! is_array($finding) || ! is_string($finding['problem'] ?? null) || trim($finding['problem']) === '') {
                continue;
            }
            $findings[] = [
                'area' => isset(self::AREAS[$finding['area'] ?? null]) ? $finding['area'] : 'content',
                'severity' => isset(self::SEVERITIES[$finding['severity'] ?? null]) ? $finding['severity'] : 'medium',
                'problem' => mb_substr(trim($finding['problem']), 0, 500),
                'why' => mb_substr(trim((string) ($finding['why'] ?? '')), 0, 500),
                'suggestion' => mb_substr(trim((string) ($finding['suggestion'] ?? '')), 0, 800),
            ];
        }
        $order = ['high' => 0, 'medium' => 1, 'low' => 2];
        usort($findings, fn (array $a, array $b) => $order[$a['severity']] <=> $order[$b['severity']]);

        return [
            'score' => max(0, min(100, (int) ($data['score'] ?? 0))),
            'summary' => mb_substr(trim((string) ($data['summary'] ?? '')), 0, 600),
            'findings' => array_slice($findings, 0, 10),
        ];
    }

    private static function fetch(Project $project, string $url): ?string
    {
        $access = $project->crawlAccess();
        $request = Http::withUserAgent((string) config('screamingrabbit.crawl_defaults.user_agent'))->timeout(15)->withHeaders($access['headers']);
        if ($access['user'] !== null) {
            $request = $request->withBasicAuth($access['user'], (string) $access['password']);
        }
        try {
            $response = $request->get($url);
        } catch (\Throwable) {
            return null;
        }

        return $response->successful() ? $response->body() : null;
    }

    private static function sameSite(string $url, string $base): bool
    {
        $host = fn (string $value) => preg_replace('/^www\./', '', strtolower((string) parse_url($value, PHP_URL_HOST)));

        return $host($url) !== '' && $host($url) === $host($base);
    }
}
