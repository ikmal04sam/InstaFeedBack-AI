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
        ], (int) config('services.rag.timeout', 300));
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
