<?php

namespace App\Mcp\Tools;

use App\Reports\CrawlReport;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Overview of a project from its latest crawl: health score and trend, page counts, findings grouped by rule (severity, pages, fix), Google Search Console performance, uptime, AI search readiness and the work plan.')]
#[IsReadOnly]
class ProjectOverviewTool extends ProjectTool
{
    public function handle(Request $request): Response
    {
        $project = $this->project($request);
        if ($project === null) {
            return Response::error('Project not found or not allowed.');
        }
        $crawl = $this->lastCrawl($project);
        if ($crawl === null) {
            return Response::error('This project has no completed crawl yet; start one with start_crawl.');
        }
        $data = (new CrawlReport($crawl))->data();

        return Response::json([
            'project' => $data['project'], 'site' => $data['site'], 'crawl_date' => $data['date'], 'health_score' => $data['score'], 'trend' => $data['trend'],
            'pages' => ['crawled' => $data['crawled'], 'ok' => $data['ok'], 'redirects' => $data['redirects'], 'client_errors' => $data['client_errors'], 'server_errors' => $data['server_errors']],
            'findings' => collect($data['findings'])->map(fn (array $f) => collect($f)->only(['rule', 'title', 'severity', 'pages', 'fix', 'samples'])->all())->all(),
            'search_console' => $data['gsc'], 'uptime' => $data['uptime'], 'ai_readiness' => $data['ai'], 'ai_answers' => $data['ai_answers'], 'tasks' => $data['tasks'],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return $this->projectSchema($schema);
    }
}
