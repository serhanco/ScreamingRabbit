<?php

namespace App\Mcp;

use App\Mcp\Tools\AiVisibilityTool;
use App\Mcp\Tools\CrawlIssuesTool;
use App\Mcp\Tools\ListProjectsTool;
use App\Mcp\Tools\OpportunitiesTool;
use App\Mcp\Tools\PageDetailsTool;
use App\Mcp\Tools\ProjectOverviewTool;
use App\Mcp\Tools\StartCrawlTool;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

/**
 * ScreamingRabbit over MCP (docs/09 Faz 7): an AI assistant such as Claude can read the user's projects, crawl findings,
 * Search Console opportunities and AI visibility, and start a crawl, with the same permissions the user has in the panel.
 */
#[Name('ScreamingRabbit')]
#[Version('1.0.0')]
#[Instructions('SEO audit data for the websites (projects) this user manages. Start with list_projects, then project_overview for a project; use crawl_issues, page_details, search_console_opportunities and ai_visibility to dig deeper. Data is from the latest completed crawl and Google Search Console (last 28 days). Answer the user in their language.')]
class ScreamingRabbitServer extends Server
{
    protected array $tools = [
        ListProjectsTool::class,
        ProjectOverviewTool::class,
        CrawlIssuesTool::class,
        PageDetailsTool::class,
        OpportunitiesTool::class,
        AiVisibilityTool::class,
        StartCrawlTool::class,
    ];
}
