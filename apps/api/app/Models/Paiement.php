<?php

declare(strict_types=1);

namespace App\Models;

class Paiement extends DurableRecord
{
    protected $table = 'paiements';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'montant'     => 'decimal:2',
            'encaisse_le' => 'datetime',
        ];
    }
}
