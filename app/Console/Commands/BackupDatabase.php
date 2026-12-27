<?php

namespace App\Console\Commands;

use App\Services\DatabaseBackups;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Throwable;

class BackupDatabase extends Command
{
    protected $signature = 'backup:database {action=create : create, verify or restore} {--file= : Archive filename, defaults to latest}';
    protected $description = 'Save an encrypted dump, test recovery or recover into a new PostgreSQL database';

    public function handle(DatabaseBackups $store): int
    {
        $action = $this->argument('action');
        if (! in_array($action, ['create', 'verify', 'restore'], true)
            || ($action === 'create' && $this->option('file')) || config('database.default') !== 'pgsql') {
            $this->error('Choose create, verify or restore with PostgreSQL configured.');
            return self::FAILURE;
        }

        $dir = $store->path();
        File::ensureDirectoryExists($dir, 0700);
        $lock = fopen($dir.'/backup.lock', 'c');
        if (! flock($lock, LOCK_EX | LOCK_NB)) {
            $this->error('Another backup operation is in progress.');
            return self::FAILURE;
        }
        $step = 'reading the archive';
        try {
            $db = DB::connection('pgsql')->getConfig();
            unset($db['name']);
            if ($action === 'create') {
                $step = 'dumping PostgreSQL (check connection, tools and 32 MiB limit)';
                $dump = $this->runTool($db, 'pg_dump', ['--format=custom', '--exclude-table-data=public.sessions',
                    '--exclude-table-data=public.password_reset_tokens', '--exclude-table-data=public.cache',
                    '--exclude-table-data=public.cache_locks', '--dbname='.$db['database']]);
                $step = 'checking the PostgreSQL archive';
                // Render every archive entry into the null device. A listing only reads the header.
                $this->runTool($db, 'pg_restore', ['--file=-'], $dump);
                $step = 'encrypting and verifying the backup';
                $name = $store->save($dump);
                $this->info('Encrypted backup saved: '.$name);
                $step = 'removing expired backups';
                $store->prune($name);
                if (is_file($dir.'/failed')) {
                    unlink($dir.'/failed');
                }
            } else {
                $dump = $store->read($this->option('file'));
                $step = 'creating a separate recovery database';
                $admin = DB::build(array_replace($db, ['database' => 'postgres', 'url' => null]));
                $target = 'instafeedback_recovery_'.bin2hex(random_bytes(8));
                $admin->statement("CREATE DATABASE $target TEMPLATE template0");
                $this->line('Isolated database: '.$target);
                $keep = false;
                try {
                    $step = 'restoring PostgreSQL';
                    $this->runTool($db, 'pg_restore', ['--no-owner', '--no-privileges', '--single-transaction', '--dbname='.$target], $dump);
                    $step = 'checking restored application tables';
                    $check = DB::build(array_replace($db, ['database' => $target, 'url' => null]));
                    try {
                        foreach (['users', 'essays', 'review_runs', 'uat_responses', 'migrations'] as $table) {
                            $check->table($table)->count();
                        }
                    } finally {
                        $check->disconnect();
                    }
                    $keep = $action === 'restore';
                } finally {
                    if (! $keep) {
                        $step = 'removing the temporary database';
                        $admin->statement("DROP DATABASE $target");
                    }
                }
                $this->info($keep ? 'Recovery complete. Live configuration unchanged.' : 'Recovery verified. Temporary database removed.');
            }
            return self::SUCCESS;
        } catch (Throwable $e) {
            if ($action === 'create') {
                file_put_contents($dir.'/failed', gmdate('c'));
            }
            $this->error('Failed while '.$step.' ('.class_basename($e).' '.$e->getCode().').');
            return self::FAILURE;
        } finally {
            fclose($lock);
        }
    }

    // Pipe binary data directly. No SQL file or database password in command arguments.
    private function runTool(array $db, string $tool, array $args, ?string $input = null): string
    {
        $exe = rtrim(config('backup.bin'), '/\\').'/'.$tool.(PHP_OS_FAMILY === 'Windows' ? '.exe' : '');
        $null = ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'w'];
        $process = proc_open([$exe, '--no-password', ...$args], [
            0 => ['pipe', 'r'], 1 => $input === null ? ['pipe', 'w'] : $null, 2 => $null,
        ], $pipes, null, [
            'SystemRoot' => getenv('SystemRoot') ?: '', 'PATH' => getenv('PATH'),
            'PGHOST' => $db['host'], 'PGPORT' => (string) $db['port'], 'PGUSER' => $db['username'],
            'PGPASSWORD' => (string) $db['password'], 'PGCONNECT_TIMEOUT' => '10',
            'PGSSLMODE' => $db['sslmode'] ?? 'prefer',
        ], ['bypass_shell' => true, 'binary_pipes' => true]);
        if (! is_resource($process)) {
            throw new RuntimeException('PostgreSQL utility unavailable.');
        }
        $output = '';
        try {
            if ($input === null) {
                $output = stream_get_contents($pipes[1], DatabaseBackups::MAX_BYTES + 1);
                if ($output === false || strlen($output) > DatabaseBackups::MAX_BYTES) {
                    throw new RuntimeException('Archive exceeds the size limit.');
                }
            } elseif (fwrite($pipes[0], $input) !== strlen($input)) {
                throw new RuntimeException('Incomplete input.');
            }
        } finally {
            foreach ($pipes as $pipe) {
                fclose($pipe);
            }
            $exit = proc_close($process);
        }
        if ($exit !== 0) {
            throw new RuntimeException('PostgreSQL command failed.');
        }
        return $output;
    }
}
