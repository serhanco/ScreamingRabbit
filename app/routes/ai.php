<?php

use App\Http\Middleware\McpToken;
use App\Mcp\ScreamingRabbitServer;
use Laravel\Mcp\Facades\Mcp;

// ScreamingRabbit for AI assistants (Claude Desktop, Claude Code…): see the "MCP bağlantısı" page in the panel.
Mcp::web('/mcp', ScreamingRabbitServer::class)->middleware(['throttle:60,1', McpToken::class]);
