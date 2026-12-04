<?php

namespace App\Filament\Resources\Projects\Pages;

use App\Ai\Ai;
use App\Ai\QualityReview;
use App\Filament\Resources\Projects\ProjectResource;
use App\Jobs\ReviewPageQuality;
use App\Models\AiReview;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;

/**
 * AI quality reviews of the project's pages (docs/09 Faz 7, AI-1): one page now, or the most visited pages in the
 * background. Each finding says why it matters and what to do; ticked reviews go into the client report.
 */
class ProjectAiQuality extends Page
{
    use InteractsWithRecord;

    protected static string $resource = ProjectResource::class;

    protected string $view = 'projects.ai-quality';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
    }

    public function getTitle(): string
    {
        return 'AI kalite yorumu · '.$this->record->name;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('review')
                ->label('Sayfayı yorumla')
                ->icon(Heroicon::OutlinedSparkles)
                ->visible(fn (): bool => $this->canUseAi())
                ->modalDescription('AI sayfanın içeriğine, başlıklarına, yapısal verisine, görsellerine ve Search Console sorgularına bakar; başlığın arama niyetine uygunluğunu, içeriğin yeterliliğini, AI aramalarda alıntılanabilirliğini, şemanın içerikle tutarlılığını ve güven sinyallerini yorumlar. Yarım dakika kadar sürebilir.')
                ->schema([TextInput::make('url')->label('Sayfa adresi')->url()->required()->maxLength(2048)->default($this->record->base_url)])
                ->action(function (array $data, Action $action): void {
                    $result = QualityReview::review($this->record, $data['url'], auth()->user());
                    if (is_string($result)) {
                        Notification::make()->title('Yorum alınamadı')->body($result)->danger()->send();
                        $action->halt();
                    }
                    Notification::make()->title('AI yorumu hazır')->success()->send();
                }),
            Action::make('bulk')
                ->label('Toplu yorumla')
                ->icon(Heroicon::OutlinedQueueList)
                ->color('gray')
                ->visible(fn (): bool => $this->canUseAi())
                ->modalDescription('Son taramadaki sayfalar, Google\'da en çok gösterim alanlar önce (son 30 günde yorumlananlar hariç). Ücretsiz Gemini kotasını aşmamak için sayfalar dakikada birkaç tane işlenir; yorumlar geldikçe bu sayfada görünür.')
                ->schema([Select::make('count')->label('Sayfa sayısı')->options([5 => '5 sayfa', 10 => '10 sayfa', 20 => '20 sayfa', 50 => '50 sayfa'])->default(10)->selectablePlaceholder(false)])
                ->action(function (array $data, Action $action): void {
                    $urls = QualityReview::candidates($this->record, (int) $data['count']);
                    if ($urls === []) {
                        Notification::make()->title('Yorumlanacak sayfa yok')->body('Tamamlanmış tarama yok ya da sayfaların hepsi son 30 günde yorumlandı.')->warning()->send();
                        $action->halt();
                    }
                    foreach ($urls as $url) {
                        ReviewPageQuality::dispatch($this->record->id, $url, auth()->id());
                    }
                    Notification::make()->title(count($urls).' sayfa sıraya alındı')->body('Yorumlar birkaç dakika içinde gelmeye başlar.')->success()->send();
                }),
        ];
    }

    public function toggleReportAction(): Action
    {
        return Action::make('toggleReport')
            ->label(fn (array $arguments): string => $this->review($arguments)?->in_report ? 'Rapordan çıkar' : 'Rapora ekle')
            ->size('sm')
            ->link()
            ->visible(fn (): bool => $this->canManage())
            ->action(function (array $arguments): void {
                $review = $this->review($arguments);
                $review?->update(['in_report' => ! $review->in_report]);
            });
    }

    public function rerunAction(): Action
    {
        return Action::make('rerun')
            ->label('Yeniden yorumla')
            ->size('sm')
            ->link()
            ->color('gray')
            ->visible(fn (): bool => $this->canUseAi())
            ->action(function (array $arguments): void {
                $review = $this->review($arguments);
                if ($review === null) {
                    return;
                }
                $result = QualityReview::review($this->record, $review->url, auth()->user());
                is_string($result)
                    ? Notification::make()->title('Yorum alınamadı')->body($result)->danger()->send()
                    : Notification::make()->title('AI yorumu yenilendi')->success()->send();
            });
    }

    public function deleteReviewAction(): Action
    {
        return Action::make('deleteReview')
            ->label('Sil')
            ->size('sm')
            ->link()
            ->color('danger')
            ->requiresConfirmation()
            ->visible(fn (): bool => $this->canManage())
            ->action(fn (array $arguments) => $this->review($arguments)?->delete());
    }

    /** @param  array<string, mixed>  $arguments */
    private function review(array $arguments): ?AiReview
    {
        return AiReview::where('project_id', $this->record->id)->find($arguments['review'] ?? null);
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'reviews' => AiReview::where('project_id', $this->record->id)->orderBy('score')->latest('updated_at')->limit(200)->get(),
            'configured' => $this->aiConfigured(),
            'waiting' => DB::table('jobs')->where('payload', 'like', '%ReviewPageQuality%')->count(),
        ];
    }

    private function aiConfigured(): bool
    {
        return collect(array_keys(Ai::PROVIDERS))->contains(fn (string $provider) => Ai::configured($provider));
    }

    private function canUseAi(): bool
    {
        return $this->canManage() && $this->aiConfigured();
    }

    private function canManage(): bool
    {
        return auth()->user()?->canDo('settings', $this->record->id) ?? false;
    }
}
