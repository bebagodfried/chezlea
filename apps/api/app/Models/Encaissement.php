<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasImmutableLedger;

class Encaissement extends DurableRecord
{
    use HasImmutableLedger;

    protected $table = 'encaissements';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'montant_recu'   => 'decimal:2',
            'monnaie_rendue' => 'decimal:2',
            'montant'        => 'decimal:2',
            'remise'         => 'decimal:2',
            'order_ids'      => 'array',
            'details'        => 'array',
            'encaisse_le'    => 'datetime',
        ];
    }
}
