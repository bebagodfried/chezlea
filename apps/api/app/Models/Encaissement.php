<?php

declare(strict_types=1);

namespace App\Models;

class Encaissement extends DurableRecord
{
    protected $table = 'encaissements';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'montant'     => 'decimal:2',
            'remise'      => 'decimal:2',
            'order_ids'   => 'array',
            'details'     => 'array',
            'encaisse_le' => 'datetime',
        ];
    }
}
