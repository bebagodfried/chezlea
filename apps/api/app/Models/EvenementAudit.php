<?php

declare(strict_types=1);

namespace App\Models;

class EvenementAudit extends DurableRecord
{
    protected $table = 'evenements_audit';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'avant'      => 'array',
            'apres'      => 'array',
            'survenu_le' => 'datetime',
        ];
    }
}
