<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasStableUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Familly extends Model
{
    use HasFactory;
    use HasStableUuid;

    protected $table = 'famillies';

    protected $fillable = [
        'name',
        'description',
        'active',
    ];

    protected $attributes = ['active' => true];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function articles(): HasMany
    {
        return $this->hasMany(Article::class);
    }
}
