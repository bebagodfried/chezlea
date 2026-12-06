<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PDO;
use RuntimeException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

class BackupDatabase
{
    private const TABLES = ['users', 'famillies', 'tables', 'articles', 'orders', 'order_items', 'paiements', 'sessions_caisse', 'encaissements', 'mouvements_stock', 'evenements_audit', 'evenements_synchronisation', 'annulations', 'remboursements', 'decaissements', 'bons_preparation', 'sync_sources', 'sync_received_events', 'sync_objects'];

    /** @param callable(string, array<string, mixed>, array<int, string>): array<string, mixed> $capture
     * @return array<string, mixed>
     */
    public function snapshot(string $directory, callable $capture): array
    {
        $connection = $this->connection();
        $driver     = $connection->getDriverName();
        if ($connection->transactionLevel() !== 0) {
            throw new RuntimeException('La sauvegarde doit être exécutée hors transaction métier.');
        }
        if ($driver === 'sqlite') {
            $path = $directory . '/database.sqlite';
            $connection->statement('VACUUM INTO ?', [$path]);
            chmod($path, 0600);
            $snapshot = new PDO('sqlite:' . $path);
            if ($snapshot->query('PRAGMA integrity_check')->fetchColumn() !== 'ok') {
                throw new RuntimeException('Le cliché SQLite est incohérent.');
            }
            $tables = $snapshot->query("SELECT name FROM sqlite_master WHERE type = 'table'")->fetchAll(PDO::FETCH_COLUMN);
            $counts = [];
            foreach (self::TABLES as $table) {
                if (in_array($table, $tables, true)) {
                    $counts[$table] = (int) $snapshot->query('SELECT COUNT(*) FROM "' . $table . '"')->fetchColumn();
                }
            }
            $photos   = in_array('articles', $tables, true) ? $snapshot->query('SELECT DISTINCT image FROM articles WHERE image IS NOT NULL')->fetchAll(PDO::FETCH_COLUMN) : [];
            $snapshot = null;

            return $capture($path, ['driver' => 'sqlite', 'counts' => $counts], $photos);
        }
        if ($driver !== 'pgsql') {
            throw new RuntimeException('Seules les bases PostgreSQL et SQLite sont prises en charge.');
        }

        return $connection->transaction(function () use ($connection, $directory, $capture): array {
            $connection->statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ READ ONLY');
            $snapshot = $connection->selectOne('SELECT pg_export_snapshot() AS snapshot')->snapshot;
            $path     = $directory . '/database.dump';
            $this->process([(string) config('backups.pg_dump'), '--format=custom', '--no-owner', '--no-privileges', '--lock-wait-timeout=10000', '--snapshot=' . $snapshot, '--file=' . $path], $connection->getConfig());
            chmod($path, 0600);
            $counts = $this->counts($connection);
            $photos = $connection->getSchemaBuilder()->hasTable('articles') ? $connection->table('articles')->whereNotNull('image')->distinct()->pluck('image')->all() : [];

            return $capture($path, ['driver' => 'pgsql', 'counts' => $counts], $photos);
        });
    }

    /** @param array<string, mixed> $manifest */
    public function restore(string $directory, array $manifest, ?string $database): void
    {
        if ($manifest['database']['driver'] === 'sqlite') {
            $snapshot = new PDO('sqlite:' . $directory . '/database.sqlite');
            if ($snapshot->query('PRAGMA integrity_check')->fetchColumn() !== 'ok') {
                throw new RuntimeException('La base SQLite restaurée est incohérente.');
            }
            foreach ($manifest['database']['counts'] as $table => $expected) {
                if (! in_array($table, self::TABLES, true) || (int) $snapshot->query('SELECT COUNT(*) FROM "' . $table . '"')->fetchColumn() !== $expected) {
                    throw new RuntimeException('Les totaux de la base restaurée diffèrent du manifeste.');
                }
            }

            return;
        }
        $connection = $this->connection();
        if ($connection->getDriverName() !== 'pgsql' || ! is_string($database) || ! preg_match('/\Achezlea_restore_[a-z0-9_]{1,45}\z/', $database) || $database === $connection->getDatabaseName()) {
            throw new RuntimeException('Une nouvelle base PostgreSQL nommée chezlea_restore_... est requise.');
        }
        if ($connection->selectOne('SELECT 1 AS present FROM pg_database WHERE datname = ?', [$database]) !== null) {
            throw new RuntimeException('La base de restauration existe déjà : aucun écrasement autorisé.');
        }
        $this->process([(string) config('backups.pg_restore'), '--version'], $connection->getConfig());
        $connection->statement('CREATE DATABASE "' . $database . '" TEMPLATE template0');
        $configuration = [...$connection->getConfig(), 'database' => $database, 'url' => null];
        $name          = 'backup_restore_' . Str::lower(Str::random(12));
        try {
            $this->process([(string) config('backups.pg_restore'), '--dbname=' . $database, '--exit-on-error', '--single-transaction', '--no-owner', '--no-privileges', $directory . '/database.dump'], $configuration);
            config(['database.connections.' . $name => $configuration]);
            if ($this->counts(DB::connection($name)) !== $manifest['database']['counts']) {
                throw new RuntimeException('Les totaux de la base restaurée diffèrent du manifeste.');
            }
        } finally {
            DB::purge($name);
        }
    }

    public function connection(): Connection
    {
        return DB::connection(config('backups.connection'));
    }

    /** @return array<string, int> */
    private function counts(Connection $connection): array
    {
        $counts = [];
        foreach (self::TABLES as $table) {
            if ($connection->getSchemaBuilder()->hasTable($table)) {
                $counts[$table] = $connection->table($table)->count();
            }
        }

        return $counts;
    }

    /** @param array<int, string> $arguments
     * @param array<string, mixed> $configuration
     */
    private function process(array $arguments, array $configuration): void
    {
        $environment = ['PGHOST' => (string) $configuration['host'], 'PGPORT' => (string) $configuration['port'], 'PGDATABASE' => (string) $configuration['database'], 'PGUSER' => (string) $configuration['username'], 'PGPASSWORD' => (string) ($configuration['password'] ?? ''), 'PGSSLMODE' => (string) ($configuration['sslmode'] ?? 'prefer'), 'PGCONNECT_TIMEOUT' => '15'];
        $process     = new Process($arguments, env: $environment, timeout: (int) config('backups.timeout'));
        try {
            $process->run();
        } catch (ProcessTimedOutException) {
            throw new RuntimeException('Délai de sauvegarde/restauration PostgreSQL dépassé.');
        }
        if (! $process->isSuccessful()) {
            throw new RuntimeException('Échec de l’outil PostgreSQL. Vérifiez le client, sa version et les droits de connexion.');
        }
    }
}
