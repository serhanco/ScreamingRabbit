<?php

namespace App\Mcp\Tools;

use App\Google\GscInsights;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Google Search Console opportunities: low CTR pages, queries at position 8-20, cannibalization, declining pages, orphan and zombie pages, index problems and internal link suggestions.')]
#[IsReadOnly]
class OpportunitiesTool extends ProjectTool
{
    public function handle(Request $request): Response
    {
        $project = $this->project($request);
        if ($project === null) {
            return Response::error('Project not found or not allowed.');
        }
        if (blank($project->gsc_property)) {
            return Response::error('This project has no Search Console property.');
        }

        return Response::json(collect((new GscInsights($project))->all())->map(fn ($rows) => collect($rows)->take(25)->values()->all())->all());
    }

    public function schema(JsonSchema $schema): array
    {
        return $this->projectSchema($schema);
    }
}
