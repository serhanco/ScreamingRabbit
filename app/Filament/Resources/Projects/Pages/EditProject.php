<?php

namespace App\Filament\Resources\Projects\Pages;

use App\Filament\Resources\Projects\Actions\StartCrawlAction;
use App\Filament\Resources\Projects\ProjectResource;
use App\Filament\Resources\Projects\Widgets\HealthTrend;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;

class EditProject extends EditRecord
{
    protected static string $resource = ProjectResource::class;

    protected function getHeaderActions(): array
    {
        return [
            StartCrawlAction::make(),
            Action::make('insights')
                ->label('Search Console fırsatları')
                ->icon(Heroicon::OutlinedLightBulb)
                ->color('gray')
                ->visible(fn (): bool => filled($this->record->gsc_property))
                ->url(fn (): string => ProjectResource::getUrl('insights', ['record' => $this->record])),
            Action::make('aiVisibility')
                ->label('AI görünürlük')
                ->icon(Heroicon::OutlinedChatBubbleLeftRight)
                ->color('gray')
                ->url(fn (): string => ProjectResource::getUrl('ai-visibility', ['record' => $this->record])),
            Action::make('aiQuality')
                ->label('AI kalite yorumu')
                ->icon(Heroicon::OutlinedSparkles)
                ->color('gray')
                ->url(fn (): string => ProjectResource::getUrl('ai-quality', ['record' => $this->record])),
            DeleteAction::make(),
        ];
    }

    protected function getFooterWidgets(): array
    {
        return [HealthTrend::class];
    }
}
