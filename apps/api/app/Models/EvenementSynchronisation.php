<?php

declare(strict_types=1);

namespace App\Models;

use LogicException;

class EvenementSynchronisation extends DurableRecord
{
    protected $table = 'evenements_synchronisation';

    protected $primaryKey = 'id';

    protected static function booted(): void
    {
        parent::booted();
        static::updating(function (self $event): void {
            if ($event->getRawOriginal('sequence') !== null && $event->isDirty(['sequence', 'type', 'objet_type', 'objet_uuid', 'payload'])) {
                throw new LogicException('Le contenu d’un événement ne peut pas être réécrit.');
            }
        });
    }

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
