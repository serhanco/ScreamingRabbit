<?php

namespace App\Filament\Pages;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;

/**
 * Connects an AI assistant (Claude Desktop, Claude Code…) to ScreamingRabbit over MCP (docs/09 Faz 7): each user makes
 * a personal key; the assistant then sees what that user sees in the panel.
 */
class McpConnection extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCommandLine;

    protected static ?string $navigationLabel = 'Claude ile kullan (MCP)';

    protected static ?string $title = 'Claude ile kullan (MCP)';

    protected static ?string $slug = 'mcp';

    protected static ?int $navigationSort = 95;

    protected string $view = 'mcp.connection';

    /** The key just made, shown once. */
    public ?string $token = null;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('makeToken')
                ->label(fn (): string => auth()->user()->mcp_token ? 'Yeni anahtar oluştur' : 'Anahtar oluştur')
                ->icon(Heroicon::OutlinedKey)
                ->requiresConfirmation(fn (): bool => filled(auth()->user()->mcp_token))
                ->modalDescription('Eski anahtar hemen geçersiz olur; onu kullanan uygulamaya yenisini girmeniz gerekir.')
                ->action(function (): void {
                    $this->token = 'sr_'.Str::random(40);
                    auth()->user()->forceFill(['mcp_token' => hash('sha256', $this->token), 'mcp_token_used_at' => null])->save();
                }),
            Action::make('revoke')
                ->label('Anahtarı iptal et')
                ->icon(Heroicon::OutlinedXMark)
                ->color('danger')
                ->visible(fn (): bool => filled(auth()->user()->mcp_token))
                ->requiresConfirmation()
                ->action(function (): void {
                    $this->token = null;
                    auth()->user()->forceFill(['mcp_token' => null, 'mcp_token_used_at' => null])->save();
                }),
        ];
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        return ['endpoint' => url('/mcp'), 'user' => auth()->user()];
    }
}
