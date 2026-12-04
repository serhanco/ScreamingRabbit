<?php

namespace App\Filament\Resources\Crawls\Pages;

use App\Crawler\SiteGraph;
use App\Filament\Resources\Crawls\CrawlResource;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;

/** Site architecture of a crawl: internal link graph (force layout) and URL tree (docs/09 Faz 7). */
class CrawlArchitecture extends Page
{
    use InteractsWithRecord;

    protected static string $resource = CrawlResource::class;

    protected string $view = 'crawls.architecture';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
    }

    public function getTitle(): string
    {
        return 'Site mimarisi · '.$this->record->project->name;
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        return ['graph' => SiteGraph::build($this->record)];
    }
}
