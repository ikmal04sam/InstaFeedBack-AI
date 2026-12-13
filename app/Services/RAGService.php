<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class RagService
{
    public function analyzeEssay(string $essay): array
    {
        $response = Http::connectTimeout(10)
            ->timeout((int) config('services.rag.timeout'))
            ->acceptJson()
            ->withHeaders([
                'X-API-Key' => config('services.rag.key'),
            ])
            ->post(
                rtrim(config('services.rag.url'), '/')
                    . '/api/analyze',
                [
                    'essay' => $essay,
                ]
            );

        $response->throw();

        $result = $response->json();

        if (
            !is_array($result) ||
            !($result['success'] ?? false) ||
            !is_array($result['data'] ?? null)
        ) {
            throw new RuntimeException(
                'Invalid response from RAG API.'
            );
        }

        return $result['data'];
    }

    public function checkHealth(): bool
    {
        $response = Http::timeout(10)
            ->get(
                rtrim(config('services.rag.url'), '/')
                    . '/api/health'
            );

        return $response->successful();
    }

    public const RETRIEVAL_TIMEOUT = 30;

/** @return list<string> */
public function retrieveGuidance(string $essay): array
{
    $key = config('services.rag.key');

    if (! is_string($key) || $key === '') {
        return [];
    }

    $payload = Http::connectTimeout(3)
        ->timeout(self::RETRIEVAL_TIMEOUT)
        ->acceptJson()
        ->withHeaders(['X-API-Key' => $key])
        ->post(rtrim(config('services.rag.url'), '/').'/api/retrieve', [
            'essay' => $essay,
        ])
        ->throw()
        ->json();

    $passages = $payload['passages'] ?? null;

    if (($payload['success'] ?? null) !== true || ! is_array($passages)) {
        throw new RuntimeException('Invalid response from RAG retrieval API.');
    }

    $guidance = [];

    foreach (array_slice($passages, 0, 8) as $passage) {
        if (is_string($passage) && trim($passage) !== '') {
            $guidance[] = mb_substr(trim($passage), 0, 450);
        }
    }

    return $guidance;
}

}