@php($crawl = $getRecord())
@php($s = $crawl->semantic ?? [])
<div class="text-sm space-y-4">
    @if ($crawl->semantic_state === 'running')
        <p>Analiz sürüyor ({{ \Illuminate\Support\Facades\DB::table('page_embeddings')->where('crawl_id', $crawl->id)->count() }} sayfa işlendi). Sayfayı birazdan yenileyin.</p>
    @elseif ($crawl->semantic_state === 'error')
        <p class="text-danger-600">{{ $s['error'] ?? 'Analiz yapılamadı.' }}</p>
    @else
        <p class="opacity-70">{{ $s['pages'] ?? 0 }} sayfa analiz edildi.</p>

        <div>
            <div class="font-semibold mb-1">Konu kümeleri</div>
            <p class="opacity-70 mb-2">Birbirine yakın konudaki sayfalar. Büyük kümeler sitenin ana konularıdır; her küme için bir ana (pillar) sayfa belirleyip kümedeki sayfaları ona ve birbirine linkleyin.</p>
            @foreach ($s['clusters'] ?? [] as $c)
                <details class="mb-1"><summary class="cursor-pointer"><span class="font-medium">{{ $c['label'] }}</span> · {{ $c['size'] }} sayfa</summary>
                    @foreach ($c['pages'] as $u)<div class="break-all ps-4 opacity-80">{{ $u }}</div>@endforeach
                    @if ($c['size'] > count($c['pages']))<div class="ps-4 opacity-60">… {{ $c['size'] - count($c['pages']) }} sayfa daha</div>@endif
                </details>
            @endforeach
        </div>

        <div>
            <div class="font-semibold mb-1">Aynı konuyu işleyen sayfalar ({{ count($s['duplicates'] ?? []) }})</div>
            <p class="opacity-70 mb-2">Konusu neredeyse aynı sayfalar Google'da birbirleriyle yarışabilir (yamyamlık). Birleştirin, farklılaştırın ya da birini canonical yapın.</p>
            @forelse ($s['duplicates'] ?? [] as $d)
                <div class="break-all"><span class="opacity-70">%{{ (int) round($d['similarity'] * 100) }}</span> {{ $d['a'] }} ↔ {{ $d['b'] }}</div>
            @empty
                <div class="opacity-70">Bulunmadı.</div>
            @endforelse
        </div>

        <div>
            <div class="font-semibold mb-1">Sitenin konusundan uzak sayfalar ({{ count($s['off_topic'] ?? []) }})</div>
            <p class="opacity-70 mb-2">Sitenin genel konusuna en az benzeyen sayfalar. Bilinçli değilse kaldırmayı, noindex'i veya konuya bağlamayı düşünün.</p>
            @forelse ($s['off_topic'] ?? [] as $o)
                <div class="break-all">{{ $o['url'] }} <span class="opacity-70">· {{ $o['title'] }}</span></div>
            @empty
                <div class="opacity-70">Bulunmadı.</div>
            @endforelse
        </div>
    @endif
</div>
