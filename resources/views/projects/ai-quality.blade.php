<x-filament-panels::page>
    @php
        $areas = \App\Ai\QualityReview::AREAS;
        $sev = \App\Ai\QualityReview::SEVERITIES;
        $sevTint = ['high' => 'text-danger-600', 'medium' => 'text-warning-600', 'low' => 'opacity-70'];
        $tint = fn ($s) => $s >= 80 ? 'text-success-600' : ($s >= 50 ? 'text-warning-600' : 'text-danger-600');
        $tz = config('screamingrabbit.alerts.timezone');
    @endphp

    @unless ($configured)
        <x-filament::section>
            <p class="text-sm">AI sağlayıcısı ayarlanmamış. <a class="text-primary-600 underline" href="{{ \App\Filament\Pages\AiSettings::getUrl() }}">AI sağlayıcıları</a> sayfasından bir API anahtarı girin.</p>
        </x-filament::section>
    @endunless

    <x-filament::section>
        <p class="text-sm">Tarama bir başlığın, şemanın veya SSS bölümünün <em>olup olmadığını</em> söyler; AI kalite yorumu <em>ne kadar iyi</em> olduğunu değerlendirir: başlık aranan sorguya uyuyor mu, içerik yeterli ve güncel mi, AI aramalar (Google AI Overviews, ChatGPT, Perplexity) sayfadan alıntı yapabilir mi, şema içerikle tutarlı mı. Her bulgu neden önemli olduğunu ve somut öneriyi içerir. AI çıktısıdır: <strong>Rapora ekle</strong> dediğiniz yorumlar müşteri raporunda görünür.</p>
        @if ($waiting > 0)<p class="text-sm mt-2 text-warning-600">Sırada {{ $waiting }} sayfa var; yorumlar geldikçe burada görünür.</p>@endif
    </x-filament::section>

    @forelse ($reviews as $r)
        <x-filament::section collapsible :collapsed="! $loop->first">
            <x-slot name="heading">
                <span class="font-semibold {{ $tint($r->score) }}">{{ $r->score }}/100</span>
                <span class="ms-2 break-all font-normal">{{ $r->url }}</span>
            </x-slot>
            <x-slot name="description">
                @foreach ($r->counts() as $s => $c){{ $sev[$s] ?? $s }}: {{ $c }} · @endforeach
                {{ $r->updated_at->timezone($tz)->format('d.m.Y H:i') }} · {{ $r->model }}@if ($r->in_report) · <span class="text-success-600">raporda</span>@endif
            </x-slot>
            <div class="text-sm space-y-3">
                @if ($r->summary)<p>{{ $r->summary }}</p>@endif
                @foreach ($r->findings ?? [] as $f)
                    <div class="border-s-2 ps-3 border-gray-200 dark:border-gray-700">
                        <div class="font-medium"><span class="{{ $sevTint[$f['severity']] ?? '' }}">{{ $sev[$f['severity']] ?? $f['severity'] }}</span> · {{ $areas[$f['area']] ?? $f['area'] }}: {{ $f['problem'] }}</div>
                        @if ($f['why'])<div class="opacity-70">Neden önemli: {{ $f['why'] }}</div>@endif
                        @if ($f['suggestion'])<div>Öneri: {{ $f['suggestion'] }}</div>@endif
                    </div>
                @endforeach
                <div class="flex gap-3">
                    {{ ($this->toggleReportAction)(['review' => $r->id]) }}
                    {{ ($this->rerunAction)(['review' => $r->id]) }}
                    {{ ($this->deleteReviewAction)(['review' => $r->id]) }}
                </div>
            </div>
        </x-filament::section>
    @empty
        <x-filament::section><p class="text-sm opacity-70">Henüz yorum yok. Sağ üstten bir sayfayı yorumlatın ya da toplu yorum başlatın.</p></x-filament::section>
    @endforelse
</x-filament-panels::page>
