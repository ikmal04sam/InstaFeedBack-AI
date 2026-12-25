<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class RAGService
{
    public function checkGrammar(string $essay, string $language, int $timeout): Response
    {
        return $this->post('/api/grammar', [
            'text' => $essay,
            'language' => $language,
            'timeout' => $timeout,
        ], $timeout + 10);
    }

    public function assess(array $chatRequest, int $ollamaTimeout): Response
    {
        return $this->post('/api/assess', [
            ...$chatRequest,
            'timeout' => $ollamaTimeout,
        ], (int) config('services.rag.timeout', 410));
    }

    public function status(): array
    {
        $model = config('services.ollama.model');
        $state = ['flask' => 'unreachable', 'ollama' => 'unknown', 'language_tool' => 'unknown', 'chroma' => 'unknown',
            'model' => $model, 'grader' => 'unknown', 'embedding' => 'unknown', 'passages' => null, 'checked' => now('Asia/Kuala_Lumpur')->format('H:i:s')];
        if (! config('services.rag.key')) {
            $state['flask'] = 'unconfigured';

            return $state;
        }
        try {
            $response = Http::acceptJson()->connectTimeout(2)->timeout(9)
                ->withHeaders(['X-API-Key' => config('services.rag.key')])
                ->get(rtrim(config('services.rag.url'), '/').'/api/status');
        } catch (ConnectionException) {
            return $state;
        }
        if (! $response->successful() || $response->json('flask') !== 'online') {
            $state['flask'] = match ($response->status()) {
                401,403 => 'unauthorized',404 => 'update required',default => 'unavailable'
            };

            return $state;
        }
        $state['flask'] = 'online';
        foreach (['ollama', 'language_tool', 'chroma'] as $key) {
            if (in_array($response->json($key), ['online', 'offline', 'empty'], true)) {
                $state[$key] = $response->json($key);
            }
        }
        $models = $response->json('models');
        if ($state['ollama'] === 'online' && is_array($models)) {
            foreach (['grader' => $model, 'embedding' => $response->json('embedding')] as $key => $name) {
                if (is_string($name)) {
                    $state[$key] = in_array($name, $models, true) || in_array($name.':latest', $models, true) ? 'installed' : 'missing';
                }
            }
        }
        if (is_int($response->json('passages'))) {
            $state['passages'] = $response->json('passages');
        }

        return $state;
    }

    public function references(Response $response): array
    {
        $items = $response->json('references');
        if (! is_array($items)) {
            return [];
        }
        $references = [];
        foreach (array_slice($items, 0, 8) as $item) {
            if (! is_string($item['source'] ?? null) || ! is_string($item['excerpt'] ?? null)) {
                continue;
            }
            $references[] = [
                'source' => mb_substr(basename(str_replace('\\', '/', $item['source'])), 0, 120),
                'chunk' => is_int($item['chunk'] ?? null) ? $item['chunk'] : null,
                'excerpt' => mb_substr($item['excerpt'], 0, 180),
            ];
        }

        return $references;
    }

    private function post(string $path, array $payload, int $timeout): Response
    {
        $key = config('services.rag.key');
        if (! is_string($key) || $key === '') {
            throw new RuntimeException('The Flask assessment API key is missing. Configure RAG_API_KEY and try again.');
        }

        try {
            $response = Http::acceptJson()
                ->withHeaders(['X-API-Key' => $key])
                ->connectTimeout(5)
                ->timeout($timeout)
                ->post(rtrim(config('services.rag.url'), '/').$path, $payload);
        } catch (ConnectionException $exception) {
            throw new RuntimeException('Cannot reach the Flask assessment service or the request timed out. Start Flask and try again.', 0, $exception);
        }

        if (in_array($response->status(), [401, 403, 404], true)) {
            throw new RuntimeException('The Flask assessment endpoint is unavailable. Check the API key and restart Flask with the current code.');
        }

        return $response;
    }
}
