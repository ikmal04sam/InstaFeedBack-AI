<?php

use App\Models\TutorTurn;
use App\Models\User;
use App\Services\AssessmentMetrics;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['services.rag.key' => 'testing', 'services.rag.url' => 'http://localhost:5001']);
    Http::preventStrayRequests();
});

function learningEssay(User $writer)
{
    return $writer->essays()->create(['title' => 'Transport', 'task' => 'Discuss buses.',
        'content' => 'A bus carry many people on the same route.', 'word_count' => 9, 'score' => 38, 'score_max' => 60, 'level' => 'Average',
        'analysis' => ['rubric' => ['name' => 'Test rubric', 'components' => []], 'grammar' => ['issues' => [
            ['rule_id' => 'SUBJECT_VERB_AGREEMENT', 'type' => 'grammar', 'message' => 'Check the verb.', 'text' => 'carry'],
        ]]], 'feedback' => ['Check agreement.'], 'suggestions' => ['Check your subjects.']]);
}

function tutorReply(string $answer, string $quote = 'A bus carry'): array
{
    return ['done' => true, 'rag_used' => true, 'references' => [['source' => '/private/grammar.pdf', 'chunk' => 0, 'excerpt' => 'Use matching verbs.']],
        'message' => ['content' => json_encode(compact('answer', 'quote'))]];
}

test('the tutor uses only the owned draft, its feedback and recent conversation', function () {
    $owner = User::factory()->create();
    $essay = learningEssay($owner);
    $other = learningEssay($owner);
    $url = route('tutor.ask', $essay);
    $report = '/dashboard?section=essay-review&essay='.$essay->id;
    $reply = 'The subject is singular, so use the verb carries.';
    Http::fake(['*/api/assess' => Http::sequence()->push(tutorReply('The subject,'))->push(tutorReply($reply))->push(tutorReply($reply, 'Invented text'))]);
    $this->actingAs($owner)->from($report)->post($url, ['question' => 'Why is this incorrect?'])->assertSessionHasNoErrors();
    $turn = TutorTurn::sole();
    expect($turn->answer)->toContain('A bus carry')->and($turn->sources[0]['source'])->toBe('grammar.pdf')
        ->and($turn->getRawOriginal('answer'))->not->toContain($reply);
    $this->get($report)->assertInertia(fn (Assert $page) => $page->has('selectedEssay.conversation', 1));
    $this->get('/dashboard?section=history&essay='.$other->id)->assertInertia(fn (Assert $page) => $page->has('selectedEssay.conversation', 0));
    $this->post($url, ['question' => 'Could you explain again?'])->assertSessionHasNoErrors();
    Http::assertSent(function ($request) use ($essay) {
        $context = json_decode($request['messages'][1]['content'], true);

        return $context['essay'] === $essay->content && $context['task'] === $essay->task && $context['rubric']['name'] === 'Test rubric'
            && $context['feedback'] === $essay->feedback && ($context['conversation'][0]['question'] ?? null) === 'Why is this incorrect?';
    });
    expect(TutorTurn::latest('id')->first()->answer)->not->toContain('Invented text');
    $this->actingAs(User::factory()->create())->post($url, ['question' => 'Tell me more'])->assertNotFound();
    $this->delete($url)->assertNotFound();
    $this->actingAs($owner)->delete($url)->assertRedirect();
    expect(TutorTurn::count())->toBe(0)->and($essay->fresh()->score)->toBe(38);
    Http::assertSentCount(3);
});

test('bad tutor answers are rejected and validation precedes inference', function () {
    $writer = User::factory()->create();
    $url = route('tutor.ask', learningEssay($writer));
    Http::fake(['*/api/assess' => Http::response(tutorReply('Fragment,'))]);
    $this->actingAs($writer)->post($url, ['question' => str_repeat('x', 601)])->assertSessionHasErrors('question');
    Http::assertNothingSent();
    $this->post($url, ['question' => 'Help me please.'])->assertSessionHasErrors('question');
    expect(TutorTurn::count())->toBe(0);
    Http::assertSentCount(2);
});

test('practice recommends recurring topics, grades on the server and isolates weekly results', function () {
    $writer = User::factory()->create();
    learningEssay($writer);
    learningEssay($writer);
    $this->actingAs($writer)->get('/dashboard')->assertInertia(fn (Assert $page) => $page
        ->where('insights.practice.personalised', true)->where('insights.practice.topic', 'Subject–verb agreement')
        ->where('insights.practice.id', 'agreement-1')->missing('insights.practice.answer'));
    $this->patch('/practice/goal', ['goal' => 0])->assertSessionHasErrors('goal');
    $this->patch('/practice/goal', ['goal' => 8])->assertSessionHasNoErrors();
    $this->post('/practice', ['id' => 'agreement-1', 'choice' => 'invalid'])->assertSessionHasErrors('choice');
    $this->post('/practice', ['id' => 'agreement-1', 'choice' => 'is', 'correct' => true])->assertSessionHasNoErrors();
    $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('insights.practice.goal', 8)
        ->where('insights.practice.feedback.correct', false)->where('insights.practice.feedback.answer', 'are')
        ->where('insights.practice.id', 'agreement-2')->where('insights.practice.completed', 1));
    $this->post('/practice', ['id' => 'agreement-2', 'choice' => 'submits'])->assertSessionHasNoErrors();
    $this->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('insights.practice.correct', 1));
    $this->travel(8)->days();
    $this->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('insights.practice.completed', 0)->where('insights.practice.total', 2));
    $this->actingAs(User::factory()->create())->get('/dashboard')->assertInertia(fn (Assert $p) => $p
        ->where('insights.practice.total', 0)->where('insights.practice.personalised', false));
});

test('assessment metrics use quadratic disagreements, sample deviations and unique exact grammar spans', function () {
    $metrics = app(AssessmentMetrics::class);
    $rows = collect([['id' => 'a', 'human_total' => 0, 'rag' => ['score' => 2, 'error' => 2]],
        ['id' => 'b', 'human_total' => 2, 'rag' => ['score' => 0, 'error' => -2]]]);
    $stats = $metrics->scores($rows, 'rag');
    expect($stats['quadratic_weighted_kappa'])->toEqual(-1)->and($stats['rmse'])->toEqual(2)
        ->and($stats['mean_within_case_sd'])->toBeNull();
    $rows->push(['id' => 'a', 'human_total' => 0, 'rag' => ['score' => 4, 'error' => 4]]);
    expect($metrics->scores($rows, 'rag')['mean_within_case_sd'])->toBe(sqrt(2));
    $span = ['offset' => 2, 'length' => 4];
    $counts = $metrics->spans([$span], [$span, $span, ['offset' => 9, 'length' => 2]]);
    $grammar = $metrics->grammar(collect([['id' => 'a', 'grammar' => $counts], ['id' => 'a', 'grammar' => $counts]]));
    expect($grammar['precision'])->toBe(0.5)->and($grammar['recall'])->toEqual(1)->and($grammar['f1'])->toEqual(2 / 3)
        ->and($grammar['cases'])->toBe(1);
});

test('benchmark repeats paired cases without counting the same grammar annotation twice', function () {
    $sample = json_decode(file_get_contents(base_path('tests/Fixtures/ollama-feedback.json')), true);
    $sample['rubric']['task_fulfilment'] = ['score' => 12, 'feedback' => 'Add another detail to support the example.'];
    Http::fake(['*/api/grammar' => Http::response(['matches' => []]), '*/api/assess' => fn ($r) => Http::response([
        'done' => true, 'rag_used' => ! $r['evaluation_without_guidance'], 'message' => ['content' => json_encode($sample)]])]);
    $cases = json_decode(file_get_contents(base_path('tests/Fixtures/writing-smoke.json')), true);
    $cases[0]['grammar'] = [['offset' => 15, 'length' => 5]];
    $file = tempnam(sys_get_temp_dir(), 'annotated');
    $output = $file.'.json';
    try {
        file_put_contents($file, json_encode($cases));
        $this->artisan('writing:evaluate', ['input' => $file, 'output' => $output, '--repeats' => 2])->assertSuccessful();
        $metrics = json_decode(file_get_contents($output), true)['summary'][60];
        expect($metrics['paired'])->toBe(2)->and($metrics['rag']['mean_within_case_sd'])->toEqual(0)
            ->and($metrics['grammar']['fn'])->toBe(1)->and($metrics['baseline']['quadratic_weighted_kappa'])->toBeNull();
    } finally {
        unlink($file);
        if (file_exists($output)) {
            unlink($output);
        }
    }
});

test('a writer cannot run two tutor questions at once', function () {
    $writer = User::factory()->create();
    $lock = Illuminate\Support\Facades\Cache::lock('tutor:'.$writer->id, 540);
    expect($lock->get())->toBeTrue();
    $this->actingAs($writer)->post(route('tutor.ask', learningEssay($writer)), [
        'question' => 'How can I improve this sentence?',
    ])->assertSessionHasErrors('question');
    Http::assertNothingSent();
    $lock->release();
});
