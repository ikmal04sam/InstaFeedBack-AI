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
}