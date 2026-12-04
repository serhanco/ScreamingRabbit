<x-filament-panels::page>
    @php
        $key = $token ?? 'ANAHTARINIZ';
        $desktop = json_encode(['mcpServers' => ['screamingrabbit' => ['command' => 'npx', 'args' => ['-y', 'mcp-remote', $endpoint, '--header', 'Authorization: Bearer '.$key]]]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        $code = 'claude mcp add --transport http screamingrabbit '.$endpoint.' --header "Authorization: Bearer '.$key.'"';
    @endphp

    <x-filament::section>
        <p class="text-sm">Claude gibi bir yapay zekâ asistanını ScreamingRabbit'e bağlayıp doğal dille sorabilirsiniz: "Klinik sitesinde en acil 5 sorun ne?", "Hangi sayfalar Google'da 8–20. sırada?", "AI cevaplarında rakip kim?", "Taramayı başlat". Asistan, panelde sizin gördüğünüz projeleri görür; yetkiniz neyse onu yapabilir.</p>
    </x-filament::section>

    @if ($token)
        <x-filament::section heading="Anahtarınız" description="Yalnızca şimdi gösterilir; kopyalayıp aşağıdaki ayara yapıştırın.">
            <textarea readonly rows="1" class="w-full font-mono text-xs rounded-lg border-gray-300 dark:bg-gray-900 dark:border-gray-700" onclick="this.select()">{{ $token }}</textarea>
        </x-filament::section>
    @elseif ($user->mcp_token)
        <x-filament::section>
            <p class="text-sm">Bir anahtarınız var{{ $user->mcp_token_used_at ? ', son kullanım '.$user->mcp_token_used_at->timezone(config('screamingrabbit.alerts.timezone'))->format('d.m.Y H:i') : ', henüz kullanılmadı' }}. Kaybettiyseniz yeni anahtar oluşturun.</p>
        </x-filament::section>
    @else
        <x-filament::section><p class="text-sm">Başlamak için sağ üstteki <strong>Anahtar oluştur</strong> düğmesine basın.</p></x-filament::section>
    @endif

    <x-filament::section heading="Claude Desktop" description="Ayarlar → Geliştirici → Yapılandırmayı düzenle (claude_desktop_config.json) dosyasına ekleyin, Claude'u yeniden başlatın. Bilgisayarda Node.js kurulu olmalı.">
        <textarea readonly rows="12" class="w-full font-mono text-xs rounded-lg border-gray-300 dark:bg-gray-900 dark:border-gray-700" onclick="this.select()">{{ $desktop }}</textarea>
    </x-filament::section>

    <x-filament::section heading="Claude Code" description="Terminalde bir kez çalıştırın.">
        <textarea readonly rows="2" class="w-full font-mono text-xs rounded-lg border-gray-300 dark:bg-gray-900 dark:border-gray-700" onclick="this.select()">{{ $code }}</textarea>
    </x-filament::section>

    <x-filament::section heading="Adres">
        <p class="text-sm font-mono break-all">{{ $endpoint }}</p>
        <p class="text-xs opacity-70 mt-1">Streamable HTTP; kimlik doğrulama "Authorization: Bearer" başlığıyla.</p>
    </x-filament::section>
</x-filament-panels::page>
