<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use LogicException;

trait HasImmutableLedger
{
    public static function bootHasImmutableLedger(): void
    {
        static::updating(function (): void {
            throw new LogicException('Une écriture financière ne peut pas être réécrite. Utilisez une opération de correction.');
        });
        static::deleting(function (): void {
            throw new LogicException('Une écriture financière doit rester dans l’historique.');
        });
    }
}
