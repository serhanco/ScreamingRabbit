<?php

namespace App\Mcp\Tools;

use App\Crawler\CrawlRunner;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Starts a new crawl of the project (it runs in the background for minutes to hours; check project_overview later). Needs the crawl permission.')]
class StartCrawlTool extends ProjectTool
{
    public function handle(Request $request): Response
    {
        $project = $this->project($request);
        if ($project === null || ! $request->user()->canDo('crawl', $project->id)) {
            return Response::error('Project not found or crawl not allowed for this user.');
        }
        if ($project->crawls()->whereIn('status', ['pending', 'running'])->exists()) {
            return Response::text('A crawl of this project is already running.');
        }
        $crawl = CrawlRunner::start($project);

        return Response::text("Crawl #{$crawl->id} started for {$project->base_url}.");
    }

    public function schema(JsonSchema $schema): array
    {
        return $this->projectSchema($schema);
    }
}
