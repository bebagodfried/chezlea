<?php

declare(strict_types=1);

namespace App\Interfaces;

use App\Models\Setting;
use Illuminate\Support\Collection;

interface SettingRepositoryInterface
{
    public function all(): Collection;

    public function findByKey(string $key): ?Setting;

    public function update(Setting $setting, string $value): bool;
}
