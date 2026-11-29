<?php

namespace App\Services\Ai;

use App\Exceptions\AiUnavailable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * The one place that talks to Google Gemini.
 *
 * Callers ask for text or JSON and get it back, or an AiUnavailable whose
 * message can be shown to the owner as-is.
 */
class GeminiClient
{
    private const ENDPOINT = 'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent';

    public function isConfigured(): bool
    {
        return $this->key() !== null;
    }

    /**
     * @param  list<array<string, mixed>>  $parts
     * @param  array<string, mixed>|null  $schema
     * @param  list<array<string, mixed>>|null  $tools
     * @return array{text: string, json: array<string, mixed>|null, sources: list<array{url: string, title: string|null}>}
     *
     * @throws AiUnavailable
     */
    public function generate(string $system, array $parts, ?array $schema = null, ?array $tools = null): array
    {
        $key = $this->key();

        if ($key === null) {
            throw new AiUnavailable('No Gemini API key is set. Add GEMINI_API_KEY to .env and try again.');
        }

        $body = [
            'system_instruction' => ['parts' => [['text' => $system]]],
            'contents' => [['role' => 'user', 'parts' => $parts]],
            'generationConfig' => ['temperature' => 0.2],
        ];

        if ($schema !== null) {
            $body['generationConfig']['responseMimeType'] = 'application/json';
            $body['generationConfig']['responseSchema'] = $schema;
        }

        if ($tools !== null) {
            $body['tools'] = $tools;
        }

        try {
            $response = Http::withHeaders(['x-goog-api-key' => $key])
                ->connectTimeout(10)
                ->timeout(90)
                ->post(sprintf(self::ENDPOINT, $this->model()), $body);
        } catch (ConnectionException $e) {
            Log::warning('Gemini connection failed', ['error' => $e->getMessage()]);

            throw new AiUnavailable('We could not reach the AI service. Check your internet connection and try again.');
        }

        if ($response->failed()) {
            Log::warning('Gemini request failed', ['status' => $response->status()]);

            throw new AiUnavailable($this->failureMessage($response->status()));
        }

        $data = $response->json();

        if (! is_array($data)) {
            throw new AiUnavailable('The AI service sent back something we could not read.');
        }

        $candidates = $data['candidates'] ?? null;
        $candidate = is_array($candidates) ? ($candidates[0] ?? null) : null;

        if (! is_array($candidate)) {
            throw new AiUnavailable('The AI did not answer. Try again in a moment.');
        }

        $text = $this->textOf($candidate);
        $json = null;

        if ($schema !== null) {
            $decoded = json_decode($text, true);

            if (! is_array($decoded)) {
                throw new AiUnavailable('The AI answered in a shape we could not read.');
            }

            /** @var array<string, mixed> $decoded */
            $json = $decoded;
        }

        return [
            'text' => $text,
            'json' => $json,
            'sources' => $this->groundingSources($candidate),
        ];
    }

    /**
     * @param  array<string, mixed>  $candidate
     */
    private function textOf(array $candidate): string
    {
        $content = $candidate['content'] ?? null;
        $parts = is_array($content) ? ($content['parts'] ?? null) : null;
        $texts = [];

        foreach (is_array($parts) ? $parts : [] as $part) {
            if (is_array($part) && isset($part['text']) && is_string($part['text'])) {
                $texts[] = $part['text'];
            }
        }

        return trim(implode("\n", $texts));
    }

    /**
     * Pages the Google Search tool used, for provenance.
     *
     * @param  array<string, mixed>  $candidate
     * @return list<array{url: string, title: string|null}>
     */
    private function groundingSources(array $candidate): array
    {
        $metadata = $candidate['groundingMetadata'] ?? null;

        if (! is_array($metadata)) {
            return [];
        }

        $chunks = $metadata['groundingChunks'] ?? [];

        if (! is_array($chunks)) {
            return [];
        }

        $sources = [];
        $seen = [];

        foreach ($chunks as $chunk) {
            $web = is_array($chunk) ? ($chunk['web'] ?? null) : null;

            if (! is_array($web)) {
                continue;
            }

            $url = $web['uri'] ?? null;

            if (! is_string($url) || $url === '' || isset($seen[$url])) {
                continue;
            }

            $seen[$url] = true;
            $title = $web['title'] ?? null;
            $sources[] = [
                'url' => $url,
                'title' => is_string($title) && $title !== '' ? $title : null,
            ];
        }

        return $sources;
    }

    private function failureMessage(int $status): string
    {
        return match (true) {
            $status === 401, $status === 403 => 'The Gemini API key was rejected. Check GEMINI_API_KEY in .env.',
            $status === 429 => 'The AI service is out of quota for this key or rate limiting it. Wait a minute and try again; free keys may not include Google Search.',
            $status >= 500 => 'The AI service is having trouble right now (HTTP '.$status.'). Try again later.',
            default => 'The AI service answered with an error (HTTP '.$status.').',
        };
    }

    private function key(): ?string
    {
        $key = config('services.gemini.key');

        return is_string($key) && $key !== '' ? $key : null;
    }

    private function model(): string
    {
        $model = config('services.gemini.model');

        return is_string($model) && $model !== '' ? $model : 'gemini-3.1-flash-lite';
    }
}
