<?php

declare(strict_types=1);

namespace App\Models;

class MouvementStock extends DurableRecord
{
    protected $table = 'mouvements_stock';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'quantite'    => 'decimal:3',
            'stock_avant' => 'decimal:3',
            'stock_apres' => 'decimal:3',
            'survenu_le'  => 'datetime',
        ];
    }
}
