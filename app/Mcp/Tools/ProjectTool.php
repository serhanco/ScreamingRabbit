<?php

namespace App\Mcp\Tools;

use App\Models\Crawl;
use App\Models\Project;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Tool;

/** A tool about one project the signed-in user can see. */
abstract class ProjectTool extends Tool
{
    protected function project(Request $request): ?Project
    {
        $user = $request->user();

        return $user instanceof User ? Project::query()->visibleTo($user)->find((int) $request->get('project_id')) : null;
    }

    protected function lastCrawl(Project $project): ?Crawl
    {
        return $project->crawls()->where('status', 'completed')->latest('finished_at')->first();
    }

    /** @return array<string, mixed> */
    protected function projectSchema(JsonSchema $schema): array
    {
        return ['project_id' => $schema->integer()->description('Project id from list_projects.')->required()];
    }
}
