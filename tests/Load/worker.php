<?php

// CLI helper for run.py. Every application query uses a disposable local database.
use App\Models\Essay;
use App\Models\ReviewRun;
use App\Models\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
[$script, $mode, $target, $arg] = $argv;
$db = DB::connection('pgsql')->getConfig();
if (! preg_match('/^if_load_[a-f0-9]{24}$/D', $target) || $db['database'] === $target
    || ! in_array($db['host'], ['localhost', '127.0.0.1'], true)) {
    exit(2);
}
unset($db['name'], $db['url']);
if ($mode === 'create' || $mode === 'drop') {
    $admin = DB::build(array_replace($db, ['database' => 'postgres']));
    if ($mode === 'create') {
        $admin->statement("CREATE DATABASE $target TEMPLATE template0");
    } else {
        $admin->statement("DROP DATABASE $target");
    }
    exit;
}

config([
    'database.default' => 'pgsql', 'database.connections.pgsql' => array_replace($db, ['database' => $target]),
    'queue.default' => 'database', 'queue.connections.database.connection' => 'pgsql',
    'queue.connections.database.queue' => 'default', 'cache.default' => 'array',
    'session.driver' => 'array', 'mail.default' => 'array', 'logging.default' => 'null',
]);
DB::purge('pgsql');
if (DB::selectOne('select current_database() as db')->db !== $target) {
    exit(3);
}
if ($mode === 'setup') {
    if (Artisan::call('migrate', ['--force' => true]) !== 0) {
        exit(4);
    }
    $password = password_hash(Str::random(38), PASSWORD_BCRYPT);
    for ($i = 1; $i <= (int) $arg; $i++) {
        User::create(['name' => "Synthetic $i", 'email' => "writer$i@example.invalid", 'password' => $password]);
    }
    exit;
}

function submit(int $user, string $path, array $data): void
{
    global $app;
    session()->start();
    Auth::setUser(User::findOrFail($user));
    $request = Request::create('https://instafeedback.xyz'.$path, 'POST', $data + ['_token' => csrf_token()], [], [], [
        'HTTP_ACCEPT' => 'application/json', 'REMOTE_ADDR' => '192.0.2.1', 'HTTP_REFERER' => 'https://instafeedback.xyz/dashboard',
    ]);
    $kernel = $app->make(Kernel::class);
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);
    if (! $response->isRedirect()) {
        fwrite(STDERR, 'Submission HTTP '.$response->getStatusCode());
        exit(5);
    }
}

if (in_array($mode, ['submit', 'duplicate'], true)) {
    $id = (int) $arg;
    $content = $id % 2 === 1
        ? 'Online classes help students save time because they can study at home. For example, I use the hour I normally spend on the bus to prepare for lessons. However, sharing one computer with my sister makes it difficult to attend every class. Schools could provide a quiet space for students who need it.'
        : 'Every Saturday, my friends and I visit the community garden. We grow vegetables and give some to our neighbours. At first our plants died because we forgot to water them. We made a weekly schedule and now everyone has a job. This project taught me that teamwork is more important than special equipment.';
    $token = $mode === 'duplicate' ? '00000000-0000-4000-8000-000000000001' : (string) Str::uuid();
    echo "ready\n";
    fflush(STDOUT);
    if (trim((string) fgets(STDIN)) !== 'go') {
        exit(6);
    }
    $start = microtime(true);
    submit($id, '/essays', ['token' => $token, 'background' => true, 'title' => "Synthetic $id", 'content' => $content]);
    $end = microtime(true);
    $run = ReviewRun::where('token', $token)->sole();
    echo json_encode(['writer' => $id, 'run' => $run->id, 'start' => $start, 'end' => $end]);
    exit;
}
if ($mode === 'retry') {
    $run = ReviewRun::where('state', 'failed')->sole();
    submit($run->user_id, '/reviews/'.$run->id.'/retry', []);
    exit;
}
if ($mode !== 'work' || ! in_array($arg, ['real', 'fixture', 'fault'], true)) {
    exit(7);
}
if ($arg !== 'real') {
    Http::preventStrayRequests();
    $fixture = json_decode(file_get_contents(__DIR__.'/../Fixtures/ollama-feedback.json'), true);
    Http::fake([
        '*/api/grammar' => Http::response(['matches' => []]),
        '*/api/assess' => fn () => $arg === 'fault' ? Http::response([], 503) : Http::response(['done' => true, 'rag_used' => true,
            'message' => ['content' => json_encode($fixture)]]),
    ]);
}
$queue = Queue::connection('database');
$observations = [];
Illuminate\Support\Facades\Event::listen(Illuminate\Http\Client\Events\ResponseReceived::class,
    function ($event) use (&$observations) {
        if (str_ends_with($event->request->url(), '/api/assess')) {
            $observations[] = [
                'context' => $event->request->data()['options']['num_ctx'],
                'prompt_tokens' => $event->response->json('prompt_eval_count'),
                'output_tokens' => $event->response->json('eval_count'),
                'finish' => $event->response->json('done_reason'),
            ];
        }
    });
$expected = DB::table('jobs')->orderBy('id')->pluck('id')->all();
$rows = [];
foreach ($expected as $index => $jobId) {
    $job = $queue->pop('default');
    if (! $job || (int) $job->getJobId() !== $jobId) {
        exit(8);
    }
    $command = unserialize($job->payload()['data']['command'], ['allowed_classes' => [App\Jobs\ReviewEssay::class]]);
    $id = $command->runId;
    $start = microtime(true);
    $job->fire();
    $end = microtime(true);
    $run = ReviewRun::findOrFail($id);
    $owned = $run->state === 'completed' && $run->draft === null
        && Essay::where('user_id', $run->user_id)->where('title', 'Synthetic '.$run->user_id)->whereKey($run->essay_id)->exists();
    $rows[] = ['run' => $id, 'state' => $run->state, 'owned' => $owned, 'start' => $start, 'end' => $end];
    fwrite(STDERR, 'Job '.($index + 1).' '.$run->state.' '.round($end - $start, 2)." s\n");
}
echo json_encode(['jobs' => $rows, 'model_calls' => $observations, 'remaining' => DB::table('jobs')->count(), 'saved' => Essay::count(),
    'events' => DB::table('assessment_events')->pluck('outcome')]);
