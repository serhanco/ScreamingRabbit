<?php

namespace App\Filament\Resources\Projects\Pages;

use App\Ai\Visibility;
use App\Filament\Resources\Projects\ProjectResource;
use App\Google\Analytics;
use App\Models\AiQuery;
use App\Models\AiQueryCheck;
use App\Models\Setting;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Support\Icons\Heroicon;

/**
 * AI visibility of a project (docs/09 Faz 7, AEO-2): watched questions, whether AI answers cite the site or name the
 * brand, and which competitors they cite instead.
 */
class ProjectAiVisibility extends Page
{
    use InteractsWithRecord;

    protected static string $resource = ProjectResource::class;

    protected string $view = 'projects.ai-visibility';

    /** Active questions per project: keeps the weekly run inside the free daily AI quota. */
    public const MAX_QUERIES = 50;

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
    }

    public function getTitle(): string
    {
        return 'AI görünürlük · '.$this->record->name;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('add')
                ->label('Soru ekle')
                ->icon(Heroicon::OutlinedPlus)
                ->visible(fn (): bool => $this->canManage())
                ->modalDescription('Müşterinin potansiyel ziyaretçilerinin bir yapay zekâya sorabileceği sorular, her satıra bir tane. Örnek: "İstanbul\'da en iyi implant kliniği hangisi?"')
                ->schema([Textarea::make('queries')->label('Sorular')->rows(6)->required()])
                ->action(fn (array $data) => $this->addQueries(preg_split('/\r?\n/', (string) $data['queries']))),
            Action::make('suggest')
                ->label('Search Console\'dan öner')
                ->icon(Heroicon::OutlinedLightBulb)
                ->color('gray')
                ->visible(fn (): bool => $this->canManage() && filled($this->record->gsc_property))
                ->modalDescription('Sitenin Google\'da gösterildiği sorgulardan soru biçimindekiler ve uzun olanlar önce, en çok gösterim alanlar sırayla.')
                ->schema(fn (): array => [CheckboxList::make('queries')->label('Sorgular')->options(fn () => collect(Visibility::suggestions($this->record))->mapWithKeys(fn ($q) => [$q => $q])->all())->columns(1)->bulkToggleable()])
                ->action(fn (array $data) => $this->addQueries($data['queries'] ?? [])),
            Action::make('checkNow')
                ->label('Şimdi kontrol et')
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('gray')
                ->visible(fn (): bool => $this->canManage() && Visibility::engines() !== [] && $this->record->aiQueries()->where('active', true)->exists())
                ->modalDescription('Tüm etkin sorular sıraya alınır. Ücretsiz AI kotasını aşmamak için dakikada birkaç soru sorulur; sonuçlar geldikçe görünür.')
                ->requiresConfirmation()
                ->action(function (): void {
                    $queries = $this->record->aiQueries()->where('active', true)->get();
                    $queries->each(fn (AiQuery $query) => Visibility::queue($query));
                    Notification::make()->title($queries->count().' soru sıraya alındı')->success()->send();
                }),
            Action::make('settings')
                ->label('Ayarlar')
                ->icon(Heroicon::OutlinedCog6Tooth)
                ->color('gray')
                ->visible(fn (): bool => $this->canManage())
                ->fillForm(fn (): array => [
                    'brands' => implode("\n", Visibility::settings($this->record)['brands']),
                    'competitors' => implode("\n", Visibility::settings($this->record)['competitors']),
                    'days' => Visibility::settings($this->record)['days'],
                    'model' => Visibility::searchModel(),
                ])
                ->schema([
                    Textarea::make('brands')->label('Marka adları')->rows(3)->helperText('Cevapta geçerse "marka anıldı" sayılır. Her satıra bir ad (ör. işletme adı, kısa adı). Alan adı her zaman aranır.'),
                    Textarea::make('competitors')->label('Rakip siteler')->rows(4)->helperText('Her satıra bir alan adı (ör. rakip.com). Aynı sorularda kaynak gösterilip gösterilmedikleri karşılaştırılır.'),
                    Select::make('days')->label('Kontrol sıklığı')->options([1 => 'Her gün', 7 => 'Haftada bir', 14 => 'İki haftada bir', 30 => 'Ayda bir'])->selectablePlaceholder(false),
                    TextInput::make('model')->label('Google aramalı Gemini modeli (tüm projeler)')->maxLength(100)
                        ->helperText('Ücretsiz katmanda Google Search desteği yalnızca bazı modellerde var. Hata alırsanız başka bir Flash modeli deneyin.'),
                ])
                ->action(function (array $data): void {
                    $lines = fn ($text) => array_values(array_filter(array_map('trim', preg_split('/\r?\n/', (string) $text))));
                    $this->record->update(['ai_visibility' => [
                        'brands' => array_slice($lines($data['brands']), 0, 10),
                        'competitors' => array_slice(array_map(fn ($d) => Visibility::host($d), $lines($data['competitors'])), 0, 10),
                        'days' => (int) $data['days'],
                    ]]);
                    Setting::put('ai_visibility_model', trim((string) $data['model']) ?: null);
                    Notification::make()->title('Kaydedildi')->success()->send();
                }),
        ];
    }

    public function checkQueryAction(): Action
    {
        return Action::make('checkQuery')->label('Kontrol et')->size('sm')->link()->color('gray')
            ->visible(fn (): bool => $this->canManage() && Visibility::engines() !== [])
            ->action(function (array $arguments): void {
                if ($query = $this->query($arguments)) {
                    Visibility::queue($query);
                    Notification::make()->title('Sıraya alındı')->body('Sonuç bir iki dakika içinde gelir.')->success()->send();
                }
            });
    }

    public function toggleQueryAction(): Action
    {
        return Action::make('toggleQuery')->size('sm')->link()->color('gray')
            ->label(fn (array $arguments): string => $this->query($arguments)?->active ? 'Durdur' : 'Etkinleştir')
            ->visible(fn (): bool => $this->canManage())
            ->action(fn (array $arguments) => ($q = $this->query($arguments)) ? $q->update(['active' => ! $q->active]) : null);
    }

    public function deleteQueryAction(): Action
    {
        return Action::make('deleteQuery')->label('Sil')->size('sm')->link()->color('danger')->requiresConfirmation()
            ->visible(fn (): bool => $this->canManage())
            ->action(fn (array $arguments) => $this->query($arguments)?->delete());
    }

    /** @param  list<string>  $queries */
    private function addQueries(array $queries): void
    {
        $existing = $this->record->aiQueries()->pluck('query')->map(fn ($q) => mb_strtolower($q))->all();
        $room = self::MAX_QUERIES - $this->record->aiQueries()->where('active', true)->count();
        $added = 0;
        foreach ($queries as $query) {
            $query = mb_substr(trim((string) $query), 0, 300);
            if ($query === '' || in_array(mb_strtolower($query), $existing, true) || $added >= $room) {
                continue;
            }
            $this->record->aiQueries()->create(['query' => $query]);
            $existing[] = mb_strtolower($query);
            $added++;
        }
        Notification::make()->title($added.' soru eklendi')
            ->body($added < count(array_filter($queries, fn ($q) => trim((string) $q) !== '')) ? 'Tekrarlananlar atlandı; bir projede en fazla '.self::MAX_QUERIES.' etkin soru olabilir.' : 'İlk kontrol yarım saat içinde başlar; hemen görmek için "Şimdi kontrol et".')
            ->success()->send();
    }

    /** @param  array<string, mixed>  $arguments */
    private function query(array $arguments): ?AiQuery
    {
        return AiQuery::where('project_id', $this->record->id)->find($arguments['query'] ?? null);
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $queries = $this->record->aiQueries()->orderByDesc('active')->orderBy('id')->get();
        $latest = AiQueryCheck::whereIn('id', AiQueryCheck::where('project_id', $this->record->id)->groupBy('ai_query_id', 'engine')->selectRaw('MAX(id) as id')->pluck('id'))
            ->get()->groupBy('ai_query_id');

        return [
            'queries' => $queries, 'latest' => $latest, 'summary' => Visibility::summary($this->record),
            'engines' => Visibility::engines(), 'settings' => Visibility::settings($this->record),
            'ga4' => Analytics::summary($this->record),
        ];
    }

    private function canManage(): bool
    {
        return auth()->user()?->canDo('settings', $this->record->id) ?? false;
    }
}
