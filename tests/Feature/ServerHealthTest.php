<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\ReviewRun;
use App\Models\User;
use App\Services\AdministrationReport;
use App\Services\ServerHealth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

beforeEach(function () {
    Http::preventStrayRequests();
});

test('server checks are deferred, administrator only and expose aggregate measurements', function () {
    Process::fake(['*' => Process::result(output: '{"cpu":12.5,"ram":61,"worker":"running","secret":"internal"}')]);
    Http::fake([
        '127.0.0.1:8787/up' => Http::response('Application up'),
        '127.0.0.1:20241/ready' => Http::response(['readyConnections' => 4, 'connectorId' => 'private-id']),
        'instafeedback.xyz/up' => Http::response('gateway', 502),
    ]);
    $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request()),
        'X-Inertia-Partial-Component' => 'administration', 'X-Inertia-Partial-Data' => 'server'];
    $this->actingAs(User::factory()->create())->get('/admin', $headers)->assertForbidden();
    $this->actingAs(User::factory()->create(['is_admin' => true]))->get('/admin')->assertOk();
    Http::assertNothingSent();
    Process::assertNothingRan();
    $this->get('/admin', $headers)->assertOk()->assertJsonPath('props.server.tunnel.connections', 4)
        ->assertJsonPath('props.server.local', 'online')->assertJsonPath('props.server.public', 'HTTP 502')
        ->assertJsonPath('props.server.worker', 'running')->assertJsonPath('props.server.cpu', 12.5)
        ->assertJsonPath('props.server.database', 'not configured')
        ->assertDontSee('private-id')->assertDontSee('internal');
});

test('a missing tunnel listener or resource counter is unknown rather than healthy', function () {
    Process::fake(['*' => Process::result(exitCode: 1)]);
    Http::fake(['127.0.0.1:20241/ready' => Http::failedConnection(),
        '127.0.0.1:8787/up' => Http::response('Application up'),
        'instafeedback.xyz/up' => Http::response('unexpected replacement')]);
    $snapshot = app(ServerHealth::class)->snapshot();
    expect($snapshot['public'])->toBe('unexpected page')
        ->and($snapshot['tunnel'])->toBe(['state' => 'unknown', 'connections' => null])
        ->and($snapshot['cpu'])->toBeNull()->and($snapshot['ram'])->toBeNull()
        ->and($snapshot['worker'])->toBe('unknown');
});

test('a disconnected connector and an inaccessible origin are reported separately', function () {
    Process::fake(['*' => Process::result(output: '{"cpu":200,"worker":"stopped"}')]);
    Http::fake(['127.0.0.1:20241/ready' => Http::response(['readyConnections' => 0], 503),
        '127.0.0.1:8787/up' => Http::failedConnection(),
        'instafeedback.xyz/up' => Http::response('Application up')]);
    $s = app(ServerHealth::class)->snapshot();
    expect($s['public'])->toBe('online')->and($s['local'])->toBe('unreachable')
        ->and($s['tunnel']['state'])->toBe('not ready')->and($s['worker'])->toBe('stopped')
        ->and($s['cpu'])->toBeNull();
});

test('interrupted assessments are not counted as active jobs', function () {
    $writer = User::factory()->create();
    foreach (['queued', 'checking', 'assessing', 'failed', 'completed'] as $state) {
        $run = ReviewRun::create(['state' => $state, 'user_id' => $writer->id, 'token' => (string) Str::uuid()]);
        if ($state === 'checking') {
            $run->forceFill(['updated_at' => now()->subMinutes(11)])->save();
        }
    }
    expect(app(AdministrationReport::class)->build(7)['queue'])
        ->toBe(['waiting' => 1, 'running' => 1, 'interrupted' => 1, 'failed' => 1]);
});
