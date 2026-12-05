<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasImmutableLedger;

class Remboursement extends DurableRecord
{
    use HasImmutableLedger;

    protected $table = 'remboursements';

    protected function casts(): array
    {
        return ['montant' => 'decimal:2', 'encaisse_le' => 'datetime'];
    }
}
