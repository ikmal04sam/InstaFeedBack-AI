<?php

use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\SessionKey;

test('authenticated writing pages request private caching and history encryption on localhost', function () {
    $user = User::factory()->create(['is_admin' => true]);
    foreach (['/dashboard', '/admin'] as $url) {
        $response = $this->actingAs($user)->get($url)->assertOk()->assertHeader('Referrer-Policy', 'same-origin')->assertHeader('X-Content-Type-Options', 'nosniff');
        expect($response->headers->get('Cache-Control'))->toContain('no-store', 'private');
        expect($response->viewData('page')['encryptHistory'])->toBeTrue();
    }
    $this->post('/logout')->assertSessionHas(SessionKey::ClearHistory->value, true);
});

test('invalid drafts and service failures do not flash private content into the session', function () {
    $this->actingAs(User::factory()->create());
    $input = ['title' => 'Sensitive title', 'content' => 'Short', 'task' => 'Personal question', 'rating_note' => 'Private note', 'question' => 'My question'];
    $this->post('/essays', $input)->assertSessionHasErrors('content');
    foreach (array_keys($input) as $key) {
        expect(session()->getOldInput($key))->toBeNull();
    }
    config(['services.rag.key' => 'testing']);
    Http::fake(['*' => Http::response([], 503)]);
    $input['content'] = 'This draft is long enough to submit for assessment and should stay in the editor.';
    $this->post('/essays', $input)->assertSessionHasErrors('content');
    expect(session()->getOldInput('content'))->toBeNull();
});

test('assessment limits apply per writer to submissions and retries together', function () {
    Queue::fake();
    $this->actingAs(User::factory()->create());
    $data = ['background' => true, 'content' => 'A full essay draft for a scheduled review by the writing tutor.'];
    for ($i = 0; $i < 6; $i++) {
        $this->post('/essays', $data + ['token' => (string) Str::uuid()])->assertSessionHasNoErrors();
        App\Models\ReviewRun::where('state', 'queued')->update(['state' => 'completed', 'draft' => null]);
    }
    $this->postJson('/essays', $data)->assertStatus(429)->assertHeader('Retry-After');
    $this->from('/dashboard')->post('/reviews/1/retry')->assertRedirect('/dashboard')->assertSessionHasErrors('retry');
    $this->actingAs(User::factory()->create())->post('/essays', $data + ['token' => (string) Str::uuid()])->assertRedirect();
    $this->assertDatabaseCount('review_runs',7);
});
