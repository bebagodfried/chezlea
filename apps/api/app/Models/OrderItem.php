<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasStableUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class OrderItem extends Model
{
    use HasFactory;
    use HasStableUuid;

    protected $fillable = [
        'bon_preparation_id',
        'designation',
        'commentaire',
        'order_id',
        'article_id',
        'quantity',
        'price',
        'status',
    ];

    protected static function booted(): void
    {
        static::updating(function (self $line): void {
            if ($line->isDirty(['order_id', 'article_id', 'quantity', 'price', 'designation', 'commentaire', 'bon_preparation_id'])) {
                throw new LogicException('Une ligne validée ne peut plus être réécrite.');
            }
        });
        static::deleting(function (): void {
            throw new LogicException('Une ligne validée doit être annulée et conservée dans l’historique.');
        });
    }

    protected function casts(): array
    {
        return [
            'annule_le' => 'datetime',
            'quantity'  => 'integer',
            'price'     => 'integer',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class);
    }
}
