<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\OrderStatus;
use App\Models\Concerns\HasStableUuid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Table extends Model
{
    use HasFactory;
    use HasStableUuid;

    protected $fillable = [
        'label',
        'description',
        'active',
    ];

    protected $attributes = ['active' => true];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function openOrders(): HasMany
    {
        return $this->hasMany(Order::class)->where('status', OrderStatus::Pending->value);
    }

    public function scopeWithOpenOrdersCount(Builder $query): Builder
    {
        return $query->withCount([
            'orders as open_orders_count' => fn (Builder $query): Builder => $query->where('status', OrderStatus::Pending->value),
        ]);
    }
}
