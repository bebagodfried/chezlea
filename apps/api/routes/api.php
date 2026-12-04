<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    include __DIR__ . '/_/info.php';
    include __DIR__ . '/_/auth.php';
    include __DIR__ . '/_/guest.php';
    include __DIR__ . '/_/admin.php';
    include __DIR__ . '/_/workspace.php';
});
