<?php

use App\Models\User;
use App\Services\DatabaseBackups;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->backupFolder = storage_path('framework/testing/backup-'.bin2hex(random_bytes(8)));
    File::ensureDirectoryExists($this->backupFolder);
    config(['backup.path' => $this->backupFolder, 'backup.key' => base64_encode(random_bytes(32))]);
});

afterEach(function () {
    File::deleteDirectory($this->backupFolder);
});

test('backup encryption preserves binary data and rejects corruption and unrelated paths', function () {
    $store = app(DatabaseBackups::class);
    $data = "PGDMP\x00\xff Confidential student content.";
    $file = $store->save($data);
    $path = $store->path().'/'.$file;
    expect(file_get_contents($path))->not->toContain('Confidential')
        ->and($store->read(null))->toBe($data);
    expect(fn () => $store->read('../'.$file))->toThrow(RuntimeException::class);
    $key = config('backup.key');
    config(['backup.key' => base64_encode(random_bytes(32))]);
    expect(fn () => $store->read($file))->toThrow(DecryptException::class);
    config(['backup.key' => $key]);
    file_put_contents($path, 'corrupted');
    expect(fn () => $store->read(null))->toThrow(DecryptException::class);
});

test('retention removes only old named archives after a successful backup', function () {
    $store = app(DatabaseBackups::class);
    expect($store->status()['state'])->toBe('missing');
    $old = $store->save('PGDMPfirst');
    touch($store->path().'/'.$old, now()->subDays(8)->timestamp);
    touch($store->path().'/other.ifb', now()->subDays(8)->timestamp);
    clearstatcache();
    expect($store->status()['state'])->toBe('overdue');
    expect(fn () => $store->save('partial'))->toThrow(RuntimeException::class);
    expect($store->read($old))->toBe('PGDMPfirst');
    $new = $store->save('PGDMPsecond');
    $store->prune($new);
    expect($store->archives())->toBe([$new])
        ->and(is_file($store->path().'/other.ifb'))->toBeTrue()
        ->and($store->status()['state'])->toBe('current');
    touch($store->path().'/failed');
    expect($store->status()['state'])->toBe('failed');
});

test('only administrators see backup metadata and never the path or the key', function () {
    $store = app(DatabaseBackups::class);
    $name = $store->save('PGDMPtest');
    $this->actingAs(User::factory()->create())->get('/admin')->assertForbidden();
    $this->actingAs(User::factory()->create(['is_admin' => true]))->get('/admin')
        ->assertInertia(fn (Assert $page) => $page->where('backup.count', 1)->where('backup.state', 'current'))
        ->assertDontSee($name)->assertDontSee(config('backup.key'))->assertDontSee($store->path());
});
