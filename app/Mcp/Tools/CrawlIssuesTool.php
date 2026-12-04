<?php

namespace App\Mcp\Tools;

use App\Audit\RuleCatalog;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Pages of the latest crawl that have one finding (rule id from project_overview), with the finding detail per page. Up to 200 pages.')]
#[IsReadOnly]
class CrawlIssuesTool extends ProjectTool
{
    public function handle(Request $request): Response
    {
        $project = $this->project($request);
        $crawl = $project ? $this->lastCrawl($project) : null;
        if ($crawl === null) {
            return Response::error('Project not found, not allowed, or not crawled yet.');
        }
        $rule = (string) $request->get('rule');
        $catalog = RuleCatalog::all()[$rule] ?? null;
        $pages = $crawl->issues()->where('crawl_issues.rule', $rule)->join('crawl_pages', 'crawl_pages.id', '=', 'crawl_issues.page_id')
            ->orderBy('crawl_pages.id')->limit(200)->get(['crawl_pages.url', 'crawl_issues.detail', 'crawl_issues.severity']);

        return Response::json(['rule' => $rule, 'title' => $catalog['title'] ?? null, 'description' => $catalog['description'] ?? null, 'fix' => $catalog['fix'] ?? null,
            'pages' => $pages->map(fn ($row) => ['url' => $row->url, 'detail' => $row->detail, 'severity' => $row->severity])->all()]);
    }

    public function schema(JsonSchema $schema): array
    {
        return $this->projectSchema($schema) + ['rule' => $schema->string()->description('Rule id, e.g. title_missing.')->required()];
    }
}
