<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FamilyResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid'           => $this->uuid,
            'id'             => $this->id,
            'active'         => $this->active,
            'articles_count' => $this->whenCounted('articles'),
            'name'           => $this->name,
            'description'    => $this->description,
        ];
    }
}
