<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasImmutableLedger;

class Paiement extends DurableRecord
{
    use HasImmutableLedger;

    protected $table = 'paiements';

    public function remboursements(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(self::class, 'paiement_origine_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'montant'     => 'decimal:2',
            'encaisse_le' => 'datetime',
        ];
    }
}
