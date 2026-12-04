<?php

namespace App\Ai\Drivers;

use App\Ai\AiException;
use App\Ai\Driver;
use Illuminate\Support\Facades\Http;

/** Google Gemini through the Generative Language API. */
class GeminiDriver implements Driver
{
    public function __construct(private readonly string $apiKey) {}

    public function complete(string $model, string $system, string $prompt, int $maxTokens, string $tier, array $images = []): array
    {
        $parts = array_map(fn (array $image) => ['inlineData' => ['mimeType' => $image['mime'], 'data' => $image['data']]], $images);
        $parts[] = ['text' => $prompt];

        try {
            $response = Http::timeout(120)->acceptJson()->withHeaders(['x-goog-api-key' => $this->apiKey])
                ->post('https://generativelanguage.googleapis.com/v1beta/models/'.rawurlencode($model).':generateContent', [
                    'systemInstruction' => ['parts' => [['text' => $system]]],
                    'contents' => [['role' => 'user', 'parts' => $parts]],
                    'generationConfig' => ['maxOutputTokens' => $maxTokens],
                ]);
        } catch (\Throwable) {
            throw new AiException('Gemini\'ye bağlanılamadı.');
        }

        if (! $response->successful()) {
            throw new AiException(match ($response->status()) {
                400, 401, 403 => 'Gemini isteği reddetti: '.mb_substr((string) $response->json('error.message'), 0, 200),
                429 => 'Gemini istek sınırına takıldı; biraz sonra yeniden denenecek.',
                default => "Gemini hata verdi (HTTP {$response->status()}).",
            }, rateLimited: $response->status() === 429);
        }

        $text = collect($response->json('candidates.0.content.parts') ?? [])->pluck('text')->filter()->implode('');

        return [
            'text' => trim($text),
            'input_tokens' => (int) $response->json('usageMetadata.promptTokenCount'),
            'output_tokens' => (int) $response->json('usageMetadata.candidatesTokenCount'),
            'model' => $model,
        ];
    }

    /**
     * An answer grounded with Google Search (the same retrieval AI Overviews and AI Mode use), with the web pages it
     * cites. Google offers this on the free tier only for some models and with a daily cap; a refusal says so.
     *
     * @return array{text: string, sources: list<array{uri: string, title: string}>, queries: list<string>, input_tokens: int, output_tokens: int, model: string}
     *
     * @throws AiException
     */
    public function search(string $model, string $prompt, int $maxTokens = 1500): array
    {
        try {
            $response = Http::timeout(120)->acceptJson()->withHeaders(['x-goog-api-key' => $this->apiKey])
                ->post('https://generativelanguage.googleapis.com/v1beta/models/'.rawurlencode($model).':generateContent', [
                    'contents' => [['role' => 'user', 'parts' => [['text' => $prompt]]]],
                    'tools' => [['google_search' => new \stdClass]],
                    'generationConfig' => ['maxOutputTokens' => $maxTokens],
                ]);
        } catch (\Throwable) {
            throw new AiException('Gemini\'ye bağlanılamadı.');
        }

        if (! $response->successful()) {
            throw new AiException(match ($response->status()) {
                400, 403, 404 => 'Gemini Google Search destekli cevabı reddetti ('.$model.'): '.mb_substr((string) $response->json('error.message'), 0, 200)
                    .' Ücretsiz katmanda arama desteği yalnızca bazı modellerde var; AI görünürlük ayarlarından başka model deneyin.',
                401 => 'Gemini API anahtarı geçersiz.',
                429 => 'Gemini istek sınırına takıldı; biraz sonra yeniden denenecek.',
                default => "Gemini hata verdi (HTTP {$response->status()}).",
            }, rateLimited: $response->status() === 429);
        }

        $sources = [];
        foreach ($response->json('candidates.0.groundingMetadata.groundingChunks') ?? [] as $chunk) {
            if (is_string($chunk['web']['uri'] ?? null)) {
                $sources[] = ['uri' => $chunk['web']['uri'], 'title' => (string) ($chunk['web']['title'] ?? '')];
            }
        }

        return [
            'text' => trim(collect($response->json('candidates.0.content.parts') ?? [])->pluck('text')->filter()->implode('')),
            'sources' => $sources,
            'queries' => array_values(array_filter((array) ($response->json('candidates.0.groundingMetadata.webSearchQueries') ?? []), 'is_string')),
            'input_tokens' => (int) $response->json('usageMetadata.promptTokenCount'),
            'output_tokens' => (int) $response->json('usageMetadata.candidatesTokenCount'),
            'model' => $model,
        ];
    }
}
