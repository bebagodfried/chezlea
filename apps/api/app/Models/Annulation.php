<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasImmutableLedger;

class Annulation extends DurableRecord
{
    use HasImmutableLedger;

    protected $table = 'annulations';

    protected function casts(): array
    {
        return ['brut' => 'decimal:2', 'remise' => 'decimal:2', 'montant' => 'decimal:2', 'details' => 'array', 'restituer_stock' => 'boolean', 'annule_le' => 'datetime'];
    }
}
