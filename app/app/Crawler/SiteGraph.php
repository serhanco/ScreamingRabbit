<?php

namespace App\Crawler;

use App\Models\Crawl;
use Illuminate\Support\Facades\DB;

/**
 * Site architecture as a graph (docs/09 Faz 7): the most important pages of a crawl (Link Score, then incoming links)
 * and the internal links between them, plus the same pages arranged as a tree by URL path.
 */
class SiteGraph
{
    public const MAX_NODES = 400;

    /** @return array{nodes: list<array<string, mixed>>, links: list<array{source: int, target: int}>, tree: array<string, mixed>, total: int} */
    public static function build(Crawl $crawl, int $limit = self::MAX_NODES): array
    {
        $high = DB::table('crawl_issues')->where('crawl_id', $crawl->id)->where('severity', 'high')->groupBy('page_id')->selectRaw('page_id, COUNT(*) as n');
        $pages = DB::table('crawl_pages')->where('crawl_pages.crawl_id', $crawl->id)->whereNotNull('crawl_pages.status_code')
            ->leftJoinSub($high, 'high', 'high.page_id', '=', 'crawl_pages.id')
            ->orderByRaw('COALESCE(crawl_pages.link_score, 0) DESC')->orderByDesc('crawl_pages.inlinks')->orderBy('crawl_pages.depth')
            ->limit($limit)->get(['crawl_pages.id', 'crawl_pages.url', 'crawl_pages.url_hash', 'crawl_pages.status_code', 'crawl_pages.depth', 'crawl_pages.inlinks',
                'crawl_pages.link_score', 'crawl_pages.title', DB::raw('COALESCE(high.n, 0) as high')]);
        $ids = $pages->pluck('id', 'url_hash');

        $links = DB::table('crawl_links')->where('crawl_id', $crawl->id)->whereIn('from_page_id', $ids->values())->whereIn('to_hash', $ids->keys())
            ->distinct()->orderBy('from_page_id')->limit(6000)->get(['from_page_id', 'to_hash'])
            ->map(fn ($l) => ['source' => (int) $l->from_page_id, 'target' => (int) $ids[$l->to_hash]])
            ->reject(fn ($l) => $l['source'] === $l['target'])->values()->all();

        $nodes = $pages->map(fn ($p) => [
            'id' => (int) $p->id, 'url' => $p->url, 'path' => (parse_url($p->url, PHP_URL_PATH) ?: '/').(parse_url($p->url, PHP_URL_QUERY) ? '?'.parse_url($p->url, PHP_URL_QUERY) : ''),
            'title' => mb_substr((string) $p->title, 0, 120), 'status' => (int) $p->status_code, 'depth' => (int) $p->depth, 'inlinks' => (int) $p->inlinks,
            'score' => (int) ($p->link_score ?? 0), 'high' => (int) $p->high,
        ])->values()->all();

        return ['nodes' => $nodes, 'links' => $links, 'tree' => self::tree($nodes), 'total' => $crawl->pages()->whereNotNull('status_code')->count()];
    }

    /** @param  list<array<string, mixed>>  $nodes */
    private static function tree(array $nodes): array
    {
        $root = ['name' => '/', 'children' => []];
        foreach ($nodes as $node) {
            $parts = array_values(array_filter(explode('/', strtok((string) $node['path'], '?') ?: '/'), 'strlen'));
            $cursor = &$root;
            foreach ($parts as $part) {
                $cursor['children'][$part] ??= ['name' => $part, 'children' => []];
                $cursor = &$cursor['children'][$part];
            }
            $cursor['page'] = ['url' => $node['url'], 'status' => $node['status'], 'high' => $node['high']];
            unset($cursor);
        }
        $flatten = function (array $branch) use (&$flatten): array {
            $branch['children'] = array_values(array_map($flatten, $branch['children']));
            if ($branch['children'] === []) {
                unset($branch['children']);
            }

            return $branch;
        };

        return $flatten($root);
    }
}
