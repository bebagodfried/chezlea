<?php

declare(strict_types=1);

return [
    'mode'                => env('SYNC_MODE', 'disabled'),
    'remote_url'          => env('SYNC_REMOTE_URL'),
    'receive_source_uuid' => env('SYNC_RECEIVE_SOURCE_UUID'),
    'key'                 => env('SYNC_SHARED_KEY'),
    'max_bytes'           => 1024 * 1024,
    'clock_skew_seconds'  => 300,
    'lock_store'          => 'file',
];
