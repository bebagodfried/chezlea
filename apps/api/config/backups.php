<?php

declare(strict_types=1);

return [
    'enabled'            => env('BACKUP_ENABLED', true),
    'directory'          => env('BACKUP_DIRECTORY', storage_path('app/backups')),
    'key'                => env('BACKUP_ENCRYPTION_KEY', env('APP_KEY')),
    'connection'         => env('BACKUP_DB_CONNECTION'),
    'daily_at'           => env('BACKUP_DAILY_AT', '03:00'),
    'retention_days'     => (int) env('BACKUP_RETENTION_DAYS', 30),
    'max_unpacked_bytes' => 20 * 1024 * 1024 * 1024,
    'pg_dump'            => env('BACKUP_PG_DUMP', 'pg_dump'),
    'pg_restore'         => env('BACKUP_PG_RESTORE', 'pg_restore'),
    'timeout'            => 1800,
];
