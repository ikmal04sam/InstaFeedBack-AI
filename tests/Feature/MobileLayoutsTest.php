<?php

use App\Models\User;
use Illuminate\Support\Facades\File;

test('phone layouts render for an authenticated student with a long title', function () {
    $user = User::factory()->create(['name' => 'Sample Student', 'email' => 'sample@example.invalid']);
    $essay = $user->essays()->create([
        'title' => 'A student perspective on independent reading and public libraries',
        'content' => str_repeat("Public libraries give us a quiet place to read after school. ", 6),
        'word_count' => 66, 'sentence_count' => 6, 'score' => 26, 'score_max' => 40, 'level' => 'Average',
        'analysis' => ['rubric' => ['name' => 'Sample', 'components' => []], 'grammar' => ['issues' => []]],
        'feedback' => ['The main idea is clear.'], 'suggestions' => ['Include an example.'],
    ]);
    $this->actingAs($user);
    foreach (['dashboard' => '/dashboard', 'editor' => '/dashboard?section=essay-review',
        'report' => '/dashboard?section=essay-review&essay='.$essay->id, 'uat' => '/uat'] as $name => $path) {
        \Tighten\Ziggy\BladeRouteGenerator::$generated = false;
        $response = $this->get($path)->assertOk();
        if (getenv('MOBILE_PREVIEW') === '1') {
            $dir = storage_path('framework/testing/mobile');
            File::ensureDirectoryExists($dir);
            $html = str_replace(['https://instafeedback.xyz', 'http://localhost:8000', 'http://localhost'], 'http://127.0.0.1:8964', $response->getContent());
            $html = preg_replace('~<link[^>]*fonts.bunny.net[^>]*>~', '', $html);
            File::put($dir.'/'.$name.'.html', $html);
        }
    }
});
