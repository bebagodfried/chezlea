<?php

declare(strict_types=1);

namespace App\UseCases;

use Carbon\Carbon;

readonly class SessionResult
{
    public function __construct(
        public int $id,
        public string $name,
        public ?array $abilities,
        public ?Carbon $last_used_at,
        public Carbon $expires_at,
        public Carbon $created_at,
    ) {}
}
