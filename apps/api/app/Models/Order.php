<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\OrderStatus;
use App\Models\Concerns\HasStableUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class Order extends Model
{
    use HasFactory;
    use HasStableUuid;

    protected $fillable = [
        'uuid',
        'cle_idempotence',
        'empreinte_requete',
        'table_id',
        'server_id',
        'type',
        'status',
        'total',
        'commentaire',
        'date_validation',
    ];

    protected static function booted(): void
    {
        static::updating(function (self $order): void {
            $previous = OrderStatus::fromStored((string) $order->getRawOriginal('status'));
            $next     = OrderStatus::fromStored((string) $order->status);
            if (! $previous->canTransitionTo($next)) {
                throw new LogicException('Cette transition de commande est interdite.');
            }
            if ($previous !== OrderStatus::Pending && $order->isDirty(['total', 'remise', 'table_id', 'server_id', 'type', 'commentaire', 'date_validation'])) {
                throw new LogicException('Une commande terminée ne peut plus être modifiée.');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'total'           => 'integer',
            'remise'          => 'decimal:2',
            'date_validation' => 'datetime',
        ];
    }

    public function annulations(): HasMany
    {
        return $this->hasMany(Annulation::class);
    }

    public function remboursements(): HasMany
    {
        return $this->hasMany(Remboursement::class);
    }

    public function preparations(): HasMany
    {
        return $this->hasMany(BonPreparation::class)->orderBy('numero');
    }

    public function paiements(): HasMany
    {
        return $this->hasMany(Paiement::class);
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(User::class, 'server_id');
    }

    public function table(): BelongsTo
    {
        return $this->belongsTo(Table::class);
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }
}
