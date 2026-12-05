<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasStableUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Article extends Model
{
    use HasFactory;
    use HasStableUuid;

    protected $fillable = [
        'name',
        'price',
        'familly_id',
        'description',
        'image',
        'tag',
        'stock',
        'active',
        'unit',
        'stock_threshold',
    ];

    protected $attributes = ['active' => true, 'unit' => 'pièce', 'stock_threshold' => 5];

    protected function casts(): array
    {
        return [
            'price'           => 'integer',
            'stock'           => 'integer',
            'active'          => 'boolean',
            'stock_threshold' => 'integer',
        ];
    }

    public function familly(): BelongsTo
    {
        return $this->belongsTo(Familly::class);
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function hasStock(): bool
    {
        return $this->stock !== null;
    }
}
