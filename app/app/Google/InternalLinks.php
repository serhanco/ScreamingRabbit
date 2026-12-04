<?php

namespace App\Google;

use App\Models\Project;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Internal link suggestions (docs/09 Faz 7): a page sitting just off the top for a query (Search Console position 4-20)
 * gains most from links whose anchor is that query, coming from the site's own pages about the same topic. Topic is
 * matched on the source page's title and H1 from the last crawl; pages that already link to the target are skipped.
 */
class InternalLinks
{
    private const MIN_IMPRESSIONS = 30;

    private const TARGETS = 40;

    private const SOURCES_PER_TARGET = 3;

    private const STOPWORDS = ['ve', 'ile', 'için', 'bir', 'bu', 'şu', 'da', 'de', 'mi', 'mı', 'mu', 'mü', 'ne', 'en', 'çok', 'gibi', 'olan', 'nasıl', 'nedir',
        'hangi', 'kaç', 'the', 'and', 'for', 'with', 'how', 'what', 'best', 'fiyat', 'fiyatı', 'fiyatları'];

    /**
     * @return Collection<int, array{query: string, target: string, position: float, impressions: int, sources: list<array{url: string, title: string, score: float}>}>
     */
    public static function suggest(Project $project): Collection
    {
        $crawl = $project->crawls()->where('status', 'completed')->latest('finished_at')->first();
        if ($crawl === null) {
            return collect();
        }
        $pages = DB::table('crawl_pages')->where('crawl_id', $crawl->id)->where('status_code', 200)->where('content_type', 'like', '%html%')
            ->limit(20000)->get(['id', 'url', 'url_hash', 'title', 'h1', 'link_score'])
            ->map(function ($page) {
                $page->words = self::stems(($page->title ?? '').' '.($page->h1 ?? ''));

                return $page;
            });
        $byHash = $pages->keyBy('url_hash');

        // The best opportunity query per page: most impressions while ranking 4-20.
        $targets = DB::table('gsc_queries')->where('project_id', $project->id)->whereBetween('position', [4, 20])->where('impressions', '>=', self::MIN_IMPRESSIONS)
            ->orderByDesc('impressions')->limit(500)->get(['query', 'page', 'page_hash', 'impressions', 'position'])
            ->filter(fn ($row) => $byHash->has($row->page_hash))->unique('page_hash')->take(self::TARGETS);

        return $targets->map(function ($row) use ($pages, $crawl) {
            $terms = self::stems($row->query);
            if ($terms === []) {
                return null;
            }
            $need = max(1, (int) ceil(count($terms) * 0.6));
            $candidates = $pages->filter(fn ($page) => $page->url_hash !== $row->page_hash)
                ->map(function ($page) use ($terms) {
                    $page->hits = count(array_intersect($terms, $page->words));

                    return clone $page;
                })
                ->filter(fn ($page) => $page->hits >= $need);
            if ($candidates->isEmpty()) {
                return null;
            }
            $linking = DB::table('crawl_links')->where('crawl_id', $crawl->id)->where('to_hash', $row->page_hash)
                ->whereIn('from_page_id', $candidates->pluck('id'))->pluck('from_page_id')->all();
            $sources = $candidates->reject(fn ($page) => in_array($page->id, $linking, true))
                ->map(fn ($page) => ['url' => $page->url, 'title' => (string) ($page->title ?: $page->h1), 'score' => round($page->hits / count($terms) + ((float) $page->link_score) / 100, 2)])
                ->sortByDesc('score')->take(self::SOURCES_PER_TARGET)->values()->all();

            return $sources === [] ? null : [
                'query' => $row->query, 'target' => $row->page, 'position' => round((float) $row->position, 1), 'impressions' => (int) $row->impressions, 'sources' => $sources,
            ];
        })->filter()->values();
    }

    /**
     * Word stems for matching: Turkish adds suffixes ("tedavi", "tedavisi", "tedaviler"), so the first five letters stand
     * in for the word.
     *
     * @return list<string>
     */
    public static function stems(string $text): array
    {
        return array_values(array_unique(array_map(fn (string $w) => mb_substr($w, 0, 5), self::words($text))));
    }

    /** @return list<string> */
    public static function words(string $text): array
    {
        $text = mb_strtolower(strtr($text, ['İ' => 'i', 'I' => 'ı']));
        $words = preg_split('/[^\p{L}\p{N}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_unique(array_filter($words, fn (string $w) => mb_strlen($w) >= 3 && ! in_array($w, self::STOPWORDS, true))));
    }
}
