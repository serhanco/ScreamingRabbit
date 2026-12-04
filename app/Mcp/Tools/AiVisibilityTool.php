<?php

namespace App\Mcp\Tools;

use App\Ai\Visibility;
use App\Models\AiQueryCheck;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('AI answer visibility: for watched questions, whether AI answers (Gemini with Google Search, and a model without search) cite the site or name the brand, which competitors are cited, with the latest result per question.')]
#[IsReadOnly]
class AiVisibilityTool extends ProjectTool
{
    public function handle(Request $request): Response
    {
        $project = $this->project($request);
        if ($project === null) {
            return Response::error('Project not found or not allowed.');
        }
        $ids = AiQueryCheck::where('project_id', $project->id)->whereNull('error')->groupBy('ai_query_id', 'engine')->selectRaw('MAX(id) as id')->pluck('id');
        $latest = AiQueryCheck::whereIn('id', $ids)->with('aiQuery')->get()->map(fn (AiQueryCheck $c) => [
            'question' => $c->aiQuery?->query, 'engine' => $c->engine, 'cited' => $c->cited, 'position' => $c->position, 'mentioned' => $c->mentioned,
            'competitors' => $c->competitors, 'sources' => collect($c->sources ?? [])->pluck('domain')->all(), 'checked_at' => $c->checked_at?->toDateString(),
        ]);

        return Response::json(['summary' => Visibility::summary($project), 'questions' => $latest->all()]);
    }

    public function schema(JsonSchema $schema): array
    {
        return $this->projectSchema($schema);
    }
}
