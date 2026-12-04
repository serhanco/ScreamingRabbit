<?php

namespace App\Mcp\Tools;

use App\Crawler\UrlNormalizer;
use App\Filament\Resources\Crawls\Support\PageDetail;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Everything known about one URL of the project from the latest crawl: status, title, meta, H1, canonical, depth, links, findings with fixes, Search Console queries, Google index status and the AI quality review.')]
#[IsReadOnly]
class PageDetailsTool extends ProjectTool
{
    public function handle(Request $request): Response
    {
        $project = $this->project($request);
        $crawl = $project ? $this->lastCrawl($project) : null;
        if ($crawl === null) {
            return Response::error('Project not found, not allowed, or not crawled yet.');
        }
        $page = $crawl->pages()->where('url_hash', UrlNormalizer::hash((string) $request->get('url')))->first();
        if ($page === null) {
            return Response::error('This URL is not in the latest crawl.');
        }
        $detail = PageDetail::for($page);

        return Response::json([
            'page' => collect($page->toArray())->only(['url', 'status_code', 'title', 'meta_description', 'h1', 'canonical', 'meta_robots', 'depth', 'inlinks', 'link_score',
                'word_count', 'response_ms', 'schema_types', 'readability', 'ai_score', 'in_sitemap', 'redirect_to'])->all(),
            'findings' => $detail['findings'], 'inlinks' => $detail['inlinks']->take(30)->values()->all(), 'outlinks' => $detail['outlinks']->take(30)->values()->all(),
            'search_queries' => $detail['queries']->all(), 'google_index' => $detail['inspection'],
            'ai_review' => $detail['review'] ? $detail['review']->only(['score', 'summary', 'findings', 'updated_at']) : null,
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return $this->projectSchema($schema) + ['url' => $schema->string()->description('Full page URL.')->required()];
    }
}
