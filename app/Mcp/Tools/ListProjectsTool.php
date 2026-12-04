<?php

namespace App\Mcp\Tools;

use App\Models\Project;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Lists the websites (projects) the user can see, with client, last crawl date and health score (0-100).')]
#[IsReadOnly]
class ListProjectsTool extends Tool
{
    public function handle(Request $request): Response
    {
        $user = $request->user();
        if (! $user instanceof User) {
            return Response::error('Not signed in.');
        }

        return Response::json(Project::query()->visibleTo($user)->with('client')->orderBy('name')->get()->map(function (Project $project) {
            $crawl = $project->crawls()->where('status', 'completed')->latest('finished_at')->first();

            return [
                'id' => $project->id, 'name' => $project->name, 'url' => $project->base_url, 'client' => $project->client?->name, 'platform' => $project->platform,
                'last_crawl' => $crawl?->finished_at?->toDateString(), 'health_score' => $crawl?->health_score, 'search_console' => filled($project->gsc_property),
            ];
        })->all());
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
