<?php

declare(strict_types=1);

namespace App\Interfaces;

use Illuminate\Support\Collection;

interface SettingsServiceInterface
{
    public function all(): Collection;

    public function applyToConfig(): void;

    public function flush(): void;
}
