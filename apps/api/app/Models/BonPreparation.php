<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BonPreparation extends DurableRecord
{
    protected $table = 'bons_preparation';

    protected function casts(): array
    {
        return ['numero' => 'integer', 'emise_le' => 'datetime', 'preparee_le' => 'datetime', 'prete_le' => 'datetime', 'servie_le' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class, 'bon_preparation_id');
    }

    public function impressions(): HasMany
    {
        return $this->hasMany(Impression::class, 'bon_preparation_id')->orderBy('id');
    }
}
