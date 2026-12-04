<?php

namespace App\Ai;

use App\Google\InternalLinks;
use App\Jobs\EmbedCrawlPages;
use App\Models\AiRequest;
use App\Models\Crawl;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Semantic content analysis (docs/09 Faz 7): each page's topic (title, H1, meta description) becomes a Gemini
 * embedding; pages are grouped into topic clusters, near-identical topics (cannibalisation risk) are paired, and pages
 * far from what the site is about are flagged as off topic. Free Gemini tier: 100 pages per request, throttled.
 */
class Semantic
{
    public const DEFAULT_MODEL = 'gemini-embedding-001';

    public const MAX_PAGES = 600;

    public const BATCH = 100;

    private const DIMENSIONS = 256;

    /** Cosine similarity above which two pages are about the same thing. */
    public const DUPLICATE = 0.93;

    public static function available(): bool
    {
        return filled(Setting::get('ai_key_gemini'));
    }

    public static function model(): string
    {
        return (string) (Setting::get('ai_embedding_model') ?: self::DEFAULT_MODEL);
    }

    public static function start(Crawl $crawl): ?string
    {
        if (! self::available()) {
            return 'Semantik analiz Gemini anahtarı ister: Ayarlar → AI sağlayıcıları.';
        }
        DB::table('page_embeddings')->where('crawl_id', $crawl->id)->delete();
        $crawl->update(['semantic_state' => 'running', 'semantic' => null]);
        EmbedCrawlPages::dispatch($crawl->id);

        return null;
    }

    /** Pages analysed: indexable-looking HTML pages, strongest first. */
    public static function pages(Crawl $crawl)
    {
        return $crawl->pages()->where('status_code', 200)->where('content_type', 'like', '%html%')
            ->where(fn ($q) => $q->whereNotNull('title')->orWhereNotNull('h1'))
            ->orderByRaw('COALESCE(link_score, 0) DESC')->orderBy('id')->limit(self::MAX_PAGES);
    }

    /**
     * Embeds the next batch of pages not embedded yet; returns how many were embedded (0 when done).
     *
     * @throws AiException
     */
    public static function embedNext(Crawl $crawl): int
    {
        $done = DB::table('page_embeddings')->where('crawl_id', $crawl->id)->pluck('page_id')->all();
        $batch = self::pages($crawl)->get(['id', 'title', 'h1', 'meta_description'])->reject(fn ($p) => in_array($p->id, $done, true))->take(self::BATCH)->values();
        if ($batch->isEmpty()) {
            return 0;
        }
        $vectors = self::embed($batch->map(fn ($p) => trim(implode("\n", array_unique(array_filter([$p->title, $p->h1, $p->meta_description])))))->all(), $crawl->project_id);
        DB::table('page_embeddings')->insert($batch->values()->map(fn ($p, $i) => ['page_id' => $p->id, 'crawl_id' => $crawl->id, 'vector' => json_encode($vectors[$i])])->all());

        return $batch->count();
    }

    /**
     * @param  list<string>  $texts
     * @return list<list<float>> unit-length vectors
     */
    public static function embed(array $texts, ?int $projectId = null): array
    {
        if (app()->bound('ai.embedder')) {
            $vectors = app('ai.embedder')($texts);
        } else {
            $model = self::model();
            try {
                $response = Http::timeout(50)->acceptJson()->withHeaders(['x-goog-api-key' => (string) Setting::get('ai_key_gemini')])
                    ->post('https://generativelanguage.googleapis.com/v1beta/models/'.rawurlencode($model).':batchEmbedContents', [
                        'requests' => array_map(fn ($text) => ['model' => 'models/'.$model, 'content' => ['parts' => [['text' => $text]]],
                            'taskType' => 'CLUSTERING', 'outputDimensionality' => self::DIMENSIONS], $texts),
                    ]);
            } catch (\Throwable) {
                throw new AiException('Gemini\'ye bağlanılamadı.');
            }
            if (! $response->successful()) {
                throw new AiException($response->status() === 429 ? 'Gemini istek sınırına takıldı; biraz sonra yeniden denenecek.'
                    : 'Gemini embedding isteğini reddetti ('.$model.'): '.mb_substr((string) $response->json('error.message'), 0, 200), rateLimited: $response->status() === 429);
            }
            $vectors = array_map(fn ($e) => $e['values'] ?? [], $response->json('embeddings') ?? []);
            AiRequest::create(['task' => 'embedding', 'provider' => 'gemini', 'model' => $model, 'project_id' => $projectId, 'cache_key' => hash('sha256', $model.microtime()),
                'input_tokens' => 0, 'output_tokens' => 0, 'cost_usd' => 0, 'status' => 'ok', 'created_at' => now()]);
        }
        if (count($vectors) !== count($texts)) {
            throw new AiException('Gemini eksik embedding döndürdü.', tryFallback: false);
        }

        return array_map([self::class, 'normalize'], $vectors);
    }

    /** Clusters, near-duplicate topics and off-topic pages from the stored vectors; saved on the crawl. */
    public static function analyse(Crawl $crawl): array
    {
        $rows = DB::table('page_embeddings')->join('crawl_pages', 'crawl_pages.id', '=', 'page_embeddings.page_id')
            ->where('page_embeddings.crawl_id', $crawl->id)->orderBy('crawl_pages.id')
            ->get(['crawl_pages.id', 'crawl_pages.url', 'crawl_pages.title', 'crawl_pages.h1', 'page_embeddings.vector']);
        $vectors = $rows->map(fn ($r) => json_decode($r->vector, true))->all();
        $n = count($vectors);
        if ($n < 3) {
            $result = ['pages' => $n, 'clusters' => [], 'duplicates' => [], 'off_topic' => []];
            $crawl->update(['semantic' => $result, 'semantic_state' => 'done']);

            return $result;
        }

        // Near-identical topics.
        $duplicates = [];
        for ($i = 0; $i < $n; $i++) {
            for ($j = $i + 1; $j < $n; $j++) {
                $sim = self::dot($vectors[$i], $vectors[$j]);
                if ($sim >= self::DUPLICATE) {
                    $duplicates[] = ['a' => $rows[$i]->url, 'b' => $rows[$j]->url, 'similarity' => round($sim, 3)];
                }
            }
        }
        usort($duplicates, fn ($a, $b) => $b['similarity'] <=> $a['similarity']);

        // Off topic: far from the site's average topic (more than two standard deviations below the mean).
        $centroid = self::normalize(self::mean($vectors));
        $toCentre = array_map(fn ($v) => self::dot($v, $centroid), $vectors);
        $mean = array_sum($toCentre) / $n;
        $sd = sqrt(array_sum(array_map(fn ($s) => ($s - $mean) ** 2, $toCentre)) / $n) ?: 1;
        $offTopic = [];
        foreach ($toCentre as $i => $s) {
            if (($s - $mean) / $sd < -2) {
                $offTopic[] = ['url' => $rows[$i]->url, 'title' => (string) ($rows[$i]->title ?: $rows[$i]->h1), 'similarity' => round($s, 3)];
            }
        }
        usort($offTopic, fn ($a, $b) => $a['similarity'] <=> $b['similarity']);

        // Topic clusters: spherical k-means with k ≈ √(n/2), seeded with far-apart pages.
        $k = max(2, min(30, (int) round(sqrt($n / 2))));
        $assign = self::kmeans($vectors, $k);
        $clusters = [];
        foreach ($assign as $i => $c) {
            $clusters[$c][] = $i;
        }
        $clusters = array_map(function (array $members) use ($rows) {
            $words = collect($members)->flatMap(fn ($i) => InternalLinks::words((string) $rows[$i]->title.' '.$rows[$i]->h1))->countBy()->sortDesc()->keys()->take(3)->all();

            return ['label' => implode(' · ', $words) ?: '—', 'size' => count($members), 'pages' => collect($members)->take(8)->map(fn ($i) => $rows[$i]->url)->all()];
        }, array_values($clusters));
        usort($clusters, fn ($a, $b) => $b['size'] <=> $a['size']);

        $result = ['pages' => $n, 'clusters' => $clusters, 'duplicates' => array_slice($duplicates, 0, 50), 'off_topic' => array_slice($offTopic, 0, 30), 'model' => self::model()];
        $crawl->update(['semantic' => $result, 'semantic_state' => 'done']);

        return $result;
    }

    /**
     * @param  list<list<float>>  $vectors
     * @return list<int> cluster per vector
     */
    private static function kmeans(array $vectors, int $k): array
    {
        $n = count($vectors);
        $centres = [$vectors[0]];
        $closest = array_map(fn ($v) => self::dot($v, $vectors[0]), $vectors);
        while (count($centres) < $k) {
            $far = array_keys($closest, min($closest))[0];
            $centres[] = $vectors[$far];
            foreach ($vectors as $i => $v) {
                $closest[$i] = max($closest[$i], self::dot($v, $vectors[$far]));
            }
        }
        $assign = array_fill(0, $n, 0);
        for ($round = 0; $round < 12; $round++) {
            $changed = false;
            foreach ($vectors as $i => $v) {
                $best = 0;
                $bestSim = -2;
                foreach ($centres as $c => $centre) {
                    $sim = self::dot($v, $centre);
                    if ($sim > $bestSim) {
                        [$best, $bestSim] = [$c, $sim];
                    }
                }
                if ($assign[$i] !== $best) {
                    $assign[$i] = $best;
                    $changed = true;
                }
            }
            foreach (array_keys($centres) as $c) {
                $members = array_values(array_intersect_key($vectors, array_filter($assign, fn ($a) => $a === $c)));
                if ($members !== []) {
                    $centres[$c] = self::normalize(self::mean($members));
                }
            }
            if (! $changed && $round > 0) {
                break;
            }
        }

        return $assign;
    }

    /** @param list<list<float>> $vectors */
    private static function mean(array $vectors): array
    {
        $sum = array_fill(0, count($vectors[0]), 0.0);
        foreach ($vectors as $v) {
            foreach ($v as $d => $x) {
                $sum[$d] += $x;
            }
        }

        return array_map(fn ($x) => $x / count($vectors), $sum);
    }

    private static function dot(array $a, array $b): float
    {
        $s = 0.0;
        foreach ($a as $i => $x) {
            $s += $x * $b[$i];
        }

        return $s;
    }

    private static function normalize(array $v): array
    {
        $len = sqrt(array_sum(array_map(fn ($x) => $x * $x, $v))) ?: 1;

        return array_map(fn ($x) => round($x / $len, 6), $v);
    }
}
