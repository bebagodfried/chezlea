<?php

declare(strict_types=1);

use App\Services\BackupArchive;
use App\Services\BackupService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->root = sys_get_temp_dir() . '/chezlea-backup-test-' . Str::uuid();
    File::ensureDirectoryExists($this->root, 0700);
    touch($this->root . '/source.sqlite');
    config(['database.connections.backup_fixture' => ['driver' => 'sqlite', 'database' => $this->root . '/source.sqlite', 'prefix' => '', 'foreign_key_constraints' => true], 'backups.connection' => 'backup_fixture', 'backups.directory' => $this->root . '/archives', 'backups.key' => 'base64:' . base64_encode(str_repeat('k', 32))]);
    $db = DB::connection('backup_fixture');
    $db->statement('CREATE TABLE articles (id INTEGER PRIMARY KEY, name TEXT, image TEXT)');
    $db->statement('CREATE TABLE orders (id INTEGER PRIMARY KEY, uuid TEXT, total INTEGER)');
    $db->table('articles')->insert(['id' => 1, 'name' => 'Canette été', 'image' => 'articles/Photo123.png']);
    $db->table('orders')->insert(['id' => 1, 'uuid' => (string) Str::uuid(), 'total' => 2500]);
    Storage::fake('local');
    Storage::disk('local')->put('articles/Photo123.png', 'photo-content');
    $this->backups = app(BackupService::class);
});

afterEach(function (): void {
    DB::purge('backup_fixture');
    File::deleteDirectory($this->root);
});

it('creates a private authenticated encrypted backup of a consistent database and referenced photos', function (): void {
    $archive = $this->backups->create();
    expect(file_get_contents($archive))->not->toContain('Canette', 'photo-content', 'SQLite format');
    $manifest = $this->backups->verify($archive);
    expect($manifest['database']['driver'])->toBe('sqlite')->and($manifest['database']['counts'])->toBe(['articles' => 1, 'orders' => 1])->and(array_keys($manifest['files']))->toBe(['database.sqlite', 'articles/Photo123.png']);
    expect(glob($this->root . '/archives/.work-*'))->toBe([]);
    expect(json_decode(file_get_contents($this->root . '/archives/status.json'), true)['ok'])->toBeTrue();
    if (PHP_OS_FAMILY !== 'Windows') {
        expect(fileperms($archive) & 0777)->toBe(0600);
    }
    $this->artisan('backup:verify', ['archive' => $archive])->assertSuccessful();
});

it('restores exact rows and photos into a new destination without touching the source', function (): void {
    $archive = $this->backups->create();
    DB::connection('backup_fixture')->table('orders')->insert(['id' => 2, 'uuid' => (string) Str::uuid(), 'total' => 900]);
    $destination = $this->root . '/recovery';
    $this->artisan('backup:restore', ['archive' => $archive, 'destination' => $destination])->assertSuccessful();
    $restored = new PDO('sqlite:' . $destination . '/database.sqlite');
    expect((int) $restored->query('SELECT COUNT(*) FROM orders')->fetchColumn())->toBe(1)->and((int) $restored->query('SELECT total FROM orders WHERE id=1')->fetchColumn())->toBe(2500)->and($restored->query('PRAGMA integrity_check')->fetchColumn())->toBe('ok');
    expect(file_get_contents($destination . '/articles/Photo123.png'))->toBe('photo-content')->and(DB::connection('backup_fixture')->table('orders')->count())->toBe(2);
    $this->artisan('backup:restore', ['archive' => $archive, 'destination' => $destination])->assertFailed();
    expect((int) $restored->query('SELECT COUNT(*) FROM orders')->fetchColumn())->toBe(1);
});

it('rejects wrong keys tampering truncation and appended data', function (string $damage): void {
    $archive = $this->backups->create();
    if ($damage === 'key') {
        config(['backups.key' => 'base64:' . base64_encode(str_repeat('x', 32))]);
    } else {
        $bytes = file_get_contents($archive);
        if ($damage === 'tamper') {
            $bytes[80] = chr(ord($bytes[80]) ^ 1);
        } elseif ($damage === 'truncate') {
            $bytes = substr($bytes, 0, -12);
        } else {
            $bytes .= 'extra';
        }
        file_put_contents($archive, $bytes);
    }
    expect(fn () => $this->backups->verify($archive))->toThrow(RuntimeException::class);
    $this->artisan('backup:restore', ['archive' => $archive, 'destination' => $this->root . '/recovery'])->assertFailed();
    expect(is_dir($this->root . '/recovery'))->toBeFalse()->and(glob($this->root . '/archives/.work-*'))->toBe([])->and(DB::connection('backup_fixture')->table('orders')->count())->toBe(1);
})->with(['key', 'tamper', 'truncate', 'append']);

it('preserves old backups on failure and prunes only owned expired files after success', function (): void {
    $old = $this->backups->create();
    touch($old, now()->subDays(31)->getTimestamp());
    $unrelated = $this->root . '/archives/my-important-file.clb';
    file_put_contents($unrelated, 'keep');
    touch($unrelated, now()->subDays(100)->getTimestamp());
    Storage::disk('local')->delete('articles/Photo123.png');
    $this->artisan('backup:create')->assertFailed();
    expect(is_file($old))->toBeTrue()->and(json_decode(file_get_contents($this->root . '/archives/status.json'), true)['ok'])->toBeFalse();
    Storage::disk('local')->put('articles/Photo123.png', 'photo-content');
    $new = $this->backups->create();
    expect(is_file($old))->toBeFalse()->and(is_file($new))->toBeTrue()->and(file_get_contents($unrelated))->toBe('keep');
});

it('rejects escaping photo paths and missing encryption keys', function (): void {
    DB::connection('backup_fixture')->table('articles')->update(['image' => '../.env']);
    $this->artisan('backup:create')->assertFailed();
    expect(glob($this->root . '/archives/*.clb'))->toBe([]);
    DB::connection('backup_fixture')->table('articles')->update(['image' => null]);
    config(['backups.key' => null]);
    $this->artisan('backup:create')->assertFailed();
    expect(glob($this->root . '/archives/*.clb'))->toBe([])->and(glob($this->root . '/archives/.work-*'))->toBe([]);
});

it('rejects concurrent backups and restore attempts', function (): void {
    File::ensureDirectoryExists($this->root . '/archives', 0700);
    $lock = fopen($this->root . '/archives/.lock', 'c');
    flock($lock, LOCK_EX);
    try {
        $this->artisan('backup:create')->assertFailed();
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
    $this->artisan('backup:create')->assertSuccessful();
});

it('rejects path traversal entries even in an authenticated archive', function (): void {
    $zip = new ZipArchive;
    $zip->open($this->root . '/bad.zip', ZipArchive::CREATE);
    $zip->addFromString('manifest.json', json_encode(['version' => 1, 'created_at' => now()->toIso8601String(), 'database' => ['driver' => 'sqlite', 'counts' => []], 'files' => ['../escape' => ['size' => 4, 'sha256' => hash('sha256', 'evil')]]]));
    $zip->addFromString('../escape', 'evil');
    $zip->close();
    app(BackupArchive::class)->encrypt($this->root . '/bad.zip', $this->root . '/bad.clb');
    $this->artisan('backup:verify', ['archive' => $this->root . '/bad.clb'])->assertFailed();
    expect(file_exists($this->root . '/escape'))->toBeFalse();
});

it('restores photos spanning several encrypted frames byte for byte', function (): void {
    $photo = random_bytes(200000);
    Storage::disk('local')->put('articles/Photo123.png', $photo);
    $archive = $this->backups->create();
    expect(filesize($archive))->toBeGreaterThan(131072);
    $this->backups->restore($archive, $this->root . '/large-recovery', null);
    expect(hash_file('sha256', $this->root . '/large-recovery/articles/Photo123.png'))->toBe(hash('sha256', $photo));
});

it('rejects symlinked photos outside storage', function (): void {
    file_put_contents($this->root . '/private.txt', 'private');
    Storage::disk('local')->delete('articles/Photo123.png');
    symlink($this->root . '/private.txt', Storage::disk('local')->path('articles/Photo123.png'));
    $this->artisan('backup:create')->assertFailed();
    expect(glob($this->root . '/archives/*.clb'))->toBe([]);
});

it('rejects an authenticated archive with an incorrect file fingerprint', function (): void {
    $zip = new ZipArchive;
    $zip->open($this->root . '/bad-hash.zip', ZipArchive::CREATE);
    $zip->addFromString('manifest.json', json_encode(['version' => 1, 'created_at' => now()->toIso8601String(), 'database' => ['driver' => 'sqlite', 'counts' => []], 'files' => ['database.sqlite' => ['size' => 4, 'sha256' => hash('sha256', 'good')]]]));
    $zip->addFromString('database.sqlite', 'evil');
    $zip->close();
    app(BackupArchive::class)->encrypt($this->root . '/bad-hash.zip', $this->root . '/bad-hash.clb');
    $this->artisan('backup:verify', ['archive' => $this->root . '/bad-hash.clb'])->assertFailed();
    expect(glob($this->root . '/archives/.work-*'))->toBe([]);
});

it('backs up and restores PostgreSQL into a separate database with matching rows and photos', function (): void {
    $suffix        = str_replace('-', '', (string) Str::uuid());
    $source        = 'chezlea_backup_test_' . $suffix;
    $target        = 'chezlea_restore_test_' . $suffix;
    $configuration = [...config('database.connections.pgsql'), 'url' => null, 'database' => 'postgres'];
    config(['database.connections.backup_maintenance' => $configuration]);
    $maintenance = DB::connection('backup_maintenance');
    $maintenance->statement('CREATE DATABASE "' . $source . '" TEMPLATE template0');
    try {
        config(['database.connections.backup_postgres_fixture' => [...$configuration, 'database' => $source], 'backups.connection' => 'backup_postgres_fixture']);
        $db = DB::connection('backup_postgres_fixture');
        $db->statement('CREATE TABLE articles (id BIGINT PRIMARY KEY, name TEXT, image TEXT)');
        $db->statement('CREATE TABLE orders (id BIGINT PRIMARY KEY, total INTEGER)');
        $db->table('articles')->insert(['id' => 1, 'name' => 'Canette été', 'image' => 'articles/Photo123.png']);
        $db->table('orders')->insert(['id' => 1, 'total' => 2500]);
        $archive = $this->backups->create();
        $db->table('orders')->insert(['id' => 2, 'total' => 900]);
        $manifest = $this->backups->restore($archive, $this->root . '/postgres-recovery', $target);
        config(['database.connections.backup_postgres_recovered' => [...$configuration, 'database' => $target]]);
        $recovered = DB::connection('backup_postgres_recovered');
        expect($manifest['database'])->toBe(['driver' => 'pgsql', 'counts' => ['articles' => 1, 'orders' => 1]])
            ->and($recovered->table('orders')->count())->toBe(1)
            ->and($recovered->table('orders')->value('total'))->toBe(2500)
            ->and($recovered->table('articles')->value('name'))->toBe('Canette été')
            ->and(file_get_contents($this->root . '/postgres-recovery/articles/Photo123.png'))->toBe('photo-content')
            ->and($db->table('orders')->count())->toBe(2);
        expect(fn () => $this->backups->restore($archive, $this->root . '/refused-recovery', $target))->toThrow(RuntimeException::class, 'existe déjà');
        expect(fn () => $this->backups->restore($archive, $this->root . '/invalid-recovery', $source))->toThrow(RuntimeException::class, 'chezlea_restore_');
        expect($db->table('orders')->count())->toBe(2)->and($recovered->table('orders')->count())->toBe(1);
    } finally {
        DB::purge('backup_postgres_fixture');
        DB::purge('backup_postgres_recovered');
        $maintenance->statement('DROP DATABASE IF EXISTS "' . $target . '" WITH (FORCE)');
        $maintenance->statement('DROP DATABASE IF EXISTS "' . $source . '" WITH (FORCE)');
        DB::purge('backup_maintenance');
    }
})->skip(getenv('BACKUP_POSTGRES_TEST') !== '1', 'Requires an explicitly enabled PostgreSQL test server and PostgreSQL client tools.');
