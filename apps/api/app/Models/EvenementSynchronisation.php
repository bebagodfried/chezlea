<?php

declare(strict_types=1);

namespace App\Models;

class EvenementSynchronisation extends DurableRecord
{
    protected $table = 'evenements_synchronisation';

    protected $primaryKey = 'id';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'payload'                => 'array',
            'tentatives'             => 'integer',
            'prochaine_tentative_le' => 'datetime',
            'confirme_le'            => 'datetime',
        ];
    }
}
