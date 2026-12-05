<?php

declare(strict_types=1);

namespace App\Models;

use LogicException;

class EvenementAudit extends DurableRecord
{
    protected $table = 'evenements_audit';

    public function actor(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }

    protected static function booted(): void
    {
        parent::booted();
        static::updating(function (): void {
            throw new LogicException('Le journal d’audit ne peut pas être réécrit.');
        });
        static::deleting(function (): void {
            throw new LogicException('Le journal d’audit ne peut pas être supprimé.');
        });
    }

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
