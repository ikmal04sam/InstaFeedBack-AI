<?php

use App\Http\Middleware\TunnelClient;
use App\Jobs\ReviewEssay;
use App\Models\ReviewRun;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

test('only the local production tunnel can supply a visitor address', function () {
    $this->app->instance('env', 'production');
    $ip = function ($remote, $header) {
        $request = Request::create('https://instafeedback.xyz/login', 'GET', [], [], [], [
            'REMOTE_ADDR' => $remote, 'HTTP_CF_CONNECTING_IP' => $header,
        ]);

        return (new TunnelClient)->handle($request, fn ($request) => $request->ip());
    };
    expect($ip('127.0.0.1', '203.0.113.8'))->toBe('203.0.113.8')
        ->and($ip('192.0.2.3', '203.0.113.8'))->toBe('192.0.2.3')
        ->and($ip('127.0.0.1', 'invalid'))->toBe('127.0.0.1');
});

test('guest limits are scoped to the visitor and action', function (string $path, int $limit) {
    for ($i = 0; $i < $limit; $i++) {
        $this->postJson($path)->assertUnprocessable();
    }
    $this->postJson($path)->assertTooManyRequests()->assertHeader('Retry-After');
    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.15'])->postJson($path)->assertUnprocessable();
})->with([['/register', 10], ['/login', 30], ['/forgot-password', 6]]);

test('one active review per writer allows replays but blocks another submission or retry', function () {
    Queue::fake();
    $user = User::factory()->create();
    $draft = ['background' => true, 'token' => Str::uuid()->toString(), 'content' => 'This is a sample essay written by a student.'];
    $failed = ReviewRun::create(['user_id' => $user->id, 'state' => 'failed', 'token' => Str::uuid()->toString(), 'draft' => $draft]);
    $this->actingAs($user)->post('/essays', $draft)->assertSessionHasNoErrors();
    $this->post('/essays', $draft)->assertSessionHasNoErrors();
    $draft['token'] = Str::uuid()->toString();
    $this->post('/essays', $draft)->assertSessionHasErrors('content');
    $this->post("/reviews/{$failed->id}/retry")->assertSessionHasErrors('retry');
    $this->actingAs(User::factory()->create())->post('/essays', $draft)->assertSessionHasNoErrors();
    Queue::assertPushed(ReviewEssay::class, 2);
    expect($failed->fresh()->state)->toBe('failed');
});

test('production retries stay queued even if immediate grading is requested', function () {
    Queue::fake();
    $this->app->instance('env', 'production');
    $user = User::factory()->create();
    $run = ReviewRun::create(['user_id' => $user->id, 'state' => 'failed', 'token' => Str::uuid()->toString(), 'draft' => []]);
    $token = Str::random(40);
    $this->actingAs($user)->withSession(['_token' => $token])
        ->post("/reviews/{$run->id}/retry", ['immediate' => true, '_token' => $token])->assertSessionHasNoErrors();
    expect($run->fresh()->state)->toBe('queued');
    Queue::assertPushed(ReviewEssay::class, 1);
});

test('hourly review limit survives minute resets and rejects binary drafts', function () {
    $this->actingAs(User::factory()->create());
    for ($i = 0; $i < 12; $i++) {
        $this->postJson('/essays', ['content' => str_repeat("bad\x01", 10)])->assertJsonValidationErrors('content');
        $this->travel(61)->seconds();
    }
    $this->postJson('/essays')->assertTooManyRequests();
    $this->travel(1)->hour();
    $this->postJson('/essays', ['file' => 'raw'])->assertJsonValidationErrors('file');
});

test('login restricts embedding and browser device permissions', function () {
    $this->get('/login')->assertOk()
        ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()')
        ->assertHeader('Content-Security-Policy', "base-uri 'self'; object-src 'none'; frame-ancestors 'self'; form-action 'self'");
});
