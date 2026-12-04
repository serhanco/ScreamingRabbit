<x-filament-panels::page>
    @php
        $tz = config('screamingrabbit.alerts.timezone');
        $pct = fn ($a, $b) => $b > 0 ? (int) round($a / $b * 100) : 0;
        $engineLabels = \App\Ai\Visibility::ENGINES;
    @endphp

    <x-filament::section>
        <p class="text-sm">Belirlediğiniz sorular yapay zekâya düzenli olarak sorulur ve cevapta sitenin <strong>kaynak gösterilip gösterilmediği</strong>, markanın <strong>anılıp anılmadığı</strong> ve hangi rakiplerin kaynak gösterildiği kaydedilir.
            <strong>{{ $engineLabels['google'] }}</strong>: Google AI Overviews / AI Mode ile aynı arama altyapısını kullanır, kaynakları kesin ölçülür.
            <strong>{{ $engineLabels['model'] }}</strong>: modelin kendi bilgisinden cevap verir (ChatGPT/Claude'un arama yapmadan verdiği cevaplara benzer); yalnızca marka/alan adı geçişi ölçülür.
            ChatGPT, Perplexity ve Claude'un web aramalı cevapları ücretli API gerektirdiği için şimdilik dahil değil.</p>
        @if ($engines === [])
            <p class="text-sm mt-2 text-danger-600">AI sağlayıcısı ayarlanmamış. <a class="underline" href="{{ \App\Filament\Pages\AiSettings::getUrl() }}">AI sağlayıcıları</a> sayfasından bir API anahtarı girin (Google aramalı ölçüm için Gemini).</p>
        @elseif (! isset($engines['google']))
            <p class="text-sm mt-2 text-warning-600">Google aramalı ölçüm için <a class="underline" href="{{ \App\Filament\Pages\AiSettings::getUrl() }}">AI sağlayıcıları</a> sayfasında Gemini anahtarı gerekli.</p>
        @endif
        @if ($settings['brands'] === [])
            <p class="text-sm mt-2 text-warning-600">Marka adı girilmedi; şimdilik yalnızca alan adının geçmesi "anıldı" sayılır. Sağ üstteki Ayarlar'dan marka adlarını ve rakip siteleri ekleyin.</p>
        @endif
    </x-filament::section>

    @if ($summary)
        <div class="grid gap-4 md:grid-cols-2">
            @foreach ($summary['engines'] as $engine => $e)
                <x-filament::section :heading="$e['label']" :description="'Son kontrol: '.$e['checked_at']->timezone($tz)->format('d.m.Y H:i')">
                    <div class="text-sm space-y-1">
                        @if ($engine === 'google')
                            <div><span class="text-2xl font-semibold">%{{ $pct($e['cited'], $e['total']) }}</span> sorularda site kaynak gösterildi ({{ $e['cited'] }} / {{ $e['total'] }})
                                @if ($e['cited_before'] !== null)<span class="opacity-70">· önceki dönem %{{ $e['cited_before'] }}</span>@endif</div>
                        @endif
                        <div>Marka/alan adı anıldı: %{{ $pct($e['mentioned'], $e['total']) }} ({{ $e['mentioned'] }} / {{ $e['total'] }})</div>
                        @if ($e['competitors'])
                            <div class="pt-2 font-medium">Rakipler (kaynak gösterildiği soru)</div>
                            <div>{{ $summary['own'] }} (siz): {{ $engine === 'google' ? $e['cited'] : $e['mentioned'] }}</div>
                            @foreach ($e['competitors'] as $domain => $count)<div>{{ $domain }}: {{ $count }}</div>@endforeach
                        @endif
                        @if ($e['top_domains'])
                            <div class="pt-2 font-medium">En çok kaynak gösterilen siteler</div>
                            @foreach ($e['top_domains'] as $domain => $count)<div @class(['font-semibold text-success-600' => $domain === $summary['own'] || str_ends_with($domain, '.'.$summary['own'])])>{{ $domain }}: {{ $count }} soru</div>@endforeach
                        @endif
                    </div>
                </x-filament::section>
            @endforeach
        </div>
    @endif

    @if ($ga4)
        <x-filament::section heading="AI asistanlarından gelen ziyaretler (GA4, son 28 gün)" :description="'Veri '.\Carbon\Carbon::parse($ga4['until'])->format('d.m.Y').' tarihine kadar'">
            <div class="text-sm space-y-1">
                <div><span class="text-2xl font-semibold">{{ number_format($ga4['ai_sessions'], 0, ',', '.') }}</span> oturum (önceki 28 gün {{ number_format($ga4['ai_sessions_before'], 0, ',', '.') }}) · tüm ziyaretlerin %{{ $ga4['sessions'] > 0 ? number_format($ga4['ai_sessions'] / $ga4['sessions'] * 100, 1, ',', '.') : 0 }}'i · {{ $ga4['ai_key_events'] }} dönüşüm</div>
                <div>@foreach ($ga4['ai_by_source'] as $s){{ $s['label'] }}: {{ $s['sessions'] }}@if (! $loop->last) · @endif @endforeach</div>
                @if ($ga4['ai_pages'])
                    <div class="pt-2 font-medium">AI'dan en çok ziyaret alan sayfalar</div>
                    @foreach ($ga4['ai_pages'] as $p)<div class="break-all">{{ $p['page'] }} · {{ $p['ai_sessions'] }}</div>@endforeach
                @endif
            </div>
        </x-filament::section>
    @endif

    <x-filament::section heading="Sorular" :description="$queries->where('active', true)->count().' etkin soru · en fazla '.\App\Filament\Resources\Projects\Pages\ProjectAiVisibility::MAX_QUERIES">
        @forelse ($queries as $q)
            @php($checks = $latest->get($q->id, collect())->keyBy('engine'))
            <div @class(['py-3 border-b border-gray-100 dark:border-gray-800 text-sm', 'opacity-50' => ! $q->active])>
                <div class="flex flex-wrap items-center gap-x-4 gap-y-1">
                    <span class="font-medium">{{ $q->query }}</span>
                    @foreach ($engineLabels as $engine => $label)
                        @if ($c = $checks->get($engine))
                            @if ($c->error)
                                <span class="text-danger-600" title="{{ $c->error }}">{{ $engine === 'google' ? 'Google' : 'Model' }}: hata</span>
                            @else
                                <span>{{ $engine === 'google' ? 'Google' : 'Model' }}:
                                    @if ($engine === 'google')<span class="{{ $c->cited ? 'text-success-600' : 'text-danger-600' }}">{{ $c->cited ? 'kaynak (#'.$c->position.')' : 'kaynak değil' }}</span> ·@endif
                                    <span class="{{ $c->mentioned ? 'text-success-600' : 'opacity-70' }}">{{ $c->mentioned ? 'anıldı' : 'anılmadı' }}</span></span>
                            @endif
                        @endif
                    @endforeach
                    <span class="ms-auto flex gap-3">
                        {{ ($this->checkQueryAction)(['query' => $q->id]) }}
                        {{ ($this->toggleQueryAction)(['query' => $q->id]) }}
                        {{ ($this->deleteQueryAction)(['query' => $q->id]) }}
                    </span>
                </div>
                @foreach ($checks as $c)
                    @continue($c->error || ! $c->answer)
                    <details class="mt-1">
                        <summary class="cursor-pointer opacity-70">{{ $engineLabels[$c->engine] ?? $c->engine }} cevabı · {{ $c->checked_at->timezone($tz)->format('d.m.Y') }}@if ($c->competitors) · rakip: {{ implode(', ', $c->competitors) }}@endif</summary>
                        <div class="whitespace-pre-line mt-1">{{ $c->answer }}</div>
                        @if ($c->sources)
                            <div class="mt-1 opacity-70">Kaynaklar: @foreach ($c->sources as $i => $s){{ $i + 1 }}. {{ $s['domain'] }}@if (! $loop->last), @endif @endforeach</div>
                        @endif
                    </details>
                @endforeach
            </div>
        @empty
            <p class="text-sm opacity-70">Henüz soru yok. Sağ üstten soru ekleyin@if (filled($record->gsc_property)) ya da Search Console sorgularından seçin@endif.</p>
        @endforelse
    </x-filament::section>
</x-filament-panels::page>
