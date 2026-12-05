<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasImmutableLedger;

class Decaissement extends DurableRecord
{
    use HasImmutableLedger;

    protected $table = 'decaissements';

    protected function casts(): array
    {
        return ['montant' => 'decimal:2', 'survenu_le' => 'datetime'];
    }
}
