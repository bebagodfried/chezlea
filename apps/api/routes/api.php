<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    include_once __DIR__ . '/_/auth.php';
    include_once __DIR__ . '/_/guest.php';
    include_once __DIR__ . '/_/admin.php';
});
