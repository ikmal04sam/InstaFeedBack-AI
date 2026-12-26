<?php

namespace App\Console\Commands;

use App\Services\RAGService;
use App\Services\ServerHealth;
use Illuminate\Console\Command;

class SiteHealth extends Command
{
    protected $signature = 'site:health';
    protected $description = 'Check the local origin, public site, tunnel, database and grading services';

    public function handle(ServerHealth $server, RAGService $rag): int
    {
        $s = $server->snapshot();
        $ai = $rag->status();
        $checks = [
            'Local website' => $s['local'], 'Public HTTPS from this PC' => $s['public'],
            'Tunnel' => $s['tunnel']['state'], 'PostgreSQL' => $s['database'], 'Worker process' => $s['worker'],
            'RAG API' => $ai['flask'], 'Ollama' => $ai['ollama'], 'LanguageTool' => $ai['language_tool'],
            'ChromaDB' => $ai['chroma'], 'Grader' => $ai['grader'], 'Embedding model' => $ai['embedding'],
        ];
        $this->table(['Service', 'Status'], collect($checks)->map(fn ($state, $label) => [$label, $state])->values()->all());
        $this->line('Tunnel connections: '.($s['tunnel']['connections'] ?? 'unknown'));
        foreach (['cpu', 'ram', 'disk'] as $key) {
            $this->line(strtoupper($key).' usage: '.($s[$key] === null ? 'unknown' : $s[$key].'%'));
        }

        return array_diff($checks, ['online', 'connected', 'running', 'installed']) ? self::FAILURE : self::SUCCESS;
    }
}
