<?php

namespace App\Console\Commands;

use App\Services\LanguageToolGrammarChecker;
use App\Services\RAGService;
use Illuminate\Console\Command;
use RuntimeException;

class CheckWriting extends Command
{
    protected $signature = 'writing:check';

    protected $description = 'Warm up assessment services and verify references using a synthetic sentence';

    public function handle(LanguageToolGrammarChecker $grammar, RAGService $rag): int
    {
        $sentence = 'The students are preparing their essays for the writing workshop.';
        try {
            $start = hrtime(true);
            $grammar->check($sentence);
            $this->info('Grammar service ready.');
            $probe = [
                'model' => config('services.ollama.model'),
                'options' => ['temperature' => 0, 'num_predict' => 48, 'num_ctx' => 16384],
                'format' => ['type' => 'object', 'properties' => ['ready' => ['type' => 'boolean']], 'required' => ['ready']],
                'messages' => [['role' => 'system', 'content' => 'This is a service check. Return a JSON object with ready set to true.'],
                    ['role' => 'user', 'content' => json_encode(['essay' => $sentence])]],
            ];
            for ($i = 0; $i < 2; $i++) {
                $response = $rag->assess($probe, (int) config('services.ollama.timeout', 300));
                $content = $response->json('message.content');
                $result = is_string($content) ? json_decode($content, true) : null;
                if (! $response->successful() || $response->json('done') !== true || $response->json('rag_used') !== true
                    || ($result['ready'] ?? false) !== true || ! $rag->references($response)) {
                    $this->error('Check Flask, retrieval and the configured Ollama model.');

                    return self::FAILURE;
                }
                $this->info('Retrieved '.count($rag->references($response)).' passages. '.($response->json('guidance_cache_hit') ? 'Cache hit.' : 'Fresh retrieval.'));
            }
            $this->info('Model ready in '.round((hrtime(true) - $start) / 1e9, 1).' seconds. No student submission was created.');

            return self::SUCCESS;
        } catch (RuntimeException $error) {
            $this->error($error->getMessage());

            return self::FAILURE;
        }
    }
}
