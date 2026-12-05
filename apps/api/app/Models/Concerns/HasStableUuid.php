<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use LogicException;

trait HasStableUuid
{
    public static function bootHasStableUuid(): void
    {
        static::creating(function (Model $model): void {
            if (empty($model->getAttribute('uuid'))) {
                $model->setAttribute('uuid', (string) Str::uuid());
            }
        });
        static::updating(function (Model $model): void {
            if ($model->isDirty('uuid')) {
                throw new LogicException('L’identifiant durable ne peut pas être modifié.');
            }
        });
    }
}
