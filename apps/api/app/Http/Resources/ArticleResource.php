<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ArticleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid'            => $this->uuid,
            'id'              => $this->id,
            'name'            => $this->name,
            'price'           => $this->price,
            'familly_id'      => $this->familly_id,
            'family'          => $this->whenLoaded('familly', fn () => $this->familly?->name),
            'description'     => $this->description,
            'image'           => $this->image,
            'tag'             => $this->tag,
            'stock'           => $this->stock,
            'active'          => $this->active,
            'unit'            => $this->unit,
            'stock_threshold' => $this->stock_threshold,
        ];
    }
}
