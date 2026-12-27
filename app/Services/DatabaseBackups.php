<?php

namespace App\Services;

use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use RuntimeException;

class DatabaseBackups
{
    public const DAYS = 7;
    public const MAX_BYTES = 32 * 1024 * 1024;

    public function path(): string
    {
        return rtrim(config('backup.path'), '/\\');
    }

    public function archives(): array
    {
        $files = glob($this->path().'/instafeedback-*.ifb') ?: [];
        $names = array_filter(array_map('basename', $files), fn ($name) =>
            preg_match('/^instafeedback-\d{8}T\d{6}Z-[a-f0-9]{8}\.ifb$/D', $name)
            && is_file($this->path().'/'.$name) && ! is_link($this->path().'/'.$name));
        rsort($names, SORT_STRING);

        return $names;
    }

    public function status(): array
    {
        $names = $this->archives();
        $latest = $names ? Carbon::createFromTimestampUTC(filemtime($this->path().'/'.$names[0])) : null;

        return [
            'count' => count($names),
            'days' => self::DAYS,
            'latest' => $latest?->timezone('Asia/Kuala_Lumpur')->format('d M Y, H:i'),
            'state' => is_file($this->path().'/failed') ? 'failed' : (! $latest ? 'missing'
                : ($latest->lt(now()->subHours(26)) ? 'overdue' : 'current')),
        ];
    }

    private function cipher(): Encrypter
    {
        $key = base64_decode((string) config('backup.key'), true);
        if ($key === false || strlen($key) !== 32) {
            throw new RuntimeException('Invalid backup key.');
        }

        return new Encrypter($key, 'AES-256-CBC');
    }

    public function save(string $archive): string
    {
        if (! str_starts_with($archive, 'PGDMP') || strlen($archive) > self::MAX_BYTES) {
            throw new RuntimeException('Invalid or oversized PostgreSQL archive.');
        }
        $name = 'instafeedback-'.now('UTC')->format('Ymd\THis\Z').'-'.bin2hex(random_bytes(4)).'.ifb';
        $file = $this->path().'/'.$name;
        $encrypted = $this->cipher()->encryptString($archive);
        try {
            if (file_put_contents($file.'.part', $encrypted, LOCK_EX) !== strlen($encrypted)) {
                throw new RuntimeException('Incomplete backup.');
            }
            unset($encrypted);
            if ($this->cipher()->decryptString(File::get($file.'.part')) !== $archive) {
                throw new RuntimeException('Backup verification failed.');
            }
            rename($file.'.part', $file);
        } finally {
            if (is_file($file.'.part')) {
                unlink($file.'.part');
            }
        }

        return $name;
    }

    public function read(?string $name): string
    {
        $files = $this->archives();
        $name ??= $files[0] ?? null;
        if (! $name || ! in_array($name, $files, true)) {
            throw new RuntimeException('No matching backup.');
        }
        $file = $this->path().'/'.$name;
        if (filesize($file) > 2 * self::MAX_BYTES) {
            throw new RuntimeException('Oversized archive.');
        }
        $archive = $this->cipher()->decryptString(File::get($file));
        if (! str_starts_with($archive, 'PGDMP')) {
            throw new RuntimeException('Invalid archive.');
        }

        return $archive;
    }

    public function prune(string $keep): void
    {
        foreach ($this->archives() as $name) {
            $file = $this->path().'/'.$name;
            if ($name !== $keep && filemtime($file) < now()->subDays(self::DAYS)->timestamp) {
                unlink($file);
            }
        }
    }
}
