<?php

declare(strict_types=1);

namespace App\Models;

class SessionCaisse extends DurableRecord
{
    protected $table = 'sessions_caisse';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'date_operationnelle' => 'date',
            'ouverte_le'          => 'datetime',
            'cloturee_le'         => 'datetime',
            'fond_initial'        => 'decimal:2',
            'montant_compte'      => 'decimal:2',
            'bilan_cloture'       => 'array',
            'montant_attendu'     => 'decimal:2',
            'ecart'               => 'decimal:2',
        ];
    }
}
