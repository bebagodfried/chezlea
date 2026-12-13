<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class NetworkPrintJob extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected $hidden = ['content', 'layout', 'endpoint', 'source_key', 'document_guard'];

    protected $appends = ['reference'];

    public function getReferenceAttribute(): string
    {
        preg_match_all('/^(?:Commande #[^\n]+|Règlement [^\n]+|TEST D’IMPRESSION[^\n]*)/mu', $this->content, $matches);

        return \Illuminate\Support\Str::limit(implode(' ; ', $matches[0]), 240);
    }

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    protected function casts(): array
    {
        return ['endpoint' => 'array', 'layout' => 'array', 'document_guard' => 'array', 'attempts' => 'integer', 'sent_at' => 'datetime'];
    }
}
