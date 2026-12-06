<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use LogicException;

trait HasStableUuid
{
    use HasUuids;

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid();
    }

    public static function bootHasStableUuid(): void
    {
        static::updating(function (Model $model): void {
            if ($model->isDirty('uuid')) {
                throw new LogicException('L’identifiant durable ne peut pas être modifié.');
            }
        });
    }
}
