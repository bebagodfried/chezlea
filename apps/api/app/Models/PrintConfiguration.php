<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PrintConfiguration extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['printers' => 'array'];
    }

    public static function current(): self
    {
        return self::query()->findOrFail(1);
    }
}
