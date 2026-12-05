# 10 · Rakip İncelemesi (Aralık 2026)

> Durum tarihi: 5 Aralık 2026. [02](02-rakip-analizi.md) ve [03](03-karsilastirma-matrisi.md) Ekim 2026'daki ilk analizdi; bu doküman o günden bu yana rakiplerin eklediklerini ve ScreamingRabbit'in Faz 1-7 sonrası durumunu karşılaştırır.
> Rakip bilgileri üreticilerin kendi sürüm notlarından ve duyurularından alındı (kaynaklar en altta), bağımsız test edilmedi.
> İşaretler: ✓ bizde var · ◐ kısmen · ✗ yok

## 1. Kısa sonuç

1. **Teknik denetimde eşitiz.** Rakiplerin 2026 yeniliklerinin çoğu bizde zaten var: MCP sunucusu, otomatik tarama karşılaştırma, AI bot erişimi, JS'siz içerik kontrolü, AI ile başlık/meta ve alt metin, iş listesi, GA4.
2. **2026'nın üç büyük yönü:**
   - **AI asistana bağlanma (MCP).** Screaming Frog 24, Sitebulb 10, JetOctopus, Ahrefs, Lumar ve Conductor bu yıl ekledi. Bizde var (#125).
   - **AI görünürlük takibi.** Lumar, Ahrefs Brand Radar, Semrush ve Conductor 6-8 AI motorunu izliyor, duygu (sentiment) ölçüyor. Bizde Gemini + Google arama ile var. ChatGPT/Perplexity ücretli API gerektiriyor.
   - **Sorunu bulmaktan düzeltmeye geçiş.** Ahrefs sorunları kendi AI ajanına gönderiyor ve alt metni toplu yamalıyor; JetOctopus AI başlıklarını CMS'e toplu yüklüyor. Bizde bu iş WordPress eklentisiyle **onaylı, geri alınabilir ve etkisi ölçülen** biçimde zaten var. Bu alanda rakiplerden öndeyiz.
3. **Yeni dalga: "ajan hazırlığı" (agentic web).** Google Lighthouse'a "Agentic browsing" kategorisi geldi (Haziran-Ağustos 2026), Chrome WebMCP'yi önerdi, Cloudflare "Markdown for Agents"ı açtı (Şubat 2026), Yoast "Schema Aggregation" ekledi (Mart 2026). Rakip denetim araçları bu konuda en fazla bot erişimini kontrol ediyor. **Hiçbiri bunu sitede düzeltmiyor.**
4. **Öneri:** Faz 8 = **Ajan hazırlığı: denetle + WordPress'te tek tıkla düzelt**, yanında **eklentiyle bot günlüğü** (VPS'siz log analizi). Ayrıntı §5.

## 2. Rakip bazında 2026 yenilikleri

| Rakip | 2026'da eklediği | Bizde |
|---|---|---|
| **Screaming Frog 24** (Mayıs) | MCP sunucusu | ✓ |
| | Otomatik tarama karşılaştırma, değişikliklerin e-postada gösterilmesi | ✓ |
| | Taranamayan linkler | ✓ |
| **Screaming Frog 25** (Kasım) | Auto Throttle: 429/503 alınca yavaşlama | ✗ |
| | Social sekmesi: Open Graph / X Card eksik, kırık veya yanlış boyutlu görsel | ✗ |
| | Kendi panosunu kurma (grafik, sayaç, tablo) | ◐ (sabit ekranlar) |
| | Bulgu türünü/önceliğini tarama bazında değiştirme veya kapatma | ✗ |
| | Linkleri konuma göre hariç tutma (menü, filtre) | ✗ |
| **SF Log File Analyser 7** | AI botlarının sahte olup olmadığını doğrulama (IP, ters DNS) | ✗ ([VPS], log gerekir) |
| **Sitebulb 10** (Eylül) | MCP + 5 hazır "skill": Önce ne düzeltilmeli, Ne değişti, Teknik denetim, Yayın kontrolü, Geliştiriciye teslim | ◐ (MCP var, hazır görev yok) |
| | "HTML 2 MB'tan büyük" bulgusu (Google sınırı, kritik) | ✗ |
| **Ahrefs** | Site Audit'te "AI Discoverability" ve "Machine Readability" kategorileri | ✓ |
| | Ana içeriği JS'e bağlı sayfa bulgusu | ✓ |
| | Fazla kaçışlı JSON-LD; boş ve eksik alt metnin ayrımı | ✗ |
| | Alt metin üretip siteye toplu yama | ✓ |
| | Sorunları AI ajanına gönderip düzelttirme (Agent B, Letaido) | ✓ (WP eklentisi, onaylı) |
| | Bot Analytics: Cloudflare, Vercel, CloudFront, Fastly loglarından bot ziyaretleri, sahte bot ayrımı | ✗ |
| | Brand Radar: AI Mode, Grok, Claude takibi; "bulundu ama alıntılanmadı"; duygu analizi | ◐ (Gemini/AI Overviews) |
| **JetOctopus** (1. yarı) | MCP; AI SEO Recommender (GSC etkisine göre sıralı öneri) | ✓ |
| | AI Page Optimizer: GSC kelimeleriyle başlık/meta/H1, CMS'e toplu yükleme | ✓ |
| | AI Efficiency Dashboard (AI/arama botları neyi göremiyor) | ✓ |
| | **Fan-out analizi**: AI'ın arka planda yaptığı alt aramalar ve sayfaların bunları karşılayıp karşılamadığı | ✗ |
| | URL geçmişi (durum, title, canonical zaman çizelgesi) | ◐ (yalnızca kritik sayfalar) |
| | Tarama öncesi güvenlik duvarı kontrolü, sahte bot raporu | ◐ |
| **Lumar** | AI Search Visibility (Mart): ChatGPT, AI Overviews, AI Mode, Gemini, Perplexity, Claude; AI görünürlük ve **duygu** skoru, 2 yıl geçmiş | ◐ |
| **Conductor (ContentKing)** | 7/24 izleme, sayfadaki herhangi bir öğenin takibi, değişiklik geçmişi | ◐ (50 kritik sayfa) |
| | AgentStack: ChatGPT/Claude/Copilot uygulamaları, MCP; AI yazar | ◐ (MCP) |
| **Semrush** | AI Search Health skoru, 8 AI botundan engellenen sayfa sayısı, OpenAI-Search kimliğiyle tarama | ✓ |
| | Marka anlatısı ve duygu takibi; fan-out analizi (Enterprise) | ✗ |
| **Oncrawl** | Loglarda AI ajanlarını `Signature-Agent` başlığıyla tanıma (Kasım) | ✗ |
| | Erişilebilirlik (Lighthouse tabanlı, WCAG ilkelerine göre) | ✗ |
| | Link konumuna göre ağırlıklı iç link skoru (ana içerik > menü > footer) | ✗ |
| | İçerik kalite skoru (fan-out kapsaması dahil) | ◐ (AI kalite yorumu) |
| **SE Ranking** (ajans) | Beyaz etiket, müşteri hesapları, **web sitesine gömülen "ücretsiz SEO kontrol" formu (müşteri adayı toplama)** | ◐ (markalı rapor var, form yok) |

**Google ve Bing'in kendisi:**
- Search Console "Üretken AI performansı" raporu (31 Ağustos 2026, tıklama verisi 1 Aralık 2026): AI Overviews / AI Mode'daki gösterim, tıklama, CTR. **API'de yok**, yalnızca panelden CSV.
- Bing Webmaster Tools "AI Performance": Copilot ve Bing AI cevaplarındaki alıntılar, niyet, konu, alıntı payı (Haziran 2026). ChatGPT arama Bing altyapısını kullandığı için değerli. API'de olup olmadığı doğrulanmadı.

## 3. Eklemeye değer eksikler (hepsi ücretsiz, Hostinger'da çalışır)

Sıra: müşteriye etkisi ve emek.

| # | Özellik | Neden | Kaynak |
|---|---|---|---|
| 1 | **Nazik tarama**: 429/503 veya bağlantı kopmasında otomatik yavaşlama, düzelince hızlanma | Müşteri sitesini ve Hostinger'ı korur | SF 25 |
| 2 | **Sosyal etiketler**: OG/X Card eksik, görsel kırık veya küçük | Müşterinin hemen gördüğü, kolay düzeltilen sorun | SF 25 |
| 3 | **HTML > 2 MB**, fazla kaçışlı JSON-LD, boş ve eksik alt metin ayrımı | Ucuz, yanlış pozitifi azaltır | Sitebulb, Ahrefs |
| 4 | **Erişilebilirlik (PSI ile)**: mevcut PageSpeed çağrısına erişilebilirlik kategorisi eklenir, VPS beklemeden | Ajan hazırlığının da temeli | Oncrawl, Lighthouse |
| 5 | **Fan-out**: Gemini cevabının arka planda yaptığı aramalar (yanıtta geliyor, şu an saklanmıyor) → hangi sayfamız karşılıyor, hangisi boşta | Yeni AI arama mantığı, ücretsiz | JetOctopus, Semrush |
| 6 | **AI görünürlükte duygu ve "bulundu ama alıntılanmadı"** | Müşteriye "AI sizi nasıl anlatıyor" | Lumar, Ahrefs |
| 7 | **GSC AI raporu CSV içe aktarma** (API çıkınca otomatik) | AI Overviews tıklamaları raporda | Google |
| 8 | **Bing Webmaster + IndexNow**: içerik değişince Bing'e anında bildirim (eklenti), Bing verisi | ChatGPT aramasına giden yol | Bing |
| 9 | **Bulgu önceliğini proje bazında değiştirme / kapatma** | Müşteriye özel gerçekler | SF 25 |
| 10 | **Hazır MCP görevleri**: "Önce ne düzeltilmeli", "Ne değişti", "Yayın kontrolü", "Geliştiriciye teslim" | Claude'dan tek cümleyle kullanım | Sitebulb 10 |
| 11 | **Satış öncesi ön denetim + "ücretsiz SEO kontrol" formu** (serhandemirel.com'a gömülür, sonuç e-postayla gelir, aday panele düşer) | Doğrudan yeni müşteri getirir | SE Ranking |
| 12 | Link konumuna göre ağırlıklı Link Score | Daha doğru iç link önceliği | Oncrawl |

## 4. Kimsenin tam yapmadığı, bizim yapabileceklerimiz

1. **Ajan hazırlığı: denetle + düzelt.** Denetim: sayfa `Accept: text/markdown` isteğine Markdown dönüyor mu, `Content-Signal` (AI kullanım izni) tanımlı mı, llms.txt güncel mi, formlarda WebMCP öznitelikleri var mı, butonların/linklerin erişilebilir adı var mı, CLS, Yoast schemamap. **Düzeltme WordPress eklentisiyle**: Cloudflare gerekmeden sayfaların Markdown sürümünü sunar, llms.txt'yi içerikten üretip güncel tutar, Content-Signal satırını ekler, iletişim/teklif formlarına WebMCP özniteliklerini koyar. Rakipler bunu yalnızca ölçüyor.
2. **Eklentiyle bot günlüğü (VPS'siz log analizi).** Eklenti Googlebot, GPTBot, ClaudeBot, ChatGPT-User, PerplexityBot ve `Signature-Agent` taşıyan AI ajanlarının ziyaretlerini kaydeder; uygulama IP'yi ters DNS ile doğrulayıp sahte botları ayırır. Ahrefs bunu Cloudflare'le, Screaming Frog ayrı masaüstü ürünle yapıyor. Paylaşımlı hostingdeki WordPress sitesinde ikisi de çalışmaz. Sınırı: sayfa önbelleği PHP'yi atlarsa ziyaretlerin bir kısmı kaçar; panelde bu not gösterilir.
3. **Tek kartta kanıt.** Öneri → onay → siteye yazma → 28 gün sonra GSC tıklaması, AI alıntısı ve bot ziyareti değişimi tek kartta ve müşteri raporunda. Rakiplerde bu parçalar ayrı ürünlerde.
4. **Eklentinin eksik uygulayıcıları.** Şema ekleme, SSS/kısa cevap bloğu, iç link ekleme ([09](09-ana-yol-haritasi.md) Faz 6'da hâlâ ○). Ahrefs ve JetOctopus'un "otomatik düzeltme"sine karşı WordPress'te en derin çözüm olur.

## 5. Öneri: Faz 8

**Faz 8 · Ajan hazırlığı ve bot günlüğü**, bu sırayla:

1. Hızlı kazançlar paketi: §3'ün 1-4 numaraları (nazik tarama, sosyal etiketler, 2 MB / JSON-LD / alt metin, erişilebilirlik).
2. Ajan hazırlığı denetimi ve "Ajan hazırlık skoru" (raporda bölüm).
3. Eklenti 0.7: Markdown sürümü, llms.txt üretimi, Content-Signal, WebMCP form öznitelikleri, IndexNow.
4. Eklentiyle bot günlüğü ve sahte bot ayrımı.
5. Fan-out, duygu ve "bulundu ama alıntılanmadı" (AI görünürlük sayfasına).

Sonra: §3'ün 7-12 numaraları ve §4.4 (şema/SSS/iç link uygulayıcısı).

## 6. Bilinçli olarak yapmayacaklarımız

| Özellik | Neden |
|---|---|
| Milyonlarca hazır prompt veritabanı (Ahrefs 30M, Semrush 289M) | Lisanslı veri |
| AI yazar / içerik üretici (Conductor Creator) | Hizmetin özü değil; önerilerimiz yeterli |
| ChatGPT, Perplexity, Claude web aramalı takip | Ücretli API; Serhan onaylarsa |
| Bulut log entegrasyonları (Cloudflare Logpush vb.) | Müşteriler paylaşımlı hostingde; eklenti günlüğü daha uygun |

## Kaynaklar

- Screaming Frog [sürüm geçmişi](https://www.screamingfrog.co.uk/seo-spider/release-history/), [25.0 özeti](https://momenticmarketing.com/seo-news/1793723390-724919), [Log File Analyser 7.0](https://www.screamingfrog.co.uk/log-file-analyser-7-0/)
- Sitebulb [sürüm notları](https://sitebulb.com/release-notes)
- Ahrefs [değişiklik günlüğü](https://ahrefs.com/blog/changelog/), [Eylül 2026](https://ahrefs.com/blog/new-features-september-2026/), [Şubat-Mart 2026](https://ahrefs.com/blog/new-features-february-march-2026/), [Mayıs 2026](https://ahrefs.com/fr/blog/nouvelles-fonctionnalites-mai-2026/)
- JetOctopus [2026 ilk yarı](https://jetoctopus.com/jetoctopus-h1-2026-results-h2-vision/)
- Lumar [AI Visibility](https://www.lumar.io/blog/company-news/lumar-ai-visibility-tracking/)
- Conductor [özellikler](https://conductor.com/features)
- Semrush [AI Search Health](https://www.semrush.com/kb/1601-ai-search-health-audit), [AI görünürlük özellikleri](https://www.semrush.com/kb/1626-ai-visibility-features), [Site Intelligence](https://enterprise.semrush.com/solutions/site-intelligence)
- Oncrawl [ürün güncellemeleri](https://product-updates.oncrawl.com/)
- SE Ranking [ajanslar için](https://seranking.com/se-ranking-for-agencies.html)
- AI görünürlük araçları [karşılaştırması](https://www.clearscope.io/blog/Best-AI-Search-Visibility-Tools-for-2026)
- Chrome [agent-ready toolkit](https://developer.chrome.com/blog/agent-ready-toolkit), [Lighthouse ajan testi](https://www.cmswire.com/digital-experience/does-your-site-pass-google-lighthouses-new-agent-test/)
- Cloudflare [Markdown for Agents](https://developers.cloudflare.com/fundamentals/reference/markdown-for-agents)
- Yoast [Schema Aggregation](https://yoast.com/yoast-seo-march-3-2026)
- Google [Search Console AI raporu](https://www.seroundtable.com/google-search-console-generative-ai-tools-live-41984.html), [tıklama verisi](https://ppc.land/google-now-shows-websites-how-many-clicks-its-ai-answers-send/), [API durumu](https://support.fivetran.com/hc/en-us/community/posts/42165801610135-Google-Search-Console-Generative-AI-performance-reports?page=1)
- Bing [AI Performance](https://blogs.bing.com/search/June-2026/New-AI-Visibility-Insights-in-Bing-Webmaster-Tools-Intents-Topics-Citation-Share-Compare)
