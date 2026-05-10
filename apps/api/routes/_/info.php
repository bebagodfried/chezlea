<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\InfoController;
use Illuminate\Support\Facades\Route;

Route::get('/', InfoController::class);
